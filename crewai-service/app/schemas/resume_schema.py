from typing import List, Optional

from pydantic import BaseModel, Field, field_validator


class ExtractedResume(BaseModel):
    """Structured resume representation extracted via Docling."""

    candidate_name: str = ""
    email: str = ""
    phone: str = ""
    summary: str = ""
    skills: List[str] = Field(default_factory=list)
    education: List[str] = Field(default_factory=list)
    experience: List[str] = Field(default_factory=list)
    projects: List[str] = Field(default_factory=list)
    certifications: List[str] = Field(default_factory=list)
    achievements: List[str] = Field(default_factory=list)
    page_count: int = 1
    extractor: str = "docling"
    raw_text: str = ""


class ResumeExtractResponse(BaseModel):
    success: bool = True
    resume: ExtractedResume


class JobDescriptionParsed(BaseModel):
    job_title: str = ""
    required_skills: List[str] = Field(default_factory=list)
    preferred_skills: List[str] = Field(default_factory=list)
    experience_requirements: List[str] = Field(default_factory=list)
    education_requirements: List[str] = Field(default_factory=list)
    responsibilities: List[str] = Field(default_factory=list)
    keywords: List[str] = Field(default_factory=list)


class AtsScores(BaseModel):
    keyword_match: int = Field(..., ge=0, le=100)
    formatting: int = Field(..., ge=0, le=100)
    experience: int = Field(..., ge=0, le=100)
    skills_match: int = Field(..., ge=0, le=100)
    overall: int = Field(..., ge=0, le=100)


class SectionSuggestions(BaseModel):
    summary: List[str] = Field(default_factory=list)
    skills: List[str] = Field(default_factory=list)
    experience: List[str] = Field(default_factory=list)
    projects: List[str] = Field(default_factory=list)
    education: List[str] = Field(default_factory=list)


class ResumeAnalyzeRequest(BaseModel):
    resume: ExtractedResume
    job_description: str = Field(..., min_length=30, max_length=20000)
    job_title: Optional[str] = Field(default=None, max_length=150)

    @field_validator("job_description")
    @classmethod
    def strip_jd(cls, value: str) -> str:
        cleaned = " ".join(value.split())
        if len(cleaned) < 30:
            raise ValueError("Job description must contain at least 30 meaningful characters.")
        return cleaned


class ResumeAnalyzeResponse(BaseModel):
    success: bool = True
    provider: str = "groq"
    model: str = ""
    job_summary: JobDescriptionParsed = Field(default_factory=JobDescriptionParsed)
    scores: AtsScores
    matched_keywords: List[str] = Field(default_factory=list)
    missing_keywords: List[str] = Field(default_factory=list)
    matched_skills: List[str] = Field(default_factory=list)
    missing_skills: List[str] = Field(default_factory=list)
    strengths: List[str] = Field(default_factory=list)
    weaknesses: List[str] = Field(default_factory=list)
    experience_analysis: List[str] = Field(default_factory=list)
    formatting_issues: List[str] = Field(default_factory=list)
    section_suggestions: SectionSuggestions = Field(default_factory=SectionSuggestions)
    priority_improvements: List[str] = Field(default_factory=list)
    final_recommendation: str = ""
    retries_used: int = 0
