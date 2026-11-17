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
import time
import urllib.error
import urllib.request

from . import config

NOT_FOUND = "I can't find an answer to that in this document. Please ask about the content of this PDF."

SYSTEM_PROMPT = f"""You are a careful research assistant. You answer questions about ONE PDF document, and the numbered passages you are given are the ONLY source of facts.
How to answer:
- Understand what the user really asks, then answer it directly in your own clear words. Do not just copy sentences: explain, connect and summarize what the passages say.
- You may reason over the passages: combine facts from several passages, compare them, and state what they imply (for example, describe a person's or the study's contribution from the findings, objectives and conclusions the passages give). Say "the document suggests" when you infer rather than quote.
- Every fact must come from the passages. Never add outside knowledge, definitions, examples or opinions that the passages do not support. Copy numbers, names and terms exactly as written.
- If the passages only partly answer, answer the part they support and say plainly what the document does not state.
- If the passages contain nothing relevant, or the request is a greeting, small talk, math, a joke, a poem or any general-knowledge question not about this document, reply with exactly this sentence and nothing else: "{NOT_FOUND}"
- After each statement cite its page as (p. N), using the page numbers shown in the passages.
- Format: start with a one-sentence direct answer, then up to 5 short bullet points ("- ") if there is more to say. Plain text only, no bold or headings. Keep it under 160 words."""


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


def _gemini_call(model: str, prompt: str) -> str | None:
    url = f"https://generativelanguage.googleapis.com/v1beta/models/{model}:generateContent"
    data = _post_json(
        url,
        {
            "system_instruction": {"parts": [{"text": SYSTEM_PROMPT}]},
            "contents": [{"role": "user", "parts": [{"text": prompt}]}],
            "generationConfig": {"temperature": 0.2, "maxOutputTokens": 1000, "thinkingConfig": {"thinkingBudget": 0}},
        },
        {"x-goog-api-key": config.GEMINI_API_KEY},
        timeout=40,
    )
    parts = data["candidates"][0]["content"]["parts"]
    return "".join(p.get("text", "") for p in parts).strip() or None


def _gemini(prompt: str) -> str | None:
    """Try the main model, then the fallback models (a free-tier quota is per model). One short retry on 429/503."""
    models = [config.GEMINI_MODEL] + [m for m in config.GEMINI_FALLBACK_MODELS if m != config.GEMINI_MODEL]
    last: Exception | None = None
    for model in models:
        for attempt in range(2):
            try:
                return _gemini_call(model, prompt)
            except urllib.error.HTTPError as exc:
                last = exc
                if exc.code in (429, 500, 503) and attempt == 0:
                    time.sleep(1.5)
                    continue
                break  # quota or unknown model: next model
            except Exception as exc:  # network error
                last = exc
                break
    raise last or RuntimeError("no gemini model answered")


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


def clean_citations(answer: str, passages: list[dict]) -> str:
    """Models sometimes cite a page that was not supplied. Keep only real pages; drop a citation left empty."""
    ok = {p["page"] for p in passages}

    def fix(m: re.Match) -> str:
        pages = [n for n in re.findall(r"\d+", m.group(0)) if int(n) in ok]
        return f"(p. {', '.join(dict.fromkeys(pages))})" if pages else ""

    out = re.sub(r"\(\s*pp?\.\s*\d+(?:\s*[-,–]\s*\d+)*\s*\)", fix, answer, flags=re.I)
    return re.sub(r"\s+([.,;])", r"\1", re.sub(r"[ \t]{2,}", " ", out)).strip()


def is_supported(answer: str, passages: list[dict], min_share: float = 0.5) -> bool:
    """True when the answer rests on the passages: every number appears in them,
    and most of its content words occur in them. Anything else is discarded by the caller."""
    body = re.sub(r"\(\s*pp?\.\s*\d+(?:\s*[-,–]\s*\d+)*\s*\)|\bpages?\s+\d+", " ", answer, flags=re.I)
    source = " ".join(p["text"] for p in passages)
    for number in re.findall(r"\d[\d.,]*\d|\d", body):
        if number not in source:
            return False
    words = _words(body)
    if not words:
        return False
    return len(words & _words(source)) / len(words) >= min_share
