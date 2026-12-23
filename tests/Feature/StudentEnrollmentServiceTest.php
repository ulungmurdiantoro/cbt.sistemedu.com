<?php

namespace Tests\Feature;

use App\Models\AsesorAssignment;
use App\Models\AssessmentApplication;
use App\Models\ExamGroup;
use App\Models\Participant;
use App\Models\User;
use App\Services\StudentEnrollmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesExamFixtures;
use Tests\TestCase;

class StudentEnrollmentServiceTest extends TestCase
{
    use RefreshDatabase;
    use CreatesExamFixtures;

    private StudentEnrollmentService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(StudentEnrollmentService::class);
    }

    private function application(): AssessmentApplication
    {
        $classroom = $this->makeClassroom();
        $classroom->forceFill(['kode_skema' => 'SKM-01-K3U-2024'])->save();

        $pg      = $this->makeExam($classroom);
        $esai    = $this->makeExam($classroom, 'Essay');
        $session = $this->makeSession($pg, $esai);

        $participant = Participant::forceCreate([
            'name'     => 'Budi',
            'email'    => Str::random(8) . '@example.com',
            'password' => bcrypt('x'),
        ]);

        return AssessmentApplication::forceCreate([
            'code'            => 'APP-' . Str::random(6),
            'participant_id'  => $participant->id,
            'classroom_id'    => $classroom->id,
            'exam_session_id' => $session->id,
            'kode_batch'      => '07',
        ]);
    }

    public function test_approve_flow_creates_sequential_student_and_enrolls_in_both_exams(): void
    {
        $app = $this->application();

        $student = $this->service->findOrCreateStudent($app);
        $group   = $this->service->enroll($student->id, $app->examSession);

        $this->assertSame('K3U.07.' . now()->year . '.00001', $student->no_participant);
        $this->assertSame(2, ExamGroup::where('student_id', $student->id)->count());
        $this->assertSame($app->examSession->exam_id_pg, $group->exam_id);

        // Permohonan kedua untuk skema yang sama memakai akun yang sama.
        $this->assertTrue($this->service->findOrCreateStudent($app)->is($student));
    }

    public function test_reissue_moves_asesor_assignment_to_new_student(): void
    {
        $app     = $this->application();
        $old     = $this->service->findOrCreateStudent($app);
        $app->update(['student_id' => $old->id, 'exam_group_id' => $this->service->enroll($old->id, $app->examSession)->id]);

        $asesor = User::forceCreate(['users_code' => 'A1', 'name' => 'A', 'email' => 'a@example.com', 'password' => 'x']);
        AsesorAssignment::forceCreate(['user_id' => $asesor->id, 'exam_session_id' => $app->exam_session_id, 'student_id' => $old->id]);
        $honorPk = \App\Models\PkHonorItem::create(['honor_payment_id' => 1, 'exam_session_id' => $app->exam_session_id, 'student_id' => $old->id]);

        $new = $this->service->reissue($app->fresh(), 'kartu hilang', $asesor->id);

        $this->assertFalse((bool) $old->fresh()->is_active);
        $this->assertSame('K3U.07.' . now()->year . '.00002', $new->no_participant);
        $this->assertSame($new->id, $app->fresh()->student_id);
        $this->assertSame(0, ExamGroup::where('student_id', $old->id)->count());
        $this->assertSame($new->id, AsesorAssignment::first()->student_id);
        $this->assertSame($new->id, $honorPk->fresh()->student_id);
    }

    /** Kode Batch sesi dibetulkan (07 → 007): nomor baru & reissue memakai batch sesi, nomor lama disamakan lewat perintah. */
    public function test_no_peserta_follows_session_batch_after_correction(): void
    {
        $year = now()->year;
        $app = $this->application();
        $app->examSession->update(['kode_batch' => '07']);
        $old = $this->service->findOrCreateStudent($app);
        $app->update(['student_id' => $old->id, 'exam_group_id' => $this->service->enroll($old->id, $app->examSession)->id]);
        $this->assertSame("K3U.07.{$year}.00001", $old->no_participant);

        // Admin membetulkan Kode Batch sesi → permohonan ikut
        $admin = User::forceCreate(['users_code' => 'ADM', 'name' => 'Admin', 'email' => 'adm@example.com', 'password' => 'x']);
        \App\Models\UserRoleAssignment::forceCreate(['user_id' => $admin->id, 'role' => \App\Enums\UserRole::Admin->value]);
        $s = $app->examSession;
        $this->actingAs($admin)->put("/admin/exam_sessions/{$s->id}", [
            'title' => $s->title, 'start_time' => now()->format('Y-m-d H:i'), 'end_time' => now()->addDay()->format('Y-m-d H:i'),
            'konteks_asesmen' => 'Sertifikasi', 'tempat_ujian' => 'Online', 'kode_batch' => '007',
            'exam_id_pg' => $s->exam_id_pg, 'exam_id_esai' => $s->exam_id_esai,
        ])->assertSessionHasNoErrors();
        $this->assertSame('007', $app->fresh()->kode_batch);

        // Nomor lama disamakan: urut tetap; dry-run tidak menyimpan & tidak mengirim email
        \Illuminate\Support\Facades\Mail::fake();
        $this->artisan('no-peserta:samakan-batch', ['sesi' => [$s->id], '--dry-run' => true, '--kirim-email' => true])
            ->expectsOutputToContain('akan dikirim ke')
            ->assertSuccessful();
        $this->assertSame("K3U.07.{$year}.00001", $old->fresh()->no_participant);
        \Illuminate\Support\Facades\Mail::assertNothingSent();

        $this->artisan('no-peserta:samakan-batch', ['sesi' => [$s->id], '--kirim-email' => true])
            ->expectsOutputToContain("K3U.007.{$year}.00001")
            ->assertSuccessful();
        $this->assertSame("K3U.007.{$year}.00001", $old->fresh()->no_participant);
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\NoPesertaChangedMail::class, fn ($mail) =>
            $mail->hasTo($app->participant->email)
            && $mail->oldNumber === "K3U.07.{$year}.00001"
            && $mail->newNumber === "K3U.007.{$year}.00001");
        $html = (new \App\Mail\NoPesertaChangedMail($app->fresh(), "K3U.07.{$year}.00001", "K3U.007.{$year}.00001"))->render();
        $this->assertStringContainsString("K3U.007.{$year}.00001", $html);
        $this->assertStringContainsString('Nomor lama sudah tidak dapat dipakai', $html);

        // Reissue memakai Kode Batch sesi
        $new = $this->service->reissue($app->fresh(), 'nomor batch salah', $admin->id);
        $this->assertSame("K3U.007.{$year}.00002", $new->no_participant);

        // Yang sudah Final tidak diubah
        $s->update(['kode_batch' => '070']);
        \App\Models\ParticipantResult::forceCreate(['exam_session_id' => $s->id, 'student_id' => $new->id, 'is_finalized' => true]);
        $this->artisan('no-peserta:samakan-batch', ['sesi' => [$s->id]])->expectsOutputToContain('dilewati: sudah Final')->assertSuccessful();
        $this->assertSame("K3U.007.{$year}.00002", $new->fresh()->no_participant);
    }

    public function test_move_to_session_is_blocked_once_exam_activity_exists(): void
    {
        $app     = $this->application();
        $student = $this->service->findOrCreateStudent($app);
        $app->update(['student_id' => $student->id]);
        $this->service->enroll($student->id, $app->examSession);

        $this->assertFalse($this->service->hasExamActivity($app));

        $this->enroll($student, $app->examSession->examPg, $app->examSession); // membuat grade

        $this->assertTrue($this->service->hasExamActivity($app->fresh()));
    }
}
