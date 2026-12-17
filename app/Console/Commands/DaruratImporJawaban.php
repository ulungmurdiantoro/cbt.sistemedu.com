<?php

namespace App\Console\Commands;

use App\Models\Answer;
use App\Models\AnswerEssay;
use App\Models\Essay;
use App\Models\Exam;
use App\Models\ExamGroup;
use App\Models\ExamSession;
use App\Models\Grade;
use App\Models\Question;
use App\Models\Student;
use App\Support\Darurat\BerkasDarurat;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Jawaban ujian tertulis darurat (Google Form, Des 2026) → answers / answer_essays + grades, seolah dikerjakan di CBT.
 *   php artisan darurat:impor-jawaban /path/jawaban.json --dry-run
 *
 * Soal dicocokkan lewat teks pertanyaan (huruf & angka saja, seperti kunci-esai:perbarui), bukan posisi. PG: huruf
 * pilihan → nomor opsi, dicek dengan teks opsinya; nilai dihitung dengan rumus CBT (benar / jumlah soal × 100) dan
 * dibandingkan dengan skor Google Form (`skor_form`). Esai: teks jawaban → HTML (dibersihkan cast SanitizedHtml),
 * belum dinilai — asesor menilai di halaman Nilai Esai seperti biasa. Waktu mulai & selesai = cap waktu kirim formulir.
 *
 * Ujian yang sudah diakhiri di CBT (grades.end_time) atau esai yang sudah dinilai asesor dilewati kecuali --timpa.
 * Ujian yang dimulai di CBT tetapi terputus (end_time kosong) diganti jawaban formulir.
 *
 * JSON: {"respons": [{"sesi": 102, "jenis": "pg"|"esai", "peserta": {"no": ...}|{"email": ...}, "waktu": "Y-m-d H:i:s",
 *        "skor_form": 72, "jawaban": [{"soal": "...", "huruf": "C", "teks": "..."}] | [{"soal": "...", "jawaban": "..."}]}]}
 */
class DaruratImporJawaban extends Command
{
    protected $signature = 'darurat:impor-jawaban
        {berkas : Berkas JSON respons yang sudah dicocokkan ke peserta}
        {--sesi= : Hanya respons sesi ini}
        {--timpa : Timpa ujian yang sudah diakhiri di CBT / esai yang sudah dinilai}
        {--dry-run : Tampilkan rencana tanpa menyimpan}';

    protected $description = 'Impor jawaban PG & Esai ujian darurat (Google Form) ke CBT';

    public function handle(): int
    {
        try {
            $berkas = new BerkasDarurat($this->argument('berkas'));
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $dry = (bool) $this->option('dry-run');
        $rows = [];
        $gagal = 0;

        foreach ($berkas->data['respons'] ?? [] as $r) {
            if ($this->option('sesi') && (int) $this->option('sesi') !== (int) ($r['sesi'] ?? 0)) {
                continue;
            }
            $label = BerkasDarurat::label($r['peserta'] ?? []);
            try {
                $rows[] = DB::transaction(fn () => $this->impor($r, $dry));
            } catch (Throwable $e) {
                $gagal++;
                $rows[] = [$r['sesi'] ?? '?', strtoupper($r['jenis'] ?? '?'), $label, '-', '-', '-', 'GAGAL: ' . $e->getMessage()];
            }
        }

        $this->table(['Sesi', 'Jenis', 'Peserta', 'Nama', 'Nilai CBT', 'Skor Form', 'Hasil'], $rows);
        $this->line($dry ? 'DRY-RUN: tidak ada yang disimpan.' : 'Selesai.');

        return $gagal ? self::FAILURE : self::SUCCESS;
    }

    private function impor(array $r, bool $dry): array
    {
        $session = ExamSession::find($r['sesi'] ?? 0) ?? throw new RuntimeException("Sesi #{$r['sesi']} tidak ada.");
        $jenis = $r['jenis'] ?? '';
        $examId = match ($jenis) {
            'pg'    => $session->exam_id_pg,
            'esai'  => $session->exam_id_esai,
            default => throw new RuntimeException("Jenis '{$jenis}' tidak dikenal (pg|esai)."),
        };
        $exam = Exam::find($examId) ?? throw new RuntimeException("Sesi #{$session->id} tidak punya ujian {$jenis}.");
        $student = BerkasDarurat::student($r['peserta'] ?? [], $session->id);
        $waktu = Carbon::parse($r['waktu'])->format('Y-m-d H:i:s');

        $grade = Grade::where('exam_id', $exam->id)->where('exam_session_id', $session->id)
            ->where('student_id', $student->id)->first();
        $catatan = [];
        if ($grade?->end_time && ! $this->option('timpa')) {
            return $this->baris($r, $student, $grade->grade, 'DILEWATI: sudah diakhiri di CBT (' . $grade->end_time . ')');
        }
        if ($grade?->start_time && ! $grade->end_time) {
            $catatan[] = 'menggantikan ujian CBT yang terputus';
        }

        [$nilai, $info] = $jenis === 'pg'
            ? $this->pg($exam, $session, $student, $r['jawaban'] ?? [], $dry)
            : $this->esai($exam, $session, $student, $r['jawaban'] ?? [], $dry);
        $catatan = array_merge($catatan, $info);

        if (! $dry) {
            $this->pastikanTerdaftar($exam, $session, $student, $catatan);
            $grade ??= new Grade([
                'grades_code'     => 'grds-' . Str::ulid(),
                'exam_id'         => $exam->id,
                'exam_session_id' => $session->id,
                'student_id'      => $student->id,
            ]);
            $grade->duration = 0;
            $grade->start_time = $waktu;
            $grade->end_time = $waktu;
            if ($jenis === 'pg') {
                $grade->total_correct = $nilai['benar'];
                $grade->grade = $nilai['nilai'];
            } else {
                $grade->total_correct ??= 0;
                $grade->grade ??= 0;
            }
            $grade->save();
        }

        return $this->baris($r, $student, $jenis === 'pg' ? $nilai['nilai'] : '-', ($dry ? 'akan diimpor' : 'DIIMPOR')
            . ($catatan ? ' — ' . implode('; ', $catatan) : ''));
    }

    /** @return array{0: array{benar: int, nilai: float}, 1: string[]} */
    private function pg(Exam $exam, ExamSession $session, Student $student, array $jawaban, bool $dry): array
    {
        $questions = Question::where('exam_id', $exam->id)->orderBy('id')->get();
        $cocok = $this->cocokkan($questions, $jawaban, 'question');
        $info = [];
        $pilihan = [];
        foreach ($cocok as $i => $q) {
            $j = $jawaban[$i];
            $huruf = strtoupper(trim((string) ($j['huruf'] ?? '')));
            if ($huruf === '') {
                continue; // tidak dijawab
            }
            $no = ord($huruf) - 64;
            $teks = PerbaruiKunciEsai::normalize($j['teks'] ?? '');
            if ($teks !== '' && PerbaruiKunciEsai::normalize($q->{'option_' . $no} ?? '') !== $teks) {
                $lain = collect(range(1, 5))->first(fn ($k) => PerbaruiKunciEsai::normalize($q->{'option_' . $k} ?? '') === $teks);
                if (! $lain) {
                    throw new RuntimeException("opsi {$huruf} soal #{$q->id} tidak cocok dengan teks opsi di CBT");
                }
                $info[] = "opsi {$huruf}→" . chr(64 + $lain) . " (soal #{$q->id})";
                $no = $lain;
            }
            $pilihan[$q->id] = $no;
        }

        $benar = collect($pilihan)->filter(fn ($no, $qid) => (string) $questions->firstWhere('id', $qid)->answer === (string) $no)->count();
        $nilai = $questions->count() ? round($benar / $questions->count() * 100, 2) : 0;

        if (! $dry) {
            $lama = Answer::where('exam_id', $exam->id)->where('exam_session_id', $session->id)
                ->where('student_id', $student->id)->get()->keyBy('question_id');
            foreach ($questions->values() as $urut => $q) {
                $opsi = array_values(array_filter([1, 2, 3, 4, 5], fn ($k) => $k <= 2 || filled($q->{'option_' . $k})));
                $no = $pilihan[$q->id] ?? 0;
                $answer = $lama[$q->id] ?? new Answer([
                    'answers_code'    => 'answ-' . Str::ulid(),
                    'exam_id'         => $exam->id,
                    'exam_session_id' => $session->id,
                    'question_id'     => $q->id,
                    'student_id'      => $student->id,
                ]);
                $answer->question_order = $urut + 1;
                $answer->answer_order = implode(',', $opsi);
                $answer->answer = $no;
                $answer->is_correct = $no && (string) $q->answer === (string) $no ? 'Y' : 'N';
                $answer->save();
            }
        }

        return [['benar' => $benar, 'nilai' => $nilai], array_merge(["{$benar}/{$questions->count()} benar"], $info)];
    }

    /** @return array{0: null, 1: string[]} */
    private function esai(Exam $exam, ExamSession $session, Student $student, array $jawaban, bool $dry): array
    {
        $essays = Essay::where('exam_id', $exam->id)->orderBy('id')->get();
        $cocok = $this->cocokkan($essays, $jawaban, 'question');
        $lama = AnswerEssay::where('exam_id', $exam->id)->where('exam_session_id', $session->id)
            ->where('student_id', $student->id)->get()->keyBy('essay_id');
        if ($lama->whereNotNull('score')->isNotEmpty() && ! $this->option('timpa')) {
            throw new RuntimeException('esai sudah dinilai asesor di CBT (pakai --timpa untuk mengganti)');
        }
        $terisi = collect($jawaban)->filter(fn ($j) => trim((string) ($j['jawaban'] ?? '')) !== '')->count();

        if (! $dry) {
            foreach ($essays->values() as $urut => $essay) {
                $i = array_search($essay, $cocok, true);
                $teks = $i === false ? '' : trim((string) ($jawaban[$i]['jawaban'] ?? ''));
                $answer = $lama[$essay->id] ?? new AnswerEssay([
                    'answeressays_code' => 'answess-' . Str::ulid(),
                    'exam_id'           => $exam->id,
                    'exam_session_id'   => $session->id,
                    'essay_id'          => $essay->id,
                    'student_id'        => $student->id,
                ]);
                $answer->essay_order = $urut + 1;
                $answer->answer_order = '1';
                $answer->answer = $teks === '' ? null : self::html($teks);
                $answer->is_correct = 'N';
                $answer->score = null;
                $answer->assessed_by = null;
                $answer->assessed_at = null;
                $answer->save();
            }
        }

        return [null, ["{$terisi}/{$essays->count()} soal dijawab, belum dinilai"]];
    }

    /**
     * Pasangkan setiap jawaban formulir ke soal CBT lewat teks pertanyaan: sama persis (huruf & angka), lalu
     * kemiripan ≥ 90%. Satu soal hanya dipakai sekali. Ada yang tidak cocok → seluruh respons ditolak.
     *
     * @return array<int, \Illuminate\Database\Eloquent\Model> indeks jawaban → soal
     */
    private function cocokkan($soal, array $jawaban, string $kolom): array
    {
        $sisa = $soal->keyBy('id')->map(fn ($s) => PerbaruiKunciEsai::normalize($s->{$kolom}))->all();
        $hasil = [];
        foreach ($jawaban as $i => $j) {
            $teks = PerbaruiKunciEsai::normalize($j['soal'] ?? '');
            $id = array_search($teks, $sisa, true);
            if ($id === false) {
                $terbaik = 0;
                foreach ($sisa as $sid => $s) {
                    similar_text($teks, $s, $persen);
                    if ($persen > $terbaik) {
                        [$terbaik, $id] = [$persen, $sid];
                    }
                }
                if ($terbaik < 90) {
                    throw new RuntimeException('soal tidak ditemukan di CBT: "' . Str::limit((string) ($j['soal'] ?? ''), 60) . '"');
                }
            }
            $hasil[$i] = $soal->firstWhere('id', $id);
            unset($sisa[$id]);
        }

        return $hasil;
    }

    /** Peserta harus terdaftar di ujian sesi (ExamGroup) supaya nilainya ikut Rekap Hasil. */
    private function pastikanTerdaftar(Exam $exam, ExamSession $session, Student $student, array &$catatan): void
    {
        $ada = ExamGroup::where('exam_id', $exam->id)->where('exam_session_id', $session->id)
            ->where('student_id', $student->id)->exists();
        if (! $ada) {
            ExamGroup::create([
                'exam_groups_code' => 'EG-' . strtoupper(Str::random(8)),
                'exam_id'          => $exam->id,
                'exam_session_id'  => $session->id,
                'student_id'       => $student->id,
            ]);
            $catatan[] = 'didaftarkan ke ujian';
        }
    }

    /** Teks biasa (baris kosong = paragraf baru) → HTML sederhana. */
    public static function html(string $teks): string
    {
        $paragraf = preg_split('/\R{2,}/', str_replace("\r\n", "\n", trim($teks)));

        return collect($paragraf)
            ->map(fn ($p) => '<p>' . nl2br(e(trim($p)), false) . '</p>')
            ->implode('');
    }

    private function baris(array $r, Student $student, $nilai, string $hasil): array
    {
        $form = $r['skor_form'] ?? null;
        $selisih = $form !== null && is_numeric($nilai) && abs((float) $form - (float) $nilai) > 0.01 ? ' ≠ CBT!' : '';

        return [$r['sesi'], strtoupper($r['jenis']), $student->no_participant, Str::limit($student->name, 28), $nilai,
            ($form ?? '-') . $selisih, $hasil];
    }
}
