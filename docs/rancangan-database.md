# Rancangan database

Skema dibangun dengan migrasi Laravel di `database/migrations` dan diuji pada MariaDB 10.11. Bagian diagram di bawah dibangkitkan langsung dari skema yang terpasang. Kolom `created_by` dan `updated_by` ada pada hampir semua tabel dan menunjuk ke `users`, tetapi tidak digambar agar diagram terbaca.

Jumlah tabel domain: 59. Di luar itu ada tabel kerangka Laravel seperti `cache`, `jobs`, dan `sessions`.

## Akun dan hak akses

```mermaid
erDiagram
    permissions ||--o{ model_has_permissions : permission_id
    roles ||--o{ model_has_roles : role_id
    users ||--o{ push_subscriptions : user_id
    permissions ||--o{ role_has_permissions : permission_id
    roles ||--o{ role_has_permissions : role_id
    users {
        bigint id PK
        varchar name
        varchar username UK
        varchar email UK
        varchar password
        tinyint is_active
        tinyint must_change_password
        text two_factor_secret
        text two_factor_recovery_codes
        timestamp two_factor_enabled_at
        timestamp last_login_at
        varchar last_login_ip
        varchar remember_token
    }
    roles {
        bigint id PK
        varchar name
        varchar label
        varchar description
        tinyint is_system
        varchar guard_name
    }
    permissions {
        bigint id PK
        varchar name
        varchar label
        varchar group
        varchar guard_name
    }
    model_has_roles {
        bigint role_id PK
        varchar model_type PK
        bigint model_id PK
    }
    model_has_permissions {
        bigint permission_id PK
        varchar model_type PK
        bigint model_id PK
    }
    role_has_permissions {
        bigint permission_id PK
        bigint role_id PK
    }
    personal_access_tokens {
        bigint id PK
        varchar tokenable_type
        bigint tokenable_id
        text name
        varchar token UK
        text abilities
        timestamp last_used_at
        timestamp expires_at
    }
    push_subscriptions {
        bigint id PK
        bigint user_id FK
        char endpoint_hash UK
        text endpoint
        varchar public_key
        varchar auth_token
    }
    notifications {
        char id PK
        varchar type
        varchar notifiable_type
        bigint notifiable_id
        text data
        timestamp read_at
    }
```

## Organisasi dan pegawai

```mermaid
erDiagram
    employees ||--o{ approval_delegations : delegate_id
    employees ||--o{ approval_delegations : delegator_id
    employees ||--o{ employees : approver_id
    employee_types ||--o{ employees : employee_type_id
    employee_positions ||--o{ employees : position_id
    employees ||--o{ employees : second_supervisor_id
    organizational_units ||--o{ employees : subunit_id
    employees ||--o{ employees : supervisor_id
    organizational_units ||--o{ employees : unit_id
    work_locations ||--o{ employees : work_location_id
    work_schedules ||--o{ employees : work_schedule_id
    employees ||--o{ employee_histories : employee_id
    employees ||--o| employee_profiles : employee_id
    employees ||--o{ employee_supervisors : employee_id
    employees ||--o{ employee_supervisors : supervisor_id
    departments ||--o{ organizational_units : department_id
    organizational_units ||--o{ organizational_units : parent_id
    institutions {
        bigint id PK
        varchar app_name
        varchar name
        text address
        varchar city
        varchar phone
        varchar email
        varchar website
        varchar app_logo_path
        varchar logo_path
        varchar favicon_path
        varchar primary_color
        varchar footer_text
        varchar login_headline
    }
    departments {
        bigint id PK
        varchar code UK
        varchar name
        tinyint is_active
    }
    organizational_units {
        bigint id PK
        bigint department_id FK
        bigint parent_id FK
        varchar code UK
        varchar name
        varchar type
        tinyint is_active
    }
    employee_types {
        bigint id PK
        varchar code UK
        varchar name
        tinyint is_active
    }
    employee_positions {
        bigint id PK
        varchar code UK
        varchar name
        smallint level
        tinyint is_active
    }
    employees {
        bigint id PK
        bigint user_id FK
        varchar employee_number UK
        varchar nip UK
        text nik
        varchar name
        varchar front_title
        varchar back_title
        varchar email
        varchar phone
        varchar employment_status
        bigint employee_type_id FK
        bigint position_id FK
        varchar rank
    }
    employee_profiles {
        bigint id PK
        bigint employee_id FK
        varchar photo_path
        varchar gender
        date birth_date
        text address
        varchar emergency_contact
    }
    employee_supervisors {
        bigint id PK
        bigint employee_id FK
        bigint supervisor_id FK
        varchar type
        date valid_from
        date valid_until
        varchar notes
    }
    employee_histories {
        bigint id PK
        bigint employee_id FK
        varchar event
        longtext before
        longtext after
        date effective_date
        varchar reason
    }
    approval_delegations {
        bigint id PK
        bigint delegator_id FK
        bigint delegate_id FK
        date valid_from
        date valid_until
        varchar reason
        tinyint is_active
    }
```

`employee_supervisors`: Riwayat atasan beserta masa berlakunya; kolom employees.supervisor_id menyimpan keadaan terkini.

## Jadwal dan lokasi

```mermaid
erDiagram
    employees ||--o{ employee_location_access : employee_id
    geofence_polygons ||--o{ employee_location_access : geofence_polygon_id
    organizational_units ||--o{ employee_location_access : unit_id
    employees ||--o{ employee_shifts : employee_id
    shift_templates ||--o{ employee_shifts : shift_template_id
    work_locations ||--o{ geofence_polygons : work_location_id
    organizational_units ||--o{ holiday_calendars : unit_id
    organizational_units ||--o{ work_schedules : unit_id
    work_schedules {
        bigint id PK
        varchar code UK
        varchar name
        varchar type
        longtext work_days
        longtext day_overrides
        time start_time
        time end_time
        tinyint crosses_midnight
        smallint checkin_open_minutes
        smallint checkin_close_minutes
        smallint checkout_close_minutes
        smallint late_tolerance_minutes
        smallint early_leave_tolerance_minutes
    }
    shift_templates {
        bigint id PK
        varchar code UK
        varchar name
        varchar color
        time start_time
        time end_time
        tinyint crosses_midnight
        smallint checkin_open_minutes
        smallint checkin_close_minutes
        smallint checkout_close_minutes
        smallint late_tolerance_minutes
        smallint early_leave_tolerance_minutes
        time break_start
        smallint break_minutes
    }
    employee_shifts {
        bigint id PK
        bigint employee_id FK
        date date
        bigint shift_template_id FK
        tinyint is_off
    }
    holiday_calendars {
        bigint id PK
        date date
        varchar name
        varchar type
        bigint unit_id FK
    }
    work_locations {
        bigint id PK
        varchar code UK
        varchar name
        varchar category
        text address
        tinyint is_active
    }
    geofence_polygons {
        bigint id PK
        bigint work_location_id FK
        varchar name
        longtext geojson
        double area_m2
        double min_lat
        double min_lng
        double max_lat
        double max_lng
        varchar color
        varchar access_mode
        tinyint is_travel_area
        tinyint is_multi_site
        longtext active_days
        time time_start
    }
    employee_location_access {
        bigint id PK
        bigint geofence_polygon_id FK
        bigint employee_id FK
        bigint unit_id FK
        date valid_from
        date valid_until
    }
```

`geofence_polygons`: GeoJSON dengan urutan [longitude, latitude] dan kotak batasnya. `is_multi_site` menandai lokasi absen supervisor yang didaftarkan Super Admin.

## Absensi dan biometrik

```mermaid
erDiagram
    attendance_records ||--o{ attendance_events : attendance_record_id
    attendance_verifications ||--o{ attendance_events : attendance_verification_id
    registered_devices ||--o{ attendance_events : device_id
    employees ||--o{ attendance_events : employee_id
    geofence_polygons ||--o{ attendance_events : geofence_polygon_id
    users ||--o{ attendance_events : reviewed_by
    employees ||--o{ attendance_records : employee_id
    shift_templates ||--o{ attendance_records : shift_template_id
    work_schedules ||--o{ attendance_records : work_schedule_id
    employees ||--o{ attendance_verifications : employee_id
    liveness_challenges ||--o{ attendance_verifications : liveness_challenge_id
    users ||--o{ face_enrollments : authorized_by
    employees ||--o{ face_enrollments : employee_id
    liveness_challenges ||--o{ face_enrollments : liveness_challenge_id
    employees ||--o{ face_templates : employee_id
    face_enrollments ||--o{ face_templates : face_enrollment_id
    registered_devices ||--o{ liveness_challenges : device_id
    employees ||--o{ liveness_challenges : employee_id
    liveness_challenges ||--o| liveness_results : liveness_challenge_id
    users ||--o{ registered_devices : approved_by
    employees ||--o{ registered_devices : employee_id
    attendance_records {
        bigint id PK
        bigint employee_id FK
        date work_date
        bigint work_schedule_id FK
        bigint shift_template_id FK
        varchar schedule_name
        datetime scheduled_in
        datetime scheduled_out
        datetime check_in_at
        datetime check_out_at
        varchar status
        varchar in_status
        varchar out_status
        int late_minutes
    }
    attendance_events {
        bigint id PK
        varchar receipt_no UK
        bigint attendance_record_id FK
        bigint employee_id FK
        varchar type
        datetime occurred_at
        double latitude
        double longitude
        double accuracy
        datetime client_timestamp
        bigint geofence_polygon_id FK
        varchar geofence_result
        double distance_m
        varchar method
    }
    attendance_verifications {
        bigint id PK
        bigint employee_id FK
        bigint liveness_challenge_id FK
        varchar type
        varchar result
        varchar reason_code
        decimal face_similarity
        decimal face_threshold
        decimal liveness_score
        decimal liveness_threshold
        varchar geofence_result
        varchar model_version
        int latency_ms
    }
    liveness_challenges {
        bigint id PK
        char uuid UK
        bigint user_id FK
        bigint employee_id FK
        varchar purpose
        char nonce_hash
        char session_hash
        longtext sequence
        int last_batch
        smallint attempt
        varchar status
        bigint device_id FK
        varchar ip_address
        timestamp expires_at
    }
    liveness_results {
        bigint id PK
        bigint liveness_challenge_id FK
        varchar result
        decimal passive_score
        decimal temporal_score
        decimal active_score
        decimal quality_score
        smallint frames_analyzed
        longtext details
    }
    face_enrollments {
        bigint id PK
        bigint employee_id FK
        bigint liveness_challenge_id FK
        varchar status
        varchar reason_code
        smallint frames_used
        decimal quality_score
        bigint authorized_by FK
    }
    face_templates {
        bigint id PK
        bigint employee_id FK
        bigint face_enrollment_id FK
        longtext embedding
        varchar model
        smallint dimension
        decimal quality_score
        tinyint is_active
        timestamp enrolled_at
    }
    registered_devices {
        bigint id PK
        bigint employee_id FK
        char device_hash
        varchar label
        varchar user_agent
        varchar status
        timestamp first_seen_at
        timestamp last_seen_at
        bigint approved_by FK
    }
```

`attendance_records`: Satu baris per pegawai per hari kerja; selalu dihitung ulang dari kejadian. `attendance_events`: Sumber kebenaran: setiap absen masuk, pulang, istirahat, lembur, dan dinas, termasuk yang ditolak. `liveness_challenges`: Tantangan sekali pakai: hash nonce, hash sesi, urutan gerak, dan batas waktu. `face_templates`: Embedding terenkripsi AES-256-GCM; ciphertext memuat ID pemilik.

## Pengajuan dan persetujuan

```mermaid
erDiagram
    employees ||--o{ approval_histories : on_behalf_of
    approval_workflows ||--o{ approval_steps : approval_workflow_id
    employees ||--o{ approval_steps : employee_id
    employees ||--o{ approval_tasks : approver_employee_id
    users ||--o{ approval_tasks : decided_by
    attendance_records ||--o{ attendance_corrections : attendance_record_id
    employees ||--o{ attendance_corrections : employee_id
    employees ||--o{ leave_balances : employee_id
    leave_types ||--o{ leave_balances : leave_type_id
    employees ||--o{ leave_requests : employee_id
    leave_types ||--o{ leave_requests : leave_type_id
    employees ||--o{ official_travel_requests : employee_id
    geofence_polygons ||--o{ official_travel_requests : geofence_polygon_id
    employees ||--o{ overtime_requests : employee_id
    employees ||--o{ permission_requests : employee_id
    leave_types {
        bigint id PK
        varchar code UK
        varchar name
        varchar attendance_status
        smallint annual_quota
        smallint max_days
        tinyint requires_document
        tinyint is_active
    }
    leave_balances {
        bigint id PK
        bigint employee_id FK
        bigint leave_type_id FK
        smallint year
        smallint quota
        smallint used
    }
    leave_requests {
        bigint id PK
        varchar request_no UK
        bigint employee_id FK
        date start_date
        date end_date
        text reason
        varchar document_path
        varchar document_name
        varchar status
        datetime submitted_at
        datetime decided_at
        bigint leave_type_id FK
        smallint working_days
    }
    permission_requests {
        bigint id PK
        varchar request_no UK
        bigint employee_id FK
        date start_date
        date end_date
        text reason
        varchar document_path
        varchar document_name
        varchar status
        datetime submitted_at
        datetime decided_at
        varchar kind
    }
    official_travel_requests {
        bigint id PK
        varchar request_no UK
        bigint employee_id FK
        date start_date
        date end_date
        text reason
        varchar document_path
        varchar document_name
        varchar status
        datetime submitted_at
        datetime decided_at
        varchar kind
        varchar destination
        bigint geofence_polygon_id FK
    }
    overtime_requests {
        bigint id PK
        varchar request_no UK
        bigint employee_id FK
        date start_date
        date end_date
        text reason
        varchar document_path
        varchar document_name
        varchar status
        datetime submitted_at
        datetime decided_at
        time start_time
        time end_time
        int approved_minutes
    }
    attendance_corrections {
        bigint id PK
        varchar request_no UK
        bigint employee_id FK
        date start_date
        date end_date
        text reason
        varchar document_path
        varchar document_name
        varchar status
        datetime submitted_at
        datetime decided_at
        bigint attendance_record_id FK
        datetime requested_in
        datetime requested_out
    }
    approval_workflows {
        bigint id PK
        varchar request_type UK
        varchar name
        tinyint is_active
    }
    approval_steps {
        bigint id PK
        bigint approval_workflow_id FK
        smallint sequence
        varchar approver_type
        varchar role_name
        bigint employee_id FK
    }
    approval_tasks {
        bigint id PK
        varchar requestable_type
        bigint requestable_id
        smallint sequence
        varchar approver_type
        bigint approver_employee_id FK
        varchar role_name
        varchar status
        bigint decided_by FK
        datetime decided_at
        varchar notes
    }
    approval_histories {
        bigint id PK
        varchar requestable_type
        bigint requestable_id
        smallint sequence
        varchar action
        bigint user_id FK
        bigint on_behalf_of FK
        varchar notes
    }
```

`approval_tasks`: Langkah persetujuan yang sedang berjalan untuk satu pengajuan. Tabel tambahan di luar daftar minimum.

## Analitik, penilaian, remunerasi

```mermaid
erDiagram
    ai_models ||--o{ ai_predictions : ai_model_id
    employees ||--o{ ai_predictions : employee_id
    employees ||--o{ anomaly_detections : employee_id
    users ||--o{ anomaly_detections : reviewer_id
    users ||--o{ remuneration_periods : approved_by
    users ||--o{ remuneration_periods : submitted_by
    employees ||--o{ remuneration_results : employee_id
    remuneration_periods ||--o{ remuneration_results : remuneration_period_id
    employee_types ||--o{ remuneration_rules : employee_type_id
    ai_models {
        bigint id PK
        varchar name
        varchar purpose
        varchar algorithm
        varchar version UK
        int samples
        longtext metrics
        longtext baseline_metrics
        longtext feature_importance
        tinyint beats_baseline
        tinyint is_active
        datetime trained_at
    }
    ai_predictions {
        bigint id PK
        bigint ai_model_id FK
        bigint employee_id FK
        date target_date
        decimal probability
        decimal confidence
        longtext explanation
        tinyint actual
    }
    anomaly_detections {
        bigint id PK
        varchar code UK
        bigint employee_id FK
        datetime occurred_at
        varchar type
        varchar source
        varchar risk_level
        text explanation
        longtext evidence
        varchar status
        bigint reviewer_id FK
        text reviewer_notes
        varchar decision
        datetime reviewed_at
    }
    scoring_policies {
        bigint id PK
        varchar code UK
        varchar name
        text formula
        longtext weights
        tinyint is_active
    }
    remuneration_rules {
        bigint id PK
        varchar code UK
        varchar name
        varchar type
        text formula
        longtext parameters
        bigint employee_type_id FK
        smallint sequence
        tinyint is_active
    }
    remuneration_periods {
        bigint id PK
        char period UK
        varchar status
        longtext rules_snapshot
        bigint submitted_by FK
        bigint approved_by FK
        datetime approved_at
        varchar notes
    }
    remuneration_results {
        bigint id PK
        bigint remuneration_period_id FK
        bigint employee_id FK
        longtext metrics
        longtext items
        decimal total_allowance
        decimal total_deduction
        decimal net
    }
```

## Sistem dan privasi

```mermaid
erDiagram
    users ||--o{ licenses : activated_by
    users ||--o{ privacy_requests : handled_by
    licenses {
        bigint id PK
        varchar mode
        varchar method
        varchar key_fingerprint
        datetime installed_at
        datetime trial_ends_at
        datetime activated_at
        datetime last_seen_at
        varchar signature
        bigint activated_by FK
    }
    installation_settings {
        bigint id PK
        varchar key UK
        text value
    }
    system_settings {
        bigint id PK
        varchar key UK
        text value
    }
    audit_logs {
        bigint id PK
        bigint user_id FK
        varchar user_name
        varchar event
        varchar auditable_type
        bigint auditable_id
        varchar description
        longtext before
        longtext after
        varchar reason
        varchar ip_address
        varchar user_agent
    }
    backup_histories {
        bigint id PK
        varchar filename
        varchar type
        bigint size
        char checksum
        varchar status
        varchar message
    }
    privacy_consents {
        bigint id PK
        bigint user_id FK
        varchar purpose
        varchar policy_version
        datetime granted_at
        datetime withdrawn_at
        varchar ip_address
    }
    privacy_requests {
        bigint id PK
        bigint user_id FK
        varchar type
        text message
        varchar status
        text response
        bigint handled_by FK
        datetime handled_at
    }
```

`licenses`: Baris ditandatangani HMAC; perubahan langsung di database terdeteksi. `audit_logs`: Hanya dapat ditambah dari sisi aplikasi.

## Prinsip yang dipakai

Foreign key memakai `nullOnDelete` untuk rujukan yang boleh kosong (misalnya jabatan) dan `cascadeOnDelete` hanya untuk data yang tidak bermakna tanpa induknya. Tabel yang dihapus lewat antarmuka memakai soft delete supaya riwayat absensi tetap utuh. Kunci unik mencegah duplikasi di tingkat database: satu rekaman per pegawai per tanggal, satu shift per pegawai per tanggal, dan satu saldo cuti per jenis per tahun. Pemrosesan absensi mengunci baris pegawai (`SELECT ... FOR UPDATE`) sehingga dua permintaan bersamaan tidak menghasilkan absen ganda.
