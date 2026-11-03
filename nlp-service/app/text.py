"""Text cleaning, chunking and TextRank keywords and summary.

Pure Python + numpy, so these parts can be tested without the ML models.
"""
from __future__ import annotations

import re
from collections import defaultdict

import numpy as np

STOPWORDS = set("""
a about above after again against all also am an and any are as at be because been before being below
between both but by can could did do does doing down during each few for from further had has have having
he her here hers herself him himself his how i if in into is it its itself just me more most my myself no
nor not now of off on once only or other our ours ourselves out over own same she should so some such than
that the their theirs them themselves then there these they this those through to too under until up very
was we were what when where which while who whom why will with would you your yours yourself yourselves
study studies research researchers researcher paper result results using used use based system systems
one two three also however thus therefore within among may might must shall upon via per et al chapter
table figure page pages respondents respondent data
send sends sent monitor monitors develop developed develops every uses shows showed show found rated rate
make makes made provide provides provided allow allows allowed help helps helped new well many much
""".split())

WORD_RE = re.compile(r"[A-Za-z][A-Za-z\-]+")
SENTENCE_RE = re.compile(r"(?<=[.!?])\s+(?=[A-Z0-9\"'(])")


def clean(text: str) -> str:
    """Joins hyphenated line breaks and collapses whitespace."""
    text = text.replace("­", "")
    text = re.sub(r"(\w)-\n(\w)", r"\1\2", text)
    text = re.sub(r"[ \t]+", " ", text)
    text = re.sub(r"\n{2,}", "\n\n", text)
    return text.strip()


def chunk_pages(pages: list[str], words_per_chunk: int = 300, overlap: int = 40) -> list[dict]:
    """Splits page texts into passages of about `words_per_chunk` words.

    Each chunk keeps the page it starts on, so answers can cite "p. N".
    A small overlap keeps sentences that cross a boundary findable.
    """
    chunks: list[dict] = []
    position = 0
    for page_number, page_text in enumerate(pages, start=1):
        words = clean(page_text or "").split()
        if not words:
            continue
        step = max(1, words_per_chunk - overlap)
        for start in range(0, len(words), step):
            piece = words[start:start + words_per_chunk]
            if len(piece) < 20 and start > 0:
                break
            chunks.append({"page": page_number, "position": position, "text": " ".join(piece)})
            position += 1
            if start + words_per_chunk >= len(words):
                break
    return chunks


def sentences(text: str) -> list[str]:
    parts = SENTENCE_RE.split(clean(text).replace("\n", " "))
    return [p.strip() for p in parts if len(p.split()) >= 5]


def _tokens(text: str) -> list[str]:
    return [w.lower() for w in WORD_RE.findall(text) if w.lower() not in STOPWORDS and len(w) > 2]


def _pagerank(matrix: np.ndarray, damping: float = 0.85, iterations: int = 50) -> np.ndarray:
    n = matrix.shape[0]
    if n == 0:
        return np.array([])
    sums = matrix.sum(axis=1, keepdims=True)
    sums[sums == 0] = 1
    transition = matrix / sums
    scores = np.ones(n) / n
    for _ in range(iterations):
        scores = (1 - damping) / n + damping * transition.T.dot(scores)
    return scores


def keywords(text: str, top: int = 10, window: int = 4) -> list[dict]:
    """TextRank keywords (Mihalcea & Tarau, 2004).

    Words are nodes; words that appear within `window` of each other are
    linked. PageRank picks the most central words, then adjacent top words
    are merged into phrases such as "early warning".
    """
    tokens = _tokens(text)
    if not tokens:
        return []
    vocab = sorted(set(tokens))
    index = {w: i for i, w in enumerate(vocab)}
    matrix = np.zeros((len(vocab), len(vocab)))
    for i, word in enumerate(tokens):
        for other in tokens[i + 1:i + window]:
            if other != word:
                matrix[index[word], index[other]] += 1
                matrix[index[other], index[word]] += 1
    scores = _pagerank(matrix)
    ranked = {vocab[i]: float(scores[i]) for i in range(len(vocab))}
    best = set(sorted(ranked, key=ranked.get, reverse=True)[: max(top * 2, 10)])

    # Merge neighbouring top words into phrases, in the order they appear.
    phrases: dict[str, float] = defaultdict(float)
    # Punctuation breaks a phrase, so words from different sentences never merge.
    words_in_order = [w.lower() for w in re.findall(r"[A-Za-z][A-Za-z\-]+|[.,;:!?()]", text)]
    current: list[str] = []
    for word in words_in_order + [""]:
        if word in best:
            current.append(word)
            continue
        if current:
            phrase = " ".join(current[:3])
            phrases[phrase] = max(phrases[phrase], sum(ranked[w] for w in current[:3]))
        current = []

    result = sorted(phrases.items(), key=lambda kv: kv[1], reverse=True)
    seen: set[str] = set()
    output = []
    for phrase, score in result:
        if phrase in seen or any(phrase in s for s in seen):
            continue
        seen.add(phrase)
        output.append({"word": phrase, "weight": round(score, 4)})
        if len(output) >= top:
            break
    top_score = output[0]["weight"] if output else 1
    for item in output:
        item["weight"] = round(item["weight"] / top_score, 4) if top_score else 0
    return output


def summary(text: str, max_sentences: int = 3) -> str:
    """TextRank summary: the most central sentences, kept in original order."""
    sents = sentences(text)
    if len(sents) <= max_sentences:
        return " ".join(sents)
    token_sets = [set(_tokens(s)) for s in sents]
    n = len(sents)
    matrix = np.zeros((n, n))
    for i in range(n):
        for j in range(i + 1, n):
            if not token_sets[i] or not token_sets[j]:
                continue
            overlap = len(token_sets[i] & token_sets[j])
            if overlap:
                norm = np.log(len(token_sets[i]) + 1) + np.log(len(token_sets[j]) + 1)
                matrix[i, j] = matrix[j, i] = overlap / norm
    scores = _pagerank(matrix)
    best = sorted(sorted(range(n), key=lambda i: scores[i], reverse=True)[:max_sentences])
    return " ".join(sents[i] for i in best)
