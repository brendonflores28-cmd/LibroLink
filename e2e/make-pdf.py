"""Writes e2e/.tmp/test-thesis.pdf, the PDF that the upload test uses.

Run it with the NLP service's Python, once before the tests (npm test does it for you):
    ..\\nlp-service\\.venv\\Scripts\\python make-pdf.py
"""
import sys
from pathlib import Path

here = Path(__file__).resolve().parent
sys.path.insert(0, str(here.parent / "nlp-service"))

from tests.fixtures import build_pdf  # noqa: E402

target = here / ".tmp" / "test-thesis.pdf"
target.parent.mkdir(exist_ok=True)
target.write_bytes(build_pdf())
print("wrote", target)
