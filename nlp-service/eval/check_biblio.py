"""Runs biblio.extract on every stored PDF and checks each value is a substring of the PDF text."""
import sys, warnings, glob, json
warnings.filterwarnings("ignore")
sys.path.insert(0, ".")
from app import biblio, extract
sys.stdout.reconfigure(encoding="utf-8")
bad = 0
for f in sorted(glob.glob(sys.argv[1] + "/*.pdf")):
    data = open(f, "rb").read()
    pages, _ = extract.extract_pages(data)
    res = biblio.extract(data, pages)
    text = [biblio.norm(p) for p in pages]
    flat = []
    if "title" in res: flat.append(("title", res["title"]))
    flat += [("author", a) for a in res.get("authors", [])]
    flat += [(k, res[k]) for k in ("year", "institution", "degree", "adviser") if k in res]
    for k, v in flat:
        if v["value"] not in text[v["page"] - 1]:
            bad += 1; print("  NOT SUBSTRING", k, repr(v["value"]))
    print(f.split("\\")[-1].split("/")[-1], "|", res.get("title", {}).get("value"), "|", [a["value"] for a in res.get("authors", [])], "|", res.get("year", {}).get("value"), "|", res.get("institution", {}).get("value"), "|", res.get("degree", {}).get("value"))
print("violations:", bad)
