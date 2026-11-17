"""Latency of the hybrid search when the library is N times larger (copies the live index N times in a temp folder)."""
import os, shutil, sqlite3, sys, tempfile, time, warnings
warnings.filterwarnings("ignore")
times = int(sys.argv[1]) if len(sys.argv) > 1 else 10
src = os.path.join(os.path.dirname(__file__), "..", "storage", "librolink_nlp.db")
tmp = tempfile.mkdtemp(prefix="librolink-scale-")
shutil.copy(src, os.path.join(tmp, "librolink_nlp.db"))
os.environ["STORAGE_DIR"] = tmp
sys.path.insert(0, os.path.join(os.path.dirname(__file__), ".."))
sys.stdout.reconfigure(encoding="utf-8")
conn = sqlite3.connect(os.path.join(tmp, "librolink_nlp.db"))
ids = [r[0] for r in conn.execute("SELECT id FROM records")]
for n in range(1, times):
    for rid in ids:
        new = rid + 10000 * n
        conn.execute("INSERT INTO records (id, title, abstract, embedding, authors, keywords) SELECT ?, title, abstract, embedding, authors, keywords FROM records WHERE id = ?", (new, rid))
        conn.execute("INSERT INTO pages (record_id, page, text) SELECT ?, page, text FROM pages WHERE record_id = ?", (new, rid))
        conn.execute("INSERT INTO chunks (record_id, page, position, text, embedding) SELECT ?, page, position, text, embedding FROM chunks WHERE record_id = ?", (new, rid))
conn.commit()
from app import hybrid
queries = ["eswine farming QR code", "sistema ng pagsubaybay sa baboy", "mental helth of students", "teacher training needs", "licensure examination mathematics", "Guibone"]
t = time.perf_counter(); hybrid.search("warm up"); print(f"records: {len(ids) * times}; first query (builds index + loads model) {time.perf_counter() - t:.1f}s")
worst = 0
for q in queries:
    t = time.perf_counter(); r = hybrid.search(q, 200, 20); ms = (time.perf_counter() - t) * 1000; worst = max(worst, ms)
    print(f"{ms:6.0f} ms  {len(r):3} results  {q}")
print(f"worst {worst:.0f} ms")
