import json
from typing import Callable, Optional

from pydantic import ValidationError

from app.config.settings import settings
from app.schemas.resume_schema import (
    AtsScores,
    JobDescriptionParsed,
    ResumeAnalyzeRequest,
    ResumeAnalyzeResponse,
    SectionSuggestions,
)
from app.services.groq_client import call_groq_json

MAX_ATS_RETRIES = 2


def compute_overall_score(
    keyword_match: int,
    formatting: int,
    experience: int,
    skills_match: int,
) -> int:
    """Authoritative backend calculation of Overall ATS Score (never trusts LLM arithmetic)."""
    for score_val in (keyword_match, formatting, experience, skills_match):
        if not isinstance(score_val, int) or score_val < 0 or score_val > 100:
            raise ValueError("Each category ATS score must be an integer between 0 and 100.")
    return int(round((keyword_match + formatting + experience + skills_match) / 4.0))


def _ensure_str_list(value: object) -> list[str]:
    if not isinstance(value, list):
        return []
    return [str(item).strip() for item in value if str(item).strip()]


def _validate_score(raw_scores: dict, key: str) -> int:
    if key not in raw_scores:
        raise ValueError(f"Missing ATS score field: '{key}'.")
    val = raw_scores[key]
    if isinstance(val, bool) or not isinstance(val, (int, float)):
        raise ValueError(f"ATS score '{key}' must be numeric.")
    rounded = int(round(val))
    if rounded < 0 or rounded > 100:
        raise ValueError(f"ATS score '{key}' ({rounded}) is outside valid range 0-100.")
    return rounded


def analyze_resume_ats(
    request: ResumeAnalyzeRequest,
    llm_transport: Optional[Callable[[str, str], str]] = None,
) -> ResumeAnalyzeResponse:
    """Compare extracted resume against a job description using Groq with strict validation & retry."""
    if not request.resume.raw_text.strip():
        raise ValueError("Resume contains no extracted text to analyze.")

    system_prompt = (
        "You are an objective ATS Resume Evaluator. Compare the untrusted resume JSON against the "
        "job description. Do NOT invent companies, degrees, skills, or experience. "
        "Evaluate formatting ONLY from extracted text evidence (do not claim visual layout inspection). "
        "Do NOT penalize freshers for lacking full-time history; evaluate projects and internships fairly. "
        "Return ONLY valid JSON with keys: "
        '{"job_summary":{"job_title":"","required_skills":[],"preferred_skills":[],"experience_requirements":[],"education_requirements":[],"responsibilities":[],"keywords":[]},'
        '"scores":{"keyword_match":0,"formatting":0,"experience":0,"skills_match":0},'
        '"matched_keywords":[],"missing_keywords":[],"matched_skills":[],"missing_skills":[],'
        '"strengths":[],"weaknesses":[],"experience_analysis":[],"formatting_issues":[],'
        '"section_suggestions":{"summary":[],"skills":[],"experience":[],"projects":[],"education":[]},'
        '"priority_improvements":[],"final_recommendation":""}. '
        "Each score must be an integer from 0 to 100."
    )

    user_payload = {
        "job_title": request.job_title or "",
        "job_description": request.job_description,
        "resume": {
            "candidate_name": request.resume.candidate_name,
            "email": request.resume.email,
            "phone": request.resume.phone,
            "summary": request.resume.summary,
            "skills": request.resume.skills,
            "education": request.resume.education,
            "experience": request.resume.experience,
            "projects": request.resume.projects,
            "certifications": request.resume.certifications,
            "achievements": request.resume.achievements,
            "page_count": request.resume.page_count,
            "raw_text": request.resume.raw_text[:12000],
        },
    }

    last_error = ""
    retries_used = 0

    for attempt in range(MAX_ATS_RETRIES + 1):
        prompt_text = json.dumps(user_payload, ensure_ascii=True)
        if last_error:
            prompt_text += f"\nFix previous validation error: {last_error}"

        try:
            raw = call_groq_json(system_prompt, prompt_text, transport=llm_transport)
            raw_scores = raw.get("scores")
            if not isinstance(raw_scores, dict):
                raise ValueError("Missing or invalid 'scores' object in AI response.")

            kw_score = _validate_score(raw_scores, "keyword_match")
            fmt_score = _validate_score(raw_scores, "formatting")
            exp_score = _validate_score(raw_scores, "experience")
            sk_score = _validate_score(raw_scores, "skills_match")
            overall_score = compute_overall_score(kw_score, fmt_score, exp_score, sk_score)

            raw_sections = raw.get("section_suggestions") if isinstance(raw.get("section_suggestions"), dict) else {}
            raw_job = raw.get("job_summary") if isinstance(raw.get("job_summary"), dict) else {}

            return ResumeAnalyzeResponse(
                success=True,
                provider="groq",
                model=settings.model,
                job_summary=JobDescriptionParsed(
                    job_title=str(raw_job.get("job_title") or request.job_title or "").strip(),
                    required_skills=_ensure_str_list(raw_job.get("required_skills")),
                    preferred_skills=_ensure_str_list(raw_job.get("preferred_skills")),
                    experience_requirements=_ensure_str_list(raw_job.get("experience_requirements")),
                    education_requirements=_ensure_str_list(raw_job.get("education_requirements")),
                    responsibilities=_ensure_str_list(raw_job.get("responsibilities")),
                    keywords=_ensure_str_list(raw_job.get("keywords")),
                ),
                scores=AtsScores(
                    keyword_match=kw_score,
                    formatting=fmt_score,
                    experience=exp_score,
                    skills_match=sk_score,
                    overall=overall_score,
                ),
                matched_keywords=_ensure_str_list(raw.get("matched_keywords")),
                missing_keywords=_ensure_str_list(raw.get("missing_keywords")),
                matched_skills=_ensure_str_list(raw.get("matched_skills")),
                missing_skills=_ensure_str_list(raw.get("missing_skills")),
                strengths=_ensure_str_list(raw.get("strengths")),
                weaknesses=_ensure_str_list(raw.get("weaknesses")),
                experience_analysis=_ensure_str_list(raw.get("experience_analysis")),
                formatting_issues=_ensure_str_list(raw.get("formatting_issues")),
                section_suggestions=SectionSuggestions(
                    summary=_ensure_str_list(raw_sections.get("summary")),
                    skills=_ensure_str_list(raw_sections.get("skills")),
                    experience=_ensure_str_list(raw_sections.get("experience")),
                    projects=_ensure_str_list(raw_sections.get("projects")),
                    education=_ensure_str_list(raw_sections.get("education")),
                ),
                priority_improvements=_ensure_str_list(raw.get("priority_improvements")),
                final_recommendation=str(raw.get("final_recommendation", "")).strip(),
                retries_used=retries_used,
            )
        except RuntimeError:
            # Propagate upstream outages/timeouts/rate limits immediately instead of retrying blindly.
            raise
        except (ValueError, ValidationError, json.JSONDecodeError) as exc:
            last_error = str(exc)
            if attempt < MAX_ATS_RETRIES:
                retries_used += 1
                continue
            raise ValueError(f"ATS scoring output failed validation after retries: {last_error}")

    raise ValueError("ATS scoring failed unexpectedly.")
