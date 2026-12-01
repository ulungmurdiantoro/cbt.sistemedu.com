<?php

namespace App\Http\Controllers\Student;

use Carbon\Carbon;
use App\Models\AnswerEssay;
use App\Models\Essay;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class EssayController extends BaseExamController
{
    public function confirmation($id)
    {
        $exam_group = $this->examGroup((int) $id);

        if ($redirect = $this->tugasRedirectIfRequired($exam_group)) {
            return $redirect;
        }

        return inertia('Student/Essays/Confirmation', [
            'lock'       => $this->confirmationLock($exam_group, $this->currentGrade($exam_group->exam_id, $exam_group->exam_session_id)),
            'exam_group' => $exam_group,
            'grade'      => $this->currentGrade($exam_group->exam->id, $exam_group->exam_session->id),
        ]);
    }

    public function startEssay($id)
    {
        $exam_group = $this->examGroup((int) $id);

        if ($redirect = $this->tugasRedirectIfRequired($exam_group)) {
            return $redirect;
        }

        // Satu ujian berjalan per sesi: ujian lain yang sedang berjalan harus diakhiri dulu
        if ($redirect = $this->otherExamRunningRedirect($exam_group)) {
            return $redirect;
        }

        $grade = $this->currentGrade($exam_group->exam->id, $exam_group->exam_session->id);

        if (!$grade || $grade->end_time) {
            return redirect()->route('student.dashboard');
        }

        // Sudah dimulai: lanjutkan tanpa mereset waktu atau mengacak ulang soal.
        if ($grade->start_time) {
            return redirect()->route('student.essays.show', ['id' => $exam_group->id, 'page' => 1]);
        }

        $grade->start_time = Carbon::now();
        $grade->save();

        $essays = $exam_group->exam->random_essay == 'Y'
            ? Essay::where('exam_id', $exam_group->exam->id)->inRandomOrder()->get()
            : Essay::where('exam_id', $exam_group->exam->id)->orderBy('id')->get();

        $essay_order = 1;

        foreach ($essays as $essay) {
            $options = [1];

            if ($exam_group->exam->random_answer == 'Y') {
                shuffle($options);
            }

            $answer = AnswerEssay::where('student_id', $this->studentId())
                ->where('exam_id', $exam_group->exam->id)
                ->where('exam_session_id', $exam_group->exam_session->id)
                ->where('essay_id', $essay->id)
                ->first();

            if ($answer) {
                $answer->essay_order = $essay_order;
                $answer->save();
            } else {
                AnswerEssay::create([
                    'answeressays_code' => 'answess-' . Str::ulid(),
                    'exam_id'           => $exam_group->exam->id,
                    'exam_session_id'   => $exam_group->exam_session->id,
                    'essay_id'          => $essay->id,
                    'student_id'        => $this->studentId(),
                    'essay_order'       => $essay_order,
                    'answer_order'      => implode(',', $options),
                    'answer'            => null,
                    'is_correct'        => 'N',
                ]);
            }

            $essay_order++;
        }

        return redirect()->route('student.essays.show', [
            'id'   => $exam_group->id,
            'page' => 1,
        ]);
    }

    public function show($id, $page)
    {
        $exam_group = $this->examGroup((int) $id);

        if (!$exam_group) {
            return redirect()->route('student.dashboard');
        }

        $grade = $this->currentGrade($exam_group->exam->id, $exam_group->exam_session->id);

        if (!$grade || $grade->end_time) {
            return redirect()->route('student.essays.resultEssay', $exam_group->id);
        }

        $all_essays = AnswerEssay::with(['essay' => $this->essayForStudent()])
            ->where('student_id', $this->studentId())
            ->where('exam_id', $exam_group->exam->id)
            ->where('exam_session_id', $exam_group->exam_session->id)
            ->orderBy('essay_order', 'ASC')
            ->get()
            ->each->makeHidden(AnswerEssay::ASSESSMENT_COLUMNS);

        $essay_answered = AnswerEssay::where('student_id', $this->studentId())
            ->where('exam_id', $exam_group->exam->id)
            ->where('exam_session_id', $exam_group->exam_session->id)
            ->whereNotNull('answer')
            ->count();

        $essay_active = AnswerEssay::with(['essay' => $this->essayForStudent(), 'essay.exam'])
            ->where('student_id', $this->studentId())
            ->where('exam_id', $exam_group->exam->id)
            ->where('exam_session_id', $exam_group->exam_session->id)
            ->where('essay_order', $page)
            ->first()
            ?->makeHidden(AnswerEssay::ASSESSMENT_COLUMNS);

        $answer_order = $essay_active ? explode(',', $essay_active->answer_order) : [];

        return inertia('Student/Essays/Show', [
            'id'             => (int) $id,
            'page'           => (int) $page,
            'exam_group'     => $exam_group,
            'all_essays'     => $all_essays,
            'essay_answered' => $essay_answered,
            'essay_active'   => $essay_active,
            'answer_order'   => $answer_order,
            'duration'       => $this->gradeForTimer($grade),
        ]);
    }

    public function updateDuration(Request $request, $grade_id)
    {
        $grade = $this->ownedGrade((int) $grade_id);

        if ($grade->end_time === null) {
            $this->syncDuration($grade, $request->duration);
        }

        return response()->json(['success' => true]);
    }

    public function answerQuestion(Request $request)
    {
        $grade = $this->currentGrade((int) $request->exam_id, (int) $request->exam_session_id);

        // Halaman esai menyimpan lewat XHR (JSON): simpan manual, simpan saat pindah soal, simpan saat waktu habis.
        if (!$this->acceptsAnswers($grade)) {
            $message = 'Waktu ujian sudah habis atau ujian telah diakhiri.';

            return $request->expectsJson()
                ? response()->json(['message' => $message], 422)
                : redirect()->back()->withErrors(['answer' => $message]);
        }

        $this->syncDuration($grade, $request->duration);

        $answer = AnswerEssay::where('exam_id', $request->exam_id)
            ->where('exam_session_id', $request->exam_session_id)
            ->where('student_id', $this->studentId())
            ->where('essay_id', $request->essay_id)
            ->first();

        if ($answer) {
            $answer->answer = $request->answer;
            $answer->save();
        }

        if ($request->expectsJson()) {
            return $answer
                ? response()->json(['saved' => true])
                : response()->json(['message' => 'Soal tidak ditemukan.'], 404);
        }

        return redirect()->back();
    }

    /** Tandai / lepas "ragu-ragu" pada satu soal esai (JSON). Hanya penanda navigasi peserta, tidak memengaruhi nilai. */
    public function toggleRagu(Request $request)
    {
        $request->validate([
            'exam_id'         => ['required', 'integer'],
            'exam_session_id' => ['required', 'integer'],
            'essay_id'        => ['required', 'integer'],
            'ragu'            => ['required', 'boolean'],
        ]);

        $grade = $this->currentGrade((int) $request->exam_id, (int) $request->exam_session_id);

        if (! $this->acceptsAnswers($grade)) {
            return response()->json(['message' => 'Waktu ujian sudah habis atau ujian telah diakhiri.'], 422);
        }

        $answer = AnswerEssay::where('exam_id', $grade->exam_id)
            ->where('exam_session_id', $grade->exam_session_id)
            ->where('student_id', $this->studentId())
            ->where('essay_id', (int) $request->essay_id)
            ->firstOrFail();

        $answer->ragu = $request->boolean('ragu');
        $answer->save();

        return response()->json(['ragu' => $answer->ragu]);
    }

    public function endEssay(Request $request)
    {
        $grade = $this->currentGrade((int) $request->exam_id, (int) $request->exam_session_id);

        if (!$grade) {
            return redirect()->route('student.dashboard');
        }

        if ($grade->end_time === null) {
            $grade->end_time = Carbon::now();
            $grade->save();
        }

        return redirect()->route('student.essays.resultEssay', $request->exam_group_id);
    }

    public function resultEssay($exam_group_id)
    {
        $exam_group = $this->examGroup((int) $exam_group_id);

        return inertia('Student/Essays/Result', [
            'exam_group' => $exam_group,
            'grade'      => $this->currentGrade($exam_group->exam->id, $exam_group->exam_session->id),
        ]);
    }
}
