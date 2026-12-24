@echo off
setlocal EnableExtensions
chcp 65001 >nul
cd /d "%~dp0..\.."
echo ============================================
echo   SMART ATTENDANCE AI - Instalasi Windows
echo ============================================

rem Cari PHP: PATH lebih dulu, lalu lokasi bawaan XAMPP
set "PHP=php"
where php >nul 2>nul || set "PHP=C:\xampp\php\php.exe"
"%PHP%" -v >nul 2>nul || (echo [GAGAL] PHP tidak ditemukan. Pasang XAMPP atau tambahkan C:\xampp\php ke PATH. & goto :fail)

"%PHP%" -r "exit(PHP_VERSION_ID >= 80300 ? 0 : 1);" || (echo [GAGAL] Butuh PHP 8.3 atau lebih baru. Perbarui XAMPP. & goto :fail)
for %%E in (pdo_mysql mbstring openssl curl fileinfo dom zip gd) do (
    "%PHP%" -r "exit(extension_loaded('%%E') ? 0 : 1);" || (echo [GAGAL] Ekstensi %%E belum aktif. Buka php.ini, hapus tanda ; di depan extension=%%E, lalu ulangi. & goto :fail)
)
where composer >nul 2>nul || (echo [GAGAL] Composer tidak ditemukan. Unduh dari https://getcomposer.org & goto :fail)

echo.
echo [1/4] Memasang pustaka PHP...
call composer install --no-dev --no-interaction --prefer-dist || goto :fail

echo.
echo [2/4] Menyiapkan .env dan kunci rahasia...
"%PHP%" artisan attendance:prepare || goto :fail

echo.
echo [3/4] Menyiapkan lingkungan Python...
set "PY="
for %%V in (3.13 3.12) do if not defined PY (py -%%V -c "import sys" >nul 2>nul && set "PY=py -%%V")
if not defined PY (python -c "import sys; sys.exit(0 if (3,12) <= sys.version_info[:2] <= (3,13) else 1)" >nul 2>nul && set "PY=python")
if not defined PY (echo [GAGAL] Butuh Python 3.12 atau 3.13 64-bit dari https://python.org & goto :fail)
if not exist "ai-service\.venv\Scripts\python.exe" (%PY% -m venv ai-service\.venv || goto :fail)
"ai-service\.venv\Scripts\python.exe" -m pip install --upgrade pip --quiet
"ai-service\.venv\Scripts\python.exe" -m pip install -r ai-service\requirements.txt || goto :fail

echo.
echo [4/4] Memeriksa berkas model AI...
"ai-service\.venv\Scripts\python.exe" ai-service\scripts\verify_models.py || goto :fail

echo.
echo Selesai. Langkah berikutnya:
echo   1. Nyalakan Apache dan MySQL di XAMPP Control Panel.
echo   2. Jalankan scripts\windows\start-ai.bat
echo   3. Atur Virtual Host (docs\panduan-instalasi.md) atau jalankan: php artisan serve
echo   4. Buka alamat aplikasi di browser untuk memulai wizard instalasi.

pause
exit /b 0
:fail
echo.
pause
exit /b 1
