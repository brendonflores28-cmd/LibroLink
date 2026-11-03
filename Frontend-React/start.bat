@echo off
cd /d "%~dp0"
if not exist node_modules call npm install
if not exist .env copy .env.example .env
call npm run dev -- --host 127.0.0.1 --port 5173
