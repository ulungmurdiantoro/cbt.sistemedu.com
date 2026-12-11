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
@component('mail::panel')
**Ujian Praktik/Keterampilan**

Sesi Anda memiliki Ujian Praktik/Keterampilan, jadi **tidak perlu mengunggah tugas sebelum ujian**.
Ujian ini dikerjakan pada jadwal ujian: login di halaman ujian dengan No. Peserta di atas, lalu buka kartu Ujian Praktik/Keterampilan.
Panduan dan template baru dapat dibuka setelah Anda menekan **Mulai**, dan hasilnya diunggah sebelum waktunya habis.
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
