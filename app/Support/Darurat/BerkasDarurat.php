<?php

namespace App\Support\Darurat;

use App\Enums\ApplicationStatus;
use App\Models\AssessmentApplication;
use App\Models\Participant;
use App\Models\Student;
use RuntimeException;

/**
 * Bantuan bersama perintah `darurat:impor-*` — memasukkan hasil ujian & pendaftaran darurat (Google Form, Des 2026,
 * saat server CBT mati) ke sistem. Data disiapkan di luar aplikasi sebagai JSON (respons Google Form yang sudah
 * dicocokkan ke peserta); berkas lampiran dirujuk relatif terhadap folder JSON.
 *
 * Peserta dirujuk dengan {"no": "AIL.008.2026.00005"} (No. Peserta) atau {"email": "..."} (email akun portal) —
 * yang kedua untuk pendaftar darurat yang baru mendapat No. Peserta setelah permohonannya disetujui.
 */
class BerkasDarurat
{
    public readonly string $folder;

    public readonly array $data;

    public function __construct(string $path)
    {
        if (! is_file($path)) {
            throw new RuntimeException("Berkas tidak ditemukan: {$path}");
        }
        $data = json_decode((string) file_get_contents($path), true);
        if (! is_array($data)) {
            throw new RuntimeException("Berkas bukan JSON yang valid: {$path}");
        }
        $this->folder = dirname(realpath($path));
        $this->data = $data;
    }

    /** Path absolut lampiran; ditolak bila keluar dari folder JSON. */
    public function file(string $relative): string
    {
        $path = realpath($this->folder . DIRECTORY_SEPARATOR . $relative);
        if ($path === false || ! is_file($path)) {
            throw new RuntimeException("Lampiran tidak ditemukan: {$relative}");
        }
        if (! str_starts_with($path, $this->folder . DIRECTORY_SEPARATOR)) {
            throw new RuntimeException("Lampiran di luar folder data: {$relative}");
        }

        return $path;
    }

    /**
     * Peserta ujian (students) di sesi: lewat No. Peserta, atau email akun portal → permohonan disetujui di sesi itu.
     *
     * @throws RuntimeException bila tidak ditemukan / belum disetujui
     */
    public static function student(array $ref, int $sessionId): Student
    {
        if (! empty($ref['no'])) {
            $student = Student::where('no_participant', $ref['no'])->where('is_active', true)->first();
            if (! $student) {
                throw new RuntimeException("No. Peserta {$ref['no']} tidak ditemukan (atau akunnya nonaktif).");
            }

            return $student;
        }

        $email = mb_strtolower(trim((string) ($ref['email'] ?? '')));
        if ($email === '') {
            throw new RuntimeException('Peserta tanpa No. Peserta maupun email.');
        }
        $participant = Participant::whereRaw('LOWER(email) = ?', [$email])->first();
        if (! $participant) {
            throw new RuntimeException("Akun portal {$email} tidak ditemukan.");
        }
        $application = AssessmentApplication::where('participant_id', $participant->id)
            ->where('exam_session_id', $sessionId)->first();
        if (! $application) {
            throw new RuntimeException("{$email} tidak punya permohonan di sesi #{$sessionId}.");
        }
        if ($application->status !== ApplicationStatus::Approved || ! $application->student_id) {
            throw new RuntimeException("Permohonan {$email} di sesi #{$sessionId} belum disetujui (status {$application->status->value}).");
        }

        return Student::findOrFail($application->student_id);
    }

    /** Label peserta untuk tabel laporan. */
    public static function label(array $ref): string
    {
        return $ref['no'] ?? ($ref['email'] ?? '?');
    }
}
