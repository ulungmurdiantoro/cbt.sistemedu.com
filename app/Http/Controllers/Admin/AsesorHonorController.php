<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AsesorHonorPayment;
use App\Services\AsesorHonorService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

/** Honor Asesor & Pengambil Keputusan: catatan yang belum / sudah dibayar per sesi. Transfer dilakukan di luar aplikasi. */
class AsesorHonorController extends Controller
{
    // Besar supaya sesi lama bisa ditandai lunas sekaligus
    private const PER_PAGE = 100;

    public function index(Request $request, AsesorHonorService $honor)
    {
        $all    = $honor->rows();
        $unpaid = $all->where('status', 'belum');
        $status = in_array($request->status, ['siap', 'dibayar', 'semua'], true) ? $request->status : 'belum';

        $rows = match ($status) {
            'belum'   => $unpaid,
            'siap'    => $unpaid->filter(fn ($r) => $r['selesai'] >= $r['jumlah']),
            'dibayar' => $all->where('status', 'dibayar'),
            'semua'   => $all,
        };
        $peran = in_array($request->peran, [AsesorHonorService::ASESOR, AsesorHonorService::PK], true) ? $request->peran : null;
        if ($peran) {
            $rows = $rows->where('peran', $peran);
        }
        if ($request->penerima) {
            $rows = $rows->where('user_id', (int) $request->penerima);
        }
        if ($q = trim((string) $request->q)) {
            $rows = $rows->filter(fn ($r) => Str::contains("{$r['nama']} {$r['sesi']} {$r['skema']} {$r['kode_batch']}", $q, ignoreCase: true));
        }

        // Dibayar: pembayaran terbaru di atas. Lainnya: dikelompokkan per orang & peran, sesi terbaru di atas.
        $rows = $status === 'dibayar'
            ? $rows->sortBy([fn ($a, $b) => [$b['payment']['paid_at'], $b['payment']['id'], $b['tanggal']] <=> [$a['payment']['paid_at'], $a['payment']['id'], $a['tanggal']]])
            : $rows->sortBy([
                fn ($a, $b) => strcasecmp($a['nama'], $b['nama']),
                ['user_id', 'asc'],
                ['peran', 'asc'],
                ['tanggal', 'desc'],
                ['sesi_id', 'desc'],
                ['key', 'asc'],
            ]);

        $page = LengthAwarePaginator::resolveCurrentPage();

        return inertia('Admin/HonorAsesor/Index', [
            'rows' => new LengthAwarePaginator(
                $rows->forPage($page, self::PER_PAGE)->values(), $rows->count(), self::PER_PAGE, $page,
                ['path' => $request->url(), 'query' => $request->query()]
            ),
            'summary' => [
                'asesor' => $unpaid->where('peran', AsesorHonorService::ASESOR)->pluck('user_id')->unique()->count(),
                'pk'     => $unpaid->where('peran', AsesorHonorService::PK)->pluck('user_id')->unique()->count(),
                'sesi'   => $unpaid->pluck('sesi_id')->unique()->count(),
                'siap'   => $unpaid->filter(fn ($r) => $r['selesai'] >= $r['jumlah'])->count(),
            ],
            // Total peserta belum dibayar per "peran-orang" (semua sesi, tidak terpengaruh filter)
            'totals'   => (object) $unpaid->groupBy(fn ($r) => "{$r['peran']}-{$r['user_id']}")->map->sum('jumlah')->all(),
            'penerima' => $all->unique('user_id')->sortBy('nama', SORT_NATURAL | SORT_FLAG_CASE)
                ->map(fn ($r) => ['id' => $r['user_id'], 'name' => $r['nama']])->values(),
            'filters'  => ['q' => $request->q, 'penerima' => $request->penerima, 'peran' => $peran, 'status' => $status],
        ]);
    }

    public function store(Request $request, AsesorHonorService $honor)
    {
        $data = $request->validate([
            'rows'                    => 'required|array|min:1',
            'rows.*.peran'            => 'required|in:asesor,pk',
            'rows.*.user_id'          => 'required|integer',
            'rows.*.sesi_id'          => 'required|integer',
            'rows.*.student_ids'      => 'required|array|min:1',
            'rows.*.student_ids.*'    => 'integer',
            // Server memakai UTC, tanggal diisi waktu lokal (sampai +9 jam) → "besok" menurut server masih sah.
            'paid_at'                 => 'required|date_format:Y-m-d|before_or_equal:tomorrow',
            'nominal'                 => 'nullable|integer|min:0|max:999999999999',
            'catatan'                 => 'nullable|string|max:500',
        ], [
            'paid_at.required'        => 'Tanggal bayar wajib diisi.',
            'paid_at.before_or_equal' => 'Tanggal bayar tidak boleh di masa depan.',
            'nominal.*'               => 'Nominal harus berupa angka rupiah.',
        ]);

        $count = $honor->pay($data['rows'], $data['paid_at'], isset($data['nominal']) ? (int) $data['nominal'] : null, $data['catatan'] ?? null, auth()->id());

        return back()->with('success', "{$count} honor ditandai sudah dibayar.");
    }

    public function destroy(AsesorHonorPayment $payment, AsesorHonorService $honor)
    {
        $honor->cancel($payment);

        return back()->with('success', 'Tanda bayar dibatalkan. Honornya kembali ke daftar belum dibayar.');
    }
}
