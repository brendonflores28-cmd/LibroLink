@echo off
REM LibroLink NLP service setup. Run once.
REM Uses "uv" with Python 3.12 if uv is installed (recommended), otherwise "python".
cd /d "%~dp0"

where uv >nul 2>nul
if not errorlevel 1 (
    echo Using uv with Python 3.12...
    if not exist .venv\Scripts\python.exe uv venv --python 3.12 .venv
    uv pip install --python .venv\Scripts\python.exe -r requirements.txt
    if errorlevel 1 goto :fail
    goto :done
)

echo uv not found, using python...
if not exist .venv\Scripts\python.exe python -m venv .venv
.venv\Scripts\python.exe -m pip install --upgrade pip
.venv\Scripts\python.exe -m pip install -r requirements.txt
if errorlevel 1 goto :fail

:done
if not exist .env copy .env.example .env
echo.
echo Done. Put your GEMINI_API_KEY in nlp-service\.env, then run start.bat
pause
exit /b 0

:fail
echo.
echo Installing packages failed. If Python is broken, install uv:
echo     powershell -ExecutionPolicy ByPass -c "irm https://astral.sh/uv/install.ps1 | iex"
echo then run this setup.bat again.
pause
exit /b 1
