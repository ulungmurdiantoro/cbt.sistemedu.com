<?php

namespace App\Mail;

use App\Models\ExamSession;
use App\Models\Student;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Pemberitahuan remidi ke peserta — dikirim saat admin menekan Mulai Remidi di Rekap Hasil
 * (opsi "Kirim email ke peserta", Admin\ResultController::remidi).
 */
class RemidiStartedMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  string[]  $diulang       label ujian yang diulang, mis. ['Esai', 'Wawancara']
     * @param  string[]  $dipertahankan label ujian yang nilainya tetap dipakai
     */
    public function __construct(
        public Student $student,
        public ExamSession $session,
        public string $skema,
        public array $diulang,
        public array $dipertahankan,
        public bool $dikerjakanPeserta,
        public bool $wawancaraUlang,
        public ?string $batas = null,   // jam selesai sesi bila masih akan datang, mis. "22 Desember 2026, 17:00"
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Kesempatan Remidi Uji Kompetensi — ' . $this->skema,
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.result.remidi_started',
        );
    }
}
