@echo off
REM ============================================================
REM  One click start for LibroLink: NLP service, Laravel API, React app.
REM  Start Laragon (MySQL) first. First time only:
REM    nlp-service\setup.bat   (Python packages, about 2 GB)
REM    Backend-Laravel: composer install, copy .env.example to .env, php artisan key:generate, php artisan migrate
REM ============================================================
cd /d "%~dp0"
start "LibroLink NLP service (8001)" cmd /k "cd /d %~dp0nlp-service && start.bat"
start "LibroLink API (8000)" cmd /k "cd /d %~dp0Backend-Laravel && start.bat"
start "LibroLink web (5173)" cmd /k "cd /d %~dp0Frontend-React && start.bat"

echo Waiting 30 seconds for the NLP model to load...
timeout /t 30 /nobreak >nul
cd /d "%~dp0Backend-Laravel"
call php artisan records:reindex --missing
echo.
echo Open http://127.0.0.1:5173 in your browser.
start "" http://127.0.0.1:5173
pause
