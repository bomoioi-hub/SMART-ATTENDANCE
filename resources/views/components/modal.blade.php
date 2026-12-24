@props(['id', 'title', 'action', 'method' => 'POST', 'danger' => false, 'submit' => 'Simpan'])
<div class="modal fade" id="{{ $id }}" tabindex="-1" aria-labelledby="{{ $id }}-t" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><form class="modal-content" method="post" action="{{ $action }}">@csrf @method($method)
    <div class="modal-header"><h2 class="modal-title" id="{{ $id }}-t">{{ $title }}</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
    <div class="modal-body">{{ $slot }}</div><div class="modal-footer"><button type="button" class="btn btn-line" data-bs-dismiss="modal">Batal</button><button class="btn {{ $danger ? 'btn-danger' : 'btn-primary' }}">{{ $submit }}</button></div>
</form></div></div>
