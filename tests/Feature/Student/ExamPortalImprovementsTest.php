<?php

namespace Tests\Feature\Student;

use App\Models\Answer;
use App\Models\AnswerEssay;
use App\Models\Essay;
use App\Models\Question;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Concerns\CreatesExamFixtures;
use Tests\TestCase;

/**
 * Portal ujian peserta: tanda ragu-ragu (PG & Esai), simpan esai lewat XHR, ping koneksi / sesi berakhir,
 * dan pratinjau berkas unggahan sendiri.
 */
class ExamPortalImprovementsTest extends TestCase
{
    use RefreshDatabase;
    use CreatesExamFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function pgStarted(): array
    {
        $classroom = $this->makeClassroom();
        $exam      = $this->makeExam($classroom);
        $session   = $this->makeSession($exam);
        $student   = $this->makeStudent($classroom);
        [$group, $grade] = $this->enroll($student, $exam, $session);
        $question = Question::forceCreate(['exam_id' => $exam->id, 'question' => 'Soal 1', 'option_1' => 'A', 'option_2' => 'B', 'answer' => 1]);

        $this->actingAsStudent($student);
        $this->get("/student/exam-start/{$group->id}");

        return compact('exam', 'session', 'student', 'group', 'grade', 'question');
    }

    private function essayStarted(): array
    {
        $classroom = $this->makeClassroom();
        $exam      = $this->makeExam($classroom, 'Essay');
        $session   = $this->makeSession($exam);
        $student   = $this->makeStudent($classroom);
        [$group, $grade] = $this->enroll($student, $exam, $session);
        $essay = Essay::forceCreate(['exam_id' => $exam->id, 'essays_code' => 'E-' . Str::random(6), 'question' => 'Jelaskan', 'answer' => '-']);

        $this->actingAsStudent($student);
        $this->get("/student/essay-start/{$group->id}");

        return compact('exam', 'session', 'student', 'group', 'grade', 'essay');
    }

    public function test_pg_ragu_is_saved_and_shown_but_rejected_after_exam_ends(): void
    {
        $ctx  = $this->pgStarted();
        $body = ['exam_id' => $ctx['exam']->id, 'exam_session_id' => $ctx['session']->id, 'question_id' => $ctx['question']->id, 'ragu' => true];

        $this->postJson('/student/exam-ragu', $body)->assertOk()->assertJson(['ragu' => true]);
        $this->assertTrue(Answer::where('question_id', $ctx['question']->id)->first()->ragu);

        $this->get("/student/exam/{$ctx['group']->id}/1")
            ->assertInertia(fn (Assert $page) => $page->where('all_questions.0.ragu', true));

        $this->post('/student/exam-end', ['exam_group_id' => $ctx['group']->id, 'exam_id' => $ctx['exam']->id, 'exam_session_id' => $ctx['session']->id]);
        $this->postJson('/student/exam-ragu', ['ragu' => false] + $body)->assertStatus(422);
        $this->assertTrue(Answer::where('question_id', $ctx['question']->id)->first()->ragu);
    }

    public function test_essay_answer_saves_over_xhr_and_ragu_toggles(): void
    {
        $ctx  = $this->essayStarted();
        $base = ['exam_id' => $ctx['exam']->id, 'exam_session_id' => $ctx['session']->id, 'essay_id' => $ctx['essay']->id];

        $this->postJson('/student/essay-answer', $base + ['answer' => '<p>Jawaban</p>', 'duration' => 1_000_000])
            ->assertOk()->assertJson(['saved' => true]);
        $this->assertSame('<p>Jawaban</p>', AnswerEssay::where('essay_id', $ctx['essay']->id)->value('answer'));

        $this->postJson('/student/essay-ragu', $base + ['ragu' => true])->assertOk()->assertJson(['ragu' => true]);
        $this->assertTrue((bool) AnswerEssay::where('essay_id', $ctx['essay']->id)->value('ragu'));

        // Setelah diakhiri: simpan ditolak dengan 422 (bukan redirect yang terbaca "berhasil")
        $this->post('/student/essay-end', ['exam_group_id' => $ctx['group']->id] + $base);
        $this->postJson('/student/essay-answer', $base + ['answer' => '<p>Ubah</p>'])->assertStatus(422);
        $this->assertSame('<p>Jawaban</p>', AnswerEssay::where('essay_id', $ctx['essay']->id)->value('answer'));
    }

    public function test_essay_answer_rejected_over_inertia_returns_error_bag(): void
    {
        $ctx  = $this->essayStarted();
        $base = ['exam_id' => $ctx['exam']->id, 'exam_session_id' => $ctx['session']->id, 'essay_id' => $ctx['essay']->id];
        $this->post('/student/essay-end', ['exam_group_id' => $ctx['group']->id] + $base);

        $this->post('/student/essay-answer', $base + ['answer' => '<p>Ubah</p>'])->assertSessionHasErrors('answer');
    }

    public function test_ping_keeps_session_and_expired_session_returns_401_for_xhr(): void
    {
        $this->getJson('/student/ping')->assertStatus(401);
        $this->postJson('/student/essay-answer', [])->assertStatus(401);
        $this->get('/student/dashboard')->assertRedirect('/');   // halaman biasa tetap dialihkan ke login

        $classroom = $this->makeClassroom();
        $this->actingAsStudent($this->makeStudent($classroom));
        $this->getJson('/student/ping')->assertOk()->assertJson(['ok' => true]);
    }

    public function test_student_can_preview_own_uploaded_task_only(): void
    {
        Storage::fake('private');
        $classroom = $this->makeClassroom('CLO');   // skema wajib Upload Tugas
        $exam      = $this->makeExam($classroom);
        $session   = $this->makeSession($exam);
        $student   = $this->makeStudent($classroom);
        $this->enroll($student, $exam, $session);
        $this->actingAsStudent($student);

        $this->getJson("/student/tugas/{$session->id}/hasil")->assertNotFound();

        $this->postJson('/student/tugas', [
            'exam_session_id' => $session->id,
            'file'            => UploadedFile::fake()->create('Hasil Tugas.pdf', 20, 'application/pdf'),
        ])->assertOk()->assertJson(['file' => ['name' => 'Hasil Tugas.pdf', 'type' => 'pdf', 'previewable' => true]]);

        $this->get("/student/tugas/{$session->id}/hasil")->assertOk()->assertHeader('Content-Type', 'application/pdf');

        // Peserta lain di sesi yang sama tidak bisa melihat berkas ini
        $other = $this->makeStudent($classroom);
        $this->enroll($other, $exam, $session);
        $this->actingAsStudent($other);
        $this->get("/student/tugas/{$session->id}/hasil")->assertNotFound();
    }

    public function test_student_can_download_own_upload_and_preview_xlsx(): void
    {
        Storage::fake('private');
        $classroom = $this->makeClassroom('CLO');
        $exam      = $this->makeExam($classroom);
        $session   = $this->makeSession($exam);
        $student   = $this->makeStudent($classroom);
        $this->enroll($student, $exam, $session);
        $this->actingAsStudent($student);

        $this->postJson('/student/tugas', [
            'exam_session_id' => $session->id,
            'file'            => UploadedFile::fake()->create('Lembar Kerja.zip', 20, 'application/zip'),
        ])->assertOk()->assertJson(['file' => ['type' => 'zip', 'previewable' => false]]);

        // Pratinjau ditolak, tetapi berkas bisa diunduh apa adanya
        $this->get("/student/tugas/{$session->id}/hasil")->assertStatus(415);
        $this->get("/student/tugas/{$session->id}/hasil?unduh=1")->assertOk()->assertDownload('Lembar Kerja.zip');

        // XLSX dipratinjau di browser (FilePreview → ExcelJS): server mengirim isinya untuk dibaca
        $this->postJson('/student/tugas', [
            'exam_session_id' => $session->id,
            'file'            => UploadedFile::fake()->create('Lembar Kerja.xlsx', 20, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'),
        ])->assertOk()->assertJson(['file' => ['type' => 'xlsx', 'previewable' => true]]);
        $this->get("/student/tugas/{$session->id}/hasil")->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        // Peserta lain tidak bisa mengunduhnya
        $other = $this->makeStudent($classroom);
        $this->enroll($other, $exam, $session);
        $this->actingAsStudent($other);
        $this->get("/student/tugas/{$session->id}/hasil?unduh=1")->assertNotFound();
    }
}
