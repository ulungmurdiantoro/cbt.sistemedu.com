<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\ExamSession;
use App\Models\ParticipantResult;
use App\Models\User;
use App\Models\UserRoleAssignment;
use App\Services\DocumentGeneratorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesExamFixtures;
use Tests\TestCase;

/**
 * Rekap Hasil → Laporan Nilai → "SK & Sertifikat semua peserta (ZIP)".
 */
class SkSertifikatArchiveTest extends TestCase
{
    use RefreshDatabase;
    use CreatesExamFixtures;

    private ExamSession $session;
    private User $admin;
    /** @var array<int, string> dokumen yang dibuat: "sk|NP-001|kan" */
    private array $made = [];

    protected function setUp(): void
    {
        parent::setUp();

        $classroom     = $this->makeClassroom();
        $exam          = $this->makeExam($classroom);
        $this->session = $this->makeSession($exam);

        // PDF asli (mPDF) tidak perlu di sini — cukup catat dokumen & varian KAN yang diminta
        $this->mock(DocumentGeneratorService::class, function ($mock) {
            $mock->shouldReceive('skPdf')->andReturnUsing(fn ($r, $kan) => $this->made('sk', $r, $kan));
            $mock->shouldReceive('sertifikatPdf')->andReturnUsing(fn ($r, $kan) => $this->made('sertifikat', $r, $kan));
        });

        $this->admin = User::forceCreate(['users_code' => 'U-' . Str::random(6), 'name' => 'Admin',
            'email' => Str::random(8) . '@example.com', 'password' => bcrypt('password')]);
        UserRoleAssignment::forceCreate(['user_id' => $this->admin->id, 'role' => UserRole::Admin->value]);

        $rows = [
            // No. Peserta, keputusan, final, nomor SK, dikirim dengan KAN, terdaftar
            ['NP-002', 'LULUS', true, '2/SK', true, true],
            ['NP-001', 'LULUS', true, '1/SK', false, true],
            ['NP-003', 'TIDAK_LULUS', true, null, false, true],    // hanya SP
            ['NP-004', 'LULUS', false, null, false, true],         // belum final
            ['NP-005', 'LULUS', true, '5/SK', false, false],       // sudah dikeluarkan dari sesi
        ];
        foreach ($rows as [$no, $keputusan, $final, $sk, $kan, $enrolled]) {
            $student = $this->makeStudent($classroom);
            $student->forceFill(['no_participant' => $no, 'name' => "Peserta {$no}"])->save();
            if ($enrolled) {
                $this->enroll($student, $exam, $this->session);
            }
            ParticipantResult::forceCreate([
                'exam_session_id' => $this->session->id, 'student_id' => $student->id, 'nilai_akhir' => 80,
                'keputusan' => $keputusan, 'is_finalized' => $final, 'sk_number' => $sk, 'with_kan' => $kan,
            ]);
        }
    }

    private function made(string $type, ParticipantResult $result, bool $kan): string
    {
        $this->made[] = "{$type}|{$result->student->no_participant}|" . ($kan ? 'kan' : 'tanpa');

        return "%PDF {$type}";
    }

    /** @return array<int, string> nama entri ZIP */
    private function entries(string $file): array
    {
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($file) === true);
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }
        $zip->close();
        unlink($file);   // deleteFileAfterSend tidak berjalan di test

        return $names;
    }

    public function test_zip_berisi_sk_dan_sertifikat_peserta_lulus_final_sesuai_varian_yang_dikirim(): void
    {
        $response = $this->actingAs($this->admin)->get("/admin/results/{$this->session->id}/sk-sertifikat")->assertOk();

        $this->assertStringContainsString('SK & Sertifikat - ', $response->headers->get('content-disposition'));
        $this->assertSame([
            'SK/SK NP-001 - Peserta NP-001.pdf',
            'Sertifikat/Sertifikat NP-001 - Peserta NP-001.pdf',
            'SK/SK NP-002 - Peserta NP-002.pdf',
            'Sertifikat/Sertifikat NP-002 - Peserta NP-002.pdf',
        ], $this->entries($response->getFile()->getPathname()));
        // Tanpa ?kan: varian KAN masing-masing peserta (with_kan)
        $this->assertSame(['sk|NP-001|tanpa', 'sertifikat|NP-001|tanpa', 'sk|NP-002|kan', 'sertifikat|NP-002|kan'], $this->made);
    }

    public function test_kan_bisa_dipaksa(): void
    {
        $response = $this->actingAs($this->admin)->get("/admin/results/{$this->session->id}/sk-sertifikat?kan=1")->assertOk();

        $this->assertStringContainsString('dengan KAN', $response->headers->get('content-disposition'));
        $this->assertSame(['sk|NP-001|kan', 'sertifikat|NP-001|kan', 'sk|NP-002|kan', 'sertifikat|NP-002|kan'], $this->made);

        unlink($response->getFile()->getPathname());

        $this->made = [];
        $response = $this->actingAs($this->admin)->get("/admin/results/{$this->session->id}/sk-sertifikat?kan=0")->assertOk();
        unlink($response->getFile()->getPathname());
        $this->assertSame(['sk|NP-001|tanpa', 'sertifikat|NP-001|tanpa', 'sk|NP-002|tanpa', 'sertifikat|NP-002|tanpa'], $this->made);
    }

    public function test_sesi_tanpa_peserta_lulus_final_404(): void
    {
        ParticipantResult::where('exam_session_id', $this->session->id)->update(['is_finalized' => false]);

        $this->actingAs($this->admin)->get("/admin/results/{$this->session->id}/sk-sertifikat")->assertNotFound();
    }
}
