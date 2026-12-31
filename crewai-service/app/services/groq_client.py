import json
import re
from typing import Callable, Optional

import httpx

from app.config.settings import settings


def parse_llm_json(raw_text: str) -> dict:
    """Safely parse JSON object returned by Groq (strips markdown fences if present)."""
    if not isinstance(raw_text, str) or not raw_text.strip():
        raise ValueError("Groq returned empty output.")

    candidate = raw_text.strip()
    fence = re.search(r"```(?:json)?\s*([\s\S]*?)```", candidate, flags=re.IGNORECASE)
    if fence:
        candidate = fence.group(1).strip()

    try:
        parsed = json.loads(candidate)
    except json.JSONDecodeError:
        start = candidate.find("{")
        end = candidate.rfind("}")
        if start >= 0 and end > start:
            parsed = json.loads(candidate[start : end + 1])
        else:
            raise ValueError("Groq output is not valid JSON.")

    if not isinstance(parsed, dict):
        raise ValueError("Expected JSON object from Groq.")
    return parsed


def call_groq_json(
    system_prompt: str,
    user_prompt: str,
    transport: Optional[Callable[[str, str], str]] = None,
) -> dict:
    """Call Groq Chat Completions API and return parsed JSON without leaking secrets."""
    if transport is not None:
        return parse_llm_json(transport(system_prompt, user_prompt))

    if not settings.groq_api_key:
        raise RuntimeError("GROQ_API_KEY is not configured.")

    model = settings.model.replace("groq/", "", 1)
    url = "https://api.groq.com/openai/v1/chat/completions"
    headers = {
        "Authorization": f"Bearer {settings.groq_api_key}",
        "Content-Type": "application/json",
    }
    body = {
        "model": model,
        "temperature": 0.25,
        "response_format": {"type": "json_object"},
        "messages": [
            {"role": "system", "content": system_prompt},
            {"role": "user", "content": user_prompt},
        ],
    }

    with httpx.Client(timeout=settings.timeout_seconds) as client:
        res = client.post(url, headers=headers, json=body)
        if res.status_code == 429:
            raise RuntimeError("Groq API rate limit exceeded.")
        if res.status_code >= 400:
            raise RuntimeError(f"Groq API request failed (HTTP {res.status_code}).")
        data = res.json()
        content = data["choices"][0]["message"]["content"]
        return parse_llm_json(content)
