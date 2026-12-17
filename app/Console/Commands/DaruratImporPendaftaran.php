<?php

namespace App\Console\Commands;

use App\Enums\ApplicationStatus;
use App\Models\ApplicationDocument;
use App\Models\AssessmentApplication;
use App\Models\ClassroomDocumentRequirement;
use App\Models\ExamSession;
use App\Models\Participant;
use App\Support\Darurat\BerkasDarurat;
use Illuminate\Console\Command;
use Illuminate\Http\File;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Pendaftaran darurat (Google Form, Des 2026) → akun portal + permohonan DRAFT berisi data FR.APL.01 & dokumen.
 *   php artisan darurat:impor-pendaftaran /path/pendaftaran.json --dry-run
 *
 * Permohonan sengaja dibuat draft: peserta tetap menandatangani FR.APL.01 & pakta integritas lalu menekan Submit
 * sendiri di portal (akun baru masuk lewat "Lupa password"), baru admin memverifikasi & menyetujui seperti biasa.
 * Akun yang sudah ada (cocok email, lalu NIK) dipakai ulang — profilnya hanya dilengkapi pada kolom yang kosong.
 * Permohonan yang sudah ada di sesi itu dipakai ulang; dokumen yang sudah diunggah tidak ditimpa. Aman diulang.
 *
 * JSON: {"pendaftar": [{"sesi": 103, "email": "...", "permohonan": null|ID, "tujuan_asesmen": "Sertifikasi",
 *        "profil": {name, nik, tempat_lahir, tanggal_lahir (Y-m-d), jenis_kelamin (L|P), ...},
 *        "dokumen": [{"kode": "IJAZAH", "berkas": "dokumen/x.pdf", "nama": "nama asli.pdf"}]}]}
 */
class DaruratImporPendaftaran extends Command
{
    protected $signature = 'darurat:impor-pendaftaran
        {berkas : Berkas JSON pendaftar (lampiran relatif terhadap foldernya)}
        {--dry-run : Tampilkan rencana tanpa menyimpan}';

    protected $description = 'Impor pendaftaran darurat (Google Form) sebagai akun portal + permohonan draft beserta dokumennya';

    private const PROFIL = [
        'name', 'nik', 'tempat_lahir', 'tanggal_lahir', 'jenis_kelamin', 'kebangsaan', 'alamat_rumah', 'kode_pos_rumah',
        'telp_rumah', 'hp', 'email_alt', 'kualifikasi_pendidikan', 'institusi', 'jabatan', 'alamat_kantor',
        'kode_pos_kantor', 'telp_kantor', 'fax_kantor', 'email_kantor',
    ];

    private const MIME = ['application/pdf', 'image/jpeg', 'image/png'];

    public function handle(): int
    {
        try {
            $berkas = new BerkasDarurat($this->argument('berkas'));
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $dry = (bool) $this->option('dry-run');
        $rows = [];
        $gagal = 0;

        foreach ($berkas->data['pendaftar'] ?? [] as $p) {
            try {
                $rows[] = DB::transaction(fn () => $this->impor($berkas, $p, $dry));
            } catch (Throwable $e) {
                $gagal++;
                $rows[] = [$p['email'] ?? '?', $p['sesi'] ?? '?', '-', '-', '-', 'GAGAL: ' . $e->getMessage()];
            }
        }

        $this->table(['Email', 'Sesi', 'Akun', 'Permohonan', 'Dokumen', 'Catatan'], $rows);
        $this->line($dry ? 'DRY-RUN: tidak ada yang disimpan.' : 'Selesai.');

        return $gagal ? self::FAILURE : self::SUCCESS;
    }

    private function impor(BerkasDarurat $berkas, array $p, bool $dry): array
    {
        $session = ExamSession::find($p['sesi'] ?? 0) ?? throw new \RuntimeException("Sesi #{$p['sesi']} tidak ada.");
        $classroomId = $session->referenceExam?->classroom_id
            ?? AssessmentApplication::where('exam_session_id', $session->id)->value('classroom_id')
            ?? throw new \RuntimeException("Skema sesi #{$session->id} belum bisa ditentukan (pilih ujiannya di Edit Sesi).");
        $profil = array_intersect_key($p['profil'] ?? [], array_flip(self::PROFIL));
        $email = mb_strtolower(trim((string) $p['email']));
        $catatan = [];

        // Akun: permohonan yang ditunjuk → email → NIK → baru
        $application = ! empty($p['permohonan']) ? AssessmentApplication::find($p['permohonan']) : null;
        if (! empty($p['permohonan']) && (! $application || $application->exam_session_id !== $session->id)) {
            throw new \RuntimeException("Permohonan #{$p['permohonan']} tidak ada di sesi #{$session->id}.");
        }
        $participant = $application?->participant
            ?? Participant::whereRaw('LOWER(email) = ?', [$email])->first()
            ?? (! empty($profil['nik']) ? Participant::where('nik', $profil['nik'])->first() : null);

        if ($participant) {
            $akun = "ada #{$participant->id}";
            $isi = [];
            foreach ($profil as $field => $value) {
                $lama = $field === 'tanggal_lahir' ? $participant->tanggal_lahir?->format('Y-m-d') : $participant->{$field};
                if (blank($lama) && filled($value)) {
                    $isi[$field] = $value;
                } elseif (filled($value) && $field !== 'name' && (string) $lama !== (string) $value) {
                    $catatan[] = "{$field} berbeda (dibiarkan)";
                }
            }
            if ($isi) {
                $catatan[] = 'profil dilengkapi: ' . implode(', ', array_keys($isi));
                $dry || $participant->update($isi);
            }
        } else {
            $akun = 'BARU';
            if (! $dry) {
                $participant = Participant::create($profil + [
                    'email'    => $email,
                    'password' => Hash::make(Str::random(40)), // peserta mengatur sendiri lewat "Lupa password"
                ]);
                $akun .= " #{$participant->id}";
            }
        }

        // Permohonan di sesi ini
        $application ??= $participant
            ? AssessmentApplication::where('participant_id', $participant->id)->where('exam_session_id', $session->id)->first()
            : null;
        if ($application) {
            $permohonan = "ada #{$application->id} ({$application->status->value})";
        } else {
            $permohonan = 'BARU (draft)';
            if (! $dry) {
                $application = AssessmentApplication::create([
                    'code'            => 'APL-' . strtoupper(Str::random(8)),
                    'participant_id'  => $participant->id,
                    'classroom_id'    => $classroomId,
                    'exam_session_id' => $session->id,
                    'konteks_asesmen' => $session->konteks_asesmen,
                    'tempat_ujian'    => $session->tempat_ujian,
                    'kode_batch'      => $session->kode_batch ?? '-',
                    'tujuan_asesmen'  => in_array($p['tujuan_asesmen'] ?? '', ['Sertifikasi', 'Sertifikasi Ulang'], true)
                        ? $p['tujuan_asesmen'] : 'Sertifikasi',
                    'status'          => ApplicationStatus::Draft,
                ]);
                $permohonan .= " #{$application->id}";
            }
        }

        // Dokumen: hanya persyaratan yang belum punya berkas, dan hanya selama permohonan belum diputuskan
        $baru = $ada = 0;
        $terbuka = ! $application || in_array($application->status, [ApplicationStatus::Draft, ApplicationStatus::Submitted], true);
        $sudah = $application ? $application->documents()->pluck('classroom_document_requirement_id')->all() : [];
        foreach ($p['dokumen'] ?? [] as $i => $d) {
            $req = ClassroomDocumentRequirement::where('classroom_id', $classroomId)->where('code', $d['kode'])->first();
            if (! $req) {
                $catatan[] = "persyaratan {$d['kode']} tidak ada di skema";
                continue;
            }
            if (in_array($req->id, $sudah, true)) {
                $ada++;
                continue;
            }
            if (! $terbuka) {
                $catatan[] = "{$d['kode']} dilewati (permohonan sudah diputuskan)";
                continue;
            }
            $path = $berkas->file($d['berkas']);
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
            if (! in_array($mime, self::MIME, true)) {
                $catatan[] = "{$d['kode']} ditolak ({$mime}: hanya PDF/JPG/PNG)";
                continue;
            }
            $baru++;
            if ($dry) {
                continue;
            }
            $ext = strtolower(pathinfo($d['nama'] ?? $path, PATHINFO_EXTENSION)) ?: ($mime === 'application/pdf' ? 'pdf' : 'jpg');
            $stored = Storage::disk('private')->putFileAs(
                'applications/' . $application->id,
                new File($path),
                "{$req->code}_{$application->id}_" . time() . "_{$i}.{$ext}"
            );
            ApplicationDocument::create([
                'assessment_application_id'         => $application->id,
                'classroom_document_requirement_id' => $req->id,
                'file_path'                         => $stored,
                'original_filename'                 => $d['nama'] ?? basename($path),
                'mime_type'                         => $mime,
                'file_size'                         => filesize($path),
                'status'                            => 'pending',
            ]);
        }

        return [$email, $session->id, $akun, $permohonan, "{$baru} baru, {$ada} sudah ada", implode('; ', $catatan)];
    }
}
