"""ChromaDB collection schema setup for CIA Career Intelligence Mode (W9D1).

Collection: cynaris_intern_profiles
Metadata fields:
  - candidate_id: Unique intern identifier (string)
  - skills: Normalized comma-separated skill list (string)
  - scores: JSON-encoded quiz/match score snapshot (string)
  - history: JSON-encoded recent milestone/review history (string)
"""

import json


COLLECTION_NAME = "cynaris_intern_profiles"

COLLECTION_SCHEMA = {
    "name": COLLECTION_NAME,
    "metadata": {
        "hnsw:space": "cosine",
        "description": "Vector store for CIA intern skill profiles, scores, and career history.",
    },
    "document_fields": ["candidate_id", "skills", "scores", "history"],
}


def build_profile_record(candidate_id: str, skills: list[str], scores: dict, history: list[dict]) -> dict:
    """Build a ChromaDB-ready upsert payload without exposing sensitive credentials."""
    clean_skills = sorted({s.strip().lower() for s in skills if s.strip()})
    document = (
        f"Candidate {candidate_id} | Skills: {', '.join(clean_skills)} | "
        f"Scores: {json.dumps(scores)} | History entries: {len(history)}"
    )
    return {
        "id": f"candidate_{candidate_id}",
        "document": document,
        "metadata": {
            "candidate_id": str(candidate_id),
            "skills": ", ".join(clean_skills),
            "scores": json.dumps(scores),
            "history": json.dumps(history[-10:]),
        },
    }


def init_collection(persist_path: str = "./chroma_data"):
    """Initialize or retrieve the persistent ChromaDB collection when chromadb is installed."""
    import chromadb  # Imported lazily so schema validation works without chromadb installed.

    client = chromadb.PersistentClient(path=persist_path)
    return client.get_or_create_collection(
        name=COLLECTION_NAME,
        metadata=COLLECTION_SCHEMA["metadata"],
    )


if __name__ == "__main__":
    print(json.dumps(COLLECTION_SCHEMA, indent=2))
