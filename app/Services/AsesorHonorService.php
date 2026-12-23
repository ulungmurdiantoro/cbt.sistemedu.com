<?php

namespace App\Services;

use App\Http\Controllers\Asesor\DashboardController;
use App\Models\AsesorAssignment;
use App\Models\AsesorHonorPayment;
use App\Models\ExamSession;
use App\Models\User;
use App\Support\NilaiPraktik;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Honor asesor & Pengambil Keputusan (PK): siapa yang belum dibayar.
 *
 * Status bayar melekat pada peserta — asesor di asesor_assignments.honor_payment_id, PK di pk_honor_items — jadi
 * peserta yang ditambahkan setelah dibayar muncul sendiri sebagai belum dibayar. Hanya peserta yang ikut ujian yang dihitung.
 */
class AsesorHonorService
{
    public const ASESOR = 'asesor';
    public const PK     = 'pk';

    /**
     * Baris per peran + orang + sesi + pembayaran (bagian yang belum dibayar = baris sendiri).
     * status: belum | dibayar | belum_ujian (belum ada peserta yang ikut ujian → tidak ada yang dibayar).
     */
    public function rows(): Collection
    {
        $entries = $this->asesorEntries()->concat($this->pkEntries());

        $sessions = ExamSession::with('examPg.classroom', 'examEsai.classroom', 'examPraktik.classroom')
            ->whereIn('id', $entries->pluck('sesi_id')->unique())
            ->get()
            ->keyBy('id');
        $users    = User::whereIn('id', $entries->pluck('user_id')->unique())->pluck('name', 'id');
        $payments = AsesorHonorPayment::with('creator:id,name')
            ->whereIn('id', $entries->pluck('payment_id')->filter()->unique())
            ->get()
            ->keyBy('id');

        $hadir   = $this->hadir($sessions->keys());
        $selesai = [self::ASESOR => $this->dinilai($sessions), self::PK => $this->diverifikasi($sessions->keys())];

        $groups       = $entries->groupBy(fn ($e) => "{$e['peran']}-{$e['user_id']}-{$e['sesi_id']}-" . ($e['payment_id'] ?? 0));
        $paymentLines = $groups->map(fn ($g) => $g->first()['payment_id'])->filter()->countBy();

        return $groups
            ->map(function (Collection $group, string $key) use ($sessions, $users, $payments, $paymentLines, $hadir, $selesai) {
                $first   = $group->first();
                $session = $sessions->get($first['sesi_id']);
                $payment = $payments->get($first['payment_id']);

                // Peserta yang sudah dibayar tetap dihitung apa pun status ujiannya sekarang (mis. diberi ujian ulang).
                $dihitung = $payment ? $group : $group->filter(fn ($e) => $hadir->has("{$e['sesi_id']}-{$e['student_id']}"));
                $exam     = $session->examPg ?? $session->examEsai ?? $session->examPraktik;

                return [
                    'key'            => $key,
                    'status'         => $payment ? 'dibayar' : ($dihitung->isEmpty() ? 'belum_ujian' : 'belum'),
                    'peran'          => $first['peran'],
                    'user_id'        => $first['user_id'],
                    'nama'           => $users->get($first['user_id'], '—'),
                    'sesi_id'        => $session->id,
                    'sesi'           => $session->title,
                    'skema'          => $exam?->classroom?->title,
                    'kode_batch'     => $session->kode_batch,
                    'tanggal'        => $session->start_time ? (string) $session->start_time : null,
                    'jumlah'         => $dihitung->count(),
                    'selesai'        => $dihitung->filter(fn ($e) => $selesai[$e['peran']]($e['sesi_id'], $e['student_id']))->count(),
                    // Sesi lama: penilaian asesor tidak dilacak di CBT → "selesai" hanya berdasarkan jadwal sesi.
                    // Verifikasi PK selalu dicatat, jadi tidak berlaku untuk PK.
                    'sesi_lama'      => $first['peran'] === self::ASESOR && $session->id < DashboardController::PROGRESS_FROM_SESSION_ID,
                    'belum_ujian'    => $group->count() - $dihitung->count(),
                    'student_ids'    => $dihitung->pluck('student_id')->sort()->values()->all(),
                    'payment'        => $payment ? [
                        'id'           => $payment->id,
                        'paid_at'      => $payment->paid_at->format('Y-m-d'),
                        'nominal'      => $payment->nominal,
                        'catatan'      => $payment->catatan,
                        'oleh'         => $payment->creator?->name,
                        'jumlah_baris' => $paymentLines->get($payment->id),
                    ] : null,
                ];
            })
            ->values();
    }

    /** Penugasan asesor. Belum dibayar: hanya peserta terdaftar & aktif; yang sudah dibayar selalu tampil. */
    private function asesorEntries(): Collection
    {
        return DB::table('asesor_assignments as a')
            ->join('students', 'students.id', '=', 'a.student_id')
            ->where(fn ($q) => $q
                ->whereNotNull('a.honor_payment_id')
                ->orWhere(fn ($w) => $w
                    ->where('students.is_active', true)
                    ->whereExists(fn ($e) => $e->from('exam_groups')
                        ->whereColumn('exam_groups.student_id', 'a.student_id')
                        ->whereColumn('exam_groups.exam_session_id', 'a.exam_session_id'))))
            ->orderBy('a.id')
            ->get(['a.user_id', 'a.exam_session_id', 'a.student_id', 'a.honor_payment_id'])
            ->map(fn ($r) => $this->entry(self::ASESOR, $r));
    }

    /**
     * Peserta terdaftar & aktif di sesi yang punya PK. Penerimanya = PK yang mencentang Verifikasi peserta itu;
     * bila belum dicentang, PK yang ditunjuk untuk sesi. Yang sudah dibayar tetap atas nama penerima pembayarannya,
     * walau penunjukan PK diganti atau centangnya dilepas (remidi).
     */
    private function pkEntries(): Collection
    {
        $paid = DB::table('pk_honor_items as i')
            ->join('asesor_honor_payments as p', 'p.id', '=', 'i.honor_payment_id')
            ->orderBy('i.id')
            ->get(['p.user_id', 'i.exam_session_id', 'i.student_id', 'i.honor_payment_id']);

        $unpaid = DB::table('exam_groups as g')
            ->join('students', 'students.id', '=', 'g.student_id')
            ->join('exam_sessions as s', 's.id', '=', 'g.exam_session_id')
            ->leftJoin('participant_results as r', fn ($j) => $j
                ->on('r.exam_session_id', '=', 'g.exam_session_id')->on('r.student_id', '=', 'g.student_id'))
            ->where('students.is_active', true)
            ->whereRaw('COALESCE(r.manager_verified_by, s.pengambil_keputusan_id) IS NOT NULL')
            ->whereNotExists(fn ($e) => $e->from('pk_honor_items as i')
                ->whereColumn('i.exam_session_id', 'g.exam_session_id')
                ->whereColumn('i.student_id', 'g.student_id'))
            ->distinct()   // satu peserta punya beberapa exam_groups (PG + Esai)
            ->selectRaw('COALESCE(r.manager_verified_by, s.pengambil_keputusan_id) AS user_id, g.exam_session_id, g.student_id, NULL AS honor_payment_id')
            ->orderBy('g.exam_session_id')->orderBy('g.student_id')
            ->get();

        return $paid->concat($unpaid)->map(fn ($r) => $this->entry(self::PK, $r));
    }

    private function entry(string $peran, object $r): array
    {
        return [
            'peran'      => $peran,
            'user_id'    => (int) $r->user_id,
            'sesi_id'    => (int) $r->exam_session_id,
            'student_id' => (int) $r->student_id,
            'payment_id' => $r->honor_payment_id ? (int) $r->honor_payment_id : null,
        ];
    }

    /**
     * Catat pembayaran untuk baris yang dipilih — satu pembayaran per orang (honor asesor & PK-nya digabung).
     * $selected = [{peran, user_id, sesi_id, student_ids}] seperti yang dilihat admin; bila sudah berubah
     * (peserta bertambah, asesor/PK diganti, sudah dibayar admin lain) seluruhnya ditolak.
     *
     * @return int jumlah baris yang ditandai dibayar
     */
    public function pay(array $selected, string $paidAt, ?int $nominal, ?string $catatan, int $adminId): int
    {
        $rowKey   = fn ($r) => "{$r['peran']}-{$r['user_id']}-{$r['sesi_id']}";
        $selected = collect($selected)->keyBy($rowKey);

        try {
            return DB::transaction(function () use ($selected, $rowKey, $paidAt, $nominal, $catatan, $adminId) {
                // Tahan perubahan penugasan & pembayaran bersamaan untuk sesi yang dipilih
                AsesorAssignment::whereIn('exam_session_id', $selected->pluck('sesi_id')->unique())->lockForUpdate()->get(['id']);

                $current = $this->rows()->where('status', 'belum')->keyBy($rowKey);
                foreach ($selected as $key => $row) {
                    $ids = collect($row['student_ids'])->map(fn ($id) => (int) $id)->sort()->values()->all();
                    if (($current->get($key)['student_ids'] ?? []) !== $ids) {
                        throw $this->berubah();
                    }
                }

                $byUser = $selected->groupBy('user_id');
                if ($nominal !== null && $byUser->count() > 1) {
                    throw ValidationException::withMessages(['nominal' => 'Nominal hanya bisa diisi untuk satu orang.']);
                }

                foreach ($byUser as $userId => $rows) {
                    $payment = AsesorHonorPayment::create([
                        'user_id'    => $userId,
                        'paid_at'    => $paidAt,
                        'nominal'    => $nominal,
                        'catatan'    => $catatan,
                        'created_by' => $adminId,
                    ]);

                    foreach ($rows as $row) {
                        if ($row['peran'] === self::PK) {
                            foreach ($row['student_ids'] as $studentId) {
                                $payment->pkItems()->create(['exam_session_id' => $row['sesi_id'], 'student_id' => $studentId]);
                            }
                            continue;
                        }
                        AsesorAssignment::where('user_id', $userId)
                            ->where('exam_session_id', $row['sesi_id'])
                            ->whereIn('student_id', $row['student_ids'])
                            ->whereNull('honor_payment_id')
                            ->update(['honor_payment_id' => $payment->id]);
                    }
                }

                return $selected->count();
            });
        } catch (UniqueConstraintViolationException) {
            throw $this->berubah();   // admin lain menandai peserta PK yang sama pada saat bersamaan
        }
    }

    private function berubah(): ValidationException
    {
        return ValidationException::withMessages([
            'rows' => 'Data honor sudah berubah sejak halaman dibuka. Belum ada yang disimpan — periksa lagi daftarnya lalu ulangi.',
        ]);
    }

    /** Batalkan tanda bayar: semua peserta di pembayaran itu kembali belum dibayar. */
    public function cancel(AsesorHonorPayment $payment): void
    {
        DB::transaction(function () use ($payment) {
            $payment->assignments()->update(['honor_payment_id' => null]);
            $payment->pkItems()->delete();
            $payment->delete();
        });
    }

    /** Fungsi (sesi, peserta) → sudah dicentang Verifikasi PK, atau sudah Final (sesi sebelum alur verifikasi PK). */
    private function diverifikasi(Collection $sessionIds): \Closure
    {
        $done = DB::table('participant_results')->whereIn('exam_session_id', $sessionIds)
            ->where(fn ($q) => $q->whereNotNull('manager_verified_at')->orWhere('is_finalized', true))
            ->get(['exam_session_id', 'student_id'])
            ->mapWithKeys(fn ($r) => ["{$r->exam_session_id}-{$r->student_id}" => true]);

        return fn (int $sessionId, int $studentId): bool => $done->has("{$sessionId}-{$studentId}");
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
    private function dinilai(Collection $sessions): \Closure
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
