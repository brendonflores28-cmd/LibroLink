"""Shared setup: a throwaway storage folder, no LLM, and the app on the import path."""
import os
import sys
import tempfile
from pathlib import Path

os.environ["STORAGE_DIR"] = tempfile.mkdtemp(prefix="librolink-test-")
os.environ["LLM_PROVIDER"] = "none"
ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT))
sys.path.insert(0, str(ROOT / "tests"))
