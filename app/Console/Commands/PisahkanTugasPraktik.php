<?php

namespace App\Console\Commands;

use App\Models\ExamSession;
use App\Models\StudentPraktikAttempt;
use App\Models\StudentTask;
use App\Support\UjianPraktik;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Sesi yang diberi Ujian Praktik/Keterampilan SETELAH peserta mengunggah Upload Tugas biasa (mis. LIM sesi #100):
 * unggahan lama itu terbaca sebagai hasil praktik bagian 1 ("Sudah Diunggah"), padahal isinya tugas lain.
 *   php artisan tugas:pisahkan-praktik 100 --dry-run
 * Unggahan bagian 1 yang tidak lewat Mulai praktik (tidak ada student_praktik_attempts bagian 1) dipindah ke
 * StudentTask::BAGIAN_SEBELUM_PRAKTIK: berkas tetap (bisa dibuka asesor/admin, ikut ZIP Hasil Ujian), tidak dinilai,
 * dan peserta mendapat tombol Mulai Ujian Praktik. Unggahan hasil praktik (ada catatan Mulai) tidak disentuh.
 */
class PisahkanTugasPraktik extends Command
{
    protected $signature = 'tugas:pisahkan-praktik
        {sesi : ID sesi yang sudah memakai Ujian Praktik/Keterampilan}
        {--dry-run : Tampilkan rencana tanpa menyimpan}';

    protected $description = 'Pisahkan Upload Tugas lama dari Ujian Praktik/Keterampilan yang baru ditambahkan ke sesi';

    public function handle(): int
    {
        $session = ExamSession::find($this->argument('sesi'));
        if (! $session) {
            $this->error('Sesi tidak ditemukan.');

            return self::FAILURE;
        }
        if (! UjianPraktik::examFor($session->id)) {
            $this->error("Sesi #{$session->id} belum memakai Ujian Praktik/Keterampilan — pilih dulu ujiannya di Edit Sesi.");

            return self::FAILURE;
        }

        $started = StudentPraktikAttempt::where('exam_session_id', $session->id)->where('bagian', 1)->pluck('student_id')->all();
        $already = StudentTask::where('exam_session_id', $session->id)->where('bagian', StudentTask::BAGIAN_SEBELUM_PRAKTIK)
            ->pluck('student_id')->all();
        $tasks = StudentTask::with('student:id,no_participant,name')
            ->where('exam_session_id', $session->id)->where('bagian', 1)
            ->orderBy('uploaded_at')->get();

        $rows = [];
        $move = [];
        foreach ($tasks as $task) {
            $status = match (true) {
                in_array($task->student_id, $started, true) => 'hasil praktik (ada catatan Mulai) — tidak diubah',
                in_array($task->student_id, $already, true) => 'sudah punya tugas sebelum praktik — dilewati',
                default                                    => 'DIPISAHKAN → tombol Mulai praktik muncul',
            };
            if (str_starts_with($status, 'DIPISAHKAN')) {
                $move[] = $task->id;
            }
            $rows[] = [$task->student?->no_participant, $task->student?->name, $task->original_filename, (string) $task->uploaded_at, $status];
        }

        $this->info("Sesi #{$session->id} {$session->title}");
        $this->table(['No. Peserta', 'Nama', 'Berkas', 'Diunggah', 'Tindakan'], $rows ?: [['—', '—', '—', '—', 'tidak ada unggahan']]);
        $this->line(count($move) . ' unggahan dipisahkan sebagai "' . StudentTask::LABEL_SEBELUM_PRAKTIK . '" (berkas tetap, tidak dinilai).');

        if ($this->option('dry-run')) {
            $this->warn('Dry run — tidak ada yang disimpan.');

            return self::SUCCESS;
        }

        DB::transaction(fn () => StudentTask::whereIn('id', $move)->update(['bagian' => StudentTask::BAGIAN_SEBELUM_PRAKTIK]));
        $this->info('Selesai. Peserta itu sekarang melihat kartu Ujian Praktik/Keterampilan dengan tombol Kerjakan di dashboard ujian.');

        return self::SUCCESS;
    }
}
