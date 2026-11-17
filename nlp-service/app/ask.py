"""Ask-the-PDF: answers come ONLY from the selected PDF.

1. Greetings, small talk, math and creative requests get the fixed message without any search.
2. The best passages of the PDF are retrieved with similarity scores. If the best score is below
   ASK_MIN_SCORE the fixed message is returned and no answer is written.
3. With an LLM key the model is told to answer only from the supplied passages and an answer that
   the passages do not support is discarded (fixed message). Without a key the matching passages
   themselves are shown, under "Matching passages from the PDF".
"""
from __future__ import annotations

import re

import numpy as np

from . import config, embeddings, lexical, llm, store

NOT_FOUND = llm.NOT_FOUND  # "I can't find an answer to that in this document. Please ask about the content of this PDF."

SMALL_TALK = re.compile(
    r"^\s*(hi+|hello+|hey+|yo|good\s+(morning|afternoon|evening|day)|thanks?(\s+you)?|thank\s+you|bye|goodbye|ok(ay)?|"
    r"how\s+are\s+you.*|how'?s\s+it\s+going.*|what'?s\s+up.*|who\s+are\s+you.*|what('s|\s+is)\s+your\s+name.*|are\s+you\s+(a\s+)?(bot|ai|human).*|"
    r"magandang\s+\w+|kumusta.*|salamat.*)\W*$",
    re.I,
)
MATH = re.compile(
    r"^[\s\d+\-*/x×÷^().,=%?]+$|\b(what('s|\s+is)|calculate|compute|solve)\s+[\d(][\d\s+\-*/x×÷^().,%]*\??\s*$",
    re.I,
)
CREATIVE = re.compile(
    r"\b(write|compose|create|make|generate|draft)\b[^.?!]{0,40}\b(poem|poetry|story|song|lyrics|essay|joke|haiku|code|program|script|email|letter|speech|rap)\b"
    r"|\b(tell|say)\s+(me\s+)?(a\s+)?(joke|story|riddle)\b|\bsing\b",
    re.I,
)
OVERVIEW = re.compile(
    r"\b(summar\w*|overview|tl;?dr|main idea|gist|"
    r"what('s|\s+is)\s+(this|the)\s+(paper|study|thesis|research|document|pdf|article|text)\s+(all\s+)?about|"
    r"what\s+is\s+this\s+about|what\s+does\s+(this|the)\s+(paper|study|thesis|research|document|pdf|article)\s+(say|discuss|cover)|"
    r"purpose\s+of\s+(this|the)\s+(study|paper|research)|objectives?\s+of\s+(this|the)\s+(study|paper|research))\b",
    re.I,
)
AUTHORSHIP = re.compile(
    r"\b(who\s+(wrote|authored|published|made)\s+(this|the)\s+(study|paper|thesis|research|document|pdf|article)|authors?\s+of\s+(this|the)|"
    r"who\s+(is|are)\s+the\s+(authors?|researchers?|writers?)|written\s+by|(this|the)\s+(study|paper|thesis)'?s?\s+authors?)\b",
    re.I,
)
INTENTS = [
    (re.compile(r"finding|result|conclu|outcome|discover", re.I), "results findings revealed showed indicated conclusion recommendation"),
    (re.compile(r"method|design|approach|procedure|instrument|sampl", re.I), "methodology research design instrument data gathering sampling statistical treatment"),
    (re.compile(r"respondent|participant|sample|population|subject", re.I), "respondents participants sample population selected"),
    (re.compile(r"problem|objective|purpose|aim", re.I), "statement of the problem objectives purpose of the study aimed to"),
    (re.compile(r"recommend|future|suggest", re.I), "recommendations future researchers suggested"),
    (re.compile(r"contribut|significan|importan|impact|implication|benefit|role of|usefulness", re.I), "contribution significance of the study benefits objectives results conclusion recommendation"),
    (re.compile(r"\bwhere\b|location|conducted|place", re.I), "located in barangays municipality province city study area locale site"),
]
# Words that make a question a question but say nothing about the topic: never counted as "missing from the PDF".
GENERIC = set("""much many long often kind type used use conducted took take part address addresses addressed researchers researcher
authors author mention mentioned say says said tell find found give gave list main most main main different difference""".split())


def refused() -> dict:
    return {"answer": NOT_FOUND, "sources": [], "answered_by_llm": False, "found": False}


def is_off_topic(question: str) -> bool:
    """Greetings, small talk, arithmetic and creative-writing requests are never about the PDF."""
    q = question.strip()
    return bool(SMALL_TALK.match(q) or MATH.search(q) or CREATIVE.search(q))


def _sentences(passages: list[dict]) -> list[tuple[str, int]]:
    out: list[tuple[str, int]] = []
    for p in passages:
        for s in re.split(r"(?<=[.!?])\s+(?=[A-Z0-9“\"(])", re.sub(r"\s+", " ", p["text"])):
            s = s.strip()
            junk = re.search(r"https?://|doi\.org|\bpp?\.\s*\d|\(\d{4}\)\.|\d+\(\d+\),|ISSN|Copyright", s)
            if 25 <= len(s) <= 400 and not junk:
                out.append((s, p["page"]))
    return out


def extractive(question: str, passages: list[dict], overview: bool) -> str:
    """No LLM: show the PDF's own sentences that best match the question, each with its page."""
    sentences = _sentences(passages)
    if not sentences:
        sentences = [(re.sub(r"\s+", " ", p["text"])[:500].rsplit(" ", 1)[0] + "…", p["page"]) for p in passages[:3]]
        picked = sentences
    elif overview:
        picked = sentences[:3]
    else:
        hint = " ".join(extra for rx, extra in INTENTS if rx.search(question))
        query = embeddings.embed_one(f"{question} {hint}".strip())
        scores = np.asarray(embeddings.embed([s for s, _ in sentences])) @ np.asarray(query)
        scores = scores + 0.3 * np.array([lexical.chunk_bonus(f"{question} {hint}", s) for s, _ in sentences])
        picked = [sentences[i] for i in sorted(np.argsort(-scores)[:3])]
    return "Matching passages from the PDF:\n" + "\n".join(f"- “{s}” (p. {page})" for s, page in picked)


def _windows(text: str) -> list[str]:
    """One- and two-sentence windows of a passage: a question matches a sentence better than a 300-word page."""
    sents = [x.strip() for x in re.split(r"(?<=[.!?])\s+", re.sub(r"\s+", " ", text)) if len(x.strip()) > 15]
    return sents + [f"{a} {b}" for a, b in zip(sents, sents[1:])]


def _rescore(question_vector: np.ndarray, ranked: list[dict]) -> list[dict]:
    """Passage score = best of (page-level cosine, best sentence-window cosine) + 0.3 * exact-word share."""
    top = ranked[:5]
    texts = [(i, w) for i, p in enumerate(top) for w in _windows(p["text"])]
    if texts:
        sims = embeddings.embed([w for _, w in texts]) @ question_vector
        for (i, _), sim in zip(texts, sims):
            top[i]["sent"] = max(top[i].get("sent", 0.0), float(sim))
    for p in top:
        p["cos"] = round(max(p["cos"], p.get("sent", 0.0)), 4)
        p["score"] = round(p["cos"] + 0.3 * p["lex"], 4)
    return sorted(top, key=lambda p: -p["score"])


def _missing_terms(question: str, pages: list[str]) -> float:
    """Share of the question's topic words that appear nowhere in the PDF (prefix match, so "recommend" finds "recommendations")."""
    terms = [t for t in dict.fromkeys(lexical.tokens(question)) if t not in GENERIC]
    if not terms:
        return 0.0
    vocab = set(lexical.tokens(" ".join(pages)))
    prefixes = {w[:5] for w in vocab if len(w) >= 5}
    missing = [t for t in terms if t not in vocab and not (len(t) >= 5 and t[:5] in prefixes)]
    return len(missing) / len(terms)


def answer(record_id: int, question: str, history: list[dict]) -> dict:
    if is_off_topic(question):
        return refused()

    pages = store.get_pages(record_id)
    chunks, _ = store.get_chunks(record_id)
    if not chunks:
        return refused()

    overview = bool(OVERVIEW.search(question))
    authorship = bool(AUTHORSHIP.search(question))

    if overview or authorship:
        # Broad questions are answered from the opening of the PDF itself (title page, abstract, introduction).
        if authorship:
            first = re.sub(r"\s+", " ", pages[0]).strip()[:1800] if pages else ""
            passages = [{"page": 1, "text": first, "score": 1.0}] if first else []
        else:
            passages = [dict(c, score=1.0) for c in chunks[:3]]
        if not passages:
            return refused()
    else:
        # Short follow-ups ("what about the respondents?") borrow the previous question for retrieval.
        query = question
        if history and len(question.split()) < 6:
            query = f"{history[-1]['question']} {question}"
        hint = " ".join(extra for rx, extra in INTENTS if rx.search(question))
        vector = embeddings.embed_one(f"{query} {hint}".strip())
        ranked = store.top_chunks(record_id, vector, config.TOP_K + 3, f"{query} {hint}".strip())
        if not ranked:
            return refused()
        ranked = _rescore(vector, ranked) + ranked[5:]
        if ranked[0]["score"] < config.ASK_MIN_SCORE:
            return refused()
        # The question names things the PDF never mentions (a product, a place, a person): not answerable from it.
        if _missing_terms(question, pages) >= config.ASK_MAX_MISSING and ranked[0]["cos"] < config.ASK_STRONG_COS:
            return refused()
        floor = ranked[0]["score"] * config.ASK_PASSAGE_RATIO
        passages = [p for p in ranked if p["score"] >= max(floor, config.ASK_MIN_SCORE * 0.8)][: config.TOP_K]
        # A person or the study's own contribution: the title page names who did what, so give the writer page 1 too.
        if pages and re.search(r"contribut|who|author|researcher|role", question, re.I) and all(p["page"] != 1 for p in passages):
            passages.append({"page": 1, "text": re.sub(r"\s+", " ", pages[0]).strip()[:1500], "score": ranked[0]["score"]})

    sources = [{"page": p["page"], "text": p["text"][:500], "score": p["score"]} for p in passages]
    written = llm.answer(question, passages, history)

    if written is None:  # no key, or the provider failed: show the PDF's own passages
        return {"answer": extractive(question, passages, overview), "sources": sources, "answered_by_llm": False, "found": True}

    written = llm.clean_citations(written, passages)
    if written.strip() == NOT_FOUND or not llm.is_supported(written, passages):
        return refused()
    return {"answer": written, "sources": sources, "answered_by_llm": True, "found": True}
