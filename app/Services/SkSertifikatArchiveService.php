<?php

namespace App\Services;

use App\Models\ExamSession;
use App\Models\ParticipantResult;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * ZIP berisi SK & Sertifikat seluruh peserta satu sesi (menu Rekap Hasil → Laporan Nilai).
 * Hanya membaca: PDF dibuat lewat DocumentGeneratorService::skPdf()/sertifikatPdf() yang sama dengan unduhan per
 * peserta (dokumen yang sudah dikirim memakai cache permanennya, belum dikirim = pratinjau bertanggal hari ini).
 *   SK          → peserta final yang memegang nomor SK (sama dengan admin.results.download-sk)
 *   Sertifikat  → peserta final LULUS (sama dengan admin.results.download-sertifikat)
 * $withKan null = varian yang dikirim ke peserta (participant_results.with_kan), true/false = paksa dengan/tanpa KAN.
 */
class SkSertifikatArchiveService
{
    public function __construct(private DocumentGeneratorService $generator)
    {
    }

    /** Peserta yang punya SK dan/atau Sertifikat di sesi ini, urut No. Peserta. */
    public function results(ExamSession $session)
    {
        return ParticipantResult::with('student')
            ->where('exam_session_id', $session->id)
            ->where('is_finalized', true)
            ->enrolled()
            ->where(fn ($q) => $q->whereNotNull('sk_number')->orWhere('keputusan', 'LULUS'))
            ->get()
            ->sortBy(fn (ParticipantResult $r) => $r->student?->no_participant)
            ->values();
    }

    /** Membuat ZIP di storage/app/tmp dan mengembalikan path-nya (hapus setelah dikirim). */
    public function build(ExamSession $session, ?bool $withKan = null): string
    {
        $results = $this->results($session);
        abort_if($results->isEmpty(), 404, 'Belum ada peserta LULUS yang difinalisasi di sesi ini.');

        $tmpDir = storage_path('app/tmp');
        File::ensureDirectoryExists($tmpDir);
        $token   = Str::random(12);
        $zipPath = "{$tmpDir}/sk_sertifikat_{$token}.zip";
        // PDF ditulis ke file dulu (addFile dibaca saat close) supaya memori tidak menahan semua PDF sekaligus
        $pdfDir = "{$tmpDir}/sk_sertifikat_{$token}";
        File::ensureDirectoryExists($pdfDir);

        $zip = new \ZipArchive();
        $zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);

        try {
            foreach ($results as $i => $result) {
                $kan  = $withKan ?? (bool) $result->with_kan;
                $name = ExamResultsArchiveService::safeName("{$result->student?->no_participant} - {$result->student?->name}");

                if ($result->sk_number) {
                    $this->add($zip, "{$pdfDir}/sk_{$i}.pdf", "SK/SK {$name}.pdf", $this->generator->skPdf($result, $kan));
                }
                if ($result->keputusan === 'LULUS') {
                    $this->add($zip, "{$pdfDir}/sertifikat_{$i}.pdf", "Sertifikat/Sertifikat {$name}.pdf", $this->generator->sertifikatPdf($result, $kan));
                }
            }
            $zip->close();
        } catch (\Throwable $e) {
            @unlink($zipPath);
            throw $e;
        } finally {
            File::deleteDirectory($pdfDir);
        }

        return $zipPath;
    }

    public static function fileName(ExamSession $session, ?bool $withKan = null): string
    {
        $suffix = match ($withKan) { true => ' (dengan KAN)', false => ' (tanpa KAN)', null => '' };

        return 'SK & Sertifikat - ' . ExamResultsArchiveService::safeName($session->title) . $suffix . '.zip';
    }

    private function add(\ZipArchive $zip, string $file, string $entry, string $pdf): void
    {
        file_put_contents($file, $pdf);
        // PDF sudah terkompresi — simpan apa adanya
        $zip->addFile($file, $entry);
        $zip->setCompressionName($entry, \ZipArchive::CM_STORE);
    }
}
