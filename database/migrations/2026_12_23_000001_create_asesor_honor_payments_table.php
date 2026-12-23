<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Catatan pembayaran honor asesor. Satu baris = satu kali transfer (boleh beberapa sesi); peserta yang
// dibayar menunjuk ke sini lewat asesor_assignments.honor_payment_id (kosong = belum dibayar).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asesor_honor_payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();              // asesor
            $table->date('paid_at');
            $table->unsignedBigInteger('nominal')->nullable();           // rupiah, total satu transfer
            $table->string('catatan', 500)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();        // admin pencatat
            $table->timestamps();
        });

        // Tanpa foreign key: di SQLite (test) itu membangun ulang tabel. Pembatalan mengosongkannya di service.
        Schema::table('asesor_assignments', function (Blueprint $table) {
            $table->unsignedBigInteger('honor_payment_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('asesor_assignments', function (Blueprint $table) {
            $table->dropIndex(['honor_payment_id']);
            $table->dropColumn('honor_payment_id');
        });
        Schema::dropIfExists('asesor_honor_payments');
    }
};
