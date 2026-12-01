<?php

namespace App\Http\Controllers\Student;

use Carbon\Carbon;
use App\Models\Grade;
use App\Models\Answer;
use App\Models\Question;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ExamController extends BaseExamController
{
    public function confirmation($id)
    {
        $exam_group = $this->examGroup((int) $id);

        if ($redirect = $this->tugasRedirectIfRequired($exam_group)) {
            return $redirect;
        }

        $grade = $this->currentGrade($exam_group->exam->id, $exam_group->exam_session->id);

        return inertia('Student/Exams/Confirmation', [
            'lock'       => $this->confirmationLock($exam_group, $grade),
            'exam_group' => $exam_group,
            'grade'      => $grade,
        ]);
    }

    public function startExam($id)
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
            return redirect()->route('student.exams.show', ['id' => $exam_group->id, 'page' => 1]);
        }

        $grade->start_time = Carbon::now();
        $grade->save();

        $questions = $exam_group->exam->random_question == 'Y'
            ? Question::where('exam_id', $exam_group->exam->id)->inRandomOrder()->get()
            : Question::where('exam_id', $exam_group->exam->id)->get();

        $question_order = 1;

        foreach ($questions as $question) {
            $options = [1, 2];
            if (!empty($question->option_3)) $options[] = 3;
            if (!empty($question->option_4)) $options[] = 4;
            if (!empty($question->option_5)) $options[] = 5;

            if ($exam_group->exam->random_answer == 'Y') {
                shuffle($options);
            }

            $answer = Answer::where('student_id', $this->studentId())
                ->where('exam_id', $exam_group->exam->id)
                ->where('exam_session_id', $exam_group->exam_session->id)
                ->where('question_id', $question->id)
                ->first();

            if ($answer) {
                $answer->question_order = $question_order;
                $answer->save();
            } else {
                Answer::create([
                    'answers_code'    => 'answ-' . Str::ulid(),
                    'exam_id'         => $exam_group->exam->id,
                    'exam_session_id' => $exam_group->exam_session->id,
                    'question_id'     => $question->id,
                    'student_id'      => $this->studentId(),
                    'question_order'  => $question_order,
                    'answer_order'    => implode(',', $options),
                    'answer'          => 0,
                    'is_correct'      => 'N',
                ]);
            }

            $question_order++;
        }

        return redirect()->route('student.exams.show', [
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

        $all_questions = Answer::with(['question' => $this->questionForStudent()])
            ->where('student_id', $this->studentId())
            ->where('exam_id', $exam_group->exam->id)
            ->where('exam_session_id', $exam_group->exam_session->id)
            ->orderBy('question_order', 'ASC')
            ->get()
            ->each->makeHidden('is_correct');

        $question_answered = Answer::where('student_id', $this->studentId())
            ->where('exam_id', $exam_group->exam->id)
            ->where('exam_session_id', $exam_group->exam_session->id)
            ->where('answer', '!=', 0)
            ->count();

        $question_active = Answer::with(['question' => $this->questionForStudent(), 'question.exam'])
            ->where('student_id', $this->studentId())
            ->where('exam_id', $exam_group->exam->id)
            ->where('exam_session_id', $exam_group->exam_session->id)
            ->where('question_order', $page)
            ->first()
            ?->makeHidden('is_correct');

        $answer_order = $question_active ? explode(',', $question_active->answer_order) : [];

        $grade = $this->currentGrade($exam_group->exam->id, $exam_group->exam_session->id);

        if (!$grade || $grade->end_time) {
            return redirect()->route('student.exams.resultExam', $exam_group->id);
        }

        $duration = $this->gradeForTimer($grade);

        return inertia('Student/Exams/Show', [
            'id'                => (int) $id,
            'page'              => (int) $page,
            'exam_group'        => $exam_group,
            'all_questions'     => $all_questions,
            'question_answered' => $question_answered,
            'question_active'   => $question_active,
            'answer_order'      => $answer_order,
            'duration'          => $duration,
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

        if (!$this->acceptsAnswers($grade)) {
            return redirect()->back()->with('error', 'Waktu ujian sudah habis atau ujian telah diakhiri.');
        }

        $this->syncDuration($grade, $request->duration);

        $question = Question::where('exam_id', $grade->exam_id)->find($request->question_id);
        $result   = ($question && $question->answer == $request->answer) ? 'Y' : 'N';

        $answer = Answer::where('exam_id', $request->exam_id)
            ->where('exam_session_id', $request->exam_session_id)
            ->where('student_id', $this->studentId())
            ->where('question_id', $request->question_id)
            ->first();

        if ($answer) {
            $answer->answer     = $request->answer;
            $answer->is_correct = $result;
            $answer->save();
        }

        return redirect()->back();
    }

    /** Tandai / lepas "ragu-ragu" pada satu soal (JSON). Hanya penanda navigasi peserta, tidak memengaruhi nilai. */
    public function toggleRagu(Request $request)
    {
        $request->validate([
            'exam_id'         => ['required', 'integer'],
            'exam_session_id' => ['required', 'integer'],
            'question_id'     => ['required', 'integer'],
            'ragu'            => ['required', 'boolean'],
        ]);

        $grade = $this->currentGrade((int) $request->exam_id, (int) $request->exam_session_id);

        if (! $this->acceptsAnswers($grade)) {
            return response()->json(['message' => 'Waktu ujian sudah habis atau ujian telah diakhiri.'], 422);
        }

        $answer = Answer::where('exam_id', $grade->exam_id)
            ->where('exam_session_id', $grade->exam_session_id)
            ->where('student_id', $this->studentId())
            ->where('question_id', (int) $request->question_id)
            ->firstOrFail();

        $answer->ragu = $request->boolean('ragu');
        $answer->save();

        return response()->json(['ragu' => $answer->ragu]);
    }

    public function endExam(Request $request)
    {
        $grade = $this->currentGrade((int) $request->exam_id, (int) $request->exam_session_id);

        if (!$grade) {
            return redirect()->route('student.dashboard');
        }

        // Sudah diakhiri sebelumnya: jangan timpa waktu selesai & nilai.
        if ($grade->end_time) {
            return redirect()->route('student.exams.resultExam', $request->exam_group_id);
        }

        $count_answer   = Answer::where('exam_id', $request->exam_id)
            ->where('exam_session_id', $request->exam_session_id)
            ->where('student_id', $this->studentId())
            ->where('is_correct', 'Y')
            ->count();

        $count_question = Question::where('exam_id', $request->exam_id)->count();

        $grade->end_time      = Carbon::now();
        $grade->total_correct = $count_answer;
        $grade->grade         = $count_question > 0 ? round($count_answer / $count_question * 100, 2) : 0;
        $grade->save();

        return redirect()->route('student.exams.resultExam', $request->exam_group_id);
    }

    public function resultExam($exam_group_id)
    {
        $exam_group = $this->examGroup((int) $exam_group_id);

        $grade = $this->currentGrade($exam_group->exam->id, $exam_group->exam_session->id);

        return inertia('Student/Exams/Result', [
            'exam_group' => $exam_group,
            'grade'      => $grade,
        ]);
    }
}
