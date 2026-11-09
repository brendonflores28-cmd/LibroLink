"""LibroLink NLP service (FastAPI).

Run:  uvicorn app.main:app --port 8001
Docs: http://127.0.0.1:8001/docs

Only the Laravel backend calls this service. Every route except /health
requires the X-Api-Key header to match API_KEY.
"""
from __future__ import annotations

import re

from fastapi import Depends, FastAPI, File, Form, Header, HTTPException, UploadFile
from pydantic import BaseModel, Field

from . import config, embeddings, extract, llm, store, text

app = FastAPI(title="LibroLink NLP Service", version="1.0.0")
store.init()


def require_key(x_api_key: str | None = Header(default=None)) -> None:
    if config.API_KEY and x_api_key != config.API_KEY:
        raise HTTPException(status_code=401, detail="Invalid API key")


# ----- models -----

class AbstractIn(BaseModel):
    title: str
    abstract: str


class PagesIn(BaseModel):
    pages: list[str]


class SearchIn(BaseModel):
    query: str = Field(min_length=2, max_length=500)
    k: int = Field(default=50, ge=1, le=500)


class Turn(BaseModel):
    question: str
    answer: str


class AskIn(BaseModel):
    question: str = Field(min_length=3, max_length=1000)
    history: list[Turn] = []


OVERVIEW = re.compile(
    r"\b(about|summar\w*|overview|purpose|objective|aim|topic|gist|main idea|tl;?dr|explain (this|the) (paper|study|thesis)|what (is|does) (this|it|the)\b)",
    re.I,
)


AUTHORSHIP = re.compile(
    r"\b(authors?|written by|who (wrote|wrote this|made|authored|published)|researchers?|published (in|by|when)|journal|year published|affiliation|co-?authors?)\b",
    re.I,
)


INTENTS = [
    (re.compile(r"finding|result|conclu|outcome|discover", re.I), "results findings revealed showed indicated conclusion recommendation"),
    (re.compile(r"method|design|approach|procedure|instrument|sampl", re.I), "methodology research design instrument data gathering sampling statistical treatment"),
    (re.compile(r"respondent|participant|sample|population|subject", re.I), "respondents participants sample population selected"),
    (re.compile(r"problem|objective|purpose|aim", re.I), "statement of the problem objectives purpose of the study aimed to"),
    (re.compile(r"recommend|future|suggest", re.I), "recommendations future researchers suggested"),
]


def _extractive(question: str, passages: list[dict], overview: bool) -> str:
    """No LLM: answer with the 3 sentences that best match the question, each cited."""
    import numpy as np

    sentences: list[tuple[str, int]] = []
    for p in passages:
        for s in re.split(r"(?<=[.!?])\s+(?=[A-Z0-9“\"(])", re.sub(r"\s+", " ", p["text"])):
            s = s.strip()
            junk = re.search(r"https?://|doi\.org|\bpp?\.\s*\d|\(\d{4}\)\.|\d+\(\d+\),|Journal|ISSN|Copyright|\bet al\.", s)
            if 40 <= len(s) <= 400 and not junk and not re.match(r"^(Page \d|Table \d|Figure \d)", s):
                sentences.append((s, p["page"]))
    if not sentences:
        return llm.fallback(passages)

    if overview:
        picked = sentences[:3]
    else:
        hint = " ".join(extra for rx, extra in INTENTS if rx.search(question))
        query = embeddings.embed_one(f"{question} {hint}".strip())
        vectors = embeddings.embed([s for s, _ in sentences])
        scores = np.asarray(vectors) @ np.asarray(query)
        best = sorted(np.argsort(-scores)[:3])
        picked = [sentences[i] for i in best]

    body = " ".join(f"{s} (p. {page})" for s, page in picked)
    return body + "\n\n(Quoted from the paper. Add a Gemini key to get written answers.)"


# ----- helpers -----

def _index_text(record_id: int, title: str, abstract: str, pages: list[str]) -> dict:
    """Chunks, embeds and stores a record; returns keywords and summary."""
    store.save_record(record_id, title, abstract, embeddings.embed_one(f"{title}. {abstract}"))
    store.save_pages(record_id, pages)

    chunks = text.chunk_pages(pages, config.CHUNK_WORDS)
    if chunks:
        store.save_chunks(record_id, chunks, embeddings.embed([c["text"] for c in chunks]))

    # Keywords from the abstract plus the start of the body; summary from the abstract.
    body = " ".join(pages)[:20000]
    return {
        "pages": len(pages),
        "chunks": len(chunks),
        "keywords": text.keywords(f"{title}. {abstract} {body}", top=10),
        "summary": text.summary(abstract, max_sentences=2) or abstract[:300],
    }


# ----- routes -----

@app.get("/health")
def health() -> dict:
    return {"status": "ok", "llm": llm.provider() if llm.is_configured() else "fallback"}


@app.post("/records/{record_id}/index", dependencies=[Depends(require_key)])
async def index_pdf(record_id: int, file: UploadFile = File(...), title: str = Form(...), abstract: str = Form("")) -> dict:
    """Pipeline: PyMuPDF text, Tesseract OCR for scanned pages, chunks, embeddings, TextRank."""
    data = await file.read()
    try:
        pages, ocr_pages = extract.extract_pages(data)
    except Exception as exc:
        raise HTTPException(status_code=422, detail=f"Could not read the PDF: {exc}") from exc
    result = _index_text(record_id, title, abstract, pages)
    result["ocrPages"] = ocr_pages
    return result


@app.put("/records/{record_id}/abstract", dependencies=[Depends(require_key)])
def index_abstract(record_id: int, body: AbstractIn) -> dict:
    """For records without a PDF: search and related studies use the abstract only."""
    store.save_record(record_id, body.title, body.abstract, embeddings.embed_one(f"{body.title}. {body.abstract}"))
    return {
        "pages": 0,
        "chunks": 0,
        "keywords": text.keywords(f"{body.title}. {body.abstract}", top=10),
        "summary": text.summary(body.abstract, max_sentences=2) or body.abstract[:300],
    }


@app.get("/records/{record_id}/pages", dependencies=[Depends(require_key)])
def get_pages(record_id: int) -> dict:
    if not store.record_exists(record_id):
        raise HTTPException(status_code=404, detail="Record not indexed")
    return {"pages": store.get_pages(record_id)}


@app.put("/records/{record_id}/pages", dependencies=[Depends(require_key)])
def update_pages(record_id: int, body: PagesIn) -> dict:
    """OCR correction (FR-03): save the librarian's text and re-index."""
    record = store.get_record(record_id)
    if record is None:
        raise HTTPException(status_code=404, detail="Record not indexed")
    return _index_text(record_id, record["title"], record["abstract"], body.pages)


@app.delete("/records/{record_id}", dependencies=[Depends(require_key)])
def delete(record_id: int) -> dict:
    store.delete_record(record_id)
    return {"deleted": record_id}


@app.post("/search", dependencies=[Depends(require_key)])
def search(body: SearchIn) -> dict:
    """Hybrid search: meaning (cosine on the abstract) combined with exact words in title, abstract and full text.

    relevance = 1 - (1 - semantic) * (1 - exact), so a paper that is close in meaning OR contains the
    exact words scores high, and one that does both scores higher.
    """
    from . import lexical

    semantic = {r["record_id"]: r["score"] for r in store.search_records(embeddings.embed_one(body.query), 500)}
    exact = lexical.coverage(body.query)
    results = []
    for rid in set(semantic) | set(exact):
        sem = min(1.0, max(0.0, (semantic.get(rid, 0.0) - 0.12) / 0.5))
        lex = 0.95 * exact.get(rid, 0.0)
        score = 1 - (1 - sem) * (1 - lex)
        if score >= 0.2:
            results.append({"record_id": rid, "score": round(score, 4), "semantic": round(sem, 4), "exact": round(lex, 4)})
    results.sort(key=lambda r: -r["score"])
    return {"results": results[: body.k]}


@app.get("/records/{record_id}/related", dependencies=[Depends(require_key)])
def related(record_id: int, k: int = 5) -> dict:
    record = store.get_record(record_id)
    if record is None:
        return {"results": []}
    vector = embeddings.embed_one(f"{record['title']}. {record['abstract']}")
    return {"results": store.search_records(vector, k, exclude=record_id)}


@app.post("/records/{record_id}/ask", dependencies=[Depends(require_key)])
def ask(record_id: int, body: AskIn) -> dict:
    """Retrieval-augmented generation (Lewis et al., 2020) on one paper."""
    history = [t.model_dump() for t in body.history]

    # Short follow-ups ("what about the respondents?") borrow the previous question for retrieval.
    query = body.question
    if history and len(body.question.split()) < 6:
        query = f"{history[-1]['question']} {body.question}"

    hint = " ".join(extra for rx, extra in INTENTS if rx.search(body.question))
    ranked = store.top_chunks(record_id, embeddings.embed_one(query), config.TOP_K + (3 if hint else 0), f"{query} {hint}".strip())
    passages = [p for p in ranked if p["score"] >= config.MIN_SCORE]
    overview = bool(OVERVIEW.search(body.question))

    record = store.get_record(record_id)
    if AUTHORSHIP.search(body.question):
        # Authors, journal and year are on the first page, which similarity search rarely ranks for these questions.
        pages = store.get_pages(record_id)
        first = re.sub(r"\s+", " ", pages[0]).strip()[:1800] if pages else ""
        if first:
            front = [{"page": 1, "text": first, "score": 1.0}]
            sources = [{"page": 1, "text": first[:500], "score": 1.0}]
            written = llm.answer(body.question, front, history)
            listed = re.search(r"Authors?:\s*([^()]+?)\s*\(([^)]+)\)", (record or {}).get("abstract", ""))
            if written is None and listed:
                answer = f"Author(s): {listed.group(1)}. Published in {listed.group(2)}."
                return {"answer": answer, "sources": sources, "answered_by_llm": False, "found": True}
            if written is None:
                answer = "The author details are on the first page of the paper (p. 1):\n- “" + first[:600].rsplit(" ", 1)[0] + "…”"
                return {"answer": answer, "sources": sources, "answered_by_llm": False, "found": True}
            found = written.strip() != llm.NOT_FOUND
            return {"answer": written, "sources": sources if found else [], "answered_by_llm": True, "found": found}

    if record and record.get("abstract"):
        # Broad questions ("what is this about?") are answered from the title and abstract.
        head = {"page": 1, "text": f"Title: {record['title']}. Abstract: {record['abstract']}"[:1500], "score": 1.0}
        if record["abstract"]:
            passages = [head] + (passages or ranked[:2])
    if not passages and ranked and ranked[0]["score"] >= config.WEAK_SCORE:
        passages = ranked[:2]

    if not passages:
        return {"answer": llm.NOT_FOUND, "sources": [], "answered_by_llm": False, "found": False}

    sources = [{"page": p["page"], "text": p["text"][:500], "score": p["score"]} for p in passages]
    written = llm.answer(body.question, passages, history)

    if written is None:
        return {"answer": _extractive(body.question, passages, overview), "sources": sources, "answered_by_llm": False, "found": True}

    found = written.strip() != llm.NOT_FOUND
    return {"answer": written, "sources": sources if found else [], "answered_by_llm": True, "found": found}
