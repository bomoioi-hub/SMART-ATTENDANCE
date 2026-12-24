# Backup dan restore

Backup berupa SQL terkompresi dengan tanda tangan HMAC, disimpan di `storage/app/private/backups`. Penjadwal membuatnya setiap pukul 01.30 dan menyimpan 14 berkas terakhir; keduanya dapat dilihat di menu **Backup**. Aplikasi tidak membutuhkan `mysqldump`.

Simpan tiga hal bersama-sama di tempat lain: berkas `.sql.gz` beserta `.sig`-nya, berkas `.env`, dan folder `storage/app/private`. Tanpa `APP_KEY` yang sama tanda tangan tidak dapat diperiksa, dan tanpa `BIOMETRIC_KEY` yang sama template wajah tidak dapat dibaca. Backup memuat data pribadi, jadi enkripsi media penyimpanannya.

## Memulihkan

1. Buka **Backup**, pilih berkas, tekan **Pulihkan**.
2. Masukkan kata sandi Anda dan ketik `PULIHKAN`.

Aplikasi membuat backup keadaan sekarang lebih dulu. Lisensi, audit log, dan riwayat backup tidak ikut digantikan sehingga jejaknya tidak dapat dimundurkan. Lakukan di luar jam kerja, karena tabel ditulis ulang satu per satu dan proses yang terputus di tengah jalan harus diulang.

## Pindah server

Di Windows, buka berkas `.sql.gz` dengan 7-Zip lebih dulu lalu impor `.sql`-nya dengan `C:\xampp\mysql\bin\mysql.exe`. Pasang aplikasi di server baru, salin `.env` lama, salin folder `storage/app/private`, dan sesuaikan konfigurasi database. Buat database kosong, lalu impor SQL: `gzip -dc backup.sql.gz | mysql -u pengguna -p nama_database`. Sesuaikan `APP_URL`, kemudian buat berkas kosong `storage/app/installed.lock`.

Uji pemulihan secara berkala di komputer lain. Backup yang belum pernah dicoba dipulihkan belum dapat diandalkan.
