import os
from dotenv import load_dotenv

load_dotenv()


class Settings:
    """Environment-backed runtime settings (no hardcoded secrets)."""

    service_api_key: str = os.getenv("CREWAI_SERVICE_API_KEY", "").strip()
    groq_api_key: str = os.getenv("GROQ_API_KEY", "").strip()
    model: str = os.getenv("CREWAI_MODEL", "groq/llama-3.3-70b-versatile").strip()
    timeout_seconds: int = max(5, min(120, int(os.getenv("CREWAI_TIMEOUT_SECONDS", "45"))))
    port: int = int(os.getenv("PORT", "8010"))


settings = Settings()
