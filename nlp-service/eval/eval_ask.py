"""Pass rate of Ask-the-PDF on a generated test PDF: 10 in-PDF questions, 10 unrelated ones, 5 edge cases.

Usage:  .venv\\Scripts\\python eval\\eval_ask.py            (no LLM: matching passages only)
        .venv\\Scripts\\python eval\\eval_ask.py --llm      (uses the provider and key in .env)
Prints the best passage score of every question so ASK_MIN_SCORE can be tuned.
"""
import os
import sys
import tempfile
import warnings
from pathlib import Path

warnings.filterwarnings("ignore")
use_llm = "--llm" in sys.argv
os.environ["STORAGE_DIR"] = tempfile.mkdtemp(prefix="librolink-ask-")
if not use_llm:
    os.environ["LLM_PROVIDER"] = "none"
ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT))
sys.path.insert(0, str(ROOT / "tests"))
sys.stdout.reconfigure(encoding="utf-8")

import fixtures  # noqa: E402
from app import ask, config, embeddings, extract, main, store  # noqa: E402

RECORD_ID = 1


def setup() -> None:
    pages, _ = extract.extract_pages(fixtures.build_pdf())
    main._index_text(RECORD_ID, fixtures.TITLE, "", pages)


def best(question: str) -> tuple[float, float, float]:
    vector = embeddings.embed_one(question)
    ranked = store.top_chunks(RECORD_ID, vector, 8, question)
    if not ranked:
        return (0, 0, 0)
    top = ask._rescore(vector, ranked)[0]
    return (top["score"], top["cos"], top["lex"])


def run() -> dict:
    setup()
    result = {"in": 0, "unrelated": 0, "edge": 0}
    print(f"threshold ASK_MIN_SCORE = {config.ASK_MIN_SCORE}  llm={'on' if use_llm else 'off'}")
    print("\n-- in-PDF (must answer; answer or the passages shown with it contain the key words)")
    for question, keys in fixtures.IN_PDF:
        r = ask.answer(RECORD_ID, question, [])
        ok = r["found"] and all(k.lower() in (r["answer"] + " " + " ".join(x["text"] for x in r["sources"])).lower() for k in keys)
        result["in"] += ok
        print(f"{'PASS' if ok else 'FAIL'} score={best(question)[0]:.3f} cos={best(question)[1]:.3f} lex={best(question)[2]:.2f}  {question}")
    print("\n-- unrelated (must refuse with the fixed message)")
    for question in fixtures.UNRELATED:
        r = ask.answer(RECORD_ID, question, [])
        ok = (not r["found"]) and r["answer"] == ask.NOT_FOUND
        result["unrelated"] += ok
        print(f"{'PASS' if ok else 'FAIL'} score={best(question)[0]:.3f} cos={best(question)[1]:.3f} lex={best(question)[2]:.2f}  {question}")
    print("\n-- edge cases")
    for question, should_answer in fixtures.EDGE:
        r = ask.answer(RECORD_ID, question, [])
        ok = bool(r["found"]) == should_answer
        result["edge"] += ok
        print(f"{'PASS' if ok else 'FAIL'} score={best(question)[0]:.3f} cos={best(question)[1]:.3f} lex={best(question)[2]:.2f} expect={'answer' if should_answer else 'refuse'}  {question}")
    total = len(fixtures.IN_PDF) + len(fixtures.UNRELATED) + len(fixtures.EDGE)
    passed = sum(result.values())
    print(f"\nin-PDF {result['in']}/{len(fixtures.IN_PDF)}  unrelated {result['unrelated']}/{len(fixtures.UNRELATED)}  edge {result['edge']}/{len(fixtures.EDGE)}  total {passed}/{total} = {passed / total:.0%}")
    return result


if __name__ == "__main__":
    run()
