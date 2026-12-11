<?php

namespace App\Services\Analitik\Concerns;

use App\Services\Analitik\EksporAnalitikService;
use App\Support\Analitik\MinHash;
use Carbon\Carbon;
use RuntimeException;
use Throwable;

/**
 * Penulis folder ekspor analitik (CSV + manifest.json) — dipakai analitik:ekspor dan analitik:ekspor-arsip supaya
 * format berkas, konversi waktu dan cuplikan soal persis sama (kontrak analitik_edukia/kontrak.py).
 *
 * Semua CSV ditulis ke *.tmp lalu dipindahkan setelah semuanya selesai; manifest.json paling akhir = tanda ekspor lengkap.
 */
trait MenulisEkspor
{
    private string $folder;

    /** Zona waktu kolom yang ditulis aplikasi (created_at, grades.start_time, dst.). */
    private string $zonaSumber;

    private string $zonaTujuan;

    private Carbon $sekarang;

    /** @var array<string, int> */
    private array $jumlah = [];

    /** @var array<string, list<string>> kolom per file, ikut ditulis di manifest */
    private array $kolom = [];

    /** @var list<string> */
    private array $tmp = [];

    /**
     * @param  callable(): void  $tulisSemua  memanggil $this->tulis() untuk setiap berkas
     * @param  array<string, mixed>  $manifest  isi manifest tambahan (setelah versi/zona, sebelum tabel/kolom)
     * @return array<string, int> jumlah baris per file
     */
    private function jalankanEkspor(string $folder, string $zonaSumber, callable $tulisSemua, array $manifest): array
    {
        $this->folder     = rtrim($folder, '/\\');
        $this->zonaSumber = $zonaSumber;
        $this->zonaTujuan = config('analitik.zona_waktu') ?: 'Asia/Jakarta';
        $this->sekarang   = now($this->zonaTujuan);
        $this->jumlah     = [];
        $this->kolom      = [];
        $this->tmp        = [];

        if (!is_dir($this->folder) && !mkdir($this->folder, 0750, true) && !is_dir($this->folder)) {
            throw new RuntimeException("Folder ekspor tidak bisa dibuat: {$this->folder}");
        }

        try {
            $tulisSemua();
        } catch (Throwable $e) {
            foreach ($this->tmp as $f) {
                @unlink($f);
            }
            throw $e;
        }

        @unlink($this->folder . '/manifest.json');
        foreach ($this->tmp as $f) {
            rename($f, substr($f, 0, -4));
        }

        file_put_contents($this->folder . '/manifest.json', json_encode([
            'versi_format'  => EksporAnalitikService::VERSI_FORMAT,
            'minhash_versi' => MinHash::VERSI,
            'dibuat_pada'   => $this->sekarang->format('Y-m-d H:i:s'),
            'zona_waktu'    => $this->zonaTujuan,
            ...$manifest,
            'tabel'         => $this->jumlah,
            'kolom'         => $this->kolom,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        return $this->jumlah;
    }

    /** @param iterable<array<string, mixed>> $baris */
    private function tulis(string $nama, array $kolom, iterable $baris): void
    {
        $tmp = "{$this->folder}/{$nama}.csv.tmp";
        $f   = fopen($tmp, 'w');
        if ($f === false) {
            throw new RuntimeException("Tidak bisa menulis {$tmp}");
        }
        $this->tmp[] = $tmp;

        fputcsv($f, $kolom, ',', '"', '');
        $n = 0;
        foreach ($baris as $b) {
            fputcsv($f, array_map(fn ($k) => $b[$k] ?? null, $kolom), ',', '"', '');
            $n++;
        }
        fclose($f);

        $this->jumlah[$nama] = $n;
        $this->kolom[$nama]  = array_values($kolom);
    }

    /** Waktu yang ditulis aplikasi (zona sumber) → zona analitik. */
    private function waktu(mixed $nilai): ?string
    {
        if ($nilai === null || $nilai === '') {
            return null;
        }

        return Carbon::parse((string) $nilai, $this->zonaSumber)->setTimezone($this->zonaTujuan)->format('Y-m-d H:i:s');
    }

    /** Jam yang diinput admin dalam waktu lokal: hanya dirapikan formatnya. */
    private function jamLokal(mixed $nilai): ?string
    {
        return ($nilai === null || $nilai === '') ? null : Carbon::parse((string) $nilai)->format('Y-m-d H:i:s');
    }

    private function cuplikan(?string $html): string
    {
        $teks = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(preg_replace('/<[^>]*>/', ' ', (string) $html) ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');

        if ($teks === '') {
            return str_contains((string) $html, '<img') ? '[gambar]' : '';
        }

        return mb_strlen($teks) > 100 ? mb_substr($teks, 0, 97) . '...' : $teks;
    }

    private function rapikan(?string $teks): ?string
    {
        $teks = trim(preg_replace('/\s+/u', ' ', (string) $teks) ?? '');

        return ($teks === '' || $teks === '-') ? null : $teks;
    }
}
