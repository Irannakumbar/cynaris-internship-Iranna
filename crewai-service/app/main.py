from fastapi import Depends, FastAPI, File, Header, HTTPException, UploadFile, status

from app.config.settings import settings
from app.schemas.career_schema import CandidateProfileRequest, CareerRecommendationResponse
from app.schemas.internship_schema import CandidateMatchRequest, InternshipMatchResponse
from app.schemas.learning_path_schema import LearningPathRequest, LearningPathResponse
from app.schemas.resume_schema import (
    ResumeAnalyzeRequest,
    ResumeAnalyzeResponse,
    ResumeExtractResponse,
)
from app.graphs.learning_path_graph import run_learning_path_workflow
from app.services.ats_scoring_service import analyze_resume_ats
from app.services.docling_extractor import extract_resume_from_pdf_bytes
from app.services.internship_matcher import match_internships
from app.services.internship_store import InternshipVectorStore
from app.services.recommendation_service import generate_career_recommendations

app = FastAPI(title="Cynaris CrewAI Career Recommendation Service", version="1.1.0")
vector_store = InternshipVectorStore()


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


@app.get("/internships/health")
def internships_health() -> dict:
    try:
        return vector_store.health()
    except Exception:
        raise HTTPException(status_code=503, detail="ChromaDB vector store is unavailable.")


@app.post("/internships/seed", dependencies=[Depends(verify_service_key)])
def internships_seed() -> dict:
    try:
        result = vector_store.seed_roles()
        return {"success": True, **result}
    except Exception:
        raise HTTPException(status_code=500, detail="Failed to seed internship roles into ChromaDB.")


@app.get("/internships/roles")
def internships_list_roles() -> dict:
    try:
        roles = vector_store.list_roles()
        return {"success": True, "count": len(roles), "roles": [r.model_dump() for r in roles]}
    except Exception:
        raise HTTPException(status_code=503, detail="ChromaDB vector store is unavailable.")


@app.get("/internships/roles/{role_id}")
def internships_get_role(role_id: str) -> dict:
    role = vector_store.get_role(role_id)
    if not role:
        raise HTTPException(status_code=404, detail=f"Role '{role_id}' not found.")
    return {"success": True, "role": role.model_dump()}


@app.post(
    "/internships/match",
    response_model=InternshipMatchResponse,
    dependencies=[Depends(verify_service_key)],
)
def internships_match(profile: CandidateMatchRequest) -> InternshipMatchResponse:
    try:
        return match_internships(profile, vector_store, top_k=5)
    except ValueError as exc:
        raise HTTPException(status_code=422, detail=str(exc))
    except RuntimeError as exc:
        raise HTTPException(status_code=503, detail=str(exc))
    except Exception:
        raise HTTPException(status_code=502, detail="ChromaDB internship matching failed.")


@app.post(
    "/learning-path/generate",
    response_model=LearningPathResponse,
    dependencies=[Depends(verify_service_key)],
)
def learning_path_generate(profile: LearningPathRequest) -> LearningPathResponse:
    try:
        return run_learning_path_workflow(profile)
    except ValueError as exc:
        raise HTTPException(status_code=422, detail=str(exc))
    except RuntimeError as exc:
        raise HTTPException(status_code=503, detail=str(exc))
    except Exception:
        raise HTTPException(status_code=502, detail="LangGraph learning path generation failed.")


@app.post(
    "/resume/extract",
    response_model=ResumeExtractResponse,
    dependencies=[Depends(verify_service_key)],
)
async def resume_extract(file: UploadFile = File(...)) -> ResumeExtractResponse:
    filename = (file.filename or "").lower()
    if not filename.endswith(".pdf"):
        raise HTTPException(status_code=422, detail="Only PDF files are supported.")
    try:
        pdf_bytes = await file.read()
        resume = extract_resume_from_pdf_bytes(pdf_bytes)
        return ResumeExtractResponse(success=True, resume=resume)
    except ValueError as exc:
        raise HTTPException(status_code=422, detail=str(exc))
    except RuntimeError as exc:
        raise HTTPException(status_code=503, detail=str(exc))
    except Exception:
        raise HTTPException(status_code=502, detail="Docling PDF extraction failed.")


@app.post(
    "/resume/analyze",
    response_model=ResumeAnalyzeResponse,
    dependencies=[Depends(verify_service_key)],
)
def resume_analyze(payload: ResumeAnalyzeRequest) -> ResumeAnalyzeResponse:
    try:
        return analyze_resume_ats(payload)
    except ValueError as exc:
        raise HTTPException(status_code=422, detail=str(exc))
    except RuntimeError as exc:
        raise HTTPException(status_code=503, detail=str(exc))
    except Exception:
        raise HTTPException(status_code=502, detail="Groq ATS analysis failed.")
