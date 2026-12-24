<!DOCTYPE html>
<html lang="id"><head><meta charset="utf-8"><title>{{ $title }}</title>
<style>
@page { margin: 26pt 30pt 42pt; }
body { font-family: 'DejaVu Sans', 'Plus Jakarta Sans', sans-serif; font-size: {{ count($columns) > 12 ? 6.6 : (count($columns) > 8 ? 7.4 : 8.6) }}pt; color: #16201b; margin: 0; }
.kop { width: 100%; border-bottom: 1.6pt solid {{ $i->primary_color }}; padding-bottom: 7pt; margin-bottom: 10pt; } .kop td { vertical-align: middle; } .kop img { height: 44pt; } .kop b { font-size: 12.5pt; } .kop span { font-size: 7.8pt; color: #4b5751; }
h1 { font-size: 12.5pt; margin: 0 0 2pt; } .meta { color: #4b5751; margin: 0 0 9pt; font-size: 7.8pt; }
table.d { width: 100%; border-collapse: collapse; } table.d th { background: #e6ede9; text-align: left; padding: 4pt; border: .5pt solid #b9c5bf; } table.d td { padding: 3pt 4pt; border: .5pt solid #ccd5d0; vertical-align: top; } table.d thead { display: table-header-group; } table.d tr { page-break-inside: avoid; } .n { text-align: right !important; }
.sign { width: 100%; margin-top: 20pt; page-break-inside: avoid; } .sign td { width: 50%; } .sign .gap { height: 46pt; }
@media screen { body { max-width: 1100px; margin: 24px auto; padding: 0 20px; font-size: 12px; } }
</style></head><body>
<table class="kop"><tr>@if ($logo)<td style="width:56pt"><img src="{{ $logo }}" alt=""></td>@endif<td><b>{{ $i->report_header ?: $i->name }}</b><br><span>{{ collect([$i->address, $i->city])->filter()->implode(', ') }}<br>{{ collect([$i->phone, $i->email, $i->website])->filter()->implode(' · ') }}</span></td></tr></table>
<h1>{{ $title }}</h1><p class="meta">Periode {{ $period }}<br>Dicetak {{ $printed_at->translatedFormat('j F Y, H.i') }} oleh {{ $printed_by }}</p>
@if ($rows)<table class="d"><thead><tr><th>No</th>@foreach ($columns as $k => $c)<th @class(['n' => in_array($k, $numeric)])>{{ $c }}</th>@endforeach</tr></thead><tbody>@foreach ($rows as $n => $r)<tr><td class="n">{{ $n + 1 }}</td>@foreach ($r as $k => $x)<td @class(['n' => in_array($k, $numeric)])>{{ is_float($x) ? rtrim(rtrim(number_format($x, 2, ',', '.'), '0'), ',') : ($x ?? '–') }}</td>@endforeach</tr>@endforeach</tbody></table>@else<p>Tidak ada data pada periode ini.</p>@endif
<table class="sign"><tr><td></td><td>{{ $i->city ? $i->city.', ' : '' }}{{ $printed_at->translatedFormat('j F Y') }}<br>{{ $i->report_signatory_title ?: 'Pejabat yang berwenang' }}<div class="gap"></div><b>{{ $i->report_signatory_name ?: '........................................' }}</b><br>{{ $i->report_signatory_nip ? 'NIP '.$i->report_signatory_nip : 'NIP' }}</td></tr></table>
<script src="{{ $v('js/print.js') }}"></script>
</body></html>
