# Laporan pengujian versi 1.2.0

Tanggal: 28 Desember 2026 untuk rangkaian Laravel; AI service dan pengujian manual di bawah berasal dari versi 1.0.0, 24 Desember 2026. Lingkungan: Ubuntu 24.04, PHP 8.3.6, Laravel 13.49, MariaDB 10.11, Python 3.13, Google Chrome, dua inti CPU tanpa GPU.

## Otomatis

| Rangkaian | Hasil |
| --- | --- |
| Laravel (`php artisan test`, database MariaDB sungguhan) | 65 lolos, 839 pernyataan |
| AI service (`pytest`, model sungguhan) | 11 lolos |

| Permintaan | Pengujian |
| --- | --- |
| Login, autentikasi, otorisasi | `AuthAndSecurityTest` |
| Aktivasi, trial 30 hari, kedaluwarsa | `LicenseTest` |
| Instalasi | `InstallTest` |
| CRUD pegawai, hierarki, pencegahan hierarki melingkar | `EmployeeTest` |
| Pembuatan polygon, point in polygon, penolakan di luar area, akurasi GPS | `GeofenceTest`, `AttendanceTest` |
| Absensi supervisor di beberapa tempat dan pendaftaran lokasi oleh Super Admin | `GeofenceTest`, `AttendanceTest` |
| Integrasi verifikasi wajah dan liveness | `AttendanceTest` (jawaban AI ditiru dan ditandatangani), `test_service.py` (model sungguhan) |
| Duplikasi, shift, shift lintas hari | `AttendanceTest` |
| Persetujuan cuti, koreksi, ekspor laporan, audit log | `RequestAndReportTest` |
| Keamanan: XSS, unggahan menyamar, eskalasi hak, replay, pembajakan sesi, injeksi rumus | `AuthAndSecurityTest`, `AttendanceTest`, `RequestAndReportTest` |

## Manual dengan browser

Seluruh halaman untuk lima peran ditelusuri otomatis tanpa galat server. Wizard dijalankan dari salinan bersih sampai dasbor, termasuk kata sandi database yang salah dan license key yang salah. Backup dibuat lalu dipulihkan, dan data yang ditambahkan sesudah backup hilang sebagaimana mestinya. Alur kamera dijalankan di Chrome dengan video potret sebagai kamera; server menggambar kotak wajah, meminta gerakan, dan menolak ketika waktu habis.

## Belum diuji

Hal-hal berikut perlu diuji sebelum dipakai sungguhan. Aplikasi belum pernah dijalankan di Windows maupun XAMPP; skrip `.bat` ditulis tetapi belum dieksekusi, sedangkan ketersediaan seluruh paket Python untuk Windows 64-bit (Python 3.12 dan 3.13) sudah dipastikan. Penerimaan orang sungguhan oleh liveness dan verifikasi wajah belum pernah dicoba, dan FAR, FRR, serta APCER belum diukur. Safari di iPhone dan Chrome di Android belum dicoba. Pengiriman email, web push, dan WhatsApp belum diuji ke layanan sesungguhnya. Peta diuji tanpa ubin latar karena lingkungan uji tidak mengizinkan akses ke server OpenStreetMap, sehingga area pada tangkapan layar tampak tanpa jalan.

## Aplikasi Android

Diuji otomatis di emulator (Android 5.0, 6, 8, 10, 12, 13, 14, dan 15) lewat `.github/workflows/android.yml`, dengan server uji sederhana, bukan server absensi lengkap. Hasil tiap versi tercatat di tab Actions. Pada emulator Android 5 dan 6, kamera tidak dapat diuji karena WebView bawaannya terlalu lama; yang diuji adalah peringatan pembaruannya. Aplikasi belum diuji pada ponsel sungguhan.
