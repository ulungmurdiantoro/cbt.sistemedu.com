<?php

namespace App\Services;

use App\Models\Answer;
use App\Models\AnswerEssay;
use App\Models\ExamSession;
use App\Models\Grade;
use App\Models\InterviewAssessment;
use App\Models\ParticipantResult;
use App\Models\PraktikScore;
use App\Models\Student;
use App\Models\StudentPraktikAttempt;
use App\Models\StudentTask;
use App\Support\AnswerFile;
use App\Support\UjianPraktik;
use Illuminate\Support\Facades\DB;

/**
 * Remidi (kesempatan ke-2) peserta TIDAK LULUS. Hanya komponen yang dipilih yang diulang —
 * nilai komponen lain dipertahankan dan dihitung ulang bersama hasil remidi (ResultCalculatorService).
 *
 * Komponen: pg, esai (jawaban + grade dihapus → peserta mengerjakan ulang di portal ujian),
 * wawancara (penilaian dihapus → asesor menilai ulang), praktik_N (Mulai, unggahan + berkas, nilai
 * bagian N dihapus → peserta mengerjakan ulang). Admin memilih per peserta di Rekap Hasil; tombol
 * "Ikut Remidi" di portal peserta memakai KOMPONEN_BAWAAN.
 */
class RemidiService
{
    /** Komponen bila tidak dipilih (tombol "Ikut Remidi" portal peserta): ujian tulis. */
    public const KOMPONEN_BAWAAN = ['pg', 'esai'];

    /** Komponen yang ada di sesi: [kunci => label], urut seperti tabel nilai. */
    public static function komponenTersedia(ExamSession $session): array
    {
        $komponen = [];
        if ($session->exam_id_pg) {
            $komponen['pg'] = 'Pilihan Ganda';
        }
        if ($session->exam_id_esai) {
            $komponen['esai'] = 'Esai';
        }
        if ($session->has_wawancara) {
            $komponen['wawancara'] = 'Wawancara';
        }
        $parts = UjianPraktik::parts($session->id);
        foreach ($parts as $bagian => $exam) {
            $komponen["praktik_{$bagian}"] = count($parts) > 1
                ? "Praktik/Keterampilan bagian {$bagian}"
                : 'Praktik/Keterampilan';
        }

        return $komponen;
    }

    /**
     * Mulai remidi untuk komponen $komponen (null = KOMPONEN_BAWAAN yang ada di sesi).
     * Nilai sebelum remidi disimpan di remidi_nilai_awal.
     */
    public function startRemidi(ExamSession $session, Student $student, ?array $komponen = null, ?int $byUserId = null): ParticipantResult
    {
        $tersedia = self::komponenTersedia($session);
        $komponen = $komponen === null
            ? array_values(array_intersect(self::KOMPONEN_BAWAAN, array_keys($tersedia)))
            // urutkan sesuai tabel nilai & buang duplikat
            : array_values(array_intersect(array_keys($tersedia), $komponen));

        abort_if($komponen === [], 422, 'Pilih minimal satu ujian yang diremidi.');

        $berkas = [];
        $result = DB::transaction(function () use ($session, $student, $komponen, $byUserId, &$berkas) {
            $result = ParticipantResult::where('exam_session_id', $session->id)
                ->where('student_id', $student->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_if($result->attempt >= 2, 422, 'Kesempatan remidi sudah digunakan.');
            abort_if($result->keputusan !== 'TIDAK_LULUS', 422, 'Hanya peserta tidak lulus yang dapat remidi.');

            $where = ['exam_session_id' => $session->id, 'student_id' => $student->id];
            $reset = [];

            if (in_array('pg', $komponen, true)) {
                Answer::where($where)->where('exam_id', $session->exam_id_pg)->delete();
                Grade::where($where)->where('exam_id', $session->exam_id_pg)->delete();
                $reset['nilai_pg'] = null;
            }

            if (in_array('esai', $komponen, true)) {
                AnswerEssay::where($where)->where('exam_id', $session->exam_id_esai)->delete();
                Grade::where($where)->where('exam_id', $session->exam_id_esai)->delete();
                $reset['nilai_esai'] = null;
            }

            if (in_array('wawancara', $komponen, true)) {
                InterviewAssessment::where($where)->delete();
                $reset['nilai_wawancara'] = null;
            }

            foreach ($komponen as $k) {
                if (! str_starts_with($k, 'praktik_')) {
                    continue;
                }
                $bagian = ['bagian' => (int) substr($k, 8)] + $where;
                $berkas = array_merge($berkas, StudentTask::where($bagian)->pluck('file_path')->filter()->all());
                StudentPraktikAttempt::where($bagian)->delete();
                StudentTask::where($bagian)->delete();
                PraktikScore::where($bagian)->delete();
                $reset['nilai_praktik'] = null;
            }

            // SP hasil pertama yang SUDAH TERKIRIM = dokumen resmi yang sudah terbit → SP remidi diberi nomor baru
            // saat finalisasi ulang (nomor lama dicatat di remidi_nilai_awal, numbering:audit menghitungnya).
            // SP yang belum terkirim & nomor SK dipakai lagi supaya tidak hangus.
            $spTerkirim = $result->sp_number && $result->sp_distributed_at;
            if ($spTerkirim) {
                $reset['sp_number'] = null;
            }

            // Verifikasi Pengambil Keputusan & Manager Sertifikasi serta status kirim SP direset — hasil
            // remidi harus diverifikasi ulang dan SP-nya dikirim ulang.
            $result->update($reset + [
                'remidi_komponen'   => $komponen,
                'remidi_nilai_awal' => [
                    'pg'        => $result->nilai_pg,
                    'esai'      => $result->nilai_esai,
                    'wawancara' => $result->nilai_wawancara,
                    'praktik'   => $result->nilai_praktik,
                    'akhir'     => $result->nilai_akhir,
                    'keputusan' => $result->keputusan,
                ] + ($spTerkirim ? [
                    'sp_number'         => $result->sp_number,
                    'sp_distributed_at' => $result->sp_distributed_at?->toDateTimeString(),
                ] : []),
                'remidi_started_at' => now(),
                'remidi_started_by' => $byUserId,
                'nilai_akhir'       => null,
                'keputusan'         => null,
                'is_finalized'      => false,
                'finalized_at'      => null,
                'manager_verified_at'      => null,
                'manager_verified_by'      => null,
                'cert_manager_verified_at' => null,
                'cert_manager_verified_by' => null,
                'sertifikat_number' => null,
                'distributed_at'    => null,
                'sp_distributed_at' => null,
                'attempt'           => 2,
            ]);

            return $result;
        });

        // Berkas unggahan praktik dihapus setelah transaksi berhasil (sama dengan ujian:beri-ulang --ujian=praktik)
        foreach ($berkas as $path) {
            AnswerFile::delete($path);
        }

        return $result;
    }

    /** Label komponen remidi yang tersimpan, mis. ['Esai', 'Wawancara']. */
    public static function labels(ExamSession $session, ?array $komponen): array
    {
        $tersedia = self::komponenTersedia($session);

        return array_values(array_map(fn ($k) => $tersedia[$k] ?? $k, $komponen ?? []));
    }
}
