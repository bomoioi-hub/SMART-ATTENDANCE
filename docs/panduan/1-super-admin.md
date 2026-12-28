# Panduan Super Admin

Super Admin memegang seluruh hak akses. Gunakan akun ini untuk mengatur sistem, bukan untuk pekerjaan harian, dan aktifkan autentikasi dua faktor lewat **Akun dan keamanan**.

![Dasbor](../gambar/02-dasbor-super-admin.png)

## Membaca dasbor

Baris pertama menampilkan kehadiran, keterlambatan, dan ketidakhadiran hari ini beserta pembandingnya, serta skor disiplin bulan ini. Grafik **Kedatangan hari ini** menggambarkan setiap orang sebagai satu titik terhadap jam masuknya sendiri: titik di kiri garis datang lebih awal, dan titik kuning tua terlambat. Arahkan kursor ke sebuah titik untuk melihat nama dan jamnya. **Rincian hari ini** memuat status lainnya; klik barisnya untuk membuka daftarnya. Angka hari ini diperbarui setiap 30 detik. Grafik tren dapat diganti antara harian, mingguan, bulanan, dan tahunan. Hari dengan pegawai terjadwal sangat sedikit, misalnya piket Minggu, tidak ditampilkan pada grafik harian agar persentasenya tidak menyesatkan.

## Identitas dan tampilan

Buka **Identitas institusi** untuk mengganti nama aplikasi, logo, favicon, warna utama, teks halaman masuk, footer, serta kop dan penanda tangan laporan PDF.

![Identitas institusi](../gambar/19-identitas-institusi.png)

## Pengguna, peran, dan hak akses

Akun pegawai paling mudah dibuat dari data pegawai. Menu **Pengguna** dipakai untuk akun tanpa data pegawai, misalnya auditor. Di **Peran dan hak akses** Anda dapat membuat peran baru dengan mencentang hak yang diperlukan. Hak Super Admin tidak dapat dikurangi, dan sistem selalu menyisakan minimal satu Super Admin aktif.

![Hak akses](../gambar/18-peran-hak-akses.png)

## Kebijakan

Menu **Pengaturan** terbagi empat: kebijakan absensi (akurasi GPS, toleransi polygon, dinas luar, perangkat), kecerdasan buatan (ambang dan batas percobaan), notifikasi, serta keamanan dan retensi. Isi alasan perubahan agar tercatat di audit log. Ubah ambang wajah hanya berdasarkan hasil kalibrasi.

**Alur persetujuan** mengatur urutan penyetuju setiap jenis pengajuan. **Penilaian disiplin** berisi rumus skor. Rumus ditulis dengan variabel yang tersedia, misalnya `persen_sah - bobot_alpa * alpa`, dan diperiksa sebelum disimpan.

## Lokasi absen supervisor

Pegawai berjabatan supervisor dapat absen di beberapa tempat, tetapi setiap tempat harus didaftarkan lebih dulu oleh Super Admin.

1. Buka **Area GPS**, lalu tekan **Gambar area** atau pilih area yang sudah ada.
2. Nyalakan **Daftarkan sebagai lokasi absen supervisor**. Pilihan ini hanya tampil untuk Super Admin.
3. Pada **Akses**, pilih **Hanya unit dan pegawai berikut** bila tempat itu tidak boleh dipakai pegawai lain, lalu simpan. Ulangi untuk setiap tempat.
4. Pastikan **Jabatan** pada data pegawai adalah Supervisor.

Supervisor dapat absen masuk di satu tempat dan pulang di tempat lain. Hanya Super Admin yang dapat menugaskan supervisor secara langsung ke suatu area atau melepasnya. Area kerja yang biasa berlaku baginya tetap dapat dipakai. Jabatan yang nama atau kodenya diawali Supervisor, SVP, atau SPV ikut berlaku, misalnya Supervisor Gudang, sedangkan Asisten Supervisor tidak. Daftarnya diatur di **Pengaturan**, bagian kebijakan absensi.

## Lisensi

Halaman **Lisensi** menampilkan mode, tanggal, dan sisa trial. Masukkan key kapan saja untuk beralih ke versi penuh.

![Lisensi](../gambar/20-lisensi.png)

## Remunerasi

Tetapkan aturan, lalu jalankan simulasi untuk satu bulan. Periksa hasilnya, ajukan, dan minta orang lain yang berwenang menyetujuinya; pengaju tidak dapat menyetujui sendiri. Setelah disetujui, hasil terkunci.

![Remunerasi](../gambar/17-remunerasi.png)

## Perawatan

Periksa **Kesehatan sistem** setiap minggu. Unduh backup secara berkala dan simpan bersama `.env` di tempat lain. **Audit log** menampilkan siapa mengubah apa, lengkap dengan nilai sebelum dan sesudahnya.

![Kesehatan sistem](../gambar/22-kesehatan-sistem.png)
