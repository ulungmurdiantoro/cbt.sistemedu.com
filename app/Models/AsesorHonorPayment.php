<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/** Satu kali pembayaran honor ke satu orang: sebagai asesor dan/atau Pengambil Keputusan, boleh beberapa sesi. */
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

    /** Peserta yang honor Pengambil Keputusan-nya dibayar lewat pembayaran ini. */
    public function pkItems()
    {
        return $this->hasMany(PkHonorItem::class, 'honor_payment_id');
    }

    /** Tolak penghapusan yang lewat cascade FK ikut menghapus catatan honor yang sudah dibayar. */
    public static function preventLosingPayments(Builder $assignments, Builder $pkItems, string $subject): void
    {
        $count = $assignments->whereNotNull('honor_payment_id')->count() + $pkItems->count();

        if ($count > 0) {
            throw ValidationException::withMessages([
                'delete' => "{$subject} punya catatan honor yang sudah dibayar ({$count} peserta), jadi tidak bisa dihapus. Batalkan dulu tanda bayarnya di menu Honor Asesor & PK.",
            ]);
        }
    }
}
