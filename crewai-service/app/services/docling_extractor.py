import os
import re
import tempfile
from typing import Callable, Dict, List, Optional

from app.schemas.resume_schema import ExtractedResume

MAX_RESUME_BYTES = max(1024, int(os.getenv("RESUME_MAX_FILE_SIZE", str(5 * 1024 * 1024))))

SECTION_HEADERS: Dict[str, List[str]] = {
    "summary": ["summary", "objective", "professional summary", "profile", "about me"],
    "skills": ["skills", "technical skills", "core competencies", "technologies", "tech stack"],
    "education": ["education", "academic background", "academics", "qualifications"],
    "experience": ["experience", "work experience", "employment", "internship", "internships"],
    "projects": ["projects", "academic projects", "personal projects", "key projects"],
    "certifications": ["certifications", "certificates", "licenses"],
    "achievements": ["achievements", "awards", "honors", "accomplishments"],
}


def validate_pdf_bytes(pdf_bytes: bytes) -> None:
    """Validate uploaded PDF bytes before extraction."""
    if not pdf_bytes:
        raise ValueError("Uploaded PDF file is empty.")
    if len(pdf_bytes) > MAX_RESUME_BYTES:
        raise ValueError(f"PDF exceeds maximum allowed size of {MAX_RESUME_BYTES} bytes.")
    if not pdf_bytes.lstrip().startswith(b"%PDF-"):
        raise ValueError("File is not a valid PDF document.")


def _extract_email(text: str) -> str:
    match = re.search(r"[a-zA-Z0-9._%+\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,}", text)
    return match.group(0) if match else ""


def _extract_phone(text: str) -> str:
    match = re.search(r"(?:\+?\d{1,3}[\s\-]?)?(?:\(?\d{3,5}\)?[\s\-]?)?\d{3,5}[\s\-]?\d{4}", text)
    return match.group(0).strip() if match else ""


def _match_section_heading(line: str) -> Optional[str]:
    normalized = re.sub(r"[^a-z\s]", "", line.lower()).strip()
    if not normalized or len(normalized) > 40:
        return None
    for section, aliases in SECTION_HEADERS.items():
        if normalized in aliases:
            return section
    return None


def parse_markdown_to_resume(
    markdown_text: str,
    page_count: int = 1,
    extractor: str = "docling",
) -> ExtractedResume:
    """Convert extracted Markdown/text into structured resume sections without fabricating data."""
    if not isinstance(markdown_text, str) or not markdown_text.strip():
        raise ValueError("No readable text could be extracted from the PDF.")

    lines = [line.strip() for line in markdown_text.splitlines() if line.strip()]
    if not lines:
        raise ValueError("Extracted resume content is empty.")

    buckets: Dict[str, List[str]] = {k: [] for k in SECTION_HEADERS}
    current_section: Optional[str] = None
    header_lines: List[str] = []

    for line in lines:
        clean_heading = re.sub(r"^#+\s*", "", line).strip()
        detected = _match_section_heading(clean_heading)
        if detected:
            current_section = detected
            continue

        cleaned_item = re.sub(r"^[-*•]\s+", "", line).strip()
        if current_section is None:
            header_lines.append(cleaned_item)
        else:
            buckets[current_section].append(cleaned_item)

    candidate_name = ""
    for candidate_line in header_lines[:4]:
        plain = re.sub(r"^#+\s*", "", candidate_line).strip()
        if plain and "@" not in plain and not re.search(r"\d{5,}", plain) and len(plain) <= 80:
            candidate_name = plain
            break

    skills_items: List[str] = []
    for entry in buckets["skills"]:
        parts = [p.strip() for p in re.split(r"[,|;/]", entry) if p.strip()]
        skills_items.extend(parts)
    # Deduplicate preserving order (case-insensitive)
    seen = set()
    unique_skills: List[str] = []
    for skill in skills_items:
        key = skill.lower()
        if key not in seen:
            seen.add(key)
            unique_skills.append(skill)

    return ExtractedResume(
        candidate_name=candidate_name,
        email=_extract_email(markdown_text),
        phone=_extract_phone(markdown_text),
        summary=" ".join(buckets["summary"]),
        skills=unique_skills,
        education=buckets["education"],
        experience=buckets["experience"],
        projects=buckets["projects"],
        certifications=buckets["certifications"],
        achievements=buckets["achievements"],
        page_count=max(1, page_count),
        extractor=extractor,
        raw_text=markdown_text.strip(),
    )


def _convert_with_docling(file_path: str) -> tuple[str, int]:
    """Primary PDF extraction powered by Docling DocumentConverter."""
    try:
        from docling.document_converter import DocumentConverter
    except ImportError as exc:
        raise RuntimeError(
            "Docling is not installed. Install dependencies with `pip install docling`."
        ) from exc

    converter = DocumentConverter()
    result = converter.convert(file_path)
    doc = getattr(result, "document", None)
    if doc is None:
        raise ValueError("Docling failed to parse the uploaded PDF.")

    markdown = doc.export_to_markdown() if hasattr(doc, "export_to_markdown") else ""
    pages = getattr(doc, "pages", None)
    page_count = len(pages) if isinstance(pages, (dict, list)) and len(pages) > 0 else 1
    return markdown, page_count


def extract_resume_from_pdf_bytes(
    pdf_bytes: bytes,
    converter_fn: Optional[Callable[[str], tuple[str, int]]] = None,
) -> ExtractedResume:
    """Validate PDF bytes, write to an isolated temp file, extract with Docling, and clean up."""
    validate_pdf_bytes(pdf_bytes)

    temp_path = ""
    try:
        with tempfile.NamedTemporaryFile(suffix=".pdf", delete=False) as tmp:
            tmp.write(pdf_bytes)
            temp_path = tmp.name

        fn = converter_fn or _convert_with_docling
        markdown_text, page_count = fn(temp_path)
        return parse_markdown_to_resume(
            markdown_text=markdown_text,
            page_count=page_count,
            extractor="docling",
        )
    finally:
        if temp_path and os.path.exists(temp_path):
            try:
                os.remove(temp_path)
            except OSError:
                pass
