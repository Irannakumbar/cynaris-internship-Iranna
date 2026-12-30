import json
import os
from pathlib import Path
from typing import Dict, List, Optional

from app.schemas.internship_schema import InternshipRole

COLLECTION_NAME = "cia_internship_roles"
DEFAULT_PERSIST_DIR = os.getenv("CHROMA_PERSIST_DIR", "./chroma_data")
ROLES_DATA_FILE = Path(__file__).resolve().parents[2] / "data" / "internship_roles.json"


def load_seed_roles() -> List[InternshipRole]:
    """Load and validate the 20 realistic sample internship roles from JSON."""
    raw = json.loads(ROLES_DATA_FILE.read_text(encoding="utf-8"))
    return [InternshipRole.model_validate(item) for item in raw]


def role_to_document(role: InternshipRole) -> str:
    """Serialize role profile into a semantically rich searchable document."""
    return (
        f"Role: {role.role}. Category: {role.category}. "
        f"Description: {role.description} "
        f"Required skills: {', '.join(role.required_skills)}. "
        f"Preferred skills: {', '.join(role.preferred_skills)}. "
        f"Qualification: {role.qualification}. Experience: {role.experience}. "
        f"Work mode: {role.work_mode}. Location: {role.location}."
    )


def role_to_metadata(role: InternshipRole) -> Dict[str, str]:
    """Store structured metadata as ChromaDB-compatible scalar strings."""
    return {
        "role_id": role.role_id,
        "role": role.role,
        "company": role.company,
        "category": role.category,
        "duration": role.duration,
        "work_mode": role.work_mode,
        "location": role.location,
        "qualification": role.qualification,
        "experience": role.experience,
        "payload_json": role.model_dump_json(),
    }


class InternshipVectorStore:
    """Persistent ChromaDB wrapper for the cia_internship_roles collection (cosine metric)."""

    def __init__(self, persist_dir: str = DEFAULT_PERSIST_DIR):
        self.persist_dir = persist_dir
        self._collection = None

    def get_collection(self):
        if self._collection is not None:
            return self._collection

        import chromadb

        client = chromadb.PersistentClient(path=self.persist_dir)
        self._collection = client.get_or_create_collection(
            name=COLLECTION_NAME,
            metadata={"hnsw:space": "cosine", "description": "CIA Internship Role Profiles"},
        )
        return self._collection

    def seed_roles(self, roles: Optional[List[InternshipRole]] = None) -> Dict[str, int]:
        """Batch upsert role profiles safely (duplicate-free via unique role_id)."""
        items = roles if roles is not None else load_seed_roles()
        collection = self.get_collection()

        ids = [r.role_id for r in items]
        documents = [role_to_document(r) for r in items]
        metadatas = [role_to_metadata(r) for r in items]

        collection.upsert(ids=ids, documents=documents, metadatas=metadatas)
        return {"seeded": len(items), "total": collection.count()}

    def list_roles(self) -> List[InternshipRole]:
        collection = self.get_collection()
        result = collection.get(include=["metadatas"])
        roles: List[InternshipRole] = []
        for meta in result.get("metadatas") or []:
            if meta and "payload_json" in meta:
                roles.append(InternshipRole.model_validate_json(meta["payload_json"]))
        return sorted(roles, key=lambda r: r.role_id)

    def get_role(self, role_id: str) -> Optional[InternshipRole]:
        collection = self.get_collection()
        result = collection.get(ids=[role_id], include=["metadatas"])
        metas = result.get("metadatas") or []
        if metas and metas[0] and "payload_json" in metas[0]:
            return InternshipRole.model_validate_json(metas[0]["payload_json"])
        return None

    def delete_role(self, role_id: str) -> None:
        self.get_collection().delete(ids=[role_id])

    def health(self) -> Dict[str, object]:
        collection = self.get_collection()
        return {
            "ok": True,
            "collection": COLLECTION_NAME,
            "persist_dir": self.persist_dir,
            "role_count": collection.count(),
        }
