# Deploying LibroLink

Stack: React build, Laravel API, Python NLP service, MySQL 8.

## Security checklist (already built in)

- Laravel Sanctum: the React app signs in with a cookie session (SPA authentication: CSRF cookie, then login); API clients such as Postman get a personal access token (Bearer, 120 minute lifetime). Abilities come from the user's role. Sessions can be ended from the Sessions page.
- Login and register are limited to 5 tries per minute per e-mail and IP; the API to 120 requests per minute.
- Passwords need 8+ characters with upper case, lower case and a number.
- E-mail, role and status of other users are visible only to managers and librarians.
- PDF uploads are checked for the real `%PDF-` header, stored outside the web root, streamed only to allowed users, watermarked in the viewer.
- Security headers on API and web (CSP, nosniff, frame deny, referrer policy, HSTS over HTTPS), CORS limited to `APP_URL`.
- `APP_DEBUG=false` in production, so errors never show file paths.
- The NLP service refuses to start in production with the default key and is not exposed to the internet.

## Any other host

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
