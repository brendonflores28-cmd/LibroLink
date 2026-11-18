# LibroLink

An NLP-Driven Institutional Research Knowledge Management System with Conversational Thesis Analysis

ITC 311 - Mindoro State University - Bongabong Campus

Team: Flores Brendon M., Masculino John Cedrick F., Noay Cris Dale D.

Status: Work in progress

## Run everything (Windows)

1. Start Laragon (MySQL, database `librolink_v3`).
2. First time only: `nlp-service\setup.bat`, `cd Frontend-React && npm install`, and for the API
   `composer install`, copy `.env.example` to `.env`, `php artisan key:generate`, `php artisan jwt:secret`, `php artisan migrate`.
3. Double-click `START-LIBROLINK.bat`. It opens three windows and the browser:
   - NLP service  http://127.0.0.1:8001
   - Laravel API  http://127.0.0.1:8000/api/v1
   - React app    http://127.0.0.1:5173

Test accounts (password `password`): `manager@manager.com` (manager), `librarian@test.com`, `faculty@test.com`, `student@test.com`, `juan@test.com`.

| Role | Lands on | Can do |
|---|---|---|
| Manager | /admin/users | users, change author, audit trail, sessions, review holds |
| Librarian | /records | create/edit/delete any record, upload PDF, review holds |
| Faculty | /my-records | own records, request access holds |
| Student | /search | search, read, cite, ask PDF, own records |

## Deploy

See [DEPLOY.md](DEPLOY.md) (Docker Compose, secrets, TLS, backups). Password rule for new accounts: 8+ characters with upper case, lower case and a number.

## How the main features behave

- **Faculty records** have no status field. A record created by faculty is published (status `A`) and searchable at once. Only librarians and managers set the status, shown as words (Approved, Under review, On hold, Archived). The API ignores a `status` sent by anyone else, so faculty cannot change a hold.
- **Citations** (APA 7, MLA 9, IEEE, Chicago, Harvard) use only text printed in the PDF. When a PDF is indexed, the NLP service reads title, authors, year, institution, degree and adviser from the title pages (`nlp-service/app/biblio.py`) and stores them with their page. Only the format changes. A missing field is left out and shown as "not found in PDF"; a record without a PDF shows a message that a PDF is needed.
- **Ask the PDF** answers only from the selected PDF. If the best passage scores below `ASK_MIN_SCORE` (nlp-service `.env`), or the question is a greeting, math, small talk or a creative request, the reply is the fixed message "I can't find an answer to that in this document. Please ask about the content of this PDF." With `GEMINI_API_KEY` set, the model gets only the retrieved passages and any answer they do not support is discarded; without a key the matching passages are shown.
- **Smart search** fuses keyword matching (BM25F over title, authors, keywords, abstract and PDF text; typos, plurals, synonyms, Taglish) with semantic matching of the abstract and of PDF passages (reciprocal rank fusion, `nlp-service/app/hybrid.py`). Each result shows a highlighted snippet, the page when the match is inside the PDF, and the fields that matched.

New and edited records are indexed automatically (the upload and the record forms dispatch `IndexRecord`). To index everything that exists, or to refresh after changing the search code:

```
cd Backend-Laravel
php artisan records:reindex            # all records
php artisan records:reindex --missing  # only records not indexed yet
```

## Tests

```
cd Backend-Laravel ; php artisan test                       # PHPUnit
cd nlp-service     ; .venv\Scripts\python -m pytest tests   # NLP service: citations, ask-PDF, search
cd Frontend-React  ; npm run build
cd e2e             ; npm install ; npx playwright test      # needs the whole stack running (START-LIBROLINK.bat)
cd nlp-service     ; .venv\Scripts\python eval\eval_search.py   # top-5 hit rate on 30 queries (service running)
cd nlp-service     ; .venv\Scripts\python eval\eval_ask.py      # ask-PDF pass rate on the generated test PDF
```

## Running without the NLP service

The Python NLP service gives the best search and answers, but the site no longer depends on it. If it is switched off
(for example when the computer that runs it is off), Ask-the-PDF reads the PDF text inside Laravel and asks Gemini directly
with the same strict rules (answers only from the PDF, page citations, the fixed "I can't find an answer…" message).
Set `GEMINI_API_KEY` in `Backend-Laravel/.env` to turn this on. Search falls back to keywords, and citations that were
already extracted stay available. Scanned PDFs without a text layer still need the NLP service for OCR.
