<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AsesorAssignment;
use App\Models\ExamSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PenilaianController extends Controller
{
    // Menu "Penugasan Asesor" sudah dilebur ke detail sesi (tab Peserta & Asesor).
    // URL lama tetap hidup untuk bookmark & tautan lama.
    public function index()
    {
        return redirect()->route('admin.exam_sessions.index');
    }

    public function show(int $exam_session_id)
    {
        return redirect()->route('admin.exam_sessions.show', $exam_session_id);
    }

    public function saveAssignments(Request $request, int $exam_session_id)
    {
        $request->validate([
            'assignments'              => 'required|array',
            'assignments.*.student_id' => 'required|exists:students,id',
            'assignments.*.user_id'    => 'nullable|exists:users,id',
        ]);

        $exam_session = ExamSession::findOrFail($exam_session_id);

        DB::transaction(function () use ($request, $exam_session) {
            $paid = AsesorAssignment::with('student:id,name')
                ->where('exam_session_id', $exam_session->id)
                ->lockForUpdate()
                ->get()
                ->whereNotNull('honor_payment_id')
                ->keyBy('student_id');

            // Honor yang sudah dibayar melekat pada asesornya — ganti asesor = catatan bayar pindah ke orang lain.
            $locked = collect($request->assignments)
                ->filter(fn ($item) => ($a = $paid->get($item['student_id'])) && (int) ($item['user_id'] ?? 0) !== $a->user_id)
                ->map(fn ($item) => $paid->get($item['student_id'])->student->name);

            if ($locked->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'assignments' => 'Penugasan belum disimpan. Asesor peserta berikut tidak bisa diganti karena honornya sudah dibayar: '
                        . $locked->implode(', ') . '. Batalkan dulu tanda bayarnya di menu Honor Asesor & PK.',
                ]);
            }

            foreach ($request->assignments as $item) {
                if (empty($item['user_id'])) {
                    AsesorAssignment::where('exam_session_id', $exam_session->id)
                        ->where('student_id', $item['student_id'])
                        ->delete();
                    continue;
                }

                AsesorAssignment::updateOrCreate(
                    [
                        'exam_session_id' => $exam_session->id,
                        'student_id'      => $item['student_id'],
                    ],
                    [
                        'user_id' => $item['user_id'],
                    ]
                );
            }
        });

        return back()->with('success', 'Penugasan asesor berhasil disimpan.');
    }
}
