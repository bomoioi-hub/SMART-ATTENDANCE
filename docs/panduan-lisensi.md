# Panduan lisensi

## Mode

| Keadaan | Akibat |
| --- | --- |
| Key valid | Versi penuh |
| Key kosong saat instalasi | Trial 30 hari kalender sejak tahap lisensi selesai, memakai waktu server |
| Key salah | Ditolak dengan pesan; trial tetap berjalan |
| Trial berakhir | Baca-saja: data dapat dilihat dan diekspor, backup tetap dapat dibuat, absensi dan perubahan ditolak |

Peringatan dikirim pada H-7, H-3, dan H-1. Memuat ulang halaman, menyalakan ulang server, memasang ulang di database yang sama, dan memundurkan jam server tidak memperpanjang trial.

## Mengaktifkan

Buka menu **Lisensi**, masukkan key, lalu tekan **Aktifkan**. Data tidak berubah.

## Untuk pemilik aplikasi

License key tidak pernah ditulis di repository. Aplikasi hanya mengenal hash-nya.

1. Buat hash: `php artisan license:hash`, lalu ketik key saat diminta.
2. Simpan barisnya di `deployment/distribution.env`. Berkas ini diabaikan Git dan hanya disertakan dalam paket distribusi resmi.
3. `attendance:prepare` menyalin nilainya ke `.env` pada saat instalasi.

Untuk lisensi per pelanggan, gunakan token bertanda tangan Ed25519:

```bash
php artisan license:issue "Nama Institusi" --host=absensi.example.ac.id --activate-before=2027-12-31 --key-file=D:\rahasia\license.key
```

Perintah itu mencetak kunci publik untuk `LICENSE_PUBLIC_KEY` dan token yang diberikan kepada pelanggan. Kunci privat tidak boleh meninggalkan komputer Anda. Aktivasi daring memakai token yang sama: isi `LICENSE_SERVER_URL` dengan endpoint yang menerima `{product, key, host}` dan mengembalikan `{token}`.

## Keterbatasan

Satu key yang sama untuk semua pelanggan tidak dapat dicabut secara terpisah bila bocor. Token per pelanggan mengatasi hal itu.

Aplikasi PHP dikirim sebagai kode sumber. Administrator yang menguasai penuh server selalu dapat mengubah kode pemeriksaan lisensinya, dan tidak ada teknik di sisi klien yang dapat mencegahnya. Tanda tangan pada data lisensi hanya mempersulit perubahan lewat database. Perlindungan yang sesungguhnya datang dari perjanjian lisensi, dukungan, dan pembaruan resmi.
