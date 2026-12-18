<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class ParticipantResult extends Model
{
    use HasFactory;

    protected $fillable = [
        'exam_session_id',
        'student_id',
        'nilai_pg',
        'nilai_esai',
        'nilai_wawancara',
        'nilai_praktik',
        'nilai_akhir',
        'keputusan',
        'manager_verified_at',
        'manager_verified_by',
        'cert_manager_verified_at',
        'cert_manager_verified_by',
        'is_finalized',
        'finalized_at',
        'finalized_by',
        'sk_number',
        'sp_number',
        'sertifikat_number',
        'distributed_at',
        'sp_distributed_at',
        'with_kan',
        'valid_until',
        'attempt',
        'fr_ak_14_signature_path',
        'fr_ak_14_signed_at',
        'materai_status',
        'materai_stamped_at',
        'materai_document_path',
        'materai_failure_reason',
        'remidi_komponen',
        'remidi_nilai_awal',
        'remidi_started_at',
        'remidi_started_by',
    ];

    protected function casts(): array
    {
        return [
            'is_finalized'         => 'boolean',
            'finalized_at'         => 'datetime',
            'manager_verified_at'  => 'datetime',
            'cert_manager_verified_at' => 'datetime',
            'distributed_at' => 'datetime',
            'sp_distributed_at' => 'datetime',
            'with_kan'       => 'boolean',
            'valid_until'    => 'datetime',
            'nilai_pg'       => 'float',
            'nilai_esai'     => 'float',
            'nilai_wawancara'=> 'float',
            'nilai_praktik'  => 'float',
            'nilai_akhir'    => 'float',
            'fr_ak_14_signed_at' => 'datetime',
            'materai_stamped_at' => 'datetime',
            'remidi_komponen'    => 'array',
            'remidi_nilai_awal'  => 'array',
            'remidi_started_at'  => 'datetime',
        ];
    }

    // Nomor resmi tidak pernah mengandung spasi — mis. "SPT/EDUKIA /IX" hasil
    // ketikan manual dirapikan saat disimpan.
    protected function skNumber(): Attribute
    {
        return Attribute::make(set: fn ($value) => self::cleanNumber($value));
    }

    protected function spNumber(): Attribute
    {
        return Attribute::make(set: fn ($value) => self::cleanNumber($value));
    }

    public static function cleanNumber(?string $value): ?string
    {
        return $value === null ? null : preg_replace('/\s+/', '', $value);
    }

    /**
     * SK & Sertifikat (tahap 2 "Kirim SK & Sertifikat") hanya untuk peserta LULUS — peserta tidak lulus
     * hanya menerima SP. Baris lama yang SK-nya sudah telanjur terkirim tetap ikut (distributed_at).
     */
    public function scopeNeedsSk(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q->where('keputusan', 'LULUS')->orWhereNotNull('distributed_at'));
    }

    /**
     * Dokumen hasil peserta sudah tuntas dikirim: SK & Sertifikat terkirim, atau — peserta tidak lulus
     * yang sudah difinalisasi — SP terkirim (mereka tidak menerima SK). Dipakai hitungan "terkirim"
     * Pipeline dashboard / daftar Hasil Penilaian.
     */
    public function scopeDocumentsSent(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q->whereNotNull('distributed_at')
            ->orWhere(fn ($q) => $q->where('is_finalized', true)
                ->where(fn ($q) => $q->where('keputusan', '!=', 'LULUS')->orWhereNull('keputusan'))
                ->whereNotNull('sp_distributed_at')));
    }

    /** Baris yang sudah memegang nomor SK/SP resmi. */
    public function scopeNumbered(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q->whereNotNull('sk_number')->orWhereNotNull('sp_number'));
    }

    /**
     * Hasil milik peserta yang masih terdaftar di sesinya (exam_groups) dan akunnya aktif — sama dengan
     * baris Rekap Hasil / Tinjau Sertifikasi. Baris yatim (peserta dipindah batch / dikeluarkan dari
     * sesi, akun lama hasil re-issue) tetap tersimpan tapi tidak ikut dihitung.
     */
    public function scopeEnrolled(Builder $query): Builder
    {
        return $query
            ->whereHas('student', fn ($q) => $q->where('is_active', true))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('exam_groups')
                ->whereColumn('exam_groups.exam_session_id', 'participant_results.exam_session_id')
                ->whereColumn('exam_groups.student_id', 'participant_results.student_id'));
    }

    /**
     * Tolak penghapusan yang lewat cascade FK ikut menghapus baris bernomor
     * SK/SP resmi — nomornya hilang tanpa jejak dan penomoran jadi loncat.
     */
    public static function preventLosingNumbers(Builder $results, string $subject): void
    {
        $count = $results->numbered()->count();

        if ($count > 0) {
            throw ValidationException::withMessages([
                'delete' => "{$subject} sudah memegang {$count} nomor SK/SP resmi, jadi tidak bisa dihapus (nomornya akan ikut hilang dan penomoran loncat).",
            ]);
        }
    }

    public function examSession()
    {
        return $this->belongsTo(ExamSession::class);
    }

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * Peserta di sesi ujian sebelum materai.first_session_id dibebaskan dari
     * materai FR.AK.14 (tetap harus TTD) — apa pun status TTD/materainya.
     */
    public function frAk14ExemptFromMaterai(): bool
    {
        return static::sessionExemptFromMaterai($this->exam_session_id);
    }

    public static function sessionExemptFromMaterai(int $examSessionId): bool
    {
        $first = config('materai.first_session_id');

        return $first !== null && $examSessionId < (int) $first;
    }

    /** FR.AK.14 sesi ini wajib dibubuhi materai (saklar utama menyala & sesinya tidak dibebaskan). */
    public static function sessionRequiresFrAk14Materai(int $examSessionId): bool
    {
        return config('materai.enabled') && !static::sessionExemptFromMaterai($examSessionId);
    }

    /**
     * FR.AK.14 dianggap selesai (syarat unduh SK & Sertifikat): cukup sudah
     * ditandatangani kalau materai OFF atau pesertanya dibebaskan (sesi lama);
     * selain itu harus sudah 'stamped'.
     */
    public function frAk14Completed(): bool
    {
        if (!static::sessionRequiresFrAk14Materai($this->exam_session_id)) {
            return $this->fr_ak_14_signed_at !== null;
        }

        return $this->materai_status === 'stamped';
    }

    /**
     * Status FR.AK.14 untuk Rekap Hasil admin: unsigned | no_materai (TTD, materai
     * tidak diwajibkan) | pending (TTD, belum dibubuhi) | processing | stamped | failed.
     */
    public function frAk14State(): string
    {
        if (!$this->fr_ak_14_signed_at) {
            return 'unsigned';
        }

        if (!static::sessionRequiresFrAk14Materai($this->exam_session_id)) {
            return 'no_materai';
        }

        return in_array($this->materai_status, ['processing', 'stamped', 'failed'], true)
            ? $this->materai_status
            : 'pending';
    }

    public function finalizer()
    {
        return $this->belongsTo(User::class, 'finalized_by');
    }

    /** Admin yang memulai remidi per komponen (RemidiService::startRemidi). */
    public function remidiStarter()
    {
        return $this->belongsTo(User::class, 'remidi_started_by');
    }

    /** Pengambil Keputusan yang mencentang Verifikasi (tahap 1). */
    public function manager()
    {
        return $this->belongsTo(User::class, 'manager_verified_by');
    }

    /** Manager Sertifikasi yang mencentang Verifikasi (tahap 2, syarat finalisasi). */
    public function certManager()
    {
        return $this->belongsTo(User::class, 'cert_manager_verified_by');
    }
}
