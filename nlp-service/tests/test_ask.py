"""Ask-the-PDF answers only from the PDF; everything else gets the fixed message."""
import fixtures
import pytest
from app import ask, extract, llm, main

RECORD_ID = 7
FIXED = "I can't find an answer to that in this document. Please ask about the content of this PDF."


@pytest.fixture(scope="module", autouse=True)
def indexed():
    pages, _ = extract.extract_pages(fixtures.build_pdf())
    main._index_text(RECORD_ID, fixtures.TITLE, "", pages)


def test_fixed_message_text():
    assert ask.NOT_FOUND == FIXED


@pytest.mark.parametrize("question,keys", fixtures.IN_PDF)
def test_questions_about_the_pdf_are_answered_with_its_own_passages(question, keys):
    r = ask.answer(RECORD_ID, question, [])
    assert r["found"] is True and r["answered_by_llm"] is False
    assert r["answer"].startswith("Matching passages from the PDF")
    text = (r["answer"] + " " + " ".join(s["text"] for s in r["sources"])).lower()
    assert all(k.lower() in text for k in keys)
    assert all(isinstance(s["page"], int) and s["score"] >= 0.35 for s in r["sources"])


@pytest.mark.parametrize("question", fixtures.UNRELATED)
def test_unrelated_questions_get_the_fixed_message(question):
    r = ask.answer(RECORD_ID, question, [])
    assert r == {"answer": FIXED, "sources": [], "answered_by_llm": False, "found": False}


@pytest.mark.parametrize("question,should_answer", fixtures.EDGE)
def test_edge_cases(question, should_answer):
    assert ask.answer(RECORD_ID, question, [])["found"] is should_answer


def test_llm_answer_must_be_supported_by_the_passages(monkeypatch):
    monkeypatch.setattr(llm, "answer", lambda q, p, h: "Stratified random sampling was used (p. 3).")
    assert ask.answer(RECORD_ID, "What sampling method was used?", [])["found"] is True
    # an answer from outside knowledge is discarded; a page that was not supplied is removed from the citation
    monkeypatch.setattr(llm, "answer", lambda q, p, h: "Quota sampling was used, as in most surveys in Paris (p. 3).")
    assert ask.answer(RECORD_ID, "What sampling method was used?", []) ["answer"] == FIXED
    monkeypatch.setattr(llm, "answer", lambda q, p, h: "Stratified random sampling was used (p. 99).")
    reply = ask.answer(RECORD_ID, "What sampling method was used?", [])["answer"]
    assert "p. 99" not in reply and "Stratified" in reply
    monkeypatch.setattr(llm, "answer", lambda q, p, h: FIXED)
    assert ask.answer(RECORD_ID, "What sampling method was used?", [])["found"] is False


def test_prompt_restricts_the_model_to_the_passages():
    prompt = llm.SYSTEM_PROMPT
    for phrase in ("ONLY source of facts", "Never add outside knowledge", FIXED, "(p. N)"):
        assert phrase in prompt
