"""Sweep the fusion weights and thresholds of app/hybrid.py on the query sets (reads the live index, no server needed).

Usage:  .venv\Scripts\python eval\tune_search.py
"""
import itertools
import json
import sys
import warnings
from pathlib import Path

warnings.filterwarnings("ignore")
sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
sys.stdout.reconfigure(encoding="utf-8")
from app import hybrid  # noqa: E402

QUERIES = json.loads((Path(__file__).parent / "search_queries.json").read_text(encoding="utf-8"))
NEGATIVE = ["capital of France", "what is 2+2", "xyzzy plugh", "write a poem", "who is the president"]


def evaluate() -> tuple[float, float, int]:
    top1 = mrr = 0.0
    for item in QUERIES:
        ids = [r["record_id"] for r in hybrid.search(item["q"], 50, 0)]
        rank = next((i + 1 for i, rid in enumerate(ids) if rid in item["expect"]), None)
        top1 += rank == 1
        mrr += 1 / rank if rank else 0
    false_hits = sum(len(hybrid.search(q, 50, 0)) > 0 for q in NEGATIVE)
    return top1 / len(QUERIES), mrr / len(QUERIES), false_hits


if __name__ == "__main__":
    print("RRF weights (keyword, record, chunk) | top-1  MRR  unrelated queries that return results")
    for kw, rec, chunk in itertools.product((0.5, 1.0, 1.5), (0.5, 0.9, 1.3), (0.0, 0.4, 0.7, 1.0)):
        hybrid.RRF_W.update({"keyword": kw, "record": rec, "chunk": chunk})
        t1, m, f = evaluate()
        print(f"({kw}, {rec}, {chunk}) | {t1:.2f}  {m:.3f}  {f}")
    hybrid.RRF_W.update({"keyword": 1.0, "record": 0.9, "chunk": 0.7})
    print("\nThresholds (min coverage, min record cos, min chunk cos)")
    for cov, rc, cc in itertools.product((0.2, 0.3, 0.45), (0.25, 0.3, 0.38), (0.36, 0.42, 0.5)):
        hybrid.MIN_COVERAGE, hybrid.MIN_REC_COS, hybrid.MIN_CHUNK_COS = cov, rc, cc
        t1, m, f = evaluate()
        print(f"({cov}, {rc}, {cc}) | {t1:.2f}  {m:.3f}  {f}")
