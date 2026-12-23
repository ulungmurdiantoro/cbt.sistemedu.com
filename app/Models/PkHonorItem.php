<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Peserta (per sesi) yang honor Pengambil Keputusan-nya sudah dibayar. */
class PkHonorItem extends Model
{
    protected $fillable = ['honor_payment_id', 'exam_session_id', 'student_id'];

    public function payment()
    {
        return $this->belongsTo(AsesorHonorPayment::class, 'honor_payment_id');
    }
}
