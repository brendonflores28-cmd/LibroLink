# LibroLink NLP service

Python FastAPI service that does the language processing for LibroLink
(Chapter 3, System Design). Only the Laravel backend talks to it.

| Endpoint | Purpose | Proposal |
|---|---|---|
| `POST /records/{id}/index` | PDF text (PyMuPDF), OCR for scanned pages (Tesseract), 300-word chunks with page numbers, embeddings, TextRank keywords and summary | FR-03, FR-04, FR-05 |
| `PUT /records/{id}/abstract` | Index a record that has no PDF yet (title + abstract only) | FR-05 |
| `GET/PUT /records/{id}/pages` | Read or correct the extracted text, then re-index | FR-03 |
| `POST /search` | Semantic search: cosine similarity between the query and every abstract | FR-06, FR-07 |
| `GET /records/{id}/related` | Most similar records | FR-13 |
| `POST /records/{id}/ask` | Retrieval-augmented answer from one paper, with source pages | FR-09, FR-10 |

## Setup (Windows)
1. Install **Python 3.11** (tick "Add to PATH").
2. Optional, for scanned PDFs: install **Tesseract OCR 5**
   (https://github.com/UB-Mannheim/tesseract/wiki) and set `TESSERACT_CMD` in `.env`,
   for example `C:\Program Files\Tesseract-OCR\tesseract.exe`.
3. Double-click `setup.bat` (installs packages; the first run downloads the
   all-MiniLM-L6-v2 model, about 90 MB).
4. In `.env`, set `API_KEY` to the same value as `NLP_SERVICE_KEY` in `Backend-Laravel/.env`.
5. Double-click `start.bat`. Check http://127.0.0.1:8001/health

## The LLM that writes answers
Answers are written by an LLM using only the five passages closest to the
question. Choose it with `LLM_PROVIDER` in `.env`:

| Provider | Cost | Setup |
|---|---|---|
| `gemini` (default) | Free tier | Get a key at https://aistudio.google.com/apikey and put it in `GEMINI_API_KEY` |
| `bedrock` | Paid (AWS) | Set the `AWS_` keys and `BEDROCK_MODEL_ID`, enable the model in the Bedrock console |
| `ollama` | Free, offline | Install Ollama, run `ollama pull llama3.2`, keep Ollama open |

If `GEMINI_MODEL` stops working, open AI Studio, copy the name of a current
"Flash" model, and paste it there.

Without a working provider the service still answers: it returns the
best-matching passages with their page numbers, and `/health` shows
`"llm": "fallback"`.

## Tests
```
.venv\Scripts\python -m pytest tests
```
