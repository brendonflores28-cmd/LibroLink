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

from . import ask, biblio, config, embeddings, extract, llm, store, text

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
    try:  # title, authors, year ... exactly as printed in the PDF, for the citation generator
        result["citation"] = biblio.extract(data, pages)
    except Exception as exc:  # a strange layout must never stop the indexing
        print(f"[biblio] could not read the title page of record {record_id}: {exc}")
        result["citation"] = {}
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
def ask_record(record_id: int, body: AskIn) -> dict:
    """Retrieval-augmented answer (Lewis et al., 2020) from one PDF only; see app/ask.py."""
    return ask.answer(record_id, body.question, [t.model_dump() for t in body.history])
