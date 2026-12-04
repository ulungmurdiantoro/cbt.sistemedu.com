<?php

namespace App\Console\Commands;

use App\Services\Analitik\EksporAnalitikService;
use Illuminate\Console\Command;

/**
 * Ekspor CSV tanpa data pribadi untuk gudang analitik / Superset (diolah repo terpisah analitik-edukia).
 * Rincian kolom & aturan: App\Services\Analitik\EksporAnalitikService.
 */
class EksporAnalitik extends Command
{
    protected $signature = 'analitik:ekspor
        {--folder= : Folder tujuan (bawaan config analitik.folder = storage/app/private/analitik/ekspor)}
        {--dengan-nama : Sertakan nama peserta (bawaan: peserta hanya dikenali lewat No. Peserta)}';

    protected $description = 'Ekspor data ujian & sertifikasi (CSV, tanpa data pribadi) untuk gudang analitik / Superset';

    public function handle(EksporAnalitikService $ekspor): int
    {
        $folder     = $this->option('folder') ?: config('analitik.folder');
        $denganNama = $this->option('dengan-nama') || config('analitik.dengan_nama');

        $mulai  = microtime(true);
        $jumlah = $ekspor->ekspor($folder, $denganNama);

        $this->table(['File', 'Baris'], collect($jumlah)->map(fn ($n, $f) => ["{$f}.csv", $n])->values()->all());
        $this->info(sprintf('Ekspor selesai dalam %.1f dtk → %s%s', microtime(true) - $mulai, $folder,
            $denganNama ? ' (dengan nama peserta)' : ''));

        return self::SUCCESS;
    }
}
