<?php

namespace Tests\Feature;

use App\Models\AnswerEssay;
use App\Models\Essay;
use App\Models\ParticipantResult;
use App\Models\Question;
use App\Support\Analitik\MinHash;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesExamFixtures;
use Tests\TestCase;

/** php artisan analitik:ekspor — CSV untuk gudang analitik / Superset, tanpa data pribadi. */
class AnalitikEksporTest extends TestCase
{
    use RefreshDatabase, CreatesExamFixtures;

    /**
     * Kontrak dengan pengolah analitik (repo analitik-edukia, analitik_edukia/kontrak.py). Test ini sengaja gagal
     * bila kolom ekspor berubah: ganti nama/hapus kolom → naikkan VERSI_FORMAT dan perbarui kontrak.py; kolom
     * baru → tambahkan di sini (pengolah lama tetap jalan).
     */
    private const KOLOM = [
        'skema' => ['skema_id', 'kode', 'kode_skema', 'judul'],
        'peserta_sesi' => ['sesi_id', 'peserta_id'],
        'sesi' => ['sesi_id', 'judul', 'skema_id', 'kode_batch', 'mulai', 'selesai', 'ada_wawancara', 'verifikasi_tuk', 'ujian_pg_id', 'ujian_esai_id', 'ujian_praktik_id', 'ujian_praktik2_id', 'pengambil_keputusan_id', 'jumlah_peserta', 'dilacak', 'remidi', 'bobot_tulis', 'proporsi_pg', 'bobot_wawancara', 'bobot_praktik_1', 'bobot_praktik_2', 'nilai_lulus', 'komposisi_beku'],
        'ujian' => ['ujian_id', 'kode', 'judul', 'tipe', 'skema_id', 'durasi_menit', 'versi_paket', 'acak_soal', 'acak_opsi'],
        'soal_pg' => ['soal_id', 'ujian_id', 'nomor', 'jumlah_opsi', 'kunci', 'cuplikan'],
        'jawaban_pg' => ['sesi_id', 'ujian_id', 'soal_id', 'peserta_id', 'pilihan', 'benar', 'ragu'],
        'nilai_ujian' => ['sesi_id', 'ujian_id', 'peserta_id', 'mulai', 'selesai', 'nilai', 'jumlah_benar'],
        'soal_esai' => ['soal_id', 'ujian_id', 'nomor', 'ada_rubrik', 'cuplikan', 'kunci_jumlah_kata', 'kunci_sidik'],
        'jawaban_esai' => ['sesi_id', 'ujian_id', 'soal_id', 'peserta_id', 'skor', 'asesor_id', 'dinilai_pada', 'jumlah_kata', 'sidik', 'ragu'],
        'wawancara' => ['sesi_id', 'peserta_id', 'asesor_id', 'gaya_wawancara', 'penguasaan_materi', 'kemampuan_hadapi_pertanyaan', 'hasil_worksheet', 'total', 'dinilai_pada'],
        'praktik' => ['sesi_id', 'peserta_id', 'bagian', 'skor', 'asesor_id', 'dinilai_pada'],
        'praktik_percobaan' => ['sesi_id', 'peserta_id', 'bagian', 'ujian_id', 'mulai', 'durasi_menit', 'diunggah_pada'],
        'penugasan_asesor' => ['asesor_id', 'sesi_id', 'peserta_id'],
        'peserta' => ['peserta_id', 'pemohon_id', 'no_peserta', 'skema_id', 'institusi', 'jenis_kelamin', 'pendidikan', 'kelompok_usia', 'aktif'],
        'hasil' => ['sesi_id', 'peserta_id', 'terdaftar', 'percobaan', 'nilai_pg', 'nilai_esai', 'nilai_wawancara', 'nilai_praktik', 'nilai_akhir', 'keputusan', 'pk_verifikasi_pada', 'ms_verifikasi_pada', 'final', 'final_pada', 'sk_terkirim_pada', 'sp_terkirim_pada', 'dokumen_tuntas', 'punya_sertifikat', 'berlaku_sampai', 'dengan_kan', 'fr_ak_14_ditandatangani', 'materai_status'],
        'permohonan' => ['permohonan_id', 'pemohon_id', 'peserta_id', 'skema_id', 'sesi_id', 'status', 'tujuan_asesmen', 'konteks_asesmen', 'dibuat_pada', 'diajukan_pada', 'disetujui_pada', 'asesor_verifikasi_pada', 'rekomendasi_asesor', 'materai_status', 'materai_biaya', 'materai_dibayar_pada', 'materai_dibubuhkan_pada'],
        'penilaian_awal' => ['permohonan_id', 'skema_id', 'revisi', 'skor', 'ambang', 'layak'],
        'penilaian_awal_kriteria' => ['permohonan_id', 'revisi', 'kriteria', 'label', 'skor', 'skor_maks'],
        'tuk' => ['sesi_id', 'peserta_id', 'revisi', 'lokasi', 'kesimpulan_awal', 'kesimpulan_ulang', 'kesimpulan_akhir', 'hasil_pemantauan', 'jumlah_tidak_sesuai', 'diverifikasi_pada'],
        'kerjakan_ulang' => ['sesi_id', 'peserta_id', 'ujian_id', 'durasi_menit', 'jawaban_tersimpan', 'dibuat_pada'],
        'staf' => ['staf_id', 'nama', 'peran'],
    ];

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->folder = storage_path('framework/testing/analitik-' . Str::random(8));
        config(['app.timezone' => 'UTC', 'analitik.zona_waktu' => 'Asia/Jakarta']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);
        parent::tearDown();
    }

    public function test_ekspor_tanpa_data_pribadi_dan_memakai_aturan_aplikasi(): void
    {
        [$aktif, $keluar, $session] = $this->siapkanData();

        $this->artisan('analitik:ekspor', ['--folder' => $this->folder])->assertSuccessful();

        $manifest = json_decode(File::get("{$this->folder}/manifest.json"), true);
        $this->assertSame(1, $manifest['versi_format']);
        $this->assertFalse($manifest['dengan_nama']);
        foreach (array_keys($manifest['tabel']) as $tabel) {
            $this->assertFileExists("{$this->folder}/{$tabel}.csv");
        }
        $this->assertSame([], glob("{$this->folder}/*.tmp"));

        // Data pribadi tidak ada di file mana pun; nama peserta hanya dengan --dengan-nama.
        $semua = collect(File::files($this->folder))->map(fn ($f) => File::get($f))->implode("\n");
        foreach (['3171234567890001', 'budi@contoh.test', '081234567890', 'Jl. Rahasia 7', 'Budi Santoso', 'jawaban rahasia', 'rumah pak rt'] as $pribadi) {
            $this->assertStringNotContainsString($pribadi, $semua, "Data pribadi bocor: {$pribadi}");
        }

        $peserta = $this->baca('peserta');
        $this->assertArrayNotHasKey('nama', $peserta[0]);
        $baris = collect($peserta)->firstWhere('peserta_id', (string) $aktif->id);
        $this->assertSame('35-44', $baris['kelompok_usia']);
        $this->assertSame('S1', $baris['pendidikan']);

        // terdaftar = ParticipantResult::enrolled(): akun nonaktif tidak dihitung.
        $hasil = collect($this->baca('hasil'))->keyBy('peserta_id');
        $this->assertSame('1', $hasil[(string) $aktif->id]['terdaftar']);
        $this->assertSame('0', $hasil[(string) $keluar->id]['terdaftar']);
        $this->assertSame('1', $hasil[(string) $aktif->id]['dokumen_tuntas']);
        $this->assertSame(['sesi_id' => (string) $session->id, 'peserta_id' => (string) $aktif->id], $this->baca('peserta_sesi')[0]);
        $this->assertCount(1, $this->baca('peserta_sesi'));

        // Waktu yang ditulis aplikasi (UTC) → WIB; jam sesi (input lokal) tidak digeser.
        $nilai = collect($this->baca('nilai_ujian'))->firstWhere('peserta_id', (string) $aktif->id);
        $this->assertSame('2026-03-01 08:00:00', $nilai['mulai']);
        $this->assertSame('2026-03-01 09:30:00', $this->baca('sesi')[0]['mulai']);

        // Jawaban PG: pilihan asli & benar/salah; esai hanya sidik MinHash.
        $pg = $this->baca('jawaban_pg');
        $this->assertSame(['2', '1'], [$pg[0]['pilihan'], $pg[0]['benar']]);
        $esai = $this->baca('jawaban_esai');
        $this->assertSame($esai[0]['sidik'], $esai[1]['sidik']);
        $this->assertSame(MinHash::JUMLAH * 8, strlen($esai[0]['sidik']));
        $this->assertSame('4', $esai[0]['jumlah_kata']);

        // Lokasi TUK teks bebas (Rev.0) tidak diekspor; pilihan baku (Rev.1) ya.
        $this->assertSame(['', 'Tempat Tinggal'], collect($this->baca('tuk'))->pluck('lokasi')->sort()->values()->all());

        $this->artisan('analitik:ekspor', ['--folder' => $this->folder, '--dengan-nama' => true])->assertSuccessful();
        $this->assertSame('Budi Santoso', collect($this->baca('peserta'))->firstWhere('peserta_id', (string) $aktif->id)['nama']);
    }

    public function test_daftar_kolom_ekspor_terkunci_dan_tercatat_di_manifest(): void
    {
        $this->artisan('analitik:ekspor', ['--folder' => $this->folder])->assertSuccessful();

        $manifest = json_decode(File::get("{$this->folder}/manifest.json"), true);
        $this->assertEquals(self::KOLOM, $manifest['kolom'],
            'Kolom ekspor analitik berubah: perbarui juga analitik_edukia/kontrak.py di repo analitik-edukia (lihat komentar KOLOM).');
        foreach ($manifest['kolom'] as $file => $kolom) {
            $header = str_getcsv(strtok(File::get("{$this->folder}/{$file}.csv"), "
"), ',', '"', '');
            $this->assertSame($kolom, $header, "{$file}.csv");
        }
    }

    public function test_minhash_membedakan_jawaban_mirip_dan_berbeda(): void
    {
        $asli  = '<p>Hazard adalah sumber bahaya yang berpotensi menimbulkan cedera, sedangkan risiko adalah kombinasi kemungkinan dan keparahan.</p>';
        $salin = '<p>Hazard adalah sumber bahaya yang berpotensi menimbulkan cedera, sedangkan risiko adalah kombinasi kemungkinan dan keparahan dampaknya.</p>';
        $lain  = '<ol><li>Identifikasi aspek lingkungan</li><li>Tetapkan tujuan ESG dan indikator kinerja tahunan perusahaan</li></ol>';

        $this->assertSame(MinHash::sidik($asli), MinHash::sidik(strtoupper(strip_tags($asli))));   // tag & huruf besar diabaikan
        $this->assertGreaterThan(0.7, MinHash::kemiripan(MinHash::sidik($asli), MinHash::sidik($salin)));
        $this->assertLessThan(0.1, MinHash::kemiripan(MinHash::sidik($asli), MinHash::sidik($lain)));
        $this->assertNull(MinHash::sidik('<p> &nbsp; </p>'));
        $this->assertSame(['satu', 'dua'], MinHash::kata('<p>satu</p><p>dua</p>'));
    }

    /** @return array<int, array<string, string>> */
    private function baca(string $tabel): array
    {
        $baris = array_map(fn ($l) => str_getcsv($l, ',', '"', ''), file("{$this->folder}/{$tabel}.csv", FILE_IGNORE_NEW_LINES));
        $kolom = array_shift($baris);

        return array_map(fn ($b) => array_combine($kolom, $b), $baris);
    }

    private function siapkanData(): array
    {
        $classroom = $this->makeClassroom('LEM');
        $pg   = $this->makeExam($classroom);
        $esai = $this->makeExam($classroom, 'Essay', 90);
        $session = $this->makeSession($pg, $esai);
        $session->forceFill(['start_time' => '2026-03-01 09:30:00', 'end_time' => '2026-03-01 15:00:00'])->save();

        $pemohon = DB::table('participants')->insertGetId([
            'name' => 'Budi Santoso', 'email' => 'budi@contoh.test', 'password' => 'x', 'nik' => '3171234567890001',
            'hp' => '081234567890', 'alamat_rumah' => 'Jl. Rahasia 7', 'tanggal_lahir' => now()->subYears(40)->toDateString(),
            'kualifikasi_pendidikan' => 'S1', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $aktif = $this->makeStudent($classroom);
        $aktif->forceFill(['name' => 'Budi Santoso', 'participant_id' => $pemohon])->save();
        $keluar = $this->makeStudent($classroom);
        $keluar->forceFill(['is_active' => false])->save();

        [, $grade] = $this->enroll($aktif, $pg, $session);
        $this->enroll($aktif, $esai, $session);
        $this->enroll($keluar, $pg, $session);
        $grade->forceFill(['start_time' => '2026-03-01 01:00:00', 'end_time' => '2026-03-01 02:00:00', 'grade' => 100])->save();

        $soal = Question::forceCreate(['exam_id' => $pg->id, 'question' => '<p>Ibu kota?</p>', 'option_1' => 'A', 'option_2' => 'B', 'answer' => 2]);
        DB::table('answers')->insert([
            'answers_code' => 'a-' . Str::random(6), 'exam_id' => $pg->id, 'exam_session_id' => $session->id, 'question_id' => $soal->id,
            'student_id' => $aktif->id, 'question_order' => 1, 'answer_order' => '1,2', 'answer' => 2, 'is_correct' => 'Y',
        ]);

        $essay = Essay::forceCreate(['exam_id' => $esai->id, 'essays_code' => 'E' . Str::random(6), 'question' => 'Jelaskan', 'answer' => '-']);
        foreach ([$aktif, $keluar] as $s) {
            AnswerEssay::forceCreate([
                'answeressays_code' => 'ae-' . Str::ulid(), 'exam_id' => $esai->id, 'exam_session_id' => $session->id,
                'essay_id' => $essay->id, 'student_id' => $s->id, 'essay_order' => 1, 'answer_order' => '1',
                'answer' => '<p>Ini jawaban rahasia peserta</p>',
            ]);
        }

        foreach ([$aktif, $keluar] as $s) {
            ParticipantResult::forceCreate([
                'exam_session_id' => $session->id, 'student_id' => $s->id, 'nilai_pg' => 100, 'nilai_akhir' => 100,
                'keputusan' => 'LULUS', 'is_finalized' => true, 'distributed_at' => now(),
            ]);
        }

        foreach (['Rev.0' => 'rumah pak rt', 'Rev.1' => 'Tempat Tinggal'] as $revisi => $lokasi) {
            DB::table('tuk_verifications')->insert([
                'exam_session_id' => $session->id, 'student_id' => $revisi === 'Rev.0' ? $keluar->id : $aktif->id,
                'revision' => $revisi, 'lokasi_peserta' => $lokasi, 'items' => json_encode(['B1' => 'tidak_sesuai']),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return [$aktif, $keluar, $session];
    }
}
