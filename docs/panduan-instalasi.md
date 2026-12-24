# Panduan instalasi Windows dan XAMPP

## Kebutuhan

| Perangkat lunak | Versi | Catatan |
| --- | --- | --- |
| Windows | 10 atau 11, 64-bit | |
| XAMPP | dengan PHP 8.3, 8.4, atau 8.5 | Laravel 13 tidak berjalan pada PHP 8.2 |
| Composer | 2.x | https://getcomposer.org |
| Python | 3.12 atau 3.13, 64-bit | Centang *Add python.exe to PATH* |
| Git | terbaru | Hanya bila mengambil dari repository |
| Node.js | 22 ke atas | Hanya bila memperbarui pustaka frontend; berkasnya sudah disertakan |

Sediakan RAM minimal 4 GB dan ruang disk 3 GB.

## Langkah instalasi

1. Pasang XAMPP, Composer, Python, dan Git.
2. Buka `C:\xampp\php\php.ini`, hapus tanda `;` di depan `extension=gd`, `extension=zip`, `extension=intl`, dan `extension=sodium`, lalu simpan.
3. Ambil proyek:
   ```bat
   cd C:\xampp
   git clone https://github.com/bomoioi-hub/SMART-ATTENDANCE.git smart-attendance-ai
   ```
   Tanpa Git, ekstrak berkas ZIP ke folder yang sama.
4. Bila Anda memiliki paket distribusi resmi, salin `distribution.env` ke folder `deployment`. Lakukan ini sebelum langkah berikutnya.
5. Klik dua kali `scripts\windows\install.bat`. Skrip memasang pustaka PHP, membuat `.env` beserta seluruh kunci rahasia, menyiapkan lingkungan Python, dan memeriksa keutuhan model.
6. Nyalakan Apache dan MySQL di XAMPP Control Panel.
7. Jalankan `scripts\windows\start-ai.bat`. Biarkan jendela kecilnya tetap terbuka.
8. Pasang Virtual Host seperti di bawah.
9. Buka alamat aplikasi. Wizard instalasi muncul otomatis dan menangani pembuatan database, migrasi, identitas institusi, lisensi, serta akun Super Admin.
10. Jalankan `scripts\windows\install-scheduler.bat` sebagai administrator agar pengingat, penutupan harian, backup, dan retensi data berjalan otomatis.

### Bila skrip tidak dapat dipakai

```bat
composer install --no-dev
php artisan attendance:prepare
py -3.13 -m venv ai-service\.venv
ai-service\.venv\Scripts\pip install -r ai-service\requirements.txt
cd ai-service && .venv\Scripts\python main.py
```

Migrasi dan data acuan dijalankan oleh wizard. Padanan manualnya adalah `php artisan migrate --force` dan `php artisan db:seed --force`.

## Virtual Host

Tambahkan isi `deployment\apache\smart-attendance.conf` ke `C:\xampp\apache\conf\extra\httpd-vhosts.conf`, sesuaikan path, lalu tambahkan baris berikut ke `C:\Windows\System32\drivers\etc\hosts`:

```
127.0.0.1 absensi.local
```

Ubah `APP_URL` di `.env` menjadi alamat yang sama, lalu mulai ulang Apache. `DocumentRoot` harus menunjuk ke folder `public`, bukan ke folder proyek.

## HTTPS untuk akses dari ponsel

Browser hanya memberikan kamera dan lokasi pada *secure context*, yaitu HTTPS atau `localhost`. Membuka `http://192.168.1.10` dari ponsel akan menampilkan aplikasi, tetapi tombol kamera tidak akan berfungsi.

1. Pasang mkcert: `winget install FiloSottile.mkcert`.
2. Jalankan `scripts\windows\setup-https.bat` dan isi nama host serta IP server, misalnya `absensi.local 192.168.1.10`.
3. Pasang isi `deployment\apache\smart-attendance-ssl.conf` dan pastikan `mod_ssl` aktif di `httpd.conf`.
4. Ubah `APP_URL` menjadi `https://...` dan `SESSION_SECURE_COOKIE=true` di `.env`, lalu mulai ulang Apache.
5. Pasang `rootCA.pem` di setiap perangkat pegawai. Di Android: *Setelan, Keamanan, Enkripsi dan kredensial, Pasang sertifikat, Sertifikat CA*. Di iPhone: kirim berkasnya, pasang profilnya, lalu aktifkan di *Pengaturan, Umum, Mengenai, Pengaturan Kepercayaan Sertifikat*.

Untuk banyak perangkat, domain sungguhan dengan sertifikat Let's Encrypt jauh lebih mudah dikelola daripada memasang sertifikat akar di setiap ponsel. Jangan pernah membagikan `rootCA-key.pem`.

## Setelah masuk pertama kali

1. **Identitas institusi**: isi logo, warna, dan penanda tangan laporan.
2. **Unit kerja** dan **Jabatan**: lengkapi data master.
3. **Jadwal kerja** dan **Hari libur**: sesuaikan jam dan masukkan hari libur yang berlaku.
4. **Area GPS**: gambar batas wilayah. Selama belum ada area, absensi di kantor ditolak.
5. **Data pegawai**: tambah satu per satu atau import Excel, dan tetapkan atasan langsung.
6. Minta satu pegawai percobaan menyetujui kebijakan privasi, mendaftarkan wajah, lalu absen masuk dan pulang.
7. Buka **Kesehatan sistem** dan pastikan semua baris berstatus Baik.

## Pengujian absensi

Uji sebelum dipakai umum: absen di dalam area, absen di luar area (harus ditolak), absen kedua kali (harus ditolak), foto cetak dan foto di layar ponsel (harus ditolak), serta absen saat AI service dimatikan (harus menawarkan verifikasi manual).
