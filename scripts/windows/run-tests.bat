@echo off
setlocal EnableExtensions
chcp 65001 >nul
cd /d "%~dp0..\.."

rem Cari PHP: PATH lebih dulu, lalu lokasi bawaan XAMPP
set "PHP=php"
where php >nul 2>nul || set "PHP=C:\xampp\php\php.exe"
"%PHP%" -v >nul 2>nul || (echo [GAGAL] PHP tidak ditemukan. Pasang XAMPP atau tambahkan C:\xampp\php ke PATH. & goto :fail)

"%PHP%" artisan test || goto :fail
cd ai-service && .venv\Scripts\python.exe -m pip install -q -r requirements-dev.txt && .venv\Scripts\python.exe -m pytest -q tests || goto :fail

pause
exit /b 0
:fail
echo.
pause
exit /b 1
