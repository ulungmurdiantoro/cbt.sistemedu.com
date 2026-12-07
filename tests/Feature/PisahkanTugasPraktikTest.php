<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Exam;
use App\Models\StudentPraktikAttempt;
use App\Models\StudentTask;
use App\Models\User;
use App\Models\UserRoleAssignment;
use App\Support\UjianPraktik;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesExamFixtures;
use Tests\TestCase;

/**
 * Ujian Praktik ditambahkan ke sesi setelah peserta mengunggah Upload Tugas biasa (LIM sesi #100):
 * tugas lama dipisahkan (bagian 0, tidak dinilai, tetap bisa dibuka) supaya peserta bisa mengerjakan praktik.
 */
class PisahkanTugasPraktikTest extends TestCase
{
    use RefreshDatabase, CreatesExamFixtures;

    public function test_tugas_lama_dipisahkan_dan_praktik_bisa_dimulai(): void
    {
        $this->withoutVite();
        Storage::fake('private');
        $classroom = $this->makeClassroom('LIM');
        $pg = $this->makeExam($classroom);
        $session = $this->makeSession($pg);
        $session->forceFill(['end_time' => now()->addDay()])->save();
        [$lama, $sudahPraktik] = [$this->makeStudent($classroom), $this->makeStudent($classroom)];
        foreach ([$lama, $sudahPraktik] as $s) {
            $this->enroll($s, $pg, $session);
        }
        $task = fn ($student, $name) => StudentTask::forceCreate(['student_id' => $student->id, 'exam_session_id' => $session->id,
            'bagian' => 1, 'file_path' => "student_tasks/{$name}", 'original_filename' => $name, 'file_size' => 3, 'uploaded_at' => now()->subDays(2)]);
        Storage::disk('private')->put('student_tasks/Tugas Mandiri.zip', 'zip');
        $task($lama, 'Tugas Mandiri.zip');

        // Sesi belum memakai Ujian Praktik → ditolak
        $this->artisan('tugas:pisahkan-praktik', ['sesi' => $session->id])->expectsOutputToContain('belum memakai')->assertFailed();

        $praktik = Exam::forceCreate([
            'exams_code' => 'EX-PRK', 'classroom_id' => $classroom->id, 'title' => 'LIM - Ujian Praktik/Keterampilan V2',
            'type' => Exam::TYPE_PRAKTIK, 'duration' => 120, 'random_question' => 'N', 'random_answer' => 'N', 'show_answer' => 'N',
            'description' => '-', 'praktik_panduan' => 'Panduan', 'praktik_template_path' => 'praktik_templates/x.zip',
        ]);
        $session->forceFill(['exam_id_praktik' => $praktik->id])->save();
        StudentPraktikAttempt::forceCreate(['student_id' => $sudahPraktik->id, 'exam_session_id' => $session->id, 'bagian' => 1,
            'exam_id' => $praktik->id, 'started_at' => now()->subMinutes(30), 'durasi' => 120]);
        $task($sudahPraktik, 'hasil praktik.xlsx');

        // Sebelum dipisahkan: tugas lama terbaca sebagai hasil praktik
        $this->assertTrue(UjianPraktik::tugasStatus($session->id, $lama->id)['parts'][1]['uploaded']);

        $this->artisan('tugas:pisahkan-praktik', ['sesi' => $session->id, '--dry-run' => true])
            ->expectsOutputToContain('1 unggahan dipisahkan')->assertSuccessful();
        $this->assertSame(0, StudentTask::where('bagian', 0)->count());

        $this->artisan('tugas:pisahkan-praktik', ['sesi' => $session->id])->assertSuccessful();

        $this->assertSame(0, (int) StudentTask::where('student_id', $lama->id)->value('bagian'));
        $this->assertSame(1, (int) StudentTask::where('student_id', $sudahPraktik->id)->value('bagian'));   // hasil praktik tidak diubah
        Storage::disk('private')->assertExists('student_tasks/Tugas Mandiri.zip');
        $status = UjianPraktik::tugasStatus($session->id, $lama->id)['parts'][1];
        $this->assertFalse($status['uploaded']);
        $this->assertFalse($status['done']);

        // Peserta bisa mulai praktik; tugas lama tetap ada di bagian 0
        $this->actingAsStudent($lama)->post("/student/tugas/{$session->id}/mulai")->assertRedirect();
        $this->assertTrue(UjianPraktik::tugasStatus($session->id, $lama->id)['parts'][1]['started']);

        // Admin tetap bisa membuka tugas lama (?bagian=0) dengan label "sebelum Ujian Praktik"
        $admin = User::forceCreate(['users_code' => 'U-' . Str::random(6), 'name' => 'Admin', 'email' => Str::random(8) . '@example.com',
            'password' => bcrypt('password')]);
        UserRoleAssignment::forceCreate(['user_id' => $admin->id, 'role' => UserRole::Admin->value]);
        $this->actingAs($admin)->get("/admin/results/{$session->id}/tugas/{$lama->id}?bagian=0")
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('tugas.original_filename', 'Tugas Mandiri.zip')
                ->where('tugas.part_title', StudentTask::LABEL_SEBELUM_PRAKTIK));

        // Dijalankan ulang: tidak ada yang dipindah dua kali
        $this->artisan('tugas:pisahkan-praktik', ['sesi' => $session->id])->expectsOutputToContain('0 unggahan dipisahkan')->assertSuccessful();
    }
}
