<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Jobs\DistributeResultsJob;
use App\Jobs\SendResultMailJob;
use App\Models\ExamSession;
use App\Models\ParticipantResult;
use App\Models\Student;
use App\Models\User;
use App\Models\UserRoleAssignment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesExamFixtures;
use Tests\TestCase;

/**
 * SK & Sertifikat hanya untuk peserta LULUS — peserta tidak lulus hanya menerima SP.
 */
class SkOnlyForLulusTest extends TestCase
{
    use RefreshDatabase;
    use CreatesExamFixtures;

    private ExamSession $session;
    private Student $lulus;
    private Student $tidakLulus;

    protected function setUp(): void
    {
        parent::setUp();

        $classroom     = $this->makeClassroom();
        $exam          = $this->makeExam($classroom);
        $this->session = $this->makeSession($exam);

        foreach (['lulus' => 'NP-001', 'tidakLulus' => 'NP-002'] as $prop => $no) {
            $student = $this->makeStudent($classroom);
            $student->forceFill(['no_participant' => $no])->save();
            $this->enroll($student, $exam, $this->session);
            $this->{$prop} = $student;
        }
    }

    private function user(UserRole $role): User
    {
        $user = User::forceCreate([
            'users_code' => 'U-' . Str::random(6),
            'name'       => 'User ' . Str::random(4),
            'email'      => Str::random(8) . '@example.com',
            'password'   => bcrypt('password'),
        ]);
        UserRoleAssignment::forceCreate(['user_id' => $user->id, 'role' => $role->value]);

        return $user;
    }

    private function makeResult(Student $student, string $keputusan, array $attributes = []): ParticipantResult
    {
        return ParticipantResult::forceCreate($attributes + [
            'exam_session_id' => $this->session->id,
            'student_id'      => $student->id,
            'nilai_akhir'     => $keputusan === 'LULUS' ? 80 : 40,
            'keputusan'       => $keputusan,
        ]);
    }

    public function test_finalize_gives_sk_number_only_to_lulus(): void
    {
        $pk = $this->user(UserRole::ManagerSertifikasi);
        $ms = $this->user(UserRole::CertificationManager);
        $this->session->update(['pengambil_keputusan_id' => $pk->id]);

        $verified = ['manager_verified_at' => now(), 'manager_verified_by' => $pk->id, 'cert_manager_verified_at' => now()];
        $this->makeResult($this->lulus, 'LULUS', $verified);
        $this->makeResult($this->tidakLulus, 'TIDAK_LULUS', $verified);

        $this->actingAs($ms)->post("/manager-sertifikasi/sertifikasi/{$this->session->id}/finalize")->assertRedirect();

        $lulus = ParticipantResult::where('student_id', $this->lulus->id)->first();
        $this->assertNotNull($lulus->sk_number);
        $this->assertNotNull($lulus->sp_number);

        $gagal = ParticipantResult::where('student_id', $this->tidakLulus->id)->first();
        $this->assertTrue($gagal->is_finalized);
        $this->assertNotNull($gagal->sp_number);
        $this->assertNull($gagal->sk_number);
        $this->assertNull($gagal->sertifikat_number);
    }

    public function test_sk_distribution_skips_tidak_lulus_and_sp_completes_them(): void
    {
        Queue::fake();
        $lulus = $this->makeResult($this->lulus, 'LULUS', ['is_finalized' => true, 'sk_number' => '1/SK', 'sp_number' => '1/SP']);
        $gagal = $this->makeResult($this->tidakLulus, 'TIDAK_LULUS', ['is_finalized' => true, 'sp_number' => '2/SP']);

        (new DistributeResultsJob($this->session->id))->handle();

        Queue::assertPushed(SendResultMailJob::class, 1);
        Queue::assertPushed(SendResultMailJob::class, fn ($job) => $job->participantResultId === $lulus->id);

        // Tidak lulus + SP terkirim = dokumen tuntas; lulus baru tuntas setelah SK terkirim
        $gagal->update(['sp_distributed_at' => now()]);
        $lulus->update(['sp_distributed_at' => now()]);
        $this->assertSame([$gagal->id], ParticipantResult::documentsSent()->pluck('id')->all());
    }

    public function test_admin_cannot_download_sk_for_tidak_lulus_without_number(): void
    {
        $this->makeResult($this->tidakLulus, 'TIDAK_LULUS', ['is_finalized' => true, 'sp_number' => '2/SP']);

        $this->actingAs($this->user(UserRole::Admin))
            ->get("/admin/results/{$this->session->id}/download-sk/{$this->tidakLulus->id}")
            ->assertNotFound();
    }
}
