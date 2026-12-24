# Pemecahan masalah

| Gejala | Penyebab dan jalan keluar |
| --- | --- |
| Kamera tidak menyala di ponsel | Alamat bukan HTTPS. Ikuti bagian HTTPS di panduan instalasi |
| "Izin kamera ditolak" | Ketuk ikon gembok di bilah alamat, izinkan Kamera dan Lokasi, muat ulang |
| "AI service tidak dapat dihubungi" | Jalankan `start-ai.bat`. Bila gagal, baca `ai-service\storage\ai-service.log` |
| "AI service menolak tanda tangan" | Samakan `AI_SERVICE_SECRET` di kedua berkas `.env` lewat `php artisan attendance:prepare`, dan samakan jam bila servernya berbeda |
| Selalu "Di luar area" padahal di kantor | Periksa titik di Peta absensi. Di dalam gedung GPS melenceng puluhan meter; perluas polygon atau naikkan toleransi |
| "Belum ada area absensi yang berlaku" | Belum ada area aktif untuk pegawai itu pada hari dan jam tersebut |
| "Absen masuk dibuka pukul ..." | Di luar jendela absensi. Sesuaikan menit buka dan tutup pada jadwal |
| Liveness sering gagal | Hadapkan wajah ke cahaya, bersihkan lensa, gunakan kamera depan. Bila terjadi pada banyak orang, kalibrasikan ambangnya |
| Wajah pemilik akun sering tidak cocok | Izinkan registrasi ulang di tempat terang tanpa masker |
| Peta kosong | Ubin OpenStreetMap memerlukan internet di perangkat pengguna. Polygon tetap berfungsi |
| Pengingat atau backup tidak berjalan | Penjadwal belum terpasang. Periksa Kesehatan sistem |
| Halaman 500 | Baca berkas terbaru di `storage\logs` |
| 419 Sesi kedaluwarsa | Muat ulang halaman. Bila terus terjadi, pastikan `SESSION_SECURE_COOKIE` hanya `true` pada HTTPS |
| Wizard kembali ke tahap database | Kata sandi database berubah atau MySQL mati |
| Composer mengeluhkan ext-gd atau ext-zip | Aktifkan ekstensi itu di `php.ini` yang dipakai CLI: `php --ini` |
| `php artisan serve` tidak membaca `.env` baru saat wizard | Jangan memakai opsi `--no-reload` |

Kehilangan kata sandi Super Admin satu-satunya:

```bat
php artisan tinker --execute="App\Models\User::firstWhere('username','admin')->update(['password'=>'KataSandiBaru123','must_change_password'=>true,'two_factor_enabled_at'=>null]);"
```
