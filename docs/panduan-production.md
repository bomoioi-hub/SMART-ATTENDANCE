# Panduan production

Atur `.env` sebagai berikut, lalu jalankan `php artisan optimize`.

```
APP_ENV=production
APP_DEBUG=false
APP_URL=https://absensi.example.ac.id
SESSION_SECURE_COOKIE=true
LOG_LEVEL=warning
```

Setelah mengubah `.env`, jalankan `php artisan optimize:clear` kemudian `php artisan optimize` kembali.

**Database.** Buat pengguna MySQL khusus dengan kata sandi kuat dan hak hanya pada satu database. Jangan memakai `root`. Tutup port 3306 dari jaringan luar.

**AI service.** Biarkan mendengarkan di `127.0.0.1`. Bila harus dipindah ke server lain, tempatkan di jaringan privat atau di balik TLS, karena tanda tangan HMAC menjaga keaslian tetapi tidak menyembunyikan isi. Jalankan sebagai layanan otomatis: `install-scheduler.bat` di Windows, atau systemd di Linux.

**Penjadwal.** Panggil `php artisan schedule:run` setiap menit. Halaman Kesehatan Sistem memperingatkan bila penjadwal berhenti.

**Hak berkas.** Pengguna web server hanya perlu menulis ke `storage` dan `bootstrap/cache`. Setelah instalasi, `.env` dapat dibuat baca-saja.

**XAMPP.** Paket ini ditujukan untuk pengembangan dan jaringan internal kecil. Untuk layanan yang terbuka ke internet, gunakan Apache atau Nginx yang dikelola dan diperbarui secara teratur.

## Perkiraan kapasitas

Pada mesin uji dengan dua inti CPU tanpa GPU, satu kiriman empat frame selesai dalam sekitar 171 ms untuk satu sesi, 596 ms untuk lima sesi serentak, dan 1,2 detik untuk sepuluh sesi serentak (median, diukur langsung ke AI service). Satu absensi berlangsung kira-kira 10 sampai 20 detik. Untuk institusi dengan ratusan pegawai yang datang pada menit yang sama, sediakan empat inti atau lebih dan ukur ulang di perangkat Anda.

## Memperbarui versi

1. Buat backup dan unduh salinannya.
2. Jalankan `php artisan down`.
3. Ganti kode, lalu `composer install --no-dev`, `php artisan migrate --force`, dan `php artisan db:seed --force`. Seeder acuan tidak menimpa pengaturan yang sudah diubah.
4. Perbarui pustaka Python bila `requirements.txt` berubah, lalu mulai ulang AI service.
5. Jalankan `php artisan optimize` dan `php artisan up`.
