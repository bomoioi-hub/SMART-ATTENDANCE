# REST API

Alamat dasar: `/api/v1`. Semua permintaan dan jawaban berformat JSON. Sertakan `Accept: application/json` dan, setelah masuk, `Authorization: Bearer <token>`. API dapat dimatikan di Pengaturan, Keamanan dan retensi.

| Metode | Rute | Keterangan | Hak |
| --- | --- | --- | --- |
| POST | `/login` | `login`, `password`, `device_name`, dan `code` bila 2FA aktif. Token berlaku 30 hari | publik |
| POST | `/logout` | Mencabut token yang dipakai | masuk |
| GET | `/me` | Profil dan status registrasi wajah | masuk |
| GET | `/me/today` | Waktu server, jadwal, rekaman hari ini, area yang berlaku | pegawai |
| GET | `/me/attendance?month=2026-12` | Riwayat satu bulan | pegawai |
| GET | `/me/requests` | Pengajuan terbaru | pegawai |
| GET | `/employees?q=&per_page=` | Daftar pegawai sesuai kewenangan | `employees.view_all` atau `team.view` |
| GET | `/attendance?from=&until=&per_page=` | Rekaman absensi sesuai kewenangan | `attendance.monitor` atau `team.view` |
| POST | `/verification` | Memulai tantangan: `purpose` | `attendance.self` |
| POST | `/verification/{id}/frames` | `nonce`, `batch`, `frames[].t`, `frames[].data` (JPEG base64) | pemilik sesi |
| POST | `/verification/{id}/complete` | `nonce`, `latitude`, `longitude`, `accuracy`, `timestamp` | pemilik sesi |

Nilai `purpose`: `enrollment`, `check_in`, `check_out`, `break_start`, `break_end`, `overtime_in`, `overtime_out`, `travel_in`, `travel_out`.

## Contoh

```bash
curl -X POST https://absensi.example.ac.id/api/v1/login \
  -H "Accept: application/json" -H "Content-Type: application/json" \
  -d '{"login":"pegawai001","password":"...","device_name":"Aplikasi kios"}'
```

## Galat

| Status | Arti |
| --- | --- |
| 401 | Token tidak ada atau tidak berlaku |
| 403 | Tidak berwenang, persetujuan data belum diberikan, atau perangkat belum disetujui |
| 409 | Kiriman diputar ulang atau tantangan sudah dipakai |
| 410 | Batas waktu verifikasi habis |
| 422 | Isian tidak sah atau absensi ditolak; lihat `code` dan `message` |
| 423 | Aplikasi dalam mode baca-saja karena lisensi |
| 429 | Terlalu banyak permintaan atau percobaan |
| 503 | AI service tidak tersedia (`outage: true`) |

Nilai `code` pada verifikasi: `face_not_detected`, `multiple_faces`, `poor_lighting`, `low_quality`, `liveness_failed`, `challenge_incomplete`, `face_mismatch`, `verification_timeout`, `too_many_attempts`, `outside`, `low_accuracy`, `no_gps`, `no_area`, `duplicate`, `outside_window`, `not_scheduled`.
