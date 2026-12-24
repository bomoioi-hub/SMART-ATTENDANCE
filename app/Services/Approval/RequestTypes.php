<?php

namespace App\Services\Approval;

use App\Models\AttendanceCorrection;
use App\Models\GeofencePolygon;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\OfficialTravelRequest;
use App\Models\OvertimeRequest;
use App\Models\PermissionRequest;

/** Definisi lima keluarga pengajuan: model, label, field formulir, dan aturan validasi. */
class RequestTypes
{
    public const MODELS = [
        'leave' => LeaveRequest::class,
        'permission' => PermissionRequest::class,
        'travel' => OfficialTravelRequest::class,
        'overtime' => OvertimeRequest::class,
        'correction' => AttendanceCorrection::class,
    ];

    public const LABELS = [
        'leave' => 'Cuti', 'permission' => 'Izin dan WFH', 'travel' => 'Dinas luar',
        'overtime' => 'Lembur', 'correction' => 'Koreksi absensi',
    ];

    public const ICONS = ['leave' => 'calendar2-heart', 'permission' => 'door-open', 'travel' => 'briefcase', 'overtime' => 'moon-stars', 'correction' => 'pencil-square'];

    public const PREFIX = ['leave' => 'CT', 'permission' => 'IZ', 'travel' => 'DL', 'overtime' => 'LB', 'correction' => 'KR'];

    /** @return array<string,array{0:string,1:string,2:string|array,3?:array}> field => [label, tipe, aturan, opsi] */
    public static function fields(string $type): array
    {
        $single = in_array($type, ['overtime', 'correction'], true);

        return [
            ...match ($type) {
                'leave' => ['leave_type_id' => ['Jenis cuti', 'select', 'required|exists:leave_types,id,is_active,1,deleted_at,NULL', LeaveType::where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()]],
                'permission' => ['kind' => ['Jenis izin', 'select', 'required|in:'.implode(',', array_keys(PermissionRequest::KINDS)), PermissionRequest::KINDS]],
                'travel' => [
                    'kind' => ['Jenis', 'select', 'required|in:dinas_luar,perjalanan_dinas', OfficialTravelRequest::KINDS],
                    'destination' => ['Tujuan', 'text', 'required|string|max:255'],
                    'geofence_polygon_id' => ['Area tujuan (opsional)', 'select', 'nullable|exists:geofence_polygons,id', ['' => 'Tidak ditentukan'] + GeofencePolygon::where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()],
                ],
                default => [],
            },
            'start_date' => [$single ? 'Tanggal' : 'Tanggal mulai', 'date', $type === 'correction' ? 'required|date|before_or_equal:today|after:-60 days' : 'required|date|after:-31 days|before:+1 year'],
            ...($single ? [] : ['end_date' => ['Tanggal selesai', 'date', 'required|date|after_or_equal:start_date|before:+1 year']]),
            ...match ($type) {
                'overtime' => ['start_time' => ['Mulai', 'time', 'required|date_format:H:i'], 'end_time' => ['Selesai', 'time', 'required|date_format:H:i|different:start_time']],
                'correction' => ['in_time' => ['Jam masuk sebenarnya', 'time', 'nullable|required_without:out_time|date_format:H:i'], 'out_time' => ['Jam pulang sebenarnya', 'time', 'nullable|required_without:in_time|date_format:H:i']],
                default => [],
            },
            'reason' => ['Alasan', 'textarea', 'required|string|min:5|max:2000'],
            'document' => ['Dokumen pendukung', 'file', 'nullable|file|max:5120|mimes:pdf,jpg,jpeg,png|mimetypes:application/pdf,image/jpeg,image/png'],
        ];
    }
}
