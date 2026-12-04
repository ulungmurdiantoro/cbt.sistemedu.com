<?php

namespace App\Support\Analitik;

/**
 * Sidik MinHash teks jawaban esai untuk deteksi kemiripan tanpa mengirim teksnya ke gudang analitik.
 *
 * Teks → kata (huruf/angka, huruf kecil) → shingle 3 kata berurutan → JUMLAH nilai minimum dari fungsi hash
 * h_i(x) = (a_i·x + b_i) mod P. Bagian nilai yang sama di dua sidik ≈ kemiripan Jaccard himpunan shingle-nya
 * (galat baku ±0,045 pada kemiripan 0,5). Sidik ditulis sebagai hex, 8 karakter per nilai.
 *
 * Jangan ubah normalisasi, koefisien, JUMLAH atau P tanpa menaikkan VERSI: sidik lama dan baru tidak bisa dibandingkan.
 * VERSI dicocokkan dengan MINHASH_VERSI di analitik_edukia/kontrak.py (repo analitik-edukia).
 */
final class MinHash
{
    public const VERSI = 1;

    public const JUMLAH = 128;

    /** Bilangan prima Mersenne 2^31 − 1: a·x + b tetap di bawah 2^63 (aman di integer PHP 64-bit). */
    private const P = 2147483647;

    /** @var array<int, array{0:int, 1:int}>|null */
    private static ?array $koefisien = null;

    /** @return list<string> */
    public static function kata(?string $html): array
    {
        if ($html === null || $html === '') {
            return [];
        }

        // Setiap tag jadi spasi, supaya kata di paragraf berbeda tidak menyatu.
        $teks = html_entity_decode(preg_replace('/<[^>]*>/', ' ', $html) ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $teks = preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($teks, 'UTF-8')) ?? '';

        return preg_split('/\s+/', trim($teks), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /** Sidik MinHash (hex, JUMLAH × 8 karakter); null bila teks tidak berisi kata. */
    public static function sidik(?string $html): ?string
    {
        $kata = self::kata($html);
        $n    = count($kata);

        if ($n === 0) {
            return null;
        }

        $shingle = [];
        if ($n < 3) {
            $shingle[implode(' ', $kata)] = true;
        } else {
            for ($i = 0; $i + 3 <= $n; $i++) {
                $shingle[$kata[$i] . ' ' . $kata[$i + 1] . ' ' . $kata[$i + 2]] = true;
            }
        }

        $x = array_map(fn ($s) => crc32($s) % self::P, array_keys($shingle));
        $hasil = '';

        foreach (self::koefisien() as [$a, $b]) {
            $min = self::P;
            foreach ($x as $v) {
                $h = ($a * $v + $b) % self::P;
                if ($h < $min) {
                    $min = $h;
                }
            }
            $hasil .= sprintf('%08x', $min);
        }

        return $hasil;
    }

    /** Perkiraan kemiripan Jaccard dua sidik (0–1). Dipakai test; perbandingan massal ada di repo analitik-edukia (Python). */
    public static function kemiripan(string $a, string $b): float
    {
        $sama = 0;
        foreach (range(0, self::JUMLAH - 1) as $i) {
            if (substr($a, $i * 8, 8) === substr($b, $i * 8, 8)) {
                $sama++;
            }
        }

        return $sama / self::JUMLAH;
    }

    /** Koefisien tetap (bukan mt_rand) supaya sidik sama di versi PHP mana pun. */
    private static function koefisien(): array
    {
        if (self::$koefisien === null) {
            self::$koefisien = [];
            for ($i = 0; $i < self::JUMLAH; $i++) {
                self::$koefisien[] = [
                    hexdec(substr(md5("minhash-a-{$i}"), 0, 8)) % (self::P - 1) + 1,
                    hexdec(substr(md5("minhash-b-{$i}"), 0, 8)) % self::P,
                ];
            }
        }

        return self::$koefisien;
    }
}
