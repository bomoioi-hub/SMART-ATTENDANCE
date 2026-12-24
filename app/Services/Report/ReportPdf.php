<?php

namespace App\Services\Report;

use App\Models\Institution;
use FPDF;
use Illuminate\Support\Facades\Storage;

/** Laporan tabel PDF: kop institusi, kepala tabel berulang, nomor halaman, dan kolom tanda tangan. Sanggup ribuan baris. */
class ReportPdf extends FPDF
{
    private array $widths = [];

    private array $columns = [];

    private array $numeric = [];

    private float $size;

    private bool $inTable = false;

    public function __construct(private readonly Institution $inst, private readonly string $title, private readonly string $period, private readonly string $printedBy, int $columnCount)
    {
        parent::__construct($columnCount > 7 ? 'L' : 'P', 'mm', 'A4');
        $this->size = $columnCount > 12 ? 6.6 : ($columnCount > 8 ? 7.4 : 8.5);
        $this->SetMargins(12, 11, 12);
        $this->SetAutoPageBreak(false);
        $this->AliasNbPages();
        $this->SetTitle($title, true);
        $this->SetCreator($inst->app_name, true);
    }

    public static function t(mixed $v): string
    {
        if (is_float($v)) {
            $v = rtrim(rtrim(number_format($v, 2, ',', '.'), '0'), ',');
        }
        $v = trim(preg_replace('/\s+/u', ' ', (string) ($v ?? '–')));

        return (string) iconv('UTF-8', 'windows-1252//TRANSLIT//IGNORE', $v); // jangan pakai ?: karena "0" bernilai salah
    }

    public function build(array $columns, array $rows, array $numeric): string
    {
        $this->columns = ['No', ...$columns];
        $this->numeric = [0, ...array_map(fn ($i) => $i + 1, $numeric)];
        $rows = array_map(fn ($r, $i) => array_map(self::t(...), [$i + 1, ...array_values($r)]), $rows, array_keys($rows));
        $this->AddPage();
        $this->letterhead();
        if (! $rows) {
            $this->SetFont('Helvetica', '', 9);
            $this->Cell(0, 8, self::t('Tidak ada data pada periode ini.'), 0, 1);
        } else {
            $this->measure($rows);
            $this->tableHead();
            $this->inTable = true;
            foreach ($rows as $i => $r) {
                $this->tableRow($r, $i % 2 === 1);
            }
            $this->inTable = false;
        }
        $this->signature();

        return $this->Output('S');
    }

    public function Footer(): void
    {
        $this->SetY(-10);
        $this->SetFont('Helvetica', '', 7);
        $this->SetTextColor(95, 107, 101);
        $this->Cell($this->GetPageWidth() / 2 - 12, 4, self::t($this->inst->name.' · '.$this->title), 0, 0, 'L');
        $this->Cell(0, 4, 'Halaman '.$this->PageNo().' dari {nb}', 0, 0, 'R');
    }

    private function letterhead(): void
    {
        [$r, $g, $b] = sscanf($this->inst->primary_color ?: '#0b6e4f', '#%02x%02x%02x');
        $x = 12;
        if ($logo = $this->logo()) {
            [$w, $h] = getimagesize($logo);
            $this->Image($logo, 12, 11, 0, 15, 'PNG');
            $x += 15 * $w / $h + 4;
            unlink($logo);
        }
        $this->SetXY($x, 11);
        $this->SetFont('Helvetica', 'B', 13);
        $this->Cell(0, 6, self::t($this->inst->report_header ?: $this->inst->name), 0, 2);
        $this->SetFont('Helvetica', '', 8);
        $this->SetTextColor(75, 87, 81);
        $this->Cell(0, 4, self::t(implode(', ', array_filter([$this->inst->address, $this->inst->city]))), 0, 2);
        $this->Cell(0, 4, self::t(implode(' · ', array_filter([$this->inst->phone, $this->inst->email, $this->inst->website]))), 0, 1);
        $this->SetDrawColor($r, $g, $b);
        $this->SetLineWidth(.6);
        $this->Line(12, 28.5, $this->GetPageWidth() - 12, 28.5);
        $this->SetTextColor(22, 32, 27);
        $this->SetXY(12, 32);
        $this->SetFont('Helvetica', 'B', 12);
        $this->Cell(0, 6, self::t($this->title), 0, 1);
        $this->SetFont('Helvetica', '', 8);
        $this->SetTextColor(75, 87, 81);
        $this->Cell(0, 4, self::t('Periode '.$this->period), 0, 1);
        $this->Cell(0, 4, self::t('Dicetak '.now()->translatedFormat('j F Y, H.i').' oleh '.$this->printedBy), 0, 1);
        $this->Ln(3);
        $this->SetTextColor(22, 32, 27);
    }

    /** Lebar kolom mengikuti isi; bila terlalu lebar, kolom teks panjang yang dipersempit dan dibungkus. */
    private function measure(array $rows): void
    {
        $this->SetFont('Helvetica', '', $this->size);
        $sample = count($rows) > 400 ? array_slice($rows, 0, 400) : $rows;
        foreach ($this->columns as $i => $c) {
            $max = 0;
            foreach ($sample as $r) {
                $max = max($max, $this->GetStringWidth($r[$i] ?? ''));
            }
            $this->SetFont('Helvetica', 'B', $this->size);
            $word = max(array_map(fn ($w) => $this->GetStringWidth($w), explode(' ', self::t($c))));
            $this->SetFont('Helvetica', '', $this->size);
            $this->widths[$i] = ['min' => $word + 2.6, 'want' => max($word, min($max, 75)) + 2.8];
        }
        $avail = $this->GetPageWidth() - 24;
        $want = array_sum(array_column($this->widths, 'want'));
        if ($want > $avail) {
            // Pangkas dari kolom terlebar lebih dulu sampai muat.
            $w = array_column($this->widths, 'want');
            $min = array_column($this->widths, 'min');
            for ($guard = 0; array_sum($w) > $avail && $guard < 4000; $guard++) {
                $k = array_search(max($w), $w, true);
                $w[$k] = max(min($min[$k], $w[$k] - .5), $w[$k] - .5);
            }
            $this->widths = $w;
        } else {
            $this->widths = array_map(fn ($x) => $x['want'] * $avail / $want, $this->widths);
        }
    }

    private function wrap(string $text, float $width): array
    {
        $width -= 2.2;
        if ($this->GetStringWidth($text) <= $width) {
            return [$text];
        }
        $lines = [];
        $line = '';
        foreach (explode(' ', $text) as $word) {
            while ($this->GetStringWidth($word) > $width) { // kata tanpa spasi yang melebihi kolom dipotong
                $n = max(1, (int) floor(strlen($word) * $width / $this->GetStringWidth($word)) - 1);
                if ($line !== '') {
                    $lines[] = $line;
                    $line = '';
                }
                $lines[] = substr($word, 0, $n);
                $word = substr($word, $n);
            }
            $try = $line === '' ? $word : "$line $word";
            if ($this->GetStringWidth($try) > $width) {
                $lines[] = $line;
                $line = $word;
            } else {
                $line = $try;
            }
        }
        $lines[] = $line;

        return array_slice($lines, 0, 12);
    }

    private function tableHead(): void
    {
        $this->SetFont('Helvetica', 'B', $this->size);
        $this->SetFillColor(228, 236, 231);
        $this->cells(array_map(self::t(...), $this->columns), true);
        $this->SetFont('Helvetica', '', $this->size);
    }

    private function tableRow(array $r, bool $alt): void
    {
        $this->SetFillColor(247, 250, 248);
        $this->cells($r, $alt);
    }

    private function cells(array $cells, bool $fill): void
    {
        $lh = $this->size * .47;
        $wrapped = array_map(fn ($c, $i) => $this->wrap($c, $this->widths[$i]), $cells, array_keys($cells));
        $h = max(array_map('count', $wrapped)) * $lh + 1.8;
        if ($this->inTable && $this->GetY() + $h > $this->GetPageHeight() - 14) {
            $this->inTable = false;
            $this->AddPage();
            $this->tableHead();
            $this->inTable = true;
            $this->SetFillColor(247, 250, 248);
        }
        [$x, $y] = [12, $this->GetY()];
        $this->SetDrawColor(196, 207, 201);
        $this->SetLineWidth(.12);
        foreach ($wrapped as $i => $lines) {
            $this->Rect($x, $y, $this->widths[$i], $h, $fill ? 'DF' : 'D');
            foreach ($lines as $k => $text) {
                $this->SetXY($x, $y + .9 + $k * $lh);
                $this->Cell($this->widths[$i], $lh, $text, 0, 0, in_array($i, $this->numeric, true) ? 'R' : 'L');
            }
            $x += $this->widths[$i];
        }
        $this->SetXY(12, $y + $h);
    }

    private function signature(): void
    {
        if ($this->GetY() + 48 > $this->GetPageHeight() - 14) {
            $this->AddPage();
        }
        $i = $this->inst;
        $this->Ln(8);
        $this->SetLeftMargin($this->GetPageWidth() - 90);
        $this->SetX($this->GetPageWidth() - 90);
        $this->SetFont('Helvetica', '', 9);
        $this->Cell(0, 4.5, self::t(($i->city ? $i->city.', ' : '').now()->translatedFormat('j F Y')), 0, 1);
        $this->Cell(0, 4.5, self::t($i->report_signatory_title ?: 'Pejabat yang berwenang'), 0, 1);
        $this->Ln(18);
        $this->SetFont('Helvetica', 'B', 9);
        $this->Cell(0, 4.5, self::t($i->report_signatory_name ?: str_repeat('.', 42)), 0, 1);
        $this->SetFont('Helvetica', '', 9);
        $this->Cell(0, 4.5, self::t('NIP '.$i->report_signatory_nip), 0, 1);
    }

    /** Logo dikonversi ke PNG lewat GD karena FPDF tidak membaca WebP maupun PNG interlaced. */
    private function logo(): ?string
    {
        $path = $this->inst->logo_path ?: $this->inst->app_logo_path;
        if (! $path || ! Storage::disk('local')->exists($path) || ! ($img = @imagecreatefromstring(Storage::disk('local')->get($path)))) {
            return null;
        }
        imagepalettetotruecolor($img);
        imagesavealpha($img, true);
        if (imagesx($img) > 600) {
            $img = imagescale($img, 600);
            imagesavealpha($img, true);
        }
        imageinterlace($img, false);
        imagepng($img, $tmp = tempnam(sys_get_temp_dir(), 'lg'));

        return $tmp;
    }
}
