<?php

namespace App\Console\Commands;

use App\Models\ExamGroup;
use App\Models\ExamSession;
use App\Models\StudentTask;
use App\Support\Darurat\BerkasDarurat;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Jawaban Ujian Praktik/Keterampilan darurat (dikirim lewat email, Des 2026) → unggahan tugas peserta (student_tasks),
 * seolah diunggah di portal ujian: asesor melihat & menilainya di halaman Praktik/Wawancara seperti biasa.
 *   php artisan darurat:impor-praktik /path/praktik.json --dry-run
 *
 * Satu berkas per peserta per bagian (beberapa lampiran digabung dulu menjadi ZIP). Waktu unggah = waktu email masuk.
 * Unggahan yang sudah ada di CBT dilewati kecuali --timpa.
 *
 * JSON: {"tugas": [{"sesi": 102, "peserta": {"no": ...}|{"email": ...}, "bagian": 1, "berkas": "praktik/x.zip",
 *        "nama": "x.zip", "waktu": "Y-m-d H:i:s"}]}
 */
class DaruratImporPraktik extends Command
{
    protected $signature = 'darurat:impor-praktik
        {berkas : Berkas JSON tugas yang sudah dicocokkan ke peserta}
        {--sesi= : Hanya tugas sesi ini}
        {--timpa : Ganti unggahan yang sudah ada di CBT}
        {--dry-run : Tampilkan rencana tanpa menyimpan}';

    protected $description = 'Impor berkas jawaban Ujian Praktik darurat (email) sebagai unggahan tugas peserta';

    public function handle(): int
    {
        try {
            $berkas = new BerkasDarurat($this->argument('berkas'));
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $dry = (bool) $this->option('dry-run');
        $rows = [];
        $gagal = 0;

        foreach ($berkas->data['tugas'] ?? [] as $t) {
            if ($this->option('sesi') && (int) $this->option('sesi') !== (int) ($t['sesi'] ?? 0)) {
                continue;
            }
            try {
                $rows[] = DB::transaction(fn () => $this->impor($berkas, $t, $dry));
            } catch (Throwable $e) {
                $gagal++;
                $rows[] = [$t['sesi'] ?? '?', BerkasDarurat::label($t['peserta'] ?? []), '-', $t['nama'] ?? '-', 'GAGAL: ' . $e->getMessage()];
            }
        }

        $this->table(['Sesi', 'Peserta', 'Nama', 'Berkas', 'Hasil'], $rows);
        $this->line($dry ? 'DRY-RUN: tidak ada yang disimpan.' : 'Selesai.');

        return $gagal ? self::FAILURE : self::SUCCESS;
    }

    private function impor(BerkasDarurat $berkas, array $t, bool $dry): array
    {
        $session = ExamSession::find($t['sesi'] ?? 0) ?? throw new RuntimeException("Sesi #{$t['sesi']} tidak ada.");
        $student = BerkasDarurat::student($t['peserta'] ?? [], $session->id);
        if (! ExamGroup::where('exam_session_id', $session->id)->where('student_id', $student->id)->exists()) {
            throw new RuntimeException("{$student->no_participant} tidak terdaftar di sesi #{$session->id}.");
        }
        $bagian = (int) ($t['bagian'] ?? 1);
        $path = $berkas->file($t['berkas']);
        $nama = $t['nama'] ?? basename($path);
        $baris = fn (string $hasil) => [$session->id, $student->no_participant, Str::limit($student->name, 28), $nama, $hasil];

        $lama = StudentTask::where('student_id', $student->id)->where('exam_session_id', $session->id)
            ->where('bagian', $bagian)->first();
        if ($lama && ! $this->option('timpa')) {
            return $baris("DILEWATI: sudah ada unggahan bagian {$bagian} ({$lama->original_filename})");
        }
        if ($dry) {
            return $baris(($lama ? 'akan MENGGANTI ' . $lama->original_filename : 'akan diimpor') . " (bagian {$bagian})");
        }

        $task = StudentTask::storeUpload($student->id, $session->id, new UploadedFile($path, $nama, null, null, true), $bagian);
        $task->update(['uploaded_at' => Carbon::parse($t['waktu'] ?? now())]);

        return $baris("DIIMPOR (bagian {$bagian})");
    }
}
