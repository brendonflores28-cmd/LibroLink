"""Hybrid search: typos, plurals, synonyms, Taglish, author names, page numbers and "nothing found"."""
import pytest
from app import hybrid, main

DOCS = {
    1: ("eSwine Farming: A QR Code-Driven Monitoring System for Swine Producers", "A monitoring system with ear tag sensors helps pig farmers track swine health.",
        ["Title page of the swine study.", "The swine herd was monitored with sensors. Ear tag sensors send the temperature of each pig to the farm dashboard every hour."], "Glenda Binay"),
    2: ("Mental Health Initiatives of the University", "A study of counseling programs and the mental wellness of college students.",
        ["Title page of the mental health study.", "Guidance counselors offered group therapy sessions to students who reported anxiety."], "Grace Maravilla"),
    3: ("Carbon Sequestration of Mangroves", "Mangrove forests store carbon and release oxygen along the coast of Oriental Mindoro.",
        ["Title page of the mangrove study.", "Soil samples from the mangrove forest were analysed for carbon content in the laboratory."], "Randy Quitain"),
}


@pytest.fixture(scope="module", autouse=True)
def indexed():
    for rid, (title, abstract, pages, authors) in DOCS.items():
        main._index_text(rid, title, abstract, pages, authors)


def top(query: str) -> list[int]:
    return [r["record_id"] for r in hybrid.search(query, 10)]


@pytest.mark.parametrize("query,expected", [
    ("swine monitoring", 1),
    ("pig farmers sensors", 1),
    ("mangrove carbon", 3),
    ("mangroves", 3),                      # plural
    ("sequestraton of carbon", 3),         # typo
    ("mentl helth students", 2),           # typos
    ("psychological wellness of learners", 2),   # synonyms
    ("sistema ng pagsubaybay sa baboy", 1),      # Taglish
    ("kalusugang pangkaisipan ng mag-aaral", 2), # Taglish with a hyphenated word
    ("Quitain", 3),                        # author name
])
def test_best_result_first(query, expected):
    assert top(query)[0] == expected


def test_unrelated_queries_find_nothing():
    for query in ("capital of France", "xyzzy plugh", "what is 2+2"):
        assert top(query) == []


def test_match_explanation_has_snippet_page_and_highlights():
    hit = hybrid.search("ear tag sensors temperature", 5)[0]
    assert hit["record_id"] == 1 and "pdf" in hit["matched_in"]
    assert hit["page"] == 2 and "temperature" in hit["snippet"].lower()
    assert any(w.lower() == "sensors" for w in hit["highlights"])


def test_scores_never_increase_down_the_list():
    scores = [r["score"] for r in hybrid.search("study of students and farmers", 10)]
    assert scores == sorted(scores, reverse=True)


def test_new_text_is_searchable_right_after_indexing():
    main._index_text(9, "Water Billing System", "A web based billing and support system for water districts.", ["Billing page."], "Sheryl Lainez")
    assert top("water billing")[0] == 9
