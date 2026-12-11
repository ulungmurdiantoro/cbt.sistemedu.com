<?php

namespace App\Services\Analitik;

use App\Models\Exam;
use App\Services\Analitik\Concerns\MenulisEkspor;
use App\Support\Analitik\MinHash;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Ekspor arsip CBT Edukia lama (database u1739916_cbt_edukia, _2, _3: Jan 2025 – Apr 2026, sebelum sistem ini) untuk
 * gudang analitik — `php artisan analitik:ekspor-arsip`. Formatnya sama persis dengan analitik:ekspor (kontrak
 * analitik_edukia/kontrak.py), ditambah `"jenis": "arsip"` di manifest. Pengolah membacanya sebagai folder kedua
 * (`--arsip`), database aplikasi ini tidak diubah sama sekali.
 *
 * Sistem lama: satu ujian per sesi, tanpa permohonan, wawancara, nilai esai asesor, keputusan, SK/SP. Yang ada hanya
 * peserta, nilai PG, jawaban PG dan teks jawaban esai (diekspor sebagai jumlah kata + sidik MinHash, tanpa teks).
 *
 * ID:
 * - skema/ujian/soal: ID asli. Bank soal sistem ini berasal dari database lama yang sama (ID & kode sama); ujian yang
 *   sudah dihapus di sini (mis. 7/8 Lead Implementer SPMI versi lama) tetap terbawa dari arsip.
 * - sesi & peserta: `nomor sumber × ID_OFFSET + id lama` — ID lama bentrok dengan ID sistem ini. No. Peserta lama
 *   tidak unik antar-database (IMR.3.2025.* dipakai orang berbeda di _1 dan _2), jadi peserta tidak disatukan.
 * - Sesi PG dan Esai lama yang kelas & tanggalnya sama digabung jadi satu sesi (ujian_pg_id + ujian_esai_id), dipasangkan
 *   lewat peserta yang sama terbanyak; sesi analitik memakai ID sesi PG-nya.
 *
 * Sertifikat lama (opsional, database `verifikasi-sertifikat`, tabel penerima_sertifs: 104 sertifikat Apr 2024 – Jul 2025,
 * sebelum sistem ini menerbitkan sertifikat) → `sertifikat_lama.csv`: hanya skema, batch, No. Sertifikat (sudah publik lewat
 * situs verifikasi), tanggal terbit & berakhir — tanpa nama, gelar, No. SK. Tidak tertaut ke peserta (tabel itu tidak
 * menyimpan No. Peserta); dipakai pengolah untuk Resertifikasi. Tanggal "April 2024" (tanpa hari) = tanggal 1.
 *
 * Dibuang: akun uji (No. Peserta tidak berpola kode.batch.tahun.urut) dan sesi yang tidak punya peserta lagi.
 * Waktu: aplikasi lama ber-APP_TIMEZONE Asia/Jakarta — grades.start_time/end_time (DATETIME) tersimpan WIB (terukur: tepat
 * 7 jam setelah answers.created_at, kolom TIMESTAMP yang di dump tersimpan UTC). Jam sesi sudah lokal.
 */
class EksporArsipAnalitikService
{
    use MenulisEkspor;

    public const ID_OFFSET = 1_000_000;

    /** No. Peserta resmi {kode}.{batch}.{tahun}.{urut}; selain itu akun uji. */
    private const POLA_NO_PESERTA = '/^[A-Za-z0-9]+\.[0-9A-Za-z]+\.[0-9]{4}\.[0-9]+$/';

    private const TIPE_PG = 'Pilihan Ganda';

    /** Berkas tambahan arsip (tidak ada di analitik:ekspor). */
    public const KOLOM_TAMBAHAN = [
        'sertifikat_lama' => ['sertifikat_id', 'no_sertifikat', 'skema_id', 'batch', 'terbit_pada', 'berlaku_sampai'],
    ];

    private const BULAN = [
        'januari' => 1, 'februari' => 2, 'maret' => 3, 'april' => 4, 'mei' => 5, 'juni' => 6,
        'juli' => 7, 'agustus' => 8, 'september' => 9, 'oktober' => 10, 'november' => 11, 'desember' => 12,
    ];

    /** @var array<int, ConnectionInterface> nomor sumber => koneksi */
    private array $sumber = [];

    /** @var array<int, array<int, int>> [sumber => [id sesi lama => sesi_id analitik]] */
    private array $petaSesi = [];

    /** @var array<int, array<int, true>> [sumber => [id student lama => true]] peserta yang diekspor */
    private array $pesertaSah = [];

    /**
     * @param  array<int, string>  $sumber  [nomor sumber (1–999) => nama koneksi database lama]; nomor menentukan ID
     *                                       analitik, jadi harus tetap sama setiap kali diekspor ulang
     * @param  string|null  $sertifikat  koneksi database verifikasi-sertifikat lama (penerima_sertifs); null = kosong
     * @return array<string, int> jumlah baris per file
     */
    public function ekspor(string $folder, array $sumber, bool $denganNama = false, string $zonaSumber = 'Asia/Jakarta',
        ?string $sertifikat = null): array
    {
        $dbSertifikat = $sertifikat !== null ? DB::connection($sertifikat) : null;
        if ($sumber === []) {
            throw new InvalidArgumentException('Tidak ada database sumber.');
        }
        ksort($sumber);
        $this->sumber = [];
        foreach ($sumber as $n => $koneksi) {
            if (!is_int($n) || $n < 1 || $n > 999) {
                throw new InvalidArgumentException("Nomor sumber harus 1–999, bukan {$n}.");
            }
            $this->sumber[$n] = DB::connection($koneksi);
        }
        $this->petaSesi   = [];
        $this->pesertaSah = [];

        return $this->jalankanEkspor($folder, $zonaSumber, function () use ($denganNama, $dbSertifikat) {
            [$sesi, $pesertaSesi] = $this->susunSesi();

            $this->skema();
            $this->tulis('peserta_sesi', ['sesi_id', 'peserta_id'], $pesertaSesi);
            $this->tulis('sesi', self::KOLOM_SESI, $sesi);
            $this->ujian();
            $this->soalPg();
            $this->jawabanPg();
            $this->nilaiUjian();
            $this->soalEsai();
            $this->jawabanEsai();
            $this->peserta($denganNama);
            $this->sertifikatLama($dbSertifikat);

            // Tidak ada di sistem lama: hanya baris judul supaya kontrak pengolah tetap terpenuhi.
            foreach (self::KOSONG as $nama => $kolom) {
                $this->tulis($nama, $kolom, []);
            }
        }, [
            'jenis'             => 'arsip',
            'dengan_nama'       => $denganNama,
            'sesi_dilacak_dari' => null,
            'id_offset'         => self::ID_OFFSET,
            'sumber'            => array_map(fn ($k) => $k->getDatabaseName(), $this->sumber),
            'zona_sumber'       => $zonaSumber,
            'sertifikat'        => $dbSertifikat?->getDatabaseName(),
        ]);
    }

    // ── Sesi & peserta ───────────────────────────────────────────────────────

    /** @return array{0: list<array<string, mixed>>, 1: list<array<string, int>>} baris sesi & peserta_sesi */
    private function susunSesi(): array
    {
        $barisSesi = [];
        $barisPeserta = [];

        foreach ($this->sumber as $n => $db) {
            $noPeserta = $db->table('students')->pluck('no_participant', 'id')
                ->filter(fn ($no) => preg_match(self::POLA_NO_PESERTA, (string) $no));

            $anggota = [];   // [id sesi lama => [student => true]]
            foreach ($db->table('exam_groups')->select('exam_session_id', 'student_id')->orderBy('id')->get() as $g) {
                if ($noPeserta->has($g->student_id)) {
                    $anggota[$g->exam_session_id][$g->student_id] = true;
                }
            }

            $sesiLama = $db->table('exam_sessions')
                ->join('exams', 'exams.id', '=', 'exam_sessions.exam_id')
                ->select('exam_sessions.id', 'exam_sessions.exam_id', 'exam_sessions.title', 'exam_sessions.start_time',
                    'exam_sessions.end_time', 'exams.type', 'exams.classroom_id')
                ->orderBy('exam_sessions.id')->get()
                ->filter(fn ($s) => !empty($anggota[$s->id]));

            foreach ($this->pasangkan($sesiLama, $anggota) as [$pg, $esai]) {
                $bagian  = array_values(array_filter([$pg, $esai]));
                $id      = $n * self::ID_OFFSET + $bagian[0]->id;
                $peserta = [];
                foreach ($bagian as $s) {
                    $this->petaSesi[$n][$s->id] = $id;
                    $peserta += $anggota[$s->id];
                }
                ksort($peserta);
                foreach (array_keys($peserta) as $st) {
                    $this->pesertaSah[$n][$st] = true;
                    $barisPeserta[] = ['sesi_id' => $id, 'peserta_id' => $n * self::ID_OFFSET + $st];
                }

                $judul = implode(' + ', array_unique(array_map(fn ($s) => trim((string) $s->title), $bagian)));
                $barisSesi[] = [
                    'sesi_id'           => $id,
                    'judul'             => $judul,
                    'skema_id'          => $bagian[0]->classroom_id,
                    'kode_batch'        => $this->kodeBatch(array_map(fn ($st) => $noPeserta[$st], array_keys($peserta))),
                    'mulai'             => $this->jamLokal(collect($bagian)->min('start_time')),
                    'selesai'           => $this->jamLokal(collect($bagian)->max('end_time')),
                    'ada_wawancara'     => 0,
                    'verifikasi_tuk'    => 0,
                    'ujian_pg_id'       => $pg?->exam_id,
                    'ujian_esai_id'     => $esai?->exam_id,
                    'jumlah_peserta'    => count($peserta),
                    'dilacak'           => 0,
                    'remidi'            => (int) (bool) preg_match('/remed|remid/i', $judul),
                    'komposisi_beku'    => 0,
                ];
            }
        }

        usort($barisSesi, fn ($a, $b) => $a['sesi_id'] <=> $b['sesi_id']);
        usort($barisPeserta, fn ($a, $b) => [$a['sesi_id'], $a['peserta_id']] <=> [$b['sesi_id'], $b['peserta_id']]);

        return [$barisSesi, $barisPeserta];
    }

    /**
     * Sesi PG & Esai lama (kelas + tanggal sama) → pasangan [pg, esai]; setiap PG dipasangkan dengan sesi esai yang
     * pesertanya paling banyak sama. Sesi tanpa pasangan berdiri sendiri.
     *
     * @return list<array{0: ?object, 1: ?object}>
     */
    private function pasangkan(Collection $sesi, array $anggota): array
    {
        $hasil = [];
        foreach ($sesi->groupBy(fn ($s) => $s->classroom_id . '|' . substr((string) $s->start_time, 0, 10)) as $grup) {
            $esai = $grup->filter(fn ($s) => $s->type !== self::TIPE_PG)->keyBy('id');
            foreach ($grup->filter(fn ($s) => $s->type === self::TIPE_PG) as $pg) {
                $pilih = $esai->map(fn ($e) => count(array_intersect_key($anggota[$pg->id], $anggota[$e->id])))
                    ->filter()->sortBy(fn ($sama, $id) => [-$sama, $id])->keys()->first();
                $hasil[] = [$pg, $pilih !== null ? $esai->pull($pilih) : null];
            }
            foreach ($esai as $e) {
                $hasil[] = [null, $e];
            }
        }

        return $hasil;
    }

    /** Batch terbanyak dari No. Peserta {kode}.{batch}.{tahun}.{urut}. */
    private function kodeBatch(array $noPeserta): ?string
    {
        $batch = array_count_values(array_map(fn ($no) => explode('.', $no)[1], $noPeserta));
        arsort($batch);

        return $batch === [] ? null : (string) array_key_first($batch);
    }

    private function peserta(bool $denganNama): void
    {
        $kolom = ['peserta_id', 'pemohon_id', 'no_peserta', 'skema_id', 'institusi', 'jenis_kelamin', 'pendidikan', 'kelompok_usia', 'aktif'];
        if ($denganNama) {
            $kolom[] = 'nama';
        }

        $this->tulis('peserta', $kolom, (function () {
            foreach ($this->sumber as $n => $db) {
                foreach ($db->table('students')->orderBy('id')->get() as $s) {
                    if (!isset($this->pesertaSah[$n][$s->id])) {
                        continue;
                    }
                    yield [
                        'peserta_id'    => $n * self::ID_OFFSET + $s->id,
                        'no_peserta'    => $s->no_participant,
                        'skema_id'      => $s->classroom_id,
                        'institusi'     => $this->rapikan($s->institution),
                        'jenis_kelamin' => $s->gender,
                        'aktif'         => 1,
                        'nama'          => $s->name,
                    ];
                }
            }
        })());
    }

    // ── Sertifikat lama ──────────────────────────────────────────────────────

    private function sertifikatLama(?ConnectionInterface $db): void
    {
        // Skema lewat kode di No. Skema (EDUKIA-AIL-2024-001 → AIL): nama skema di tabel itu tidak seragam
        // ("Trainer"/"Traineer"/"Trainee") dan awalan No. Sertifikat tidak selalu sama dengan kode skema.
        $kelas = DB::table('classrooms')->pluck('id', 'classrooms_code')->mapWithKeys(fn ($id, $k) => [strtoupper((string) $k) => $id]);

        $this->tulis('sertifikat_lama', self::KOLOM_TAMBAHAN['sertifikat_lama'], $db === null ? [] : (function () use ($db, $kelas) {
            foreach ($db->table('penerima_sertifs')->orderBy('id')->get() as $c) {
                $kode = preg_match('/^EDUKIA-([A-Za-z0-9]+)-/i', trim((string) $c->no_skema), $m) ? strtoupper($m[1]) : null;
                yield [
                    'sertifikat_id'  => $c->id,
                    'no_sertifikat'  => trim((string) $c->no_sertif),
                    'skema_id'       => $kode !== null ? $kelas->get($kode) : null,
                    'batch'          => $c->batch,
                    'terbit_pada'    => $this->tanggalTeks($c->tgl_rilis),
                    'berlaku_sampai' => $this->tanggalTeks($c->tgl_berakhir),
                ];
            }
        })());
    }

    /** "15 Juli 2025" → 2025-07-15, "April 2024" → 2024-04-01; selain itu null. */
    private function tanggalTeks(?string $teks): ?string
    {
        $teks = strtolower(trim(preg_replace('/\s+/', ' ', (string) $teks)));
        if (!preg_match('/^(?:(\d{1,2}) )?([a-z]+) (\d{4})$/', $teks, $m) || !isset(self::BULAN[$m[2]])) {
            return null;
        }
        $hari = $m[1] !== '' ? (int) $m[1] : 1;

        return checkdate(self::BULAN[$m[2]], $hari, (int) $m[3])
            ? sprintf('%04d-%02d-%02d 00:00:00', $m[3], self::BULAN[$m[2]], $hari)
            : null;
    }

    // ── Dimensi (gabungan semua sumber; sumber bernomor lebih besar menang untuk ID yang sama) ─────────

    /** @return Collection<int, object> baris unik per id */
    private function gabung(string $tabel): Collection
    {
        $baris = [];
        foreach ($this->sumber as $db) {
            foreach ($db->table($tabel)->orderBy('id')->get() as $r) {
                $baris[$r->id] = $r;
            }
        }
        ksort($baris);

        return collect($baris);
    }

    /** Kode & judul skema mengikuti kelas ber-ID sama di sistem ini (kode lama clsr-… tidak bermakna); selain itu data lama. */
    private function skema(): void
    {
        $sekarang = DB::table('classrooms')->get()->keyBy('id');

        $this->tulis('skema', ['skema_id', 'kode', 'kode_skema', 'judul'],
            $this->gabung('classrooms')->map(function ($c) use ($sekarang) {
                $kini = $sekarang->get($c->id);
                $kode = $kini->classrooms_code ?? $c->classrooms_code;

                return [
                    'skema_id'   => $c->id,
                    'kode'       => EksporAnalitikService::KODE_LAMA[$kode] ?? $kode,
                    'kode_skema' => $kini->kode_skema ?? null,
                    'judul'      => $kini->title ?? $c->title,
                ];
            }));
    }

    private function ujian(): void
    {
        $this->tulis('ujian', ['ujian_id', 'kode', 'judul', 'tipe', 'skema_id', 'durasi_menit', 'versi_paket', 'acak_soal', 'acak_opsi'],
            $this->gabung('exams')->map(fn ($e) => [
                'ujian_id'     => $e->id,
                'kode'         => $e->exams_code,
                'judul'        => $e->title,
                'tipe'         => $e->type === Exam::TYPE_PRAKTIK_LAMA ? Exam::TYPE_PRAKTIK : $e->type,
                'skema_id'     => $e->classroom_id,
                'durasi_menit' => $e->duration,
                'versi_paket'  => 'lama',
                'acak_soal'    => (int) ($e->random_question === 'Y'),
                'acak_opsi'    => (int) ($e->random_answer === 'Y'),
            ]));
    }

    private function soalPg(): void
    {
        $nomor = [];
        $this->tulis('soal_pg', ['soal_id', 'ujian_id', 'nomor', 'jumlah_opsi', 'kunci', 'cuplikan'],
            $this->gabung('questions')->sortBy(fn ($q) => [$q->exam_id, $q->id])->map(function ($q) use (&$nomor) {
                return [
                    'soal_id'     => $q->id,
                    'ujian_id'    => $q->exam_id,
                    'nomor'       => $nomor[$q->exam_id] = ($nomor[$q->exam_id] ?? 0) + 1,
                    'jumlah_opsi' => 2 + count(array_filter([$q->option_3, $q->option_4, $q->option_5], fn ($o) => !empty($o))),
                    'kunci'       => $q->answer,
                    'cuplikan'    => $this->cuplikan($q->question),
                ];
            }));
    }

    private function soalEsai(): void
    {
        $nomor = [];
        $this->tulis('soal_esai', ['soal_id', 'ujian_id', 'nomor', 'ada_rubrik', 'cuplikan', 'kunci_jumlah_kata', 'kunci_sidik'],
            $this->gabung('essays')->sortBy(fn ($e) => [$e->exam_id, $e->id])->map(function ($e) use (&$nomor) {
                $kunci = trim((string) $e->answer) === '-' ? null : $e->answer;

                return [
                    'soal_id'           => $e->id,
                    'ujian_id'          => $e->exam_id,
                    'nomor'             => $nomor[$e->exam_id] = ($nomor[$e->exam_id] ?? 0) + 1,
                    'ada_rubrik'        => 0,
                    'cuplikan'          => $this->cuplikan($e->question),
                    'kunci_jumlah_kata' => count(MinHash::kata($kunci)),
                    'kunci_sidik'       => MinHash::sidik($kunci),
                ];
            }));
    }

    // ── Jawaban & nilai ──────────────────────────────────────────────────────

    /**
     * Baris tabel lama yang sesi & pesertanya diekspor, dengan sesi_id/peserta_id analitik.
     *
     * @param  callable(object, int, int): array<string, mixed>  $baris  (baris lama, sesi_id, peserta_id)
     */
    private function perBaris(string $tabel, array $kolom, int $potong, callable $baris): \Generator
    {
        foreach ($this->sumber as $n => $db) {
            foreach ($db->table($tabel)->select($kolom)->orderBy('id')->lazy($potong) as $r) {
                $sesi = $this->petaSesi[$n][$r->exam_session_id] ?? null;
                if ($sesi === null || !isset($this->pesertaSah[$n][$r->student_id])) {
                    continue;
                }
                yield $baris($r, $sesi, $n * self::ID_OFFSET + $r->student_id);
            }
        }
    }

    private function jawabanPg(): void
    {
        $this->tulis('jawaban_pg', ['sesi_id', 'ujian_id', 'soal_id', 'peserta_id', 'pilihan', 'benar', 'ragu'],
            $this->perBaris('answers', ['id', 'exam_session_id', 'exam_id', 'question_id', 'student_id', 'answer', 'is_correct'], 5000,
                fn ($a, $sesi, $peserta) => [
                    'sesi_id'    => $sesi,
                    'ujian_id'   => $a->exam_id,
                    'soal_id'    => $a->question_id,
                    'peserta_id' => $peserta,
                    'pilihan'    => (int) $a->answer,
                    'benar'      => (int) ($a->is_correct === 'Y'),
                    'ragu'       => 0,
                ]));
    }

    private function nilaiUjian(): void
    {
        $this->tulis('nilai_ujian', ['sesi_id', 'ujian_id', 'peserta_id', 'mulai', 'selesai', 'nilai', 'jumlah_benar'],
            $this->perBaris('grades', ['id', 'exam_session_id', 'exam_id', 'student_id', 'start_time', 'end_time', 'grade', 'total_correct'], 2000,
                fn ($g, $sesi, $peserta) => [
                    'sesi_id'      => $sesi,
                    'ujian_id'     => $g->exam_id,
                    'peserta_id'   => $peserta,
                    'mulai'        => $this->waktu($g->start_time),
                    'selesai'      => $this->waktu($g->end_time),
                    'nilai'        => $g->grade,
                    'jumlah_benar' => $g->total_correct,
                ]));
    }

    /** Esai lama tidak pernah dinilai asesor: skor/asesor kosong. Teks hanya sebagai jumlah kata + sidik. */
    private function jawabanEsai(): void
    {
        $this->tulis('jawaban_esai', ['sesi_id', 'ujian_id', 'soal_id', 'peserta_id', 'skor', 'asesor_id', 'dinilai_pada', 'jumlah_kata', 'sidik', 'ragu'],
            $this->perBaris('answer_essays', ['id', 'exam_session_id', 'exam_id', 'essay_id', 'student_id', 'answer'], 500,
                fn ($a, $sesi, $peserta) => [
                    'sesi_id'     => $sesi,
                    'ujian_id'    => $a->exam_id,
                    'soal_id'     => $a->essay_id,
                    'peserta_id'  => $peserta,
                    'jumlah_kata' => count(MinHash::kata($a->answer)),
                    'sidik'       => MinHash::sidik($a->answer),
                    'ragu'        => 0,
                ]));
    }

    // ── Kolom ────────────────────────────────────────────────────────────────

    private const KOLOM_SESI = [
        'sesi_id', 'judul', 'skema_id', 'kode_batch', 'mulai', 'selesai', 'ada_wawancara', 'verifikasi_tuk',
        'ujian_pg_id', 'ujian_esai_id', 'ujian_praktik_id', 'ujian_praktik2_id', 'pengambil_keputusan_id',
        'jumlah_peserta', 'dilacak', 'remidi', 'bobot_tulis', 'proporsi_pg', 'bobot_wawancara',
        'bobot_praktik_1', 'bobot_praktik_2', 'nilai_lulus', 'komposisi_beku',
    ];

    /** Berkas yang datanya tidak ada di sistem lama (kolom sama dengan EksporAnalitikService). */
    private const KOSONG = [
        'wawancara' => ['sesi_id', 'peserta_id', 'asesor_id', 'gaya_wawancara', 'penguasaan_materi',
            'kemampuan_hadapi_pertanyaan', 'hasil_worksheet', 'total', 'dinilai_pada'],
        'praktik' => ['sesi_id', 'peserta_id', 'bagian', 'skor', 'asesor_id', 'dinilai_pada'],
        'praktik_percobaan' => ['sesi_id', 'peserta_id', 'bagian', 'ujian_id', 'mulai', 'durasi_menit', 'diunggah_pada'],
        'penugasan_asesor' => ['asesor_id', 'sesi_id', 'peserta_id'],
        'hasil' => ['sesi_id', 'peserta_id', 'terdaftar', 'percobaan', 'nilai_pg', 'nilai_esai', 'nilai_wawancara', 'nilai_praktik',
            'nilai_akhir', 'keputusan', 'pk_verifikasi_pada', 'ms_verifikasi_pada', 'final', 'final_pada',
            'sk_terkirim_pada', 'sp_terkirim_pada', 'dokumen_tuntas', 'punya_sertifikat', 'berlaku_sampai', 'dengan_kan',
            'fr_ak_14_ditandatangani', 'materai_status'],
        'permohonan' => ['permohonan_id', 'pemohon_id', 'peserta_id', 'skema_id', 'sesi_id', 'status', 'tujuan_asesmen',
            'konteks_asesmen', 'dibuat_pada', 'diajukan_pada', 'disetujui_pada', 'asesor_verifikasi_pada', 'rekomendasi_asesor',
            'materai_status', 'materai_biaya', 'materai_dibayar_pada', 'materai_dibubuhkan_pada'],
        'penilaian_awal' => ['permohonan_id', 'skema_id', 'revisi', 'skor', 'ambang', 'layak'],
        'penilaian_awal_kriteria' => ['permohonan_id', 'revisi', 'kriteria', 'label', 'skor', 'skor_maks'],
        'tuk' => ['sesi_id', 'peserta_id', 'revisi', 'lokasi', 'kesimpulan_awal', 'kesimpulan_ulang', 'kesimpulan_akhir',
            'hasil_pemantauan', 'jumlah_tidak_sesuai', 'diverifikasi_pada'],
        'kerjakan_ulang' => ['sesi_id', 'peserta_id', 'ujian_id', 'durasi_menit', 'jawaban_tersimpan', 'dibuat_pada'],
        'staf' => ['staf_id', 'nama', 'peran'],
    ];
}
