<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * File jawaban/tugas yang diunggah peserta ujian.
 *
 * Disimpan di disk `private` (tidak bisa diakses lewat /storage dan tidak bisa
 * dieksekusi web server) dan hanya disajikan lewat controller yang mengecek
 * hak akses. File lama hasil upload sebelum perubahan ini masih ada di disk
 * `public` — pindahkan dengan `php artisan answer-files:move-private`.
 */
class AnswerFile
{
    public const DISK = 'private';

    public const EXTENSIONS = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'jpg', 'jpeg', 'png', 'zip', 'rar'];

    public const MAX_KB = 20480;

    /** Tipe yang bisa dipratinjau di halaman (PDF & gambar oleh browser, DOCX oleh docx-preview, XLSX oleh ExcelJS di FilePreview) → MIME. */
    public const PREVIEW_MIME = [
        'pdf'  => 'application/pdf',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        // Dirender di browser oleh FilePreview (ExcelJS → tabel), bukan oleh browser sendiri
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    ];

    public static function rules(): array
    {
        $list = implode(',', self::EXTENSIONS);

        return ['required', 'file', 'max:' . self::MAX_KB, "mimes:{$list}", "extensions:{$list}"];
    }

    public static function messages(string $field = 'file'): array
    {
        $types = strtoupper(implode(', ', self::EXTENSIONS));

        return [
            "{$field}.required"   => 'File wajib dipilih.',
            "{$field}.max"        => 'Ukuran file maksimal ' . (self::MAX_KB / 1024) . ' MB.',
            // PHP menolak file sebelum sampai ke aplikasi (upload_max_filesize / post_max_size server lebih kecil)
            "{$field}.uploaded"   => 'File gagal diunggah: ukuran file melebihi batas server (maks. ' . self::maxUploadMb()
                . ' MB). Perkecil/kompres file, atau hubungi panitia.',
            "{$field}.mimes"      => "Tipe file tidak diizinkan. Gunakan: {$types}.",
            "{$field}.extensions" => "Tipe file tidak diizinkan. Gunakan: {$types}.",
        ];
    }

    /**
     * Batas unggah efektif (MB): aturan aplikasi (MAX_KB) dibatasi upload_max_filesize & post_max_size PHP server.
     * Bila PHP lebih kecil dari MAX_KB, file ditolak PHP sebelum validasi aplikasi — naikkan di php.ini server.
     */
    public static function maxUploadMb(): float
    {
        $limits = [self::MAX_KB * 1024];
        foreach (['upload_max_filesize', 'post_max_size'] as $key) {
            $bytes = self::iniBytes((string) ini_get($key));
            if ($bytes > 0) {
                $limits[] = $bytes;
            }
        }

        return round(min($limits) / 1048576, 1);
    }

    private static function iniBytes(string $value): int
    {
        $value = trim($value);
        if ($value === '') {
            return 0;
        }
        $number = (float) $value;

        return (int) match (strtolower(substr($value, -1))) {
            'g'     => $number * 1024 ** 3,
            'm'     => $number * 1024 ** 2,
            'k'     => $number * 1024,
            default => $number,
        };
    }

    /** Nilai atribut accept="" untuk <input type="file">. */
    public static function accept(): string
    {
        return implode(',', array_map(fn ($ext) => ".{$ext}", self::EXTENSIONS));
    }

    /** Simpan file ke disk private dengan nama aman; ekstensi sudah divalidasi oleh rules(). */
    public static function store(UploadedFile $file, string $directory): string
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $safeName  = Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'file';
        $filename  = $safeName . '-' . now()->format('YmdHis') . '-' . Str::random(6) . '.' . $extension;

        return $file->storeAs($directory, $filename, self::DISK);
    }

    /** Disk tempat file berada: private, atau public untuk file lama yang belum dipindah. */
    public static function diskFor(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        foreach ([self::DISK, 'public'] as $disk) {
            if (Storage::disk($disk)->exists($path)) {
                return $disk;
            }
        }

        return null;
    }

    public static function size(?string $path): ?int
    {
        $disk = self::diskFor($path);

        return $disk ? Storage::disk($disk)->size($path) : null;
    }

    public static function delete(?string $path): void
    {
        if ($disk = self::diskFor($path)) {
            Storage::disk($disk)->delete($path);
        }
    }

    public static function download(?string $path, ?string $name = null): StreamedResponse
    {
        $disk = self::diskFor($path);

        abort_unless($disk, 404, 'File tidak ditemukan');

        return Storage::disk($disk)->download($path, $name ?: basename($path));
    }

    /**
     * Jawaban Essay Migas berupa path berkas (satu berkas untuk seluruh soal, ditulis ke tiap
     * baris jawaban), bukan teks esai.
     */
    public static function isEssayMigasPath(?string $value): bool
    {
        return str_starts_with(ltrim(str_replace('\\', '/', (string) $value), '/'), 'essay_migas_answers/');
    }

    public static function extension(?string $path): string
    {
        return strtolower(pathinfo((string) $path, PATHINFO_EXTENSION));
    }

    public static function previewable(?string $path): bool
    {
        return isset(self::PREVIEW_MIME[self::extension($path)]);
    }

    /** Bisa dibuka langsung oleh browser di tab baru (tanpa FilePreview): PDF & gambar. */
    public static function browserViewable(?string $path): bool
    {
        return in_array(self::extension($path), ['pdf', 'jpg', 'jpeg', 'png'], true);
    }

    /**
     * Sajikan file untuk pratinjau (inline, tidak di-cache). Hanya tipe di PREVIEW_MIME;
     * tipe lain tidak bisa ditampilkan — pakai download().
     */
    public static function preview(?string $path, ?string $name = null): StreamedResponse
    {
        $disk = self::diskFor($path);

        abort_unless($disk, 404, 'File tidak ditemukan.');
        abort_unless(self::previewable($path), 415, 'Format file ini tidak dapat ditampilkan di browser. Silakan unduh.');

        return Storage::disk($disk)->response($path, $name ?: null, [
            'Content-Type'           => self::PREVIEW_MIME[self::extension($path)],
            'Cache-Control'          => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
