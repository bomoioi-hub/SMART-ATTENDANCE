<?php

namespace App\Console\Commands;

use App\Models\ApprovalTask;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Notifications\SystemNotice;
use App\Services\Attendance\ScheduleResolver;
use App\Services\License\LicenseService;
use App\Services\Notify\Notifier;
use Illuminate\Console\Command;

class Remind extends Command
{
    protected $signature = 'attendance:remind';

    protected $description = 'Mengirim pengingat absen, persetujuan, dan lisensi';

    public function handle(ScheduleResolver $schedules, Notifier $notifier, LicenseService $license): int
    {
        $now = now();
        cache()->forever('scheduler_heartbeat', $now->toDateTimeString());
        $before = (int) setting('notification.remind_in_minutes');
        $after = (int) setting('notification.remind_out_minutes');
        // cache()->add memastikan setiap pengingat terkirim sekali walau perintah berjalan tiap menit.
        $once = fn (string $key) => cache()->add("remind:$key", 1, now()->addHours(30));

        if ($license->isWritable() && ($before || $after)) {
            foreach (Employee::active()->whereNotNull('user_id')->with(['user', 'unit', 'subunit'])->lazy(200) as $e) {
                $day = $schedules->forDate($e, $now);
                if (! $day->isWork()) {
                    continue;
                }
                $record = fn () => AttendanceRecord::where('employee_id', $e->id)->whereDate('work_date', $day->date)->first();
                $tag = "{$e->id}:{$day->date->toDateString()}";
                if ($before && $now->between($day->start->copy()->subMinutes($before), $day->start) && ! $record() && $once("in:$tag")) {
                    $notifier->send($e->user, new SystemNotice('Waktunya absen masuk', "Jadwal Anda mulai pukul {$day->start->format('H.i')}.", route('attendance.live', ['type' => 'check_in']), 'reminder'));
                }
                if ($after && $now->between($day->end->copy()->addMinutes($after), $day->checkOutCloses()) && ($r = $record())?->check_in_at && ! $r->check_out_at && $once("out:$tag")) {
                    $notifier->send($e->user, new SystemNotice('Anda belum absen pulang', "Jadwal berakhir pukul {$day->end->format('H.i')}.", route('attendance.live', ['type' => 'check_out']), 'reminder'));
                }
            }
        }
        if ($now->hour === 9 && $once('approvals:'.$now->toDateString())) {
            foreach (ApprovalTask::where('status', 'pending')->where('updated_at', '<', $now->copy()->subDay())->whereNotNull('approver_employee_id')->get()->countBy('approver_employee_id') as $id => $n) {
                $notifier->toEmployees([$id], new SystemNotice('Pengajuan menunggu keputusan', "$n pengajuan sudah menunggu lebih dari sehari.", route('approvals.index'), 'approval'));
            }
        }
        $left = $license->daysLeft();
        if ($license->status() === 'trial' && in_array($left, config('attendance.license.reminder_days'), true) && $once("license:$left")) {
            $notifier->toPermission('license.manage', new SystemNotice("Masa trial berakhir dalam $left hari", 'Aktifkan lisensi agar absensi tidak terhenti.', route('license.index'), 'license'));
        } elseif (in_array($license->status(), ['expired', 'invalid'], true) && $once('license:'.$license->status())) {
            $notifier->toPermission('license.manage', new SystemNotice('Aplikasi dalam mode baca-saja', (string) $license->warning(), route('license.index'), 'license'));
        }

        return self::SUCCESS;
    }
}
