<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

// Ekspor harian untuk gudang analitik / Superset — hanya bila ANALITIK_EKSPOR_TERJADWAL=true (lihat config/analitik.php).
Schedule::command('analitik:ekspor')
    ->dailyAt(config('analitik.jam_ekspor', '02:00'))
    ->timezone(config('analitik.zona_waktu', 'Asia/Jakarta'))
    ->when(fn () => (bool) config('analitik.terjadwal'))
    ->withoutOverlapping();
