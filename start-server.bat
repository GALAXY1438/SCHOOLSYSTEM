@echo off
setlocal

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

REM ---- Work out this computer's LAN (network) address ----
set "LANIP="
for /f "usebackq delims=" %%i in (`powershell -NoProfile -Command "Get-NetIPAddress -AddressFamily IPv4 ^| Where-Object PrefixOrigin -ne WellKnown ^| Where-Object IPAddress -notlike '127.*' ^| Select-Object -First 1 -ExpandProperty IPAddress"`) do set "LANIP=%%i"
if "%LANIP%"=="" set "LANIP=THIS-PC-IP"

REM ---- Open the firewall port (only works when run as Administrator) ----
net session >nul 2>&1
if %errorlevel%==0 (
    netsh advfirewall firewall add rule name="School Management System (8080)" dir=in action=allow protocol=TCP localport=8080 >nul 2>&1
)

echo.
echo Server starting...
echo.
echo   On THIS computer     :  http://127.0.0.1:8080
echo   On OTHER computers   :  http://%LANIP%:8080
echo.
echo   Type the second address into a web browser on any other
echo   computer or phone on the same network (Wi-Fi / LAN).
echo.
echo   If the other computers cannot connect:
echo     - Right-click this file and choose "Run as administrator"
echo       once, to open port 8080 in the firewall.
echo     - Make sure both computers are on the same network.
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
"C:\php\php.exe" -S 0.0.0.0:8080 router.php

pause
