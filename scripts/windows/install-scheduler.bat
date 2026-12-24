@echo off
setlocal EnableExtensions
chcp 65001 >nul
cd /d "%~dp0..\.."
rem Mendaftarkan penjadwal Laravel (tiap menit) dan AI service (saat Windows masuk)
net session >nul 2>nul || (echo Klik kanan berkas ini lalu pilih Run as administrator. & pause & exit /b 1)
set "PHPW=C:\xampp\php\php-win.exe"
if not exist "%PHPW%" for /f "delims=" %%P in ('where php-win 2^>nul') do set "PHPW=%%P"
if not exist "%PHPW%" (echo php-win.exe tidak ditemukan. Sesuaikan variabel PHPW di berkas ini. & pause & exit /b 1)
schtasks /create /f /tn "SmartAttendance Scheduler" /sc minute /mo 1 /tr "\"%PHPW%\" \"%CD%\artisan\" schedule:run" || goto :fail
schtasks /create /f /tn "SmartAttendance AI Service" /sc onlogon /tr "\"%CD%\scripts\windows\start-ai.bat\" /quiet" || goto :fail
echo Penjadwal terpasang. Periksa halaman Kesehatan Sistem dua menit lagi.
echo Untuk menghapus: schtasks /delete /tn "SmartAttendance Scheduler"

pause
exit /b 0
:fail
echo.
pause
exit /b 1
