import json
import unittest

from pydantic import ValidationError

from app.schemas.career_schema import CandidateProfileRequest
from app.services.recommendation_service import generate_career_recommendations, parse_json_object


def _sample_rec(title: str, score: float = 82.0) -> dict:
    return {
        "title": title,
        "description": f"Entry-level {title} pathway tailored to the candidate.",
        "suitability_score": score,
        "why_match": "Matches candidate's verified web and Python skills.",
        "existing_skills": ["HTML", "CSS", "Python"],
        "missing_skills": ["Docker", "Redis"],
        "priority_skills": ["JavaScript", "React"],
        "recommended_technologies": ["React", "FastAPI"],
        "suggested_projects": ["Portfolio Tracker App"],
        "estimated_timeline": "3-4 months",
        "entry_level_roles": [f"Junior {title}"],
        "next_steps": ["Complete React fundamentals", "Deploy one project"],
    }


def _sample_profile() -> CandidateProfileRequest:
    return CandidateProfileRequest(
        candidate_id="101",
        education="MCA",
        experience_years=0,
        skills=[
            {"name": "HTML", "proficiency": 8},
            {"name": "CSS", "proficiency": 7},
            {"name": "Python", "proficiency": 6},
        ],
        interests=["Web Development"],
        career_goals="Become a Full Stack Developer",
    )


class TestCrewAiRecommendations(unittest.TestCase):
    def test_valid_three_recommendations(self):
        mock_output = json.dumps(
            {
                "recommendations": [
                    _sample_rec("Frontend Developer", 88),
                    _sample_rec("Full Stack Developer", 80),
                    _sample_rec("Python Backend Developer", 76),
                ]
            }
        )
        res = generate_career_recommendations(_sample_profile(), crew_runner=lambda _: mock_output)
        self.assertTrue(res.success)
        self.assertEqual(res.provider, "crewai")
        self.assertEqual(len(res.recommendations), 3)

    def test_rejects_wrong_recommendation_count(self):
        mock_output = json.dumps({"recommendations": [_sample_rec("Frontend Developer", 88)]})
        with self.assertRaises(ValueError):
            generate_career_recommendations(_sample_profile(), crew_runner=lambda _: mock_output)

    def test_rejects_invalid_suitability_score(self):
        mock_output = json.dumps(
            {
                "recommendations": [
                    _sample_rec("Frontend Developer", 150),
                    _sample_rec("Full Stack Developer", 80),
                    _sample_rec("Python Backend Developer", 76),
                ]
            }
        )
        with self.assertRaises(ValidationError):
            generate_career_recommendations(_sample_profile(), crew_runner=lambda _: mock_output)

    def test_parse_json_markdown_fence(self):
        raw = "```json\n{\"recommendations\": []}\n```"
        self.assertEqual(parse_json_object(raw), {"recommendations": []})

    def test_rejects_malformed_json(self):
        with self.assertRaises(ValueError):
            parse_json_object("invalid non-json text")

    def test_rejects_empty_skills_profile(self):
        with self.assertRaises(ValidationError):
            CandidateProfileRequest(candidate_id="102", skills=[])


if __name__ == "__main__":
    unittest.main()
