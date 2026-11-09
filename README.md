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
