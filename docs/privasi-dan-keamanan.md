# Privasi dan keamanan

Bagian ini menjelaskan rancangan aplikasi dan bukan nasihat hukum. Minta unit hukum atau pejabat pelindungan data institusi menelaah pemakaiannya.

## Dasar pemrosesan

Undang-Undang Nomor 27 Tahun 2022 menggolongkan data biometrik sebagai data pribadi yang bersifat spesifik ([Pasal 4 ayat (2)](https://id.wikisource.org/wiki/Undang-Undang_Republik_Indonesia_Nomor_27_Tahun_2022)) dan mewajibkan pengendali data memiliki dasar pemrosesan (Pasal 20). Aplikasi meminta persetujuan terpisah untuk biometrik dan lokasi, mencatat versi kebijakan yang disetujui, dan menyediakan jalur absen tanpa biometrik supaya persetujuan itu sungguh-sungguh bebas. Institusi tetap harus menetapkan dasar pemrosesannya sendiri dan menilai perlunya penilaian dampak pelindungan data sebelum memakai pengenalan wajah.

## Data yang disimpan

| Data | Bentuk | Retensi bawaan |
| --- | --- | --- |
| Template wajah | 128 angka, terenkripsi AES-256-GCM dengan `BIOMETRIC_KEY` | 30 hari setelah pegawai nonaktif |
| Frame dan video | Tidak disimpan | Dibuang dari memori setelah dinilai |
| Skor verifikasi dan tantangan | Angka | 180 hari |
| Koordinat, IP, dan peramban pada absensi | Angka dan teks | 365 hari, lalu dikosongkan |
| NIK | Terenkripsi dengan `APP_KEY`, hanya empat angka akhir yang tampil | Selama data pegawai ada |
| Rekaman kehadiran | Jam dan status | Mengikuti aturan kepegawaian |

Retensi diterapkan otomatis setiap malam oleh `attendance:purge` dan dapat diubah di Pengaturan. Penyimpanan bukti video sengaja tidak disediakan. Bila institusi kelak mewajibkannya, tetapkan dulu tujuan, akses, enkripsi, dan masa hapusnya.

Pegawai dapat menarik persetujuan (template langsung terhapus), meminta salinan, perbaikan, atau penghapusan data, dan mengajukan keberatan lewat menu Privasi data. Backup lama masih dapat memuat data yang sudah dihapus sampai berkasnya ikut terhapus sesuai jumlah backup yang disimpan.

## Perlindungan teknis

Kata sandi di-hash dengan bcrypt dan dibatasi percobaannya per akun serta per alamat IP. Autentikasi dua faktor tersedia bagi semua pengguna dan dapat diwajibkan bagi administrator. Setiap tindakan diperiksa di server menurut hak akses dan garis atasan. Formulir dilindungi CSRF, keluaran di-escape, query memakai binding, dan Content-Security-Policy melarang skrip sebaris.

Berkas unggahan disimpan di luar folder publik, diperiksa jenis dan ukurannya, dan foto profil dikodekan ulang sehingga metadata lokasinya hilang. Ekspor spreadsheet menetralkan teks yang dapat dibaca sebagai rumus. Rumus penilaian dan remunerasi dievaluasi oleh parser terbatas dan tidak menjalankan PHP.

Verifikasi wajah terikat pada pengguna, sesi, nonce, dan batas waktu. Browser tidak pernah mengirim hasil verifikasi. Komunikasi dengan AI service ditandatangani dua arah dengan stempel waktu dan nonce sekali pakai.

## Batasan yang harus dipahami

Lokasi dari browser berasal dari perangkat pegawai dan dapat dipalsukan. Aplikasi mendeteksi beberapa tandanya, seperti akurasi yang tidak wajar, koordinat yang selalu identik, dan perpindahan mustahil, tetapi tidak dapat memastikannya. Kamera virtual dengan video yang disiapkan khusus juga berada di luar jangkauan browser. Orang yang menguasai server dapat membaca `.env` dan database, sehingga batasi akses ke server dan simpan salinan kunci secara terpisah.

Audit log tidak dapat diubah lewat aplikasi, tetapi administrator database tetap dapat mengubahnya. Kirim salinannya ke tempat lain bila bukti itu penting.

## Bila terjadi kebocoran

Putuskan akses, ganti `AI_SERVICE_SECRET` dan kata sandi database, cabut token API, dan amankan log. Undang-undang yang sama mengatur kewajiban memberi tahu subjek data dan lembaga berwenang dalam tenggat singkat; periksa naskah resminya bersama unit hukum. Template wajah yang bocor tidak dapat "diganti" seperti kata sandi, jadi perlakukan kebocoran `BIOMETRIC_KEY` sebagai insiden serius.
