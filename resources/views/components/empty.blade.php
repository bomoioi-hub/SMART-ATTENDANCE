@props(['icon' => 'inbox', 'title'])
<div class="empty"><i class="bi bi-{{ $icon }}" aria-hidden="true"></i><b>{{ $title }}</b>{{ $slot }}</div>
