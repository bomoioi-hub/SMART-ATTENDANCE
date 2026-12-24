@extends('layouts.app')
@section('title', $row->request_no)
@section('content')
@php $own = $row->employee_id === auth()->user()->employee?->id; $open = in_array($row->status, ['draft', 'submitted', 'pending'], true); @endphp
<x-head :title="$row->kindLabel()" :sub="'Nomor '.$row->request_no">
    @if ($own && $row->status === 'draft')<form method="post" action="{{ route('requests.submit', [$type, $row->id]) }}">@csrf<button class="btn btn-primary">Kirim pengajuan</button></form>@endif
    @if (($own && $open) || (auth()->user()->can('requests.manage') && ($open || $row->status === 'approved')))<form method="post" action="{{ route('requests.cancel', [$type, $row->id]) }}" data-confirm="{{ $row->status === 'approved' ? 'Batalkan pengajuan yang sudah disetujui? Status absensi dan sisa cuti akan dihitung ulang.' : 'Batalkan pengajuan ini?' }}">@csrf<button class="btn btn-danger-line">Batalkan</button></form>@endif
</x-head>
<div class="grid-2">
    <div class="stack">
        <section class="panel"><div class="panel-top"><h2>Rincian</h2><x-req-status :s="$row->status" /></div>
            <dl class="dl"><dt>Pegawai</dt><dd>{{ $row->employee->fullName() }}</dd><dt>Unit kerja</dt><dd>{{ $row->employee->unit?->name ?? '–' }}</dd><dt>Tanggal</dt><dd>{{ $row->start_date->translatedFormat('l, j F Y') }}@if (! $row->end_date->isSameDay($row->start_date)) sampai {{ $row->end_date->translatedFormat('l, j F Y') }}@endif</dd>
            @if ($type === 'leave')<dt>Hari kerja</dt><dd>{{ $row->working_days }} hari</dd>@endif
            @if ($type === 'overtime' && $row->approved_minutes)<dt>Disetujui</dt><dd>{{ minutes_text($row->approved_minutes) }}</dd>@endif
            <dt>Alasan</dt><dd class="fw-normal">{{ $row->reason }}</dd><dt>Dokumen</dt><dd>@if ($row->document_path)<a href="{{ route('requests.document', [$type, $row->id]) }}">{{ $row->document_name ?: 'Unduh dokumen' }}</a>@else Tidak ada @endif</dd></dl>
        </section>
        @if ($mayDecide)
        <form class="panel" method="post" action="{{ route('approvals.decide', $task) }}">@csrf<h2>Keputusan Anda</h2><x-field name="notes" type="textarea" label="Catatan" help="Wajib diisi bila menolak." /><div class="d-flex gap-2 mt-3"><button class="btn btn-primary" name="decision" value="approve">Setujui</button><button class="btn btn-danger-line" name="decision" value="reject">Tolak</button></div></form>
        @endif
    </div>
    <div class="stack">
        <section class="panel"><h2>Tahap persetujuan</h2>@if ($row->tasks->isEmpty())<span class="text-muted-2">Belum dikirim.</span>@else<ol class="list-unstyled m-0">@foreach ($row->tasks as $t)<li class="d-flex gap-2 py-2 align-items-start"><span class="tag num">{{ $t->sequence }}</span><div class="me-auto"><b>{{ $t->approver?->fullName() ?? \Spatie\Permission\Models\Role::where('name', $t->role_name)->value('label') ?? 'Belum ditetapkan' }}</b><div class="small text-muted-2">{{ \App\Models\ApprovalStep::TYPES[$t->approver_type] }}@if ($t->decider), diputuskan {{ $t->decider->name }}@endif</div></div><span class="tag {{ ['approved' => 'ok', 'rejected' => 'bad', 'pending' => 'warn'][$t->status] ?? '' }}">{{ ['waiting' => 'Menunggu giliran', 'pending' => 'Sedang diperiksa', 'approved' => 'Disetujui', 'rejected' => 'Ditolak', 'skipped' => 'Dilewati'][$t->status] }}</span></li>@endforeach</ol>@endif</section>
        <section class="panel"><h2>Riwayat</h2><ul class="timeline">@forelse ($row->approvals as $h)<li><b>{{ ['submitted' => 'Diajukan', 'approved' => 'Disetujui', 'rejected' => 'Ditolak', 'cancelled' => 'Dibatalkan', 'skipped' => 'Langkah dilewati'][$h->action] }}</b>@if ($h->user) oleh {{ $h->user->name }}@endif @if ($h->onBehalfOf) atas nama {{ $h->onBehalfOf->fullName() }}@endif<br><small>{{ $h->created_at->translatedFormat('j F Y, H.i') }}</small>@if ($h->notes)<div>{{ $h->notes }}</div>@endif</li>@empty<li>Draft dibuat<br><small>{{ $row->created_at->translatedFormat('j F Y, H.i') }}</small></li>@endforelse</ul></section>
    </div>
</div>
@endsection
