<?php

use Illuminate\Support\Facades\Route;

// ─── Admin ───────────────────────────────────────────────────────────────────

Route::prefix('admin')->group(function () {

    Route::group(['middleware' => ['auth', 'admin']], function () {

        Route::get('/dashboard', App\Http\Controllers\Admin\DashboardController::class)->name('admin.dashboard');

        // Blueprint UI/UX — referensi gaya & master prompt agar semua menu admin senada
        Route::get('/blueprint', fn () => inertia('Admin/Blueprint/Index'))->name('admin.blueprint');

        Route::get('/panduan', fn () => inertia('Admin/Guide/Index'))->name('admin.panduan');

        // Log Materai — riwayat pembubuhan e-meterai FR.AK.14 & FR.AK.01 (baca saja)
        Route::get('/materai', [\App\Http\Controllers\Admin\MateraiLogController::class, 'index'])->name('admin.materai.index');
        Route::get('/materai/saldo', [\App\Http\Controllers\Admin\MateraiLogController::class, 'saldo'])->name('admin.materai.saldo');

        // Honor Asesor — catatan sudah/belum dibayar per asesor & sesi
        Route::get('/honor-asesor',              [\App\Http\Controllers\Admin\AsesorHonorController::class, 'index'])->name('admin.honor_asesor.index');
        Route::post('/honor-asesor',             [\App\Http\Controllers\Admin\AsesorHonorController::class, 'store'])->name('admin.honor_asesor.store');
        Route::delete('/honor-asesor/{payment}', [\App\Http\Controllers\Admin\AsesorHonorController::class, 'destroy'])->name('admin.honor_asesor.destroy');

        Route::resource('/lessons',   \App\Http\Controllers\Admin\LessonController::class,   ['as' => 'admin']);
        Route::resource('/classrooms', \App\Http\Controllers\Admin\ClassroomController::class, ['as' => 'admin']);

        // Students — import harus didaftarkan sebelum resource agar tidak tertimpa
        Route::get('/students/import',  [\App\Http\Controllers\Admin\StudentController::class, 'import'])->name('admin.students.import');
        Route::post('/students/import', [\App\Http\Controllers\Admin\StudentController::class, 'storeImport'])->name('admin.students.storeImport');
        Route::get('/students/export',  [\App\Http\Controllers\Admin\StudentController::class, 'export'])->name('admin.students.export');
        Route::resource('/students', \App\Http\Controllers\Admin\StudentController::class, ['as' => 'admin']);

        // Exams
        Route::resource('/exams', \App\Http\Controllers\Admin\ExamController::class, ['as' => 'admin']);

        // Soal pilihan ganda
        // Ujian Praktik/Keterampilan: unduh template (pratinjau admin)
        Route::get('/exams/{exam}/praktik-template',               [\App\Http\Controllers\Admin\ExamController::class, 'praktikTemplate'])->name('admin.exams.praktikTemplate');
        Route::get('/exams/{exam}/export',                         [\App\Http\Controllers\Admin\ExamController::class, 'export'])->name('admin.exams.export');
        Route::get('/exams/{exam}/questions/import',               [\App\Http\Controllers\Admin\ExamController::class, 'import'])->name('admin.exam.questionImport');
        Route::post('/exams/{exam}/questions/import',              [\App\Http\Controllers\Admin\ExamController::class, 'storeImport'])->name('admin.exam.questionStoreImport');
        Route::get('/exams/{exam}/questions/create',               [\App\Http\Controllers\Admin\ExamController::class, 'createQuestion'])->name('admin.exams.createQuestion');
        Route::post('/exams/{exam}/questions/store',               [\App\Http\Controllers\Admin\ExamController::class, 'storeQuestion'])->name('admin.exams.storeQuestion');
        Route::get('/exams/{exam}/questions/{question}/edit',      [\App\Http\Controllers\Admin\ExamController::class, 'editQuestion'])->name('admin.exams.editQuestion');
        Route::put('/exams/{exam}/questions/{question}/update',    [\App\Http\Controllers\Admin\ExamController::class, 'updateQuestion'])->name('admin.exams.updateQuestion');
        Route::delete('/exams/{exam}/questions/{question}/destroy', [\App\Http\Controllers\Admin\ExamController::class, 'destroyQuestion'])->name('admin.exams.destroyQuestion');

        // Soal esai
        Route::get('/exams/{exam}/essays/import',                  [\App\Http\Controllers\Admin\ExamController::class, 'EssayImport'])->name('admin.exam.essaysImport');
        Route::post('/exams/{exam}/essays/import',                 [\App\Http\Controllers\Admin\ExamController::class, 'EssayStoreImport'])->name('admin.exam.essaysStoreImport');
        Route::get('/exams/{exam}/essays/create',                  [\App\Http\Controllers\Admin\ExamController::class, 'createEssay'])->name('admin.exams.createEssay');
        Route::post('/exams/{exam}/essays/store',                  [\App\Http\Controllers\Admin\ExamController::class, 'storeEssay'])->name('admin.exams.storeEssay');
        Route::get('/exams/{exam}/essays/{essays}/edit',           [\App\Http\Controllers\Admin\ExamController::class, 'editEssay'])->name('admin.exams.editEssay');
        Route::put('/exams/{exam}/essays/{essays}/update',         [\App\Http\Controllers\Admin\ExamController::class, 'updateEssay'])->name('admin.exams.updateEssay');
        Route::delete('/exams/{exam}/essays/{essays}/destroy',     [\App\Http\Controllers\Admin\ExamController::class, 'destroyEssay'])->name('admin.exams.destroyEssay');

        // Sesi ujian
        Route::resource('/exam_sessions', \App\Http\Controllers\Admin\ExamSessionController::class, ['as' => 'admin']);
        Route::get('/exam_sessions/{exam_session}/enrolle/create',           [\App\Http\Controllers\Admin\ExamSessionController::class, 'createEnrolle'])->name('admin.exam_sessions.createEnrolle');
        Route::post('/exam_sessions/{exam_session}/enrolle/store',           [\App\Http\Controllers\Admin\ExamSessionController::class, 'storeEnrolle'])->name('admin.exam_sessions.storeEnrolle');
        Route::delete('/exam_sessions/{exam_session}/enrolle/{student}/destroy', [\App\Http\Controllers\Admin\ExamSessionController::class, 'destroyEnrolle'])->name('admin.exam_sessions.destroyEnrolle');
        // Penunjukan Pengambil Keputusan — satu per sesi (bukan per peserta).
        Route::post('/exam_sessions/{exam_session}/pengambil-keputusan', [\App\Http\Controllers\Admin\ExamSessionController::class, 'savePengambilKeputusan'])->name('admin.exam_sessions.pengambilKeputusan');

        // Classroom — persyaratan & unit kompetensi & skema nilai
        Route::get('/classrooms/{classroom}/requirements',           [\App\Http\Controllers\Admin\ClassroomRequirementController::class, 'index'])->name('admin.classrooms.requirements');
        Route::post('/classrooms/{classroom}/requirements',          [\App\Http\Controllers\Admin\ClassroomRequirementController::class, 'store'])->name('admin.classrooms.requirements.store');
        Route::put('/classrooms/{classroom}/requirements/{requirement}',    [\App\Http\Controllers\Admin\ClassroomRequirementController::class, 'update'])->name('admin.classrooms.requirements.update');
        Route::delete('/classrooms/{classroom}/requirements/{requirement}', [\App\Http\Controllers\Admin\ClassroomRequirementController::class, 'destroy'])->name('admin.classrooms.requirements.destroy');

        Route::get('/classrooms/{classroom}/competency-units',               [\App\Http\Controllers\Admin\ClassroomCompetencyUnitController::class, 'index'])->name('admin.classrooms.competency-units');
        Route::post('/classrooms/{classroom}/competency-units',              [\App\Http\Controllers\Admin\ClassroomCompetencyUnitController::class, 'store'])->name('admin.classrooms.competency-units.store');
        Route::put('/classrooms/{classroom}/competency-units/{unit}',        [\App\Http\Controllers\Admin\ClassroomCompetencyUnitController::class, 'update'])->name('admin.classrooms.competency-units.update');
        Route::delete('/classrooms/{classroom}/competency-units/{unit}',     [\App\Http\Controllers\Admin\ClassroomCompetencyUnitController::class, 'destroy'])->name('admin.classrooms.competency-units.destroy');

        Route::get('/classrooms/{classroom}/grading-scheme',  [\App\Http\Controllers\Admin\GradingSchemeController::class, 'show'])->name('admin.classrooms.grading-scheme');
        Route::post('/classrooms/{classroom}/grading-scheme', [\App\Http\Controllers\Admin\GradingSchemeController::class, 'save'])->name('admin.classrooms.grading-scheme.save');

        // Permohonan sertifikasi
        Route::get('/applications',                                        [\App\Http\Controllers\Admin\ApplicationController::class, 'index'])->name('admin.applications.index');
        Route::get('/applications/export',                                 [\App\Http\Controllers\Admin\ApplicationController::class, 'export'])->name('admin.applications.export');
        Route::get('/applications/export-dokumen',                         [\App\Http\Controllers\Admin\ApplicationController::class, 'exportDokumen'])->name('admin.applications.exportDokumen');
        Route::get('/applications/{application}',                          [\App\Http\Controllers\Admin\ApplicationController::class, 'show'])->name('admin.applications.show');
        Route::post('/applications/{application}/penilaian-awal',          [\App\Http\Controllers\Admin\ApplicationController::class, 'saveInitialAssessment'])->name('admin.applications.initialAssessment');
        Route::get('/applications/{application}/fr-apl-03',                [\App\Http\Controllers\Admin\ApplicationController::class, 'downloadFrApl03'])->name('admin.applications.frApl03');
        Route::get('/applications/{application}/fr-apl-01',                [\App\Http\Controllers\Admin\ApplicationController::class, 'downloadFrApl01'])->name('admin.applications.frApl01');
        Route::get('/applications/{application}/fr-ak-01',                 [\App\Http\Controllers\Admin\ApplicationController::class, 'downloadFrAk01'])->name('admin.applications.frAk01');
        Route::post('/applications/{application}/approve',                 [\App\Http\Controllers\Admin\ApplicationController::class, 'approve'])->name('admin.applications.approve');
        Route::post('/applications/{application}/reject',                  [\App\Http\Controllers\Admin\ApplicationController::class, 'reject'])->name('admin.applications.reject');
        Route::delete('/applications/{application}',                       [\App\Http\Controllers\Admin\ApplicationController::class, 'destroy'])->name('admin.applications.destroy');
        Route::post('/applications/{application}/materai',                 [\App\Http\Controllers\Admin\ApplicationController::class, 'stampMaterai'])->name('admin.applications.materai');
        Route::get('/applications/{application}/materai/download',         [\App\Http\Controllers\Admin\ApplicationController::class, 'downloadMaterai'])->name('admin.applications.materai.download');
        Route::post('/applications/{application}/reissue',                 [\App\Http\Controllers\Admin\ApplicationController::class, 'reissueStudent'])->name('admin.applications.reissue');
        Route::post('/applications/{application}/ganti-batch',             [\App\Http\Controllers\Admin\ApplicationController::class, 'changeBatch'])->name('admin.applications.changeBatch');
        Route::post('/applications/{application}/documents/{doc}/verify',  [\App\Http\Controllers\Admin\ApplicationController::class, 'verifyDocument'])->name('admin.applications.documents.verify');
        Route::post('/applications/{application}/requirements/{requirement}/replace', [\App\Http\Controllers\Admin\ApplicationController::class, 'replaceDocument'])->name('admin.applications.documents.replace');
        Route::get('/applications/{application}/documents/{document}/preview', [\App\Http\Controllers\Admin\ApplicationController::class, 'previewDocument'])->name('admin.applications.documents.preview');
        Route::get('/applications/{application}/documents/{document}/download', [\App\Http\Controllers\Admin\ApplicationController::class, 'downloadDocument'])->name('admin.applications.documents.download');
        Route::get('/applications/{application}/tanda-tangan/{type}',     [\App\Http\Controllers\Admin\ApplicationController::class, 'serveSignature'])->name('admin.applications.signature.serve');
        Route::get('/profile/tanda-tangan',                                [\App\Http\Controllers\Admin\ApplicationController::class, 'serveAdminDefaultSignature'])->name('admin.profile.signature');

        Route::post('/participants/{participant}/reset-password', [\App\Http\Controllers\Admin\ParticipantController::class, 'resetPassword'])->name('admin.participants.reset-password');

        // Kelola user (admin & asesor)
        Route::get('/users',              [\App\Http\Controllers\Admin\UserController::class, 'index'])->name('admin.users.index');
        Route::get('/users/create',       [\App\Http\Controllers\Admin\UserController::class, 'create'])->name('admin.users.create');
        Route::post('/users',             [\App\Http\Controllers\Admin\UserController::class, 'store'])->name('admin.users.store');
        Route::get('/users/{user}/edit',  [\App\Http\Controllers\Admin\UserController::class, 'edit'])->name('admin.users.edit');
        Route::put('/users/{user}',       [\App\Http\Controllers\Admin\UserController::class, 'update'])->name('admin.users.update');
        Route::delete('/users/{user}',    [\App\Http\Controllers\Admin\UserController::class, 'destroy'])->name('admin.users.destroy');
        Route::post('/users/{user}/tanda-tangan', [\App\Http\Controllers\Admin\UserController::class, 'saveSignature'])->name('admin.users.signature.save');
        Route::get('/users/{user}/tanda-tangan',  [\App\Http\Controllers\Admin\UserController::class, 'serveSignature'])->name('admin.users.signature.serve');
        Route::get('/users/{user}/cv/pdf',        [\App\Http\Controllers\Admin\UserController::class, 'downloadAsesorCv'])->name('admin.users.cv.pdf');

        // Laporan nilai — index/filter mengalihkan ke Hasil Penilaian; export & detail jawaban tetap di sini
        Route::get('/reports',            [\App\Http\Controllers\Admin\ReportController::class, 'index'])->name('admin.reports.index');
        Route::get('/reports/filter',     [\App\Http\Controllers\Admin\ReportController::class, 'filter'])->name('admin.reports.filter');
        Route::get('/reports/export',     [\App\Http\Controllers\Admin\ReportController::class, 'export'])->name('admin.reports.export');
        Route::get('/reports/export-pdf', [\App\Http\Controllers\Admin\ReportController::class, 'exportPdf'])->name('admin.reports.export-pdf');
        // layout=ringkas → A4 portrait; layout=lebar (default) → A0 landscape
        Route::get('/reports/export-pdf-2', [\App\Http\Controllers\Admin\ReportController::class, 'exportPdf'])->name('admin.reports.export-pdf-2');
        Route::get('/reports/{id}',       [\App\Http\Controllers\Admin\ReportController::class, 'show'])->name('admin.reports.show');
        Route::get('/reports/essays/{id}', [\App\Http\Controllers\Admin\ReportController::class, 'essayShow'])->name('admin.reports.essayShow');
        Route::get('/essay-migas/{answer_essay_id}/download', [\App\Http\Controllers\Admin\ReportController::class, 'downloadEssayMigas'])->name('admin.essay_migas.download');
        Route::get('/essay-migas/{answer_essay_id}/preview',  [\App\Http\Controllers\Admin\ReportController::class, 'previewEssayMigas'])->name('admin.essay_migas.preview');

        // Penugasan asesor — halamannya kini tab "Peserta & Asesor" di detail sesi;
        // index/show hanya mengalihkan ke sana, simpan penugasan tetap di sini.
        Route::get('/penilaian',                               [\App\Http\Controllers\Admin\PenilaianController::class, 'index'])->name('admin.penilaian.index');
        Route::get('/penilaian/{exam_session_id}',             [\App\Http\Controllers\Admin\PenilaianController::class, 'show'])->name('admin.penilaian.show');
        Route::post('/penilaian/{exam_session_id}/penugasan',  [\App\Http\Controllers\Admin\PenilaianController::class, 'saveAssignments'])->name('admin.penilaian.saveAssignments');

        // Verifikasi dokumen peserta (admin) — sama seperti portal asesor, tapi admin
        // bisa buka peserta manapun di sesi ini; TTD tetap dibubuhkan atas nama asesor
        // yang ditugaskan ke peserta (tab Peserta & Asesor), bukan admin yang login.
        Route::get('/penilaian/{exam_session_id}/dokumen',                                [\App\Http\Controllers\Admin\PenilaianDokumenController::class, 'index'])->name('admin.penilaian.dokumen.index');
        Route::get('/penilaian/{exam_session_id}/dokumen/{student_id}',                   [\App\Http\Controllers\Admin\PenilaianDokumenController::class, 'show'])->name('admin.penilaian.dokumen.show');
        Route::post('/penilaian/{exam_session_id}/dokumen/{student_id}/{doc_id}/verify',  [\App\Http\Controllers\Admin\PenilaianDokumenController::class, 'verify'])->name('admin.penilaian.dokumen.verify');
        Route::get('/penilaian/{exam_session_id}/dokumen/{student_id}/{doc_id}/download', [\App\Http\Controllers\Admin\PenilaianDokumenController::class, 'download'])->name('admin.penilaian.dokumen.download');
        Route::post('/penilaian/{exam_session_id}/dokumen/{student_id}/verifikasi-akhir', [\App\Http\Controllers\Admin\PenilaianDokumenController::class, 'finalVerify'])->name('admin.penilaian.dokumen.finalVerify');
        Route::get('/penilaian/{exam_session_id}/dokumen/{student_id}/tanda-tangan-asesor', [\App\Http\Controllers\Admin\PenilaianDokumenController::class, 'serveAssignedSignature'])->name('admin.penilaian.dokumen.signature.serve');
        Route::post('/penilaian/{exam_session_id}/dokumen-materai',                       [\App\Http\Controllers\Admin\PenilaianDokumenController::class, 'stampMateraiBulk'])->name('admin.penilaian.dokumen.materaiBulk');
        Route::post('/penilaian/{exam_session_id}/dokumen/{student_id}/materai',          [\App\Http\Controllers\Admin\PenilaianDokumenController::class, 'stampMaterai'])->name('admin.penilaian.dokumen.materai');

        // FR.TUK.06 — Checklist Verifikasi TUK Online (admin sebagai Pengawas Ujian, hanya pencatatan)
        Route::get('/penilaian/{exam_session_id}/verifikasi-tuk',                  [\App\Http\Controllers\Admin\TukVerificationController::class, 'index'])->name('admin.penilaian.tuk.index');
        Route::get('/penilaian/{exam_session_id}/verifikasi-tuk/{student_id}',     [\App\Http\Controllers\Admin\TukVerificationController::class, 'show'])->name('admin.penilaian.tuk.show');
        Route::post('/penilaian/{exam_session_id}/verifikasi-tuk/{student_id}',    [\App\Http\Controllers\Admin\TukVerificationController::class, 'store'])->name('admin.penilaian.tuk.store');
        Route::get('/penilaian/{exam_session_id}/verifikasi-tuk/{student_id}/pdf', [\App\Http\Controllers\Admin\TukVerificationController::class, 'pdf'])->name('admin.penilaian.tuk.pdf');

        // Rekap hasil & finalisasi
        Route::get('/results',                                         [\App\Http\Controllers\Admin\ResultController::class, 'index'])->name('admin.results.index');
        Route::get('/results/{examSession}',                           [\App\Http\Controllers\Admin\ResultController::class, 'show'])->name('admin.results.show');
        Route::post('/results/{examSession}/distribute-sp',             [\App\Http\Controllers\Admin\ResultController::class, 'distributeSp'])->name('admin.results.distribute-sp');
        Route::post('/results/{examSession}/distribute',               [\App\Http\Controllers\Admin\ResultController::class, 'distribute'])->name('admin.results.distribute');
        Route::post('/results/{examSession}/remidi/{student}',          [\App\Http\Controllers\Admin\ResultController::class, 'remidi'])->name('admin.results.remidi');
        Route::get('/results/{examSession}/download-sp/{student}',     [\App\Http\Controllers\Admin\ResultController::class, 'downloadSp'])->name('admin.results.download-sp');
        Route::get('/results/{examSession}/download-sk/{student}',     [\App\Http\Controllers\Admin\ResultController::class, 'downloadSk'])->name('admin.results.download-sk');
        Route::get('/results/{examSession}/download-sertifikat/{student}', [\App\Http\Controllers\Admin\ResultController::class, 'downloadSertifikat'])->name('admin.results.download-sertifikat');
        Route::get('/results/{examSession}/sk-sertifikat',             [\App\Http\Controllers\Admin\ResultController::class, 'downloadSkSertifikat'])->name('admin.results.sk-sertifikat');
        Route::get('/results/{examSession}/hasil-ujian',               [\App\Http\Controllers\Admin\ResultController::class, 'downloadHasilUjian'])->name('admin.results.hasil-ujian');
        Route::get('/results/{examSession}/fr-ak-14/{student}',       [\App\Http\Controllers\Admin\ResultController::class, 'frAk14'])->name('admin.results.fr-ak-14');
        Route::get('/results/{examSession}/tugas/{student}',           [\App\Http\Controllers\Admin\ResultController::class, 'previewTugas'])->name('admin.results.tugas.preview');
        Route::get('/results/{examSession}/tugas/{student}/file',      [\App\Http\Controllers\Admin\ResultController::class, 'fileTugas'])->name('admin.results.tugas.file');
        Route::get('/results/{examSession}/tugas/{student}/unduh',     [\App\Http\Controllers\Admin\ResultController::class, 'downloadTugas'])->name('admin.results.tugas.download');

        // Template dokumen
        Route::get('/certificate-template',                           [\App\Http\Controllers\Admin\CertificateTemplateController::class, 'show'])->name('admin.certificate-template');
        Route::get('/certificate-template/preview/{type}', [\App\Http\Controllers\Admin\CertificateTemplateController::class, 'preview'])->name('admin.certificate-template.preview');

    });
});

// ─── Portal Asesor ───────────────────────────────────────────────────────────

Route::prefix('asesor')->middleware(['auth', 'asesor'])->group(function () {

    Route::get('/dashboard', \App\Http\Controllers\Asesor\DashboardController::class)->name('asesor.dashboard');
    Route::get('/panduan', fn () => inertia('Asesor/Guide/Index'))->name('asesor.panduan');

    Route::get('/cv',      [\App\Http\Controllers\Asesor\CvController::class, 'show'])->name('asesor.cv.show');
    Route::post('/cv',     [\App\Http\Controllers\Asesor\CvController::class, 'save'])->name('asesor.cv.save');
    Route::get('/cv/pdf',  [\App\Http\Controllers\Asesor\CvController::class, 'downloadPdf'])->name('asesor.cv.pdf');
    Route::get('/cv/foto', [\App\Http\Controllers\Asesor\CvController::class, 'servePhoto'])->name('asesor.cv.photo');
    Route::get('/cv/bukti/{id}', [\App\Http\Controllers\Asesor\CvController::class, 'serveBukti'])->name('asesor.cv.bukti');

    Route::get('/penilaian/{exam_session_id}/esai',      [\App\Http\Controllers\Asesor\EssayAssessmentController::class, 'show'])->name('asesor.esai.show');
    Route::post('/penilaian/{exam_session_id}/esai',     [\App\Http\Controllers\Asesor\EssayAssessmentController::class, 'store'])->name('asesor.esai.store');
    Route::get('/penilaian/{exam_session_id}/esai/peserta/{student_id}', [\App\Http\Controllers\Asesor\EssayAssessmentController::class, 'grade'])->name('asesor.esai.grade');
    Route::get('/penilaian/{exam_session_id}/esai/berkas/{answer_essay_id}', [\App\Http\Controllers\Asesor\EssayAssessmentController::class, 'file'])->name('asesor.esai.file');

    Route::get('/penilaian/{exam_session_id}/wawancara',  [\App\Http\Controllers\Asesor\InterviewAssessmentController::class, 'show'])->name('asesor.wawancara.show');
    Route::post('/penilaian/{exam_session_id}/wawancara', [\App\Http\Controllers\Asesor\InterviewAssessmentController::class, 'store'])->name('asesor.wawancara.store');
    // Nilai Ujian Praktik/Keterampilan per bagian (skema dengan bobot praktik, mis. Lifting: Calculation & Gambar)
    Route::get('/penilaian/{exam_session_id}/praktik',  [\App\Http\Controllers\Asesor\PraktikScoreController::class, 'show'])->name('asesor.praktik.show');
    Route::post('/penilaian/{exam_session_id}/praktik', [\App\Http\Controllers\Asesor\PraktikScoreController::class, 'store'])->name('asesor.praktik.store');
    Route::get('/penilaian/{exam_session_id}/praktik/peserta/{student_id}', [\App\Http\Controllers\Asesor\PraktikScoreController::class, 'grade'])->name('asesor.praktik.grade');
    Route::get('/penilaian/{exam_session_id}/wawancara/tugas/{student_id}', [\App\Http\Controllers\Asesor\InterviewAssessmentController::class, 'previewTugas'])->name('asesor.wawancara.tugas.preview');
    Route::get('/penilaian/{exam_session_id}/wawancara/tugas/{student_id}/file', [\App\Http\Controllers\Asesor\InterviewAssessmentController::class, 'fileTugas'])->name('asesor.wawancara.tugas.file');
    Route::get('/penilaian/{exam_session_id}/wawancara/tugas/{student_id}/unduh', [\App\Http\Controllers\Asesor\InterviewAssessmentController::class, 'downloadTugas'])->name('asesor.wawancara.tugas.download');

    Route::get('/penilaian/{exam_session_id}/laporan-asesmen',  [\App\Http\Controllers\Asesor\LaporanAsesmenController::class, 'show'])->name('asesor.laporan_asesmen.show');
    Route::post('/penilaian/{exam_session_id}/laporan-asesmen', [\App\Http\Controllers\Asesor\LaporanAsesmenController::class, 'store'])->name('asesor.laporan_asesmen.store');
    Route::post('/penilaian/{exam_session_id}/laporan-asesmen/rekomendasi', [\App\Http\Controllers\Asesor\LaporanAsesmenController::class, 'storeRekomendasi'])->name('asesor.laporan_asesmen.rekomendasi');

    Route::post('/tanda-tangan', [\App\Http\Controllers\Asesor\LaporanAsesmenController::class, 'saveSignature'])->name('asesor.tanda_tangan.save');
    Route::get('/tanda-tangan',  [\App\Http\Controllers\Asesor\LaporanAsesmenController::class, 'serveSignature'])->name('asesor.tanda_tangan.serve');

    Route::get('/penilaian/{exam_session_id}/rekap', [\App\Http\Controllers\Asesor\RekapNilaiController::class, 'show'])->name('asesor.rekap.show');

    Route::get('/penilaian/{exam_session_id}/ttd-ak01',               [\App\Http\Controllers\Asesor\TtdAk01Controller::class, 'show'])->name('asesor.ttd_ak01.show');
    Route::post('/penilaian/{exam_session_id}/ttd-ak01/{student_id}', [\App\Http\Controllers\Asesor\TtdAk01Controller::class, 'sign'])->name('asesor.ttd_ak01.sign');
    Route::get('/penilaian/{exam_session_id}/ttd-ak01/{student_id}/preview', [\App\Http\Controllers\Asesor\TtdAk01Controller::class, 'preview'])->name('asesor.ttd_ak01.preview');

});

// FR.AK.05 diunduh oleh asesor pemilik laporan, admin, Manager Sertifikasi, atau PK sesi — dicek di controller.
Route::get('/dokumen/laporan-asesmen/{exam_session_id}/{asesor_user_id}/download', [\App\Http\Controllers\Asesor\LaporanAsesmenController::class, 'download'])
    ->middleware(['auth'])
    ->name('laporan_asesmen.download');

// ─── Portal Pengambil Keputusan ────────────────────────────────────────────────

Route::prefix('manager')->middleware(['auth', 'manager'])->group(function () {

    Route::get('/dashboard', \App\Http\Controllers\Manager\DashboardController::class)->name('manager.dashboard');
    Route::get('/panduan', fn () => inertia('Manager/Guide/Index'))->name('manager.panduan');

    Route::get('/tanda-tangan',        [\App\Http\Controllers\Manager\SignatureController::class, 'show'])->name('manager.signature.show');
    Route::post('/tanda-tangan',       [\App\Http\Controllers\Manager\SignatureController::class, 'save'])->name('manager.signature.save');
    Route::get('/tanda-tangan/gambar', [\App\Http\Controllers\Manager\SignatureController::class, 'serve'])->name('manager.signature.serve');

    // Per sesi: hanya PK yang ditunjuk admin di sesi itu (pk_session). Finalisasi sudah
    // pindah ke portal Manager Sertifikasi.
    Route::middleware('pk_session')->group(function () {
        Route::get('/sertifikasi/{examSession}',          [\App\Http\Controllers\Manager\SertifikasiController::class, 'show'])->name('manager.sertifikasi.show');
        Route::post('/sertifikasi/{examSession}/verifikasi/{studentId}', [\App\Http\Controllers\Manager\SertifikasiController::class, 'toggleVerify'])->name('manager.sertifikasi.toggle_verify');
        Route::get('/sertifikasi/{examSession}/keputusan', [\App\Http\Controllers\Manager\SertifikasiController::class, 'downloadKeputusan'])->name('manager.sertifikasi.keputusan');
        Route::get('/sertifikasi/{examSession}/keputusan/preview', [\App\Http\Controllers\Manager\SertifikasiController::class, 'previewKeputusan'])->name('manager.sertifikasi.keputusan.preview');

        Route::get('/dokumen/{examSessionId}/{studentId}',              [\App\Http\Controllers\Manager\DokumenController::class, 'show'])->name('manager.dokumen.show');
        Route::get('/dokumen/{examSessionId}/{studentId}/data',         [\App\Http\Controllers\Manager\DokumenController::class, 'data'])->name('manager.dokumen.data');
        Route::get('/dokumen/{examSessionId}/{studentId}/{docId}/download', [\App\Http\Controllers\Manager\DokumenController::class, 'download'])->name('manager.dokumen.download');

        // Generate FR.APL.01 / FR.APL.03 — controller sama persis dengan Admin, supaya
        // dokumennya identik; hanya middleware aksesnya yang beda (manager, bukan admin).
        Route::get('/applications/{application}/fr-apl-01', [\App\Http\Controllers\Admin\ApplicationController::class, 'downloadFrApl01'])->name('manager.applications.frApl01');
        Route::get('/applications/{application}/fr-apl-03', [\App\Http\Controllers\Admin\ApplicationController::class, 'downloadFrApl03'])->name('manager.applications.frApl03');
        Route::get('/applications/{application}/fr-ak-01', [\App\Http\Controllers\Admin\ApplicationController::class, 'downloadFrAk01'])->name('manager.applications.frAk01');
    });

});

// ─── Portal Manager Sertifikasi ────────────────────────────────────────────────
// Halaman Tinjau Sertifikasi yang sama dengan Pengambil Keputusan (semua sesi), Verifikasi
// tahap 2 + Finalisasi. Alamat di bawah prefix ini sengaja sejajar dengan /manager/... supaya
// halaman bersama (Components/Sertifikasi/TinjauSertifikasi.vue) cukup mengganti prefix.

Route::prefix('manager-sertifikasi')->middleware(['auth', 'cert_manager'])->group(function () {

    Route::get('/dashboard', \App\Http\Controllers\CertificationManager\DashboardController::class)->name('cert_manager.dashboard');
    Route::get('/panduan', fn () => inertia('CertificationManager/Guide/Index'))->name('cert_manager.panduan');

    Route::get('/sertifikasi/{examSession}',           [\App\Http\Controllers\CertificationManager\SertifikasiController::class, 'show'])->name('cert_manager.sertifikasi.show');
    Route::post('/sertifikasi/{examSession}/finalize',  [\App\Http\Controllers\CertificationManager\SertifikasiController::class, 'finalize'])->name('cert_manager.sertifikasi.finalize');
    Route::post('/sertifikasi/{examSession}/verifikasi/{studentId}', [\App\Http\Controllers\CertificationManager\SertifikasiController::class, 'toggleVerify'])->name('cert_manager.sertifikasi.toggle_verify');
    Route::get('/sertifikasi/{examSession}/keputusan',  [\App\Http\Controllers\CertificationManager\SertifikasiController::class, 'downloadKeputusan'])->name('cert_manager.sertifikasi.keputusan');
    Route::get('/sertifikasi/{examSession}/keputusan/preview', [\App\Http\Controllers\CertificationManager\SertifikasiController::class, 'previewKeputusan'])->name('cert_manager.sertifikasi.keputusan.preview');

    // Lihat dokumen peserta (baca saja) & generate FR.APL.01 / FR.APL.03 / FR.AK.01 — controller sama dengan portal PK.
    Route::get('/dokumen/{examSessionId}/{studentId}/data',         [\App\Http\Controllers\Manager\DokumenController::class, 'data'])->name('cert_manager.dokumen.data');
    Route::get('/dokumen/{examSessionId}/{studentId}/{docId}/download', [\App\Http\Controllers\Manager\DokumenController::class, 'download'])->name('cert_manager.dokumen.download');
    Route::get('/applications/{application}/fr-apl-01', [\App\Http\Controllers\Admin\ApplicationController::class, 'downloadFrApl01'])->name('cert_manager.applications.frApl01');
    Route::get('/applications/{application}/fr-apl-03', [\App\Http\Controllers\Admin\ApplicationController::class, 'downloadFrApl03'])->name('cert_manager.applications.frApl03');
    Route::get('/applications/{application}/fr-ak-01', [\App\Http\Controllers\Admin\ApplicationController::class, 'downloadFrAk01'])->name('cert_manager.applications.frAk01');

});

// ─── Portal Siswa (ujian) ────────────────────────────────────────────────────

Route::get('/', function () {
    if (auth()->guard('student')->check()) {
        return redirect()->route('student.dashboard');
    }
    // Staf (admin / asesor / manager) yang masih login langsung ke dashboard-nya. Peserta portal
    // sertifikasi sengaja tidak dialihkan: mereka memakai halaman ini untuk login ujian.
    if ($dashboard = \App\Http\Responses\LoginResponse::dashboardUrl(auth()->guard('web')->user())) {
        return redirect($dashboard);
    }
    return \Inertia\Inertia::render('Student/Login/Index');
});

Route::post('/students/login', \App\Http\Controllers\Student\LoginController::class)->name('student.login');

Route::prefix('student')->middleware('student')->group(function () {

    Route::get('/dashboard', App\Http\Controllers\Student\DashboardController::class)->name('student.dashboard');

    // Indikator koneksi + menjaga sesi login tetap hidup selama halaman ujian terbuka (mis. peserta lama bekerja di
    // berkas praktik tanpa menyentuh halaman → sesi SESSION_LIFETIME habis). Ringan: tanpa query database.
    Route::get('/ping', fn () => response()->json(['ok' => true])->header('Cache-Control', 'no-store'))->name('student.ping');

    Route::get('/tugas/{exam_session_id}', [\App\Http\Controllers\Student\StudentTaskController::class, 'show'])->name('student.tugas.show');
    // Ujian Praktik/Keterampilan: URL senada exam-confirmation (sesi berujian praktik di /tugas/{sesi} dialihkan ke sini)
    Route::get('/praktik-confirmation/{exam_session_id}', [\App\Http\Controllers\Student\StudentTaskController::class, 'show'])->name('student.praktik.confirmation');
    Route::get('/tugas/{exam_session_id}/template', [\App\Http\Controllers\Student\StudentTaskController::class, 'template'])->name('student.tugas.template');
    Route::get('/tugas/{exam_session_id}/hasil',    [\App\Http\Controllers\Student\StudentTaskController::class, 'previewUpload'])->name('student.tugas.preview');
    Route::post('/tugas/{exam_session_id}/mulai',   [\App\Http\Controllers\Student\StudentTaskController::class, 'start'])->name('student.tugas.start');
    Route::post('/tugas',                  [\App\Http\Controllers\Student\StudentTaskController::class, 'store'])->name('student.tugas.store');

    // Pilihan ganda
    Route::get('/exam-confirmation/{id}',        [\App\Http\Controllers\Student\ExamController::class, 'confirmation'])->name('student.exams.confirmation');
    Route::get('/exam-start/{id}',               [\App\Http\Controllers\Student\ExamController::class, 'startExam'])->name('student.exams.startExam');
    Route::get('/exam/{id}/{page}',              [\App\Http\Controllers\Student\ExamController::class, 'show'])->name('student.exams.show');
    Route::put('/exam-duration/update/{grade_id}', [\App\Http\Controllers\Student\ExamController::class, 'updateDuration'])->name('student.exams.update_duration');
    Route::post('/exam-answer',                  [\App\Http\Controllers\Student\ExamController::class, 'answerQuestion'])->name('student.exams.answerQuestion');
    Route::post('/exam-ragu',                    [\App\Http\Controllers\Student\ExamController::class, 'toggleRagu'])->name('student.exams.ragu');
    Route::post('/exam-end',                     [\App\Http\Controllers\Student\ExamController::class, 'endExam'])->name('student.exams.endExam');
    Route::get('/exam-result/{exam_group_id}',   [\App\Http\Controllers\Student\ExamController::class, 'resultExam'])->name('student.exams.resultExam');

    // Essay
    Route::get('/essay-confirmation/{id}',         [\App\Http\Controllers\Student\EssayController::class, 'confirmation'])->name('student.essays.confirmation');
    Route::get('/essay-start/{id}',                [\App\Http\Controllers\Student\EssayController::class, 'startEssay'])->name('student.essays.startEssay');
    Route::get('/essay/{id}/{page}',               [\App\Http\Controllers\Student\EssayController::class, 'show'])->name('student.essays.show');
    Route::put('/essay-duration/update/{grade_id}', [\App\Http\Controllers\Student\EssayController::class, 'updateDuration'])->name('student.essays.update_duration');
    Route::post('/essay-answer',                   [\App\Http\Controllers\Student\EssayController::class, 'answerQuestion'])->name('student.essays.answerQuestion');
    Route::post('/essay-ragu',                     [\App\Http\Controllers\Student\EssayController::class, 'toggleRagu'])->name('student.essays.ragu');
    Route::post('/essay-end',                      [\App\Http\Controllers\Student\EssayController::class, 'endEssay'])->name('student.essays.endEssay');
    Route::get('/essay-result/{essay_group_id}',   [\App\Http\Controllers\Student\EssayController::class, 'resultEssay'])->name('student.essays.resultEssay');

    // Essay Migas
    Route::get('/essay-migas-confirmation/{id}',           [\App\Http\Controllers\Student\EssayMigasController::class, 'confirmation'])->name('student.essaysmigas.confirmation');
    Route::get('/essay-migas-start/{id}',                  [\App\Http\Controllers\Student\EssayMigasController::class, 'startEssay'])->name('student.essaysmigas.startEssay');
    Route::get('/essay-migas/{id}/{page}',                 [\App\Http\Controllers\Student\EssayMigasController::class, 'show'])->name('student.essaysmigas.show');
    Route::put('/essay-migas-duration/update/{grade_id}',  [\App\Http\Controllers\Student\EssayMigasController::class, 'updateDuration'])->name('student.essaysmigas.update_duration');
    Route::get('/essay-migas/upload/{exam_id}/{exam_session_id}', [\App\Http\Controllers\Student\EssayMigasController::class, 'showUploadPage'])->name('student.essaysmigas.uploadPage');
    Route::post('/essay-migas-answer',                     [\App\Http\Controllers\Student\EssayMigasController::class, 'answerQuestion'])->name('student.essaysmigas.answerQuestion');
    Route::post('/essay-migas-answer-text',                [\App\Http\Controllers\Student\EssayMigasController::class, 'storeTextAnswer'])->name('student.essay-migas-answer-text');
    Route::get('/essay-migas-download/{exam_id}/{exam_session_id}', [\App\Http\Controllers\Student\EssayMigasController::class, 'download'])->name('student.essaysmigas.download');
    Route::post('/essay-migas-end',                        [\App\Http\Controllers\Student\EssayMigasController::class, 'endEssay'])->name('student.essaysmigas.endEssay');
    Route::get('/essay-migas-result/{essay_group_id}',     [\App\Http\Controllers\Student\EssayMigasController::class, 'resultEssay'])->name('student.essaysmigas.resultEssay');

});

// ─── Panduan staf (publik — bisa dibaca dari halaman /login sebelum masuk) ────
// Komponennya sama dengan yang ada di dalam portal; layout-nya otomatis polos
// saat belum login (lihat resources/js/Layouts/guideLayout.js).
Route::get('/panduan/admin',               fn () => inertia('Admin/Guide/Index'))->name('panduan.admin');
Route::get('/panduan/asesor',              fn () => inertia('Asesor/Guide/Index'))->name('panduan.asesor');
Route::get('/panduan/pengambil-keputusan', fn () => inertia('Manager/Guide/Index'))->name('panduan.manager');
Route::get('/panduan/manager-sertifikasi', fn () => inertia('CertificationManager/Guide/Index'))->name('panduan.cert_manager');

// ─── Portal Peserta Sertifikasi ──────────────────────────────────────────────

// Panduan pendaftaran (publik — bisa dibaca sebelum membuat akun)
Route::get('/peserta/panduan', fn () => inertia('Peserta/Guide/Index'))->name('peserta.panduan');

Route::get('/peserta/register',  [App\Http\Controllers\Peserta\AuthController::class, 'showRegister'])->name('peserta.register');
Route::post('/peserta/register', [App\Http\Controllers\Peserta\AuthController::class, 'register'])->middleware('throttle:5,5');
Route::get('/peserta/login',     [App\Http\Controllers\Peserta\AuthController::class, 'showLogin'])->name('peserta.login');
Route::post('/peserta/login',    [App\Http\Controllers\Peserta\AuthController::class, 'login'])->name('peserta.login.post')->middleware('throttle:5,1');
Route::post('/peserta/logout',   [App\Http\Controllers\Peserta\AuthController::class, 'logout'])->name('peserta.logout');

Route::get('/peserta/lupa-password',       [App\Http\Controllers\Peserta\PasswordResetController::class, 'showForgot'])->name('peserta.password.request');
Route::post('/peserta/lupa-password',      [App\Http\Controllers\Peserta\PasswordResetController::class, 'sendResetLink'])->name('peserta.password.email')->middleware('throttle:3,5');
Route::get('/peserta/reset-password/{token}', [App\Http\Controllers\Peserta\PasswordResetController::class, 'showReset'])->name('peserta.password.reset');
Route::post('/peserta/reset-password',     [App\Http\Controllers\Peserta\PasswordResetController::class, 'resetPassword'])->name('peserta.password.update');

Route::prefix('peserta')->middleware('participant')->group(function () {

    Route::get('/dashboard', App\Http\Controllers\Peserta\DashboardController::class)->name('peserta.dashboard');

    Route::get('/skema',  [App\Http\Controllers\Peserta\ApplicationController::class, 'chooseSkema'])->name('peserta.skema.choose');
    Route::post('/skema', [App\Http\Controllers\Peserta\ApplicationController::class, 'storeSkema'])->name('peserta.skema.store');

    Route::get('/aplikasi/{application}/form',               [App\Http\Controllers\Peserta\ApplicationController::class, 'showForm'])->name('peserta.application.form');
    Route::put('/aplikasi/{application}/form',               [App\Http\Controllers\Peserta\ApplicationController::class, 'saveForm'])->name('peserta.application.saveForm');
    Route::post('/aplikasi/{application}/form/tanda-tangan', [App\Http\Controllers\Peserta\ApplicationController::class, 'saveFormSignature'])->name('peserta.application.form.signature');

    Route::get('/aplikasi/{application}/pakta',  [App\Http\Controllers\Peserta\ApplicationController::class, 'showPakta'])->name('peserta.application.pakta');
    Route::post('/aplikasi/{application}/pakta', [App\Http\Controllers\Peserta\ApplicationController::class, 'savePakta'])->name('peserta.application.pakta.save');

    Route::get('/aplikasi/{application}/materai',       [App\Http\Controllers\Peserta\MateraiController::class, 'show'])->name('peserta.application.materai');
    Route::post('/aplikasi/{application}/materai/retry', [App\Http\Controllers\Peserta\MateraiController::class, 'retry'])->name('peserta.application.materai.retry');

    Route::get('/aplikasi/{application}/dokumen',                         [App\Http\Controllers\Peserta\DocumentController::class, 'index'])->name('peserta.application.documents');
    Route::post('/aplikasi/{application}/dokumen',                        [App\Http\Controllers\Peserta\DocumentController::class, 'upload'])->name('peserta.application.documents.upload');
    Route::get('/aplikasi/{application}/dokumen/{document}/download',     [App\Http\Controllers\Peserta\DocumentController::class, 'download'])->name('peserta.application.documents.download');
    Route::delete('/aplikasi/{application}/dokumen/{document}',           [App\Http\Controllers\Peserta\DocumentController::class, 'destroy'])->name('peserta.application.documents.destroy');

    Route::get('/aplikasi/{application}/tanda-tangan/{type}', [App\Http\Controllers\Peserta\ApplicationController::class, 'serveSignature'])->name('peserta.application.signature.serve');
    Route::post('/aplikasi/{application}/revisi',             [App\Http\Controllers\Peserta\ApplicationController::class, 'revisi'])->name('peserta.application.revisi');
    Route::post('/aplikasi/{application}/submit',             [App\Http\Controllers\Peserta\ApplicationController::class, 'submit'])->name('peserta.application.submit');
    Route::post('/aplikasi/{application}/tugas',              [App\Http\Controllers\Peserta\TaskController::class, 'store'])->name('peserta.application.tugas.store');
    Route::get('/aplikasi/{application}/tugas/template',      [App\Http\Controllers\Peserta\TaskController::class, 'template'])->name('peserta.application.tugas.template');

    Route::get('/hasil/{sessionId}/{studentId}/sp',         [App\Http\Controllers\Peserta\ResultController::class, 'downloadSp'])->name('peserta.hasil.sp');
    Route::get('/hasil/{sessionId}/{studentId}/sk',         [App\Http\Controllers\Peserta\ResultController::class, 'downloadSk'])->name('peserta.hasil.sk');
    Route::get('/hasil/{sessionId}/{studentId}/sertifikat', [App\Http\Controllers\Peserta\ResultController::class, 'downloadSertifikat'])->name('peserta.hasil.sertifikat');
    Route::post('/remidi/{sessionId}',                      [App\Http\Controllers\Peserta\ResultController::class, 'startRemidi'])->name('peserta.remidi.start');

    Route::get('/hasil/{sessionId}/{studentId}/fr-ak-14',              [App\Http\Controllers\Peserta\FrAk14Controller::class, 'show'])->name('peserta.hasil.frak14');
    Route::post('/hasil/{sessionId}/{studentId}/fr-ak-14',             [App\Http\Controllers\Peserta\FrAk14Controller::class, 'sign'])->name('peserta.hasil.frak14.sign');
    Route::get('/hasil/{sessionId}/{studentId}/fr-ak-14/tanda-tangan', [App\Http\Controllers\Peserta\FrAk14Controller::class, 'serveSignature'])->name('peserta.hasil.frak14.signature');
    Route::post('/hasil/{sessionId}/{studentId}/fr-ak-14/retry',       [App\Http\Controllers\Peserta\FrAk14Controller::class, 'retry'])->name('peserta.hasil.frak14.retry');

});
