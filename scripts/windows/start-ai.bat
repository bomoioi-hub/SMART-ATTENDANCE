@echo off
setlocal EnableExtensions
chcp 65001 >nul
cd /d "%~dp0..\.."
if not exist "ai-service\.venv\Scripts\pythonw.exe" (echo Lingkungan Python belum ada. Jalankan install.bat lebih dulu. & goto :fail)
curl -s -m 3 http://127.0.0.1:8100/health >nul 2>nul && (echo AI service sudah berjalan. & goto :done)
if not exist "ai-service\storage" mkdir "ai-service\storage"
echo Menyalakan AI service...
start "" /min cmd /c "cd /d ai-service && .venv\Scripts\python.exe main.py >> storage\ai-service.log 2>&1"
for /l %%i in (1,1,30) do (
    curl -s -m 2 http://127.0.0.1:8100/health >nul 2>nul && (echo AI service aktif di http://127.0.0.1:8100 & goto :done)
    ping -n 2 127.0.0.1 >nul
)
echo [GAGAL] AI service tidak menjawab dalam 30 detik. Lihat ai-service\storage\ai-service.log
goto :fail
:done
if "%~1"=="/quiet" exit /b 0
pause
exit /b 0
:fail
if "%~1"=="/quiet" exit /b 1
pause
exit /b 1
