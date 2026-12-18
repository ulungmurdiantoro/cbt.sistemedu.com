<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Exports\ExamQuestionsExport;
use App\Models\Essay;
use App\Models\Exam;
use App\Models\Question;
use App\Models\User;
use App\Models\UserRoleAssignment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Tests\Feature\Concerns\CreatesExamFixtures;
use Tests\TestCase;

/** Tombol "Export Excel" di detail ujian: bank soal PG / Esai + kunci sebagai xlsx. */
class ExamQuestionsExportTest extends TestCase
{
    use RefreshDatabase, CreatesExamFixtures;

    private function staff(UserRole $role = UserRole::Admin): User
    {
        $user = User::forceCreate([
            'users_code' => 'U-' . Str::random(6), 'name' => 'Admin',
            'email' => Str::random(8) . '@example.com', 'password' => bcrypt('password'),
        ]);
        UserRoleAssignment::forceCreate(['user_id' => $user->id, 'role' => $role->value]);

        return $user;
    }

    /** Unduh lewat route lalu baca isi sheet pertama. */
    private function download(Exam $exam): Worksheet
    {
        $jenis = $exam->type === 'Pilihan Ganda' ? 'PG' : 'Esai';
        $response = $this->actingAs($this->staff())->get("/admin/exams/{$exam->id}/export");
        $response->assertOk()->assertDownload(Str::slug("soal-{$jenis}-{$exam->title}") . '.xlsx');

        $path = $response->baseResponse->getFile()->getPathname();

        try {
            return IOFactory::load($path)->getActiveSheet();
        } finally {
            unlink($path);
        }
    }

    public function test_pg_export_urut_id_naik_teks_biasa_dan_kunci_huruf(): void
    {
        $exam = $this->makeExam($this->makeClassroom('AIL'));
        Question::forceCreate(['exam_id' => $exam->id, 'question' => '<p>Soal <strong>pertama</strong></p><p><img src="/storage/a.png"></p>',
            'option_1' => '<p>Satu &amp; dua</p>', 'option_2' => 'B1', 'option_3' => 'C1', 'option_4' => 'D1', 'option_5' => 'E1', 'answer' => '3']);
        Question::forceCreate(['exam_id' => $exam->id, 'question' => '=1+1',
            'option_1' => 'A2', 'option_2' => 'B2', 'option_3' => 'C2', 'option_4' => 'D2', 'option_5' => null, 'answer' => '1']);

        $sheet = $this->download($exam);
        $rows = $sheet->toArray();

        $this->assertSame('Soal Pilihan Ganda', $sheet->getTitle());
        $this->assertSame(['No.', 'Soal', 'A', 'B', 'C', 'D', 'E', 'Kunci'], $rows[0]);
        $this->assertSame(['1', "Soal pertama\n[gambar]", 'Satu & dua', 'B1', 'C1', 'D1', 'E1', 'C'], $rows[1]);
        // Isi berawalan "=" tetap teks, bukan rumus
        $this->assertSame('=1+1', $rows[2][1]);
        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('B3')->getDataType());
        $this->assertSame('A', $rows[2][7]);
        $this->assertEmpty($rows[2][6]);
    }

    public function test_esai_export_berisi_soal_dan_kunci(): void
    {
        $exam = $this->makeExam($this->makeClassroom('AIL'), 'Essay');
        Essay::forceCreate(['exam_id' => $exam->id, 'essays_code' => 'e1', 'question' => '<p>Jelaskan SPMI.</p>',
            'answer' => '<ol><li>Penetapan</li><li>Pelaksanaan</li></ol>']);

        $sheet = $this->download($exam);
        $rows = $sheet->toArray();

        $this->assertSame('Soal Esai', $sheet->getTitle());
        $this->assertSame(['No.', 'Soal', 'Kunci / Poin Jawaban'], $rows[0]);
        $this->assertSame(['1', 'Jelaskan SPMI.', "- Penetapan\n- Pelaksanaan"], $rows[1]);
    }

    public function test_ujian_praktik_tidak_punya_export(): void
    {
        $exam = $this->makeExam($this->makeClassroom('AIL'), Exam::TYPE_PRAKTIK);

        $this->actingAs($this->staff())->get("/admin/exams/{$exam->id}/export")->assertNotFound();
    }

    public function test_tamu_ditolak(): void
    {
        $exam = $this->makeExam($this->makeClassroom('AIL'));

        $this->get("/admin/exams/{$exam->id}/export")->assertRedirect('/login');
    }

    public function test_staf_tanpa_role_admin_ditolak(): void
    {
        $exam = $this->makeExam($this->makeClassroom('AIL'));

        $this->actingAs($this->staff(UserRole::Asesor))
            ->get("/admin/exams/{$exam->id}/export")->assertRedirect('/login');
    }

    public function test_semua_soal_diekspor_urut_dan_hanya_dari_ujian_yang_dipilih(): void
    {
        $classroom = $this->makeClassroom('AIL');
        $otherExam = $this->makeExam($classroom, 'Essay');
        $exam = $this->makeExam($classroom, 'Essay');
        Essay::forceCreate(['exam_id' => $otherExam->id, 'essays_code' => 'other', 'question' => 'Soal ujian lain', 'answer' => 'Rahasia']);
        for ($i = 1; $i <= 12; $i++) {
            Essay::forceCreate(['exam_id' => $exam->id, 'essays_code' => 'e' . $i, 'question' => 'Soal ' . $i, 'answer' => 'Kunci ' . $i]);
        }

        $rows = $this->download($exam)->toArray();

        $this->assertCount(13, $rows);
        for ($i = 1; $i <= 12; $i++) {
            $this->assertSame([(string) $i, 'Soal ' . $i, 'Kunci ' . $i], $rows[$i]);
        }
    }

    public function test_esai_migas_dan_nilai_teks_tetap_utuh(): void
    {
        $exam = $this->makeExam($this->makeClassroom('AIL'), 'Essay Migas');
        Essay::forceCreate(['exam_id' => $exam->id, 'essays_code' => 'e1', 'question' => '<p>0</p>', 'answer' => '=1+1']);

        $sheet = $this->download($exam);

        $this->assertSame(['1', '0', '=1+1'], $sheet->toArray()[1]);
        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('C2')->getDataType());
    }

    public function test_ujian_kosong_tetap_menghasilkan_excel_dengan_header(): void
    {
        $classroom = $this->makeClassroom('AIL');
        foreach (['Pilihan Ganda', 'Essay'] as $type) {
            $exam = $this->makeExam($classroom, $type);
            $sheet = $this->download($exam);

            $this->assertSame([(new ExamQuestionsExport($exam))->headings()], $sheet->toArray());
            $this->assertSame('A2', $sheet->getFreezePane());
        }
    }

    public function test_ujian_tidak_ditemukan(): void
    {
        $this->actingAs($this->staff())->get('/admin/exams/999999/export')->assertNotFound();
    }
}
