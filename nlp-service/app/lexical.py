"""Exact-word matching used together with the embeddings (hybrid search).

Embeddings are good at meaning but weak at rare names such as "eSwine", so a query word
that appears in the title, abstract or full text of a paper counts as a strong match.
"""
from __future__ import annotations

import math
import re
from collections import Counter

STOP = set(
    "a an and are as at be by for from how in into is it its of on or that the their this to was were what when where which who why with about does did do study paper research".split()
)
_cache: dict | None = None


def tokens(text: str) -> list[str]:
    out = []
    for w in re.findall(r"[a-z0-9]+", (text or "").lower()):
        if w in STOP or len(w) < 2:
            continue
        if len(w) > 3 and w.endswith("s") and not w.endswith("ss"):
            w = w[:-1]
        out.append(w)
    return out


def reset() -> None:
    global _cache
    _cache = None


def _build() -> dict:
    from . import store

    docs: dict[int, dict] = {}
    df: Counter = Counter()
    with store.connect() as conn:
        for r in conn.execute("SELECT id, title, abstract FROM records").fetchall():
            docs[r["id"]] = {"title": set(tokens(r["title"])), "abstract": set(tokens(r["abstract"])), "body": Counter()}
        for r in conn.execute("SELECT record_id, text FROM pages").fetchall():
            if r["record_id"] in docs:
                docs[r["record_id"]]["body"].update(tokens(r["text"]))
    for d in docs.values():
        df.update(d["title"] | d["abstract"] | set(d["body"]))
    return {"docs": docs, "df": df, "n": max(1, len(docs))}


def _index() -> dict:
    global _cache
    if _cache is None:
        _cache = _build()
    return _cache


def coverage(query: str) -> dict[int, float]:
    """0..1 per record: how much of the query is found as exact words (title > abstract > full text)."""
    terms = list(dict.fromkeys(tokens(query)))
    if not terms:
        return {}
    idx = _index()
    n, df = idx["n"], idx["df"]
    weights = {t: 0.4 + math.log((n + 1) / (df.get(t, 0) + 0.5)) for t in terms}
    total = sum(weights.values())
    out: dict[int, float] = {}
    for rid, d in idx["docs"].items():
        got = 0.0
        for t in terms:
            if t in d["title"]:
                s = 1.0
            elif t in d["abstract"]:
                s = 0.85
            elif d["body"].get(t):
                s = 0.45 + 0.15 * min(1.0, d["body"][t] / 5)
            else:
                s = 0.0
            got += weights[t] * s
        if got:
            out[rid] = got / total
    return out


def chunk_bonus(query: str, text: str) -> float:
    """0..1: share of the query words that occur in one passage."""
    terms = set(tokens(query))
    if not terms:
        return 0.0
    words = set(tokens(text))
    return len(terms & words) / len(terms)
