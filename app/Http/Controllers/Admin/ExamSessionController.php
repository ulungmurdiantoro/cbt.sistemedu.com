<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Requests\StoreExamSessionRequest;
use App\Http\Requests\UpdateExamSessionRequest;
use App\Models\AsesmenReport;
use App\Models\AsesorAssignment;
use App\Models\AsesorHonorPayment;
use App\Models\AssessmentApplication;
use App\Models\Exam;
use App\Models\Student;
use App\Models\ExamGroup;
use App\Models\ExamSession;
use App\Models\Grade;
use App\Models\ParticipantResult;
use App\Models\PkHonorItem;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use App\Http\Controllers\Controller;

class ExamSessionController extends Controller
{
    public function index()
    {
        $exam_sessions = ExamSession::when(request()->q, function ($q) {
            $q->where('title', 'like', '%' . request()->q . '%');
        })->with('examPg.classroom', 'examEsai.classroom', 'examPraktik:id,title,type,duration,classroom_id', 'examPraktik2:id,title,type,duration')
          // Peserta unik berakun aktif, sama seperti daftar peserta di detail sesi.
          ->withActiveStudentsCount()
          ->orderByRaw('CASE WHEN end_time > NOW() THEN 0 ELSE 1 END ASC')
          ->orderByRaw('CASE WHEN end_time > NOW() THEN end_time END ASC')
          ->orderBy('end_time', 'desc')
          ->paginate(10);

        $exam_sessions->appends(['q' => request()->q]);

        return inertia('Admin/ExamSessions/Index', [
            'exam_sessions' => $exam_sessions,
        ]);
    }

    public function create()
    {
        $exams = Exam::select('id', 'title', 'type')->orderBy('title')->get();

        return inertia('Admin/ExamSessions/Create', [
            'exams' => $exams,
        ]);
    }

    public function store(StoreExamSessionRequest $request)
    {
        ExamSession::create([
            'exam_sessions_code' => 'exmss-' . Str::ulid(),
            'title'              => $request->title,
            'exam_id_pg'         => $request->exam_id_pg,
            'exam_id_esai'       => $request->exam_id_esai,
            'exam_id_praktik'    => $request->exam_id_praktik,
            'exam_id_praktik_2'  => $request->exam_id_praktik ? $request->exam_id_praktik_2 : null,
            'has_wawancara'      => $request->boolean('has_wawancara'),
            'verifikasi_tuk'     => $request->boolean('verifikasi_tuk'),
            'start_time'         => date('Y-m-d H:i:s', strtotime($request->start_time)),
            'end_time'           => date('Y-m-d H:i:s', strtotime($request->end_time)),
            'konteks_asesmen'    => $request->konteks_asesmen,
            'tempat_ujian'       => $request->tempat_ujian,
            'kode_batch'         => $request->kode_batch,
        ]);

        return redirect()->route('admin.exam_sessions.index');
    }

    /** Detail sesi: peserta + status permohonan + penugasan asesor dalam satu tabel. */
    public function show($id)
    {
        $exam_session = ExamSession::with('examPg.classroom', 'examEsai.classroom', 'examPraktik.classroom', 'examPraktik2:id,title,type,duration')->findOrFail($id);

        // Akun nonaktif (akun lama hasil re-issue / merge duplikat) tidak ditampilkan
        // supaya nama tidak muncul dobel, termasuk saat asesor menilai.
        $enrolledIds = ExamGroup::where('exam_session_id', $exam_session->id)->distinct()->pluck('student_id');
        $activeIds   = ExamSession::activeStudentIds($exam_session->id);

        $students = Student::whereIn('id', $activeIds)
            ->orderBy('no_participant')
            ->get(['id', 'no_participant', 'name']);

        $applications = AssessmentApplication::where('exam_session_id', $exam_session->id)
            ->whereIn('student_id', $activeIds)
            ->get(['id', 'student_id', 'status'])
            ->keyBy('student_id');

        $assignments = AsesorAssignment::where('exam_session_id', $exam_session->id)
            ->get(['user_id', 'student_id', 'honor_payment_id'])
            ->keyBy('student_id');

        // Asesor yang sudah menyimpan Laporan Asesmen (FR.AK.05) — tautan unduh hanya untuk mereka
        $reportedAsesorIds = AsesmenReport::where('exam_session_id', $exam_session->id)->pluck('user_id')->flip();

        return inertia('Admin/ExamSessions/Show', [
            'exam_session'   => $exam_session,
            'students'       => $students->map(fn (Student $s) => [
                'id'                 => $s->id,
                'no_participant'     => $s->no_participant,
                'name'               => $s->name,
                'application_id'     => $applications->get($s->id)?->id,
                'application_status' => $applications->get($s->id)?->status,
                'asesor_id'          => $assignments->get($s->id)?->user_id,
                // Honor sudah dibayar → asesornya tidak bisa diganti (PenilaianController::saveAssignments)
                'honor_paid'         => (bool) $assignments->get($s->id)?->honor_payment_id,
                'fr_ak05_ready'      => $assignments->has($s->id) && $reportedAsesorIds->has($assignments->get($s->id)->user_id),
            ]),
            'inactive_count' => $enrolledIds->count() - $activeIds->count(),
            // Hanya id + nama — asesor bisa ratusan, cukup untuk pilihan yang bisa dicari.
            'asesors'        => User::whereHas('roleAssignments', fn ($q) => $q->where('role', UserRole::Asesor->value))
                ->orderBy('name')
                ->get(['id', 'name']),
            'pengambil_keputusan_options' => User::whereHas('roleAssignments', fn ($q) => $q->where('role', UserRole::ManagerSertifikasi->value))
                ->orderBy('name')
                ->get(['id', 'name']),
            // PK yang sudah mencentang Verifikasi di sesi ini — peringatan saat penunjukan diganti.
            'pk_verified_count' => ParticipantResult::where('exam_session_id', $exam_session->id)
                ->enrolled()
                ->whereNotNull('manager_verified_at')
                ->count(),
        ]);
    }

    /**
     * Tunjuk (atau kosongkan) Pengambil Keputusan sesi. Hanya PK yang ditunjuk yang melihat sesi ini
     * di portalnya dan bisa mencentang Verifikasi tahap 1. Centang PK lama tetap tercatat atas namanya;
     * Keputusan Sertifikasi yang sudah terbit tidak berubah (penanggung jawabnya dibekukan saat finalisasi).
     */
    public function savePengambilKeputusan(Request $request, ExamSession $exam_session)
    {
        $request->validate([
            'pengambil_keputusan_id' => [
                'nullable',
                Rule::exists('user_roles', 'user_id')->where('role', UserRole::ManagerSertifikasi->value),
            ],
        ], [
            'pengambil_keputusan_id.exists' => 'User yang dipilih tidak memiliki role Pengambil Keputusan.',
        ]);

        $exam_session->update(['pengambil_keputusan_id' => $request->pengambil_keputusan_id ?: null]);

        return back()->with('success', $exam_session->pengambil_keputusan_id
            ? 'Pengambil Keputusan sesi berhasil ditunjuk.'
            : 'Penunjukan Pengambil Keputusan sesi dikosongkan.');
    }

    public function edit($id)
    {
        $exam_session = ExamSession::findOrFail($id);
        $exams        = Exam::select('id', 'title', 'type')->orderBy('title')->get();

        return inertia('Admin/ExamSessions/Edit', [
            'exam_session' => $exam_session,
            'exams'        => $exams,
        ]);
    }

    public function update(UpdateExamSessionRequest $request, ExamSession $exam_session)
    {
        $kept = 0;
        \DB::transaction(function () use ($request, $exam_session, &$kept) {
            $exam_session->update([
                'title'           => $request->title,
                'exam_id_pg'      => $request->exam_id_pg,
                'exam_id_esai'    => $request->exam_id_esai,
                'exam_id_praktik' => $request->exam_id_praktik,
                'exam_id_praktik_2' => $request->exam_id_praktik ? $request->exam_id_praktik_2 : null,
                'has_wawancara'   => $request->boolean('has_wawancara'),
                'verifikasi_tuk'  => $request->boolean('verifikasi_tuk'),
                'start_time'      => date('Y-m-d H:i:s', strtotime($request->start_time)),
                'end_time'        => date('Y-m-d H:i:s', strtotime($request->end_time)),
                'remidi_start_at' => $request->remidi_start_at ? date('Y-m-d H:i:s', strtotime($request->remidi_start_at)) : null,
                'remidi_end_at'   => $request->remidi_end_at   ? date('Y-m-d H:i:s', strtotime($request->remidi_end_at))   : null,
                'konteks_asesmen' => $request->konteks_asesmen,
                'tempat_ujian'    => $request->tempat_ujian,
                'kode_batch'      => $request->kode_batch,
            ]);

            // Kode Batch dibetulkan (mis. 02 → 002): permohonan sesi ini ikut, supaya dokumen & No. Peserta baru/reissue
            // memakai batch yang sama. No. Peserta yang sudah terbit dibetulkan lewat php artisan no-peserta:samakan-batch.
            if ($exam_session->wasChanged('kode_batch') && $exam_session->kode_batch) {
                AssessmentApplication::where('exam_session_id', $exam_session->id)
                    ->update(['kode_batch' => $exam_session->kode_batch]);
            }

            // Sinkronkan ExamGroup peserta yang sudah enrolled supaya
            // exam yang baru ditambahkan (mis. esai) langsung ter-create
            // untuk semua peserta tanpa perlu re-enroll manual.
            $enrolledStudentIds = ExamGroup::where('exam_session_id', $exam_session->id)
                ->distinct()
                ->pluck('student_id')
                ->all();

            $examIds = array_filter([
                $exam_session->exam_id_pg,
                $exam_session->exam_id_esai,
            ]);

            foreach ($examIds as $examId) {
                foreach ($enrolledStudentIds as $studentId) {
                    ExamGroup::firstOrCreate(
                        [
                            'exam_id'         => $examId,
                            'exam_session_id' => $exam_session->id,
                            'student_id'      => $studentId,
                        ],
                        [
                            'exam_groups_code' => 'exmg-' . Str::ulid(),
                        ]
                    );
                }
            }

            // Ujian yang tidak lagi dipilih sesi (mis. Esai dihapus dari sesi Lifting) dilepas dari peserta, supaya kartunya
            // hilang dari dashboard. Yang sudah dikerjakan peserta (grades.start_time terisi) tetap disimpan. Hanya bila sesi
            // masih punya ujian PG/Esai: ExamGroup juga menandai peserta terdaftar di sesi.
            if ($examIds) {
                $stale = ExamGroup::where('exam_session_id', $exam_session->id)
                    ->whereNotIn('exam_id', $examIds)
                    ->get();
                foreach ($stale as $group) {
                    $grades = Grade::where('exam_id', $group->exam_id)
                        ->where('exam_session_id', $exam_session->id)
                        ->where('student_id', $group->student_id);
                    if ((clone $grades)->whereNotNull('start_time')->exists()) {
                        $kept++;
                        continue;
                    }
                    $grades->delete();   // baris nilai kosong yang dibuat saat dashboard dibuka
                    $group->delete();
                }
            }
        });

        $redirect = redirect()->route('admin.exam_sessions.index');

        return $kept
            ? $redirect->with('error', "{$kept} pendaftaran ujian yang tidak lagi dipilih sesi ini tetap disimpan karena sudah dikerjakan peserta.")
            : $redirect;
    }

    public function destroy($id)
    {
        $session = ExamSession::findOrFail($id);

        ParticipantResult::preventLosingNumbers(ParticipantResult::where('exam_session_id', $session->id), 'Sesi ini');
        AsesorHonorPayment::preventLosingPayments(
            AsesorAssignment::where('exam_session_id', $session->id),
            PkHonorItem::where('exam_session_id', $session->id),
            'Sesi ini'
        );

        $session->delete();

        return redirect()->route('admin.exam_sessions.index');
    }

    public function createEnrolle(ExamSession $exam_session)
    {
        $exam_session->load('examPg', 'examEsai');

        $referenceExam = $exam_session->referenceExam;
        abort_if(!$referenceExam, 422, 'Sesi ini belum memiliki ujian Pilihan Ganda atau Esai.');

        $enrolled_ids = ExamGroup::where('exam_session_id', $exam_session->id)
            ->distinct()
            ->pluck('student_id')
            ->all();

        $students = Student::with('classroom')
            ->where('classroom_id', $referenceExam->classroom_id)
            ->whereNotIn('id', $enrolled_ids)
            ->where('created_at', '>=', now()->subMonth())
            ->orderBy('no_participant')
            ->get();

        return inertia('Admin/ExamGroups/Create', [
            'exam_session' => $exam_session,
            'students'     => $students,
        ]);
    }

    public function storeEnrolle(Request $request, ExamSession $exam_session)
    {
        $request->validate([
            'student_id' => 'required|array|min:1',
        ]);

        $exam_session->load('examPg', 'examEsai');

        // Kumpulkan semua exam_id aktif di sesi ini
        $examIds = array_filter([
            $exam_session->exam_id_pg,
            $exam_session->exam_id_esai,
        ]);

        // Nama peserta yang SUDAH ter-enroll di sesi ini (dinormalisasi) — dipakai
        // untuk mencegah 1 orang masuk 2x lewat 2 record Student berbeda.
        $enrolledNames = Student::whereIn('id', ExamGroup::where('exam_session_id', $exam_session->id)->distinct()->pluck('student_id'))
            ->pluck('name')
            ->map(fn ($n) => preg_replace('/\s+/', ' ', trim(mb_strtolower($n))))
            ->all();

        $skipped = [];

        foreach ($request->student_id as $student_id) {
            $student = Student::findOrFail($student_id); // validasi student ada

            $normName = preg_replace('/\s+/', ' ', trim(mb_strtolower($student->name)));
            if (in_array($normName, $enrolledNames, true)) {
                $skipped[] = $student->name;
                continue;
            }
            $enrolledNames[] = $normName;

            foreach ($examIds as $exam_id) {
                $exists = ExamGroup::where([
                    'exam_id'         => $exam_id,
                    'exam_session_id' => $exam_session->id,
                    'student_id'      => $student_id,
                ])->exists();

                if (!$exists) {
                    ExamGroup::create([
                        'exam_groups_code' => 'exmg-' . Str::ulid(),
                        'exam_id'          => $exam_id,
                        'exam_session_id'  => $exam_session->id,
                        'student_id'       => $student_id,
                    ]);
                }
            }
        }

        if (!empty($skipped)) {
            $names = collect($skipped)->unique()->values();
            // Peserta yang tidak bentrok tetap ter-enroll di atas; yang bentrok
            // dilaporkan sebagai error inline supaya admin sadar ada nama kembar.
            throw \Illuminate\Validation\ValidationException::withMessages([
                'student_id' => $names->count() . ' peserta dilewati karena nama yang sama sudah terdaftar di sesi ini: '
                    . $names->implode(', ') . '. Kalau memang orang berbeda, ubah dulu namanya agar tidak persis sama.',
            ]);
        }

        return redirect()->route('admin.exam_sessions.show', $exam_session->id);
    }

    public function destroyEnrolle(ExamSession $exam_session, Student $student)
    {
        ExamGroup::where('exam_session_id', $exam_session->id)
            ->where('student_id', $student->id)
            ->delete();

        return redirect()->route('admin.exam_sessions.show', $exam_session->id);
    }
}
