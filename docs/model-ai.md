# Dokumentasi model AI

## Model yang dipakai

| Fungsi | Model | Lisensi | Sumber |
| --- | --- | --- | --- |
| Deteksi wajah | YuNet 2023mar | MIT | OpenCV Zoo |
| Embedding wajah, 128 dimensi | SFace 2021dec | Apache-2.0 | OpenCV Zoo |
| Anti-spoofing pasif | MiniFASNetV2 dan MiniFASNetV1SE | Apache-2.0 | minivision-ai/Silent-Face-Anti-Spoofing |
| Landmark, kedipan, arah kepala | Face Landmarker | Apache-2.0 | Google MediaPipe |

Bobot MiniFASNet dikonversi dari `.pth` ke ONNX. Selisih keluaran antara versi asli dan hasil konversi di bawah 0,000001.

**Mengapa bukan bobot ArcFace dari InsightFace.** Paket `buffalo_l` dan sejenisnya hanya boleh dipakai untuk riset nonkomersial ([InsightFace Model Zoo](https://github.com/deepinsight/insightface/tree/master/model_zoo)), sehingga tidak dapat didistribusikan bersama aplikasi ini. SFace lebih ringan dan lisensinya sesuai, tetapi umumnya kalah akurat dari ArcFace ResNet-50. Institusi yang memiliki lisensi komersial InsightFace dapat mengganti kelas `FaceRecognizer` di `ai-service/face_recognition/engine.py`; seluruh pegawai harus mendaftar ulang karena embedding antarmodel tidak dapat dibandingkan.

## Cara keputusan diambil

Liveness menggabungkan empat pemeriksaan, dan masing-masing memiliki batas bawah sendiri sehingga skor tinggi di satu sisi tidak menutupi kegagalan di sisi lain.

1. **Tantangan gerak.** Server memilih urutan acak yang selalu memuat gerakan menoleh. Gerakan dinilai satu per satu; gerakan yang tidak diminta diabaikan.
2. **Anti-spoofing pasif.** Median probabilitas wajah asli dari dua model pada frame yang menghadap depan.
3. **Analisis temporal.** Residu homografi landmark membedakan permukaan datar dari kepala tiga dimensi, embedding harus konsisten sepanjang sesi, dan posisi wajah tidak boleh membeku atau melompat.
4. **Frame identik.** Frame yang sama persis, termasuk dari sesi lain, dianggap pemutaran ulang.

Wajah dibandingkan satu banding satu dengan template pemilik akun memakai cosine similarity. Laravel menerapkan ambangnya sendiri setelah memeriksa tanda tangan jawaban.

## Apa yang sudah diuji

Pengujian memakai potret domain publik NASA dan contoh dari repository Silent-Face-Anti-Spoofing.

| Pengujian | Hasil |
| --- | --- |
| Foto datar dimiringkan 15 sampai 45 derajat | Arah kepala terbaca kurang dari 4 derajat, sehingga tantangan menoleh (18 derajat) tidak pernah selesai |
| Residu homografi foto datar | 0,004 sampai 0,010 |
| Residu homografi simulasi kepala 3D, putaran 15 sampai 30 derajat | 0,023 sampai 0,046 |
| Dua contoh serangan layar dan satu contoh wajah asli | Skor pasif 0,23; 0,002; dan 1,00 |
| Potret yang diputar sebagai kamera di browser sungguhan | Ditolak karena waktu habis |
| Frame identik, wajah ganda, tanpa wajah, wajah berbeda | Semua ditolak dengan alasan yang sesuai |

## Apa yang belum diuji

Angka di atas menunjukkan bahwa mekanismenya bekerja, bukan seberapa akurat sistem ini pada pegawai Anda. FAR, FRR, APCER, dan BPCER **belum diukur** karena belum ada dataset berizin. Jangan mengutip angka akurasi apa pun untuk aplikasi ini sebelum pengukuran dilakukan. Penerimaan orang sungguhan di depan kamera juga belum pernah diuji selama pengembangan, jadi lakukan uji coba terbatas lebih dulu.

Batasan yang sudah diketahui: topeng 3D dan video deepfake yang disuntikkan lewat kamera virtual berada di luar kemampuan anti-spoofing ini. Kinerja model wajah dapat berbeda antarkelompok warna kulit, usia, jenis kelamin, dan penutup kepala seperti jilbab. Ukur FRR untuk setiap kelompok pegawai, bukan hanya rata-ratanya.

## Kalibrasi

```bash
cd ai-service
python -m scripts.evaluate_face path/dataset --target-far 0.001 --output laporan-wajah.json
python -m scripts.evaluate_liveness path/dataset
```

Susunan folder dijelaskan di awal setiap skrip. Gunakan minimal 50 orang dengan beberapa sesi dan perangkat berbeda, dengan persetujuan tertulis. Ambil ambang pada FAR yang dapat diterima institusi, masukkan ke Pengaturan, Kecerdasan buatan, lalu pantau jumlah kegagalan selama sebulan pertama. Skrip memperingatkan bila sampel terlalu sedikit untuk FAR yang diminta.

Nilai awal kemiripan 0,45 sengaja lebih ketat daripada 0,363 yang dianjurkan contoh OpenCV untuk SFace.

## Analitik

**Prediksi keterlambatan.** Baseline adalah rasio terlambat 30 hari milik pegawai itu sendiri. Kandidatnya Logistic Regression, Random Forest, dan Gradient Boosting dari scikit-learn. Data dibagi menurut waktu: 60% hari pertama untuk latihan, 20% untuk memilih model dan ambang, 20% terakhir untuk uji. Model baru aktif hanya bila ROC AUC-nya lebih tinggi daripada baseline dan Brier score-nya tidak memburuk. Setiap prediksi memuat tiga fitur yang paling mengubah hasil bila diganti nilai tengah populasi.

**Pola menyimpang.** Isolation Forest atas profil 30 hari setiap pegawai. **Pengelompokan.** K-Means dengan jumlah kelompok dari silhouette score.

Pelatihan ditolak bila data kurang dari 500 sampel atau 20 hari. Karena sepuluh hari pertama setiap pegawai dipakai sebagai riwayat, data demo 30 hari memang belum cukup; gunakan `php artisan attendance:demo --fresh --days=100` untuk mencoba modul ini. LSTM tidak dipakai karena data absensi satu institusi terlalu sedikit untuk membenarkan kerumitannya, dan Gradient Boosting mengisi peran XGBoost tanpa pustaka tambahan.

Prediksi tidak boleh menjadi dasar tunggal sanksi, penilaian kinerja, atau pemotongan tunjangan.
