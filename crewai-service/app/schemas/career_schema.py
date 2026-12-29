from typing import List, Optional
from pydantic import BaseModel, Field, field_validator


class SkillEntry(BaseModel):
    name: str = Field(..., min_length=1, max_length=80)
    proficiency: Optional[int] = Field(default=None, ge=0, le=10)


class CandidateProfileRequest(BaseModel):
    candidate_id: str = Field(..., min_length=1, max_length=64)
    education: str = Field(default="", max_length=200)
    experience_years: float = Field(default=0.0, ge=0, le=50)
    skills: List[SkillEntry] = Field(..., min_length=1, max_length=40)
    projects: List[str] = Field(default_factory=list, max_length=15)
    interests: List[str] = Field(default_factory=list, max_length=15)
    career_goals: str = Field(default="", max_length=500)
    skill_gaps: List[str] = Field(default_factory=list, max_length=25)
    average_score: float = Field(default=0.0, ge=0, le=100)


class CareerRecommendation(BaseModel):
    title: str = Field(..., min_length=2, max_length=120)
    description: str = Field(..., min_length=10, max_length=600)
    suitability_score: float = Field(..., ge=0, le=100)
    why_match: str = Field(..., min_length=5, max_length=600)
    existing_skills: List[str] = Field(default_factory=list)
    missing_skills: List[str] = Field(default_factory=list)
    priority_skills: List[str] = Field(default_factory=list)
    recommended_technologies: List[str] = Field(default_factory=list)
    suggested_projects: List[str] = Field(default_factory=list)
    estimated_timeline: str = Field(..., min_length=2, max_length=100)
    entry_level_roles: List[str] = Field(default_factory=list)
    next_steps: List[str] = Field(default_factory=list)


class CareerRecommendationResponse(BaseModel):
    success: bool = True
    provider: str
    model: str
    recommendations: List[CareerRecommendation]

    @field_validator("recommendations")
    @classmethod
    def must_have_exactly_three(cls, value: List[CareerRecommendation]) -> List[CareerRecommendation]:
        if len(value) != 3:
            raise ValueError(f"Expected exactly 3 career recommendations, got {len(value)}.")
        return value
