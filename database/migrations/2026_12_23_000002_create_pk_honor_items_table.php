<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Honor Pengambil Keputusan: peserta per sesi yang honor PK-nya sudah dibayar. Pembayarannya (tanggal, nominal,
// penerima) tetap di asesor_honor_payments, jadi satu transfer bisa mencakup honor asesor + PK orang yang sama.
// Tidak disimpan di participant_results: barisnya belum tentu ada, dan tidak ikut pindah saat No. Peserta di-reissue.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pk_honor_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('honor_payment_id')->index();
            $table->unsignedBigInteger('exam_session_id');
            $table->unsignedBigInteger('student_id')->index();
            $table->timestamps();

            $table->unique(['exam_session_id', 'student_id']);   // satu peserta hanya dibayar sekali per sesi
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pk_honor_items');
    }
};
