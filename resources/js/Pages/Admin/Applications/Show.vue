<template>
    <Head>
        <title>Detail Permohonan - {{ application.participant?.name }}</title>
    </Head>

    <div class="container-fluid mb-5 mt-5">
    <BackBar :href="backUrl">
        <span class="small text-muted">Detail Permohonan · Kode: <strong class="text-gray-800">{{ application.code }}</strong></span>
        <span :class="statusBadge(application.status)" class="badge fs-6">{{ statusLabel(application.status) }}</span>
    </BackBar>

    <div v-if="$page.props.session.success" class="alert alert-success border-0 shadow mb-3">
        {{ $page.props.session.success }}
    </div>
    <div v-if="$page.props.session.error" class="alert alert-danger border-0 shadow mb-3">
        {{ $page.props.session.error }}
    </div>

    <div class="row">
        <!-- Kolom kiri: data peserta & sertifikasi -->
        <div class="col-md-12">

            <!-- Info sertifikasi -->
            <div class="card border-0 shadow mb-4">
                <div class="card-header bg-white border-bottom fw-bolder py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <span>Data Sertifikasi</span>
                    <div class="d-flex gap-1">
                        <a :href="`/admin/applications/${application.id}/fr-apl-01`" class="btn btn-sm btn-info" target="_blank">
                            <i class="fa fa-file-pdf me-1"></i>FR.APL.01
                        </a>
                        <a :href="`/admin/applications/${application.id}/fr-ak-01`" class="btn btn-sm btn-info" target="_blank">
                            <i class="fa fa-file-pdf me-1"></i>FR.AK.01
                        </a>
                        <button v-if="other_sessions?.length" class="btn btn-sm btn-warning" @click="openChangeBatchModal">
                            <i class="fa fa-exchange-alt me-1"></i>Ganti Batch
                        </button>
                    </div>
                </div>
                <div class="card-body">
                    <table class="table table-sm mb-0 detail-table" style="table-layout:fixed;width:100%">
                        <colgroup><col style="width:200px"><col></colgroup>
                        <tr><td class="text-muted">Skema</td><td class="text-break">{{ application.classroom?.title }}</td></tr>
                        <tr><td class="text-muted">Sesi Ujian</td><td class="text-break">{{ application.exam_session?.title }}</td></tr>
                        <tr><td class="text-muted">Konteks Asesmen</td><td class="text-break">{{ application.konteks_asesmen }}</td></tr>
                        <tr><td class="text-muted">Tempat Ujian</td><td class="text-break">{{ application.tempat_ujian }}</td></tr>
                        <tr><td class="text-muted">Kode Batch</td><td class="text-break">{{ application.kode_batch }}</td></tr>
                        <tr><td class="text-muted">Tujuan Asesmen</td><td class="text-break">{{ application.tujuan_asesmen }}</td></tr>
                    </table>
                </div>
            </div>

            <!-- Data pribadi (dari snapshot atau participant) -->
            <div class="card border-0 shadow mb-4">
                <div class="card-header bg-white border-bottom fw-bolder py-3 d-flex justify-content-between align-items-center">
                    <span>Data Pribadi (FR.APL.01 Bag. 1a)</span>
                    <button v-if="application.participant" class="btn btn-sm btn-warning" @click="openResetPasswordModal">
                        <i class="fa fa-key me-1"></i>Ganti Password Peserta
                    </button>
                </div>
                <div class="card-body">
                    <table class="table table-sm mb-0 detail-table" style="table-layout:fixed;width:100%">
                        <colgroup><col style="width:200px"><col></colgroup>
                        <tr v-for="(val, key) in pribadi" :key="key">
                            <td class="text-muted">{{ fieldLabel(key) }}</td>
                            <td class="text-break">
                                <a v-if="key === 'hp' && waLink(val)" :href="waLink(val)" target="_blank" rel="noopener"
                                   class="text-success" title="Chat WhatsApp">
                                    <i class="fab fa-whatsapp me-1"></i>{{ val }}
                                </a>
                                <template v-else>{{ fieldValue(key, val) }}</template>
                            </td>
                        </tr>
                    </table>
                </div>
            </div>

            <!-- Data pekerjaan -->
            <div class="card border-0 shadow mb-4">
                <div class="card-header bg-white border-bottom fw-bolder py-3">Data Pekerjaan (FR.APL.01 Bag. 1b)</div>
                <div class="card-body">
                    <table class="table table-sm mb-0 detail-table" style="table-layout:fixed;width:100%">
                        <colgroup><col style="width:200px"><col></colgroup>
                        <tr v-for="(val, key) in pekerjaan" :key="key">
                            <td class="text-muted">{{ fieldLabel(key) }}</td>
                            <td class="text-break">{{ fieldValue(key, val) }}</td>
                        </tr>
                    </table>
                </div>
            </div>

            <!-- Tanda Tangan -->
            <div class="card border-0 shadow mb-4" v-if="application.signature_path">
                <div class="card-header bg-white border-bottom fw-bolder py-3">Tanda Tangan Pemohon</div>
                <div class="card-body">
                    <a :href="`/admin/applications/${application.id}/tanda-tangan/pakta`" target="_blank">
                        <img :src="`/admin/applications/${application.id}/tanda-tangan/pakta`" alt="TTD"
                            style="max-height:120px; max-width:320px; border:1px solid #ddd; background:#fff; padding:6px">
                    </a>
                </div>
            </div>

            <!-- Dokumen -->
            <div class="card border-0 shadow mb-4">
                <div class="card-header bg-white border-bottom fw-bolder py-3">Bukti Kelengkapan (Bag. 3)</div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="thead-dark">
                                <tr>
                                    <th style="min-width:180px">Dokumen</th>
                                    <th style="width:120px">Status</th>
                                    <th style="width:80px">File</th>
                                    <th style="width:260px">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="req in application.classroom?.document_requirements" :key="req.id">
                                    <td class="align-middle">
                                        <div class="fw-bolder small">{{ req.label }} <span v-if="req.is_required" class="text-danger">*</span></div>
                                        <div v-if="getDoc(req.id)?.reviewer_notes" class="text-danger small">{{ getDoc(req.id).reviewer_notes }}</div>
                                    </td>
                                    <td class="align-middle">
                                        <span v-if="!getDoc(req.id)" class="badge bg-secondary">Belum Upload</span>
                                        <span v-else :class="docBadge(getDoc(req.id).status)" class="badge">{{ docLabel(getDoc(req.id).status) }}</span>
                                    </td>
                                    <td class="align-middle">
                                        <a v-if="getDoc(req.id)" :href="`/admin/applications/${application.id}/documents/${getDoc(req.id).id}/preview`"
                                            target="_blank" rel="noopener" class="btn btn-sm btn-gray-100 border" title="Pratinjau dokumen">
                                            <i class="fa fa-eye"></i>
                                        </a>
                                    </td>
                                    <td class="align-middle">
                                        <div class="d-flex gap-1 flex-wrap">
                                            <template v-if="getDoc(req.id) && application.status === 'submitted'">
                                                <button class="btn btn-sm btn-success"
                                                    @click="verifyDoc(getDoc(req.id).id, 'verified', '')">
                                                    <i class="fa fa-check me-1"></i>Terima
                                                </button>
                                                <button class="btn btn-sm btn-danger"
                                                    @click="openRejectDoc(getDoc(req.id).id)">
                                                    <i class="fa fa-times me-1"></i>Tolak
                                                </button>
                                            </template>
                                            <!-- Admin mengganti/mengunggah file atas nama peserta (mis. file peserta keliru) -->
                                            <label v-if="can_replace_documents" class="btn btn-sm btn-gray-100 border mb-0" :class="{ disabled: replacingReq === req.id }"
                                                :title="getDoc(req.id) ? 'Ganti file peserta dengan file dari admin' : 'Unggah file atas nama peserta'">
                                                <template v-if="replacingReq === req.id">
                                                    <span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>Mengunggah...
                                                </template>
                                                <template v-else>
                                                    <i class="fa fa-upload me-1"></i>{{ getDoc(req.id) ? 'Ganti' : 'Unggah' }}
                                                </template>
                                                <input type="file" class="d-none" accept=".pdf,.jpg,.jpeg,.png"
                                                    :disabled="replacingReq !== null" @change="replaceDoc($event, req)">
                                            </label>
                                        </div>
                                        <div v-if="replaceError[req.id]" class="text-danger small mt-1">{{ replaceError[req.id] }}</div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Aksi TTD & persetujuan — dipindah ke bawah -->
    <div class="row">
        <!-- Kolom aksi -->
        <div class="col-lg-8">

            <!-- Penilaian Awal Kelayakan (FR.APL.03) — selalu bisa diakses, tidak terikat status -->
            <div class="card border-0 shadow mb-4">
                <div class="card-header bg-white border-bottom fw-bolder py-3 d-flex justify-content-between align-items-center">
                    <span>Penilaian Awal Kelayakan (FR.APL.03)</span>
                    <button v-if="application.initial_assessment && !showAssessmentForm"
                        type="button" class="btn btn-sm btn-gray-100 border" @click="openAssessmentForm">
                        <i class="fa fa-pen me-1"></i>Ubah Penilaian
                    </button>
                </div>
                <div class="card-body">

                    <!-- Ringkasan (sudah dinilai, tidak sedang diedit) -->
                    <div v-if="application.initial_assessment && !showAssessmentForm">
                        <div class="mb-2">
                            <span class="badge fs-6 text-wrap text-start" :class="application.initial_assessment.is_eligible ? 'bg-success' : 'bg-danger'">
                                {{ application.initial_assessment.result_sentence }}
                            </span>
                        </div>
                        <div class="small text-muted mb-2">
                            FR.APL.03 {{ application.initial_assessment.revision }} ·
                            Dinilai oleh {{ application.initial_assessment.assessor?.name ?? '—' }}
                            pada {{ formatDate(application.initial_assessment.assessed_at) }}
                        </div>
                        <div v-if="isOldRevision" class="small text-muted mb-2">
                            <i class="fa fa-info-circle me-1"></i>Dinilai dengan revisi lama; nilai &amp; PDF-nya tetap
                            {{ application.initial_assessment.revision }}. Klik <strong>Ubah Penilaian</strong> untuk menilai ulang
                            dengan {{ initial_assessment_rubric.revision }}.
                        </div>
                        <a :href="`/admin/applications/${application.id}/fr-apl-03`" class="btn btn-sm btn-info" target="_blank">
                            <i class="fa fa-file-pdf me-1"></i>Download FR.APL.03 (PDF)
                        </a>
                    </div>

                    <!-- Form penilaian -->
                    <form v-else-if="initial_assessment_rubric" @submit.prevent="submitAssessment">
                        <div class="small text-muted mb-3">FR.APL.03 {{ initial_assessment_rubric.revision }}</div>
                        <div v-if="isOldRevision" class="alert alert-warning border-0 py-2 small mb-3">
                            <i class="fa fa-exclamation-triangle me-1"></i>
                            Penilaian tersimpan memakai FR.APL.03 {{ application.initial_assessment.revision }}. Menyimpan form ini
                            menilai ulang dengan {{ initial_assessment_rubric.revision }} (kriteria &amp; ambang batas baru) — isi semua kriteria lagi.
                        </div>

                        <div v-for="criterion in initial_assessment_rubric.criteria" :key="criterion.key" class="mb-3 pb-3 border-bottom">
                            <label class="fw-bolder small d-block" :class="criterion.hint ? 'mb-0' : 'mb-2'">{{ criterion.label }}</label>
                            <div v-if="criterion.hint" class="small text-muted mb-2">{{ criterion.hint }}</div>

                            <div v-for="opt in criterion.options" :key="opt.key" class="form-check">
                                <input v-if="criterion.type === 'single'" class="form-check-input" type="radio" :name="criterion.key"
                                    :id="`${criterion.key}_${opt.key}`" :value="opt.key"
                                    v-model="assessmentAnswers[criterion.key]">
                                <input v-else class="form-check-input" type="checkbox"
                                    :id="`${criterion.key}_${opt.key}`" :value="opt.key"
                                    v-model="assessmentAnswers[criterion.key]">
                                <label class="form-check-label small" :for="`${criterion.key}_${opt.key}`">
                                    {{ opt.label }} <span v-if="opt.score !== null" class="text-muted">({{ opt.score }} poin)</span>
                                </label>
                                <input v-if="opt.sebutkan && isSelected(criterion, opt)" type="text" maxlength="255"
                                    class="form-control form-control-sm mt-1" placeholder="Sebutkan..."
                                    v-model="assessmentSebutkan[criterion.key]">
                            </div>
                        </div>

                        <div class="mb-3">
                            <span class="badge fs-6 text-wrap text-start" :class="computedTotalScore >= initial_assessment_rubric.threshold ? 'bg-success' : 'bg-danger'">
                                {{ resultSentence(computedTotalScore, initial_assessment_rubric.threshold, initial_assessment_rubric.outcome) }}
                            </span>
                        </div>

                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-gray-800" :disabled="assessmentSaving">
                                <i class="fa fa-save me-1"></i>{{ assessmentSaving ? 'Menyimpan...' : 'Simpan Penilaian' }}
                            </button>
                            <button v-if="application.initial_assessment" type="button" class="btn btn-gray-100 border"
                                @click="showAssessmentForm = false">
                                Batal
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Status & aksi -->
            <div class="card border-0 shadow mb-4">
                <div class="card-header bg-white border-bottom fw-bolder py-3">Aksi</div>
                <div class="card-body">

                    <!-- Akun ujian (jika sudah approved) -->
                    <div v-if="application.student" class="alert alert-success p-3 mb-3">
                        <div class="fw-bold small mb-1">Akun Ujian</div>
                        <div class="fs-5 fw-bold">{{ application.student.no_participant }}</div>
                        <small class="text-muted">Gunakan kode ini untuk login ujian di halaman utama.</small>
                    </div>

                    <!-- Approve: TTD admin -->
                    <div v-if="application.status === 'submitted'" class="mb-3">

                        <div v-if="!canApprove" class="alert alert-warning border-0 py-2 small mb-3">
                            <i class="fa fa-exclamation-triangle me-1"></i>
                            <span v-if="!application.initial_assessment">
                                Isi <strong>Penilaian Awal Kelayakan (FR.APL.03)</strong> di atas dulu sebelum bisa menyetujui permohonan ini.
                            </span>
                            <span v-else>
                                Pemohon belum memenuhi ambang batas nilai penilaian awal (FR.APL.03) sehingga belum bisa disetujui.
                            </span>
                        </div>

                        <template v-if="canApprove">
                            <!-- Nama penandatangan -->
                            <div class="mb-2">
                                <label class="fw-bolder small">Nama Penandatangan <span class="text-danger">*</span></label>
                                <input type="text" class="form-control form-control-sm mt-1" v-model="adminSignName"
                                    placeholder="contoh: Dr. Agung Yulianto, M.Si.">
                            </div>

                            <!-- TTD tersimpan -->
                            <div v-if="auth_admin?.signature_path" class="mb-2">
                                <label class="fw-bolder small">Tanda Tangan Admin</label>
                                <div class="p-2 border rounded bg-white mt-1 d-flex align-items-center gap-3">
                                    <img src="/admin/profile/tanda-tangan" alt="TTD Tersimpan"
                                        style="max-height:60px; max-width:160px; object-fit:contain">
                                    <div class="flex-fill">
                                        <span class="badge bg-success small">
                                            <i class="fa fa-check me-1"></i>TTD Tersimpan
                                        </span>
                                        <div class="small text-muted mt-1">Akan digunakan otomatis.</div>
                                    </div>
                                    <button type="button" class="btn btn-sm btn-outline-secondary"
                                        @click="useSavedSig = false">
                                        <i class="fa fa-pen me-1"></i>Ganti
                                    </button>
                                </div>
                            </div>

                            <!-- Form TTD baru (muncul jika belum ada TTD / klik Ganti) -->
                            <div v-if="!auth_admin?.signature_path || !useSavedSig" class="mb-2">
                                <label class="fw-bolder small">
                                    {{ auth_admin?.signature_path ? 'TTD Baru (akan mengganti yang tersimpan)' : 'Tanda Tangan Admin' }}
                                    <span class="text-danger">*</span>
                                </label>
                                <div class="d-flex gap-1 mt-1 mb-2">
                                    <button type="button" class="btn btn-sm flex-fill"
                                        :class="adminSigMode === 'draw' ? 'btn-gray-800' : 'btn-gray-100 border'"
                                        @click="switchAdminSigMode('draw')">
                                        <i class="fa fa-pen me-1"></i>Gambar
                                    </button>
                                    <button type="button" class="btn btn-sm flex-fill"
                                        :class="adminSigMode === 'upload' ? 'btn-gray-800' : 'btn-gray-100 border'"
                                        @click="switchAdminSigMode('upload')">
                                        <i class="fa fa-upload me-1"></i>Upload
                                    </button>
                                    <button v-if="auth_admin?.signature_path" type="button"
                                        class="btn btn-sm btn-gray-100 border" @click="useSavedSig = true">
                                        Batal
                                    </button>
                                </div>

                                <div v-show="adminSigMode === 'draw'">
                                    <div class="border rounded bg-white" style="touch-action:none">
                                        <canvas ref="adminSigCanvas" style="display:block; width:100%; height:140px; cursor:crosshair"></canvas>
                                    </div>
                                    <button type="button" class="btn btn-sm btn-gray-100 border mt-1" @click="clearAdminSig">
                                        <i class="fa fa-eraser me-1"></i>Hapus
                                    </button>
                                </div>

                                <div v-show="adminSigMode === 'upload'">
                                    <input type="file" class="form-control form-control-sm"
                                        accept="image/png,image/jpeg,image/jpg"
                                        @change="onAdminSigFileChange">
                                    <div v-if="adminSigFilePreview" class="mt-2">
                                        <img :src="adminSigFilePreview"
                                            style="max-height:80px; border:1px solid #ddd; background:#fff; padding:4px">
                                    </div>
                                </div>
                            </div>
                        </template>

                        <div class="d-grid gap-2">
                            <button v-if="canApprove" class="btn btn-success" @click="approve" :disabled="processing">
                                <i class="fa fa-check me-1"></i>
                                {{ processing ? 'Memproses...' : 'Setujui & Buat Akun Ujian' }}
                            </button>
                            <button class="btn btn-danger" @click="showRejectForm = !showRejectForm">
                                <i class="fa fa-times me-1"></i> Tolak Permohonan
                            </button>
                            <div v-if="showRejectForm" class="mt-2">
                                <textarea class="form-control mb-2" rows="3" v-model="rejectNotes"
                                    placeholder="Alasan penolakan (wajib diisi)"></textarea>
                                <button class="btn btn-danger btn-sm w-100" @click="reject" :disabled="processing">
                                    Konfirmasi Tolak
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Tampilkan TTD admin setelah approved -->
                    <div v-if="application.status === 'approved' && application.admin_signature_path"
                        class="border rounded p-2 mb-3 bg-white">
                        <div class="small fw-bolder mb-1 text-muted">TTD Admin</div>
                        <img :src="`/admin/applications/${application.id}/tanda-tangan/admin`" alt="TTD Admin"
                            style="max-height:80px; max-width:100%; object-fit:contain">
                        <div v-if="application.admin_signature_name" class="small mt-1">
                            <i class="fa fa-user me-1 text-muted"></i>{{ application.admin_signature_name }}
                        </div>
                    </div>

                    <!-- Re-issue akun ujian -->
                    <div v-if="application.status === 'approved'" class="d-grid gap-2 mb-3">
                        <button class="btn btn-warning" @click="showReissueModal = true">
                            <i class="fa fa-sync me-1"></i> Re-issue Akun Ujian
                        </button>
                    </div>

                    <!-- Info ditolak -->
                    <div v-if="application.status === 'rejected' && application.admin_notes" class="alert alert-danger p-2 small">
                        <strong>Alasan penolakan:</strong> {{ application.admin_notes }}
                    </div>

                    <!-- Info disetujui -->
                    <div v-if="application.status === 'approved'" class="text-muted small">
                        Disetujui oleh {{ application.approver?.name }} pada {{ formatDate(application.approved_at) }}
                    </div>

                    <!-- Materai e-meterai FR.AK.01 -->
                    <div v-if="application.status === 'approved' && $page.props.materaiEnabled" class="mt-3 pt-3 border-top">
                        <div class="small fw-bolder mb-2"><i class="fa fa-stamp me-1"></i>Materai FR.AK.01</div>

                        <div v-if="application.materai_status === 'stamped'" class="alert alert-success p-2 small mb-2">
                            <i class="fa fa-check-circle me-1"></i>Sudah dibubuhkan
                            <span v-if="application.materai_stamped_at" class="text-muted"> &middot; {{ formatDate(application.materai_stamped_at) }}</span>
                            <a :href="`/admin/applications/${application.id}/materai/download`" target="_blank" class="d-block mt-1">
                                <i class="fa fa-file-pdf me-1"></i>Lihat dokumen bermaterai
                            </a>
                        </div>

                        <div v-else-if="['pending_payment','paid'].includes(application.materai_status)" class="alert alert-info p-2 small mb-2">
                            <i class="fa fa-spinner fa-spin me-1"></i>Sedang diproses — halaman akan memperbarui sendiri.
                        </div>

                        <template v-else>
                            <div v-if="application.materai_status === 'failed'" class="alert alert-danger p-2 small mb-2">
                                <strong>Gagal:</strong> {{ application.materai_failure_reason || 'tidak diketahui' }}
                            </div>
                            <div v-if="!materaiTtdLengkap" class="alert alert-warning border-0 p-2 small mb-2">
                                Menunggu tanda tangan lengkap:
                                <span v-if="!application.signature_path">Asesi </span>
                                <span v-if="!application.admin_signature_path">LSP </span>
                                <span v-if="!application.asesor_signature_path">Asesor</span>
                            </div>
                            <button class="btn btn-gray-800 btn-sm w-100" :disabled="!materaiTtdLengkap || processing" @click="stampMateraiNow">
                                <i class="fa fa-stamp me-1"></i>
                                {{ application.materai_status === 'failed' ? 'Coba Bubuhkan Lagi' : 'Bubuhkan Materai' }}
                            </button>
                        </template>

                        <div v-if="materaiError" class="text-danger small mt-1">{{ materaiError }}</div>
                    </div>

                    <!-- Hapus permohonan (belum disetujui) -->
                    <div v-if="application.status !== 'approved'" class="d-grid mt-3 pt-3 border-top">
                        <button class="btn btn-outline-danger btn-sm" :disabled="processing" @click="destroyApplication">
                            <i class="fa fa-trash me-1"></i> Hapus Permohonan
                        </button>
                        <div class="text-muted mt-1" style="font-size:0.72rem">
                            Menghapus permohonan beserta dokumen yang diunggah, permanen.
                        </div>
                    </div>
                </div>
            </div>

            <!-- Riwayat reissue -->
            <div class="card border-0 shadow mb-4" v-if="application.reissue_logs?.length">
                <div class="card-header bg-white border-bottom fw-bolder py-3">Riwayat Re-issue</div>
                <div class="card-body p-0">
                    <table class="table table-sm mb-0">
                        <tr v-for="log in application.reissue_logs" :key="log.id">
                            <td class="align-middle small">
                                <div>{{ log.new_student?.no_participant }}</div>
                                <div class="text-muted" style="font-size:0.75rem">{{ log.reason || '—' }}</div>
                                <div class="text-muted" style="font-size:0.75rem">{{ log.reissued_by?.name }} · {{ formatDate(log.created_at) }}</div>
                            </td>
                        </tr>
                    </table>
                </div>
            </div>
        </div>
    </div>
    </div>

    <!-- Modal re-issue akun ujian -->
    <div v-if="showReissueModal" class="modal d-block" style="background:rgba(0,0,0,.5)">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <div class="modal-header border-0">
                    <h6 class="modal-title fw-bold">
                        <i class="fa fa-sync text-warning me-2"></i>Re-issue Akun Ujian
                    </h6>
                    <button class="btn-close" @click="showReissueModal = false"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-warning border-0 py-2 small mb-3">
                        <i class="fa fa-exclamation-triangle me-1"></i>
                        Akun ujian lama (<strong>{{ application.student?.no_participant }}</strong>) akan <strong>dinonaktifkan</strong> dan diganti dengan akun baru.
                    </div>
                    <label class="fw-bolder small">Alasan re-issue <span class="text-muted">(opsional)</span></label>
                    <textarea class="form-control mt-1" rows="2" v-model="reissueReason"
                        placeholder="mis. akun hilang, salah data, dsb."></textarea>
                </div>
                <div class="modal-footer border-0">
                    <button class="btn btn-warning" @click="reissue" :disabled="processing">
                        <i class="fa fa-sync me-1"></i>
                        {{ processing ? 'Memproses...' : 'Konfirmasi Re-issue' }}
                    </button>
                    <button class="btn btn-gray-100 border" @click="showReissueModal = false">Batal</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal tolak dokumen -->
    <div v-if="rejectDocId" class="modal d-block" style="background:rgba(0,0,0,.5)">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h6 class="modal-title fw-bold">Tolak Dokumen</h6>
                    <button class="btn-close" @click="rejectDocId = null"></button>
                </div>
                <div class="modal-body">
                    <label class="fw-bolder small">Alasan penolakan</label>
                    <textarea class="form-control" rows="3" v-model="rejectDocNotes"></textarea>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-danger btn-sm" @click="verifyDoc(rejectDocId, 'rejected', rejectDocNotes)">Konfirmasi Tolak</button>
                    <button class="btn btn-gray-100 btn-sm border" @click="rejectDocId = null">Batal</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal ganti password peserta -->
    <div v-if="showResetPasswordModal" class="modal d-block" style="background:rgba(0,0,0,.5)">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <div class="modal-header border-0">
                    <h6 class="modal-title fw-bold"><i class="fa fa-key text-warning me-2"></i>Ganti Password Peserta</h6>
                    <button class="btn-close" @click="closeResetPasswordModal"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted mb-3">
                        Untuk akun peserta: <strong>{{ application.participant?.name }}</strong>
                        ({{ application.participant?.email }})
                    </p>
                    <div class="mb-2">
                        <label class="fw-bolder small">Password Baru</label>
                        <input type="password" class="form-control mt-1" v-model="resetPasswordForm.password" placeholder="Minimal 8 karakter">
                        <div v-if="resetPasswordErrors.password" class="text-danger small mt-1">{{ resetPasswordErrors.password }}</div>
                    </div>
                    <div class="mb-2">
                        <label class="fw-bolder small">Ulangi Password Baru</label>
                        <input type="password" class="form-control mt-1" v-model="resetPasswordForm.password_confirmation" placeholder="Ulangi password baru">
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button class="btn btn-warning" @click="submitResetPassword" :disabled="resetPasswordProcessing">
                        <i class="fa fa-key me-1"></i>
                        {{ resetPasswordProcessing ? 'Menyimpan...' : 'Ganti Password' }}
                    </button>
                    <button class="btn btn-gray-100 border" @click="closeResetPasswordModal">Batal</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal ganti batch -->
    <div v-if="showChangeBatchModal" class="modal d-block" style="background:rgba(0,0,0,.5)">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <div class="modal-header border-0">
                    <h6 class="modal-title fw-bold"><i class="fa fa-exchange-alt text-warning me-2"></i>Ganti Batch</h6>
                    <button class="btn-close" @click="closeChangeBatchModal"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted mb-3">
                        Batch saat ini: <strong>{{ application.exam_session?.title }} (Batch {{ application.kode_batch }})</strong>.
                        Pilih batch baru untuk skema yang sama.
                    </p>
                    <div v-if="application.status === 'approved'" class="alert alert-warning border-0 py-2 small mb-3">
                        <i class="fa fa-exclamation-triangle me-1"></i>
                        Akun ujian (<strong>{{ application.student?.no_participant }}</strong>) sudah dibuat. Akun akan otomatis
                        dipindahkan ke batch baru, selama peserta belum mengerjakan ujian di batch saat ini.
                    </div>
                    <div v-if="changeBatchError" class="alert alert-danger border-0 py-2 small mb-3">
                        <i class="fa fa-times-circle me-1"></i>{{ changeBatchError }}
                    </div>
                    <label class="fw-bolder small">Batch Baru</label>
                    <select class="form-control mt-1" v-model="selectedSessionId">
                        <option :value="null" disabled>-- Pilih batch --</option>
                        <option v-for="s in other_sessions" :key="s.id" :value="s.id">
                            {{ s.title }} — Batch {{ s.kode_batch }} ({{ formatDate(s.start_time) }})
                        </option>
                    </select>
                </div>
                <div class="modal-footer border-0">
                    <button class="btn btn-warning" @click="submitChangeBatch" :disabled="changeBatchProcessing || !selectedSessionId">
                        <i class="fa fa-exchange-alt me-1"></i>
                        {{ changeBatchProcessing ? 'Menyimpan...' : 'Konfirmasi Ganti Batch' }}
                    </button>
                    <button class="btn btn-gray-100 border" @click="closeChangeBatchModal">Batal</button>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
import BackBar from '../../../Components/Admin/BackBar.vue';
import LayoutAdmin from '../../../Layouts/Admin.vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref, nextTick, onMounted, onUnmounted, watch } from 'vue';
import SignaturePad from 'signature_pad';
import { waLink } from '../../../Support/whatsapp.js';

export default {
    layout: LayoutAdmin,
    components: { BackBar, Head, Link },
    props: { application: Object, auth_admin: Object, other_sessions: Array, initial_assessment_rubric: Object, can_replace_documents: Boolean },

    setup(props) {
        // Dibuka dari tab Permohonan sebuah sesi (?sesi=) → Kembali ke daftar sesi itu.
        // Query ikut terbawa setelah approve/tolak dsb. karena server membalas back().
        const page    = usePage();
        const backUrl = computed(() => {
            const sesi = new URLSearchParams(page.url.split('?')[1] ?? '').get('sesi');
            return /^\d+$/.test(sesi ?? '') ? `/admin/applications?exam_session_id=${sesi}` : '/admin/applications';
        });

        const processing       = ref(false);
        const showRejectForm   = ref(false);
        const showReissueModal = ref(false);
        const rejectNotes      = ref('');
        const reissueReason    = ref('');
        const rejectDocId     = ref(null);
        const replacingReq    = ref(null);
        const replaceError    = reactive({});
        const rejectDocNotes  = ref('');

        // Ganti batch
        const showChangeBatchModal  = ref(false);
        const selectedSessionId     = ref(null);
        const changeBatchProcessing = ref(false);
        const changeBatchError      = ref(null);

        const openChangeBatchModal = () => {
            selectedSessionId.value = null;
            changeBatchError.value = null;
            showChangeBatchModal.value = true;
        };
        const closeChangeBatchModal = () => { showChangeBatchModal.value = false; };

        const submitChangeBatch = () => {
            if (!selectedSessionId.value) return;
            changeBatchProcessing.value = true;
            changeBatchError.value = null;
            router.post(`/admin/applications/${props.application.id}/ganti-batch`,
                { exam_session_id: selectedSessionId.value },
                {
                    preserveScroll: true,
                    onSuccess: () => { showChangeBatchModal.value = false; },
                    onError:   (errors) => { changeBatchError.value = errors.exam_session_id ?? 'Gagal memindahkan batch.'; },
                    onFinish:  () => { changeBatchProcessing.value = false; },
                }
            );
        };

        // Penilaian Awal Kelayakan (FR.APL.03)
        const showAssessmentForm = ref(!props.application.initial_assessment);
        const assessmentSaving   = ref(false);
        const assessmentAnswers  = reactive({});
        const assessmentSebutkan = reactive({});

        // Penilaian lama (mis. Rev.03) tetap tampil apa adanya; form selalu memakai revisi terbaru.
        const isOldRevision = computed(() => !!props.application.initial_assessment
            && props.application.initial_assessment.revision !== props.initial_assessment_rubric?.revision);

        const initAssessmentAnswers = () => {
            // Kunci opsi antar-revisi tidak setara — jawaban revisi lama tidak dipakai untuk mengisi form.
            const existing = isOldRevision.value ? {} : (props.application.initial_assessment?.answers ?? {});
            for (const criterion of props.initial_assessment_rubric?.criteria ?? []) {
                if (criterion.type === 'multi') {
                    assessmentAnswers[criterion.key] = Array.isArray(existing[criterion.key]) ? [...existing[criterion.key]] : [];
                } else {
                    assessmentAnswers[criterion.key] = existing[criterion.key] ?? null;
                }
                assessmentSebutkan[criterion.key] = existing.sebutkan?.[criterion.key] ?? '';
            }
        };
        initAssessmentAnswers();

        const isSelected = (criterion, opt) => criterion.type === 'multi'
            ? (assessmentAnswers[criterion.key] ?? []).includes(opt.key)
            : assessmentAnswers[criterion.key] === opt.key;

        const openAssessmentForm = () => {
            initAssessmentAnswers();
            showAssessmentForm.value = true;
        };

        const computedTotalScore = computed(() => {
            if (!props.initial_assessment_rubric) return 0;
            let total = 0;
            for (const criterion of props.initial_assessment_rubric.criteria) {
                const given = assessmentAnswers[criterion.key];
                if (criterion.type === 'multi') {
                    const selected = Array.isArray(given) ? given : [];
                    for (const opt of criterion.options) {
                        if (selected.includes(opt.key)) total += opt.score ?? 0;
                    }
                } else {
                    const opt = criterion.options.find(o => o.key === given);
                    if (opt) total += opt.score ?? 0;
                }
            }
            return total;
        });

        const canApprove = computed(() => !!props.application.initial_assessment?.is_eligible);

        // Kalimat hasil penilaian, meniru format Ketentuan di dokumen FR.APL.03 — sama dengan
        // InitialAssessmentRubric::resultSentence() (kalimat 'outcome' dikirim per revisi).
        const resultSentence = (score, threshold, outcome) => {
            const passed = score >= threshold;
            const comparison = passed ? `≥ ${threshold}` : `< ${threshold}`;
            return `Nilai ${score} (${comparison}) = ${passed ? outcome.pass : outcome.fail}`;
        };

        // Kanvas TTD admin baru muncul di DOM setelah canApprove jadi true (mis. setelah
        // penilaian awal disimpan) — onMounted saja tidak cukup, perlu re-init di sini juga.
        watch(canApprove, async (val) => {
            if (val) {
                await nextTick();
                initAdminPad();
            }
        });

        const submitAssessment = () => {
            const missing = (props.initial_assessment_rubric?.criteria ?? [])
                .filter(c => c.type === 'single' && !assessmentAnswers[c.key]);
            if (missing.length) {
                alert('Lengkapi semua kriteria penilaian terlebih dahulu: ' + missing.map(c => c.label).join(', '));
                return;
            }
            assessmentSaving.value = true;
            router.post(`/admin/applications/${props.application.id}/penilaian-awal`,
                // Server hanya menyimpan isian "sebutkan" untuk opsi "lainnya" yang dipilih.
                { answers: { ...assessmentAnswers, sebutkan: { ...assessmentSebutkan } } },
                {
                    preserveScroll: true,
                    onSuccess: () => { showAssessmentForm.value = false; },
                    onError:   (errors) => { if (errors.answers) alert(errors.answers); },
                    onFinish:  () => { assessmentSaving.value = false; },
                }
            );
        };

        // Ganti password peserta
        const showResetPasswordModal = ref(false);
        const resetPasswordProcessing = ref(false);
        const resetPasswordForm = reactive({ password: '', password_confirmation: '' });
        const resetPasswordErrors = reactive({ password: null });

        // Admin TTD state
        const adminSigMode        = ref('draw');
        const adminSigCanvas      = ref(null);
        const adminSigFile        = ref(null);
        const adminSigFilePreview = ref(null);
        const adminSignName       = ref(props.auth_admin?.signature_name ?? '');
        // true = pakai TTD tersimpan, false = input baru
        const useSavedSig         = ref(!!props.auth_admin?.signature_path);
        let   adminSigPad         = null;
        let   resizeTimer         = null;

        const initAdminPad = () => {
            if (!adminSigCanvas.value) return;
            const canvas    = adminSigCanvas.value;
            const container = canvas.parentElement;
            const ratio     = Math.max(window.devicePixelRatio || 1, 1);
            const savedData = adminSigPad?.toData() ?? [];
            canvas.width    = (container?.clientWidth || canvas.offsetWidth) * ratio;
            canvas.height   = canvas.offsetHeight * ratio;
            canvas.getContext('2d').scale(ratio, ratio);
            adminSigPad     = new SignaturePad(canvas, { backgroundColor: 'rgb(255,255,255)' });
            if (savedData.length) adminSigPad.fromData(savedData);
        };

        const handleResize = () => {
            clearTimeout(resizeTimer);
            resizeTimer = setTimeout(initAdminPad, 200);
        };

        onMounted(async () => {
            if (props.application.status === 'submitted') {
                await nextTick();
                initAdminPad();
                window.addEventListener('resize', handleResize);
            }
        });

        onUnmounted(() => {
            window.removeEventListener('resize', handleResize);
            clearTimeout(resizeTimer);
        });

        const switchAdminSigMode = async (mode) => {
            adminSigMode.value = mode;
            if (mode === 'draw') { await nextTick(); initAdminPad(); }
        };

        const clearAdminSig = () => adminSigPad?.clear();

        const onAdminSigFileChange = (e) => {
            const file = e.target.files[0];
            if (!file) return;
            adminSigFile.value        = file;
            adminSigFilePreview.value = URL.createObjectURL(file);
        };

        const pribadi  = computed(() => props.application.snapshot_pribadi  ?? buildPribadi());
        const pekerjaan = computed(() => props.application.snapshot_pekerjaan ?? buildPekerjaan());

        function buildPribadi() {
            const p = props.application.participant ?? {};
            return { name: p.name, nik: p.nik, tempat_lahir: p.tempat_lahir, tanggal_lahir: p.tanggal_lahir,
                jenis_kelamin: p.jenis_kelamin === 'L' ? 'Laki-laki' : 'Perempuan', kebangsaan: p.kebangsaan,
                alamat_rumah: p.alamat_rumah, hp: p.hp, email: p.email, kualifikasi_pendidikan: p.kualifikasi_pendidikan };
        }
        function buildPekerjaan() {
            const p = props.application.participant ?? {};
            return { institusi: p.institusi, jabatan: p.jabatan, alamat_kantor: p.alamat_kantor,
                telp_kantor: p.telp_kantor, email_kantor: p.email_kantor };
        }

        const fieldLabels = {
            name: 'Nama Lengkap', nik: 'NIK / No. KTP', tempat_lahir: 'Tempat Lahir',
            tanggal_lahir: 'Tanggal Lahir', jenis_kelamin: 'Jenis Kelamin', kebangsaan: 'Kebangsaan',
            alamat_rumah: 'Alamat Rumah', kode_pos_rumah: 'Kode Pos', telp_rumah: 'Telp. Rumah',
            hp: 'HP / WA', email: 'Email', email_alt: 'Email Alt.',
            kualifikasi_pendidikan: 'Kualifikasi Pendidikan', institusi: 'Institusi / Perusahaan',
            jabatan: 'Jabatan', alamat_kantor: 'Alamat Kantor', kode_pos_kantor: 'Kode Pos Kantor',
            telp_kantor: 'Telp Kantor', fax_kantor: 'Fax', email_kantor: 'Email Kantor',
        };
        const fieldLabel = (key) => fieldLabels[key] ?? key;
        const fieldValue = (key, val) => {
            if (!val) return '—';
            if (key === 'jenis_kelamin') return val === 'L' ? 'Laki-laki' : val === 'P' ? 'Perempuan' : val;
            if (key === 'tanggal_lahir') return String(val).substring(0, 10);
            return val;
        };

        const getDoc      = (reqId) => props.application.documents?.find(d => d.classroom_document_requirement_id === reqId);
        const docLabel    = (s) => ({ pending: 'Menunggu', verified: 'Terverifikasi', rejected: 'Ditolak' }[s] ?? s);
        const docBadge    = (s) => ({ pending: 'bg-warning text-gray-800', verified: 'bg-success', rejected: 'bg-danger' }[s] ?? 'bg-secondary');
        const statusLabel = (s) => ({ draft:'Draft', submitted:'Disubmit', approved:'Disetujui', rejected:'Ditolak' }[s] ?? s);
        const statusBadge = (s) => ({ draft:'bg-secondary', submitted:'bg-warning text-gray-800', approved:'bg-success', rejected:'bg-danger' }[s]);
        const formatDate  = (dt) => dt ? new Date(dt).toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' }) : '—';

        const approve = () => {
            if (!adminSignName.value) {
                alert('Nama penandatangan wajib diisi.');
                return;
            }

            const fd = new FormData();
            fd.append('admin_signature_name', adminSignName.value);

            // Kalau pakai TTD tersimpan, kirim tanpa data TTD baru
            if (!useSavedSig.value) {
                if (adminSigMode.value === 'draw') {
                    if (!adminSigPad || adminSigPad.isEmpty()) {
                        alert('Tanda tangan wajib diisi atau gunakan TTD tersimpan.');
                        return;
                    }
                    fd.append('admin_signature_data', adminSigPad.toDataURL('image/png'));
                } else {
                    if (!adminSigFile.value) {
                        alert('Pilih file tanda tangan terlebih dahulu.');
                        return;
                    }
                    fd.append('admin_signature_file', adminSigFile.value);
                }
            }

            processing.value = true;
            router.post(`/admin/applications/${props.application.id}/approve`, fd, {
                forceFormData: true,
                onFinish: () => { processing.value = false; },
            });
        };

        const reject = () => {
            if (!rejectNotes.value) return alert('Isi alasan penolakan.');
            processing.value = true;
            router.post(`/admin/applications/${props.application.id}/reject`, { admin_notes: rejectNotes.value }, {
                onSuccess: () => { showRejectForm.value = false; rejectNotes.value = ''; },
                onFinish: () => { processing.value = false; },
            });
        };

        const destroyApplication = () => {
            if (!confirm('Hapus permohonan ini secara permanen?\n\nDokumen yang diunggah ikut terhapus dan tidak bisa dikembalikan.')) return;
            processing.value = true;
            router.delete(`/admin/applications/${props.application.id}`, {
                onError: (e) => alert(e.delete ?? 'Gagal menghapus permohonan.'),
                onFinish: () => { processing.value = false; },
            });
        };

        const materaiError = ref('');
        const materaiTtdLengkap = computed(() =>
            !!props.application.signature_path &&
            !!props.application.admin_signature_path &&
            !!props.application.asesor_signature_path
        );
        const stampMateraiNow = () => {
            if (!confirm('Bubuhkan e-meterai pada FR.AK.01 sekarang? Ini memakai 1 kuota meterai.')) return;
            processing.value = true;
            materaiError.value = '';
            router.post(`/admin/applications/${props.application.id}/materai`, {}, {
                preserveScroll: true,
                onError: (e) => { materaiError.value = e.materai ?? 'Gagal memproses materai.'; },
                onFinish: () => { processing.value = false; },
            });
        };

        // Pembubuhan jalan di background (queue) ~10-15 detik. Selama status masih
        // "diproses", halaman otomatis di-refresh tiap 4 detik sampai hasilnya
        // keluar — jadi admin tidak perlu refresh manual.
        let materaiPollTimer = null;
        const stopMateraiPoll = () => { if (materaiPollTimer) { clearInterval(materaiPollTimer); materaiPollTimer = null; } };
        const startMateraiPoll = () => {
            stopMateraiPoll();
            materaiPollTimer = setInterval(() => {
                router.reload({ only: ['application'], preserveScroll: true, preserveState: true });
            }, 4000);
        };
        watch(() => props.application.materai_status, (s) => {
            if (['pending_payment', 'paid'].includes(s)) startMateraiPoll();
            else stopMateraiPoll();
        }, { immediate: true });
        onUnmounted(stopMateraiPoll);

        const reissue = () => {
            processing.value = true;
            router.post(`/admin/applications/${props.application.id}/reissue`, { reason: reissueReason.value }, {
                onSuccess: () => { showReissueModal.value = false; reissueReason.value = ''; },
                onFinish: () => { processing.value = false; },
            });
        };

        const openRejectDoc = (docId) => { rejectDocId.value = docId; rejectDocNotes.value = ''; };

        // Admin mengganti dokumen persyaratan peserta. File baru langsung Terverifikasi; file lama dihapus.
        const replaceDoc = (event, req) => {
            const file = event.target.files?.[0];
            event.target.value = '';
            if (!file) return;
            const old = getDoc(req.id);
            const msg = old
                ? `Ganti "${req.label}" milik peserta (${old.original_filename ?? 'file lama'}) dengan "${file.name}"?\n\nFile lama akan dihapus dan file baru langsung berstatus Terverifikasi.`
                : `Unggah "${file.name}" sebagai "${req.label}" atas nama peserta?\n\nFile langsung berstatus Terverifikasi.`;
            if (!window.confirm(msg)) return;

            delete replaceError[req.id];
            replacingReq.value = req.id;
            router.post(`/admin/applications/${props.application.id}/requirements/${req.id}/replace`, { file }, {
                forceFormData: true,
                preserveScroll: true,
                onError: (errors) => { replaceError[req.id] = errors.file ?? 'Gagal mengunggah dokumen.'; },
                onFinish: () => { replacingReq.value = null; },
            });
        };

        const verifyDoc = (docId, status, notes) => {
            router.post(`/admin/applications/${props.application.id}/documents/${docId}/verify`,
                { status, reviewer_notes: notes },
                { preserveScroll: true, onSuccess: () => { rejectDocId.value = null; } }
            );
        };

        const openResetPasswordModal = () => {
            resetPasswordForm.password = '';
            resetPasswordForm.password_confirmation = '';
            resetPasswordErrors.password = null;
            showResetPasswordModal.value = true;
        };

        const closeResetPasswordModal = () => { showResetPasswordModal.value = false; };

        const submitResetPassword = () => {
            resetPasswordErrors.password = null;

            if (resetPasswordForm.password.length < 8) {
                resetPasswordErrors.password = 'Password minimal 8 karakter.';
                return;
            }
            if (resetPasswordForm.password !== resetPasswordForm.password_confirmation) {
                resetPasswordErrors.password = 'Konfirmasi password tidak cocok.';
                return;
            }

            resetPasswordProcessing.value = true;
            router.post(`/admin/participants/${props.application.participant.id}/reset-password`, resetPasswordForm, {
                onSuccess: () => { showResetPasswordModal.value = false; },
                onError: (errors) => { resetPasswordErrors.password = errors.password; },
                onFinish: () => { resetPasswordProcessing.value = false; },
            });
        };

        return {
            backUrl,
            pribadi, pekerjaan, fieldLabel, fieldValue, waLink, getDoc, docLabel, docBadge,
            statusLabel, statusBadge, formatDate,
            processing, showRejectForm, showReissueModal, rejectNotes, reissueReason,
            rejectDocId, rejectDocNotes,
            approve, reject, reissue, destroyApplication, openRejectDoc, verifyDoc,
            replacingReq, replaceError, replaceDoc,
            materaiError, materaiTtdLengkap, stampMateraiNow,
            adminSigMode, adminSigCanvas, adminSigFile, adminSigFilePreview,
            adminSignName, useSavedSig,
            switchAdminSigMode, clearAdminSig, onAdminSigFileChange,
            showResetPasswordModal, resetPasswordProcessing, resetPasswordForm, resetPasswordErrors,
            openResetPasswordModal, closeResetPasswordModal, submitResetPassword,
            showChangeBatchModal, selectedSessionId, changeBatchProcessing, changeBatchError,
            openChangeBatchModal, closeChangeBatchModal, submitChangeBatch,
            showAssessmentForm, assessmentSaving, assessmentAnswers, assessmentSebutkan, isOldRevision, isSelected,
            openAssessmentForm, computedTotalScore, canApprove, submitAssessment, resultSentence,
        };
    },
}
</script>

<style scoped>
/* Tema Volt memaksa white-space:nowrap pada semua td/th ".table" secara
   global — itu membuat nilai teks panjang (nama skema, alamat, dst.)
   meluber keluar kartu alih-alih membungkus. Kembalikan wrap di sini. */
.card-body table td {
    white-space: normal;
    word-break: break-word;
}

/* Tabel label/nilai (kolom label tetap 200px) terlalu sempit untuk nilai
   di layar kecil — di bawah 576px, tumpuk label di atas nilai alih-alih
   memecah kata di tengah. */
@media (max-width: 575.98px) {
    .detail-table,
    .detail-table tbody,
    .detail-table tr,
    .detail-table td {
        display: block;
        width: 100% !important;
    }
    .detail-table tr {
        padding-bottom: 0.5rem;
        margin-bottom: 0.5rem;
        border-bottom: 1px solid #E5E7EB;
    }
    .detail-table tr:last-child {
        border-bottom: 0;
        margin-bottom: 0;
        padding-bottom: 0;
    }
    .detail-table td:first-child {
        font-weight: 600;
        padding-bottom: 2px;
    }
}
</style>
