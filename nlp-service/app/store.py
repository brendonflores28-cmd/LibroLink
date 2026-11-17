"""Storage for page text, chunks and embeddings (SQLite) plus vector search.

Record-level vectors (title + abstract) answer "find related PDFs"; chunk
vectors answer questions about one paper. Vectors are normalized, so a dot
product equals cosine similarity. FAISS is used when installed; otherwise the
same search runs with numpy.
"""
from __future__ import annotations

import sqlite3
import threading

import numpy as np

from . import config

DB_PATH = config.STORAGE_DIR / "librolink_nlp.db"
_lock = threading.Lock()
_record_cache: dict | None = None


def connect() -> sqlite3.Connection:
    conn = sqlite3.connect(DB_PATH, check_same_thread=False)
    conn.row_factory = sqlite3.Row
    return conn


def init() -> None:
    with connect() as conn:
        conn.executescript(
            """
            CREATE TABLE IF NOT EXISTS records (
                id INTEGER PRIMARY KEY,
                title TEXT NOT NULL,
                abstract TEXT NOT NULL,
                embedding BLOB NOT NULL
            );
            CREATE TABLE IF NOT EXISTS pages (
                record_id INTEGER NOT NULL,
                page INTEGER NOT NULL,
                text TEXT NOT NULL,
                PRIMARY KEY (record_id, page)
            );
            CREATE TABLE IF NOT EXISTS chunks (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                record_id INTEGER NOT NULL,
                page INTEGER NOT NULL,
                position INTEGER NOT NULL,
                text TEXT NOT NULL,
                embedding BLOB NOT NULL
            );
            CREATE INDEX IF NOT EXISTS chunks_record ON chunks(record_id);
            """
        )
        # Search fields added later: author names and keywords of each record.
        columns = {row["name"] for row in conn.execute("PRAGMA table_info(records)").fetchall()}
        for column in ("authors", "keywords"):
            if column not in columns:
                conn.execute(f"ALTER TABLE records ADD COLUMN {column} TEXT NOT NULL DEFAULT ''")


def _to_blob(vector: np.ndarray) -> bytes:
    return np.asarray(vector, dtype=np.float32).tobytes()


def _from_blob(blob: bytes) -> np.ndarray:
    return np.frombuffer(blob, dtype=np.float32)


def _invalidate() -> None:
    global _record_cache
    _record_cache = None
    from . import hybrid, lexical

    lexical.reset()
    hybrid.reset()


# ----- writes -----

def save_record(record_id: int, title: str, abstract: str, vector: np.ndarray, authors: str | None = None) -> None:
    """Insert or update a record. `authors` (names, for the search index) is kept as it is when not given."""
    with _lock, connect() as conn:
        conn.execute(
            "INSERT INTO records (id, title, abstract, embedding, authors) VALUES (?, ?, ?, ?, ?) "
            "ON CONFLICT(id) DO UPDATE SET title=excluded.title, abstract=excluded.abstract, embedding=excluded.embedding, "
            "authors=CASE WHEN ? IS NULL THEN records.authors ELSE excluded.authors END",
            (record_id, title, abstract, _to_blob(vector), authors or "", authors),
        )
    _invalidate()


def save_keywords(record_id: int, keywords: str) -> None:
    with _lock, connect() as conn:
        conn.execute("UPDATE records SET keywords = ? WHERE id = ?", (keywords, record_id))
    _invalidate()


def save_pages(record_id: int, pages: list[str]) -> None:
    with _lock, connect() as conn:
        conn.execute("DELETE FROM pages WHERE record_id = ?", (record_id,))
        conn.executemany(
            "INSERT INTO pages (record_id, page, text) VALUES (?, ?, ?)",
            [(record_id, i, text or "") for i, text in enumerate(pages, start=1)],
        )
    _invalidate()


def save_chunks(record_id: int, chunks: list[dict], vectors: np.ndarray) -> None:
    with _lock, connect() as conn:
        conn.execute("DELETE FROM chunks WHERE record_id = ?", (record_id,))
        conn.executemany(
            "INSERT INTO chunks (record_id, page, position, text, embedding) VALUES (?, ?, ?, ?, ?)",
            [(record_id, c["page"], c["position"], c["text"], _to_blob(v)) for c, v in zip(chunks, vectors)],
        )
    _invalidate()


def delete_record(record_id: int) -> None:
    with _lock, connect() as conn:
        for table, column in (("records", "id"), ("pages", "record_id"), ("chunks", "record_id")):
            conn.execute(f"DELETE FROM {table} WHERE {column} = ?", (record_id,))
    _invalidate()


# ----- reads -----

def record_exists(record_id: int) -> bool:
    with connect() as conn:
        return conn.execute("SELECT 1 FROM records WHERE id = ?", (record_id,)).fetchone() is not None


def get_record(record_id: int) -> dict | None:
    with connect() as conn:
        row = conn.execute("SELECT id, title, abstract, authors, keywords FROM records WHERE id = ?", (record_id,)).fetchone()
        return dict(row) if row else None


def get_pages(record_id: int) -> list[str]:
    with connect() as conn:
        rows = conn.execute("SELECT text FROM pages WHERE record_id = ? ORDER BY page", (record_id,)).fetchall()
        return [r["text"] for r in rows]


def get_chunks(record_id: int) -> tuple[list[dict], np.ndarray]:
    with connect() as conn:
        rows = conn.execute(
            "SELECT page, position, text, embedding FROM chunks WHERE record_id = ? ORDER BY position",
            (record_id,),
        ).fetchall()
    chunks = [{"page": r["page"], "position": r["position"], "text": r["text"]} for r in rows]
    vectors = np.vstack([_from_blob(r["embedding"]) for r in rows]) if rows else np.zeros((0, 0), dtype=np.float32)
    return chunks, vectors


def _records_matrix() -> tuple[list[int], np.ndarray, object | None]:
    """All record vectors, cached until the next write. Builds a FAISS index when available."""
    global _record_cache
    if _record_cache is None:
        with connect() as conn:
            rows = conn.execute("SELECT id, embedding FROM records ORDER BY id").fetchall()
        ids = [r["id"] for r in rows]
        matrix = np.vstack([_from_blob(r["embedding"]) for r in rows]).astype(np.float32) if rows else np.zeros((0, 0), dtype=np.float32)
        index = None
        if rows:
            try:
                import faiss

                index = faiss.IndexFlatIP(matrix.shape[1])
                index.add(matrix)
            except ImportError:
                index = None
        _record_cache = {"ids": ids, "matrix": matrix, "index": index}
    return _record_cache["ids"], _record_cache["matrix"], _record_cache["index"]


def search_records(vector: np.ndarray, k: int, exclude: int | None = None) -> list[dict]:
    """Cosine similarity between the query and every record, best first."""
    ids, matrix, index = _records_matrix()
    if not ids:
        return []
    query = np.asarray(vector, dtype=np.float32).reshape(1, -1)
    limit = min(len(ids), k + (1 if exclude is not None else 0))
    if index is not None:
        scores, positions = index.search(query, limit)
        pairs = zip(positions[0].tolist(), scores[0].tolist())
    else:
        sims = matrix.dot(query[0])
        order = np.argsort(-sims)[:limit]
        pairs = ((int(i), float(sims[i])) for i in order)
    results = [{"record_id": ids[i], "score": round(float(s), 4)} for i, s in pairs if i >= 0 and ids[i] != exclude]
    return results[:k]


def top_chunks(record_id: int, vector: np.ndarray, k: int, query: str = "") -> list[dict]:
    """The k passages of one record closest to the question.

    Each passage carries `cos` (meaning), `lex` (share of the question's words found in it, 0..1)
    and `score` = cos + 0.3 * lex, the number the Ask-the-PDF threshold is applied to.
    """
    from . import lexical

    chunks, vectors = get_chunks(record_id)
    if not chunks:
        return []
    cos = vectors.dot(np.asarray(vector, dtype=np.float32))
    lex = np.array([lexical.chunk_bonus(query, c["text"]) if query else 0.0 for c in chunks], dtype=np.float32)
    sims = cos + 0.3 * lex
    order = np.argsort(-sims)[:k]
    return [dict(chunks[i], score=round(float(sims[i]), 4), cos=round(float(cos[i]), 4), lex=round(float(lex[i]), 4)) for i in order]
