@echo off
rem Starts SEO Auditor on Windows and opens it in the browser.
cd /d "%~dp0"

set PHP=
where php >nul 2>nul && set PHP=php
for %%p in (C:\xampp D:\xampp C:\xammp D:\xammp) do if not defined PHP if exist %%p\php\php.exe set PHP=%%p\php\php.exe
if not defined PHP (
    echo PHP was not found. Install XAMPP, or add PHP to the PATH.
    pause
    exit /b 1
)

if not exist node_modules\lighthouse where npm >nul 2>nul && (
    echo Installing Lighthouse. This happens once and takes about a minute.
    call npm install --no-fund --no-audit
)

start "" http://localhost:8000
%PHP% -S localhost:8000 -t public
