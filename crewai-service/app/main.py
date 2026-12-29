from fastapi import Depends, FastAPI, Header, HTTPException, status

from app.config.settings import settings
from app.schemas.career_schema import CandidateProfileRequest, CareerRecommendationResponse
from app.services.recommendation_service import generate_career_recommendations

app = FastAPI(title="Cynaris CrewAI Career Recommendation Service", version="1.0.0")


def verify_service_key(x_service_key: str = Header(default="")) -> None:
    """Authenticate internal Laravel-to-Python requests via shared header token."""
    if settings.service_api_key and x_service_key != settings.service_api_key:
        raise HTTPException(
            status_code=status.HTTP_401_UNAUTHORIZED,
            detail="Invalid internal service API key.",
        )


@app.get("/health")
def health() -> dict:
    return {
        "ok": True,
        "service": "cynaris-crewai-career",
        "model": settings.model,
        "llmConfigured": bool(settings.groq_api_key),
    }


@app.post(
    "/recommendations",
    response_model=CareerRecommendationResponse,
    dependencies=[Depends(verify_service_key)],
)
def recommendations(profile: CandidateProfileRequest) -> CareerRecommendationResponse:
    try:
        return generate_career_recommendations(profile)
    except ValueError as exc:
        raise HTTPException(status_code=status.HTTP_422_UNPROCESSABLE_ENTITY, detail=str(exc))
    except RuntimeError as exc:
        raise HTTPException(status_code=status.HTTP_503_SERVICE_UNAVAILABLE, detail=str(exc))
    except Exception:
        raise HTTPException(
            status_code=status.HTTP_502_BAD_GATEWAY,
            detail="CrewAI career recommendation execution failed.",
        )
