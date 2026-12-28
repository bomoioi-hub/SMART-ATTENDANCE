# Aplikasi Android

Aplikasi ini membuka SMART ATTENDANCE AI milik institusi di dalam WebView dan menyediakan kamera, GPS, unggah berkas, unduhan, serta pencetakan. Pemeriksaan wajah, liveness, dan area tetap dilakukan server, sehingga tidak ada keputusan absensi yang dibuat di ponsel.

## Kebutuhan

| | |
| --- | --- |
| Android | 5.0 (API 21) ke atas, ponsel dan tablet, semua jenis prosesor |
| Android System WebView | versi 86 ke atas; perbarui lewat Play Store. Aplikasi memberi tahu bila versinya terlalu lama |
| Server | HTTPS. Sertifikat mkcert diterima setelah `rootCA.pem` dipasang di ponsel |

Server harus memakai versi 1.2.0 agar tombol cetak laporan berfungsi di aplikasi.

## Memasang

1. Unduh berkas APK dari halaman rilis, lalu buka di ponsel.
2. Izinkan pemasangan dari sumber ini bila diminta.
3. Buka aplikasi, isi alamat server, lalu tekan **Hubungkan**.
4. Izinkan kamera dan lokasi akurat saat diminta.

Untuk mengganti server, tekan lama ikon aplikasi lalu pilih **Ganti server** (Android 7.1 ke atas), atau tekan tombol kembali di halaman pertama.

## Batasan

- Notifikasi push belum tersedia di aplikasi, karena WebView tidak mendukung web push. Notifikasi di dalam aplikasi tetap tampil.
- Pada Android 7 ke bawah, unduhan dari server bersertifikat mkcert dapat gagal, karena pengelola unduhan sistem hanya mempercayai sertifikat umum.
- Ponsel tanpa layanan WebView tidak didukung.

## Membangun

Buka folder `android` di Android Studio, atau jalankan `./gradlew assembleRelease` dengan JDK 17 dan Android SDK 35. Untuk menghasilkan APK bertanda tangan, buat `android/keystore.properties`:

```
storeFile=smart-attendance.jks
storePassword=...
keyAlias=smart-attendance
keyPassword=...
```

Berkas itu dan keystore tidak boleh masuk repository. Simpan cadangannya: pembaruan hanya dapat dipasang bila ditandatangani kunci yang sama. Naikkan `versionCode` di `app/build.gradle` pada setiap rilis.

Alamat bawaan pada layar pertama diatur di `app/src/main/res/values/strings.xml` (`default_server`).

## Pengujian

`.github/workflows/android.yml` membangun aplikasi dan menjalankannya di emulator Android 5.0, 6, 8, 10, 12, 13, 14, dan 15. Yang diperiksa: pemasangan APK rilis, layar awal, kamera, lokasi, penolakan mikrofon, unduhan yang membawa sesi masuk, dan layar galat saat server mati.
