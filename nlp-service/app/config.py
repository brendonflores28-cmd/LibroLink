"""Settings read from environment variables (see .env.example)."""
import os
from pathlib import Path

from dotenv import load_dotenv

load_dotenv()

API_KEY = os.getenv("API_KEY", "")
if os.getenv("APP_ENV") == "production" and API_KEY in ("", "change-me"):
    raise RuntimeError("Set a strong API_KEY before running the NLP service in production.")
STORAGE_DIR = Path(os.getenv("STORAGE_DIR", "./storage")).resolve()
EMBED_MODEL = os.getenv("EMBED_MODEL", "sentence-transformers/all-MiniLM-L6-v2")
CHUNK_WORDS = int(os.getenv("CHUNK_WORDS", "300"))
TOP_K = int(os.getenv("TOP_K", "5"))
# Ask-the-PDF refuses to answer when the best passage scores below this (cosine + 0.3 * exact-word share).
ASK_MIN_SCORE = float(os.getenv("ASK_MIN_SCORE", "0.35"))
# Passages given to the answer writer must also reach this share of the best score.
# Refuse when this share of the question's topic words never appears in the PDF, unless one sentence matches very strongly.
ASK_MAX_MISSING = float(os.getenv("ASK_MAX_MISSING", "0.5"))
ASK_STRONG_COS = float(os.getenv("ASK_STRONG_COS", "0.6"))
ASK_PASSAGE_RATIO = float(os.getenv("ASK_PASSAGE_RATIO", "0.75"))
TESSERACT_CMD = os.getenv("TESSERACT_CMD", "")
OCR_LANG = os.getenv("OCR_LANG", "eng")
# Which LLM writes answers: "gemini" (free tier), "bedrock" (AWS) or "ollama" (local).
LLM_PROVIDER = os.getenv("LLM_PROVIDER", "gemini").lower()
GEMINI_API_KEY = os.getenv("GEMINI_API_KEY", "")
GEMINI_MODEL = os.getenv("GEMINI_MODEL", "gemini-3.5-flash")
GEMINI_FALLBACK_MODELS = [m.strip() for m in os.getenv("GEMINI_FALLBACK_MODELS", "gemini-3.5-flash-lite,gemini-flash-lite-latest,gemini-3.1-flash-lite,gemini-flash-latest,gemini-3-flash-preview").split(",") if m.strip()]
OLLAMA_URL = os.getenv("OLLAMA_URL", "http://127.0.0.1:11434")
OLLAMA_MODEL = os.getenv("OLLAMA_MODEL", "llama3.2")
AWS_REGION = os.getenv("AWS_REGION", "us-east-1")
BEDROCK_MODEL_ID = os.getenv("BEDROCK_MODEL_ID", "anthropic.claude-3-haiku-20240307-v1:0")

STORAGE_DIR.mkdir(parents=True, exist_ok=True)
