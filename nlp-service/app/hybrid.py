"""Hybrid smart search: keyword matching + meaning, merged into one ranking.

Three ranked lists are fused with weighted reciprocal rank fusion (Cormack et al., 2009):

  keyword  BM25F over title, authors, keywords, abstract and the PDF text. The query is first widened with
           plurals/stems, typo corrections (edit distance 1) and small synonym lists, English and Taglish.
  record   cosine similarity between the query and the title + abstract embedding of each record.
  chunk    cosine similarity between the query and the best passage of each PDF.

Each result also says WHY it matched: the field(s), a snippet, the page when the match is inside the PDF,
and the words to highlight.
"""
from __future__ import annotations

import math
import re
import threading
from collections import Counter, defaultdict

import numpy as np

from . import embeddings, store

# ----- tuning (see eval/eval_search.py) -----
FIELD_W = {"title": 3.0, "authors": 2.5, "keywords": 2.0, "abstract": 1.5, "body": 1.0}
K1, B = 1.2, 0.5
RRF_K = 20
RRF_W = {"keyword": 1.0, "record": 0.9, "chunk": 0.7}
MIN_COVERAGE = 0.50     # a record needs at least this share (by rarity) of the query's words to enter the keyword list
MIN_REC_COS = 0.34      # title + abstract meaning match
MIN_CHUNK_COS = 0.46    # passage meaning match
MATCH_W = {"exact": 1.0, "fuzzy": 0.7, "synonym": 0.65}
FIELD_STRENGTH = {"title": 1.0, "authors": 0.95, "keywords": 0.9, "abstract": 0.85}

STOP = set(
    """a an and are as at be by for from how in into is it its of on or that the their this to was were what when where which who why
    with about does did do study paper research ng sa ang mga ay na at para tungkol ni kay nang ito ito'y yung ba po kung ano sino
    saan paano bakit alin mag pag may mayroon walang isang dito doon sila namin natin ko mo""".split()
)

# Taglish -> English words (added to the query, and to the text the embedding model reads).
TAGLISH = {
    "baboy": "swine pig", "isda": "fish", "magsasaka": "farmer farming", "pagsasaka": "farming agriculture", "sistema": "system",
    "pagsubaybay": "monitoring", "subaybay": "monitoring", "pagaaral": "study", "magaaral": "student", "estudyante": "student",
    "guro": "teacher", "titser": "teacher", "paaralan": "school", "eskwelahan": "school", "unibersidad": "university",
    "kolehiyo": "college", "kalusugan": "health", "kalusugang": "health", "pangkaisipan": "mental", "kaisipan": "mental",
    "kapaligiran": "environment", "kalikasan": "nature environment", "pamayanan": "community", "komunidad": "community",
    "pamahalaan": "government", "gobyerno": "government", "batas": "law act", "terorismo": "terrorism", "turismo": "tourism",
    "negosyo": "business", "hanapbuhay": "livelihood", "kabuhayan": "livelihood", "trabaho": "employment job work",
    "ilog": "river", "lawa": "lake", "baha": "flood", "ulan": "rain", "bakawan": "mangrove", "kagubatan": "forest",
    "paghahabi": "weaving", "habihan": "weaving", "tsuper": "driver", "drayber": "driver", "mangingisda": "fisherman fisheries",
    "tubig": "water", "singil": "billing", "pagsingil": "billing", "kuryente": "electricity", "pagsusulit": "exam examination",
    "pagsusuri": "evaluation analysis", "programa": "program", "tulong": "support assistance", "kultura": "culture",
    "ekonomiya": "economy", "kabataan": "youth", "teknolohiya": "technology", "edukasyon": "education", "pagtuturo": "teaching",
    "pagkatuto": "learning", "pagpaparehistro": "registration", "rehistro": "registration", "serbisyo": "service",
    "paglilingkod": "service", "impormasyon": "information", "talaan": "records", "aklatan": "library", "sakit": "disease infection parasite",
    "karamdaman": "disease", "gamot": "medicine", "pagkain": "food", "bukid": "farm", "palayan": "rice farm", "palay": "rice",
    "mangyan": "mangyan", "residente": "resident", "mamamayan": "citizen resident", "pagpasok": "entrance admission",
    "kalamidad": "disaster", "sunog": "fire", "lindol": "earthquake", "bagyo": "typhoon", "pangisdaan": "fisheries",
    "pagtatasa": "assessment", "pagpapaunlad": "development", "pagbuo": "development", "ugnayan": "relationship communication",
}

# Plain English synonym groups: any word of a group also searches the others.
SYNONYM_GROUPS = [
    "teacher educator instructor faculty", "student learner pupil", "job employment work career", "graduate alumni alumnus",
    "exam examination test", "pig swine hog piggery", "fish fishery aquatic", "farm farming agriculture", "flood inundation",
    "mental psychological", "help support assistance", "poor poverty", "kid child children", "app application software",
    "doctor physician", "teen teenager adolescent youth", "rule law regulation act", "tourist tourism", "store shop retail",
]
SYNONYMS: dict[str, set[str]] = defaultdict(set)
for _group in SYNONYM_GROUPS:
    _words = _group.split()
    for _w in _words:
        SYNONYMS[_w].update(x for x in _words if x != _w)

_lock = threading.Lock()
_index: "Index | None" = None
_chunk_cache: dict | None = None


def stem(w: str) -> str:
    """Small stemmer: plurals, -ing, -ed, -ism. Both documents and queries go through it."""
    if len(w) <= 3 or w.isdigit():
        return w
    if w.endswith("ies") and len(w) > 4:
        return w[:-3] + "y"
    for suffix, minimum in (("ism", 7), ("ing", 6), ("ed", 5)):
        if w.endswith(suffix) and len(w) >= minimum:
            return w[: -len(suffix)]
    if w.endswith("es") and len(w) > 4 and (w[-3] in "sxz" or w.endswith(("ches", "shes"))):
        return w[:-2]
    if w.endswith("s") and not w.endswith(("ss", "us", "is")):
        return w[:-1]
    return w


def words(text: str) -> list[str]:
    return re.findall(r"[a-z0-9]+", (text or "").lower())


def tokens(text: str) -> list[str]:
    return [stem(w) for w in words(text) if w not in STOP and len(w) >= 2]


def reset() -> None:
    global _index, _chunk_cache
    _index = None
    _chunk_cache = None


class Index:
    """Per-field term counts of every record, document frequencies and a typo-correction dictionary."""

    def __init__(self) -> None:
        self.docs: dict[int, dict] = {}
        self.pages: dict[int, list[str]] = defaultdict(list)  # kept in memory so snippets need no database reads
        self.df: Counter = Counter()
        self._page_stems: dict[tuple[int, int], set[str]] = {}
        pages_by_record = self.pages
        with store.connect() as conn:
            records = conn.execute("SELECT id, title, abstract, authors, keywords FROM records").fetchall()
            for row in conn.execute("SELECT record_id, text FROM pages ORDER BY record_id, page").fetchall():
                pages_by_record[row["record_id"]].append(row["text"])
        for r in records:
            fields = {
                "title": tokens(r["title"]), "authors": tokens(r["authors"]), "keywords": tokens(r["keywords"]),
                "abstract": tokens(r["abstract"]), "body": tokens(" ".join(pages_by_record.get(r["id"], []))),
            }
            self.docs[r["id"]] = {"tf": {f: Counter(t) for f, t in fields.items()}, "len": {f: len(t) for f, t in fields.items()}}
            self.df.update({s for t in fields.values() for s in t})
        self.n = max(1, len(self.docs))
        self.avg = {f: (sum(d["len"][f] for d in self.docs.values()) / self.n) or 1.0 for f in FIELD_W}
        self.deletes: dict[str, set[str]] = defaultdict(set)  # symmetric-delete index: typo correction in O(1)
        for w in self.df:
            if len(w) >= 4:
                self.deletes[w].add(w)
                for i in range(len(w)):
                    self.deletes[w[:i] + w[i + 1:]].add(w)

    def page_stems(self, rid: int, number: int) -> set[str]:
        """Stemmed words of one PDF page, computed once and kept (finding the page of a match is then a set lookup)."""
        key = (rid, number)
        if key not in self._page_stems:
            self._page_stems[key] = {stem(w) for w in words(self.pages[rid][number - 1])}
        return self._page_stems[key]

    def idf(self, term: str) -> float:
        n = self.df.get(term, 0)
        return math.log(1 + (self.n - n + 0.5) / (n + 0.5))

    def corrections(self, term: str) -> list[str]:
        """Known words within one edit (substitution, insertion, deletion) of an unknown word, commonest first."""
        if len(term) < 4:
            return []
        found: set[str] = set()
        for key in {term, *(term[:i] + term[i + 1:] for i in range(len(term)))}:
            found |= self.deletes.get(key, set())
        close = [w for w in found if abs(len(w) - len(term)) <= 1 and _edit1(term, w)]
        return sorted(close, key=lambda w: -self.df[w])[:3]


def _edit1(a: str, b: str) -> bool:
    """True when a and b differ by one substitution, insertion, deletion or swap of neighbours."""
    if a == b:
        return True
    la, lb = len(a), len(b)
    if la == lb:
        diff = [i for i in range(la) if a[i] != b[i]]
        return len(diff) == 1 or (len(diff) == 2 and diff[1] == diff[0] + 1 and a[diff[0]] == b[diff[1]] and a[diff[1]] == b[diff[0]])
    if abs(la - lb) == 1:
        s, t = (a, b) if la < lb else (b, a)
        return any(t[:i] + t[i + 1:] == s for i in range(len(t)))
    return False


def index() -> Index:
    global _index
    with _lock:
        if _index is None:
            _index = Index()
        return _index


# ----- query analysis -----

def analyse(query: str, idx: Index) -> tuple[list[dict], int, str]:
    """Returns (terms, number of query words, query text for the embedding model).

    A term is {"stem", "kind": exact|fuzzy|synonym, "group": position of the query word it came from}.
    Words of the query that are in no record at all (and have no typo correction) get no term but still count against coverage."""
    raw = words(query)
    joined = re.findall(r"[a-z]+(?:-[a-z]+)+", query.lower())  # "mag-aaral" is one Taglish word
    extra_words = [j.replace("-", "") for j in joined if j.replace("-", "") in TAGLISH]
    for j in joined:  # "mag-aaral" is searched as the one word it is, not as "mag" + "aaral"
        if j.replace("-", "") in TAGLISH:
            for part in j.split("-"):
                if part in raw:
                    raw.remove(part)
    terms: list[dict] = []
    english = []
    groups = 0
    for w in [*(x for x in raw if x not in STOP and len(x) >= 2), *extra_words]:
        group = groups
        groups += 1
        st = stem(w)
        alternatives: list[tuple[str, str]] = []
        if w in TAGLISH:
            english += TAGLISH[w].split()
            alternatives += [(stem(e), "synonym") for e in TAGLISH[w].split()]
        if idx.df.get(st):
            alternatives.append((st, "exact"))
        else:
            alternatives += [(c, "fuzzy") for c in idx.corrections(st)]
        for syn in SYNONYMS.get(w, set()) | SYNONYMS.get(st, set()):
            alternatives.append((stem(syn), "synonym"))
            english.append(syn)
        seen = set()
        for s, kind in alternatives:
            if s in seen or not idx.df.get(s):
                continue
            seen.add(s)
            terms.append({"stem": s, "kind": kind, "group": group})
    # the embedding model only knows English: give it the English meaning of the Taglish words
    text = " ".join([query, *english]).strip()
    return terms, groups, text


def keyword_scores(real: list[dict], groups: int, idx: Index) -> dict[int, dict]:
    """BM25F score and word coverage (0..1) per record, plus the fields that matched."""
    if not groups:
        return {}
    group_idf: dict[int, float] = {}
    for g in range(groups):
        ids = [idx.idf(t["stem"]) for t in real if t["group"] == g]
        group_idf[g] = max(ids) if ids else math.log(1 + idx.n)  # a word nobody uses counts fully against coverage
    total = sum(group_idf.values())
    out: dict[int, dict] = {}
    for rid, d in idx.docs.items():
        score = 0.0
        best: dict[int, float] = {}
        present: dict[int, float] = {}
        fields: set[str] = set()
        for t in real:
            s = t["stem"]
            tfw = 0.0
            strength = 0.0
            for f, weight in FIELD_W.items():
                tf = d["tf"][f].get(s, 0)
                if not tf:
                    continue
                tfw += weight * tf / (1 - B + B * d["len"][f] / idx.avg[f])
                fields.add(f)
                strength = max(strength, FIELD_STRENGTH.get(f, 0.45 + 0.15 * min(1.0, tf / 5)))
            if not tfw:
                continue
            idf = idx.idf(s)
            score += MATCH_W[t["kind"]] * idf * tfw * (K1 + 1) / (tfw + K1)
            best[t["group"]] = max(best.get(t["group"], 0.0), strength * MATCH_W[t["kind"]])
            present[t["group"]] = max(present.get(t["group"], 0.0), MATCH_W[t["kind"]])
        if score:
            cov = sum(group_idf[g] * v for g, v in best.items()) / total
            # presence: share of the query's words found anywhere (a typo or synonym counts a little less); gates the keyword list
            pres = sum(group_idf[g] * v for g, v in present.items()) / total
            out[rid] = {"bm25": score, "coverage": cov, "presence": pres, "fields": fields, "stems": {t["stem"] for t in real if any(d["tf"][f].get(t["stem"]) for f in FIELD_W)}}
    return out


# ----- semantic parts -----

def _chunks() -> dict:
    """Every passage vector of every PDF in one matrix (cached until the next write)."""
    global _chunk_cache
    if _chunk_cache is None:
        with store.connect() as conn:
            rows = conn.execute("SELECT record_id, page, text, embedding FROM chunks ORDER BY record_id, position").fetchall()
        matrix = np.vstack([store._from_blob(r["embedding"]) for r in rows]) if rows else np.zeros((0, 384), dtype=np.float32)
        _chunk_cache = {"rid": np.array([r["record_id"] for r in rows], dtype=np.int64), "page": [r["page"] for r in rows],
                        "text": [r["text"] for r in rows], "matrix": matrix}
    return _chunk_cache


def chunk_scores(vector: np.ndarray) -> dict[int, dict]:
    c = _chunks()
    if not len(c["rid"]):
        return {}
    sims = c["matrix"] @ vector
    best: dict[int, tuple[float, int]] = {}
    for i, (rid, s) in enumerate(zip(c["rid"].tolist(), sims.tolist())):
        if rid not in best or s > best[rid][0]:
            best[rid] = (s, i)
    return {rid: {"cos": s, "page": c["page"][i], "text": c["text"][i]} for rid, (s, i) in best.items()}


# ----- snippets -----

def _sentences(text: str) -> list[str]:
    return [s.strip() for s in re.split(r"(?<=[.!?])\s+|\n{2,}", re.sub(r"[ \t]+", " ", text)) if len(s.strip()) > 25]


def _clip(sentence: str, stems: set[str], limit: int = 260) -> str:
    sentence = re.sub(r"\s+", " ", sentence).strip()
    if len(sentence) <= limit:
        return sentence
    first = next((m.start() for m in re.finditer(r"[A-Za-z0-9]+", sentence) if stem(m.group(0).lower()) in stems), 0)
    start = max(0, first - limit // 3)
    start = sentence.rfind(" ", 0, start) + 1 if start else 0
    end = start + limit
    cut = sentence[start:end]
    cut = cut[: cut.rfind(" ")] if end < len(sentence) and " " in cut else cut
    return ("…" if start else "") + cut + ("…" if end < len(sentence) else "")


REFERENCE_LIKE = re.compile(r"\(\d{4}[a-z]?\)|\b(19|20)\d{2}\b.*\b(19|20)\d{2}\b|\bdoi\b|https?://|\bet al\b|\bpp?\.\s*\d|\bvol\.|\bretrieved\b|\bISSN\b", re.I)


def _best_sentence(sentences: list[str], stems: set[str], idx: Index) -> tuple[float, str | None]:
    """The sentence that holds the most (and rarest) query words. Reference-list entries are skipped."""
    best, best_score = None, 0.0
    for s in sentences:
        if len(s) < 40 or len(s) > 700 or REFERENCE_LIKE.search(s):
            continue
        found = {stem(w) for w in words(s)} & stems
        score = sum(idx.idf(x) for x in found) + 0.01 * len(found)
        if score > best_score:
            best, best_score = s, score
    return best_score, best


def _highlights(text: str, stems: set[str]) -> list[str]:
    return sorted({w for w in re.findall(r"[A-Za-z0-9]+", text) if stem(w.lower()) in stems and w.lower() not in STOP}, key=str.lower)


def explain(rid: int, kw: dict | None, chunk: dict | None, record: dict, idx: Index) -> dict:
    """Why this record matched: fields, snippet, page (when inside the PDF) and the words to highlight."""
    stems = set(kw["stems"]) if kw else set()
    fields = sorted(kw["fields"], key=list(FIELD_W).index) if kw else []
    matched_in = [{"body": "pdf"}.get(f, f) for f in fields]
    snippet, page = None, None

    abstract_score, abstract_sentence = _best_sentence(_sentences(record["abstract"]), stems, idx) if stems else (0.0, None)
    body_score, body_sentence, body_page = 0.0, None, None
    if "body" in fields:
        for number, text in enumerate(idx.pages.get(rid, []), start=1):
            if not (idx.page_stems(rid, number) & stems):
                continue
            score, sentence = _best_sentence(_sentences(text), stems, idx)
            if score > body_score:
                body_score, body_sentence, body_page = score, sentence, number

    if body_sentence and body_score > abstract_score:
        snippet, page = _clip(body_sentence, stems), body_page
    elif abstract_sentence:
        snippet = _clip(abstract_sentence, stems)
    elif chunk and chunk["cos"] >= MIN_CHUNK_COS:
        sentences = _sentences(chunk["text"])
        snippet, page = _clip(sentences[0] if sentences else chunk["text"][:260], stems), chunk["page"]
        if "pdf" not in matched_in:
            matched_in.append("pdf")
    elif record["abstract"]:
        snippet = _clip(re.sub(r"\s+", " ", record["abstract"]), stems)
    if kw is None and "meaning" not in matched_in:
        matched_in.append("meaning")
    return {"matched_in": matched_in, "snippet": snippet, "page": page, "highlights": _highlights(f"{snippet or ''} {record['title']}", stems)}


# ----- the search -----

def search(query: str, k: int = 50, snippets: int = 100) -> list[dict]:
    idx = index()
    terms, groups, sem_text = analyse(query, idx)
    kw = keyword_scores(terms, groups, idx)
    vector = embeddings.embed_one(sem_text)
    rec = {r["record_id"]: r["score"] for r in store.search_records(vector, 500)}
    chunk = chunk_scores(vector)

    lists = {
        "keyword": [rid for rid, v in sorted(kw.items(), key=lambda kv: -kv[1]["bm25"]) if v["presence"] >= MIN_COVERAGE],
        "record": [rid for rid, s in sorted(rec.items(), key=lambda kv: -kv[1]) if s >= MIN_REC_COS],
        "chunk": [rid for rid, v in sorted(chunk.items(), key=lambda kv: -kv[1]["cos"]) if v["cos"] >= MIN_CHUNK_COS],
    }
    fused: dict[int, float] = defaultdict(float)
    for name, ranked in lists.items():
        for position, rid in enumerate(ranked, start=1):
            fused[rid] += RRF_W[name] / (RRF_K + position)

    order = sorted(fused, key=lambda rid: (-fused[rid], -(kw.get(rid, {}).get("coverage", 0.0))))[:k]
    records = {r["id"]: r for r in _records(order)}
    results, ceiling = [], 1.0
    for position, rid in enumerate(order):
        cov = kw[rid]["coverage"] if rid in kw and kw[rid]["presence"] >= MIN_COVERAGE else 0.0
        sem = max(rec.get(rid, 0.0), chunk.get(rid, {}).get("cos", 0.0) * 0.9)
        sem_n = min(1.0, max(0.0, (sem - 0.15) / 0.45))
        score = min(ceiling, 1 - (1 - sem_n) * (1 - 0.95 * cov))
        ceiling = score  # displayed relevance never goes up as you scroll down
        item = {"record_id": rid, "score": round(score, 4), "semantic": round(sem, 4), "coverage": round(cov, 4)}
        if position < snippets and rid in records:
            item |= explain(rid, kw.get(rid) if cov else None, chunk.get(rid), records[rid], idx)
        results.append(item)
    return results


def _records(ids: list[int]) -> list[dict]:
    if not ids:
        return []
    with store.connect() as conn:
        marks = ",".join("?" * len(ids))
        return [dict(r) for r in conn.execute(f"SELECT id, title, abstract FROM records WHERE id IN ({marks})", ids).fetchall()]
