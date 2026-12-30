import json
import re
from typing import Callable, Optional

from app.config.settings import settings
from app.crews.career_crew import run_career_crew
from app.schemas.career_schema import (
    CandidateProfileRequest,
    CareerRecommendation,
    CareerRecommendationResponse,
)


def parse_json_object(raw_text: str) -> dict:
    """Safely extract and parse JSON object from CrewAI raw text output."""
    if not isinstance(raw_text, str) or not raw_text.strip():
        raise ValueError("CrewAI returned empty output.")

    candidate = raw_text.strip()
    fence = re.search(r"```(?:json)?\s*([\s\S]*?)```", candidate, flags=re.IGNORECASE)
    if fence:
        candidate = fence.group(1).strip()

    try:
        data = json.loads(candidate)
    except json.JSONDecodeError:
        start = candidate.find("{")
        end = candidate.rfind("}")
        if start >= 0 and end > start:
            data = json.loads(candidate[start : end + 1])
        else:
            raise ValueError("CrewAI response is not valid JSON.")

    if not isinstance(data, dict) or "recommendations" not in data:
        raise ValueError("CrewAI response missing 'recommendations' key.")
    return data


def generate_career_recommendations(
    profile: CandidateProfileRequest,
    crew_runner: Optional[Callable[[CandidateProfileRequest], str]] = None,
) -> CareerRecommendationResponse:
    """Run CrewAI pipeline and strictly validate exactly three structured recommendations."""
    if not settings.groq_api_key and crew_runner is None:
        raise RuntimeError("GROQ_API_KEY is not configured in CrewAI service.")

    runner = crew_runner or run_career_crew
    raw_output = runner(profile)
    parsed = parse_json_object(raw_output)

    raw_recs = parsed.get("recommendations", [])
    if not isinstance(raw_recs, list) or len(raw_recs) != 3:
        raise ValueError(f"Expected exactly 3 career recommendations, got {len(raw_recs) if isinstance(raw_recs, list) else 'invalid'}.")

    validated = [CareerRecommendation.model_validate(item) for item in raw_recs]

    return CareerRecommendationResponse(
        success=True,
        provider="crewai",
        model=settings.model,
        recommendations=validated,
    )
