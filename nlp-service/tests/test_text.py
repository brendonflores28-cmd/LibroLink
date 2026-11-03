"""Run with:  python -m pytest tests  (or python tests/test_text.py)"""
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))

from app import text  # noqa: E402

ABSTRACT = (
    "This study developed a flood early warning system for coastal barangays. "
    "River water level sensors send readings to a server every minute. "
    "When the water level passes a threshold, the early warning system sends SMS alerts to residents. "
    "Barangay officials monitor evacuation through a web dashboard. "
    "Respondents rated the flood early warning system highly in usefulness."
)


def test_chunks_keep_page_numbers():
    pages = ["word " * 650, "", "short page with only a few words here to test"]
    chunks = text.chunk_pages(pages, words_per_chunk=300, overlap=40)
    assert [c["page"] for c in chunks] == [1, 1, 1, 3]
    assert all(len(c["text"].split()) <= 300 for c in chunks)
    assert [c["position"] for c in chunks] == list(range(len(chunks)))


def test_keywords_find_main_topic():
    words = [k["word"] for k in text.keywords(ABSTRACT, top=5)]
    assert any("flood" in w or "warning" in w for w in words), words
    assert all(w not in text.STOPWORDS for w in words)


def test_summary_is_shorter_and_ordered():
    summary = text.summary(ABSTRACT, max_sentences=2)
    sentences = text.sentences(ABSTRACT)
    picked = [s for s in sentences if s in summary]
    assert len(picked) == 2
    assert sentences.index(picked[0]) < sentences.index(picked[1])


if __name__ == "__main__":
    for name, fn in list(globals().items()):
        if name.startswith("test_"):
            fn()
            print("PASS", name)
