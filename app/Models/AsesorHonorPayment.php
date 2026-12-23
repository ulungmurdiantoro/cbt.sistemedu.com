<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/** Satu kali pembayaran honor ke satu asesor (boleh mencakup beberapa sesi). */
class AsesorHonorPayment extends Model
{
    protected $fillable = ['user_id', 'paid_at', 'nominal', 'catatan', 'created_by'];

    protected function casts(): array
    {
        return ['paid_at' => 'date:Y-m-d', 'nominal' => 'integer'];
    }

    public function asesor()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function assignments()
    {
        return $this->hasMany(AsesorAssignment::class, 'honor_payment_id');
    }

    /** Tolak penghapusan yang lewat cascade FK ikut menghapus catatan honor yang sudah dibayar. */
    public static function preventLosingPayments(Builder $assignments, string $subject): void
    {
        $count = $assignments->whereNotNull('honor_payment_id')->count();

        if ($count > 0) {
            throw ValidationException::withMessages([
                'delete' => "{$subject} punya catatan honor asesor yang sudah dibayar ({$count} peserta), jadi tidak bisa dihapus. Batalkan dulu tanda bayarnya di menu Honor Asesor.",
            ]);
        }
    }
}
