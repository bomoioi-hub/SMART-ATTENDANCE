# AI service

Layanan FastAPI yang memproses frame kamera, verifikasi wajah, liveness, dan analitik. Hanya Laravel yang boleh memanggilnya: setiap rute `/v1` mewajibkan tanda tangan HMAC-SHA256, dan setiap jawaban ditandatangani balik.

```bash
python -m venv .venv
.venv\Scripts\activate            # Linux: source .venv/bin/activate
pip install -r requirements.txt
python main.py                    # http://127.0.0.1:8100/health
```

`AI_SERVICE_SECRET` di `ai-service/.env` harus sama dengan milik Laravel; `php artisan attendance:prepare` mengisinya otomatis.

| Folder | Isi |
| --- | --- |
| `app` | Konfigurasi, tanda tangan layanan, dan rute |
| `services` | Sesi verifikasi dan keputusan akhir |
| `face_recognition` | Deteksi wajah, embedding, dan penilaian mutu |
| `liveness` | Anti-spoofing pasif, landmark, tantangan gerak, analisis temporal |
| `analytics` | Prediksi keterlambatan, anomali pola, dan pengelompokan |
| `geospatial` | Point in polygon dan haversine untuk pemeriksaan silang |
| `models` | Bobot model dan `SHA256SUMS` |
| `scripts` | Verifikasi berkas model serta evaluasi FAR, FRR, APCER, dan BPCER |

Jalankan sebagai satu proses. Status sesi verifikasi berada di memori, jadi beberapa worker tidak saling mengenal sesinya. Frame tidak pernah ditulis ke disk.
