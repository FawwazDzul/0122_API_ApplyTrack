@echo off
title ApplyTrack REST API Server (Port 8000)
cd /d "%~dp0"

set "PHP_BIN=php"
if exist "D:\laragon\bin\php\php-8.4.21-nts-Win32-vs17-x64\php.exe" (
    set "PHP_BIN=D:\laragon\bin\php\php-8.4.21-nts-Win32-vs17-x64\php.exe"
)

REM Auto-start MySQL XAMPP jika belum menyala
tasklist /FI "IMAGENAME eq mysqld.exe" 2>nul | find /I "mysqld.exe" >nul
if errorlevel 1 (
    if exist "C:\xampp\mysql\bin\mysqld.exe" (
        echo [INFO] Menyalakan MySQL XAMPP otomatis...
        start "" /min "C:\xampp\mysql\bin\mysqld.exe" --defaults-file="C:\xampp\mysql\bin\my.ini"
        timeout /t 2 /nobreak >nul
    ) else (
        echo [PERINGATAN] MySQL belum berjalan. Silakan Start MySQL di XAMPP Control Panel.
    )
) else (
    echo [OK] MySQL sudah berjalan di port 3306.
)

echo ========================================================
echo   ApplyTrack REST API Backend (Laravel 12 + MySQL)
echo ========================================================
echo   Health Check  : http://127.0.0.1:8000/api/health
echo   Emulator URL  : http://10.0.2.2:8000/api/
echo   Demo Student  : student@applytrack.test / password123
echo   Demo Recruiter: recruiter@applytrack.test / password123
echo   Tekan Ctrl+C untuk mematikan server API.
echo ========================================================
echo.

"%PHP_BIN%" artisan serve --host=127.0.0.1 --port=8000
