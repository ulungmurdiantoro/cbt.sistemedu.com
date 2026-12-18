<?php

namespace App\Exports;

use App\Models\Exam;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Bank soal satu ujian (PG atau Esai) sebagai Excel untuk dibaca/dibagikan — tombol "Export" di /admin/exams/{id}.
 * Teks soal (HTML Quill) dijadikan teks biasa; gambar ditulis "[gambar]". Urutan = id naik (urutan soal dibuat /
 * dokumen sumber). Format sengaja tidak sama dengan template Import (kolom option_1…, HTML).
 * Semua sel ditulis sebagai teks (StringValueBinder) supaya isi yang diawali "=" tidak dibaca sebagai rumus.
 */
class ExamQuestionsExport extends StringValueBinder implements FromArray, WithHeadings, WithTitle, WithStyles, WithColumnWidths, WithCustomValueBinder
{
    private const HURUF = ['A', 'B', 'C', 'D', 'E'];

    public function __construct(private Exam $exam)
    {
    }

    private function isPg(): bool
    {
        return $this->exam->type === 'Pilihan Ganda';
    }

    public function title(): string
    {
        return $this->isPg() ? 'Soal Pilihan Ganda' : 'Soal Esai';
    }

    public function headings(): array
    {
        return $this->isPg()
            ? ['No.', 'Soal', 'A', 'B', 'C', 'D', 'E', 'Kunci']
            : ['No.', 'Soal', 'Kunci / Poin Jawaban'];
    }

    public function array(): array
    {
        if ($this->isPg()) {
            return $this->exam->questions()->reorder('id')->get()->values()->map(function ($q, $i) {
                $opsi = array_map(fn ($n) => self::text($q->{"option_$n"}), range(1, 5));
                $kunci = self::HURUF[(int) $q->answer - 1] ?? (string) $q->answer;

                return [$i + 1, self::text($q->question), ...$opsi, $kunci];
            })->all();
        }

        return $this->exam->essays()->reorder('id')->get()->values()
            ->map(fn ($e, $i) => [$i + 1, self::text($e->question), self::text($e->answer)])->all();
    }

    public function columnWidths(): array
    {
        return $this->isPg()
            ? ['A' => 6, 'B' => 70, 'C' => 28, 'D' => 28, 'E' => 28, 'F' => 28, 'G' => 28, 'H' => 8]
            : ['A' => 6, 'B' => 80, 'C' => 80];
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->getStyle($sheet->calculateWorksheetDimension())->getAlignment()
            ->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
        $sheet->freezePane('A2');

        return [1 => ['font' => ['bold' => true]]];
    }

    /** HTML Quill → teks biasa (baris baru dipertahankan, gambar jadi "[gambar]"). */
    public static function text(?string $html): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        $s = preg_replace('/<img\b[^>]*>/i', '[gambar]', $html);
        $s = preg_replace('/<br\s*\/?>/i', "\n", $s);
        $s = preg_replace('/<\/(p|div|li|h[1-6]|tr|blockquote)>/i', "\n", $s);
        $s = preg_replace('/<li\b[^>]*>/i', '- ', $s);
        $s = html_entity_decode(strip_tags($s), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $s = str_replace("\u{00A0}", ' ', $s);
        $s = preg_replace("/[ \t]+\n/", "\n", $s);
        $s = preg_replace("/\n{3,}/", "\n\n", $s);

        return trim($s);
    }
}
