<?php

namespace App\Services\Report;

use App\Models\User;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TableExporter
{
    public function xlsx(string $name, array $columns, iterable $rows, array $heading = []): StreamedResponse
    {
        return response()->streamDownload(function () use ($columns, $rows, $heading) {
            $tmp = tempnam(sys_get_temp_dir(), 'xl');
            $w = new XlsxWriter;
            $w->openToFile($tmp);
            $bold = (new Style)->withFontBold(true);
            foreach ($heading as $h) {
                $w->addRow(Row::fromValuesWithStyle([$h], $bold));
            }
            if ($heading) {
                $w->addRow(Row::fromValues([]));
            }
            $w->addRow(Row::fromValuesWithStyle($columns, $bold->withBackgroundColor('E3ECE7')));
            foreach ($rows as $r) {
                $w->addRow(Row::fromValues(array_map(self::safe(...), array_values($r))));
            }
            $w->close();
            readfile($tmp);
            unlink($tmp);
        }, "$name.xlsx", ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public function csv(string $name, array $columns, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($columns, $rows) {
            $tmp = tempnam(sys_get_temp_dir(), 'cs');
            $w = new CsvWriter; // menyertakan BOM UTF-8 agar Excel membaca aksara dengan benar
            $w->openToFile($tmp);
            $w->addRow(Row::fromValues($columns));
            foreach ($rows as $r) {
                $w->addRow(Row::fromValues(array_map(self::safe(...), array_values($r))));
            }
            $w->close();
            readfile($tmp);
            unlink($tmp);
        }, "$name.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function pdf(string $name, string $title, string $period, array $data, User $user)
    {
        $pdf = (new ReportPdf(institution(), $title, $period, $user->name, count($data['columns'])))->build($data['columns'], $data['rows'], $data['numeric'] ?? []);

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$name.'.pdf"']);
    }

    public function viewData(string $title, string $period, array $data, User $user): array
    {
        $i = institution();
        $logo = null;
        $path = $i->logo_path ?: $i->app_logo_path;
        if ($path && Storage::disk('local')->exists($path)) {
            $logo = 'data:'.Storage::disk('local')->mimeType($path).';base64,'.base64_encode(Storage::disk('local')->get($path));
        }

        return ['title' => $title, 'period' => $period, 'columns' => $data['columns'], 'rows' => $data['rows'], 'numeric' => $data['numeric'] ?? [], 'i' => $i, 'logo' => $logo, 'printed_by' => $user->name, 'printed_at' => now()];
    }

    /** Mencegah formula injection: teks yang diawali = + - @ tidak boleh dieksekusi spreadsheet. */
    private static function safe(mixed $v): mixed
    {
        if ($v === null) {
            return '';
        }

        return is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v;
    }
}
