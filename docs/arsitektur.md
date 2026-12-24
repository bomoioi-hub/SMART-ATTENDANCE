# Arsitektur sistem

Aplikasi memakai arsitektur hibrida. Laravel memegang seluruh keputusan bisnis dan menjadi satu-satunya pintu bagi pengguna. Layanan Python hanya menilai frame dan data yang dikirim Laravel; ia tidak mengenal pegawai dan tidak menyentuh database.

```mermaid
flowchart LR
    B[Browser / PWA] -->|HTTPS, sesi + CSRF| L[Laravel]
    K[Klien API] -->|HTTPS, Sanctum| L
    L -->|HMAC dua arah, 127.0.0.1| P[AI service FastAPI]
    L --> D[(MySQL / MariaDB)]
    L --> S[(storage/app/private)]
    P --> M[(Model ONNX dan task)]
    T[Task Scheduler] -->|schedule:run tiap menit| L
    L -.opsional.-> E[SMTP, Web Push, WhatsApp Cloud API]
```

## Komponen

| Komponen | Lokasi |
| --- | --- |
| Mesin absensi | `app/Services/Attendance/AttendanceEngine.php` |
| Penentu jadwal | `app/Services/Attendance/ScheduleResolver.php` |
| Alur verifikasi kamera | `app/Services/Attendance/VerificationFlow.php` |
| Aturan anti-kecurangan | `app/Services/Attendance/RiskEngine.php` |
| Geofencing | `app/Services/Geo` |
| Persetujuan | `app/Services/Approval/ApprovalEngine.php` |
| Penyimpanan biometrik | `app/Services/Ai/BiometricVault.php` |
| Analitik | `app/Services/Ai/AnalyticsService.php` dan `ai-service/analytics` |
| Lisensi | `app/Services/License/LicenseService.php` |
| Laporan | `app/Services/Report` |
| Remunerasi dan rumus | `app/Services/Metrics` |
| Backup | `app/Services/System/BackupService.php` |

Kejadian absensi (`attendance_events`) adalah sumber kebenaran. Rekaman harian selalu dihitung ulang darinya oleh `syncDay()`, sehingga persetujuan cuti, koreksi, atau pembatalan cukup memicu perhitungan ulang dan tidak pernah menambal angka secara langsung.

## Use case

```mermaid
flowchart LR
    PG((Pegawai)) --> A1[Absen dengan kamera] & A2[Ajukan cuti, izin, koreksi] & A3[Unduh rekap pribadi] & A4[Kelola persetujuan data]
    PM((Pimpinan)) --> B1[Pantau bawahan] & B2[Setujui atau tolak pengajuan] & B3[Delegasikan persetujuan]
    HR((Admin Kepegawaian)) --> C1[Kelola pegawai dan jadwal] & C2[Gambar area GPS] & C3[Verifikasi manual] & C4[Periksa anomali] & C5[Laporan]
    SA((Super Admin)) --> D1[Peran dan pengguna] & D2[Identitas dan lisensi] & D3[Kebijakan dan AI] & D4[Backup]
    AU((Auditor)) --> E1[Audit log dan laporan, baca-saja]
```

## Alur absensi

```mermaid
flowchart TD
    A[Tekan Absen Masuk] --> B{Lisensi, persetujuan data,<br>template wajah, jadwal, duplikasi}
    B -- tidak lolos --> X[Tampilkan alasan]
    B -- lolos --> C[Server menerbitkan tantangan acak,<br>nonce, dan batas waktu]
    C --> D[Browser mengirim rangkaian frame]
    D --> E{Gerakan lengkap?}
    E -- belum --> D
    E -- ya --> F{Liveness dan kecocokan wajah}
    F -- gagal --> G[Catat percobaan, tandai risiko, beri kesempatan ulang]
    F -- lolos --> H{Posisi di dalam polygon?}
    H -- di luar --> I[Tolak dan tampilkan peta]
    H -- akurasi rendah atau GPS mati --> J[Menunggu verifikasi manual]
    H -- di dalam --> K[Simpan dengan waktu server, tampilkan bukti]
```

## Sequence verifikasi

```mermaid
sequenceDiagram
    participant B as Browser
    participant L as Laravel
    participant P as AI service
    B->>L: POST /verification {purpose}
    L->>L: Periksa kelayakan, buat urutan acak
    L->>P: POST /v1/sessions (HMAC)
    L-->>B: id, nonce, urutan gerak, batas waktu
    loop sampai siap atau waktu habis
        B->>L: frames + nonce + nomor kiriman
        L->>L: Cocokkan pengguna, sesi, nonce; nomor harus naik
        L->>P: frames (HMAC)
        P-->>L: kotak wajah, mutu, langkah berikutnya
        L-->>B: umpan balik
    end
    B->>L: complete + koordinat GPS
    L->>L: Tandai tantangan terpakai (atomik)
    L->>P: finalize + template terdekripsi
    P-->>L: skor + tanda tangan jawaban
    L->>L: Terapkan ambang sendiri, polygon, jadwal, duplikasi
    L-->>B: bukti absensi atau alasan penolakan
```

## Persetujuan

```mermaid
flowchart LR
    P[Pegawai] --> A[Atasan langsung<br>atau pengganti atau delegasi] --> H[Admin Kepegawaian] --> S[Selesai: saldo dan rekap diperbarui]
    A -- tolak --> R[Ditolak, wajib beralasan]
    H -- tolak --> R
```

Urutan ini dapat diubah per jenis pengajuan. Langkah tanpa penyetuju yang aktif dilewati dan tercatat. Bila semua langkah terlewati, pengajuan diteruskan ke admin kepegawaian sehingga tidak ada pengajuan yang lolos tanpa pemeriksa.
