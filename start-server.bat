@echo off
echo ============================================
echo School Management System - Quick Start
echo ============================================
echo.

REM Check if PHP is already installed
if exist "C:\php\php.exe" (
    echo PHP found at C:\php
    goto START_SERVER
)

echo PHP not found. Please install PHP first:
echo.
echo 1. Download PHP 8.3 (Thread Safe) from: https://windows.php.net/download/
echo 2. Extract to C:\php
echo 3. Copy C:\php\php.ini-development to C:\php\php.ini
echo 4. Edit C:\php\php.ini and uncomment these lines:
echo    extension=pdo_pgsql
echo    extension=pgsql
echo 5. Run this script again
echo.
pause
start https://windows.php.net/download/
exit

:START_SERVER
echo.
echo Starting PHP server on http://127.0.0.1:8080...
echo.
echo PostgreSQL Database Config:
echo - Host: 127.0.0.1
echo - Database: sms1
echo - User: admin
echo - Password: admin
echo.
echo Press Ctrl+C to stop the server
echo ============================================
echo.

cd /d "c:\Users\GALAXY NETWORKS\Desktop\schoolmanagementsystem\sms"
"C:\php\php.exe" -S 127.0.0.1:8080 router.php

pause
