<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Models\AnswerEssay;
use App\Models\Essay;
use App\Models\Exam;
use App\Models\ExamSession;
use App\Mail\RemidiStartedMail;
use App\Models\Grade;
use App\Models\Participant;
use App\Models\InterviewAssessment;
use App\Models\ParticipantResult;
use App\Models\PraktikScore;
use App\Models\Student;
use App\Models\StudentPraktikAttempt;
use App\Models\StudentTask;
use App\Models\User;
use App\Models\UserRoleAssignment;
use App\Services\RemidiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Concerns\CreatesExamFixtures;
use Tests\TestCase;

/** Remidi per komponen: admin memilih ujian yang diulang per peserta (nilai rendah), komponen lain dipertahankan. */
class RemidiKomponenTest extends TestCase
{
    use RefreshDatabase;
    use CreatesExamFixtures;

    private ExamSession $session;
    private Student $student;
    private Exam $pg;
    private Exam $esai;
    private Exam $praktik;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');

        $classroom     = $this->makeClassroom('K3L');
        $this->pg      = $this->makeExam($classroom);
        $this->esai    = $this->makeExam($classroom, 'Essay');
        $this->praktik = $this->makeExam($classroom, Exam::TYPE_PRAKTIK, 120);
        $this->session = $this->makeSession($this->pg, $this->esai);
        $this->session->forceFill(['has_wawancara' => true, 'exam_id_praktik' => $this->praktik->id])->save();
        $this->student = $this->makeStudent($classroom);

        [, $pgGrade]   = $this->enroll($this->student, $this->pg, $this->session);
        [, $esaiGrade] = $this->enroll($this->student, $this->esai, $this->session);
        $pgGrade->forceFill(['grade' => 62, 'start_time' => now()->subDay(), 'end_time' => now()->subDay()])->save();
        $esaiGrade->forceFill(['start_time' => now()->subDay(), 'end_time' => now()->subDay()])->save();

        $essay = Essay::forceCreate(['essays_code' => 'E-' . Str::random(6), 'exam_id' => $this->esai->id, 'question' => 'Soal', 'answer' => '-']);
        AnswerEssay::forceCreate([
            'answeressays_code' => 'AE-' . Str::random(6), 'exam_id' => $this->esai->id, 'exam_session_id' => $this->session->id,
            'essay_id' => $essay->id, 'student_id' => $this->student->id, 'essay_order' => 1, 'answer_order' => '1',
            'answer' => '<p>Jawaban</p>', 'score' => 50.4,
        ]);

        $asesor = $this->user(UserRole::Asesor);
        InterviewAssessment::create([
            'exam_session_id' => $this->session->id, 'student_id' => $this->student->id, 'asesor_id' => $asesor->id,
            'gaya_wawancara' => 53, 'penguasaan_materi' => 54, 'kemampuan_hadapi_pertanyaan' => 53, 'total_nilai' => 53.33,
        ]);

        $where = ['exam_session_id' => $this->session->id, 'student_id' => $this->student->id, 'bagian' => 1];
        StudentPraktikAttempt::create($where + ['exam_id' => $this->praktik->id, 'started_at' => now()->subDay(), 'durasi' => 120]);
        Storage::disk('private')->put('student_tasks/hasil.pdf', 'pdf');
        StudentTask::forceCreate($where + ['file_path' => 'student_tasks/hasil.pdf', 'original_filename' => 'hasil.pdf', 'file_size' => 3, 'uploaded_at' => now()->subDay()]);
        PraktikScore::create($where + ['score' => 66.78]);

        ParticipantResult::forceCreate([
            'exam_session_id' => $this->session->id, 'student_id' => $this->student->id,
            'nilai_pg' => 62, 'nilai_esai' => 50.4, 'nilai_wawancara' => 53.33, 'nilai_praktik' => 66.78,
            'nilai_akhir' => 57.57, 'keputusan' => 'TIDAK_LULUS', 'is_finalized' => true, 'finalized_at' => now(),
            'sp_number' => 'SP/001', 'sp_distributed_at' => now(), 'attempt' => 1,
        ]);
    }

    private function user(UserRole $role): User
    {
        $user = User::forceCreate([
            'users_code' => 'U-' . Str::random(6),
            'name'       => 'User ' . $role->value,
            'email'      => Str::random(8) . '@example.com',
            'password'   => bcrypt('password'),
        ]);
        UserRoleAssignment::forceCreate(['user_id' => $user->id, 'role' => $role->value]);

        return $user;
    }

    private function grade(Exam $exam): ?Grade
    {
        return Grade::where(['exam_session_id' => $this->session->id, 'student_id' => $this->student->id, 'exam_id' => $exam->id])->first();
    }

    private function hasil(): ParticipantResult
    {
        return ParticipantResult::where('student_id', $this->student->id)->firstOrFail();
    }

    public function test_admin_remedies_only_the_chosen_components(): void
    {
        $admin = $this->user(UserRole::Admin);

        $this->actingAs($admin)
            ->post("/admin/results/{$this->session->id}/remidi/{$this->student->id}", ['komponen' => ['esai', 'wawancara']])
            ->assertRedirect()
            ->assertSessionHas('success');

        // Esai & wawancara dihapus → dikerjakan/dinilai ulang
        $this->assertNull($this->grade($this->esai));
        $this->assertSame(0, AnswerEssay::count());
        $this->assertSame(0, InterviewAssessment::count());

        // PG & praktik dipertahankan
        $this->assertSame(62.0, (float) $this->grade($this->pg)->grade);
        $this->assertSame(1, StudentTask::count());
        $this->assertSame(1, PraktikScore::count());
        Storage::disk('private')->assertExists('student_tasks/hasil.pdf');

        $r = $this->hasil();
        $this->assertSame(2, $r->attempt);
        $this->assertSame(['esai', 'wawancara'], $r->remidi_komponen);
        $this->assertSame($admin->id, $r->remidi_started_by);
        $this->assertSame(57.57, (float) $r->remidi_nilai_awal['akhir']);
        $this->assertSame(50.4, (float) $r->remidi_nilai_awal['esai']);
        $this->assertSame(62.0, $r->nilai_pg);
        $this->assertNull($r->nilai_esai);
        $this->assertNull($r->nilai_wawancara);
        $this->assertFalse($r->is_finalized);
        $this->assertNull($r->keputusan);
        $this->assertNull($r->sp_distributed_at);
        // SP pertama sudah terkirim → nomor lama dicatat, SP remidi diberi nomor baru saat finalisasi
        $this->assertNull($r->sp_number);
        $this->assertSame('SP/001', $r->remidi_nilai_awal['sp_number']);

        // Rekap Hasil menampilkan komponen yang diulang
        $this->actingAs($admin)
            ->get("/admin/results/{$this->session->id}")
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('remidi_komponen.0.key', 'pg')
                ->where('rows', fn ($rows) => collect($rows)->firstWhere('student_id', $this->student->id)['remidi']['labels'] === ['Esai', 'Wawancara']));
    }

    public function test_practical_remedial_reopens_the_part_and_deletes_the_upload(): void
    {
        $this->actingAs($this->user(UserRole::Admin))
            ->post("/admin/results/{$this->session->id}/remidi/{$this->student->id}", ['komponen' => ['praktik_1']])
            ->assertSessionHas('success');

        $this->assertSame(0, StudentPraktikAttempt::count());
        $this->assertSame(0, StudentTask::count());
        $this->assertSame(0, PraktikScore::count());
        Storage::disk('private')->assertMissing('student_tasks/hasil.pdf');
        $this->assertNotNull($this->grade($this->pg));
        $this->assertNotNull($this->grade($this->esai));
        $this->assertSame(['praktik_1'], $this->hasil()->remidi_komponen);
        $this->assertNull($this->hasil()->nilai_praktik);
    }

    public function test_email_notification_is_sent_when_requested(): void
    {
        Mail::fake();
        $participant = Participant::forceCreate(['name' => 'Peserta', 'email' => 'peserta@example.com', 'password' => bcrypt('x')]);
        $this->student->forceFill(['participant_id' => $participant->id])->save();
        $this->session->forceFill(['end_time' => now()->addDays(3)])->save();

        $this->actingAs($this->user(UserRole::Admin))
            ->post("/admin/results/{$this->session->id}/remidi/{$this->student->id}", ['komponen' => ['esai', 'wawancara'], 'kirim_email' => true])
            ->assertSessionHas('success', fn ($pesan) => str_contains($pesan, 'terkirim ke peserta@example.com'));

        Mail::assertSent(RemidiStartedMail::class, function (RemidiStartedMail $mail) {
            $html = $mail->render();

            return $mail->hasTo('peserta@example.com')
                && $mail->diulang === ['Esai', 'Wawancara']
                && $mail->dipertahankan === ['Pilihan Ganda', 'Praktik/Keterampilan']
                && $mail->batas !== null
                && str_contains($html, $this->student->no_participant)
                && str_contains($html, 'wawancara ulang');
        });
    }

    public function test_no_email_without_the_option(): void
    {
        Mail::fake();
        $participant = Participant::forceCreate(['name' => 'Peserta', 'email' => 'peserta@example.com', 'password' => bcrypt('x')]);
        $this->student->forceFill(['participant_id' => $participant->id])->save();

        $this->actingAs($this->user(UserRole::Admin))
            ->post("/admin/results/{$this->session->id}/remidi/{$this->student->id}", ['komponen' => ['pg']]);

        Mail::assertNothingSent();
        $this->assertSame(2, $this->hasil()->attempt);
    }

    public function test_unsent_sp_number_is_reused(): void
    {
        $this->hasil()->update(['sp_distributed_at' => null]);

        $this->actingAs($this->user(UserRole::Admin))
            ->post("/admin/results/{$this->session->id}/remidi/{$this->student->id}", ['komponen' => ['esai']]);

        $this->assertSame('SP/001', $this->hasil()->sp_number);
        $this->assertArrayNotHasKey('sp_number', $this->hasil()->remidi_nilai_awal);
    }

    public function test_invalid_or_empty_choice_is_rejected(): void
    {
        $admin = $this->user(UserRole::Admin);
        $url   = "/admin/results/{$this->session->id}/remidi/{$this->student->id}";

        $this->actingAs($admin)->post($url, ['komponen' => []])->assertSessionHasErrors('komponen');
        $this->actingAs($admin)->post($url, ['komponen' => ['praktik_2']])->assertSessionHasErrors('komponen.0');
        $this->assertSame(1, $this->hasil()->attempt);
    }

    public function test_only_failed_participants_and_only_once(): void
    {
        $admin = $this->user(UserRole::Admin);
        $url   = "/admin/results/{$this->session->id}/remidi/{$this->student->id}";

        $this->hasil()->update(['keputusan' => 'LULUS']);
        $this->actingAs($admin)->post($url, ['komponen' => ['pg']])->assertStatus(422);

        $this->hasil()->update(['keputusan' => 'TIDAK_LULUS', 'attempt' => 2]);
        $this->actingAs($admin)->post($url, ['komponen' => ['pg']])->assertStatus(422);
        $this->assertNotNull($this->grade($this->pg));
    }

    public function test_participant_self_start_keeps_written_exams_default(): void
    {
        app(RemidiService::class)->startRemidi($this->session, $this->student);

        $this->assertNull($this->grade($this->pg));
        $this->assertNull($this->grade($this->esai));
        $this->assertSame(1, InterviewAssessment::count());
        $this->assertSame(1, StudentTask::count());
        $this->assertSame(['pg', 'esai'], $this->hasil()->remidi_komponen);
    }

    public function test_non_admin_cannot_start_remedial(): void
    {
        $this->actingAs($this->user(UserRole::Asesor))
            ->post("/admin/results/{$this->session->id}/remidi/{$this->student->id}", ['komponen' => ['esai']])
            ->assertSessionMissing('success');   // EnsureAdmin mengalihkan non-admin
        $this->assertSame(1, $this->hasil()->attempt);
    }
}
