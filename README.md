# SMART ATTENDANCE AI

Sistem absensi pegawai berbasis web. Pegawai absen di depan kamera secara langsung, server memeriksa bahwa wajah itu hidup dan cocok dengan pemilik akun, lalu memastikan posisinya berada di dalam batas wilayah yang digambar admin. Aplikasi mencakup jadwal dan shift, pengajuan cuti dan izin dengan persetujuan berjenjang, pemeriksaan anomali, laporan, remunerasi, dan analitik.

![Dasbor Super Admin](docs/gambar/02-dasbor-super-admin.png)

## Teknologi

Laravel 13 dan PHP 8.3 ke atas menangani seluruh proses bisnis. Layanan Python (FastAPI, OpenCV, MediaPipe, ONNX Runtime) menangani wajah, liveness, dan analitik. Antarmuka memakai Bootstrap 5.3, Leaflet dengan peta OpenStreetMap, dan Chart.js. Database MySQL atau MariaDB. Semua berjalan di Windows 10/11 dengan XAMPP tanpa Docker.

## Mulai cepat di Windows

1. Pasang XAMPP (PHP 8.3 atau lebih baru), Composer, dan Python 3.12 atau 3.13 64-bit.
2. Letakkan proyek, misalnya di `C:\xampp\smart-attendance-ai`.
3. Aktifkan `extension=gd` dan `extension=zip` di `php.ini`.
4. Jalankan `scripts\windows\install.bat`, lalu `scripts\windows\start-ai.bat`.
5. Atur Virtual Host ke folder `public`, buka alamatnya, dan ikuti wizard instalasi.

Panduan lengkap ada di [docs/panduan-instalasi.md](docs/panduan-instalasi.md).

Untuk mencoba dengan data sintetis (113 pegawai, 30 hari absensi), atur koneksi database di `.env` lalu jalankan `php artisan attendance:demo`. Jangan menjalankannya di production.

## Hal yang perlu diketahui sebelum dipakai

Kamera dan GPS browser hanya berfungsi lewat HTTPS atau `localhost`. Akses dari ponsel melalui alamat IP memerlukan sertifikat yang dipercaya ponsel itu.

Ambang verifikasi wajah bawaan adalah nilai awal, bukan hasil kalibrasi. Uji dulu dengan data berizin dari pegawai Anda sendiri memakai skrip di `ai-service/scripts`. Dokumentasi model menjelaskan apa yang sudah dan belum diuji.

GPS browser dapat dipalsukan dan liveness 2D tidak kebal terhadap semua serangan. Karena itu setiap temuan sistem diperlakukan sebagai bahan pemeriksaan manusia, bukan bukti pelanggaran.

## Dokumentasi

| Topik | Berkas |
| --- | --- |
| Arsitektur, use case, activity, dan sequence diagram | [docs/arsitektur.md](docs/arsitektur.md) |
| Database dan ERD | [docs/rancangan-database.md](docs/rancangan-database.md) |
| Instalasi XAMPP dan HTTPS | [docs/panduan-instalasi.md](docs/panduan-instalasi.md) |
| Penerapan di production | [docs/panduan-production.md](docs/panduan-production.md) |
| REST API | [docs/api.md](docs/api.md) |
| Model AI dan hasil uji | [docs/model-ai.md](docs/model-ai.md) |
| Privasi dan keamanan | [docs/privasi-dan-keamanan.md](docs/privasi-dan-keamanan.md) |
| Lisensi dan aktivasi | [docs/panduan-lisensi.md](docs/panduan-lisensi.md) |
| Backup dan restore | [docs/panduan-backup.md](docs/panduan-backup.md) |
| Pemecahan masalah | [docs/pemecahan-masalah.md](docs/pemecahan-masalah.md) |
| Panduan pengguna per peran | [docs/panduan](docs/panduan) dan [docs/buku-panduan.pdf](docs/buku-panduan.pdf) |
| Status pengujian | [docs/laporan-pengujian.md](docs/laporan-pengujian.md) |

## Pengujian

```bash
# buat database smart_attendance_test lebih dulu
php artisan test
cd ai-service && python -m pytest tests
```

## Lisensi

Lihat [LICENSE](LICENSE) untuk aplikasi dan [docs/lisensi-komponen.md](docs/lisensi-komponen.md) untuk pustaka serta model pihak ketiga.
