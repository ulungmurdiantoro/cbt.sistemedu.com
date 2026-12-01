<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class AuthStudent
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure(\Illuminate\Http\Request): (\Illuminate\Http\Response|\Illuminate\Http\RedirectResponse)  $next
     * @return \Illuminate\Http\Response|\Illuminate\Http\RedirectResponse
     */
    public function handle(Request $request, Closure $next)
    {
        //check if user is logged in
        $student = auth()->guard('student')->user();

        //if not, redirect to login page
        if (!$student) {
            // Permintaan XHR/JSON (simpan esai, ragu-ragu, unggah tugas, ping koneksi): 401, bukan redirect —
            // redirect diikuti browser ke halaman login (HTML 200) sehingga terbaca "berhasil" oleh halaman ujian.
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Sesi login berakhir. Silakan login kembali dengan No. Peserta Anda.'], 401);
            }

            return redirect('/');
        }

        //if user is logged in, continue to next middleware
        return $next($request);
    }
}