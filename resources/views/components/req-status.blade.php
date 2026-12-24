@props(['s'])
<span class="tag {{ ['approved' => 'ok', 'rejected' => 'bad', 'pending' => 'warn', 'submitted' => 'warn'][$s] ?? '' }}">{{ \App\Models\LeaveRequest::STATUS_LABELS[$s] ?? $s }}</span>
