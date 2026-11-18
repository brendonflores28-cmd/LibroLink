# Deploying LibroLink

Stack: nginx + React build (`web`), Laravel API on PHP-FPM (`api`), Python NLP service (`nlp`), MySQL 8 (`db`).
Only `web` is published. `api`, `nlp` and `db` stay on the private Docker network.

## 1. Prepare secrets

```
cd Backend-Laravel
php artisan key:generate --show      # APP_KEY
```

Copy `.env.production.example` to `.env` in the repository root and fill every value:
`APP_URL` (your https address), `APP_KEY`, `SANCTUM_STATEFUL_DOMAINS` (your domain, no https://), `DB_PASSWORD`, `DB_ROOT_PASSWORD`, `NLP_SERVICE_KEY`.
Use long random values. `GEMINI_API_KEY` is optional: without it ask-PDF quotes the matching passages.

## 2. Start

```
docker compose up -d --build
```

The API container runs `php artisan migrate --force` on every start (it never drops data).
The first NLP start downloads the embedding model (about 90 MB).

Put a TLS terminator in front of port 8080 (Caddy, Traefik, Cloudflare, or nginx with certbot) and forward
`X-Forwarded-Proto: https`. Browsers should reach LibroLink only over HTTPS.

## 3. First accounts

Create the first manager from the API container, then log in and create the other accounts on the Users page:

```
docker compose exec api php artisan tinker --execute="App\Models\User::create(['name'=>'Library Manager','email'=>'you@school.edu','password'=>'ChangeMe123','is_manager'=>true]);"
```

Change that password immediately. Accounts that register themselves are students. A manager sets roles (student, faculty, librarian).

## 4. Existing data

To keep the data from a Laragon database, restore a dump into the `db` container
(`docker compose exec -T db mysql -uroot -p"$DB_ROOT_PASSWORD" librolink < dump.sql`), then run
`docker compose exec api php artisan records:reindex` so smart search knows every record.
Uploaded PDFs live in the `pdfdata` volume, the search index in `nlpdata`, the database in `dbdata`. Back all three up.

## Security checklist (already built in)

- Laravel Sanctum: the React app signs in with a cookie session (SPA authentication: CSRF cookie, then login); API clients such as Postman get a personal access token (Bearer, 120 minute lifetime). Abilities come from the user's role. Sessions can be ended from the Sessions page.
- Login and register are limited to 5 tries per minute per e-mail and IP; the API to 120 requests per minute.
- Passwords need 8+ characters with upper case, lower case and a number.
- E-mail, role and status of other users are visible only to managers and librarians.
- PDF uploads are checked for the real `%PDF-` header, stored outside the web root, streamed only to allowed users, watermarked in the viewer.
- Security headers on API and web (CSP, nosniff, frame deny, referrer policy, HSTS over HTTPS), CORS limited to `APP_URL`.
- `APP_DEBUG=false` in production, so errors never show file paths.
- The NLP service refuses to start in production with the default key and is not exposed to the internet.

## Running without Docker

Any host with PHP 8.3 (pdo_mysql, intl, zip), MySQL 8, Python 3.12 and Node 22 works:
`composer install --no-dev`, set `APP_ENV=production` and `APP_DEBUG=false` in `Backend-Laravel/.env`,
`php artisan migrate --force && php artisan config:cache && php artisan route:cache`,
`npm ci && npm run build` in `Frontend-React` (set `VITE_API_URL` to your API URL, and `CORS_ALLOWED_ORIGINS` in the API `.env`),
serve `Frontend-React/dist` and `Backend-Laravel/public` from nginx or Apache with `upload_max_filesize=64M` and `post_max_size=70M`.

## Hostinger shared hosting (what the live site uses)
Layout: `public_html/` holds the React build (`npm run build`), `index.php` and `.htaccess`; the Laravel app lives next to it in `laravel/` so `.env` and the PDFs are never public.
The ready-made `public_html/.htaccess` is `Backend-Laravel/deploy/hostinger-public_html.htaccess`. It sends `/api` and `/sanctum` to Laravel,
serves `.mjs` files as JavaScript (the PDF viewer needs it), switches directory listings off and answers unknown addresses with a real HTTP 404
(the React app then shows its "Page not found" screen). After editing `laravel/.env`, run `php artisan optimize:clear && php artisan optimize`.
