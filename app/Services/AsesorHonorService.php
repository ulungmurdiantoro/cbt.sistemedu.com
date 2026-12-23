<?php

namespace App\Services;

use App\Http\Controllers\Asesor\DashboardController;
use App\Models\AsesorAssignment;
use App\Models\AsesorHonorPayment;
use App\Models\ExamSession;
use App\Support\NilaiPraktik;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Honor asesor: siapa yang belum dibayar, dihitung dari penugasan (asesor_assignments).
 *
 * Status bayar melekat pada peserta (honor_payment_id), jadi peserta yang ditambahkan setelah asesor
 * dibayar muncul sendiri sebagai belum dibayar. Hanya peserta yang ikut ujian yang dihitung.
 */
class AsesorHonorService
{
    /**
     * Baris per asesor + sesi + pembayaran (bagian yang belum dibayar = baris sendiri).
     * status: belum | dibayar | belum_ujian (belum ada peserta yang ikut ujian → tidak ada yang dibayar).
     */
    public function rows(): Collection
    {
        $assignments = AsesorAssignment::with('asesor:id,name')
            ->join('students', 'students.id', '=', 'asesor_assignments.student_id')
            // Yang belum dibayar: hanya peserta yang masih terdaftar di sesi & akunnya aktif.
            // Yang sudah dibayar selalu tampil — catatan pembayaran tidak boleh hilang dari daftar.
            ->where(fn ($q) => $q
                ->whereNotNull('asesor_assignments.honor_payment_id')
                ->orWhere(fn ($w) => $w
                    ->where('students.is_active', true)
                    ->whereExists(fn ($e) => $e->from('exam_groups')
                        ->whereColumn('exam_groups.student_id', 'asesor_assignments.student_id')
                        ->whereColumn('exam_groups.exam_session_id', 'asesor_assignments.exam_session_id'))))
            ->orderBy('asesor_assignments.id')
            ->get('asesor_assignments.*');

        $sessions = ExamSession::with('examPg.classroom', 'examEsai.classroom', 'examPraktik.classroom')
            ->whereIn('id', $assignments->pluck('exam_session_id')->unique())
            ->get()
            ->keyBy('id');

        $payments = AsesorHonorPayment::with('creator:id,name')
            ->whereIn('id', $assignments->pluck('honor_payment_id')->filter()->unique())
            ->get()
            ->keyBy('id');
        $paymentSessions = $assignments->whereNotNull('honor_payment_id')
            ->groupBy('honor_payment_id')
            ->map(fn ($g) => $g->pluck('exam_session_id')->unique()->count());

        $hadir   = $this->hadir($sessions->keys());
        $selesai = $this->selesai($sessions);

        return $assignments
            ->groupBy(fn ($a) => "{$a->user_id}-{$a->exam_session_id}-" . ($a->honor_payment_id ?? 0))
            ->map(function (Collection $group, string $key) use ($sessions, $payments, $paymentSessions, $hadir, $selesai) {
                $first   = $group->first();
                $session = $sessions->get($first->exam_session_id);
                $payment = $payments->get($first->honor_payment_id);
                $id      = fn ($a) => "{$a->exam_session_id}-{$a->student_id}";

                // Peserta yang sudah dibayar tetap dihitung apa pun status ujiannya sekarang (mis. diberi ujian ulang).
                $dihitung = $payment ? $group : $group->filter(fn ($a) => $hadir->has($id($a)));
                $exam     = $session->examPg ?? $session->examEsai ?? $session->examPraktik;

                return [
                    'key'            => $key,
                    'status'         => $payment ? 'dibayar' : ($dihitung->isEmpty() ? 'belum_ujian' : 'belum'),
                    'asesor_id'      => $first->user_id,
                    'asesor'         => $first->asesor?->name ?? '—',
                    'sesi_id'        => $session->id,
                    'sesi'           => $session->title,
                    'skema'          => $exam?->classroom?->title,
                    'kode_batch'     => $session->kode_batch,
                    'tanggal'        => $session->start_time ? (string) $session->start_time : null,
                    'jumlah'         => $dihitung->count(),
                    'selesai'        => $dihitung->filter(fn ($a) => $selesai($a->exam_session_id, $a->student_id))->count(),
                    // Sesi lama: penilaiannya tidak dilacak di CBT → "selesai" hanya berdasarkan jadwal sesi
                    'sesi_lama'      => $session->id < DashboardController::PROGRESS_FROM_SESSION_ID,
                    'belum_ujian'    => $group->count() - $dihitung->count(),
                    'assignment_ids' => $dihitung->pluck('id')->values()->all(),
                    'payment'        => $payment ? [
                        'id'          => $payment->id,
                        'paid_at'     => $payment->paid_at->format('Y-m-d'),
                        'nominal'     => $payment->nominal,
                        'catatan'     => $payment->catatan,
                        'oleh'        => $payment->creator?->name,
                        'jumlah_sesi' => $paymentSessions->get($payment->id),
                    ] : null,
                ];
            })
            ->values();
    }

    /**
     * Catat pembayaran untuk baris yang dipilih — satu pembayaran per asesor.
     * $selected = [{asesor_id, sesi_id, assignment_ids}] seperti yang dilihat admin; bila sudah berubah
     * (peserta bertambah, asesor diganti, sudah dibayar admin lain) seluruhnya ditolak.
     *
     * @return int jumlah peserta yang ditandai dibayar
     */
    public function pay(array $selected, string $paidAt, ?int $nominal, ?string $catatan, int $adminId): int
    {
        return DB::transaction(function () use ($selected, $paidAt, $nominal, $catatan, $adminId) {
            $ids = collect($selected)->flatMap(fn ($r) => $r['assignment_ids'])->map(fn ($id) => (int) $id);
            AsesorAssignment::whereIn('id', $ids)->lockForUpdate()->get(['id']);

            $current = $this->rows()->where('status', 'belum')->keyBy(fn ($r) => "{$r['asesor_id']}-{$r['sesi_id']}");
            foreach ($selected as $row) {
                $now = $current->get("{$row['asesor_id']}-{$row['sesi_id']}")['assignment_ids'] ?? [];
                if (collect($now)->sort()->values()->all() !== collect($row['assignment_ids'])->map(fn ($id) => (int) $id)->sort()->values()->all()) {
                    throw ValidationException::withMessages([
                        'rows' => 'Data honor sudah berubah sejak halaman dibuka. Belum ada yang disimpan — periksa lagi daftarnya lalu ulangi.',
                    ]);
                }
            }

            $byAsesor = collect($selected)->groupBy('asesor_id');
            if ($nominal !== null && $byAsesor->count() > 1) {
                throw ValidationException::withMessages(['nominal' => 'Nominal hanya bisa diisi untuk satu asesor.']);
            }

            foreach ($byAsesor as $asesorId => $rows) {
                $payment = AsesorHonorPayment::create([
                    'user_id'    => $asesorId,
                    'paid_at'    => $paidAt,
                    'nominal'    => $nominal,
                    'catatan'    => $catatan,
                    'created_by' => $adminId,
                ]);
                AsesorAssignment::whereIn('id', $rows->flatMap(fn ($r) => $r['assignment_ids']))
                    ->update(['honor_payment_id' => $payment->id]);
            }

            return $ids->unique()->count();
        });
    }

    /** Batalkan tanda bayar: semua peserta di pembayaran itu kembali belum dibayar. */
    public function cancel(AsesorHonorPayment $payment): void
    {
        DB::transaction(function () use ($payment) {
            $payment->assignments()->update(['honor_payment_id' => null]);
            $payment->delete();
        });
    }

    /** "sesi-peserta" yang ikut ujian: mulai PG/Esai/praktik, sudah dinilai wawancara/praktik, atau sedang remidi. */
    private function hadir(Collection $sessionIds): Collection
    {
        $q = fn (string $table) => DB::table($table)->whereIn('exam_session_id', $sessionIds)->select('exam_session_id', 'student_id');

        return $q('grades')->whereNotNull('start_time')->get()
            ->concat($q('student_praktik_attempts')->get())
            ->concat($q('interview_assessments')->whereNotNull('total_nilai')->get())
            ->concat($q('praktik_scores')->whereNotNull('score')->get())
            ->concat($q('participant_results')->where('attempt', '>', 1)->get())
            ->mapWithKeys(fn ($r) => ["{$r->exam_session_id}-{$r->student_id}" => true]);
    }

    /**
     * Fungsi (sesi, peserta) → semua tugas asesor untuk peserta itu tuntas. Aturannya sama dengan progres di
     * Asesor\DashboardController::progress(), tetapi per peserta. Sesi sebelum PROGRESS_FROM_SESSION_ID memakai jam
     * selesai sesi (sama dengan dashboard asesor): nilai esai/wawancaranya dulu tidak selalu dicatat di CBT.
     */
    private function selesai(Collection $sessions): \Closure
    {
        $ids  = $sessions->keys();
        $keys = fn ($rows) => $rows->mapWithKeys(fn ($r) => ["{$r->exam_session_id}-{$r->student_id}" => true]);

        $belumTtd = $keys(DB::table('assessment_applications')
            ->whereIn('exam_session_id', $ids)
            ->whereNotNull('student_id')->whereNull('asesor_verified_at')
            ->get(['exam_session_id', 'student_id']));

        $esaiBelum = $keys(DB::table('answer_essays')
            ->join('exam_sessions', fn ($j) => $j->on('exam_sessions.id', '=', 'answer_essays.exam_session_id')
                ->on('exam_sessions.exam_id_esai', '=', 'answer_essays.exam_id'))
            ->whereIn('answer_essays.exam_session_id', $ids)->whereNull('answer_essays.score')
            ->distinct()->get(['answer_essays.exam_session_id', 'answer_essays.student_id']));

        $wawancara = $keys(DB::table('interview_assessments')
            ->whereIn('exam_session_id', $ids)->whereNotNull('total_nilai')
            ->get(['exam_session_id', 'student_id']));

        $bagian = $sessions->filter(fn ($s) => $s->exam_id_praktik)
            ->map(fn ($s) => array_keys(NilaiPraktik::weights($s)));
        $praktik = DB::table('praktik_scores')->whereIn('exam_session_id', $ids)->whereNotNull('score')
            ->get(['exam_session_id', 'student_id', 'bagian'])
            ->groupBy(fn ($r) => "{$r->exam_session_id}-{$r->student_id}")
            ->map(fn ($g) => $g->pluck('bagian')->map(fn ($b) => (int) $b)->all());

        return function (int $sessionId, int $studentId) use ($sessions, $belumTtd, $esaiBelum, $wawancara, $bagian, $praktik): bool {
            $key     = "{$sessionId}-{$studentId}";
            $session = $sessions->get($sessionId);

            if ($sessionId < DashboardController::PROGRESS_FROM_SESSION_ID) {
                return ! $session->end_time || now()->gte($session->end_time);
            }

            return ! $belumTtd->has($key)
                && ! $esaiBelum->has($key)
                && (! $session->has_wawancara || $wawancara->has($key))
                && array_diff($bagian->get($sessionId, []), $praktik->get($key, [])) === [];
        };
    }
}
