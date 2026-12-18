<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AsesorAssignment;
use App\Models\ExamSession;
use App\Models\Grade;
use App\Models\InterviewAssessment;
use App\Models\ParticipantResult;
use App\Models\Student;
use App\Models\StudentTask;
use App\Services\AdminDashboardService;
use App\Services\DocumentGeneratorService;
use App\Services\RemidiService;
use App\Services\ResultCalculatorService;
use App\Services\ResultProgressService;
use App\Support\AnswerFile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ResultController extends Controller
{
    public function __construct(
        private ResultCalculatorService $calculator,
        private ResultProgressService $progress,
    ) {}

    public function index(AdminDashboardService $dashboard)
    {
        // Jumlah peserta & progres dihitung dari peserta terdaftar di sesi (akun aktif) — sama dengan
        // baris Rekap Hasil & Dashboard Pengambil Keputusan (ExamSession::scopeWithActiveStudentsCount).
        $sessions = ExamSession::when(request()->q, fn ($q) => $q->where('title', 'like', '%' . request()->q . '%'))
            ->with(['examPg.classroom:id,title', 'examEsai.classroom:id,title', 'pengambilKeputusan:id,name'])
            ->withActiveStudentsCount()
            ->withCount([
                'participantResults as reviewed_count'   => fn ($q) => $q->enrolled()->whereNotNull('manager_verified_at'),
                'participantResults as sp_sent_count'    => fn ($q) => $q->enrolled()->whereNotNull('sp_distributed_at'),
                'participantResults as final_sent_count' => fn ($q) => $q->enrolled()->documentsSent(),
            ])
            // Waktu sekarang sebagai parameter (bukan NOW()) supaya jalan di MySQL & SQLite.
            ->orderByRaw('CASE WHEN end_time > ? THEN 0 ELSE 1 END ASC', [now()])
            ->orderByRaw('CASE WHEN end_time > ? THEN end_time END ASC', [now()])
            ->orderBy('end_time', 'desc')
            ->paginate(15)
            ->appends(['q' => request()->q]);

        // Progres per tahap (Ujian → Dinilai → PK → MS → Final → SP → SK) — sama dengan Pipeline di dashboard admin.
        $sessions->getCollection()->transform(function (ExamSession $s) use ($dashboard) {
            $s->setAttribute('pipeline', $dashboard->pipelineRow($s));

            return $s;
        });

        return inertia('Admin/Results/Index', ['sessions' => $sessions]);
    }

    public function show(ExamSession $examSession)
    {
        $examSession->load(['examPg.classroom', 'examEsai.classroom', 'pengambilKeputusan:id,name']);

        $results = \Illuminate\Database\Eloquent\Collection::make($this->calculator->recalcForSession($examSession));
        // finalizer = Manager Sertifikasi yang menekan Finalisasi (SertifikasiReviewService::finalize).
        // Pengambil Keputusan sesi = exam_session.pengambil_keputusan (ditunjuk admin).
        $results->load('finalizer:id,name', 'remidiStarter:id,name');

        $studentIds = $results->pluck('student_id');
        $students   = Student::whereIn('id', $studentIds)->with('participant', 'classroom')->get()->keyBy('id');

        // Per peserta: daftar unggahan per bagian (Ujian Praktik/Keterampilan bisa dua bagian; Upload Tugas = bagian 1)
        $tugas = StudentTask::where('exam_session_id', $examSession->id)
            ->whereIn('student_id', $studentIds)
            ->orderBy('bagian')
            ->get()
            ->groupBy('student_id')
            ->map(fn ($tasks) => $tasks->map(fn (StudentTask $task) => [
                'bagian'            => $task->bagian,
                'original_filename' => $task->original_filename,
            ])->values());

        // ID grade per ujian → tautan "detail jawaban" (eks menu Laporan Nilai, admin.reports.show)
        $gradeIds = Grade::where('exam_session_id', $examSession->id)
            ->whereIn('student_id', $studentIds)
            ->get(['id', 'exam_id', 'student_id'])
            ->groupBy('student_id');

        // Asesor yang ditugaskan per peserta (satu per peserta per sesi — PenilaianController::saveAssignments)
        $assignments = AsesorAssignment::where('exam_session_id', $examSession->id)
            ->whereIn('student_id', $studentIds)
            ->with('asesor:id,name')
            ->get()
            ->keyBy('student_id');

        // Rincian nilai wawancara (4 kriteria + catatan) → modal di kolom Wawancara
        $interviews = $examSession->has_wawancara
            ? InterviewAssessment::where('exam_session_id', $examSession->id)
                ->whereIn('student_id', $studentIds)
                ->with('asesor:id,name')
                ->get()
                ->keyBy('student_id')
            : collect();

        // Ujian Praktik/Keterampilan dinilai terpisah per bagian (mis. Lifting) → kolom Praktik + rincian per bagian
        $praktikWeights = \App\Support\NilaiPraktik::weights($examSession);
        $praktikScores = $praktikWeights
            ? \App\Models\PraktikScore::where('exam_session_id', $examSession->id)
                ->whereIn('student_id', $studentIds)
                ->get(['student_id', 'bagian', 'score'])
                ->groupBy('student_id')
                ->map(fn ($rows) => $rows->pluck('score', 'bagian'))
            : collect();

        // Progres per peserta setelah ujian: tahap, yang sedang ditunggu, riwayat, dokumen
        $progress = $this->progress->forSession($examSession, $results);

        $rows = $results->map(function ($r) use ($students, $gradeIds, $assignments, $interviews, $examSession, $progress, $praktikScores) {
            $student = $students->get($r->student_id);
            $grades  = $gradeIds->get($r->student_id, collect());
            $ia      = $interviews->get($r->student_id);
            return [
                'result_id'         => $r->id,
                'student_id'        => $r->student_id,
                'no_participant'    => $student?->no_participant,
                'name'              => $student?->name,
                'email'             => $student?->participant?->email,   // tujuan email pemberitahuan remidi
                'asesor_name'       => $assignments->get($r->student_id)?->asesor?->name,
                'nilai_pg'          => $r->nilai_pg,
                'nilai_esai'        => $r->nilai_esai,
                'grade_id_pg'       => $grades->firstWhere('exam_id', $examSession->exam_id_pg)?->id,
                'grade_id_esai'     => $grades->firstWhere('exam_id', $examSession->exam_id_esai)?->id,
                'nilai_wawancara'   => $r->nilai_wawancara,
                'wawancara'         => $ia ? [
                    'gaya_wawancara'              => $ia->gaya_wawancara,
                    'penguasaan_materi'           => $ia->penguasaan_materi,
                    'kemampuan_hadapi_pertanyaan' => $ia->kemampuan_hadapi_pertanyaan,
                    'hasil_worksheet'             => $ia->hasil_worksheet,
                    'total_nilai'                 => $ia->total_nilai,
                    'catatan'                     => $ia->catatan,
                    'asesor_name'                 => $ia->asesor?->name,
                    'updated_at'                  => $ia->updated_at,
                ] : null,
                'nilai_praktik'     => $r->nilai_praktik,
                'praktik'           => $praktikScores->get($r->student_id),
                'nilai_akhir'       => $r->nilai_akhir,
                'keputusan'         => $r->keputusan,
                'is_finalized'      => $r->is_finalized,
                'finalized_at'      => $r->finalized_at,
                'finalized_by_name' => $r->finalizer?->name,
                'sk_number'         => $r->sk_number,
                'sp_number'         => $r->sp_number,
                'sertifikat_number' => $r->sertifikat_number,
                'distributed_at'    => $r->distributed_at,
                'sp_distributed_at' => $r->sp_distributed_at,
                'attempt'           => $r->attempt,
                // Remidi: komponen yang diulang (remidi lama sebelum fitur per komponen = PG + Esai), nilai sebelum remidi
                'remidi'            => $r->attempt > 1 ? [
                    'labels'     => RemidiService::labels($examSession, $r->remidi_komponen ?? RemidiService::KOMPONEN_BAWAAN),
                    'nilai_awal' => $r->remidi_nilai_awal,
                    'started_at' => $r->remidi_started_at,
                    'by'         => $r->remidiStarter?->name,
                ] : null,
                'progress'          => $progress->get($r->student_id),
                // FR.AK.14 hanya untuk peserta LULUS yang sudah difinalisasi (sama dengan portal peserta)
                'fr_ak_14'          => $r->is_finalized && $r->keputusan === 'LULUS' ? [
                    'state'          => $r->frAk14State(),
                    'signed_at'      => $r->fr_ak_14_signed_at,
                    'stamped_at'     => $r->materai_stamped_at,
                    'failure_reason' => $r->materai_failure_reason,
                ] : null,
            ];
        })->sortBy('no_participant')->values();

        $scheme = \App\Models\GradingScheme::forSession($examSession);

        return inertia('Admin/Results/Show', [
            'exam_session' => $examSession,
            'rows'         => $rows,
            'scheme'       => $scheme,
            // Komposisi beku milik sesi ini (sesi lama), bukan Komposisi Nilai skema yang berlaku sekarang
            'scheme_frozen' => (bool) $scheme?->frozen,
            // Sesi memakai Ujian Praktik/Keterampilan → rincian wawancara tanpa kriteria (D) Worksheet
            'wawancara_tanpa_worksheet' => \App\Support\UjianPraktik::wawancaraTanpaWorksheet($examSession->id),
            'tugas'        => $tugas,
            // Kolom Tugas disembunyikan untuk skema yang tidak wajib upload tugas
            // (Student::requiresTugas), kecuali ada yang tetap mengunggah.
            'show_tugas'   => $tugas->isNotEmpty() || $students->contains(fn (Student $s) => $s->requiresTugasFor($examSession->id)),
            // Judul bagian Ujian Praktik/Keterampilan ({bagian: judul}) bila sesi punya lebih dari satu bagian
            'tugas_parts'  => \App\Support\UjianPraktik::partTitles($examSession->id),
            // Bagian praktik yang dinilai terpisah: [{bagian, title, bobot}] — kosong = praktik lewat wawancara
            'praktik_parts' => collect($praktikWeights)->map(fn (float $bobot, int $bagian) => [
                'bagian' => $bagian,
                'title'  => \App\Support\UjianPraktik::examFor($examSession->id, $bagian)?->title,
                'bobot'  => $bobot,
            ])->values(),
            'fr_ak_14_requires_materai' => ParticipantResult::sessionRequiresFrAk14Materai($examSession->id),
            // Komponen yang bisa diremidi per peserta: [{key, label}] — RemidiService::komponenTersedia
            'remidi_komponen' => collect(RemidiService::komponenTersedia($examSession))
                ->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label])->values(),
            // Urutan & label tahap untuk ringkasan progres dan kolom Progres
            'steps'        => ResultProgressService::STEPS,
        ]);
    }

    /** FR.AK.14 peserta — versi bermaterai kalau sudah dibubuhi, selain itu dibuat dari TTD-nya (tanpa materai). */
    public function frAk14(ExamSession $examSession, Student $student, DocumentGeneratorService $generator)
    {
        $result = ParticipantResult::where('exam_session_id', $examSession->id)
            ->where('student_id', $student->id)
            ->where('is_finalized', true)
            ->where('keputusan', 'LULUS')
            ->whereNotNull('fr_ak_14_signed_at')
            ->firstOrFail();

        $filename = 'FR.AK.14_' . $student->no_participant;

        $stamped = $result->materai_status === 'stamped' ? $result->materai_document_path : null;
        if (config('materai.enabled') && $stamped && Storage::disk('private')->exists($stamped)) {
            return response()->file(Storage::disk('private')->path($stamped), [
                'Content-Type'        => 'application/pdf',
                'Content-Disposition' => "inline; filename=\"{$filename}_materai.pdf\"",
            ]);
        }

        return response($generator->generateFrAk14($result), 200)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', "inline; filename=\"{$filename}.pdf\"");
    }

    /**
     * ZIP hasil seluruh ujian sesi: lembar jawaban PG & Esai (PDF per peserta), berkas Essay Migas,
     * unggahan Ujian Praktik/Keterampilan / Upload Tugas, dan rekap nilai (Excel). ?peserta=ID → satu peserta saja.
     */
    public function downloadHasilUjian(ExamSession $examSession, \App\Services\ExamResultsArchiveService $archive)
    {
        $this->allowLongPdfJob();

        $only = request()->filled('peserta') ? [request()->integer('peserta')] : null;
        abort_if($only && ! ExamSession::activeStudentIds($examSession->id)->contains($only[0]), 404, 'Peserta tidak terdaftar di sesi ini.');

        $path = $archive->build($examSession, $only);

        $name = \App\Services\ExamResultsArchiveService::fileName($examSession);
        if ($only) {
            $no   = Student::whereKey($only[0])->value('no_participant');
            $name = 'Hasil Ujian - ' . \App\Services\ExamResultsArchiveService::safeName($no ?: (string) $only[0]) . '.zip';
        }

        return response()->download($path, $name, ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }

    /**
     * ZIP SK & Sertifikat seluruh peserta sesi (folder SK/ dan Sertifikat/). ?kan=1 / ?kan=0 = paksa dengan / tanpa
     * logo KAN; tanpa parameter = varian yang dikirim ke tiap peserta (with_kan).
     */
    public function downloadSkSertifikat(ExamSession $examSession, \App\Services\SkSertifikatArchiveService $archive)
    {
        $this->allowLongPdfJob();

        $withKan = request()->has('kan') ? request()->boolean('kan') : null;
        $path    = $archive->build($examSession, $withKan);

        return response()->download($path, \App\Services\SkSertifikatArchiveService::fileName($examSession, $withKan),
            ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }

    /** ZIP berisi banyak PDF (mPDF ±1 dtk & ±40 MB per dokumen) — longgarkan waktu & memori hanya untuk unduhan ini. */
    private function allowLongPdfJob(): void
    {
        @set_time_limit(600);
        $limit = (string) ini_get('memory_limit');
        $bytes = $limit === '-1' ? PHP_INT_MAX
            : (int) $limit * match (strtoupper(substr($limit, -1))) { 'G' => 1 << 30, 'M' => 1 << 20, 'K' => 1 << 10, default => 1 };
        if ($bytes < 512 << 20) {
            @ini_set('memory_limit', '512M');
        }
    }

    /** Pratinjau tugas peserta di tab baru — sama dengan portal asesor, tanpa cek penugasan. */
    public function previewTugas(ExamSession $examSession, Student $student)
    {
        $task = $this->task($examSession, $student);

        return inertia('Admin/Results/Tugas', [
            'exam_session' => $examSession->only('id', 'title'),
            'student'      => $student->only('id', 'no_participant', 'name'),
            'tugas'        => $task->previewProps() + ['part_title' => $this->partTitle($examSession, $task)],
        ]);
    }

    public function fileTugas(ExamSession $examSession, Student $student)
    {
        $task = $this->task($examSession, $student);

        return AnswerFile::preview($task->file_path, $task->original_filename);
    }

    public function downloadTugas(ExamSession $examSession, Student $student)
    {
        $task = $this->task($examSession, $student);

        return AnswerFile::download($task->file_path, $task->original_filename);
    }

    /** Judul bagian Ujian Praktik/Keterampilan — hanya untuk sesi dengan lebih dari satu bagian. */
    private function partTitle(ExamSession $examSession, StudentTask $task): ?string
    {
        if ($task->bagian === StudentTask::BAGIAN_SEBELUM_PRAKTIK) {
            return StudentTask::LABEL_SEBELUM_PRAKTIK;
        }
        $parts = \App\Support\UjianPraktik::parts($examSession->id);

        return count($parts) > 1 ? ($parts[$task->bagian]->title ?? null) : null;
    }

    /** Unggahan peserta; ?bagian=2 untuk bagian 2 Ujian Praktik/Keterampilan (bawaan bagian 1). */
    private function task(ExamSession $examSession, Student $student): StudentTask
    {
        $task = StudentTask::where('exam_session_id', $examSession->id)
            ->where('student_id', $student->id)
            ->where('bagian', request()->integer('bagian', 1))
            ->first();

        abort_unless($task, 404, 'Tugas tidak ditemukan.');

        return $task;
    }

    // Finalisasi nilai dipindah ke Manager\SertifikasiController — kelulusan
    // & penerbitan sertifikat sekarang jadi wewenang Pengambil Keputusan,
    // bukan admin biasa.

    public function downloadSp(ExamSession $examSession, Student $student, DocumentGeneratorService $generator)
    {
        $result = ParticipantResult::where('exam_session_id', $examSession->id)
            ->where('student_id', $student->id)
            ->where('is_finalized', true)
            ->firstOrFail();

        $pdf      = $generator->spPdf($result);
        $filename = 'SP_' . $student->no_participant . '.pdf';

        return response($pdf, 200)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', "inline; filename=\"{$filename}\"");
    }

    public function downloadSk(ExamSession $examSession, Student $student, DocumentGeneratorService $generator)
    {
        $result = ParticipantResult::where('exam_session_id', $examSession->id)
            ->where('student_id', $student->id)
            ->where('is_finalized', true)
            ->whereNotNull('sk_number')   // peserta tidak lulus (finalisasi baru) tidak punya SK
            ->firstOrFail();

        $withKan  = request()->boolean('kan');
        $pdf      = $generator->skPdf($result, $withKan);
        $filename = 'SK_' . $student->no_participant . '.pdf';

        return response($pdf, 200)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', "inline; filename=\"{$filename}\"");
    }

    public function downloadSertifikat(ExamSession $examSession, Student $student, DocumentGeneratorService $generator)
    {
        $result = ParticipantResult::where('exam_session_id', $examSession->id)
            ->where('student_id', $student->id)
            ->where('is_finalized', true)
            ->where('keputusan', 'LULUS')
            ->firstOrFail();

        $withKan  = request()->boolean('kan');
        $pdf      = $generator->sertifikatPdf($result, $withKan);
        $filename = 'Sertifikat_' . $student->no_participant . '.pdf';

        return response($pdf, 200)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', "inline; filename=\"{$filename}\"");
    }

    /**
     * Mulai remidi peserta TIDAK LULUS untuk komponen yang dipilih admin (nilai rendah); komponen lain dipertahankan.
     * Peserta mengerjakan ulang PG/Esai/Praktik di portal ujian, asesor menilai ulang esai/wawancara/praktik.
     */
    public function remidi(Request $request, ExamSession $examSession, Student $student, RemidiService $remidi)
    {
        $tersedia = RemidiService::komponenTersedia($examSession);
        $data = $request->validate([
            'komponen'   => ['required', 'array', 'min:1'],
            'komponen.*' => ['string', \Illuminate\Validation\Rule::in(array_keys($tersedia))],
            'kirim_email' => ['nullable', 'boolean'],
        ], [
            'komponen.required' => 'Pilih minimal satu ujian yang diremidi.',
            'komponen.min'      => 'Pilih minimal satu ujian yang diremidi.',
        ]);

        $result = $remidi->startRemidi($examSession, $student, $data['komponen'], $request->user()->id);
        $labels = implode(', ', RemidiService::labels($examSession, $result->remidi_komponen));

        $pesan = "Remidi {$student->name} dimulai: {$labels}. ";
        $diKerjakan = array_filter($result->remidi_komponen, fn ($k) => $k !== 'wawancara');
        if ($diKerjakan) {
            $pesan .= "Peserta login ke portal ujian dengan No. Peserta {$student->no_participant} untuk mengerjakan ulang. ";
            if ($examSession->end_time && now()->greaterThan($examSession->end_time)) {
                $pesan .= 'Jam selesai sesi sudah lewat — perpanjang Waktu Selesai di Edit Sesi supaya peserta bisa mengerjakan. ';
            }
        }
        if (array_intersect($result->remidi_komponen, ['esai', 'wawancara']) || array_filter($result->remidi_komponen, fn ($k) => str_starts_with($k, 'praktik_'))) {
            $pesan .= 'Asesor menilai ulang komponen tersebut. ';
        }
        $pesan .= 'Setelah itu verifikasi PK & Manager Sertifikasi lalu finalisasi ulang.';
        if ($request->boolean('kirim_email')) {
            $pesan .= ' ' . $this->kirimEmailRemidi($examSession, $student, $result->remidi_komponen, $tersedia);
        }

        return redirect()->back()->with('success', trim($pesan));
    }

    /** Email pemberitahuan remidi ke akun portal peserta; gagal kirim tidak membatalkan remidi (sudah tersimpan). */
    private function kirimEmailRemidi(ExamSession $session, Student $student, array $komponen, array $tersedia): string
    {
        $alamat = $student->participant?->email;
        if (! $alamat) {
            return 'Email tidak dikirim: peserta tidak punya akun portal/email — beri tahu peserta secara langsung.';
        }

        $berakhir = $session->end_time ? \Illuminate\Support\Carbon::parse($session->end_time) : null;
        try {
            \Illuminate\Support\Facades\Mail::to($alamat)->send(new \App\Mail\RemidiStartedMail(
                student: $student,
                session: $session,
                skema: $student->classroom?->title ?? '-',
                diulang: RemidiService::labels($session, $komponen),
                dipertahankan: array_values(array_diff_key($tersedia, array_flip($komponen))),
                dikerjakanPeserta: (bool) array_diff($komponen, ['wawancara']),
                wawancaraUlang: in_array('wawancara', $komponen, true),
                batas: $berakhir?->isFuture() ? $berakhir->locale('id')->translatedFormat('d F Y, H:i') : null,
            ));

            return "Email pemberitahuan terkirim ke {$alamat}.";
        } catch (\Throwable $e) {
            report($e);

            return 'Email GAGAL dikirim (' . mb_strimwidth($e->getMessage(), 0, 80, '…') . ') — beri tahu peserta secara langsung.';
        }
    }

    /** Tahap 1 — kirim SP saja, supaya peserta bisa mengajukan revisi (mis. typo nama) sebelum SK/Sertifikat resmi terbit. */
    public function distributeSp(ExamSession $examSession)
    {
        // Abaikan baris yatim (akun lama hasil re-issue/merge duplikat, peserta yang
        // sudah dipindah/dikeluarkan dari sesi) — bisa saja masih is_finalized=false
        // dan tidak boleh ikut memblokir pengiriman untuk seluruh sesi.
        $unfinalized = ParticipantResult::where('exam_session_id', $examSession->id)
            ->where('is_finalized', false)
            ->enrolled()
            ->count();

        if ($unfinalized > 0) {
            return redirect()->back()->withErrors(['distribute' => 'Finalisasi semua peserta terlebih dahulu.']);
        }

        \App\Jobs\DistributeSpJob::dispatch($examSession->id);

        return redirect()->back()->with('success', 'Pengiriman SP dijadwalkan dan akan dikirim segera.');
    }

    /** Tahap 2 — kirim SK & Sertifikat (dokumen final). */
    public function distribute(ExamSession $examSession)
    {
        $unfinalized = ParticipantResult::where('exam_session_id', $examSession->id)
            ->where('is_finalized', false)
            ->enrolled()
            ->count();

        if ($unfinalized > 0) {
            return redirect()->back()->withErrors(['distribute' => 'Finalisasi semua peserta terlebih dahulu.']);
        }

        $withKan = request()->boolean('kan');

        // Simpan pilihan KAN dulu sebelum dispatch — SendResultMailJob & download
        // peserta di dashboard-nya sendiri membaca flag ini supaya varian yang
        // benar-benar terkirim via email selalu konsisten dengan yang bisa
        // diunduh ulang oleh peserta (bukan selalu default tanpa-KAN).
        ParticipantResult::where('exam_session_id', $examSession->id)
            ->where('is_finalized', true)
            ->where('keputusan', 'LULUS')
            ->whereNull('distributed_at')
            ->update(['with_kan' => $withKan]);

        \App\Jobs\DistributeResultsJob::dispatch($examSession->id);

        return redirect()->back()->with('success', 'Distribusi SK & Sertifikat dijadwalkan dan akan dikirim segera' . ($withKan ? ' (dengan logo KAN).' : '.'));
    }
}
