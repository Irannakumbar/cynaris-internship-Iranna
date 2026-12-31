from typing import Dict, List, Set, Tuple

from app.schemas.internship_schema import (
    CandidateMatchRequest,
    InternshipMatchItem,
    InternshipMatchResponse,
    InternshipRole,
)
from app.services.internship_store import InternshipVectorStore

# Lightweight semantic alias map used both for skill gap analysis and deterministic fallback scoring.
SKILL_ALIASES: Dict[str, str] = {
    "js": "javascript",
    "ts": "typescript",
    "py": "python",
    "nodejs": "node.js",
    "node": "node.js",
    "mongo": "mongodb",
    "postgres": "postgresql",
    "rest": "rest api",
    "restful api": "rest api",
    "ml": "machine learning",
    "ai": "machine learning",
    "genai": "generative ai",
    "rag": "embeddings",
    "chroma": "chromadb",
}

WEIGHTS = {
    "semantic": 0.35,
    "required_skills": 0.30,
    "preferred_skills": 0.10,
    "education": 0.10,
    "projects": 0.10,
    "interests": 0.05,
}


def normalize_skill(raw: str) -> str:
    cleaned = " ".join(str(raw or "").strip().lower().split())
    return SKILL_ALIASES.get(cleaned, cleaned)


def collect_candidate_skills(profile: CandidateMatchRequest) -> Tuple[List[str], Set[str]]:
    raw_items = (
        profile.skills
        + profile.languages
        + profile.frameworks
        + profile.databases
        + profile.ai_ml_knowledge
    )
    display: Dict[str, str] = {}
    for item in raw_items:
        stripped = str(item or "").strip()
        if not stripped:
            continue
        key = normalize_skill(stripped)
        if key and key not in display:
            display[key] = stripped
    return list(display.values()), set(display.keys())


def cosine_distance_to_similarity(distance: float) -> float:
    """Convert ChromaDB cosine distance (0=identical, 2=opposite) to 0..1 similarity."""
    sim = 1.0 - float(distance)
    return max(0.0, min(1.0, sim))


def score_role(
    profile: CandidateMatchRequest,
    candidate_keys: Set[str],
    role: InternshipRole,
    semantic_sim: float,
    rank: int = 1,
) -> InternshipMatchItem:
    req_map = {normalize_skill(s): s for s in role.required_skills if str(s).strip()}
    pref_map = {normalize_skill(s): s for s in role.preferred_skills if str(s).strip()}

    matching_req = [orig for k, orig in req_map.items() if k in candidate_keys]
    missing_req = [orig for k, orig in req_map.items() if k not in candidate_keys]
    matching_pref = [orig for k, orig in pref_map.items() if k in candidate_keys]
    missing_pref = [orig for k, orig in pref_map.items() if k not in candidate_keys]

    req_ratio = (len(matching_req) / len(req_map)) if req_map else 0.0
    pref_ratio = (len(matching_pref) / len(pref_map)) if pref_map else 0.5

    edu_text = profile.education.lower().strip()
    if not edu_text:
        edu_score = 0.5  # Missing info is neutral, never penalized as negative skill.
        edu_status = "Unspecified"
    elif any(deg in edu_text for deg in ("mca", "bca", "btech", "be", "bsc", "msc", "cs", "it", "computer")):
        edu_score = 1.0
        edu_status = "Eligible"
    else:
        edu_score = 0.6
        edu_status = "Review Qualification"

    project_score = min(1.0, len([p for p in profile.projects if str(p).strip()]) / 2.0) if profile.projects else 0.0

    interest_blob = " ".join(profile.interests + profile.preferred_roles).lower()
    role_blob = f"{role.role} {role.category}".lower()
    interest_score = 1.0 if interest_blob and any(tok in role_blob for tok in interest_blob.split() if len(tok) > 2) else 0.3

    weighted_score = (
        semantic_sim * WEIGHTS["semantic"]
        + req_ratio * WEIGHTS["required_skills"]
        + pref_ratio * WEIGHTS["preferred_skills"]
        + edu_score * WEIGHTS["education"]
        + project_score * WEIGHTS["projects"]
        + interest_score * WEIGHTS["interests"]
    ) * 100.0

    learning_path = [f"Learn {s} fundamentals and apply it in a mini-project." for s in missing_req]
    learning_path += [f"Bonus: explore {s} to strengthen your application." for s in missing_pref[:2]]

    return InternshipMatchItem(
        rank=rank,
        role_id=role.role_id,
        role=role.role,
        company=role.company,
        description=role.description,
        category=role.category,
        duration=role.duration,
        work_mode=role.work_mode,
        location=role.location,
        qualification=role.qualification,
        experience=role.experience,
        match_percentage=round(max(0.0, min(100.0, weighted_score)), 1),
        semantic_similarity=round(semantic_sim * 100.0, 1),
        matching_skills=matching_req + matching_pref,
        missing_required_skills=missing_req,
        missing_preferred_skills=missing_pref,
        learning_recommendations=learning_path,
        eligibility_status="Eligible" if (not missing_req and edu_status == "Eligible") else edu_status,
        score_breakdown={
            "semantic": round(semantic_sim * 100.0, 1),
            "required_skills": round(req_ratio * 100.0, 1),
            "preferred_skills": round(pref_ratio * 100.0, 1),
            "education": round(edu_score * 100.0, 1),
            "projects": round(project_score * 100.0, 1),
            "interests": round(interest_score * 100.0, 1),
            "weights": WEIGHTS,
        },
    )


def match_internships(
    profile: CandidateMatchRequest,
    store: InternshipVectorStore,
    top_k: int = 5,
) -> InternshipMatchResponse:
    """Query persistent ChromaDB with candidate profile and return ranked top-5 internship matches."""
    display_skills, candidate_keys = collect_candidate_skills(profile)
    if not candidate_keys:
        raise ValueError("Please provide at least one technical skill to match internships.")

    query_text = (
        f"Skills: {', '.join(display_skills)}. "
        f"Education: {profile.education}. "
        f"Projects: {', '.join(profile.projects)}. "
        f"Interests: {', '.join(profile.interests + profile.preferred_roles)}. "
        f"Experience: {profile.experience}."
    )

    collection = store.get_collection()
    total_roles = collection.count()
    if total_roles == 0:
        raise RuntimeError("ChromaDB collection 'cia_internship_roles' is empty. Seed roles first.")

    n_results = min(max(top_k * 2, 10), total_roles)
    query_res = collection.query(
        query_texts=[query_text],
        n_results=n_results,
        include=["metadatas", "distances"],
    )

    metas = (query_res.get("metadatas") or [[]])[0]
    distances = (query_res.get("distances") or [[]])[0]

    scored: List[InternshipMatchItem] = []
    for meta, dist in zip(metas, distances):
        if not meta or "payload_json" not in meta:
            continue
        role = InternshipRole.model_validate_json(meta["payload_json"])
        sim = cosine_distance_to_similarity(dist)
        scored.append(score_role(profile, candidate_keys, role, sim))

    scored.sort(key=lambda item: item.match_percentage, reverse=True)
    top_items = scored[:top_k]
    for idx, item in enumerate(top_items, start=1):
        item.rank = idx

    return InternshipMatchResponse(
        success=True,
        engine="chromadb_cosine_weighted_v1",
        total_roles_searched=total_roles,
        matches=top_items,
    )
