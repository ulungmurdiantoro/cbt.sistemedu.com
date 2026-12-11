<?php

namespace Tests\Feature;

use App\Services\Analitik\EksporArsipAnalitikService;
use App\Support\Analitik\MinHash;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/** php artisan analitik:ekspor-arsip — database CBT Edukia lama → format ekspor analitik yang sama. */
class AnalitikEksporArsipTest extends TestCase
{
    use RefreshDatabase;

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->folder = storage_path('framework/testing/analitik-arsip-' . Str::random(8));
        config(['analitik.zona_waktu' => 'Asia/Jakarta']);
        foreach ([1, 2] as $n) {
            config(["database.connections.lama_{$n}" => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
            DB::purge("lama_{$n}");
            $this->buatSkemaLama("lama_{$n}");
        }
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);
        parent::tearDown();
    }

    public function test_arsip_diekspor_dengan_kolom_sama_id_bergeser_dan_tanpa_data_pribadi(): void
    {
        // Kelas ber-ID sama di sistem sekarang: kode & judul diambil dari sini.
        DB::table('classrooms')->insert(['id' => 3, 'classrooms_code' => 'AUI', 'title' => 'Auditor Internal (baru)']);

        $l1 = DB::connection('lama_1');
        $l1->table('classrooms')->insert(['id' => 3, 'classrooms_code' => 'clsr-abc', 'title' => 'Auditor Internal (lama)']);
        $l1->table('exams')->insert([
            ['id' => 7, 'exams_code' => 'exms-7', 'title' => 'PG lama', 'type' => 'Pilihan Ganda', 'classroom_id' => 3, 'duration' => 120, 'random_question' => 'Y', 'random_answer' => 'N'],
            ['id' => 8, 'exams_code' => 'exms-8', 'title' => 'Esai lama', 'type' => 'Essay', 'classroom_id' => 3, 'duration' => 90, 'random_question' => 'N', 'random_answer' => 'N'],
        ]);
        $l1->table('questions')->insert(['id' => 505, 'exam_id' => 7, 'question' => '<p>Ibu kota?</p>', 'option_1' => 'A', 'option_2' => 'B', 'option_3' => 'C', 'answer' => 2]);
        $l1->table('essays')->insert(['id' => 23, 'essays_code' => 'e-23', 'exam_id' => 8, 'question' => 'Jelaskan', 'answer' => '-']);
        // Sesi PG (12) & Esai (13): kelas + tanggal sama → satu sesi analitik. Sesi 14 hanya berisi akun uji → dibuang.
        $l1->table('exam_sessions')->insert([
            ['id' => 12, 'exam_sessions_code' => 's12', 'exam_id' => 7, 'title' => 'Sesi PG', 'start_time' => '2025-01-30 08:40:00', 'end_time' => '2025-01-30 12:00:00'],
            ['id' => 13, 'exam_sessions_code' => 's13', 'exam_id' => 8, 'title' => 'Sesi Esai', 'start_time' => '2025-01-30 10:30:00', 'end_time' => '2025-01-30 16:00:00'],
            ['id' => 14, 'exam_sessions_code' => 's14', 'exam_id' => 7, 'title' => 'Coba', 'start_time' => '2025-02-01 08:00:00', 'end_time' => '2025-02-01 09:00:00'],
        ]);
        $l1->table('students')->insert([
            ['id' => 20, 'classroom_id' => 3, 'no_participant' => 'AUI.2.2025.00001', 'name' => 'Budi Santoso', 'position' => 'Dosen', 'institution' => ' Univ  A ', 'gender' => 'L'],
            ['id' => 21, 'classroom_id' => 3, 'no_participant' => 'soelis.001', 'name' => 'Akun Uji', 'position' => '-', 'institution' => '-', 'gender' => 'P'],
        ]);
        $l1->table('exam_groups')->insert([
            ['id' => 1, 'exam_groups_code' => 'g1', 'exam_id' => 7, 'exam_session_id' => 12, 'student_id' => 20],
            ['id' => 2, 'exam_groups_code' => 'g2', 'exam_id' => 8, 'exam_session_id' => 13, 'student_id' => 20],
            ['id' => 3, 'exam_groups_code' => 'g3', 'exam_id' => 7, 'exam_session_id' => 14, 'student_id' => 21],
        ]);
        // Aplikasi lama ber-APP_TIMEZONE Asia/Jakarta: grades.start_time tersimpan WIB apa adanya.
        $l1->table('grades')->insert([
            ['id' => 1, 'grades_code' => 'gr1', 'exam_id' => 7, 'exam_session_id' => 12, 'student_id' => 20, 'start_time' => '2025-01-30 09:15:58', 'end_time' => '2025-01-30 10:27:08', 'total_correct' => 1, 'grade' => 100],
            ['id' => 2, 'grades_code' => 'gr2', 'exam_id' => 7, 'exam_session_id' => 14, 'student_id' => 21, 'start_time' => null, 'end_time' => null, 'total_correct' => 0, 'grade' => 0],
        ]);
        $l1->table('answers')->insert([
            ['id' => 1, 'answers_code' => 'a1', 'exam_id' => 7, 'exam_session_id' => 12, 'question_id' => 505, 'student_id' => 20, 'question_order' => 1, 'answer_order' => '1,2,3', 'answer' => 2, 'is_correct' => 'Y'],
            ['id' => 2, 'answers_code' => 'a2', 'exam_id' => 7, 'exam_session_id' => 14, 'question_id' => 505, 'student_id' => 21, 'question_order' => 1, 'answer_order' => '1,2,3', 'answer' => 1, 'is_correct' => 'N'],
        ]);
        $l1->table('answer_essays')->insert(['id' => 1, 'answeressays_code' => 'ae1', 'exam_id' => 8, 'exam_session_id' => 13, 'essay_id' => 23, 'student_id' => 20, 'essay_order' => 1, 'answer_order' => '1', 'answer' => '<p>Ini jawaban rahasia peserta</p>']);

        // Sumber 2: No. Peserta sama dengan sumber 1 tetapi orang lain (terjadi di data lama) → peserta terpisah.
        $l2 = DB::connection('lama_2');
        $l2->table('classrooms')->insert(['id' => 3, 'classrooms_code' => 'clsr-abc', 'title' => 'Auditor Internal (lama)']);
        $l2->table('exams')->insert(['id' => 8, 'exams_code' => 'exms-8', 'title' => 'Esai lama', 'type' => 'Essay', 'classroom_id' => 3, 'duration' => 90, 'random_question' => 'N', 'random_answer' => 'N']);
        $l2->table('essays')->insert(['id' => 23, 'essays_code' => 'e-23', 'exam_id' => 8, 'question' => 'Jelaskan', 'answer' => '-']);
        $l2->table('exam_sessions')->insert(['id' => 12, 'exam_sessions_code' => 's12b', 'exam_id' => 8, 'title' => 'Sesi Remidial', 'start_time' => '2025-10-01 08:00:00', 'end_time' => '2025-10-01 12:00:00']);
        $l2->table('students')->insert(['id' => 20, 'classroom_id' => 3, 'no_participant' => 'AUI.2.2025.00001', 'name' => 'Siti Aminah', 'position' => '-', 'institution' => 'Univ B', 'gender' => 'P']);
        $l2->table('exam_groups')->insert(['id' => 1, 'exam_groups_code' => 'g1', 'exam_id' => 8, 'exam_session_id' => 12, 'student_id' => 20]);
        $l2->table('answer_essays')->insert(['id' => 1, 'answeressays_code' => 'ae1', 'exam_id' => 8, 'exam_session_id' => 12, 'essay_id' => 23, 'student_id' => 20, 'essay_order' => 1, 'answer_order' => '1', 'answer' => '<p>Ini jawaban rahasia peserta</p>']);

        $jumlah = app(EksporArsipAnalitikService::class)->ekspor($this->folder, [2 => 'lama_2', 1 => 'lama_1']);

        $manifest = json_decode(File::get("{$this->folder}/manifest.json"), true);
        $this->assertSame('arsip', $manifest['jenis']);
        $this->assertSame(1, $manifest['versi_format']);
        $this->assertEquals(AnalitikEksporTest::KOLOM + EksporArsipAnalitikService::KOLOM_TAMBAHAN, $manifest['kolom'],
            'Kolom arsip harus sama dengan analitik:ekspor (kontrak pengolah) + berkas tambahan arsip.');
        $this->assertSame(0, $jumlah['hasil']);
        $this->assertSame(0, $jumlah['sertifikat_lama']);
        $this->assertNull($manifest['sertifikat']);
        $this->assertSame([], glob("{$this->folder}/*.tmp"));

        $semua = collect(File::files($this->folder))->map(fn ($f) => File::get($f))->implode("\n");
        foreach (['Budi Santoso', 'Siti Aminah', 'jawaban rahasia', 'soelis'] as $tidakBoleh) {
            $this->assertStringNotContainsString($tidakBoleh, $semua);
        }

        // PG + Esai sumber 1 → satu sesi 1000012; sumber 2 → 2000012 (remidi). Sesi akun uji dibuang.
        $sesi = collect($this->baca('sesi'))->keyBy('sesi_id');
        $this->assertSame([1000012, 2000012], $sesi->keys()->all());
        $this->assertSame(['7', '8', '1', '2', '0', '0'], [
            $sesi['1000012']['ujian_pg_id'], $sesi['1000012']['ujian_esai_id'], $sesi['1000012']['jumlah_peserta'],
            $sesi['1000012']['kode_batch'], $sesi['1000012']['remidi'], $sesi['1000012']['dilacak'],
        ]);
        $this->assertSame('Sesi PG + Sesi Esai', $sesi['1000012']['judul']);
        $this->assertSame(['2025-01-30 08:40:00', '2025-01-30 16:00:00'], [$sesi['1000012']['mulai'], $sesi['1000012']['selesai']]);
        $this->assertSame(['', '8', '1'], [$sesi['2000012']['ujian_pg_id'], $sesi['2000012']['ujian_esai_id'], $sesi['2000012']['remidi']]);

        $this->assertSame([
            ['sesi_id' => '1000012', 'peserta_id' => '1000020'],
            ['sesi_id' => '2000012', 'peserta_id' => '2000020'],
        ], $this->baca('peserta_sesi'));

        $peserta = collect($this->baca('peserta'))->keyBy('peserta_id');
        $this->assertSame([1000020, 2000020], $peserta->keys()->all());
        $this->assertSame(['AUI.2.2025.00001', 'Univ A', 'L', '1'], [
            $peserta['1000020']['no_peserta'], $peserta['1000020']['institusi'], $peserta['1000020']['jenis_kelamin'], $peserta['1000020']['aktif'],
        ]);

        // Jam WIB tetap; jawaban & nilai akun uji tidak ikut.
        $this->assertSame([['1000012', '7', '1000020', '2025-01-30 09:15:58', '2025-01-30 10:27:08', '100', '1']],
            array_map('array_values', $this->baca('nilai_ujian')));
        $this->assertSame([['1000012', '7', '505', '1000020', '2', '1', '0']], array_map('array_values', $this->baca('jawaban_pg')));

        $esai = collect($this->baca('jawaban_esai'));
        $this->assertSame(['1000012', '2000012'], $esai->pluck('sesi_id')->all());
        $this->assertSame(MinHash::sidik('<p>Ini jawaban rahasia peserta</p>'), $esai[0]['sidik']);
        $this->assertSame(['4', ''], [$esai[0]['jumlah_kata'], $esai[0]['skor']]);

        // Dimensi: ujian yang sudah dihapus di sistem sekarang tetap terbawa; kode skema dari sistem sekarang.
        $this->assertSame(['7', '8'], collect($this->baca('ujian'))->pluck('ujian_id')->all());
        $soal = $this->baca('soal_pg')[0];
        $this->assertSame(['505', '1', '3', '2'], [$soal['soal_id'], $soal['nomor'], $soal['jumlah_opsi'], $soal['kunci']]);
        $skema = $this->baca('skema')[0];
        $this->assertSame(['3', 'AUI', 'Auditor Internal (baru)'], [$skema['skema_id'], $skema['kode'], $skema['judul']]);

        app(EksporArsipAnalitikService::class)->ekspor($this->folder, [1 => 'lama_1', 2 => 'lama_2'], denganNama: true);
        $this->assertSame('Budi Santoso', collect($this->baca('peserta'))->firstWhere('peserta_id', '1000020')['nama']);
    }

    public function test_sertifikat_lama_tanpa_nama_skema_dari_kode_dan_tanggal_teks(): void
    {
        DB::table('classrooms')->insert([
            ['id' => 6, 'classrooms_code' => 'AIL', 'title' => 'Auditor Internal SPMI'],
            ['id' => 8, 'classrooms_code' => 'ToT', 'title' => 'ToT OBE'],
        ]);
        config(['database.connections.sertif' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('sertif');
        $db = DB::connection('sertif');
        $db->getSchemaBuilder()->create('penerima_sertifs', function (Blueprint $t) {
            $t->id();
            foreach (['nama_lengkap', 'skema', 'no_skema', 'no_sertif', 'no_sk', 'nama_gelar', 'tgl_rilis', 'tgl_berakhir'] as $k) {
                $t->string($k)->nullable();
            }
            $t->integer('batch');
        });
        $db->table('penerima_sertifs')->insert([
            ['nama_lengkap' => "Budi Santoso, S.T.\r\n", 'skema' => "Internal Auditor\r\n", 'batch' => 1, 'no_skema' => "EDUKIA-AIL-2024-001\r\n",
             'no_sertif' => '001-0001-04-2024-00001', 'no_sk' => '-', 'nama_gelar' => 'CEA', 'tgl_rilis' => "April 2024\r\n", 'tgl_berakhir' => "April 2027\r\n"],
            ['nama_lengkap' => 'Siti Aminah', 'skema' => 'Training of Traineer', 'batch' => 3, 'no_skema' => 'EDUKIA-ToT-2024-004',
             'no_sertif' => '004-003-06-2025-00001', 'no_sk' => '001/SK-SP/LSP-EDUKIA/V/2025', 'nama_gelar' => null, 'tgl_rilis' => '30 Juni 2025', 'tgl_berakhir' => '30 Juni 2028'],
            ['nama_lengkap' => 'X', 'skema' => 'Y', 'batch' => 1, 'no_skema' => 'LAIN-123',
             'no_sertif' => '999', 'no_sk' => '-', 'nama_gelar' => null, 'tgl_rilis' => 'entah', 'tgl_berakhir' => '31 Februari 2028'],
        ]);

        $jumlah = app(EksporArsipAnalitikService::class)->ekspor($this->folder, [1 => 'lama_1'], sertifikat: 'sertif');

        $this->assertSame(3, $jumlah['sertifikat_lama']);
        $this->assertSame([
            ['1', '001-0001-04-2024-00001', '6', '1', '2024-04-01 00:00:00', '2027-04-01 00:00:00'],
            ['2', '004-003-06-2025-00001', '8', '3', '2025-06-30 00:00:00', '2028-06-30 00:00:00'],
            ['3', '999', '', '1', '', ''],
        ], array_map('array_values', $this->baca('sertifikat_lama')));
        $isi = File::get("{$this->folder}/sertifikat_lama.csv");
        foreach (['Budi', 'Siti', 'CEA', 'SK-SP'] as $tidakBoleh) {
            $this->assertStringNotContainsString($tidakBoleh, $isi);
        }
    }

    public function test_perintah_menolak_database_aplikasi_dan_format_salah(): void
    {
        $this->artisan('analitik:ekspor-arsip', ['sumber' => ['arsip_edukia_1']])->assertFailed();
        $this->artisan('analitik:ekspor-arsip', ['sumber' => ['1=' . config('database.connections.' . config('database.default') . '.database')]])
            ->assertFailed();
        $this->assertDirectoryDoesNotExist($this->folder);
    }

    /** @return array<int, array<string, string>> */
    private function baca(string $tabel): array
    {
        $baris = array_map(fn ($l) => str_getcsv($l, ',', '"', ''), file("{$this->folder}/{$tabel}.csv", FILE_IGNORE_NEW_LINES));
        $kolom = array_shift($baris);

        return array_map(fn ($b) => array_combine($kolom, $b), $baris);
    }

    /** Kolom database CBT Edukia lama yang dibaca ekspor arsip. */
    private function buatSkemaLama(string $koneksi): void
    {
        $s = Schema::connection($koneksi);
        $s->create('classrooms', function (Blueprint $t) {
            $t->id(); $t->string('classrooms_code'); $t->string('title'); $t->timestamps();
        });
        $s->create('exams', function (Blueprint $t) {
            $t->id(); $t->string('exams_code'); $t->string('title'); $t->string('type'); $t->unsignedBigInteger('classroom_id');
            $t->integer('duration'); $t->string('random_question'); $t->string('random_answer'); $t->timestamps();
        });
        $s->create('questions', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('exam_id'); $t->text('question');
            foreach (range(1, 5) as $i) {
                $t->text("option_{$i}")->nullable();
            }
            $t->integer('answer'); $t->timestamps();
        });
        $s->create('essays', function (Blueprint $t) {
            $t->id(); $t->string('essays_code'); $t->unsignedBigInteger('exam_id'); $t->text('question'); $t->text('answer')->nullable(); $t->timestamps();
        });
        $s->create('exam_sessions', function (Blueprint $t) {
            $t->id(); $t->string('exam_sessions_code'); $t->unsignedBigInteger('exam_id'); $t->string('title');
            $t->dateTime('start_time'); $t->dateTime('end_time'); $t->timestamps();
        });
        $s->create('students', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('classroom_id'); $t->string('no_participant'); $t->string('name');
            $t->string('position'); $t->string('institution'); $t->string('gender'); $t->timestamps();
        });
        $s->create('exam_groups', function (Blueprint $t) {
            $t->id(); $t->string('exam_groups_code'); $t->unsignedBigInteger('exam_id'); $t->unsignedBigInteger('exam_session_id');
            $t->unsignedBigInteger('student_id'); $t->timestamps();
        });
        $s->create('grades', function (Blueprint $t) {
            $t->id(); $t->string('grades_code'); $t->unsignedBigInteger('exam_id'); $t->unsignedBigInteger('exam_session_id');
            $t->unsignedBigInteger('student_id'); $t->integer('duration')->default(0); $t->dateTime('start_time')->nullable();
            $t->dateTime('end_time')->nullable(); $t->integer('total_correct'); $t->decimal('grade', 5, 2); $t->timestamps();
        });
        $s->create('answers', function (Blueprint $t) {
            $t->id(); $t->string('answers_code'); $t->unsignedBigInteger('exam_id'); $t->unsignedBigInteger('exam_session_id');
            $t->unsignedBigInteger('question_id'); $t->unsignedBigInteger('student_id'); $t->integer('question_order');
            $t->string('answer_order'); $t->integer('answer'); $t->string('is_correct'); $t->timestamps();
        });
        $s->create('answer_essays', function (Blueprint $t) {
            $t->id(); $t->string('answeressays_code'); $t->unsignedBigInteger('exam_id'); $t->unsignedBigInteger('exam_session_id');
            $t->unsignedBigInteger('essay_id'); $t->unsignedBigInteger('student_id'); $t->integer('essay_order');
            $t->string('answer_order'); $t->longText('answer')->nullable(); $t->string('is_correct')->nullable(); $t->timestamps();
        });
    }
}
