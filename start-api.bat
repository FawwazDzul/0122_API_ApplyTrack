@echo off
title ApplyTrack REST API Server (Port 8000)
cd /d "%~dp0"

set "PHP_BIN=php"
if exist "D:\laragon\bin\php\php-8.4.21-nts-Win32-vs17-x64\php.exe" (
    set "PHP_BIN=D:\laragon\bin\php\php-8.4.21-nts-Win32-vs17-x64\php.exe"
)

echo ========================================================
echo   ApplyTrack REST API Backend (Laravel 12 + MySQL)
echo ========================================================
echo   Health Check : http://127.0.0.1:8000/api/health
echo   Emulator URL : http://10.0.2.2:8000/api/
echo   Demo Student : student@applytrack.test / password123
echo   Demo Recruiter: recruiter@applytrack.test / password123
echo --------------------------------------------------------
echo   Pastikan MySQL di XAMPP Control Panel sudah START.
echo   Tekan Ctrl+C untuk menghentikan server.
echo ========================================================
echo.

"%PHP_BIN%" artisan serve --host=127.0.0.1 --port=8000
pause
