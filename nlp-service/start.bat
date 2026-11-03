@echo off
cd /d "%~dp0"
if not exist .venv\Scripts\python.exe (
    echo Run setup.bat first.
    pause
    exit /b 1
)
.venv\Scripts\python.exe -c "import uvicorn, fastapi, sentence_transformers" 2>nul
if errorlevel 1 (
    echo Packages are missing. Run:  .venv\Scripts\python -m pip install -r requirements.txt
    pause
    exit /b 1
)
echo LibroLink NLP service at http://127.0.0.1:8001  (docs: /docs, Ctrl+C to stop)
.venv\Scripts\python.exe -m uvicorn app.main:app --host 127.0.0.1 --port 8001
