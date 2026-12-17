<?php

namespace Tests\Feature;

use App\Models\Answer;
use App\Models\AnswerEssay;
use App\Models\ApplicationDocument;
use App\Models\AssessmentApplication;
use App\Models\ClassroomDocumentRequirement;
use App\Models\Essay;
use App\Models\Grade;
use App\Models\Participant;
use App\Models\Question;
use App\Models\StudentTask;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesExamFixtures;
use Tests\TestCase;

/** Impor ujian & pendaftaran darurat Google Form (darurat:impor-pendaftaran / -jawaban / -praktik). */
class DaruratImporTest extends TestCase
{
    use RefreshDatabase, CreatesExamFixtures;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        $this->dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'darurat-' . Str::random(8);
        File::ensureDirectoryExists($this->dir . '/dok');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function tulisJson(array $data): string
    {
        file_put_contents($path = $this->dir . '/data.json', json_encode($data));

        return $path;
    }

    // ---------- pendaftaran ----------

    private function pendaftar(array $extra = []): array
    {
        file_put_contents($this->dir . '/dok/ktp.pdf', "%PDF-1.4\n%ktp\n");
        file_put_contents($this->dir . '/dok/cv.docx', "PK\x03\x04 bukan pdf");

        return array_merge([
            'email'          => 'Baru@Contoh.ac.id',
            'tujuan_asesmen' => 'Sertifikasi',
            'profil'         => ['name' => 'Dr. Baru', 'nik' => '3201010101010001', 'jenis_kelamin' => 'P',
                'tanggal_lahir' => '1980-01-02', 'hp' => '0811', 'institusi' => 'Poltekkes', 'kualifikasi_pendidikan' => 'S2'],
            'dokumen'        => [
                ['kode' => 'KTP', 'berkas' => 'dok/ktp.pdf', 'nama' => 'KTP saya.pdf'],
                ['kode' => 'CV', 'berkas' => 'dok/cv.docx', 'nama' => 'CV.docx'],
            ],
        ], $extra);
    }

    private function sesiPendaftaran(): array
    {
        $classroom = $this->makeClassroom('TOT');
        $session = $this->makeSession($this->makeExam($classroom));
        foreach (['KTP', 'CV'] as $i => $code) {
            ClassroomDocumentRequirement::forceCreate(['classroom_id' => $classroom->id, 'code' => $code,
                'label' => $code, 'order' => $i, 'is_required' => true]);
        }

        return [$classroom, $session];
    }

    public function test_pendaftaran_creates_account_and_draft_application_with_documents(): void
    {
        [, $session] = $this->sesiPendaftaran();
        $path = $this->tulisJson(['pendaftar' => [$this->pendaftar(['sesi' => $session->id])]]);

        $this->artisan('darurat:impor-pendaftaran', ['berkas' => $path, '--dry-run' => true])->assertExitCode(0);
        $this->assertSame(0, Participant::count());

        $this->artisan('darurat:impor-pendaftaran', ['berkas' => $path])->assertExitCode(0);
        $p = Participant::sole();
        $this->assertSame('baru@contoh.ac.id', $p->email);
        $this->assertSame('3201010101010001', $p->nik);
        $app = AssessmentApplication::sole();
        $this->assertSame('draft', $app->status->value);
        $this->assertSame($session->id, $app->exam_session_id);
        // DOCX ditolak (portal hanya PDF/JPG/PNG), KTP masuk
        $doc = ApplicationDocument::sole();
        $this->assertSame('KTP saya.pdf', $doc->original_filename);
        $this->assertSame('pending', $doc->status);
        Storage::disk('private')->assertExists($doc->file_path);

        // Diulang: tidak dobel
        $this->artisan('darurat:impor-pendaftaran', ['berkas' => $path])->assertExitCode(0);
        $this->assertSame(1, Participant::count());
        $this->assertSame(1, AssessmentApplication::count());
        $this->assertSame(1, ApplicationDocument::count());
    }

    public function test_pendaftaran_reuses_existing_account_and_only_fills_empty_profile(): void
    {
        [, $session] = $this->sesiPendaftaran();
        $p = Participant::forceCreate(['name' => 'Nama Lama', 'email' => 'baru@contoh.ac.id', 'password' => 'x',
            'institusi' => 'Kampus Lama']);
        $path = $this->tulisJson(['pendaftar' => [$this->pendaftar(['sesi' => $session->id])]]);

        $this->artisan('darurat:impor-pendaftaran', ['berkas' => $path])->assertExitCode(0);

        $p->refresh();
        $this->assertSame(1, Participant::count());
        $this->assertSame('Nama Lama', $p->name);
        $this->assertSame('Kampus Lama', $p->institusi);
        $this->assertSame('3201010101010001', $p->nik);
        $this->assertSame($p->id, AssessmentApplication::sole()->participant_id);
    }

    // ---------- jawaban ----------

    private function ujian(): array
    {
        $classroom = $this->makeClassroom('AIL');
        $pg = $this->makeExam($classroom);
        $esai = $this->makeExam($classroom, 'Essay');
        $session = $this->makeSession($pg, $esai);
        $q = [];
        foreach ([['<p>Soal &amp; satu?</p>', 'Alfa', 'Beta', 'Gamma', 'Delta', 2], ['Soal dua', 'Satu', 'Dua', null, 'Empat', 4]] as $i => $s) {
            $q[] = Question::forceCreate(['exam_id' => $pg->id, 'question' => $s[0],
                'option_1' => $s[1], 'option_2' => $s[2], 'option_3' => $s[3], 'option_4' => $s[4], 'answer' => $s[5]]);
        }
        $e = Essay::forceCreate(['essays_code' => 'E' . Str::random(4), 'exam_id' => $esai->id, 'question' => '<p>Jelaskan OBE</p>', 'answer' => '-']);
        $student = $this->makeStudent($classroom);
        [, $gPg] = $this->enroll($student, $pg, $session);
        [, $gEsai] = $this->enroll($student, $esai, $session);

        return compact('pg', 'esai', 'session', 'q', 'e', 'student', 'gPg', 'gEsai');
    }

    public function test_jawaban_pg_matched_by_text_and_graded_like_cbt(): void
    {
        $u = $this->ujian();
        // Ujian CBT terputus: dimulai, belum diakhiri, ada jawaban lama
        $u['gPg']->update(['start_time' => now()->subDay()]);
        Answer::forceCreate(['answers_code' => 'a', 'exam_id' => $u['pg']->id, 'exam_session_id' => $u['session']->id,
            'question_id' => $u['q'][0]->id, 'student_id' => $u['student']->id, 'question_order' => 1, 'answer_order' => '1,2,3,4',
            'answer' => 1, 'is_correct' => 'N']);

        $path = $this->tulisJson(['respons' => [[
            'sesi' => $u['session']->id, 'jenis' => 'pg', 'peserta' => ['no' => $u['student']->no_participant],
            'waktu' => '2026-12-15 10:13:00', 'skor_form' => 50,
            // urutan formulir berbeda dari CBT; teks soal tanpa HTML
            'jawaban' => [['soal' => 'Soal dua', 'huruf' => 'D', 'teks' => 'Empat'], ['soal' => 'Soal & satu?', 'huruf' => 'A', 'teks' => 'Alfa']],
        ]]]);

        $this->artisan('darurat:impor-jawaban', ['berkas' => $path, '--dry-run' => true])->assertExitCode(0);
        $this->assertNull($u['gPg']->fresh()->end_time);

        $this->artisan('darurat:impor-jawaban', ['berkas' => $path])->assertExitCode(0);
        $g = $u['gPg']->fresh();
        $this->assertSame('2026-12-15 10:13:00', (string) $g->end_time);
        $this->assertEquals(50, $g->grade);
        $this->assertSame(1, $g->total_correct);
        $a = Answer::where('student_id', $u['student']->id)->get()->keyBy('question_id');
        $this->assertCount(2, $a);
        $this->assertSame(1, (int) $a[$u['q'][0]->id]->answer);
        $this->assertSame(4, (int) $a[$u['q'][1]->id]->answer);
        $this->assertSame('Y', $a[$u['q'][1]->id]->is_correct);
        $this->assertSame('1,2,4', $a[$u['q'][1]->id]->answer_order);

        // Sudah diakhiri → dilewati tanpa --timpa
        $path2 = $this->tulisJson(['respons' => [array_merge(json_decode(file_get_contents($path), true)['respons'][0],
            ['jawaban' => [['soal' => 'Soal dua', 'huruf' => 'A', 'teks' => 'Satu']]])]]);
        $this->artisan('darurat:impor-jawaban', ['berkas' => $path2])->assertExitCode(0);
        $this->assertSame(4, (int) Answer::where('question_id', $u['q'][1]->id)->value('answer'));
    }

    public function test_jawaban_pg_rejects_unknown_question_and_wrong_option_text(): void
    {
        $u = $this->ujian();
        foreach ([['soal' => 'Soal yang tidak ada sama sekali di bank', 'huruf' => 'A', 'teks' => 'x'],
            ['soal' => 'Soal dua', 'huruf' => 'A', 'teks' => 'Teks opsi lain']] as $j) {
            $path = $this->tulisJson(['respons' => [['sesi' => $u['session']->id, 'jenis' => 'pg',
                'peserta' => ['no' => $u['student']->no_participant], 'waktu' => '2026-12-15 10:00:00', 'jawaban' => [$j]]]]);
            $this->artisan('darurat:impor-jawaban', ['berkas' => $path])->assertExitCode(1);
        }
        $this->assertNull($u['gPg']->fresh()->end_time);
        $this->assertSame(0, Answer::count());
    }

    public function test_jawaban_esai_stored_as_clean_html_and_unscored(): void
    {
        $u = $this->ujian();
        $path = $this->tulisJson(['respons' => [['sesi' => $u['session']->id, 'jenis' => 'esai',
            'peserta' => ['no' => $u['student']->no_participant], 'waktu' => '2026-12-15 11:00:00',
            'jawaban' => [['soal' => 'Jelaskan OBE', 'jawaban' => "Baris <script>x</script>\nlanjut\n\nParagraf dua"]]]]]);

        $this->artisan('darurat:impor-jawaban', ['berkas' => $path])->assertExitCode(0);

        $a = AnswerEssay::sole();
        $this->assertStringContainsString('<p>Baris', $a->answer);
        $this->assertStringContainsString('Paragraf dua</p>', $a->answer);
        $this->assertStringNotContainsString('<script>', $a->answer);
        $this->assertNull($a->score);
        $this->assertNotNull($u['gEsai']->fresh()->end_time);

        // Sudah dinilai asesor → tidak ditimpa
        $a->update(['score' => 80]);
        $u['gEsai']->update(['end_time' => null]);
        $this->artisan('darurat:impor-jawaban', ['berkas' => $path])->assertExitCode(1);
        $this->assertEquals(80, $a->fresh()->score);
    }

    public function test_jawaban_by_email_requires_approved_application(): void
    {
        $u = $this->ujian();
        $p = Participant::forceCreate(['name' => 'P', 'email' => 'p@contoh.id', 'password' => 'x']);
        $app = AssessmentApplication::forceCreate(['code' => 'APL-X', 'participant_id' => $p->id, 'classroom_id' => $u['pg']->classroom_id,
            'exam_session_id' => $u['session']->id, 'kode_batch' => '-', 'tujuan_asesmen' => 'Sertifikasi', 'status' => 'submitted']);
        $path = $this->tulisJson(['respons' => [['sesi' => $u['session']->id, 'jenis' => 'pg', 'peserta' => ['email' => 'P@contoh.id'],
            'waktu' => '2026-12-16 10:00:00', 'jawaban' => [['soal' => 'Soal dua', 'huruf' => 'D', 'teks' => 'Empat']]]]]);

        $this->artisan('darurat:impor-jawaban', ['berkas' => $path])->assertExitCode(1);

        $app->update(['status' => 'approved', 'student_id' => $u['student']->id]);
        $this->artisan('darurat:impor-jawaban', ['berkas' => $path])->assertExitCode(0);
        $this->assertEquals(50, Grade::where('exam_id', $u['pg']->id)->value('grade'));
    }

    // ---------- praktik ----------

    public function test_praktik_upload_stored_and_existing_upload_kept(): void
    {
        $u = $this->ujian();
        file_put_contents($this->dir . '/dok/jawaban.pdf', "%PDF-1.4\n%praktik\n");
        $path = $this->tulisJson(['tugas' => [['sesi' => $u['session']->id, 'peserta' => ['no' => $u['student']->no_participant],
            'bagian' => 1, 'berkas' => 'dok/jawaban.pdf', 'nama' => 'Jawaban Praktik.pdf', 'waktu' => '2026-12-15 15:29:00']]]);

        $this->artisan('darurat:impor-praktik', ['berkas' => $path, '--dry-run' => true])->assertExitCode(0);
        $this->assertSame(0, StudentTask::count());

        $this->artisan('darurat:impor-praktik', ['berkas' => $path])->assertExitCode(0);
        $t = StudentTask::sole();
        $this->assertSame('Jawaban Praktik.pdf', $t->original_filename);
        $this->assertSame('2026-12-15 15:29:00', $t->uploaded_at->format('Y-m-d H:i:s'));
        Storage::disk('private')->assertExists($t->file_path);

        $this->artisan('darurat:impor-praktik', ['berkas' => $path])->assertExitCode(0);
        $this->assertSame($t->file_path, StudentTask::sole()->file_path);
    }

    public function test_lampiran_outside_data_folder_rejected(): void
    {
        $u = $this->ujian();
        $path = $this->tulisJson(['tugas' => [['sesi' => $u['session']->id, 'peserta' => ['no' => $u['student']->no_participant],
            'berkas' => '../' . basename(__FILE__), 'nama' => 'x.php', 'waktu' => '2026-12-15 15:29:00']]]);
        copy(__FILE__, dirname($this->dir) . '/' . basename(__FILE__));

        $this->artisan('darurat:impor-praktik', ['berkas' => $path])->assertExitCode(1);
        $this->assertSame(0, StudentTask::count());
        @unlink(dirname($this->dir) . '/' . basename(__FILE__));
    }
}
