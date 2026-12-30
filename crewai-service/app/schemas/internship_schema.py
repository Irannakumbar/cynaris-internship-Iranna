from typing import Any, Dict, List, Optional
from pydantic import BaseModel, Field


class InternshipRole(BaseModel):
    role_id: str = Field(..., min_length=2, max_length=32)
    role: str = Field(..., min_length=2, max_length=150)
    company: str = Field(..., min_length=2, max_length=150)
    description: str = Field(..., min_length=5, max_length=1000)
    required_skills: List[str] = Field(..., min_length=1)
    preferred_skills: List[str] = Field(default_factory=list)
    qualification: str = Field(default="")
    experience: str = Field(default="Fresher")
    duration: str = Field(default="3-6 months")
    work_mode: str = Field(default="Remote")
    location: str = Field(default="India")
    eligibility: List[str] = Field(default_factory=list)
    category: str = Field(default="General")


class CandidateMatchRequest(BaseModel):
    candidate_name: Optional[str] = Field(default="", max_length=120)
    skills: List[str] = Field(default_factory=list, max_length=50)
    languages: List[str] = Field(default_factory=list, max_length=20)
    frameworks: List[str] = Field(default_factory=list, max_length=20)
    databases: List[str] = Field(default_factory=list, max_length=20)
    ai_ml_knowledge: List[str] = Field(default_factory=list, max_length=20)
    education: str = Field(default="", max_length=200)
    projects: List[str] = Field(default_factory=list, max_length=20)
    experience: str = Field(default="", max_length=200)
    interests: List[str] = Field(default_factory=list, max_length=20)
    preferred_roles: List[str] = Field(default_factory=list, max_length=10)
    preferred_location: str = Field(default="", max_length=100)
    work_mode: str = Field(default="", max_length=40)


class InternshipMatchItem(BaseModel):
    rank: int
    role_id: str
    role: str
    company: str
    description: str
    category: str
    duration: str
    work_mode: str
    location: str
    qualification: str
    experience: str
    match_percentage: float = Field(..., ge=0, le=100)
    semantic_similarity: float = Field(..., ge=0, le=100)
    matching_skills: List[str]
    missing_required_skills: List[str]
    missing_preferred_skills: List[str]
    learning_recommendations: List[str]
    eligibility_status: str
    score_breakdown: Dict[str, Any]


class InternshipMatchResponse(BaseModel):
    success: bool = True
    engine: str
    total_roles_searched: int
    matches: List[InternshipMatchItem]
