<?php

namespace App\Console\Commands;

use App\Services\Analitik\EksporArsipAnalitikService;
use Illuminate\Console\Command;

/**
 * Ekspor arsip CBT Edukia lama (dump u1739916_cbt_edukia, _2, _3 yang dimuat ke MySQL lokal sebagai database terpisah)
 * ke format ekspor analitik — sekali jalan, lalu foldernya disalin ke server analitik (pengolah: --arsip).
 * Hanya membaca database lama; database aplikasi ini hanya dibaca untuk kode/judul skema.
 * Rincian: App\Services\Analitik\EksporArsipAnalitikService.
 */
class EksporArsipAnalitik extends Command
{
    protected $signature = 'analitik:ekspor-arsip
        {sumber* : nomor=database, mis. 1=arsip_edukia_1 2=arsip_edukia_2 3=arsip_edukia_3 (nomor menentukan ID sesi/peserta — jangan diubah)}
        {--folder= : Folder tujuan (bawaan storage/app/private/analitik/arsip)}
        {--koneksi= : Koneksi yang disalin pengaturannya (host, user, sandi); bawaan koneksi default}
        {--zona-sumber=Asia/Jakarta : Zona waktu aplikasi lama (APP_TIMEZONE) untuk grades.start_time/end_time}
        {--sertifikat= : Database verifikasi-sertifikat lama (tabel penerima_sertifs) → sertifikat_lama.csv untuk Resertifikasi}
        {--dengan-nama : Sertakan nama peserta}';

    protected $description = 'Ekspor arsip CBT Edukia lama (database terpisah) untuk gudang analitik / Superset';

    public function handle(EksporArsipAnalitikService $ekspor): int
    {
        $dasar   = $this->option('koneksi') ?: config('database.default');
        $config  = config("database.connections.{$dasar}");
        $sumber  = [];

        if (!is_array($config)) {
            $this->error("Koneksi {$dasar} tidak ada.");

            return self::FAILURE;
        }

        foreach ($this->argument('sumber') as $arg) {
            if (!preg_match('/^(\d{1,3})=([A-Za-z0-9_\-]+)$/', $arg, $m) || (int) $m[1] < 1) {
                $this->error("Format sumber salah: {$arg} (contoh 1=arsip_edukia_1).");

                return self::FAILURE;
            }
            if ($m[2] === ($config['database'] ?? null)) {
                $this->error("{$m[2]} adalah database aplikasi ini, bukan arsip.");

                return self::FAILURE;
            }
            $nama = 'arsip_ekspor_' . (int) $m[1];
            // TIMESTAMP dibaca UTC apa adanya, tidak tergantung zona waktu server MySQL.
            config(["database.connections.{$nama}" => array_merge($config, ['database' => $m[2], 'timezone' => '+00:00'])]);
            $sumber[(int) $m[1]] = $nama;
        }

        $sertifikat = null;
        if ($db = $this->option('sertifikat')) {
            if (!preg_match('/^[A-Za-z0-9_\-]+$/', $db) || $db === ($config['database'] ?? null)) {
                $this->error("Database sertifikat tidak sah: {$db}.");

                return self::FAILURE;
            }
            $sertifikat = 'arsip_ekspor_sertifikat';
            config(["database.connections.{$sertifikat}" => array_merge($config, ['database' => $db, 'timezone' => '+00:00'])]);
        }

        $folder     = $this->option('folder') ?: storage_path('app/private/analitik/arsip');
        $denganNama = (bool) $this->option('dengan-nama');

        $mulai  = microtime(true);
        $jumlah = $ekspor->ekspor($folder, $sumber, $denganNama, $this->option('zona-sumber') ?: 'Asia/Jakarta', $sertifikat);

        $this->table(['File', 'Baris'], collect($jumlah)->map(fn ($n, $f) => ["{$f}.csv", $n])->values()->all());
        $this->info(sprintf('Ekspor arsip selesai dalam %.1f dtk → %s%s', microtime(true) - $mulai, $folder,
            $denganNama ? ' (dengan nama peserta)' : ''));

        return self::SUCCESS;
    }
}
