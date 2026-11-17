"""Writes the known-text test thesis (tests/fixtures.py) to a file:  python tests/make_test_pdf.py out.pdf"""
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
import fixtures  # noqa: E402

Path(sys.argv[1]).write_bytes(fixtures.build_pdf())
