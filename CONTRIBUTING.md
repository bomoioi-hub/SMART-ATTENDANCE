# Panduan kontribusi

Buka issue lebih dulu untuk perubahan besar supaya arahnya disepakati sebelum Anda menulis kode. Untuk perbaikan kecil, langsung kirim pull request.

Buat branch dari `main`, tulis pengujian untuk perilaku yang berubah, lalu jalankan `php artisan test`, `python -m pytest ai-service/tests`, dan `vendor/bin/pint`. Pull request yang mengubah skema harus menyertakan migrasi baru; jangan mengubah migrasi yang sudah dirilis. Teks antarmuka ditulis dalam bahasa Indonesia.

Jangan pernah menyertakan `.env`, license key, data pegawai, foto wajah, atau berkas backup, termasuk di dalam issue dan tangkapan layar. Data uji harus sintetis atau memiliki izin pemakaian yang jelas.

Pustaka dan model baru harus boleh didistribusikan ulang. Cantumkan lisensinya di `docs/lisensi-komponen.md`. Bobot model yang hanya boleh dipakai untuk riset nonkomersial tidak diterima.
