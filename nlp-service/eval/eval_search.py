"""Top-1 / top-5 hit rate, MRR and latency of POST /search on the queries in search_queries.json.

Two sets: "core" (20 queries) and "hard" (10: author names, typos, Taglish).
Usage (service running):  .venv\Scripts\python eval\eval_search.py
"""
import json
import sys
import time
import urllib.request
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from app import config  # noqa: E402

sys.stdout.reconfigure(encoding="utf-8")
URL = "http://127.0.0.1:8001/search"


def search(q: str, k: int = 50) -> list[dict]:
    req = urllib.request.Request(URL, data=json.dumps({"query": q, "k": k}).encode(),
                                 headers={"Content-Type": "application/json", "X-Api-Key": config.API_KEY})
    with urllib.request.urlopen(req, timeout=300) as r:
        return json.loads(r.read())["results"]


if __name__ == "__main__":
    queries = json.loads((Path(__file__).parent / "search_queries.json").read_text(encoding="utf-8"))
    search("warm up")
    stats = {}
    for item in queries:
        t = time.perf_counter()
        ids = [r["record_id"] for r in search(item["q"])]
        ms = (time.perf_counter() - t) * 1000
        rank = next((i + 1 for i, rid in enumerate(ids) if rid in item["expect"]), None)
        s = stats.setdefault(item["set"], {"n": 0, "top1": 0, "top5": 0, "rr": 0.0, "ms": []})
        s["n"] += 1
        s["top1"] += rank == 1
        s["top5"] += bool(rank and rank <= 5)
        s["rr"] += 1 / rank if rank else 0
        s["ms"].append(ms)
        print(f"{'HIT ' if rank and rank <= 5 else 'MISS'} rank={rank}  {ms:5.0f}ms  [{item['set']}] {item['q']!r:55} top5={ids[:5]} expect={item['expect']}")
    allms = [m for s in stats.values() for m in s["ms"]]
    total = {"n": 0, "top1": 0, "top5": 0, "rr": 0.0}
    for name, s in stats.items():
        print(f"{name:5} n={s['n']:2}  top-5 {s['top5']}/{s['n']} = {s['top5']/s['n']:.0%}  top-1 {s['top1']/s['n']:.0%}  MRR {s['rr']/s['n']:.2f}")
        for k in total:
            total[k] += s[k]
    n = total["n"]
    print(f"all   n={n}  top-5 {total['top5']}/{n} = {total['top5']/n:.0%}  top-1 {total['top1']/n:.0%}  MRR {total['rr']/n:.2f}   latency mean {sum(allms)/len(allms):.0f} ms, max {max(allms):.0f} ms")
