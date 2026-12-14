<?php

namespace Tests\Feature;

use App\Models\Essay;
use App\Models\Exam;
use App\Models\Question;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesExamFixtures;
use Tests\TestCase;

/**
 * paket-soal:pasang memasang paket soal V2 (database/data/paket-soal/v2) sebagai ujian baru per skema:
 * PG + Esai (Lifting tanpa esai) + Ujian Praktik/Keterampilan, tanpa import dan tanpa menyentuh ujian lama.
 */
class PaketSoalTest extends TestCase
{
    use RefreshDatabase, CreatesExamFixtures;

    private string $templates;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('private');

        $this->templates = sys_get_temp_dir() . '/paket-soal-test-' . Str::random(6);
        File::ensureDirectoryExists($this->templates);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->templates);
        parent::tearDown();
    }

    private function classrooms(): void
    {
        foreach (['LHC', 'K3L', 'CLO', 'ESG'] as $code) {
            $this->makeClassroom($code);
        }
    }

    private function templateFiles(): void
    {
        foreach (['lifting-calculation.zip', 'lifting-gambar.zip', 'hse.docx', 'legal.zip', 'esg.zip'] as $f) {
            File::put("{$this->templates}/{$f}", "isi {$f}");
        }
    }

    private function pasang(array $options = []): \Illuminate\Testing\PendingCommand
    {
        return $this->artisan('paket-soal:pasang', ['versi' => 'v2', '--force' => true, '--templates' => $this->templates] + $options);
    }

    public function test_data_paket_v2_lolos_pemeriksaan_dan_dry_run_tidak_menyimpan(): void
    {
        $this->classrooms();

        $this->pasang(['--dry-run' => true])
            ->expectsOutputToContain('Data paket lolos pemeriksaan')
            ->assertSuccessful();

        $this->assertSame(0, Exam::count());
    }

    public function test_memasang_pg_esai_dan_praktik_per_skema(): void
    {
        $this->classrooms();
        $this->templateFiles();

        $this->pasang()->assertSuccessful();

        foreach (['lifting', 'hse', 'legal', 'esg'] as $key) {
            $pg = Exam::where('exams_code', "exms-v2-{$key}-pg")->firstOrFail();
            $this->assertSame('Pilihan Ganda', $pg->type);
            $this->assertStringEndsWith('Pilihan Ganda V2', $pg->title);
            $this->assertSame(100, $pg->questions()->count());
            $this->assertSame(0, Question::where('exam_id', $pg->id)->where(fn ($q) => $q->where('answer', '<', 1)->orWhere('answer', '>', 5))->count());

            $praktik = Exam::where('exams_code', "exms-v2-{$key}-praktik")->firstOrFail();
            $this->assertSame(Exam::TYPE_PRAKTIK, $praktik->type);
            $this->assertNotEmpty($praktik->praktik_panduan);
            $this->assertStringStartsWith('Ujian Praktik Keterampilan V2', $praktik->praktik_template_name);
            Storage::disk('private')->assertExists($praktik->praktik_template_path);
        }

        // Heavy Lifting tanpa ujian esai
        $this->assertNull(Exam::where('exams_code', 'exms-v2-lifting-esai')->first());
        $this->assertSame(10, Exam::where('exams_code', 'exms-v2-hse-esai')->firstOrFail()->essays()->count());
        $this->assertSame(13, Exam::where('exams_code', 'exms-v2-legal-esai')->firstOrFail()->essays()->count());
        $this->assertSame(10, Exam::where('exams_code', 'exms-v2-esg-esai')->firstOrFail()->essays()->count());
        $this->assertSame(0, Essay::where('answer', '')->count());

        // Gambar soal disalin ke disk public dan dirujuk lewat /storage
        $lifting = Exam::where('exams_code', 'exms-v2-lifting-pg')->first();
        $withImage = $lifting->questions()->where('question', 'like', '%<img src="/storage/paket-soal/v2/lifting/%')->count();
        $this->assertGreaterThanOrEqual(40, $withImage);
        Storage::disk('public')->assertExists('paket-soal/v2/lifting/lifting-q094-1.png');
        // Soal 94 & 95 memakai load chart yang sama
        $chart = '/storage/paket-soal/v2/lifting/lifting-q094-1.png';
        $this->assertSame(2, $lifting->questions()->where('question', 'like', "%{$chart}%")->count());

        // Durasi praktik 120 menit, kecuali Lifting: dua bagian — Calculation 300 menit, Gambar 180 menit
        foreach (['esg', 'hse', 'legal'] as $key) {
            $this->assertSame(120, (int) Exam::where('exams_code', "exms-v2-{$key}-praktik")->value('duration'), $key);
            $this->assertNull(Exam::where('exams_code', "exms-v2-{$key}-praktik-2")->first());
        }
        $calc = Exam::where('exams_code', 'exms-v2-lifting-praktik')->firstOrFail();
        $gambar = Exam::where('exams_code', 'exms-v2-lifting-praktik-2')->firstOrFail();
        $this->assertSame([300, 180], [(int) $calc->duration, (int) $gambar->duration]);
        $this->assertStringEndsWith('Ujian Praktik/Keterampilan V2 - Calculation', $calc->title);
        $this->assertStringEndsWith('Ujian Praktik/Keterampilan V2 - Gambar', $gambar->title);
        $this->assertSame('Ujian Praktik Keterampilan V2 - Lifting Gambar.zip', $gambar->praktik_template_name);
        $this->assertSame('isi lifting-gambar.zip', Storage::disk('private')->get($gambar->praktik_template_path));
        $this->assertStringContainsString('CALCULATION - C', $calc->praktik_panduan);
        $this->assertStringNotContainsString('B. PRAKTIK GAMBAR', $calc->praktik_panduan);
        $this->assertStringContainsString('B. PRAKTIK GAMBAR', $gambar->praktik_panduan);
        // Lampiran Rubrik Penilaian Asesor: Calculation B1 45 / B2 20 / B3 20 / B4 15, Gambar C 100 — dinilai per butir
        $this->assertSame([45, 20, 20, 15], array_column($calc->praktik_aspek, 'bobot'));
        $this->assertSame([10, 5, 10, 10], array_map(fn ($a) => count($a['item']), $calc->praktik_aspek));
        $this->assertSame([20, 10, 0], array_column($calc->praktik_aspek[1]['pilihan'], 'nilai'));
        $this->assertCount(10, $gambar->praktik_aspek[0]['item']);
        $this->assertStringContainsString('LIFTING PLAN DRAWING', strtoupper($gambar->praktik_rubrik));
        $this->assertStringNotContainsString('CALCULATION - C', $gambar->praktik_panduan);
    }

    public function test_pengaturan_mencontoh_ujian_sejenis_terakhir_di_kelas(): void
    {
        $this->classrooms();
        $esg = \App\Models\Classroom::where('classrooms_code', 'ESG')->first();
        $old = $this->makeExam($esg, 'Pilihan Ganda', 90);
        $old->update(['random_question' => 'Y', 'random_answer' => 'Y']);

        $this->pasang(['--skema' => ['esg']])->assertSuccessful();

        $pg = Exam::where('exams_code', 'exms-v2-esg-pg')->first();
        // Durasi dari dokumen skema (paket), pengaturan acak dari ujian sejenis terakhir
        $this->assertSame(120, (int) $pg->duration);
        $this->assertSame(90, (int) Exam::where('exams_code', 'exms-v2-esg-esai')->value('duration'));
        $this->assertSame('Y', $pg->random_answer);
        // Ujian lama tidak berubah
        $this->assertSame(0, $old->fresh()->questions()->count());
        $this->assertSame(1, Exam::where('exams_code', 'like', 'exms-v2-%')->where('type', 'Pilihan Ganda')->count());
    }

    public function test_jalankan_ulang_tidak_menggandakan_dan_melengkapi_template(): void
    {
        $this->classrooms();

        // Pertama: template belum diunggah ke server
        $this->pasang()->expectsOutputToContain('tidak ada di')->assertSuccessful();
        $this->assertNull(Exam::where('exams_code', 'exms-v2-hse-praktik')->value('praktik_template_path'));
        $exams = Exam::count();
        $questions = Question::count();

        // Kedua: template sudah ada → dilengkapi, soal tidak dobel
        $this->templateFiles();
        $this->pasang()->assertSuccessful();

        $this->assertSame($exams, Exam::count());
        $this->assertSame($questions, Question::count());
        $path = Exam::where('exams_code', 'exms-v2-hse-praktik')->value('praktik_template_path');
        $this->assertNotNull($path);
        Storage::disk('private')->assertExists($path);
    }

    public function test_rubrik_studi_kasus_2_corporate_legal_untuk_asesor(): void
    {
        $this->classrooms();
        $this->templateFiles();
        $this->pasang(['--skema' => ['legal']])->assertSuccessful();

        $exam = Exam::where('exams_code', 'exms-v2-legal-praktik')->firstOrFail();
        $this->assertStringContainsString('RUBRIK STUDI KASUS – SURAT KUASA KHUSUS', $exam->praktik_rubrik);
        $this->assertStringNotContainsString('STUDI KASUS 2', $exam->praktik_rubrik . $exam->praktik_panduan);
        $this->assertStringContainsString('<table>', $exam->praktik_rubrik);
        $this->assertStringNotContainsString('STUDI KASUS 1', $exam->praktik_rubrik);
        // 8 aspek Studi Kasus (Surat Kuasa Khusus), bobot total 100% (Rekapitulasi Nilai FR.IA.04)
        $this->assertCount(8, $exam->praktik_aspek);
        $this->assertSame(100, array_sum(array_column($exam->praktik_aspek, 'bobot')));
        $this->assertSame('Pembatasan sampai CK-1', $exam->praktik_aspek[3]['nama']);
        // Rubrik tidak ikut terserialisasi (peserta, admin JSON)
        $this->assertArrayNotHasKey('praktik_rubrik', $exam->toArray());
        $this->assertArrayNotHasKey('praktik_aspek', $exam->toArray());
    }

    public function test_esai_membawa_panduan_umum_dan_matriks_per_soal(): void
    {
        $this->classrooms();
        $this->templateFiles();
        $this->pasang(['--skema' => ['hse', 'legal', 'esg']])->assertSuccessful();

        foreach (['hse' => 10, 'legal' => 13] as $key => $n) {
            $exam = Exam::where('exams_code', "exms-v2-{$key}-esai")->firstOrFail();
            $this->assertStringContainsString('Panduan Penilaian Umum', $exam->esai_panduan, $key);
            $this->assertStringContainsString('<li><strong>Kesesuaian Poin Kunci:</strong>', $exam->esai_panduan, $key);
            $essays = $exam->essays()->get();
            $this->assertCount($n, $essays->filter(fn ($e) => count($e->rubrik ?? []) === 5), $key);
            $this->assertSame([[90, 100], [70, 89], [50, 69], [30, 49], [10, 29]],
                array_map(fn ($b) => [$b['min'], $b['max']], $essays[0]->rubrik), $key);
        }

        // HSE soal 10: lanjutan baris di halaman terakhir dokumen ikut tergabung
        $hse10 = Exam::where('exams_code', 'exms-v2-hse-esai')->firstOrFail()->essays()->get()[9];
        $this->assertStringEndsWith('berlawanan dengan inspeksi tahunan yang reaktif.', $hse10->rubrik[0]['deskripsi']);

        // ESG: tanpa panduan umum, rentang per soal sendiri (soal 5: 90–100 / 70–80 / 40–60 / 10–30)
        $esg = Exam::where('exams_code', 'exms-v2-esg-esai')->firstOrFail();
        $this->assertNull($esg->esai_panduan);
        $esgEssays = $esg->essays()->get();
        $this->assertSame([[81, 100], [61, 80], [31, 60], [0, 30]], array_map(fn ($b) => [$b['min'], $b['max']], $esgEssays[0]->rubrik));
        $this->assertSame([[90, 100], [70, 80], [40, 60], [10, 30]], array_map(fn ($b) => [$b['min'], $b['max']], $esgEssays[4]->rubrik));
    }

    public function test_perbarui_melengkapi_matriks_esai_yang_sudah_terpasang(): void
    {
        $this->classrooms();
        $this->templateFiles();
        $this->pasang(['--skema' => ['hse']])->assertSuccessful();

        // Ujian esai terpasang sebelum ada matriks; HTML satu soal berbeda (pencocokan lewat teks huruf/angka saja)
        $exam = Exam::where('exams_code', 'exms-v2-hse-esai')->firstOrFail();
        $exam->update(['esai_panduan' => null]);
        Essay::where('exam_id', $exam->id)->update(['rubrik' => null]);
        $first = $exam->essays()->first();
        $first->update(['question' => '<p>' . strip_tags($first->question) . '</p>']);

        $this->pasang(['--skema' => ['hse']])->expectsOutputToContain('pakai --perbarui')->assertSuccessful();
        $this->assertNull($exam->fresh()->esai_panduan);

        $this->pasang(['--skema' => ['hse'], '--perbarui' => true])->assertSuccessful();
        $this->assertNotNull($exam->fresh()->esai_panduan);
        $this->assertSame(10, Essay::where('exam_id', $exam->id)->whereNotNull('rubrik')->count());
        $this->assertSame(10, Essay::where('exam_id', $exam->id)->count());

        $this->pasang(['--skema' => ['hse'], '--dry-run' => true])->expectsOutputToContain('matriks rubrik sudah sama')->assertSuccessful();
    }

    public function test_skema_laboratorium_dan_pangan_dari_folder_27_28(): void
    {
        $skema = ['glp' => 'GLP', 'qc' => 'QCA', 'fsms' => 'FMO', 'rnd' => 'RDO', 'panelis' => 'PSP', 'iso17025' => 'LQO'];
        foreach ($skema as $key => $code) {
            $this->makeClassroom($code);
            File::put("{$this->templates}/" . ($key === 'iso17025' ? 'iso17025.zip' : "{$key}.docx"), "isi {$key}");
        }

        $this->pasang(['--skema' => array_keys($skema)])->assertSuccessful();

        foreach (['glp' => 100, 'qc' => 100, 'fsms' => 100, 'rnd' => 100, 'panelis' => 100, 'iso17025' => 100] as $key => $n) {
            $this->assertSame($n, Exam::where('exams_code', "exms-v2-{$key}-pg")->firstOrFail()->questions()->count(), $key);
            $praktik = Exam::where('exams_code', "exms-v2-{$key}-praktik")->firstOrFail();
            $this->assertSame(120, (int) $praktik->duration, $key);
            $this->assertSame(100.0, (float) array_sum(array_column($praktik->praktik_aspek, 'bobot')), $key);
            $this->assertNotEmpty($praktik->praktik_rubrik, $key);
            // Kunci jawaban / rubrik tidak ada di panduan peserta
            $this->assertStringNotContainsStringIgnoringCase('kunci jawaban', $praktik->praktik_panduan, $key);
            $this->assertStringNotContainsString('RUBRIK', $praktik->praktik_panduan, $key);
        }

        // Komposisi Nilai & durasi disamakan dengan CLO/HSE/ESG
        foreach ($skema as $key => $code) {
            $scheme = \App\Models\GradingScheme::where('classroom_id', \App\Models\Classroom::where('classrooms_code', $code)->value('id'))->firstOrFail();
            $this->assertSame([45.5, 24.5, 22.5, 7.5, 60.0], [(float) $scheme->bobot_pg, (float) $scheme->bobot_esai, (float) $scheme->bobot_wawancara,
                (float) $scheme->bobot_praktik_1, (float) $scheme->nilai_kelulusan], $key);
            $this->assertSame(120, (int) Exam::where('exams_code', "exms-v2-{$key}-pg")->value('duration'), $key);
        }
        $this->assertSame(90, (int) Exam::where('exams_code', 'exms-v2-glp-esai')->value('duration'));

        // 10 soal esai bermatriks + Panduan Penilaian Umum (Panelis: matriks dari panduan skoring SENSORI, panduan umum dari Sensory.pdf)
        foreach (['glp' => 5, 'qc' => 5, 'fsms' => 4, 'rnd' => 5, 'iso17025' => 4, 'panelis' => 5] as $key => $bands) {
            $esai = Exam::where('exams_code', "exms-v2-{$key}-esai")->firstOrFail();
            $this->assertSame(10, $esai->essays()->count(), $key);
            $this->assertStringContainsString('Panduan Penilaian Umum', $esai->esai_panduan, $key);
            $this->assertCount($bands, $esai->essays()->first()->rubrik, $key);
        }
        $panelis = Exam::where('exams_code', 'exms-v2-panelis-esai')->firstOrFail()->essays()->get();
        $this->assertStringContainsString('Duo-Trio', $panelis[2]->question);
        $this->assertStringContainsString('33.3%', $panelis[2]->answer);
        $this->assertStringContainsString('kondisi kesehatan prima.</p>', $panelis[0]->answer);
        // Praktik Panelis: template Lembar Kerja Asesi (DOCX), panduan berisi instruksi 7 tes
        $panelisPraktik = Exam::where('exams_code', 'exms-v2-panelis-praktik')->firstOrFail();
        $this->assertStringEndsWith('.docx', $panelisPraktik->praktik_template_name);
        $this->assertStringContainsString('Tes 6 — Uji skoring', $panelisPraktik->praktik_panduan);
        $this->assertStringContainsString('Pemahaman Konsep Sensori:', Exam::where('exams_code', 'exms-v2-panelis-esai')->value('esai_panduan'));   // angka catatan kaki dibuang

        // Rubrik bergerbang (sumber bukti, poin kunci, gerbang kritis maks. 50) — GLP A1–A4: 20/35/25/20
        $glp = Exam::where('exams_code', 'exms-v2-glp-praktik')->firstOrFail()->praktik_aspek;
        $this->assertSame([20, 35, 25, 20], array_column($glp, 'bobot'));
        $this->assertSame('Stasiun 1', $glp[0]['sumber']);
        $this->assertSame(50, $glp[0]['maks_gerbang']);
        $this->assertSame([76, 51, 26, 0], array_column($glp[0]['kriteria'], 'min'));
        // Revisi V1.1 (21 Nov 2026): Food Safety bobot = skor maks petunjuk; QC Tugas 3 = draf LHU; ISO template ZIP (DOCX + XLSX)
        $this->assertSame([15, 20, 25, 10, 30], array_column(Exam::where('exams_code', 'exms-v2-fsms-praktik')->firstOrFail()->praktik_aspek, 'bobot'));
        $this->assertStringNotContainsString('ketidakpastian', json_encode(Exam::where('exams_code', 'exms-v2-qc-praktik')->firstOrFail()->praktik_aspek));
        $this->assertStringEndsWith('.zip', Exam::where('exams_code', 'exms-v2-iso17025-praktik')->value('praktik_template_name'));
        // R&D: rubrik per nomor soal dikelompokkan per tugas (30/30/20/20)
        $rnd = Exam::where('exams_code', 'exms-v2-rnd-praktik')->firstOrFail()->praktik_aspek;
        $this->assertSame([15, 15, 15, 15, 10, 10, 20], array_column($rnd, 'bobot'));
        $this->assertStringStartsWith('Tugas 1:', $rnd[0]['kelompok']);
        $this->assertSame([90, 70, 50, 30, 10], array_column($rnd[0]['kriteria'], 'min'));
        // ISO 17025: tabel kriteria unjuk kerja 4 × 25%
        $iso = Exam::where('exams_code', 'exms-v2-iso17025-praktik')->firstOrFail()->praktik_aspek;
        $this->assertSame('Penyusunan Instruksi Kerja Pengujian', $iso[0]['nama']);
        // Koreksi pengguna: GLP soal 26 membawa konteks soal 25; QC soal 99 kunci C
        $glpPg = Question::where('exam_id', Exam::where('exams_code', 'exms-v2-glp-pg')->value('id'))->orderBy('id')->skip(25)->first();
        $this->assertStringContainsString('Melakukan Persiapan Penerapan GLP', $glpPg->question);
        $this->assertStringContainsString('Apakah hal tersebut?', $glpPg->question);
        $this->assertSame(3, (int) Question::where('exam_id', Exam::where('exams_code', 'exms-v2-qc-pg')->value('id'))->orderBy('id')->skip(98)->value('answer'));
        // Opsi PG terakhir tidak membawa catatan kaki dokumen / judul bagian berikutnya
        $this->assertSame('Teguran lisan saja', Question::where('exam_id', Exam::where('exams_code', 'exms-v2-panelis-pg')->value('id'))
            ->orderBy('id')->skip(19)->value('option_4'));
    }

    public function test_lim_hanya_ujian_keterampilan_tugas_mandiri_2_dan_3(): void
    {
        $lim = $this->makeClassroom('LIM');
        File::put("{$this->templates}/lim.zip", 'isi lim.zip');

        $this->pasang(['--skema' => ['lim'], '--dry-run' => true])
            ->expectsOutputToContain('— (tanpa PG)')
            ->assertSuccessful();
        $this->pasang(['--skema' => ['lim']])->assertSuccessful();

        // Paket tanpa PG/Esai: hanya ujian keterampilan yang dibuat, ujian PG/Esai lama skema tetap dipakai
        $this->assertNull(Exam::where('exams_code', 'exms-v2-lim-pg')->first());
        $this->assertNull(Exam::where('exams_code', 'exms-v2-lim-esai')->first());
        $praktik = Exam::where('exams_code', 'exms-v2-lim-praktik')->firstOrFail();
        $this->assertSame($lim->id, $praktik->classroom_id);
        $this->assertSame(120, (int) $praktik->duration);
        $this->assertSame('isi lim.zip', Storage::disk('private')->get($praktik->praktik_template_path));
        // Bagian A (Tugas Mandiri 2) A1–A4 + Bagian B (Tugas Mandiri 3), 5 aspek @20% bergerbang
        $this->assertSame([20, 20, 20, 20, 20], array_column($praktik->praktik_aspek, 'bobot'));
        $this->assertSame([76, 51, 26, 0], array_column($praktik->praktik_aspek[0]['kriteria'], 'min'));
        $this->assertSame(50, $praktik->praktik_aspek[2]['maks_gerbang']);
        $this->assertStringContainsString('Tugas Mandiri 2', $praktik->praktik_panduan);
        $this->assertStringContainsString('PT Nusantara Pangan Sejahtera', $praktik->praktik_panduan);
        $this->assertStringNotContainsStringIgnoringCase('kunci jawaban', $praktik->praktik_panduan);
        $this->assertStringContainsString('95,44', $praktik->praktik_rubrik);

        // Komposisi disamakan dengan HSE/ESG/CLO
        $scheme = \App\Models\GradingScheme::where('classroom_id', $lim->id)->firstOrFail();
        $this->assertSame([70.0, 22.5, 7.5, 60.0], [(float) $scheme->bobot_ujian_tulis, (float) $scheme->bobot_wawancara,
            (float) $scheme->bobot_praktik_1, (float) $scheme->nilai_kelulusan]);
    }

    /** ToT OBE: hanya Ujian Praktik (RPS OBE + bobot + ketercapaian), ujian PG/Esai lama tetap; sesi lama beku di komposisi lama. */
    public function test_tot_obe_hanya_ujian_praktik_rps_dan_sesi_lama_dibekukan(): void
    {
        $tot = $this->makeClassroom('ToT');
        \App\Models\GradingScheme::create(['classroom_id' => $tot->id, 'bobot_pg' => 45.5, 'bobot_esai' => 24.5, 'bobot_wawancara' => 30,
            'bobot_ujian_tulis' => 70, 'proporsi_pg' => 65, 'nilai_kelulusan' => 60]);
        $sesiLama = $this->makeSession($this->makeExam($tot));
        File::put("{$this->templates}/tot.docx", 'isi tot.docx');

        $this->pasang(['--skema' => ['tot'], '--dry-run' => true])
            ->expectsOutputToContain('— (tanpa PG)')
            ->assertSuccessful();
        $this->pasang(['--skema' => ['tot'], '--perbarui' => true])
            ->expectsOutputToContain("Sesi lama tetap memakai komposisi lama (dibekukan): #{$sesiLama->id}")
            ->assertSuccessful();

        $this->assertNull(Exam::where('exams_code', 'exms-v2-tot-pg')->first());
        $this->assertNull(Exam::where('exams_code', 'exms-v2-tot-esai')->first());
        $praktik = Exam::where('exams_code', 'exms-v2-tot-praktik')->firstOrFail();
        $this->assertSame($tot->id, $praktik->classroom_id);
        $this->assertSame(Exam::TYPE_PRAKTIK, $praktik->type);
        $this->assertSame(120, (int) $praktik->duration);
        $this->assertSame('isi tot.docx', Storage::disk('private')->get($praktik->praktik_template_path));

        // 5 aspek bergerbang: RPS (25/20/15), penetapan bobot (15), ketercapaian & CQI (25)
        $aspek = $praktik->praktik_aspek;
        $this->assertSame([25, 20, 15, 15, 25], array_column($aspek, 'bobot'));
        $this->assertSame([76, 51, 26, 0], array_column($aspek[0]['kriteria'], 'min'));
        $this->assertSame(50, $aspek[4]['maks_gerbang']);
        $this->assertStringStartsWith('Tugas 3', $aspek[4]['kelompok']);

        // Panduan peserta tanpa kunci; kunci Bagian C hanya di rubrik asesor
        $this->assertStringContainsString('Statistika Bisnis', $praktik->praktik_panduan);
        $this->assertStringContainsString('Durasi 120 menit', $praktik->praktik_panduan);
        foreach (['77,20', '65,43', '73,75', '70,25'] as $kunci) {
            $this->assertStringNotContainsString($kunci, $praktik->praktik_panduan);
            $this->assertStringContainsString($kunci, $praktik->praktik_rubrik);
        }

        // Komposisi disamakan HSE/ESG/CLO/LIM; sesi ToT lama tetap Tulis 70 + Lisan 30
        $scheme = \App\Models\GradingScheme::where('classroom_id', $tot->id)->firstOrFail();
        $this->assertSame([70.0, 22.5, 7.5, 60.0], [(float) $scheme->bobot_ujian_tulis, (float) $scheme->bobot_wawancara,
            (float) $scheme->bobot_praktik_1, (float) $scheme->nilai_kelulusan]);
        $lama = \App\Models\GradingScheme::forSession($sesiLama->fresh());
        $this->assertTrue($lama->frozen);
        $this->assertSame([30.0, 0.0], [(float) $lama->bobot_wawancara, (float) $lama->bobot_praktik_1]);
    }

    public function test_kelas_dengan_kode_lama_atau_kode_lain_tetap_ditemukan(): void
    {
        // Database produksi: Food Safety masih FSI, ISO 17025 masih ISL, Panelis memakai kode lain
        $fsi = \App\Models\Classroom::forceCreate(['classrooms_code' => 'FSI', 'title' => 'Food Safety Management Officer']);
        $isl = \App\Models\Classroom::forceCreate(['classrooms_code' => 'ISL', 'title' => 'Laboratory Quality System Officer ISO/IEC 17025']);
        $pan = \App\Models\Classroom::forceCreate(['classrooms_code' => 'PTS', 'title' => 'Panelis Terlatih Pengujian Sensori Pangan']);
        foreach (['fsms.docx', 'iso17025.zip', 'panelis.docx'] as $f) {
            File::put("{$this->templates}/{$f}", "isi {$f}");
        }

        $this->pasang(['--skema' => ['fsms', 'iso17025', 'panelis'], '--dry-run' => true])
            ->expectsOutputToContain('FSI — Food Safety Management Officer (paket: FMO)')
            ->assertSuccessful();

        $this->pasang(['--skema' => ['fsms', 'iso17025', 'panelis']])->assertSuccessful();

        foreach (['fsms' => $fsi, 'iso17025' => $isl, 'panelis' => $pan] as $key => $classroom) {
            foreach (['pg', 'praktik'] as $part) {
                $this->assertSame($classroom->id, Exam::where('exams_code', "exms-v2-{$key}-{$part}")->value('classroom_id'), "{$key} {$part}");
            }
        }
        $this->assertSame($fsi->id, Exam::where('exams_code', 'exms-v2-fsms-esai')->value('classroom_id'));
        $this->assertTrue(\App\Models\GradingScheme::where('classroom_id', $pan->id)->exists());
    }

    public function test_judul_yang_cocok_lebih_dari_satu_kelas_tidak_dipakai(): void
    {
        \App\Models\Classroom::forceCreate(['classrooms_code' => 'PT1', 'title' => 'Panelis Terlatih A']);
        \App\Models\Classroom::forceCreate(['classrooms_code' => 'PT2', 'title' => 'Panelis Terlatih B']);

        $this->pasang(['--skema' => ['panelis']])->expectsOutputToContain('tidak ditemukan')->assertSuccessful();
        $this->assertSame(0, Exam::count());
    }

    public function test_hse_praktik_dinilai_per_kuk(): void
    {
        $this->classrooms();
        $this->templateFiles();
        $this->pasang(['--skema' => ['hse']])->assertSuccessful();

        // RUBRIK PENILAIAN PRAKTIK (KRITERIA UNJUK KERJA): Tugas 1 35% (1 KUK), Tugas 2 35% (2 KUK), Tugas 3 30% (3 KUK)
        $aspek = Exam::where('exams_code', 'exms-v2-hse-praktik')->firstOrFail()->praktik_aspek;
        $this->assertCount(6, $aspek);
        $this->assertEqualsWithDelta([35, 17.5, 17.5, 10, 10, 10], array_column($aspek, 'bobot'), 0.001);
        $this->assertSame('Prosedur Penggunaan Eye Wash', $aspek[4]['nama']);
        $this->assertStringStartsWith('Tugas 3', $aspek[4]['kelompok']);
        $this->assertSame([76, 51, 26, 0], array_column($aspek[0]['kriteria'], 'min'));
    }

    public function test_revisi_paket_24_25_hse_legal_lifting(): void
    {
        $this->classrooms();
        $this->templateFiles();
        $this->pasang(['--skema' => ['hse', 'legal', 'lifting']])->assertSuccessful();

        $hse = Exam::where('exams_code', 'exms-v2-hse-praktik')->firstOrFail();
        $this->assertStringContainsString('ketiga tugas', $hse->praktik_panduan);
        $this->assertStringContainsString('Matriks Risiko', $hse->praktik_panduan);
        $this->assertStringEndsWith('.zip', Exam::where('exams_code', 'exms-v2-legal-praktik')->value('praktik_template_name'));
        $this->assertStringNotContainsString('ASTuntuk', Exam::where('exams_code', 'exms-v2-legal-praktik')->value('praktik_panduan'));
        $this->assertStringContainsString('Kobelco SL6000', Exam::where('exams_code', 'exms-v2-lifting-praktik')->value('praktik_panduan'));
    }

    public function test_esg_praktik_sesuai_fr_ia_04_rev(): void
    {
        $this->classrooms();
        $this->templateFiles();
        $this->pasang(['--skema' => ['esg']])->assertSuccessful();

        $exam = Exam::where('exams_code', 'exms-v2-esg-praktik')->firstOrFail();
        $this->assertStringContainsString('LEMBAR DATA KASUS — PT XYZ', $exam->praktik_panduan);
        $this->assertStringContainsString('D. Tugas 4 — Ringkasan Bahan Pengungkapan', $exam->praktik_panduan);
        // Tugas 1–4 @25%, rentang 76–100 / 51–75 / 26–50 / 0–25, gerbang kritis → maks. 50
        $this->assertSame([25, 25, 25, 25], array_column($exam->praktik_aspek, 'bobot'));
        $this->assertSame([76, 51, 26, 0], array_column($exam->praktik_aspek[0]['kriteria'], 'min'));
        $this->assertCount(2, $exam->praktik_aspek[1]['gerbang']);
        $this->assertSame(50, $exam->praktik_aspek[0]['maks_gerbang']);
        $this->assertCount(5, $exam->praktik_aspek[3]['poin_kunci']);
        $this->assertStringContainsString('REKAPITULASI NILAI', $exam->praktik_rubrik);
        // Rubrik Tugas 2 merujuk tabel rentang acuan (dulu "Bagian G" yang tidak ada di dokumen Rev)
        $this->assertStringContainsString('Rentang acuan Tugas 2', $exam->praktik_rubrik);
        $this->assertStringNotContainsString('Bagian G', json_encode($exam->praktik_aspek));
    }

    public function test_corporate_legal_praktik_hanya_satu_studi_kasus(): void
    {
        $panduan = json_decode(File::get(database_path('data/paket-soal/v2/legal.json')), true)['praktik']['panduan'];

        $this->assertStringStartsWith("Studi Kasus\n", $panduan);   // tanpa nomor (dulu "Studi Kasus 2")
        $this->assertStringNotContainsString('Studi Kasus 2', $panduan);
        $this->assertStringContainsString('SURAT KUASA KHUSUS', $panduan);
        $this->assertStringNotContainsString('Studi Kasus 1', $panduan);
        $this->assertStringNotContainsString('LEGAL OPINION', $panduan);
    }

    /** Simulasikan Ujian Praktik/Keterampilan Corporate Legal versi lama (dua studi kasus) yang sudah terpasang. */
    private function legalPraktikLama(): Exam
    {
        $this->classrooms();
        $this->templateFiles();
        $this->pasang(['--skema' => ['legal']])->assertSuccessful();

        $exam = Exam::where('exams_code', 'exms-v2-legal-praktik')->firstOrFail();
        $exam->update(['praktik_panduan' => "Studi Kasus 1\nLEGAL OPINION\n\nStudi Kasus 2\nSURAT KUASA"]);
        File::put("{$this->templates}/legal.zip", 'template baru: studi kasus 2 saja');

        return $exam->fresh();
    }

    public function test_perbarui_praktik_menyamakan_ujian_yang_belum_dipakai(): void
    {
        $exam = $this->legalPraktikLama();
        $oldPath = $exam->praktik_template_path;
        $paket = json_decode(File::get(database_path('data/paket-soal/v2/legal.json')), true)['praktik'];

        // Tanpa opsi: hanya diberi tahu, tidak diubah
        $this->pasang(['--skema' => ['legal']])->expectsOutputToContain('pakai --perbarui')->assertSuccessful();
        $this->assertSame($oldPath, $exam->fresh()->praktik_template_path);
        $this->assertStringContainsString('LEGAL OPINION', $exam->fresh()->praktik_panduan);

        // Dry run tidak menyimpan
        $this->pasang(['--skema' => ['legal'], '--perbarui-praktik' => true, '--dry-run' => true])
            ->expectsOutputToContain('diperbarui: panduan, template')->assertSuccessful();
        $this->assertSame($oldPath, $exam->fresh()->praktik_template_path);

        $this->pasang(['--skema' => ['legal'], '--perbarui-praktik' => true])->assertSuccessful();

        $exam->refresh();
        $this->assertSame($paket['panduan'], $exam->praktik_panduan);
        $this->assertNotSame($oldPath, $exam->praktik_template_path);
        $this->assertSame('template baru: studi kasus 2 saja', Storage::disk('private')->get($exam->praktik_template_path));
        Storage::disk('private')->assertMissing($oldPath);
        $this->assertSame(1, Exam::where('exams_code', 'exms-v2-legal-praktik')->count());

        // Dijalankan lagi: sudah sama
        $this->pasang(['--skema' => ['legal'], '--perbarui-praktik' => true])
            ->expectsOutputToContain('sudah sama dengan paket')->assertSuccessful();
        $this->assertSame($exam->praktik_template_path, $exam->fresh()->praktik_template_path);
    }

    public function test_perbarui_praktik_lifting_lama_jadi_dua_bagian(): void
    {
        $this->classrooms();
        $this->templateFiles();
        $this->pasang(['--skema' => ['lifting']])->assertSuccessful();

        // Seperti yang sudah terpasang di server: satu ujian praktik/keterampilan gabungan tanpa batas waktu
        $calc = Exam::where('exams_code', 'exms-v2-lifting-praktik')->firstOrFail();
        Exam::where('exams_code', 'exms-v2-lifting-praktik-2')->delete();
        $kelas = \App\Models\Classroom::where('classrooms_code', 'LHC')->value('title');
        $calc->update(['title' => "{$kelas} - Ujian Praktik/Keterampilan V2", 'duration' => 0, 'praktik_panduan' => 'A. ... B. PRAKTIK GAMBAR ...']);

        $this->pasang(['--skema' => ['lifting'], '--perbarui-praktik' => true, '--dry-run' => true])
            ->expectsOutputToContain('diperbarui: judul, panduan, durasi')
            ->assertSuccessful();

        $this->pasang(['--skema' => ['lifting'], '--perbarui-praktik' => true])->assertSuccessful();

        $calc->refresh();
        $this->assertSame("{$kelas} - Ujian Praktik/Keterampilan V2 - Calculation", $calc->title);
        $this->assertSame(300, (int) $calc->duration);
        $gambar = Exam::where('exams_code', 'exms-v2-lifting-praktik-2')->firstOrFail();
        $this->assertSame(180, (int) $gambar->duration);
        $this->assertSame(2, Exam::where('exams_code', 'like', 'exms-v2-lifting-praktik%')->count());
    }

    public function test_perbarui_praktik_tidak_mengubah_ujian_yang_sudah_dipakai(): void
    {
        $exam = $this->legalPraktikLama();
        $oldPath = $exam->praktik_template_path;

        $classroom = \App\Models\Classroom::where('classrooms_code', 'CLO')->first();
        $session = $this->makeSession(Exam::where('exams_code', 'exms-v2-legal-pg')->first());
        $session->update(['exam_id_praktik' => $exam->id]);
        \App\Models\StudentTask::create([
            'student_id'      => $this->makeStudent($classroom)->id,
            'exam_session_id' => $session->id,
            'file_path'       => 'tugas/hasil.docx',
        ]);

        $this->pasang(['--skema' => ['legal'], '--perbarui-praktik' => true])
            ->expectsOutputToContain('sudah dipakai 1 peserta')->assertSuccessful();

        $exam->refresh();
        $this->assertStringContainsString('LEGAL OPINION', $exam->praktik_panduan);
        $this->assertSame($oldPath, $exam->praktik_template_path);
        Storage::disk('private')->assertExists($oldPath);
    }

    public function test_durasi_dan_komposisi_nilai_sesuai_dokumen_skema(): void
    {
        $this->classrooms();
        $this->templateFiles();
        $this->pasang()->assertSuccessful();

        // Corporate Legal / HSE / ESG: PG 120, Esai 90; Tulis 70 (PG 65) + Lisan 22,5 + Keterampilan 7,5 (= 30 × 75/25%); lulus 60
        foreach (['legal' => 'CLO', 'hse' => 'K3L', 'esg' => 'ESG'] as $key => $code) {
            $this->assertSame(120, (int) Exam::where('exams_code', "exms-v2-{$key}-pg")->value('duration'), $key);
            $this->assertSame(90, (int) Exam::where('exams_code', "exms-v2-{$key}-esai")->value('duration'), $key);
            $scheme = \App\Models\GradingScheme::where('classroom_id', \App\Models\Classroom::where('classrooms_code', $code)->value('id'))->firstOrFail();
            $this->assertSame([45.5, 24.5, 22.5, 7.5, 0.0, 60.0],
                [$scheme->bobot_pg, $scheme->bobot_esai, $scheme->bobot_wawancara, $scheme->bobot_praktik_1, $scheme->bobot_praktik_2, $scheme->nilai_kelulusan], $key);
        }

        // Lifting: PG 60 menit 20%, Praktek Calculation 50%, Praktek Gambar 30%; lulus 70
        $this->assertSame(60, (int) Exam::where('exams_code', 'exms-v2-lifting-pg')->value('duration'));
        $lhc = \App\Models\GradingScheme::where('classroom_id', \App\Models\Classroom::where('classrooms_code', 'LHC')->value('id'))->firstOrFail();
        $this->assertSame([20.0, 0.0, 0.0, 50.0, 30.0, 70.0],
            [$lhc->bobot_pg, $lhc->bobot_esai, $lhc->bobot_wawancara, $lhc->bobot_praktik_1, $lhc->bobot_praktik_2, $lhc->nilai_kelulusan]);
    }

    public function test_perbarui_menyamakan_durasi_dan_komposisi_yang_sudah_ada(): void
    {
        $this->classrooms();
        $esg = \App\Models\Classroom::where('classrooms_code', 'ESG')->first();
        \App\Models\GradingScheme::create(['classroom_id' => $esg->id, 'bobot_pg' => 40, 'bobot_esai' => 35, 'bobot_wawancara' => 25,
            'bobot_ujian_tulis' => 75, 'proporsi_pg' => 53.33, 'nilai_kelulusan' => 70]);
        $this->pasang(['--skema' => ['esg']])->assertSuccessful();

        // Yang sudah ada: durasi ujian diubah manual & komposisi lama tidak ditimpa tanpa --perbarui
        $pg = Exam::where('exams_code', 'exms-v2-esg-pg')->firstOrFail();
        $pg->update(['duration' => 100]);
        $this->assertSame(40.0, \App\Models\GradingScheme::where('classroom_id', $esg->id)->value('bobot_pg') + 0.0);
        $this->pasang(['--skema' => ['esg'], '--dry-run' => true])
            ->expectsOutputToContain('pakai --perbarui')
            ->assertSuccessful();

        $this->pasang(['--skema' => ['esg'], '--perbarui' => true])->assertSuccessful();
        $this->assertSame(120, (int) $pg->fresh()->duration);
        $scheme = \App\Models\GradingScheme::where('classroom_id', $esg->id)->first();
        $this->assertSame([45.5, 24.5, 22.5, 7.5, 60.0], [$scheme->bobot_pg, $scheme->bobot_esai, $scheme->bobot_wawancara, $scheme->bobot_praktik_1, $scheme->nilai_kelulusan]);

        // Ujian yang sudah dikerjakan peserta tidak diubah durasinya
        $pg->refresh()->update(['duration' => 100]);
        $session = $this->makeSession($pg);
        \App\Models\Grade::forceCreate(['grades_code' => 'g-' . Str::random(6), 'exam_id' => $pg->id, 'exam_session_id' => $session->id,
            'student_id' => $this->makeStudent($esg)->id, 'duration' => 0, 'total_correct' => 0, 'grade' => 0, 'start_time' => now()]);
        $this->pasang(['--skema' => ['esg'], '--perbarui' => true])->expectsOutputToContain('sudah dikerjakan peserta')->assertSuccessful();
        $this->assertSame(100, (int) $pg->fresh()->duration);
    }

    /** Skema yang sama: sesi lama (ujian lama) tetap memakai komposisi lama, sesi paket baru memakai komposisi baru. */
    public function test_perbarui_membekukan_komposisi_lama_di_sesi_lama(): void
    {
        $this->classrooms();
        $esg = \App\Models\Classroom::where('classrooms_code', 'ESG')->first();
        \App\Models\GradingScheme::create(['classroom_id' => $esg->id, 'bobot_pg' => 40, 'bobot_esai' => 35, 'bobot_wawancara' => 25,
            'bobot_ujian_tulis' => 75, 'proporsi_pg' => 53.33, 'nilai_kelulusan' => 70]);
        $sesiLama = $this->makeSession($this->makeExam($esg));          // ujian lama skema ESG
        $this->pasang(['--skema' => ['esg']])->assertSuccessful();
        $sesiBaru = $this->makeSession(Exam::where('exams_code', 'exms-v2-esg-pg')->firstOrFail());

        $this->pasang(['--skema' => ['esg'], '--perbarui' => true, '--dry-run' => true])
            ->expectsOutputToContain('1 sesi lama tetap memakai komposisi lama')
            ->assertSuccessful();
        $this->assertNull($sesiLama->fresh()->komposisi_nilai);

        $this->pasang(['--skema' => ['esg'], '--perbarui' => true])
            ->expectsOutputToContain("Sesi lama tetap memakai komposisi lama (dibekukan): #{$sesiLama->id}")
            ->assertSuccessful();

        $lama = \App\Models\GradingScheme::forSession($sesiLama->fresh());
        $baru = \App\Models\GradingScheme::forSession($sesiBaru->fresh());
        $this->assertTrue($lama->frozen);
        $this->assertSame([40.0, 35.0, 25.0, 0.0, 70.0], [$lama->bobot_pg, $lama->bobot_esai, $lama->bobot_wawancara, (float) $lama->bobot_praktik_1, $lama->nilai_kelulusan]);
        $this->assertFalse($baru->frozen);
        $this->assertSame([45.5, 22.5, 7.5, 60.0], [$baru->bobot_pg, $baru->bobot_wawancara, $baru->bobot_praktik_1, $baru->nilai_kelulusan]);
        $this->assertNull($sesiBaru->fresh()->komposisi_nilai);

        // Dijalankan ulang: sesi yang sudah beku tidak ditimpa komposisi baru
        $this->pasang(['--skema' => ['esg'], '--perbarui' => true])->assertSuccessful();
        $this->assertSame(40.0, \App\Models\GradingScheme::forSession($sesiLama->fresh())->bobot_pg);

        // Lepas → sesi mengikuti komposisi skema lagi
        $this->artisan('komposisi-nilai:sesi', ['sesi' => [$sesiLama->id], '--lepas' => true])->assertSuccessful();
        $this->assertNull($sesiLama->fresh()->komposisi_nilai);
        $this->assertSame(45.5, \App\Models\GradingScheme::forSession($sesiLama->fresh())->bobot_pg);
    }

    /** Komposisi lama yang sudah tertimpa di skema dipulihkan manual untuk sesi lama (mis. server: PSP sesi 86). */
    public function test_komposisi_sesi_dibekukan_dengan_nilai_manual(): void
    {
        $psp = $this->makeClassroom('PSP');
        \App\Models\GradingScheme::create(['classroom_id' => $psp->id, 'bobot_pg' => 45.5, 'bobot_esai' => 24.5, 'bobot_wawancara' => 22.5,
            'bobot_praktik_1' => 7.5, 'bobot_ujian_tulis' => 70, 'proporsi_pg' => 65, 'nilai_kelulusan' => 60]);
        $lama = $this->makeSession($this->makeExam($psp));
        $lain = $this->makeSession($this->makeExam($this->makeClassroom('ESG')));
        $nilai = ['--tulis' => 70, '--pg' => 65, '--lisan' => 30, '--praktik1' => 0, '--praktik2' => 0, '--lulus' => 60];

        // Total harus 100; nilai manual hanya bersama --bekukan
        $this->artisan('komposisi-nilai:sesi', ['sesi' => [$lama->id], '--bekukan' => true] + ['--lisan' => 25] + $nilai)->assertFailed();
        $this->artisan('komposisi-nilai:sesi', ['sesi' => [$lama->id]] + $nilai)->assertFailed();
        $this->artisan('komposisi-nilai:sesi', ['sesi' => [$lain->id], '--skema' => 'PSP'])->assertFailed();   // bukan sesi PSP

        $this->artisan('komposisi-nilai:sesi', ['--skema' => 'PSP', '--bekukan' => true, '--dry-run' => true] + $nilai)->assertSuccessful();
        $this->assertNull($lama->fresh()->komposisi_nilai);

        $this->artisan('komposisi-nilai:sesi', ['sesi' => [$lama->id], '--skema' => 'PSP', '--bekukan' => true] + $nilai)
            ->expectsOutputToContain('dibekukan → Tulis 70 (PG 65%) + Lisan 30, lulus ≥60')
            ->assertSuccessful();
        $s = \App\Models\GradingScheme::forSession($lama->fresh());
        $this->assertSame([45.5, 24.5, 30.0, 0.0, 60.0], [$s->bobot_pg, $s->bobot_esai, $s->bobot_wawancara, $s->bobot_praktik_1, $s->nilai_kelulusan]);
        $this->assertNull($lain->fresh()->komposisi_nilai);
    }

    public function test_skema_tanpa_kelas_dilewati(): void
    {
        $this->makeClassroom('ESG');

        $this->pasang()->expectsOutputToContain('tidak ditemukan')->assertSuccessful();

        $this->assertNotNull(Exam::where('exams_code', 'exms-v2-esg-pg')->first());
        $this->assertNull(Exam::where('exams_code', 'exms-v2-lifting-pg')->first());
    }

    public function test_data_rusak_ditolak_tanpa_memasang_apa_pun(): void
    {
        $this->classrooms();
        $versi = 'zz-test-' . Str::lower(Str::random(6));
        $dir = database_path("data/paket-soal/{$versi}");
        File::ensureDirectoryExists($dir);

        try {
            File::put("{$dir}/esg.json", json_encode([
                'classroom_code' => 'ESG',
                'pilihan_ganda'  => [
                    ['no' => 1, 'blocks' => [['text' => 'Soal']], 'options' => ['A', 'B'], 'answer' => 3],
                    ['no' => 2, 'blocks' => [['text' => 'Soal'], ['image' => 'esg/tidak-ada.png']], 'options' => ['A', 'B'], 'answer' => 1],
                ],
            ]));

            $this->artisan('paket-soal:pasang', ['versi' => $versi, '--force' => true])
                ->expectsOutputToContain('kunci tidak valid')
                ->expectsOutputToContain('tidak ada')
                ->assertFailed();

            $this->assertSame(0, Exam::count());

            // Paket tanpa PG, esai, maupun praktik ditolak
            File::put("{$dir}/esg.json", json_encode(['classroom_code' => 'ESG']));
            $this->artisan('paket-soal:pasang', ['versi' => $versi, '--force' => true])
                ->expectsOutputToContain('paket kosong')
                ->assertFailed();
        } finally {
            File::deleteDirectory($dir);
        }
    }
}
