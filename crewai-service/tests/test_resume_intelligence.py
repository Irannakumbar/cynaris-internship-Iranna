import json
import unittest

from pydantic import ValidationError

from app.schemas.resume_schema import ExtractedResume, ResumeAnalyzeRequest
from app.services.ats_scoring_service import analyze_resume_ats, compute_overall_score
from app.services.docling_extractor import (
    extract_resume_from_pdf_bytes,
    parse_markdown_to_resume,
    validate_pdf_bytes,
)

SAMPLE_RESUME_MD = """# Iranna Kumbar
iranna@example.com | +91 9876543210

## Summary
Full Stack Development Intern building Laravel, React, and Python AI applications.

## Skills
PHP, Laravel, Python, FastAPI, SQL, Git, React

## Education
MCA - Computer Applications

## Experience
Full Stack Intern at Cynaris Solutions - Built Moodle plugins and AI workflows.

## Projects
- CIA Career Intelligence Platform with LangGraph and ChromaDB.

## Certifications
AWS Cloud Practitioner

## Achievements
Won college hackathon
"""

SAMPLE_JD = (
    "We are hiring a Full Stack Developer skilled in PHP, Laravel, Python, FastAPI, "
    "SQL, Docker, and automated testing. Strong experience with REST APIs required."
)


def _valid_ats_payload(overall_spoof: int = 99) -> str:
    return json.dumps(
        {
            "job_summary": {
                "job_title": "Full Stack Developer",
                "required_skills": ["PHP", "Laravel", "Python", "Docker"],
                "preferred_skills": ["FastAPI"],
                "experience_requirements": ["Internship or project experience"],
                "education_requirements": ["BCA/MCA/B.Tech"],
                "responsibilities": ["Build REST APIs"],
                "keywords": ["PHP", "Laravel", "Docker", "REST APIs"],
            },
            "scores": {
                "keyword_match": 80,
                "formatting": 84,
                "experience": 76,
                "skills_match": 80,
                "overall": overall_spoof,
            },
            "matched_keywords": ["PHP", "Laravel", "Python", "REST APIs"],
            "missing_keywords": ["Docker"],
            "matched_skills": ["PHP", "Laravel", "Python", "FastAPI"],
            "missing_skills": ["Docker", "Automated Testing"],
            "strengths": ["Relevant internship and full-stack projects"],
            "weaknesses": ["Missing Docker deployment keyword"],
            "experience_analysis": ["Good project depth for a fresher"],
            "formatting_issues": ["Consider adding measurable metrics"],
            "section_suggestions": {
                "summary": ["Mention REST API engineering focus"],
                "skills": ["Add Docker only after hands-on practice"],
                "experience": ["Quantify API test coverage"],
                "projects": ["Highlight architecture decisions"],
                "education": ["Include graduation year"],
            },
            "priority_improvements": ["Practice Docker and document it in a project"],
            "final_recommendation": "Strong fresher match with minor tooling gaps.",
        }
    )


class TestResumeIntelligence(unittest.TestCase):
    def test_validate_pdf_bytes_rejects_empty_and_non_pdf(self):
        with self.assertRaises(ValueError):
            validate_pdf_bytes(b"")
        with self.assertRaises(ValueError):
            validate_pdf_bytes(b"not a pdf file content")

    def test_extract_resume_multipage_and_sections(self):
        def fake_converter(_path: str) -> tuple[str, int]:
            return SAMPLE_RESUME_MD, 2

        resume = extract_resume_from_pdf_bytes(b"%PDF-1.4\n%fake", converter_fn=fake_converter)
        self.assertEqual(resume.candidate_name, "Iranna Kumbar")
        self.assertEqual(resume.email, "iranna@example.com")
        self.assertEqual(resume.page_count, 2)
        self.assertIn("Laravel", resume.skills)
        self.assertIn("Python", resume.skills)
        self.assertEqual(len(resume.projects), 1)
        self.assertEqual(len(resume.certifications), 1)

    def test_extract_resume_rejects_empty_docling_text(self):
        with self.assertRaises(ValueError):
            parse_markdown_to_resume("   \n\n  ")

    def test_jd_validation_rejects_empty_and_short(self):
        resume = parse_markdown_to_resume(SAMPLE_RESUME_MD)
        with self.assertRaises(ValidationError):
            ResumeAnalyzeRequest(resume=resume, job_description="")
        with self.assertRaises(ValidationError):
            ResumeAnalyzeRequest(resume=resume, job_description="Too short JD")
        with self.assertRaises(ValidationError):
            ResumeAnalyzeRequest(resume=resume, job_description="x" * 20001)

    def test_backend_calculates_overall_score_ignoring_llm_spoof(self):
        resume = parse_markdown_to_resume(SAMPLE_RESUME_MD)
        req = ResumeAnalyzeRequest(resume=resume, job_description=SAMPLE_JD, job_title="Full Stack Developer")
        res = analyze_resume_ats(req, llm_transport=lambda _s, _u: _valid_ats_payload(overall_spoof=99))
        self.assertEqual(res.scores.overall, 80)
        self.assertEqual(res.scores.overall, compute_overall_score(80, 84, 76, 80))
        self.assertIn("Docker", res.missing_keywords)

    def test_invalid_json_retries_and_recovers(self):
        attempts = {"count": 0}

        def flaky_llm(_s: str, _u: str) -> str:
            attempts["count"] += 1
            if attempts["count"] == 1:
                return "not json at all"
            return _valid_ats_payload()

        resume = parse_markdown_to_resume(SAMPLE_RESUME_MD)
        req = ResumeAnalyzeRequest(resume=resume, job_description=SAMPLE_JD)
        res = analyze_resume_ats(req, llm_transport=flaky_llm)
        self.assertEqual(attempts["count"], 2)
        self.assertEqual(res.retries_used, 1)

    def test_out_of_range_and_missing_score_fail_after_retries(self):
        bad_payload = json.dumps({"scores": {"keyword_match": 150, "formatting": 70, "experience": 70, "skills_match": 70}})
        resume = parse_markdown_to_resume(SAMPLE_RESUME_MD)
        req = ResumeAnalyzeRequest(resume=resume, job_description=SAMPLE_JD)
        with self.assertRaises(ValueError):
            analyze_resume_ats(req, llm_transport=lambda _s, _u: bad_payload)

        missing_payload = json.dumps({"scores": {"keyword_match": 70}})
        with self.assertRaises(ValueError):
            analyze_resume_ats(req, llm_transport=lambda _s, _u: missing_payload)

    def test_empty_response_and_timeout_handling(self):
        resume = parse_markdown_to_resume(SAMPLE_RESUME_MD)
        req = ResumeAnalyzeRequest(resume=resume, job_description=SAMPLE_JD)
        with self.assertRaises(ValueError):
            analyze_resume_ats(req, llm_transport=lambda _s, _u: "")

        def timeout_llm(_s: str, _u: str) -> str:
            raise RuntimeError("Groq API request timed out.")

        with self.assertRaises(RuntimeError):
            analyze_resume_ats(req, llm_transport=timeout_llm)


if __name__ == "__main__":
    unittest.main()
