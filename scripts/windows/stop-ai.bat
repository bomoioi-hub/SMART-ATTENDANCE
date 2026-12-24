@echo off
setlocal EnableExtensions
chcp 65001 >nul
cd /d "%~dp0..\.."
set "PIDFILE=ai-service\storage\ai-service.pid"
if not exist "%PIDFILE%" (echo AI service tidak sedang berjalan. & goto :end)
set /p PID=<"%PIDFILE%"
rem Hanya hentikan bila PID itu memang proses Python, agar proses lain yang memakai PID sama tidak ikut mati
tasklist /fi "PID eq %PID%" /fo csv /nh | findstr /i "python" >nul || (echo Proses sudah tidak ada. & del "%PIDFILE%" & goto :end)
taskkill /pid %PID% /t /f >nul && (echo AI service dihentikan. & del "%PIDFILE%" 2>nul)
:end
pause
