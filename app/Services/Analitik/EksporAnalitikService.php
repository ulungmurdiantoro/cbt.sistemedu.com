<?php

namespace App\Services\Analitik;

use App\Models\Exam;
use App\Models\ExamSession;
use App\Models\GradingScheme;
use App\Models\ParticipantResult;
use App\Services\AdminDashboardService;
use App\Support\Analitik\MinHash;
use App\Support\InitialAssessmentRubric;
use App\Support\TukChecklist;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Ekspor CSV untuk gudang analitik (repo terpisah analitik-edukia, Superset) — `php artisan analitik:ekspor`.
 *
 * Prinsip:
 * - **Daftar kolom diizinkan (whitelist)**, tidak pernah SELECT *. Tidak diekspor: NIK, email, HP, alamat, tanggal lahir
 *   (hanya kelompok usia), path tanda tangan/dokumen, password/2FA, teks catatan bebas, teks jawaban esai
 *   (diganti sidik MinHash). Nama peserta hanya dengan --dengan-nama.
 * - **Aturan bisnis diambil dari aplikasi**, bukan ditulis ulang di SQL gudang: peserta terdaftar
 *   (ParticipantResult::enrolled), dokumen tuntas (documentsSent), komposisi nilai per sesi (GradingScheme::forSession),
 *   tipe ujian lama, kode skema lama (FSI → FMO, ISL → LQO). Angka di Superset jadi sama dengan angka di aplikasi.
 * - Waktu yang ditulis aplikasi dikonversi dari APP_TIMEZONE ke config('analitik.zona_waktu'); jam sesi tidak (sudah lokal).
 *
 * Ini kontrak dengan pengolah di repo terpisah analitik-edukia (analitik_edukia/kontrak.py), yang membaca daftar
 * kolom dari manifest.json. Menambah kolom/file aman. Mengganti nama/menghapus kolom atau mengubah artinya →
 * naikkan VERSI_FORMAT dan perbarui kontrak.py. Daftar kolom dikunci test AnalitikEksporTest::KOLOM.
 */
class EksporAnalitikService
{
    public const VERSI_FORMAT = 1;

    /** Kode kelas lama di database => kode resmi (sama dengan competency-units:sync & paket-soal:pasang). */
    private const KODE_LAMA = ['FSI' => 'FMO', 'ISL' => 'LQO'];

    private string $folder;

    private string $zonaSumber;

    private string $zonaTujuan;

    private Carbon $sekarang;

    /** @var array<string, int> */
    private array $jumlah = [];

    /** @var array<string, list<string>> kolom per file, ikut ditulis di manifest */
    private array $kolom = [];

    /** @var list<string> */
    private array $tmp = [];

    /** @return array<string, int> jumlah baris per file */
    public function ekspor(string $folder, bool $denganNama = false): array
    {
        $this->folder     = rtrim($folder, '/\\');
        $this->zonaSumber = config('app.timezone') ?: 'UTC';
        $this->zonaTujuan = config('analitik.zona_waktu') ?: 'Asia/Jakarta';
        $this->sekarang   = now($this->zonaTujuan);
        $this->jumlah     = [];
        $this->kolom      = [];
        $this->tmp        = [];

        if (!is_dir($this->folder) && !mkdir($this->folder, 0750, true) && !is_dir($this->folder)) {
            throw new RuntimeException("Folder ekspor tidak bisa dibuat: {$this->folder}");
        }

        try {
            $this->skema();
            $sesiPeserta = $this->pesertaSesi();
            $this->sesi($sesiPeserta);
            $this->ujian();
            $this->soalPg();
            $this->jawabanPg();
            $this->nilaiUjian();
            $this->soalEsai();
            $this->jawabanEsai();
            $this->wawancara();
            $this->praktik();
            $this->praktikPercobaan();
            $this->penugasanAsesor();
            $this->peserta($denganNama);
            $this->hasil($sesiPeserta);
            $this->permohonan();
            $this->penilaianAwal();
            $this->tuk();
            $this->kerjakanUlang();
            $this->staf();
        } catch (Throwable $e) {
            foreach ($this->tmp as $f) {
                @unlink($f);
            }
            throw $e;
        }

        // Semua file baru dipindahkan setelah semuanya selesai ditulis; manifest paling akhir = tanda ekspor lengkap.
        @unlink($this->folder . '/manifest.json');
        foreach ($this->tmp as $f) {
            rename($f, substr($f, 0, -4));
        }

        file_put_contents($this->folder . '/manifest.json', json_encode([
            'versi_format'  => self::VERSI_FORMAT,
            'minhash_versi' => MinHash::VERSI,
            'dibuat_pada'   => $this->sekarang->format('Y-m-d H:i:s'),
            'zona_waktu'    => $this->zonaTujuan,
            'dengan_nama'   => $denganNama,
            'sesi_dilacak_dari' => AdminDashboardService::TRACK_FROM_SESSION_ID,
            'tabel'         => $this->jumlah,
            'kolom'         => $this->kolom,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        return $this->jumlah;
    }

    // ── Dimensi ───────────────────────────────────────────────────────────────

    private function skema(): void
    {
        $this->tulis('skema', ['skema_id', 'kode', 'kode_skema', 'judul'],
            DB::table('classrooms')->orderBy('id')->get()->map(fn ($c) => [
                'skema_id'   => $c->id,
                'kode'       => self::KODE_LAMA[$c->classrooms_code] ?? $c->classrooms_code,
                'kode_skema' => $c->kode_skema,
                'judul'      => $c->title,
            ]));
    }

    /**
     * Peserta terdaftar per sesi = exam_groups dengan akun aktif (sama dengan ExamSession::withActiveStudentsCount
     * dan baris Rekap Hasil). @return array<int, array<int, true>> [sesi => [peserta => true]]
     */
    private function pesertaSesi(): array
    {
        $baris = DB::table('exam_groups')
            ->join('students', 'students.id', '=', 'exam_groups.student_id')
            ->where('students.is_active', true)
            ->select('exam_groups.exam_session_id', 'exam_groups.student_id')
            ->distinct()
            ->orderBy('exam_groups.exam_session_id')->orderBy('exam_groups.student_id')
            ->get();

        $peta = [];
        foreach ($baris as $b) {
            $peta[$b->exam_session_id][$b->student_id] = true;
        }

        $this->tulis('peserta_sesi', ['sesi_id', 'peserta_id'],
            $baris->map(fn ($b) => ['sesi_id' => $b->exam_session_id, 'peserta_id' => $b->student_id]));

        return $peta;
    }

    private function sesi(array $sesiPeserta): void
    {
        $sesi = ExamSession::with(['examPg', 'examEsai', 'examPraktik'])->orderBy('id')->get();

        $this->tulis('sesi', [
            'sesi_id', 'judul', 'skema_id', 'kode_batch', 'mulai', 'selesai', 'ada_wawancara', 'verifikasi_tuk',
            'ujian_pg_id', 'ujian_esai_id', 'ujian_praktik_id', 'ujian_praktik2_id', 'pengambil_keputusan_id',
            'jumlah_peserta', 'dilacak', 'remidi', 'bobot_tulis', 'proporsi_pg', 'bobot_wawancara',
            'bobot_praktik_1', 'bobot_praktik_2', 'nilai_lulus', 'komposisi_beku',
        ], $sesi->map(function (ExamSession $s) use ($sesiPeserta) {
            $k = GradingScheme::forSession($s);

            return [
                'sesi_id'                => $s->id,
                'judul'                  => $s->title,
                'skema_id'               => $s->referenceExam?->classroom_id,
                'kode_batch'             => $s->kode_batch,
                'mulai'                  => $this->jamLokal($s->getRawOriginal('start_time')),
                'selesai'                => $this->jamLokal($s->getRawOriginal('end_time')),
                'ada_wawancara'          => (int) (bool) $s->has_wawancara,
                'verifikasi_tuk'         => (int) (bool) $s->verifikasi_tuk,
                'ujian_pg_id'            => $s->exam_id_pg,
                'ujian_esai_id'          => $s->exam_id_esai,
                'ujian_praktik_id'       => $s->exam_id_praktik,
                'ujian_praktik2_id'      => $s->exam_id_praktik_2,
                'pengambil_keputusan_id' => $s->pengambil_keputusan_id,
                'jumlah_peserta'         => count($sesiPeserta[$s->id] ?? []),
                'dilacak'                => (int) ($s->id >= AdminDashboardService::TRACK_FROM_SESSION_ID),
                'remidi'                 => (int) ($s->remidi_start_at !== null),
                'bobot_tulis'            => $k?->bobot_ujian_tulis,
                'proporsi_pg'            => $k?->proporsi_pg,
                'bobot_wawancara'        => $k?->bobot_wawancara,
                'bobot_praktik_1'        => $k?->bobot_praktik_1,
                'bobot_praktik_2'        => $k?->bobot_praktik_2,
                'nilai_lulus'            => $k?->nilai_kelulusan,
                'komposisi_beku'         => (int) (bool) ($k?->frozen ?? false),
            ];
        }));
    }

    private function ujian(): void
    {
        $this->tulis('ujian', ['ujian_id', 'kode', 'judul', 'tipe', 'skema_id', 'durasi_menit', 'versi_paket', 'acak_soal', 'acak_opsi'],
            DB::table('exams')->orderBy('id')->get()->map(fn ($e) => [
                'ujian_id'     => $e->id,
                'kode'         => $e->exams_code,
                'judul'        => $e->title,
                'tipe'         => $e->type === Exam::TYPE_PRAKTIK_LAMA ? Exam::TYPE_PRAKTIK : $e->type,
                'skema_id'     => $e->classroom_id,
                'durasi_menit' => $e->duration,
                // Paket hasil paket-soal:pasang: exms-{versi}-{skema}-{jenis}; selain itu soal lama (import Excel/manual).
                'versi_paket'  => preg_match('/^exms-(v[0-9.]+)-/i', (string) $e->exams_code, $m) ? strtolower($m[1]) : 'lama',
                'acak_soal'    => (int) ($e->random_question === 'Y'),
                'acak_opsi'    => (int) ($e->random_answer === 'Y'),
            ]));
    }

    // ── Pilihan Ganda ─────────────────────────────────────────────────────────

    private function soalPg(): void
    {
        $nomor = [];
        $this->tulis('soal_pg', ['soal_id', 'ujian_id', 'nomor', 'jumlah_opsi', 'kunci', 'cuplikan'],
            DB::table('questions')->orderBy('exam_id')->orderBy('id')->get()->map(function ($q) use (&$nomor) {
                $opsi = 2 + count(array_filter([$q->option_3, $q->option_4, $q->option_5], fn ($o) => !empty($o)));

                return [
                    'soal_id'     => $q->id,
                    'ujian_id'    => $q->exam_id,
                    'nomor'       => $nomor[$q->exam_id] = ($nomor[$q->exam_id] ?? 0) + 1,
                    'jumlah_opsi' => $opsi,
                    'kunci'       => $q->answer,
                    'cuplikan'    => $this->cuplikan($q->question),
                ];
            }));
    }

    /** Satu baris per soal yang dibagikan ke peserta (dibuat saat mulai ujian). pilihan 0 = tidak dijawab. */
    private function jawabanPg(): void
    {
        $this->tulis('jawaban_pg', ['sesi_id', 'ujian_id', 'soal_id', 'peserta_id', 'pilihan', 'benar', 'ragu'],
            DB::table('answers')->select('exam_session_id', 'exam_id', 'question_id', 'student_id', 'answer', 'is_correct', 'ragu')
                ->orderBy('id')->lazy(5000)->map(fn ($a) => [
                    'sesi_id'    => $a->exam_session_id,
                    'ujian_id'   => $a->exam_id,
                    'soal_id'    => $a->question_id,
                    'peserta_id' => $a->student_id,
                    'pilihan'    => (int) $a->answer,
                    'benar'      => (int) ($a->is_correct === 'Y'),
                    'ragu'       => (int) (bool) $a->ragu,
                ]));
    }

    /** grades: satu baris per peserta per ujian PG/Esai (dibuat saat pendaftaran; mulai kosong = belum mengerjakan). */
    private function nilaiUjian(): void
    {
        $this->tulis('nilai_ujian', ['sesi_id', 'ujian_id', 'peserta_id', 'mulai', 'selesai', 'nilai', 'jumlah_benar'],
            DB::table('grades')->orderBy('id')->lazy(2000)->map(fn ($g) => [
                'sesi_id'      => $g->exam_session_id,
                'ujian_id'     => $g->exam_id,
                'peserta_id'   => $g->student_id,
                'mulai'        => $this->waktu($g->start_time),
                'selesai'      => $this->waktu($g->end_time),
                'nilai'        => $g->grade,
                'jumlah_benar' => $g->total_correct,
            ]));
    }

    // ── Esai ──────────────────────────────────────────────────────────────────

    /** Urutan resmi soal esai = id naik (Exam::essays()). Kunci hanya sebagai sidik, tidak sebagai teks. */
    private function soalEsai(): void
    {
        $nomor = [];
        $this->tulis('soal_esai', ['soal_id', 'ujian_id', 'nomor', 'ada_rubrik', 'cuplikan', 'kunci_jumlah_kata', 'kunci_sidik'],
            DB::table('essays')->orderBy('exam_id')->orderBy('id')->get()->map(function ($e) use (&$nomor) {
                $kunci = trim((string) $e->answer) === '-' ? null : $e->answer;

                return [
                    'soal_id'           => $e->id,
                    'ujian_id'          => $e->exam_id,
                    'nomor'             => $nomor[$e->exam_id] = ($nomor[$e->exam_id] ?? 0) + 1,
                    'ada_rubrik'        => (int) !empty($e->rubrik),
                    'cuplikan'          => $this->cuplikan($e->question),
                    'kunci_jumlah_kata' => count(MinHash::kata($kunci)),
                    'kunci_sidik'       => MinHash::sidik($kunci),
                ];
            }));
    }

    private function jawabanEsai(): void
    {
        $this->tulis('jawaban_esai', ['sesi_id', 'ujian_id', 'soal_id', 'peserta_id', 'skor', 'asesor_id', 'dinilai_pada', 'jumlah_kata', 'sidik', 'ragu'],
            DB::table('answer_essays')
                ->select('exam_session_id', 'exam_id', 'essay_id', 'student_id', 'score', 'assessed_by', 'assessed_at', 'answer', 'ragu')
                ->orderBy('id')->lazy(500)->map(fn ($a) => [
                    'sesi_id'      => $a->exam_session_id,
                    'ujian_id'     => $a->exam_id,
                    'soal_id'      => $a->essay_id,
                    'peserta_id'   => $a->student_id,
                    'skor'         => $a->score,
                    'asesor_id'    => $a->assessed_by,
                    'dinilai_pada' => $this->waktu($a->assessed_at),
                    'jumlah_kata'  => count(MinHash::kata($a->answer)),
                    'sidik'        => MinHash::sidik($a->answer),
                    'ragu'         => (int) (bool) $a->ragu,
                ]));
    }

    // ── Wawancara, praktik, asesor ───────────────────────────────────────────

    private function wawancara(): void
    {
        $this->tulis('wawancara', ['sesi_id', 'peserta_id', 'asesor_id', 'gaya_wawancara', 'penguasaan_materi',
            'kemampuan_hadapi_pertanyaan', 'hasil_worksheet', 'total', 'dinilai_pada'],
            DB::table('interview_assessments')->orderBy('id')->get()->map(fn ($w) => [
                'sesi_id'                     => $w->exam_session_id,
                'peserta_id'                  => $w->student_id,
                'asesor_id'                   => $w->asesor_id,
                'gaya_wawancara'              => $w->gaya_wawancara,
                'penguasaan_materi'           => $w->penguasaan_materi,
                'kemampuan_hadapi_pertanyaan' => $w->kemampuan_hadapi_pertanyaan,
                'hasil_worksheet'             => $w->hasil_worksheet,
                'total'                       => $w->total_nilai,
                'dinilai_pada'                => $this->waktu($w->updated_at),
            ]));
    }

    private function praktik(): void
    {
        $this->tulis('praktik', ['sesi_id', 'peserta_id', 'bagian', 'skor', 'asesor_id', 'dinilai_pada'],
            DB::table('praktik_scores')->orderBy('id')->get()->map(fn ($p) => [
                'sesi_id'      => $p->exam_session_id,
                'peserta_id'   => $p->student_id,
                'bagian'       => $p->bagian,
                'skor'         => $p->score,
                'asesor_id'    => $p->asesor_id,
                'dinilai_pada' => $this->waktu($p->updated_at),
            ]));
    }

    private function praktikPercobaan(): void
    {
        $unggah = DB::table('student_tasks')->get()
            ->keyBy(fn ($t) => "{$t->exam_session_id}:{$t->student_id}:" . ($t->bagian ?? 1));

        $this->tulis('praktik_percobaan', ['sesi_id', 'peserta_id', 'bagian', 'ujian_id', 'mulai', 'durasi_menit', 'diunggah_pada'],
            DB::table('student_praktik_attempts')->orderBy('id')->get()->map(fn ($p) => [
                'sesi_id'       => $p->exam_session_id,
                'peserta_id'    => $p->student_id,
                'bagian'        => $p->bagian ?? 1,
                'ujian_id'      => $p->exam_id,
                'mulai'         => $this->waktu($p->started_at),
                'durasi_menit'  => $p->durasi,
                'diunggah_pada' => $this->waktu($unggah->get("{$p->exam_session_id}:{$p->student_id}:" . ($p->bagian ?? 1))?->uploaded_at),
            ]));
    }

    private function penugasanAsesor(): void
    {
        $this->tulis('penugasan_asesor', ['asesor_id', 'sesi_id', 'peserta_id'],
            DB::table('asesor_assignments')->orderBy('id')->get()->map(fn ($a) => [
                'asesor_id'  => $a->user_id,
                'sesi_id'    => $a->exam_session_id,
                'peserta_id' => $a->student_id,
            ]));
    }

    // ── Peserta & hasil ──────────────────────────────────────────────────────

    private function peserta(bool $denganNama): void
    {
        $pemohon = DB::table('participants')->select('id', 'kualifikasi_pendidikan', 'tanggal_lahir', 'jenis_kelamin')->get()->keyBy('id');

        $kolom = ['peserta_id', 'pemohon_id', 'no_peserta', 'skema_id', 'institusi', 'jenis_kelamin', 'pendidikan', 'kelompok_usia', 'aktif'];
        if ($denganNama) {
            $kolom[] = 'nama';
        }

        $this->tulis('peserta', $kolom, DB::table('students')->orderBy('id')->get()->map(function ($s) use ($pemohon) {
            $p = $s->participant_id ? $pemohon->get($s->participant_id) : null;

            return [
                'peserta_id'    => $s->id,
                'pemohon_id'    => $s->participant_id,
                'no_peserta'    => $s->no_participant,
                'skema_id'      => $s->classroom_id,
                'institusi'     => $this->rapikan($s->institution),
                'jenis_kelamin' => $s->gender ?: $p?->jenis_kelamin,
                'pendidikan'    => $p?->kualifikasi_pendidikan,
                'kelompok_usia' => $this->kelompokUsia($p?->tanggal_lahir),
                'aktif'         => (int) (bool) $s->is_active,
                'nama'          => $s->name,
            ];
        }));
    }

    /**
     * Semua baris participant_results, ditandai `terdaftar` (ParticipantResult::enrolled — baris peserta yang sudah
     * dipindah batch/dikeluarkan tetap ada di tabel tetapi tidak dihitung aplikasi) dan `dokumen_tuntas` (documentsSent).
     * Nilai di tabel ini baru ada setelah Rekap Hasil dibuka; peserta Final tidak dihitung ulang.
     */
    private function hasil(array $sesiPeserta): void
    {
        $terdaftar = array_flip(ParticipantResult::query()->enrolled()->pluck('id')->all());
        $tuntas    = array_flip(ParticipantResult::query()->documentsSent()->pluck('id')->all());

        $this->tulis('hasil', [
            'sesi_id', 'peserta_id', 'terdaftar', 'percobaan', 'nilai_pg', 'nilai_esai', 'nilai_wawancara', 'nilai_praktik',
            'nilai_akhir', 'keputusan', 'pk_verifikasi_pada', 'ms_verifikasi_pada', 'final', 'final_pada',
            'sk_terkirim_pada', 'sp_terkirim_pada', 'dokumen_tuntas', 'punya_sertifikat', 'berlaku_sampai', 'dengan_kan',
            'fr_ak_14_ditandatangani', 'materai_status',
        ], DB::table('participant_results')->orderBy('id')->get()->map(fn ($r) => [
            'sesi_id'                 => $r->exam_session_id,
            'peserta_id'              => $r->student_id,
            'terdaftar'               => (int) isset($terdaftar[$r->id]),
            'percobaan'               => $r->attempt,
            'nilai_pg'                => $r->nilai_pg,
            'nilai_esai'              => $r->nilai_esai,
            'nilai_wawancara'         => $r->nilai_wawancara,
            'nilai_praktik'           => $r->nilai_praktik,
            'nilai_akhir'             => $r->nilai_akhir,
            'keputusan'               => $r->keputusan,
            'pk_verifikasi_pada'      => $this->waktu($r->manager_verified_at),
            'ms_verifikasi_pada'      => $this->waktu($r->cert_manager_verified_at),
            'final'                   => (int) (bool) $r->is_finalized,
            'final_pada'              => $this->waktu($r->finalized_at),
            'sk_terkirim_pada'        => $this->waktu($r->distributed_at),
            'sp_terkirim_pada'        => $this->waktu($r->sp_distributed_at),
            'dokumen_tuntas'          => (int) isset($tuntas[$r->id]),
            'punya_sertifikat'        => (int) !empty($r->sertifikat_number),
            'berlaku_sampai'          => $this->waktu($r->valid_until),
            'dengan_kan'              => (int) (bool) $r->with_kan,
            'fr_ak_14_ditandatangani' => (int) ($r->fr_ak_14_signed_at !== null),
            'materai_status'          => $r->materai_status,
        ]));
    }

    private function permohonan(): void
    {
        $this->tulis('permohonan', [
            'permohonan_id', 'pemohon_id', 'peserta_id', 'skema_id', 'sesi_id', 'status', 'tujuan_asesmen', 'konteks_asesmen',
            'dibuat_pada', 'diajukan_pada', 'disetujui_pada', 'asesor_verifikasi_pada', 'rekomendasi_asesor',
            'materai_status', 'materai_biaya', 'materai_dibayar_pada', 'materai_dibubuhkan_pada',
        ], DB::table('assessment_applications')->orderBy('id')->get()->map(fn ($a) => [
            'permohonan_id'           => $a->id,
            'pemohon_id'              => $a->participant_id,
            'peserta_id'              => $a->student_id,
            'skema_id'                => $a->classroom_id,
            'sesi_id'                 => $a->exam_session_id,
            'status'                  => $a->status,
            'tujuan_asesmen'          => $a->tujuan_asesmen,
            'konteks_asesmen'         => $a->konteks_asesmen,
            'dibuat_pada'             => $this->waktu($a->created_at),
            'diajukan_pada'           => $this->waktu($a->submitted_at),
            'disetujui_pada'          => $this->waktu($a->approved_at),
            'asesor_verifikasi_pada'  => $this->waktu($a->asesor_verified_at),
            'rekomendasi_asesor'      => $a->asesor_rekomendasi,
            'materai_status'          => $a->materai_status,
            'materai_biaya'           => $a->materai_amount,
            'materai_dibayar_pada'    => $this->waktu($a->materai_paid_at),
            'materai_dibubuhkan_pada' => $this->waktu($a->materai_stamped_at),
        ]));
    }

    /**
     * FR.APL.03: skor total + skor per kriteria (dihitung ulang dari jawaban tersimpan dengan rubrik revisinya,
     * cara yang sama dengan InitialAssessmentRubric::score). assessed_at tidak diekspor: kolom TIMESTAMP lama yang
     * ikut bergeser setiap baris diubah (lihat CLAUDE.md).
     */
    private function penilaianAwal(): void
    {
        $penilaian = DB::table('initial_assessments')->orderBy('id')->get();
        $kriteria  = [];

        foreach ($penilaian as $p) {
            try {
                $rubrik = InitialAssessmentRubric::for((int) $p->classroom_id, (string) $p->revision);
            } catch (Throwable) {
                continue;   // revisi tidak dikenal: skor total tetap diekspor
            }
            $jawaban = json_decode((string) $p->answers, true) ?: [];

            foreach ($rubrik['criteria'] as $k) {
                $dipilih = $k['type'] === 'multi'
                    ? (is_array($jawaban[$k['key']] ?? null) ? $jawaban[$k['key']] : [])
                    : [($jawaban[$k['key']] ?? null)];
                $skorOpsi = array_column($k['options'], 'score', 'key');

                $kriteria[] = [
                    'permohonan_id' => $p->assessment_application_id,
                    'revisi'        => $p->revision,
                    'kriteria'      => $k['key'],
                    'label'         => $k['label'] ?? $k['key'],
                    'skor'          => array_sum(array_map(fn ($o) => is_string($o) ? ($skorOpsi[$o] ?? 0) : 0, $dipilih)),
                    'skor_maks'     => $k['type'] === 'multi'
                        ? array_sum(array_filter($skorOpsi, fn ($s) => $s > 0))
                        : max($skorOpsi ?: [0]),
                ];
            }
        }

        $this->tulis('penilaian_awal', ['permohonan_id', 'skema_id', 'revisi', 'skor', 'ambang', 'layak'],
            $penilaian->map(fn ($p) => [
                'permohonan_id' => $p->assessment_application_id,
                'skema_id'      => $p->classroom_id,
                'revisi'        => $p->revision,
                'skor'          => $p->total_score,
                'ambang'        => $p->threshold,
                'layak'         => (int) (bool) $p->is_eligible,
            ]));

        $this->tulis('penilaian_awal_kriteria', ['permohonan_id', 'revisi', 'kriteria', 'label', 'skor', 'skor_maks'], $kriteria);
    }

    private function tuk(): void
    {
        $lokasiBaku = collect(TukChecklist::REVISIONS)
            ->flatMap(fn ($rev) => TukChecklist::definition($rev)['lokasi_options'] ?? [])
            ->unique()->values()->all();

        $this->tulis('tuk', ['sesi_id', 'peserta_id', 'revisi', 'lokasi', 'kesimpulan_awal', 'kesimpulan_ulang',
            'kesimpulan_akhir', 'hasil_pemantauan', 'jumlah_tidak_sesuai', 'diverifikasi_pada'],
            DB::table('tuk_verifications')->orderBy('id')->get()->map(function ($t) use ($lokasiBaku) {
                $tidakSesuai = 0;
                $butir = json_decode((string) $t->items, true) ?: [];
                array_walk_recursive($butir, function ($v) use (&$tidakSesuai) {
                    if ($v === 'tidak_sesuai') {
                        $tidakSesuai++;
                    }
                });

                return [
                    'sesi_id'             => $t->exam_session_id,
                    'peserta_id'          => $t->student_id,
                    'revisi'              => $t->revision,
                    // Hanya pilihan baku (Rev.1). Rev.0 berisi teks bebas — sering alamat rumah peserta — jadi tidak diekspor.
                    'lokasi'              => in_array($t->lokasi_peserta, $lokasiBaku, true) ? $t->lokasi_peserta : null,
                    'kesimpulan_awal'     => $t->kesimpulan_awal,
                    'kesimpulan_ulang'    => $t->kesimpulan_ulang,
                    'kesimpulan_akhir'    => $t->kesimpulan_akhir,
                    'hasil_pemantauan'    => $t->hasil_pemantauan,
                    'jumlah_tidak_sesuai' => $tidakSesuai,
                    'diverifikasi_pada'   => $this->waktu($t->verified_at),
                ];
            }));
    }

    /** exam_retakes tanpa kolom alasan (teks bebas). */
    private function kerjakanUlang(): void
    {
        $this->tulis('kerjakan_ulang', ['sesi_id', 'peserta_id', 'ujian_id', 'durasi_menit', 'jawaban_tersimpan', 'dibuat_pada'],
            DB::table('exam_retakes')->orderBy('id')->get()->map(fn ($r) => [
                'sesi_id'           => $r->exam_session_id,
                'peserta_id'        => $r->student_id,
                'ujian_id'          => $r->exam_id,
                'durasi_menit'      => $r->durasi_menit,
                'jawaban_tersimpan' => $r->jawaban_tersimpan,
                'dibuat_pada'       => $this->waktu($r->created_at),
            ]));
    }

    /** Staf (admin, asesor, PK, MS): nama + peran saja, tanpa email/TTD. */
    private function staf(): void
    {
        $peran = DB::table('user_roles')->orderBy('role')->get()->groupBy('user_id');

        $this->tulis('staf', ['staf_id', 'nama', 'peran'],
            DB::table('users')->select('id', 'name')->orderBy('id')->get()->map(fn ($u) => [
                'staf_id' => $u->id,
                'nama'    => $u->name,
                'peran'   => $peran->get($u->id)?->pluck('role')->implode(',') ?? '',
            ]));
    }

    // ── Pembantu ─────────────────────────────────────────────────────────────

    /** @param iterable<array<string, mixed>> $baris */
    private function tulis(string $nama, array $kolom, iterable $baris): void
    {
        $tmp = "{$this->folder}/{$nama}.csv.tmp";
        $f   = fopen($tmp, 'w');
        if ($f === false) {
            throw new RuntimeException("Tidak bisa menulis {$tmp}");
        }
        $this->tmp[] = $tmp;

        fputcsv($f, $kolom, ',', '"', '');
        $n = 0;
        foreach ($baris as $b) {
            fputcsv($f, array_map(fn ($k) => $b[$k] ?? null, $kolom), ',', '"', '');
            $n++;
        }
        fclose($f);

        $this->jumlah[$nama] = $n;
        $this->kolom[$nama]  = array_values($kolom);
    }

    /** Waktu yang ditulis aplikasi (zona APP_TIMEZONE) → zona analitik. */
    private function waktu(mixed $nilai): ?string
    {
        if ($nilai === null || $nilai === '') {
            return null;
        }

        return Carbon::parse((string) $nilai, $this->zonaSumber)->setTimezone($this->zonaTujuan)->format('Y-m-d H:i:s');
    }

    /** Jam yang diinput admin dalam waktu lokal: hanya dirapikan formatnya. */
    private function jamLokal(mixed $nilai): ?string
    {
        return ($nilai === null || $nilai === '') ? null : Carbon::parse((string) $nilai)->format('Y-m-d H:i:s');
    }

    private function cuplikan(?string $html): string
    {
        $teks = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(preg_replace('/<[^>]*>/', ' ', (string) $html) ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');

        if ($teks === '') {
            return str_contains((string) $html, '<img') ? '[gambar]' : '';
        }

        return mb_strlen($teks) > 100 ? mb_substr($teks, 0, 97) . '...' : $teks;
    }

    private function rapikan(?string $teks): ?string
    {
        $teks = trim(preg_replace('/\s+/u', ' ', (string) $teks) ?? '');

        return ($teks === '' || $teks === '-') ? null : $teks;
    }

    private function kelompokUsia(mixed $tanggalLahir): ?string
    {
        if (!$tanggalLahir) {
            return null;
        }

        try {
            $usia = (int) floor(abs(Carbon::parse((string) $tanggalLahir)->diffInYears($this->sekarang)));
        } catch (Throwable) {
            return null;
        }

        return match (true) {
            $usia < 15  => null,   // tanggal lahir tidak masuk akal
            $usia < 25  => '< 25',
            $usia < 35  => '25-34',
            $usia < 45  => '35-44',
            $usia < 55  => '45-54',
            default     => '55+',
        };
    }
}
