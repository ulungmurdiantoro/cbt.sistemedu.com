@component('mail::message')
# Permohonan Anda Disetujui 🎉

Halo **{{ $application->participant->name }}**,

Selamat! Permohonan sertifikasi Anda telah **disetujui**. Akun ujian Anda sudah siap digunakan.

@component('mail::panel')
**No. Peserta Ujian: {{ $application->student->no_participant ?? '-' }}**

Gunakan nomor ini untuk login di halaman ujian.
@endcomponent

@php
$praktik = $application->exam_session_id ? \App\Support\UjianPraktik::parts($application->exam_session_id) : [];
$wajibTugas = $praktik === [] && $application->student?->requiresTugas();
@endphp
@if($praktik !== [])
@php
$sesi  = $application->examSession;
$tulis = implode(' + ', array_filter([$sesi?->exam_id_pg ? 'Pilihan Ganda' : null, $sesi?->exam_id_esai ? 'Esai' : null]));
$mulai = $sesi?->start_time ? \Illuminate\Support\Carbon::parse($sesi->start_time)->locale('id') : null;
@endphp
@component('mail::panel')
**Jadwal Ujian**

@if($mulai)
Tanggal: **{{ $mulai->translatedFormat('l, j F Y') }}**

@endif
@if($tulis !== '')
1. **Sesi pagi**{{ $mulai ? ', mulai pukul ' . $mulai->format('H.i') . ' WIB' : '' }} — Ujian Tulis ({{ $tulis }})
2. **Sesi siang, pukul 13.00 WIB** (setelah ishoma) — Ujian Praktik/Keterampilan
@else
**{{ $mulai ? 'Pukul ' . $mulai->format('H.i') . ' WIB' : 'Sesuai jadwal sesi' }}** — Ujian Praktik/Keterampilan
@endif
@endcomponent
@elseif($wajibTugas)
@component('mail::panel')
**Wajib Upload Tugas Sebelum Ujian**

Sebelum dapat mengerjakan ujian, Anda wajib mengunggah tugas. Tugas ini akan diperiksa asesor pada saat ujian wawancara.
Unggah melalui kotak **Upload Tugas** di Dashboard Peserta, atau setelah login ujian dengan No. Peserta di atas.
@endcomponent
@endif

@component('mail::table')
| Informasi | Detail |
|:----------|:-------|
| Kode Permohonan | {{ $application->code }} |
| Skema Sertifikasi | {{ $application->classroom->title }} |
| Sesi Ujian | {{ $application->examSession->title ?? '-' }} |
| Tempat Ujian | {{ $application->tempat_ujian }} |
@endcomponent

@component('mail::button', ['url' => config('app.url') . '/peserta/dashboard', 'color' => 'green'])
{{ $wajibTugas ? 'Upload Tugas di Dashboard' : 'Lihat Dashboard' }}
@endcomponent

Salam,<br>
**Tim LSP Edukasi Global Cendekia**
@endcomponent
