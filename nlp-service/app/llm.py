"""Answer writing with an LLM, limited to the retrieved passages (RAG).

Providers (LLM_PROVIDER in .env):
  gemini  - Google Gemini API, free tier (key from https://aistudio.google.com/apikey)
  bedrock - Amazon Bedrock (AWS keys)
  ollama  - a model running on this computer with Ollama (no internet, no key)

If the provider is not configured or fails, `answer` returns None and the
caller falls back to showing the best passages (Reliability NFR).
"""
from __future__ import annotations

import json
import os
import urllib.request

from . import config

NOT_FOUND = "This paper does not discuss that."

SYSTEM_PROMPT = f"""You answer questions about one research paper for university students.
Rules:
- Use ONLY the numbered passages given. Never use outside knowledge.
- The first passage may be the paper's title and abstract. Use it for broad questions such as "what is this about?" or "summarize it".
- After each statement, cite the page it came from as (p. N).
- Answer questions about the paper's topic, problem, method, respondents, results and conclusion whenever the passages support it, even partly. Say what is known and what is not.
- Only if the passages have nothing relevant, reply exactly: "{NOT_FOUND}"
- Write plain, clear English in at most 6 sentences. Do not invent numbers, names or results."""


def provider() -> str:
    return config.LLM_PROVIDER


def is_configured() -> bool:
    if provider() == "gemini":
        return bool(config.GEMINI_API_KEY)
    if provider() == "bedrock":
        return bool(os.getenv("AWS_ACCESS_KEY_ID") or os.getenv("AWS_PROFILE"))
    if provider() == "ollama":
        return True
    return False


def build_prompt(question: str, passages: list[dict], history: list[dict]) -> str:
    lines = []
    if history:
        lines.append("Earlier in this conversation:")
        for turn in history[-4:]:
            lines.append(f"Q: {turn.get('question', '')}")
            lines.append(f"A: {turn.get('answer', '')}")
        lines.append("")
    lines.append("Passages from the paper:")
    for i, p in enumerate(passages, start=1):
        lines.append(f"[{i}] (page {p['page']}) {p['text']}")
    lines.append("")
    lines.append(f"Question: {question}")
    return "\n".join(lines)


def _post_json(url: str, body: dict, headers: dict, timeout: int = 60) -> dict:
    request = urllib.request.Request(
        url,
        data=json.dumps(body).encode("utf-8"),
        headers={"Content-Type": "application/json", **headers},
        method="POST",
    )
    with urllib.request.urlopen(request, timeout=timeout) as response:
        return json.loads(response.read().decode("utf-8"))


def _gemini(prompt: str) -> str | None:
    url = f"https://generativelanguage.googleapis.com/v1beta/models/{config.GEMINI_MODEL}:generateContent"
    data = _post_json(
        url,
        {
            "system_instruction": {"parts": [{"text": SYSTEM_PROMPT}]},
            "contents": [{"role": "user", "parts": [{"text": prompt}]}],
            "generationConfig": {"temperature": 0.2, "maxOutputTokens": 900, "thinkingConfig": {"thinkingBudget": 0}},
        },
        {"x-goog-api-key": config.GEMINI_API_KEY},
        timeout=40,
    )
    parts = data["candidates"][0]["content"]["parts"]
    return "".join(p.get("text", "") for p in parts).strip() or None


def _bedrock(prompt: str) -> str | None:
    import boto3

    client = boto3.client("bedrock-runtime", region_name=config.AWS_REGION)
    response = client.converse(
        modelId=config.BEDROCK_MODEL_ID,
        system=[{"text": SYSTEM_PROMPT}],
        messages=[{"role": "user", "content": [{"text": prompt}]}],
        inferenceConfig={"maxTokens": 600, "temperature": 0.2},
    )
    parts = response["output"]["message"]["content"]
    return "".join(p.get("text", "") for p in parts).strip() or None


def _ollama(prompt: str) -> str | None:
    data = _post_json(
        f"{config.OLLAMA_URL.rstrip('/')}/api/chat",
        {
            "model": config.OLLAMA_MODEL,
            "stream": False,
            "options": {"temperature": 0.2},
            "messages": [
                {"role": "system", "content": SYSTEM_PROMPT},
                {"role": "user", "content": prompt},
            ],
        },
        {},
        timeout=180,
    )
    return (data.get("message", {}).get("content") or "").strip() or None


def answer(question: str, passages: list[dict], history: list[dict]) -> str | None:
    if not is_configured():
        return None
    prompt = build_prompt(question, passages, history)
    try:
        return {"gemini": _gemini, "bedrock": _bedrock, "ollama": _ollama}[provider()](prompt)
    except Exception as exc:  # network error, bad key, quota reached, model not found
        print(f"[llm] {provider()} failed: {exc}")
        return None


def fallback(passages: list[dict]) -> str:
    """Extractive answer used when the LLM is unavailable."""
    lines = ["The AI writer is not available right now, so here are the passages from this paper that best match your question:"]
    for p in passages[:3]:
        snippet = p["text"][:350].rsplit(" ", 1)[0]
        lines.append(f"- “{snippet}…” (p. {p['page']})")
    return "\n".join(lines)
