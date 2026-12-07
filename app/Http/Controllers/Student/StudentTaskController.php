<?php

namespace App\Http\Controllers\Student;

use App\Models\ExamGroup;
use App\Models\ExamSession;
use App\Models\StudentTask;
use App\Support\AnswerFile;
use App\Support\UjianPraktik;
use Illuminate\Http\Request;

class StudentTaskController extends BaseExamController
{
    public function show(Request $request, int $exam_session_id)
    {
        $student = auth()->guard('student')->user()->load('classroom');

        abort_unless($student->requiresTugasFor($exam_session_id), 404);

        $exam_session = ExamSession::findOrFail($exam_session_id);

        // Ujian Praktik/Keterampilan dibuka di /student/praktik-confirmation/{sesi} (senada exam-confirmation),
        // Upload Tugas biasa di /student/tugas/{sesi}. URL yang tidak cocok dialihkan (tautan/bookmark lama).
        $pageRoute = UjianPraktik::parts($exam_session_id) ? 'student.praktik.confirmation' : 'student.tugas.show';
        if ($request->route()->getName() !== $pageRoute) {
            return redirect()->route($pageRoute, ['exam_session_id' => $exam_session_id] + $request->only('bagian'));
        }

        // Ujian Praktik/Keterampilan bisa dua bagian (?bagian=2); bawaan = bagian pertama yang belum selesai.
        $status = UjianPraktik::tugasStatus($exam_session_id, $student->id);
        $bagian = $this->bagian($request, $status);

        $task = StudentTask::where('student_id', $this->studentId())
            ->where('exam_session_id', $exam_session_id)
            ->where('bagian', $bagian)
            ->first();

        // Upload Tugas, atau Ujian Praktik/Keterampilan bila sesi memilih ujian praktik/keterampilan (panduan + template).
        // Ujian Praktik/Keterampilan berwaktu: panduan & template baru dikirim setelah peserta mulai dan selama waktu berjalan.
        $praktik = UjianPraktik::examFor($exam_session_id, $bagian);
        $tugas   = UjianPraktik::tugasProps($praktik);
        if (! UjianPraktik::materialsOpen($praktik, $student->id, $exam_session_id, $bagian)) {
            $tugas['panduan']       = null;
            $tugas['template_name'] = null;
        }

        return inertia('Student/Tugas/Show', [
            'exam_session'  => $exam_session->only(['id', 'title']),
            // Alamat halaman ini (navigasi antar-bagian)
            'page_url'      => route($pageRoute, $exam_session_id, false),
            // Informasi lengkap seperti halaman konfirmasi PG/Esai
            'student'       => [
                'name'           => $student->name,
                'no_participant' => $student->no_participant,
                'skema'          => $student->classroom?->title,
            ],
            'existing_file' => $task ? $this->fileProps($task) : null,
            'file_accept'   => AnswerFile::accept(),
            'file_max_mb'   => AnswerFile::maxUploadMb(),   // batas efektif (aplikasi & PHP server)
            'tugas'         => $tugas,
            'timer'         => UjianPraktik::state($praktik, $student->id, $exam_session_id, $bagian),
            'bagian'        => $bagian,
            // Navigasi antar-bagian (hanya bila lebih dari satu bagian)
            'parts'         => $status['total'] > 1 ? array_values($status['parts']) : [],
        ]);
    }

    /** Mulai Ujian Praktik/Keterampilan berwaktu (per bagian). Sekali saja: menekan lagi tidak mereset waktu. */
    public function start(Request $request, int $exam_session_id)
    {
        $student = auth()->guard('student')->user()->load('classroom');
        $bagian  = $request->integer('bagian', 1);
        $praktik = UjianPraktik::examFor($exam_session_id, $bagian);

        abort_unless($student->requiresTugasFor($exam_session_id) && UjianPraktik::timed($praktik), 404);
        $this->abortUnlessEnrolled($exam_session_id);

        // Hanya satu bagian berjalan: bagian lain baru boleh dimulai setelah bagian yang berjalan selesai (urutan bebas)
        if (! UjianPraktik::attempt($student->id, $exam_session_id, $bagian)
            && ($reason = UjianPraktik::startBlockedReason($exam_session_id, $student->id, $bagian))) {
            return redirect()
                ->route('student.praktik.confirmation', ['exam_session_id' => $exam_session_id] + ($bagian > 1 ? ['bagian' => $bagian] : []))
                ->with('error', $reason);
        }

        UjianPraktik::start($praktik, $student->id, $exam_session_id, $bagian);

        return redirect()->route('student.praktik.confirmation', ['exam_session_id' => $exam_session_id] + ($bagian > 1 ? ['bagian' => $bagian] : []));
    }

    /** Unduh template Ujian Praktik/Keterampilan sesi (per bagian; hanya peserta yang terdaftar di sesi). */
    public function template(Request $request, int $exam_session_id)
    {
        $student = auth()->guard('student')->user()->load('classroom');
        $bagian  = $request->integer('bagian', 1);
        $praktik = UjianPraktik::examFor($exam_session_id, $bagian);

        abort_unless($student->requiresTugasFor($exam_session_id) && $praktik, 404);
        $this->abortUnlessEnrolled($exam_session_id);
        abort_unless($praktik->praktik_template_path, 404, 'Template belum tersedia.');
        abort_unless(
            UjianPraktik::materialsOpen($praktik, $student->id, $exam_session_id, $bagian),
            403,
            'Mulai Ujian Praktik/Keterampilan terlebih dahulu, atau waktunya sudah habis.'
        );

        return AnswerFile::download($praktik->praktik_template_path, $praktik->praktik_template_name);
    }

    public function store(Request $request)
    {
        $request->validate([
            'exam_session_id' => ['required', 'integer', 'exists:exam_sessions,id'],
            'bagian'          => ['nullable', 'integer', 'min:1'],
            'file'            => AnswerFile::rules(),
        ], AnswerFile::messages());

        $student = auth()->guard('student')->user()->load('classroom');

        $sessionId = (int) $request->exam_session_id;

        abort_unless($student->requiresTugasFor($sessionId), 403);
        $bagian    = $request->integer('bagian', 1);

        $this->abortUnlessEnrolled($sessionId);

        // Bagian harus ada di sesi (Upload Tugas biasa hanya bagian 1)
        abort_unless(array_key_exists($bagian, UjianPraktik::tugasStatus($sessionId, $student->id)['parts']), 404);

        $praktik = UjianPraktik::examFor($sessionId, $bagian);
        if ($reason = UjianPraktik::uploadBlockedReason($praktik, $student->id, $sessionId, $bagian)) {
            abort(403, $reason);
        }

        $task = StudentTask::storeUpload($this->studentId(), $sessionId, $request->file('file'), $bagian);

        // Halaman tugas mengunggah lewat XHR → kembalikan data berkas (untuk pratinjau tanpa memuat ulang halaman)
        if ($request->expectsJson()) {
            return response()->json(['file' => $this->fileProps($task)]);
        }

        return back()->with('success', 'Tugas berhasil diunggah.');
    }

    /**
     * Pratinjau hasil unggahan peserta sendiri (PDF, gambar, DOCX, XLSX) — untuk memastikan berkas yang diunggah benar.
     * Tidak dibatasi waktu ujian: hanya membaca berkas milik peserta itu.
     */
    public function previewUpload(Request $request, int $exam_session_id)
    {
        $task = StudentTask::where('student_id', $this->studentId())
            ->where('exam_session_id', $exam_session_id)
            ->where('bagian', $request->integer('bagian', 1))
            ->firstOrFail();

        // ?unduh=1 → unduh berkas apa adanya (juga untuk tipe yang tidak bisa dipratinjau: xlsx, zip, rar, …)
        return $request->boolean('unduh')
            ? AnswerFile::download($task->file_path, $task->original_filename)
            : AnswerFile::preview($task->file_path, $task->original_filename);
    }

    /** Berkas unggahan untuk halaman peserta: nama, ukuran, waktu, dan apakah bisa dipratinjau di browser. */
    private function fileProps(StudentTask $task): array
    {
        return [
            'name'        => $task->original_filename,
            'size'        => $task->file_size,
            'uploaded_at' => $task->uploaded_at,
            'type'        => AnswerFile::extension($task->file_path),
            'previewable' => AnswerFile::previewable($task->file_path),
        ];
    }

    /** Bagian yang dibuka: ?bagian bila ada di sesi, selain itu bagian pertama yang belum selesai. */
    private function bagian(Request $request, array $status): int
    {
        $requested = $request->integer('bagian');
        if ($requested && isset($status['parts'][$requested])) {
            return $requested;
        }

        foreach ($status['parts'] as $bagian => $part) {
            if (! $part['done']) {
                return $bagian;
            }
        }

        return array_key_first($status['parts']);
    }

    private function abortUnlessEnrolled(int $sessionId): void
    {
        abort_unless(
            ExamGroup::where('student_id', $this->studentId())->where('exam_session_id', $sessionId)->exists(),
            403,
            'Anda tidak terdaftar pada sesi ini.'
        );
    }
}
