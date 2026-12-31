from typing import Any, Dict, List, Optional
from pydantic import BaseModel, Field


class LearnerSkill(BaseModel):
    name: str = Field(..., min_length=1, max_length=80)
    level: str = Field(default="Beginner", max_length=40)


class LearningPathRequest(BaseModel):
    candidate_id: str = Field(..., min_length=1, max_length=64)
    career_goal: str = Field(..., min_length=2, max_length=150)
    skills: List[LearnerSkill] = Field(..., min_length=1, max_length=40)
    experience_level: str = Field(default="Fresher", max_length=80)
    daily_hours: float = Field(default=2.0, ge=0.5, le=12.0)
    learning_style: str = Field(default="Hands-on projects", max_length=100)
    projects: List[str] = Field(default_factory=list, max_length=15)


class DayPlan(BaseModel):
    day: int = Field(..., ge=1, le=7)
    topic: str = Field(..., min_length=2, max_length=150)
    objective: str = Field(default="")
    study_details: str = Field(default="")
    coding_task: str = Field(default="")
    expected_output: str = Field(default="")
    estimated_hours: float = Field(default=2.0, ge=0.25, le=12.0)


class WeekPlan(BaseModel):
    week: int = Field(..., ge=1, le=8)
    title: str = Field(..., min_length=2, max_length=150)
    objective: str = Field(..., min_length=5, max_length=400)
    topics: List[str] = Field(default_factory=list)
    project: str = Field(default="")
    expected_outcome: str = Field(default="")
    assessment_criteria: str = Field(default="")
    days: List[DayPlan] = Field(default_factory=list)


class LearningPathResponse(BaseModel):
    success: bool = True
    provider: str = "langgraph_groq"
    model: str
    career_goal: str
    duration_weeks: int = 8
    assessment: Dict[str, Any]
    skill_gaps: List[Dict[str, Any]]
    weeks: List[WeekPlan]
    mermaid_timeline: str
    retries_used: int = 0
    final_outcome: str = ""
