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
import re
import urllib.request

from . import config

NOT_FOUND = "I can't find an answer to that in this document. Please ask about the content of this PDF."

SYSTEM_PROMPT = f"""You answer questions about ONE PDF document, using only the numbered passages given to you.
Rules:
- Answer ONLY from the supplied passages. Never use outside knowledge, even for common facts, math, definitions or general questions.
- If the passages do not contain the answer, reply with exactly this sentence and nothing else: "{NOT_FOUND}"
- Greetings, small talk, math, jokes, poems and any request that is not about the content of the document: reply with exactly that same sentence.
- After each statement, cite the page it came from as (p. N), using the page numbers shown in the passages.
- Copy numbers, names and terms exactly as written in the passages. Do not invent or guess anything.
- Write plain, clear English in at most 6 sentences."""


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
            "generationConfig": {"temperature": 0.1, "maxOutputTokens": 900, "thinkingConfig": {"thinkingBudget": 0}},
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
        inferenceConfig={"maxTokens": 600, "temperature": 0.1},
    )
    parts = response["output"]["message"]["content"]
    return "".join(p.get("text", "") for p in parts).strip() or None


def _ollama(prompt: str) -> str | None:
    data = _post_json(
        f"{config.OLLAMA_URL.rstrip('/')}/api/chat",
        {
            "model": config.OLLAMA_MODEL,
            "stream": False,
            "options": {"temperature": 0.1},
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


_STOP = set("""the and for are was were that this with from have has had not but its their they them which who whom what when where while
will would could should can may might into than then there these those such also been being does did done about over under only more most
some any each both other another between during after before because however therefore according study document paper pdf page pages""".split())


def _words(text: str) -> set[str]:
    out = set()
    for w in re.findall(r"[a-z0-9][a-z0-9.\-']*", text.lower()):
        w = w.strip(".-'")
        if len(w) > 3 and w not in _STOP:
            out.add(w[:-1] if w.endswith("s") and len(w) > 4 else w)
    return out


def is_supported(answer: str, passages: list[dict], min_share: float = 0.6) -> bool:
    """True when the answer rests on the passages: every cited page was supplied, every number appears in them,
    and most of its content words occur in them. Anything else is discarded by the caller."""
    cited = {int(a or b) for a, b in re.findall(r"\(\s*pp?\.\s*(\d+)|\bpages?\s+(\d+)", answer, re.I)}
    if cited and not cited <= {p["page"] for p in passages}:
        return False
    body = re.sub(r"\(\s*pp?\.\s*\d+(?:\s*[-,–]\s*\d+)*\s*\)|\bpages?\s+\d+", " ", answer, flags=re.I)
    source = " ".join(p["text"] for p in passages)
    for number in re.findall(r"\d[\d.,]*\d|\d", body):
        if number not in source:
            return False
    words = _words(body)
    if not words:
        return False
    return len(words & _words(source)) / len(words) >= min_share
