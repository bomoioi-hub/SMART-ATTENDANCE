# Catatan perubahan

Format mengikuti [Keep a Changelog](https://keepachangelog.com/id/) dan [Semantic Versioning](https://semver.org/lang/id/).

## [Belum dirilis]

## [1.2.0] - 2026-12-28

### Ditambahkan
- Aplikasi Android di folder `android`: kamera, GPS, unggah berkas, unduh laporan, dan cetak, untuk Android 5.0 ke atas. Alamat server dipilih saat pertama dibuka.
- Uji otomatis aplikasi Android di emulator untuk delapan versi Android.

### Diperbaiki
- Warna antarmuka pada browser dan WebView lama yang belum mengenal `color-mix()`.
- Wizard instalasi memakai database yang sudah ada tanpa meminta hak CREATE DATABASE, sehingga dapat dijalankan di hosting bersama.

## [1.1.0] - 2026-12-28

### Ditambahkan
- Pegawai berjabatan supervisor dapat absen di beberapa tempat, terbatas pada area yang lebih dulu didaftarkan Super Admin sebagai lokasi absen supervisor.
- Jabatan bawaan Supervisor (kode SVP) dan pengaturan daftar jabatan yang mendapat hak tersebut (bawaan: Supervisor, SVP, SPV).
- Grafik kedatangan hari ini di dasbor admin dan pimpinan: satu titik satu orang terhadap jam masuk masing-masing.

### Diubah
- Area yang terdaftar sebagai lokasi absen supervisor hanya dapat diubah, dinonaktifkan, atau dihapus oleh Super Admin.
- Penugasan langsung pegawai supervisor ke area mana pun hanya dapat diubah Super Admin, baik dari data pegawai maupun dari Area GPS.
- Dua absensi supervisor yang berjauhan pada hari yang sama tidak lagi ditandai sebagai lokasi tidak konsisten; pemeriksaan perpindahan yang mustahil tetap berjalan.
- Dasbor diringkas menjadi empat angka utama dengan pembanding; status lain dipindah ke daftar rincian.
- Label berwarna hanya dipakai untuk status yang perlu diperhatikan.
- Panel halaman masuk menampilkan contoh catatan satu hari kerja.
- Jarak, ketebalan huruf, format jam, dan istilah antarmuka diseragamkan.

## [1.0.0] - 2026-12-24

### Ditambahkan
- Wizard instalasi delapan tahap, trial 30 hari, dan aktivasi lewat key atau token bertanda tangan.
- RBAC dengan lima peran bawaan dan peran dinamis, autentikasi dua faktor, serta audit log.
- Manajemen pegawai, import Excel, hierarki atasan tanpa hubungan melingkar, dan bagan organisasi.
- Area absensi polygon dan MultiPolygon dengan validasi di server.
- Jadwal reguler, fleksibel, Ramadan, shift bergilir, dan shift lintas hari.
- Absensi kamera langsung dengan tantangan acak, liveness, dan verifikasi wajah satu banding satu.
- Pengajuan cuti, izin, dinas, lembur, dan koreksi dengan persetujuan berjenjang serta delegasi.
- Deteksi anomali berbasis aturan dan Isolation Forest, prediksi keterlambatan, dan pengelompokan pola.
- Dua puluh satu laporan (PDF, Excel, CSV, cetak), penilaian disiplin, dan remunerasi berbasis rumus.
- REST API, PWA, notifikasi, backup dan restore, serta kendali privasi.
