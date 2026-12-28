<?php

return [
    'version' => '1.1.0',

    'privacy_policy_version' => '2026-12',

    'installed' => env('APP_INSTALLED'), // hanya dipakai pengujian; produksi memakai berkas kunci
    'install_lock' => storage_path('app/installed.lock'),

    'ai' => [
        'url' => rtrim((string) env('AI_SERVICE_URL', 'http://127.0.0.1:8100'), '/'),
        'secret' => env('AI_SERVICE_SECRET'),
        'timeout' => (int) env('AI_SERVICE_TIMEOUT', 15),
    ],

    // Kunci terpisah untuk template wajah. base64:... (32 byte).
    'biometric_key' => env('BIOMETRIC_KEY'),

    'license' => [
        // Hash bcrypt/argon2id dari license key. Jangan pernah menulis key aslinya di sini.
        'key_hash' => env('LICENSE_KEY_HASH'),
        // Kunci publik Ed25519 (base64) untuk token lisensi bertanda tangan (aktivasi offline).
        'public_key' => env('LICENSE_PUBLIC_KEY'),
        // Opsional: endpoint aktivasi online yang mengembalikan token bertanda tangan.
        'server_url' => env('LICENSE_SERVER_URL'),
        'trial_days' => 30,
        'reminder_days' => [7, 3, 1],
    ],

    'webpush' => [
        'public_key' => env('VAPID_PUBLIC_KEY'),
        'private_key' => env('VAPID_PRIVATE_KEY'),
        'subject' => env('VAPID_SUBJECT', env('APP_URL')),
    ],

    'whatsapp' => [ // WhatsApp Business Cloud API resmi (Meta)
        'token' => env('WHATSAPP_TOKEN'),
        'phone_id' => env('WHATSAPP_PHONE_ID'),
        'template' => env('WHATSAPP_TEMPLATE'),
        'version' => env('WHATSAPP_API_VERSION', 'v21.0'),
    ],

    /*
     * Pengaturan yang dapat diubah lewat antarmuka. Nilai default dipakai bila belum pernah disimpan.
     * Bentuk: kunci => [label, tipe, default, aturan validasi, keterangan, opsi?]
     */
    'settings' => [
        'attendance' => [
            'label' => 'Kebijakan absensi',
            'permission' => 'settings.attendance',
            'items' => [
                'attendance.gps_max_accuracy' => ['Batas ketidakakuratan GPS (meter)', 'number', 100, 'required|integer|min:5|max:5000', 'Pembacaan dengan akurasi lebih buruk dari nilai ini mengikuti kebijakan akurasi di bawah.'],
                'attendance.gps_low_accuracy_policy' => ['Jika akurasi GPS melampaui batas', 'select', 'review', 'required|in:reject,review', 'Tolak langsung atau catat untuk verifikasi manual.', ['reject' => 'Tolak', 'review' => 'Verifikasi manual']],
                'attendance.polygon_tolerance' => ['Toleransi batas polygon (meter)', 'number', 10, 'required|integer|min:0|max:500', 'Posisi sedikit di luar garis masih diterima sejauh nilai ini.'],
                'attendance.gps_unavailable_policy' => ['Jika GPS tidak tersedia', 'select', 'review', 'required|in:reject,review', 'Berlaku ketika browser tidak memberikan lokasi.', ['reject' => 'Tolak', 'review' => 'Verifikasi manual']],
                'attendance.travel_policy' => ['Lokasi saat dinas luar', 'select', 'free', 'required|in:free,polygon,review', 'Berlaku bila ada pengajuan dinas luar yang disetujui pada hari itu.', ['free' => 'Bebas, koordinat tetap dicatat', 'polygon' => 'Harus di polygon tujuan dinas', 'review' => 'Selalu verifikasi manual']],
                'attendance.multi_site_positions' => ['Jabatan yang boleh absen di beberapa tempat', 'text', 'Supervisor, SVP, SPV', 'nullable|string|max:255', 'Pisahkan dengan koma. Dicocokkan dengan awal nama atau kode jabatan, sehingga Supervisor Gudang ikut termasuk. Hanya berlaku di area yang didaftarkan Super Admin sebagai lokasi absen supervisor.'],
                'attendance.manual_request_enabled' => ['Izinkan permintaan verifikasi manual', 'boolean', true, 'boolean', 'Jalur alternatif bagi pegawai yang terkendala kamera, aksesibilitas, atau biometrik.'],
                'attendance.device_binding' => ['Pengikatan perangkat', 'select', 'flag', 'required|in:off,flag,enforce', 'Perangkat baru ditandai atau harus disetujui admin lebih dulu.', ['off' => 'Nonaktif', 'flag' => 'Tandai sebagai anomali', 'enforce' => 'Wajib disetujui admin']],
                'attendance.count_wfh_present' => ['Hitung WFH/WFA sebagai hadir', 'boolean', true, 'boolean', ''],
            ],
        ],
        'ai' => [
            'label' => 'Kecerdasan buatan',
            'permission' => 'settings.ai',
            'items' => [
                'ai.face_threshold' => ['Ambang kemiripan wajah', 'decimal', 0.45, 'required|numeric|min:0.2|max:0.95', 'Nilai awal konservatif. Kalibrasikan dengan scripts/evaluate_face.py memakai data berizin dari populasi pegawai sendiri.'],
                'ai.liveness_threshold' => ['Ambang liveness', 'decimal', 0.70, 'required|numeric|min:0.3|max:0.99', 'Skor gabungan anti-spoofing pasif dan analisis temporal.'],
                'ai.min_face_quality' => ['Kualitas wajah minimum', 'decimal', 0.45, 'required|numeric|min:0.1|max:0.95', 'Gabungan pencahayaan, ketajaman, dan ukuran wajah.'],
                'ai.max_attempts' => ['Percobaan verifikasi maksimum', 'number', 5, 'required|integer|min:1|max:20', 'Dihitung per 15 menit. Setelahnya pegawai diarahkan ke verifikasi manual.'],
                'ai.verification_timeout' => ['Batas waktu verifikasi (detik)', 'number', 60, 'required|integer|min:20|max:300', ''],
                'ai.challenge_steps' => ['Jumlah tantangan acak', 'number', 2, 'required|integer|min:1|max:3', 'Selalu ditutup dengan menghadap kamera.'],
                'ai.min_training_days' => ['Hari data minimum untuk prediksi', 'number', 20, 'required|integer|min:10|max:365', 'Model tidak dilatih dan prediksi tidak dibuat di bawah nilai ini.'],
                'ai.min_training_samples' => ['Sampel minimum untuk prediksi', 'number', 500, 'required|integer|min:100|max:100000', ''],
            ],
        ],
        'notification' => [
            'label' => 'Notifikasi',
            'permission' => 'settings.notification',
            'items' => [
                'notification.email' => ['Kirim email', 'boolean', false, 'boolean', 'Atur MAIL_* pada berkas .env lebih dulu.'],
                'notification.webpush' => ['Kirim web push', 'boolean', false, 'boolean', 'Butuh HTTPS dan kunci VAPID (php artisan attendance:vapid).'],
                'notification.whatsapp' => ['Kirim WhatsApp', 'boolean', false, 'boolean', 'Hanya melalui WhatsApp Business Cloud API resmi.'],
                'notification.remind_in_minutes' => ['Pengingat absen masuk (menit sebelum)', 'number', 15, 'required|integer|min:0|max:180', '0 menonaktifkan pengingat.'],
                'notification.remind_out_minutes' => ['Pengingat absen pulang (menit setelah)', 'number', 15, 'required|integer|min:0|max:180', '0 menonaktifkan pengingat.'],
            ],
        ],
        'security' => [
            'label' => 'Keamanan dan retensi',
            'permission' => 'settings.security',
            'items' => [
                'security.require_2fa_admin' => ['Wajibkan 2FA untuk administrator', 'boolean', false, 'boolean', 'Administrator tanpa 2FA diarahkan mengaktifkannya setelah masuk.'],
                'security.login_attempts' => ['Percobaan login per menit', 'number', 5, 'required|integer|min:3|max:20', ''],
                'security.retention_location_days' => ['Retensi koordinat absensi (hari)', 'number', 365, 'required|integer|min:30|max:3650', 'Koordinat dihapus setelah masa ini; catatan kehadiran tetap ada.'],
                'security.retention_verification_days' => ['Retensi metadata verifikasi (hari)', 'number', 180, 'required|integer|min:7|max:3650', 'Skor dan tantangan liveness dihapus setelah masa ini.'],
                'security.retention_template_days' => ['Hapus template wajah pegawai nonaktif setelah (hari)', 'number', 30, 'required|integer|min:0|max:365', ''],
                'security.retention_backup' => ['Jumlah backup yang disimpan', 'number', 14, 'required|integer|min:1|max:365', ''],
                'security.api_enabled' => ['Aktifkan REST API untuk klien luar', 'boolean', true, 'boolean', 'Token diterbitkan lewat POST /api/v1/login.'],
            ],
        ],
    ],

    /* Hak akses, dikelompokkan untuk halaman pengaturan peran. */
    'permissions' => [
        'Pribadi' => [
            'attendance.self' => 'Melakukan absensi sendiri',
            'requests.self' => 'Membuat pengajuan sendiri',
        ],
        'Pegawai' => [
            'employees.view_all' => 'Melihat seluruh pegawai',
            'employees.manage' => 'Menambah dan mengubah pegawai',
            'employees.import' => 'Impor dan ekspor pegawai',
            'employees.reset_face' => 'Mengotorisasi reset wajah',
            'employees.devices' => 'Mengelola perangkat pegawai',
        ],
        'Tim' => [
            'team.view' => 'Melihat data bawahan',
            'team.approve' => 'Memutuskan pengajuan bawahan',
        ],
        'Organisasi dan jadwal' => [
            'master.manage' => 'Mengelola data master dan struktur',
            'locations.manage' => 'Mengelola lokasi dan polygon GPS',
            'schedules.manage' => 'Mengelola jadwal, shift, dan hari libur',
            'workflows.manage' => 'Mengatur alur persetujuan',
        ],
        'Absensi' => [
            'attendance.monitor' => 'Memantau absensi seluruh pegawai',
            'attendance.validate' => 'Memvalidasi absensi dan entri manual',
            'requests.manage' => 'Mengelola seluruh pengajuan',
            'anomalies.view' => 'Melihat anomali',
            'anomalies.review' => 'Memeriksa anomali',
        ],
        'Analitik dan laporan' => [
            'analytics.view' => 'Melihat analitik AI',
            'analytics.train' => 'Melatih model AI',
            'reports.view' => 'Melihat dan mengunduh laporan',
        ],
        'Remunerasi' => [
            'remuneration.view' => 'Melihat remunerasi',
            'remuneration.manage' => 'Mengelola aturan dan simulasi',
            'remuneration.approve' => 'Menyetujui remunerasi',
        ],
        'Sistem' => [
            'users.manage' => 'Mengelola pengguna',
            'roles.manage' => 'Mengelola peran dan hak akses',
            'settings.institution' => 'Mengubah identitas institusi dan aplikasi',
            'settings.attendance' => 'Mengubah kebijakan absensi',
            'settings.ai' => 'Mengubah konfigurasi AI',
            'settings.notification' => 'Mengubah pengaturan notifikasi',
            'settings.security' => 'Mengubah pengaturan keamanan',
            'license.manage' => 'Mengelola lisensi',
            'backup.manage' => 'Backup dan restore database',
            'audit.view' => 'Melihat audit log',
            'system.health' => 'Melihat kesehatan sistem',
            'privacy.manage' => 'Menangani permintaan data pribadi',
            'security.privileged' => 'Akun istimewa (dikenai kebijakan 2FA)',
        ],
    ],

    'roles' => [
        'super-admin' => ['Super Admin', '*'],
        'admin-kepegawaian' => ['Admin Kepegawaian', [
            'attendance.self', 'requests.self', 'employees.view_all', 'employees.manage', 'employees.import', 'employees.reset_face', 'employees.devices',
            'master.manage', 'locations.manage', 'schedules.manage', 'attendance.monitor', 'attendance.validate', 'requests.manage',
            'anomalies.view', 'anomalies.review', 'analytics.view', 'reports.view', 'remuneration.view', 'remuneration.manage', 'privacy.manage', 'security.privileged',
        ]],
        'pimpinan' => ['Pimpinan', ['attendance.self', 'requests.self', 'team.view', 'team.approve', 'anomalies.view', 'analytics.view', 'reports.view']],
        'pegawai' => ['Pegawai', ['attendance.self', 'requests.self']],
        'auditor' => ['Auditor', ['employees.view_all', 'attendance.monitor', 'anomalies.view', 'reports.view', 'audit.view', 'remuneration.view']],
    ],
];
