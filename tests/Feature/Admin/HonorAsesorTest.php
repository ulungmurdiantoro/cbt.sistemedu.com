<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Models\AsesorAssignment;
use App\Models\AsesorHonorPayment;
use App\Models\Exam;
use App\Models\ExamGroup;
use App\Models\ExamSession;
use App\Models\Grade;
use App\Models\InterviewAssessment;
use App\Models\ParticipantResult;
use App\Models\PkHonorItem;
use App\Models\Student;
use App\Models\User;
use App\Models\UserRoleAssignment;
use App\Services\AsesorHonorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Concerns\CreatesExamFixtures;
use Tests\TestCase;

/** Menu Honor Asesor: siapa yang belum dibayar, tandai dibayar, batalkan, dan kunci penugasan. */
class HonorAsesorTest extends TestCase
{
    use RefreshDatabase, CreatesExamFixtures;

    private User $admin;
    private User $budi;
    private Exam $exam;
    private ExamSession $session;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin   = $this->user('Admin', UserRole::Admin);
        $this->budi    = $this->user('Budi', UserRole::Asesor);
        $this->exam    = $this->makeExam($this->makeClassroom());
        $this->session = $this->makeSession($this->exam);
    }

    private function user(string $name, UserRole $role): User
    {
        $user = User::forceCreate([
            'users_code' => 'U-' . Str::random(6),
            'name'       => $name,
            'email'      => Str::random(8) . '@example.com',
            'password'   => 'x',
        ]);
        UserRoleAssignment::forceCreate(['user_id' => $user->id, 'role' => $role->value]);

        return $user;
    }

    private function assign(User $asesor, ?ExamSession $session = null, bool $started = true): Student
    {
        $session ??= $this->session;
        $student = $this->makeStudent($this->exam->classroom);
        $this->enroll($student, $this->exam, $session);
        if ($started) {
            Grade::where('student_id', $student->id)->update(['start_time' => now()]);
        }
        AsesorAssignment::create(['user_id' => $asesor->id, 'exam_session_id' => $session->id, 'student_id' => $student->id]);

        return $student;
    }

    private function rows(string $status)
    {
        return app(AsesorHonorService::class)->rows()->where('status', $status)->values();
    }

    private function pay($rows, array $extra = [])
    {
        return $this->actingAs($this->admin)->from('/admin/honor-asesor')->post('/admin/honor-asesor', $extra + [
            'rows'    => collect($rows)->map(fn ($r) => collect($r)->only('peran', 'user_id', 'sesi_id', 'student_ids')->all())->all(),
            'paid_at' => now()->toDateString(),
        ]);
    }

    public function test_list_shows_unpaid_and_leaves_out_absent_and_removed_participants(): void
    {
        $this->assign($this->budi);
        $this->assign($this->budi);
        $this->assign($this->budi, started: false);                                    // tidak ikut ujian
        $this->assign($this->budi)->update(['is_active' => false]);                    // akun lama hasil reissue
        ExamGroup::where('student_id', $this->assign($this->budi)->id)->delete();      // dikeluarkan dari sesi

        $this->actingAs($this->admin)->get('/admin/honor-asesor')->assertInertia(fn (Assert $page) => $page
            ->component('Admin/HonorAsesor/Index')
            ->has('rows.data', 1)
            ->where('rows.data.0.nama', 'Budi')
            ->where('rows.data.0.peran', 'asesor')
            ->where('rows.data.0.jumlah', 2)
            ->where('rows.data.0.belum_ujian', 1)
            ->where('summary.asesor', 1)
            ->where('summary.pk', 0)
            ->where("totals.asesor-{$this->budi->id}", 2));
    }

    public function test_session_without_any_exam_activity_is_only_in_semua(): void
    {
        $this->assign($this->budi, started: false);

        $this->actingAs($this->admin)->get('/admin/honor-asesor')->assertInertia(fn (Assert $p) => $p->has('rows.data', 0));
        $this->actingAs($this->admin)->get('/admin/honor-asesor?status=semua')
            ->assertInertia(fn (Assert $p) => $p->has('rows.data', 1)->where('rows.data.0.status', 'belum_ujian'));
    }

    /** ID sesi menentukan apakah penilaian dilacak (>= 75). */
    private function sessionWithId(int $id, array $attrs): void
    {
        ExamSession::whereKey($this->session->id)->update($attrs + ['id' => $id]);
        $this->session = ExamSession::findOrFail($id);
    }

    public function test_old_session_follows_its_schedule_instead_of_recorded_scores(): void
    {
        $this->sessionWithId(74, ['has_wawancara' => true, 'end_time' => now()->subDay()]);
        $this->assign($this->budi);

        $row = $this->rows('belum')->sole();
        $this->assertSame([1, 1, true], [$row['jumlah'], $row['selesai'], $row['sesi_lama']]);
    }

    public function test_penilaian_counts_only_participants_the_asesor_finished(): void
    {
        $this->sessionWithId(75, ['has_wawancara' => true]);
        $done = $this->assign($this->budi);
        $this->assign($this->budi);
        InterviewAssessment::forceCreate([
            'exam_session_id' => $this->session->id, 'student_id' => $done->id, 'asesor_id' => $this->budi->id, 'total_nilai' => 80,
        ]);

        $row = $this->rows('belum')->sole();
        $this->assertSame([2, 1], [$row['jumlah'], $row['selesai']]);
        $this->actingAs($this->admin)->get('/admin/honor-asesor?status=siap')->assertInertia(fn (Assert $p) => $p->has('rows.data', 0));
    }

    public function test_pay_late_participant_and_cancel(): void
    {
        $this->assign($this->budi);
        $second = $this->makeSession($this->exam);
        $this->assign($this->budi, $second);

        $this->pay($this->rows('belum'), ['nominal' => 1500000, 'catatan' => 'TRF-1'])->assertSessionHasNoErrors();

        $payment = AsesorHonorPayment::sole();                       // satu transfer untuk dua sesi
        $this->assertSame([1500000, $this->budi->id, $this->admin->id], [$payment->nominal, $payment->user_id, $payment->created_by]);
        $this->assertCount(0, $this->rows('belum'));
        $this->assertSame([2, 2], $this->rows('dibayar')->pluck('payment.jumlah_baris')->all());

        // Peserta tambahan setelah dibayar → hanya dia yang belum dibayar
        $late = $this->assign($this->budi);
        $row  = $this->rows('belum')->sole();
        $this->assertSame(1, $row['jumlah']);
        $this->assertSame([$late->id], $row['student_ids']);

        $this->actingAs($this->admin)->delete("/admin/honor-asesor/{$payment->id}")->assertSessionHasNoErrors();
        $this->assertSame(0, AsesorHonorPayment::count());
        $this->assertSame(3, $this->rows('belum')->sum('jumlah'));
    }

    public function test_bulk_pay_makes_one_payment_per_asesor_without_nominal(): void
    {
        $this->assign($this->budi);
        $this->assign($this->user('Ani', UserRole::Asesor));

        $this->pay($this->rows('belum'), ['nominal' => 100])->assertSessionHasErrors('nominal');
        $this->assertSame(0, AsesorHonorPayment::count());

        $this->pay($this->rows('belum'))->assertSessionHasNoErrors();
        $this->assertSame(2, AsesorHonorPayment::count());
    }

    public function test_stale_page_cannot_pay_twice_or_pay_the_wrong_asesor(): void
    {
        $student = $this->assign($this->budi);
        $stale   = $this->rows('belum');

        // Asesor diganti setelah halaman dibuka
        $ani = $this->user('Ani', UserRole::Asesor);
        AsesorAssignment::where('student_id', $student->id)->update(['user_id' => $ani->id]);
        $this->pay($stale)->assertSessionHasErrors('rows');

        $stale = $this->rows('belum');
        $this->pay($stale)->assertSessionHasNoErrors();
        $this->pay($stale)->assertSessionHasErrors('rows');
        $this->assertSame(1, AsesorHonorPayment::count());
    }

    public function test_paid_assignment_is_locked_until_cancelled(): void
    {
        $paid  = $this->assign($this->budi);
        $this->pay($this->rows('belum'));
        $other = $this->assign($this->budi);
        $ani   = $this->user('Ani', UserRole::Asesor);
        $url   = "/admin/penilaian/{$this->session->id}/penugasan";
        $send  = fn ($paidTo, $otherTo) => $this->actingAs($this->admin)->post($url, ['assignments' => [
            ['student_id' => $other->id, 'user_id' => $otherTo],
            ['student_id' => $paid->id, 'user_id' => $paidTo],
        ]]);
        $asesor = fn (Student $s) => AsesorAssignment::where('student_id', $s->id)->value('user_id');

        // Diganti maupun dikosongkan ditolak, dan tidak ada yang tersimpan sebagian
        $send($ani->id, $ani->id)->assertSessionHasErrors('assignments');
        $send(null, $ani->id)->assertSessionHasErrors('assignments');
        $this->assertSame([$this->budi->id, $this->budi->id], [$asesor($paid), $asesor($other)]);

        // Peserta lain tetap bisa diganti selama yang sudah dibayar tidak berubah
        $send($this->budi->id, $ani->id)->assertSessionHasNoErrors();
        $this->assertSame([$this->budi->id, $ani->id], [$asesor($paid), $asesor($other)]);

        $this->actingAs($this->admin)->get("/admin/exam_sessions/{$this->session->id}")->assertInertia(fn (Assert $page) => $page
            ->where('students', fn ($rows) => collect($rows)->pluck('honor_paid', 'id')->all() == [$paid->id => true, $other->id => false]));
    }

    public function test_paid_records_block_deletion(): void
    {
        $student = $this->assign($this->budi);
        $this->pay($this->rows('belum'));

        foreach (["exam_sessions/{$this->session->id}", "students/{$student->id}", "users/{$this->budi->id}", "classrooms/{$this->exam->classroom_id}"] as $path) {
            $this->actingAs($this->admin)->delete("/admin/{$path}")->assertSessionHasErrors('delete');
        }
        $this->assertSame(1, AsesorAssignment::whereNotNull('honor_payment_id')->count());
    }

    /** Peserta yang ikut ujian di sesi, tanpa asesor; $verifiedBy = PK yang mencentang Verifikasi. */
    private function pesertaPk(?User $verifiedBy = null): Student
    {
        $student = $this->makeStudent($this->exam->classroom);
        $this->enroll($student, $this->exam, $this->session);
        Grade::where('student_id', $student->id)->update(['start_time' => now()]);
        ParticipantResult::create([
            'exam_session_id'     => $this->session->id,
            'student_id'          => $student->id,
            'manager_verified_at' => $verifiedBy ? now() : null,
            'manager_verified_by' => $verifiedBy?->id,
        ]);

        return $student;
    }

    public function test_pk_unpaid_counts_verified_participants_of_the_session(): void
    {
        $pk = $this->user('Citra', UserRole::ManagerSertifikasi);
        $this->pesertaPk();
        $this->assertCount(0, $this->rows('belum'));                 // sesi tanpa PK → tidak ada penerima

        $this->session->update(['pengambil_keputusan_id' => $pk->id]);
        $this->pesertaPk($pk);

        $row = $this->rows('belum')->sole();
        $this->assertSame(['pk', $pk->id, 2, 1], [$row['peran'], $row['user_id'], $row['jumlah'], $row['selesai']]);

        $this->actingAs($this->admin)->get('/admin/honor-asesor?peran=pk')->assertInertia(fn (Assert $p) => $p
            ->has('rows.data', 1)->where('summary.pk', 1)->where('summary.asesor', 0));
        $this->actingAs($this->admin)->get('/admin/honor-asesor?peran=asesor')->assertInertia(fn (Assert $p) => $p->has('rows.data', 0));
    }

    public function test_paid_pk_honor_survives_remidi_and_changed_appointment(): void
    {
        $lama = $this->user('PK Lama', UserRole::ManagerSertifikasi);
        $baru = $this->user('PK Baru', UserRole::ManagerSertifikasi);
        $this->session->update(['pengambil_keputusan_id' => $lama->id]);
        $student = $this->pesertaPk($lama);
        $this->pay($this->rows('belum'))->assertSessionHasNoErrors();

        // Remidi melepas centang PK, lalu penunjukan diganti dan ada peserta baru
        ParticipantResult::where('student_id', $student->id)->update(['manager_verified_at' => null, 'manager_verified_by' => null]);
        $this->session->update(['pengambil_keputusan_id' => $baru->id]);
        $new = $this->pesertaPk();

        $this->assertSame([$lama->id, [$student->id]], [$this->rows('dibayar')->sole()['user_id'], $this->rows('dibayar')->sole()['student_ids']]);
        $this->assertSame([$baru->id, [$new->id]], [$this->rows('belum')->sole()['user_id'], $this->rows('belum')->sole()['student_ids']]);
    }

    public function test_one_transfer_can_cover_asesor_and_pk_of_the_same_person(): void
    {
        $this->session->update(['pengambil_keputusan_id' => $this->budi->id]);
        $this->assign($this->budi);

        $rows = $this->rows('belum');
        $this->assertSame(['asesor', 'pk'], $rows->pluck('peran')->sort()->values()->all());
        $this->pay($rows, ['nominal' => 900000])->assertSessionHasNoErrors();

        $payment = AsesorHonorPayment::sole();
        $this->assertSame(1, PkHonorItem::count());
        $this->assertCount(0, $this->rows('belum'));
        $this->pay($rows)->assertSessionHasErrors('rows');           // tidak bisa dibayar dua kali

        $this->actingAs($this->admin)->delete("/admin/honor-asesor/{$payment->id}");
        $this->assertSame(0, PkHonorItem::count());
        $this->assertCount(2, $this->rows('belum'));
    }

    public function test_paid_pk_honor_blocks_deletion(): void
    {
        $pk = $this->user('Citra', UserRole::ManagerSertifikasi);
        $this->session->update(['pengambil_keputusan_id' => $pk->id]);
        $student = $this->pesertaPk($pk);
        $this->pay($this->rows('belum'));

        foreach (["exam_sessions/{$this->session->id}", "students/{$student->id}", "users/{$pk->id}", "classrooms/{$this->exam->classroom_id}"] as $path) {
            $this->actingAs($this->admin)->delete("/admin/{$path}")->assertSessionHasErrors('delete');
        }
    }

    public function test_only_admin_can_open_and_mark(): void
    {
        $this->assign($this->budi);
        $rows = $this->rows('belum')->all();

        $this->actingAs($this->budi)->get('/admin/honor-asesor')->assertDontSee('HonorAsesor');
        $this->actingAs($this->budi)->post('/admin/honor-asesor', ['rows' => $rows, 'paid_at' => now()->toDateString()]);
        $this->assertSame(0, AsesorHonorPayment::count());
    }
}
