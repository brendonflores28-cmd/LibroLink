"""Bibliographic data read from the PDF's own title page (title, authors, year, institution, degree, adviser).

Every value is a string copied from the PDF text, character for character, with the page it came from.
Nothing is corrected, translated or invented: when a field cannot be found it is left out, and the
citation generator reports it as "not found in PDF". Only reference markers that are not part of a
name (footnote numbers, asterisks) are cut off the ends of an author string.
"""
from __future__ import annotations

import re

MAX_YEAR = 2030

JUNK = re.compile(
    r"doi\b|issn|isbn|https?://|www\.|@|\bvolume\b|\bvol\.|\bissue\b|\bjournal\b|\bproceedings\b|\babstract\b|\bkeywords?\b"
    r"|\breceived\b|\baccepted\b|\bpublished\b|copyright|©|\blicen[sc]e|\bresearch article\b|\barticle history\b"
    r"|\brepublic of the\b|\bpage\s*\d|^\d+$|\bpp?\.\s*\d|\bin partial fulfillment\b|\bsubmitted (to|by)\b|\bthesis (adviser|proposal)\b"
    r"|\bpublish(ing|er)\b|\bpublication (and|date)\b|\boriginal article\b|\bpress\b",
    re.I,
)
INSTITUTION_ONLY = re.compile(
    r"^[A-Z][A-Za-z.&'’ -]*\b(?:University|College|Institute|Campus|Department)\b[A-Za-z.&'’ ,-]*$|^(?:Republic|Province|City|Municipality)\b",
    re.I,
)
AFFILIATION = re.compile(
    r"@|\buniversity\b|\bcollege\b|\binstitute\b|\bdepartment\b|\bfaculty\b|\bphilippines\b|\bcampus\b|\bschool\b|\binc\.?\b"
    r"|\babstract\b|\bkeywords?\b|\bcorresponding\b|\borcid\b|\bemail\b|\be-mail\b|\bhttps?://|\b\d{4}-\d{4}\b|\bdoi\b|\bcity\b|\bstreet\b",
    re.I,
)
INSTITUTION = re.compile(
    r"(?:[A-Z][A-Za-z.&'’-]*\s+){0,4}(?:University|College|Institute|Polytechnic)"
    r"(?:\s+of\s+[A-Z][A-Za-z.&'’-]+(?:\s+[A-Z][A-Za-z.&'’-]+){0,2})?(?:\s+[A-Z][A-Za-z.&'’-]+){0,2}(?<![.,])"
)
DEGREE = re.compile(r"\b(?:Bachelor|Master|Doctor)\s+of\s+[A-Z][a-z]+(?:\s+(?:in|of|and|major in)\s+[A-Z][a-z]+|\s+[A-Z][a-z]+){0,5}")
ADVISER = re.compile(r"(?:Thesis\s+|Research\s+)?Advis[eo]r\s*:?\s*([A-Z][^\n]{3,80})")
NOT_NAME = set("""of to the in for on with from at as an a is are its their using towards toward among between and or
article study case communication program programme management assets research original review system systems analysis education
development abstract introduction generation philippines mindoro oriental bongabong campus""".split())
NAME_TOKEN = re.compile(r"^(?:[A-Z][a-zñÑ'’\-]+|[A-Z]\.?|[A-Z]{2,}|[A-Za-z]{1,3}\.|De|de|dela|del|van|von|y|Jr\.?|Sr\.?|II|III|IV)$")
MONTHS = r"(?:Jan(?:uary)?|Feb(?:ruary)?|Mar(?:ch)?|Apr(?:il)?|May|June?|July?|Aug(?:ust)?|Sep(?:t(?:ember)?)?|Oct(?:ober)?|Nov(?:ember)?|Dec(?:ember)?)"
YEAR_PATTERNS = [  # most trustworthy first
    re.compile(r"\b(?:Vol(?:ume)?\.?|Issue|No\.)[^\n]{0,60}?\b(19[89]\d|20[0-2]\d)\b", re.I),
    re.compile(r"(?:Published|Publication|Date of publication)\D{0,40}?\b(19[89]\d|20[0-2]\d)\b", re.I),
    re.compile(r"(?<!Received: )(?<!Accepted: )(?<!Revised: )(?<!from )(?<!to )\b" + MONTHS + r"\.?(?:\s+\d{1,2},?)?\s+(19[89]\d|20[0-2]\d)\b"),
    re.compile(r"(?:©|Copyright)\D{0,40}?\b(19[89]\d|20[0-2]\d)\b", re.I),
]


def norm(text: str) -> str:
    """Whitespace collapsed to single spaces: the form in which values are compared with the PDF text."""
    return re.sub(r"\s+", " ", text or "").strip()


def _lines(page) -> list[dict]:
    """Text lines of one page in reading order with their font size and position."""
    out = []
    data = page.get_text("dict")
    for block in sorted((b for b in data["blocks"] if b.get("type") == 0), key=lambda b: (round(b["bbox"][1]), b["bbox"][0])):
        for line in block["lines"]:
            text = norm("".join(s["text"] for s in line["spans"]))
            if not text:
                continue
            size = max(s["size"] for s in line["spans"])
            out.append({"text": text, "size": round(size * 2) / 2, "y": line["bbox"][1], "y1": line["bbox"][3]})
    return out


def _merge_rows(lines: list[dict]) -> list[dict]:
    """Pieces printed on the same row (e.g. "Selda" and ", Galicia") become one line."""
    rows: list[dict] = []
    for l in lines:
        if rows and abs(rows[-1]["y"] - l["y"]) < 2:
            rows[-1] = dict(rows[-1], text=f'{rows[-1]["text"]} {l["text"]}')
        else:
            rows.append(dict(l))
    return rows


def _split_names(line: str) -> list[str]:
    line = re.sub(r"^(?:by|authors?|submitted by|researchers?)\s*:?\s+", "", line, flags=re.I)
    if ";" in line:
        chunks = line.split(";")
    elif re.search(r"\b[A-Z]{2,}\b,\s+[A-Z][a-z]", line):  # "BINAY, Glenda P., ANONGOS, Chelsey M."
        chunks = re.split(r"(?<=\.),\s+(?=[A-Z]{2,},)|(?<=[a-z]\)),\s+|(?<=[a-z]),\s+(?=[A-Z]{2,},)", line)
    else:
        chunks = re.split(r",\s*(?:and\s+)?|\s+and\s+|\s*&\s*", line)
        marked = [i for i, c in enumerate(chunks) if re.match(r"^\s*[*†‡§]?\d", c)]
        if len(marked) >= 2 and len(chunks) > len(marked):  # "1Last, First, 2Last, First": a marker starts each author
            chunks = [", ".join(c.strip() for c in chunks[i:j]) for i, j in zip(marked, marked[1:] + [len(chunks)])]
    names = []
    for chunk in chunks:
        chunk = re.sub(r"^[\s*†‡§\d,]+", "", chunk)
        chunk = re.sub(r"(?:\s*\(\d+\)|[\s*†‡§\d]+)$", "", chunk).strip()
        if chunk:
            names.append(chunk)
    return names


def _is_name(name: str) -> bool:
    tokens = name.replace(",", " ").split()
    if not 2 <= len(tokens) <= 6:
        return False
    if any(t.lower() in NOT_NAME for t in tokens):
        return False
    return all(NAME_TOKEN.match(t) for t in tokens) and any(len(t.strip(".")) > 1 and t[0].isupper() for t in tokens)


def _looks_like_names(text: str) -> bool:
    names = _split_names(text)
    return bool(names) and all(_is_name(n) for n in names) and len(text.split()) <= 14


def _title(lines: list[dict], height: float) -> tuple[str, int, int] | None:
    """The most prominent block of text in the upper part of the page: (title, first line, line after the title)."""

    def eligible(l: dict) -> bool:
        words = l["text"].split()
        return (
            l["y"] < height * 0.75 and 3 <= len(words) <= 30 and not JUNK.search(l["text"])
            and not (len(words) <= 7 and INSTITUTION_ONLY.match(l["text"])) and not _looks_like_names(l["text"])
        )

    pool = [(i, l) for i, l in enumerate(lines) if eligible(l)]
    if not pool:
        return None
    biggest = max(l["size"] for _, l in pool)
    start = next(i for i, l in pool if l["size"] >= biggest - 0.5)

    def joins(a: dict, b: dict) -> bool:
        dangling = re.search(r"(?:\b(?:of|to|the|in|for|on|with|from|at|as|an|a|and|or|by)|[-:,])$", a["text"], re.I)
        return (
            abs(a["size"] - b["size"]) <= 0.5 and abs(b["y"] - a["y"]) < a["size"] * 1.9
            and not JUNK.search(b["text"]) and (dangling or not _looks_like_names(b["text"]))
        )

    first = start
    while first > 0 and joins(lines[first - 1], lines[first]) and lines[first - 1]["y"] < lines[first]["y"]:
        first -= 1
    last = start
    while last + 1 < len(lines) and joins(lines[last], lines[last + 1]) and lines[last + 1]["y"] > lines[last]["y"]:
        last += 1
    return " ".join(l["text"] for l in lines[first:last + 1]), first, last + 1


def _author_run(candidates: list[dict]) -> list[str]:
    found: list[str] = []
    for line in candidates:
        text = line["text"]
        if AFFILIATION.search(text) or (found and re.match(r"^\(?\d\)?\s", text)):
            break
        names = _split_names(text)
        if names and all(_is_name(n) for n in names):
            found.extend(names)
        elif found:
            break
    return found


def _authors(lines: list[dict], first: int, after: int) -> list[dict]:
    found = _author_run(lines[after:after + 10]) or _author_run(lines[max(0, first - 4):first][::-1][:1])
    out = []
    for name in found:
        if "," in name:
            family, given = (p.strip() for p in name.split(",", 1))
        else:
            parts = name.split()
            family, given = parts[-1], " ".join(parts[:-1])
        out.append({"value": name, "family": family, "given": given})
    return out


def _year(text: str) -> str | None:
    """A year the PDF prints as its publication date; never a guess."""
    text = norm(text)
    for pattern in YEAR_PATTERNS:
        m = pattern.search(text[:1500])
        if m and int(m.group(1)) <= MAX_YEAR:
            return m.group(1)
    years = {y for y in re.findall(r"\b(19[89]\d|20[0-2]\d)\b", text) if int(y) <= MAX_YEAR}
    return next(iter(years)) if len(years) == 1 else None


def extract(pdf_bytes: bytes, pages: list[str] | None = None) -> dict:
    """Returns {"title": {"value", "page"}, "authors": [{"value", "family", "given", "page"}], "year", "institution", "degree", "adviser"}.
    Fields that are not printed in the first pages are missing from the result."""
    import pymupdf

    result: dict = {}
    with pymupdf.open(stream=pdf_bytes, filetype="pdf") as doc:
        first = [(n, _merge_rows(_lines(doc[n - 1])), doc[n - 1].rect.height) for n in (1, 2) if n <= len(doc)]

    for number, lines, height in first:
        title = _title(lines, height)
        if title:
            result["title"] = {"value": title[0], "page": number}
            authors = _authors(lines, title[1], title[2])
            if authors:
                result["authors"] = [dict(a, page=number) for a in authors]
            break

    head = [(n, "\n".join(l["text"] for l in lines)) for n, lines, _ in first]
    if pages:  # plain text of the same pages, used for the regular expressions below
        head = [(n, pages[n - 1]) for n, _ in head if n <= len(pages)] or head
    title_text = result.get("title", {}).get("value", "")

    for number, text in head:
        year = _year(text)
        if year:
            result["year"] = {"value": year, "page": number}
            break

    institutions: list[tuple[int, str]] = []
    for number, text in head:
        for line in (norm(l) for l in text.split("\n")):
            for m in INSTITUTION.finditer(line):
                value = re.sub(r"^(?:The|At|In|Of)\s+", "", m.group(0).strip())
                if len(value.split()) >= 2 and value not in title_text and not title_text.startswith(value):
                    institutions.append((number, value))
            if "degree" not in result and (m := DEGREE.search(line)) and m.group(0) not in title_text:
                result["degree"] = {"value": m.group(0).strip(), "page": number}
        if "adviser" not in result:
            for raw in text.splitlines():
                if m := ADVISER.search(raw):
                    result["adviser"] = {"value": norm(m.group(1)), "page": number}
                    break
    best = next((i for i in institutions if re.search(r"University|Institute|Polytechnic", i[1])), institutions[0] if institutions else None)
    if best:
        result["institution"] = {"value": best[1], "page": best[0]}
    return result
