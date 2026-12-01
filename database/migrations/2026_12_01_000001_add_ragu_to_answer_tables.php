<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tanda "ragu-ragu" peserta per soal (PG & Esai) — hanya penanda navigasi untuk peserta sendiri,
 * tidak memengaruhi nilai.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['answers', 'answer_essays'] as $table) {
            if (! Schema::hasColumn($table, 'ragu')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->boolean('ragu')->default(false);
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['answers', 'answer_essays'] as $table) {
            if (Schema::hasColumn($table, 'ragu')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->dropColumn('ragu');
                });
            }
        }
    }
};
