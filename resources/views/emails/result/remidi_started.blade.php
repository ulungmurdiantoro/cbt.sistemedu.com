@component('mail::message')
# Kesempatan Remidi Uji Kompetensi

Halo **{{ $student->name }}**,

Berdasarkan hasil uji kompetensi Anda, LSP memberikan **kesempatan remidi (1 kali)** untuk ujian berikut:

@component('mail::panel')
**Ujian yang diulang: {{ implode(', ', $diulang) }}**
@if ($dipertahankan)

Nilai {{ implode(', ', $dipertahankan) }} Anda tetap dipakai.
@endif
@endcomponent

@component('mail::table')
| Informasi | Detail |
|:----------|:-------|
| Skema Sertifikasi | {{ $skema }} |
| Sesi Ujian | {{ $session->title }} |
| No. Peserta (login ujian) | {{ $student->no_participant }} |
@if ($dikerjakanPeserta && $batas)
| Batas pengerjaan | {{ $batas }} WIB |
@endif
@endcomponent

@if ($dikerjakanPeserta)
Silakan login ke halaman ujian dengan No. Peserta di atas, lalu kerjakan ulang ujian tersebut. Pastikan koneksi internet stabil
dan simpan jawaban Anda sebelum mengakhiri ujian.

@component('mail::button', ['url' => config('app.url'), 'color' => 'green'])
Login Ujian
@endcomponent
@endif

@if ($wawancaraUlang)
Jadwal **wawancara ulang** akan diinformasikan oleh LSP/asesor.

@endif
Hasil akhir dan Surat Pemberitahuan (SP) yang baru akan dikirimkan setelah penilaian remidi selesai.

Salam,<br>
**Tim LSP Edukasi Global Cendekia**
@endcomponent
