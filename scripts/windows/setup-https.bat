@echo off
setlocal EnableExtensions
chcp 65001 >nul
cd /d "%~dp0..\.."
rem Membuat sertifikat lokal tepercaya dengan mkcert (https://github.com/FiloSottile/mkcert)
where mkcert >nul 2>nul || (echo mkcert belum terpasang. Jalankan: winget install FiloSottile.mkcert & goto :fail)
set /p HOSTS=Nama host dan IP server, pisahkan dengan spasi (contoh: absensi.local 192.168.1.10): 
if "%HOSTS%"=="" goto :fail
if not exist "deployment\certs" mkdir "deployment\certs"
mkcert -install || goto :fail
mkcert -cert-file deployment\certs\server.pem -key-file deployment\certs\server-key.pem %HOSTS% || goto :fail
echo.
echo Sertifikat dibuat di deployment\certs. Pasang konfigurasi deployment\apache\smart-attendance-ssl.conf.
echo Setiap ponsel atau komputer pegawai harus memercayai rootCA.pem dari folder berikut:
mkcert -CAROOT
echo Jangan pernah membagikan rootCA-key.pem.

pause
exit /b 0
:fail
echo.
pause
exit /b 1
