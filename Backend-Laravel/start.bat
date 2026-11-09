@echo off
REM PHP defaults (2 MB upload limit) reject real PDFs, so the limits are raised here.
cd /d "%~dp0public"
php -d upload_max_filesize=64M -d post_max_size=70M -d memory_limit=512M -d max_execution_time=300 -S 127.0.0.1:8000 ..\vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php
