<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Remidi per komponen: admin memilih ujian yang diulang per peserta (RemidiService::startRemidi).
// remidi_komponen = ['pg', 'esai', 'wawancara', 'praktik_1', 'praktik_2'] yang direset;
// remidi_nilai_awal = nilai sebelum remidi (jejak audit, nilainya sendiri dihapus/dikosongkan).
// Kolom biasa tanpa foreign key → aman untuk view v_sertifikasi_kelulusan di SQLite.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('participant_results', function (Blueprint $table) {
            $table->json('remidi_komponen')->nullable();
            $table->json('remidi_nilai_awal')->nullable();
            $table->dateTime('remidi_started_at')->nullable();
            $table->unsignedBigInteger('remidi_started_by')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('participant_results', function (Blueprint $table) {
            $table->dropColumn(['remidi_komponen', 'remidi_nilai_awal', 'remidi_started_at', 'remidi_started_by']);
        });
    }
};
