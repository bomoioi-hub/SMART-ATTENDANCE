# Panduan Admin Kepegawaian

## Data pegawai

Tekan **Tambah pegawai** dan isi minimal ID pegawai serta nama. Pada **Atasan langsung**, ketik nama atau NIP; pegawai itu sendiri dan bawahannya tidak akan muncul karena hierarki tidak boleh melingkar. Isi username untuk membuat akun. Kata sandi sementara hanya tampil sekali setelah disimpan.

![Data pegawai](../gambar/06-data-pegawai.png)

Untuk banyak pegawai, gunakan **Impor Excel**. Unduh templatnya, isi kode unit dan jabatan sesuai data master, lalu unggah. Bila satu baris saja salah, tidak ada yang disimpan dan sistem menunjukkan barisnya.

Pada halaman profil Anda dapat mereset kata sandi, mengizinkan registrasi ulang wajah, menetapkan atasan pengganti, serta menyetujui atau memblokir perangkat. Mutasi unit cukup dilakukan lewat **Ubah**; riwayat unit dan atasan lama tetap tersimpan. Pegawai yang dihapus dapat dipulihkan dari filter **Dihapus**.

![Profil pegawai](../gambar/07-profil-pegawai.png)

## Area GPS

Tekan **Gambar area**, cari lokasinya, pilih ikon polygon di kiri peta, lalu klik setiap sudut dan tutup di titik pertama. Titik dapat digeser setelah mode ubah dinyalakan. Gambar lebih dari satu bentuk untuk lokasi yang terpisah, dan gunakan ikon gunting untuk membuat lubang. Setelah disimpan, tekan **Pilih titik** untuk menguji sebuah posisi.

![Area GPS](../gambar/09-area-gps.png)

Pilih siapa yang boleh memakai area itu: semua pegawai, unit tertentu, atau pegawai tertentu. Pegawai yang ditugaskan langsung ke suatu area hanya dapat absen di area yang ditugaskan kepadanya. Beri jarak beberapa meter dari dinding gedung karena GPS di dalam ruangan kurang tepat.

Area bertanda **Lokasi absen SVP** didaftarkan oleh Super Admin dan tidak dapat Anda ubah. Tugas Anda adalah mengisi kolom **Pangkat** pegawai dengan benar, karena pangkat SVP memberi hak absen di seluruh lokasi itu. Penugasan area bagi SVP juga hanya dapat diubah Super Admin. Bila pegawai yang akan dinaikkan menjadi SVP masih ditugaskan ke area tertentu, minta Super Admin mengubah pangkatnya.

## Jadwal, shift, dan hari libur

Setiap jadwal mengatur hari, jam, toleransi, dan kapan absen dibuka serta ditutup. Bila beberapa jadwal berlaku, prioritas tertinggi yang dipakai. Untuk Ramadan, buat jadwal dengan masa berlaku dan prioritas lebih tinggi; jadwal biasa kembali berlaku dengan sendirinya.

Shift bergilir diatur di **Penugasan shift**. Ubah satu sel langsung pada tabel, atau isi pola di bagian bawah untuk satu unit sekaligus. **Geser pola** membuat setiap pegawai mulai pada hari yang berbeda dalam pola.

![Penugasan shift](../gambar/10-jadwal-shift.png)

## Pemantauan dan verifikasi

**Pemantauan harian** menampilkan setiap pegawai sebagai garis waktu: warna muda adalah jadwal, warna tua adalah waktu bekerja, dan ujung kuning menandai keterlambatan.

![Pemantauan harian](../gambar/11-pemantauan-harian.png)

**Verifikasi manual** berisi absensi tanpa kamera, tanpa GPS, atau dengan akurasi rendah. Baca alasan dan lokasinya, lalu terima atau tolak dengan catatan. Gunakan **Entri manual** hanya bila sistem benar-benar terganggu. Anda tidak dapat memeriksa absensi Anda sendiri.

## Pengajuan

Menu **Persetujuan** berisi pengajuan yang sudah lolos dari atasan. **Semua pengajuan** dipakai untuk mencari dan membatalkan pengajuan yang sudah disetujui; saldo cuti dan rekap kehadiran dihitung ulang otomatis.

![Persetujuan](../gambar/12-persetujuan.png)

## Anomali

Anomali adalah petunjuk, bukan vonis. Dengarkan penjelasan pegawai, isi catatan, lalu pilih **Terverifikasi** atau **Temuan keliru**. Keputusan tindak lanjut wajib diisi bila terverifikasi.

![Anomali](../gambar/14-anomali.png)

## Laporan

Pilih laporan, atur tanggal dan filter, lalu unduh PDF, Excel, atau CSV. Layar menampilkan 200 baris pertama, sedangkan unduhan memuat semuanya.

![Laporan](../gambar/16-laporan.png)
