<?php

/*
 * Ekspor data untuk gudang analitik / Superset (php artisan analitik:ekspor).
 * Ekspornya CSV tanpa data pribadi; diolah repo terpisah analitik-edukia (Python) lalu dimuat ke gudang / Superset.
 */
return [
    // Folder tujuan CSV. Isinya ditimpa setiap ekspor (riwayat disimpan di gudang lewat snapshot harian).
    'folder' => env('ANALITIK_FOLDER', storage_path('app/private/analitik/ekspor')),

    // Zona waktu hasil ekspor. Kolom yang ditulis aplikasi (created_at, grades.start_time, dst.) tersimpan
    // dalam zona APP_TIMEZONE (bawaan UTC) dan dikonversi ke zona ini; jam sesi (exam_sessions.start_time/end_time)
    // sudah diinput dalam waktu lokal, jadi tidak dikonversi.
    'zona_waktu' => env('ANALITIK_ZONA_WAKTU', 'Asia/Jakarta'),

    // Sertakan nama peserta di ekspor. Bawaan mati: peserta hanya dikenali lewat No. Peserta.
    'dengan_nama' => (bool) env('ANALITIK_DENGAN_NAMA', false),

    // Jadwalkan ekspor harian lewat Laravel scheduler (butuh cron `php artisan schedule:run`).
    'terjadwal' => (bool) env('ANALITIK_EKSPOR_TERJADWAL', false),
    'jam_ekspor' => env('ANALITIK_JAM_EKSPOR', '02:00'),   // waktu lokal (zona_waktu)
];
