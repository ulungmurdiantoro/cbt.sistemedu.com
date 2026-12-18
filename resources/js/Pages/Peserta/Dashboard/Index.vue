<template>
    <Head>
        <title>Dashboard - Portal Peserta Sertifikasi</title>
    </Head>

    <div class="row mb-3">
        <div class="col-md-12">
            <div class="alert alert-success border-0 shadow">
                Selamat Datang, <strong>{{ $page.props.auth.participant.name }}</strong>
            </div>
        </div>
    </div>

    <div class="row mb-4">
        <div class="col-md-12 d-flex justify-content-between align-items-center">
            <h5 class="fw-bold mb-0">Permohonan Sertifikasi Saya</h5>
            <div class="d-flex gap-2">
                <Link href="/peserta/panduan" class="btn btn-outline-secondary btn-sm shadow-sm">
                    <i class="fa fa-book-open me-1"></i> Panduan
                </Link>
                <Link href="/peserta/skema" class="btn btn-gray-800 btn-sm shadow">
                    <i class="fa fa-plus me-1"></i> Tambah Skema
                </Link>
            </div>
        </div>
    </div>

    <div v-if="$page.props.session.success" class="alert alert-success border-0 shadow mb-3">
        {{ $page.props.session.success }}
    </div>
    <div v-if="$page.props.session.error" class="alert alert-danger border-0 shadow mb-3">
        {{ $page.props.session.error }}
    </div>

    <div v-if="applications.length === 0" class="alert alert-info border-0 shadow">
        <i class="fa fa-info-circle me-1"></i> Belum ada permohonan. Klik <strong>Tambah Skema</strong> untuk mendaftar.
    </div>

    <div class="row">
        <div class="col-md-6 mb-4" v-for="app in applications" :key="app.id">
            <div class="card border-0 shadow h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start mb-2">
                        <h6 class="fw-bold mb-0">{{ app.classroom.title }}</h6>
                        <span :class="statusBadge(app.status)" class="badge">{{ statusLabel(app.status) }}</span>
                    </div>
                    <p class="text-muted small mb-2">{{ app.exam_session?.title }}</p>

                    <table class="table table-sm mb-3 table-wrap">
                        <tr>
                            <td class="text-muted small" style="width:45%">Konteks Asesmen</td>
                            <td class="small">{{ app.konteks_asesmen }}</td>
                        </tr>
                        <tr>
                            <td class="text-muted small">Tempat Ujian</td>
                            <td class="small">{{ app.tempat_ujian }}</td>
                        </tr>
                        <tr>
                            <td class="text-muted small">Kode Batch</td>
                            <td class="small">{{ app.kode_batch }}</td>
                        </tr>
                        <tr v-if="app.student">
                            <td class="text-muted small fw-bold">No. Peserta Ujian</td>
                            <td class="small fw-bold text-success">{{ app.student.no_participant }}</td>
                        </tr>
                    </table>

                    <!-- Progress Steps -->
                    <div class="d-flex align-items-start mb-3" style="font-size:0.72rem">
                        <template v-for="(step, idx) in appSteps(app)" :key="idx">
                            <div class="d-flex flex-column align-items-center text-center" style="min-width:52px">
                                <div class="rounded-circle d-flex align-items-center justify-content-center mb-1"
                                    :class="step.done ? 'bg-success text-white' : 'bg-gray-100 border text-muted'"
                                    style="width:26px;height:26px;font-size:0.75rem;flex-shrink:0">
                                    <i v-if="step.done" class="fa fa-check"></i>
                                    <span v-else>{{ idx + 1 }}</span>
                                </div>
                                <div :class="step.done ? 'text-success fw-bolder' : 'text-muted'">{{ step.label }}</div>
                            </div>
                            <div v-if="idx < 3" class="flex-fill mt-2 mx-1"
                                :style="{ borderTop: '2px solid', borderColor: step.done ? '#198754' : '#dee2e6' }">
                            </div>
                        </template>
                    </div>

                    <!-- Aksi berdasarkan status -->
                    <div v-if="app.status === 'draft'" class="d-flex gap-2 flex-wrap">
                        <Link :href="`/peserta/aplikasi/${app.id}/form`" class="btn btn-sm btn-primary">
                            <i class="fa fa-edit me-1"></i> Isi Formulir
                        </Link>
                        <Link :href="`/peserta/aplikasi/${app.id}/dokumen`" class="btn btn-sm btn-secondary">
                            <i class="fa fa-upload me-1"></i> Upload Dokumen
                        </Link>
                    </div>

                    <div v-else-if="app.status === 'submitted'">
                        <div v-if="app.rejected_documents?.length" class="alert alert-danger p-2 small mb-2">
                            <div class="fw-bold mb-1">
                                <i class="fa fa-exclamation-circle me-1"></i>
                                {{ app.rejected_documents.length }} dokumen perlu direvisi
                            </div>
                            <div v-for="doc in app.rejected_documents" :key="doc.id" class="mb-1">
                                <strong>{{ doc.label }}</strong>
                                <span v-if="doc.reviewer_notes"> — {{ doc.reviewer_notes }}</span>
                            </div>
                            <Link :href="`/peserta/aplikasi/${app.id}/dokumen`" class="btn btn-sm btn-danger mt-1">
                                <i class="fa fa-upload me-1"></i> Lihat & Upload Ulang
                            </Link>
                        </div>
                        <div v-else class="text-muted small">
                            <i class="fa fa-clock me-1"></i> Menunggu verifikasi admin
                            <div class="mt-1">
                                <Link :href="`/peserta/aplikasi/${app.id}/dokumen`" class="small">
                                    <i class="fa fa-file-upload me-1"></i>Lihat / ganti dokumen yang belum diverifikasi
                                </Link>
                            </div>
                        </div>
                    </div>

                    <div v-else-if="app.status === 'rejected'" class="d-flex flex-column gap-2">
                        <div class="alert alert-danger p-2 small mb-0" v-if="app.admin_notes">
                            <i class="fa fa-exclamation-circle me-1"></i>
                            <strong>Alasan penolakan:</strong> {{ app.admin_notes }}
                        </div>
                        <button class="btn btn-sm btn-warning" @click="openRevisiModal(app)">
                            <i class="fa fa-edit me-1"></i> Revisi & Submit Ulang
                        </button>
                    </div>

                    <div v-else-if="app.status === 'approved'">
                        <div class="alert alert-success p-2 small mb-2">
                            <i class="fa fa-check-circle me-1"></i>
                            Permohonan disetujui. Login ujian menggunakan No. Peserta di atas.
                        </div>

                        <!-- Upload tugas (sama dengan student/tugas/{sesi} di portal ujian) -->
                        <div v-if="app.tugas && !app.result?.is_finalized" class="border rounded p-3 mb-2">
                            <!-- Ujian Praktik/Keterampilan berwaktu / beberapa bagian: hanya dari portal ujian (waktu per bagian dicatat di sana) -->
                            <template v-if="app.tugas.exam_portal_only && app.tugas.parts?.length > 1">
                                <h6 class="fw-bold small mb-1"><i class="fa fa-stopwatch me-1 text-muted"></i>Ujian Praktik/Keterampilan ({{ app.tugas.parts.length }} bagian)</h6>
                                <p class="small text-muted mb-2">
                                    Dikerjakan dari <strong>portal ujian</strong> (login dengan No. Peserta).
                                    Setiap bagian dimulai, diberi waktu, dan diunggah sendiri.
                                </p>
                                <ul class="small mb-0 ps-3">
                                    <li v-for="p in app.tugas.parts" :key="p.bagian">
                                        Bagian {{ p.bagian }}: {{ p.title }}<span v-if="p.durasi"> ({{ p.durasi }} menit)</span>
                                        <span v-if="p.uploaded" class="text-success"> — sudah diunggah</span>
                                    </li>
                                </ul>
                            </template>
                            <template v-else-if="app.tugas.exam_portal_only">
                                <h6 class="fw-bold small mb-1"><i class="fa fa-stopwatch me-1 text-muted"></i>Ujian Praktik/Keterampilan ({{ app.tugas.durasi }} menit)</h6>
                                <p class="small text-muted mb-2">
                                    Ujian Praktik/Keterampilan ini berbatas waktu dan dikerjakan dari <strong>portal ujian</strong> (login dengan No. Peserta).
                                    Waktu berjalan sejak Anda menekan Mulai Ujian Praktik/Keterampilan.
                                </p>
                                <div v-if="app.tugas.file" class="alert alert-success p-2 small mb-0">
                                    <i class="fa fa-check-circle me-1"></i>Hasil sudah diunggah: <strong>{{ app.tugas.file.name }}</strong>
                                </div>
                            </template>
                            <template v-else-if="app.tugas.praktik">
                                <h6 class="fw-bold small mb-1"><i class="fa fa-clipboard-check me-1 text-muted"></i>Ujian Praktik/Keterampilan</h6>
                                <p class="small text-muted mb-2">
                                    Baca panduan, unduh template, isi sesuai panduan, lalu unggah kembali sebelum mengerjakan ujian.
                                </p>
                                <div v-if="app.tugas.panduan" class="small border rounded p-2 mb-2 bg-gray-100" style="white-space: pre-line">{{ app.tugas.panduan }}</div>
                                <div class="mb-2">
                                    <a v-if="app.tugas.template_name" :href="`/peserta/aplikasi/${app.id}/tugas/template`" class="btn btn-sm btn-primary">
                                        <i class="fa fa-download me-1"></i>Unduh Template
                                    </a>
                                    <span v-if="app.tugas.template_name" class="small text-muted ms-2">{{ app.tugas.template_name }}</span>
                                    <span v-else class="small text-warning"><i class="fa fa-exclamation-triangle me-1"></i>Template belum tersedia. Hubungi panitia.</span>
                                </div>
                            </template>
                            <template v-else>
                                <h6 class="fw-bold small mb-1"><i class="fa fa-upload me-1 text-muted"></i>Upload Tugas</h6>
                                <p class="small text-muted mb-2">
                                    Wajib diunggah sebelum mengerjakan ujian. Tugas ini diperiksa asesor pada saat ujian wawancara.
                                </p>
                            </template>

                            <template v-if="!app.tugas.exam_portal_only">
                            <div v-if="app.tugas.file" class="alert alert-success p-2 small mb-2">
                                <i class="fa fa-check-circle me-1"></i>Sudah diunggah: <strong>{{ app.tugas.file.name }}</strong>
                                <div v-if="app.tugas.file.uploaded_at" class="text-muted">Diunggah {{ formatDateTime(app.tugas.file.uploaded_at) }}</div>
                            </div>
                            <div v-else class="alert alert-warning p-2 small mb-2">
                                <i class="fa fa-exclamation-triangle me-1"></i>Tugas belum diunggah.
                            </div>

                            <input type="file" class="form-control form-control-sm" :key="tugasInputKey[app.id]"
                                :accept="tugas_accept" @change="tugasFiles[app.id] = $event.target.files[0] ?? null">
                            <div class="small text-muted mt-1">Tipe file: {{ tugas_accept }} — maks. 20 MB.</div>

                            <div v-if="uploadingId === app.id" class="progress mt-2" style="height:16px">
                                <div class="progress-bar" role="progressbar" :style="{ width: uploadProgress + '%' }">{{ uploadProgress }}%</div>
                            </div>
                            <div v-if="tugasErrors[app.id]" class="text-danger small mt-1">{{ tugasErrors[app.id] }}</div>

                            <button type="button" class="btn btn-sm btn-success mt-2"
                                :disabled="!tugasFiles[app.id] || uploadingId !== null" @click="uploadTugas(app)">
                                <i class="fa fa-upload me-1"></i>
                                {{ uploadingId === app.id ? 'Mengunggah...' : (app.tugas.file ? 'Ganti Tugas' : 'Unggah Tugas') }}
                            </button>
                            </template>
                        </div>

                        <!-- Hasil penilaian (setelah finalisasi) -->
                        <div v-if="app.result && app.result.is_finalized" class="border rounded p-3 mt-2" style="background:#f8fafc">
                            <h6 class="fw-bold small mb-2"><i class="fa fa-chart-bar me-1 text-muted"></i>Hasil Penilaian</h6>
                            <div class="d-flex align-items-center gap-3 mb-2">
                                <span class="fw-bold fs-5">{{ app.result.nilai_akhir }}</span>
                                <span :class="app.result.keputusan === 'LULUS' ? 'badge bg-success' : 'badge bg-danger'">
                                    {{ app.result.keputusan === 'LULUS' ? 'KOMPETEN' : 'BELUM KOMPETEN' }}
                                </span>
                                <span v-if="app.result.attempt > 1" class="badge bg-warning text-gray-800">Remidi</span>
                            </div>
                            <div v-if="app.result.distributed_at && app.result.keputusan === 'LULUS' && !app.result.fr_ak_14_completed" class="alert alert-warning p-2 small mb-2">
                                <i class="fa fa-stamp me-1"></i>
                                <template v-if="app.result.materai_status === 'processing'">Materai e-meterai FR.AK.14 sedang diproses. SK & Sertifikat akan bisa diunduh setelah selesai.</template>
                                <template v-else-if="app.result.materai_status === 'failed'">Pembubuhan materai FR.AK.14 gagal. Silakan buka halaman FR.AK.14 untuk mencoba lagi.</template>
                                <template v-else-if="$page.props.materaiEnabled && app.result.fr_ak_14_signed_at">FR.AK.14 sudah ditandatangani tetapi materai elektronik belum dibubuhkan. Silakan buka halaman FR.AK.14 untuk membubuhkannya.</template>
                                <template v-else-if="$page.props.materaiEnabled && !app.result.materai_exempt">Lengkapi FR.AK.14 (tanda tangan + materai elektronik) terlebih dahulu sebelum mengunduh SK & Sertifikat.</template>
                                <template v-else>Tandatangani FR.AK.14 terlebih dahulu sebelum mengunduh SK & Sertifikat.</template>
                                <Link :href="`/peserta/hasil/${app.exam_session_id}/${app.student_id}/fr-ak-14`" class="btn btn-sm btn-warning mt-2 d-block" style="width:fit-content">
                                    <i class="fa fa-pen me-1"></i> Buka FR.AK.14
                                </Link>
                            </div>
                            <div v-else-if="app.result.distributed_at" class="d-flex gap-2 flex-wrap">
                                <a :href="`/peserta/hasil/${app.exam_session_id}/${app.student_id}/sk`"
                                   target="_blank" class="btn btn-sm btn-outline-dark">
                                    <i class="fa fa-file-alt me-1"></i> Download SK
                                </a>
                                <a v-if="app.result.keputusan === 'LULUS'"
                                   :href="`/peserta/hasil/${app.exam_session_id}/${app.student_id}/sertifikat`"
                                   target="_blank" class="btn btn-sm btn-outline-primary">
                                    <i class="fa fa-certificate me-1"></i> Download Sertifikat
                                </a>
                                <a v-if="app.result.sp_distributed_at"
                                   :href="`/peserta/hasil/${app.exam_session_id}/${app.student_id}/sp`"
                                   target="_blank" class="btn btn-sm btn-outline-secondary">
                                    <i class="fa fa-envelope-open me-1"></i> Download SP
                                </a>
                                <a href="https://tinyurl.com/UmpanbalikAsesmen-Edukia"
                                   target="_blank" class="btn btn-sm btn-outline-success">
                                    <i class="fa fa-comment-dots me-1"></i> Isi Umpan Balik Asesmen
                                </a>
                                <div v-if="app.result.valid_until" class="small text-muted align-self-center w-100">
                                    Berlaku hingga {{ app.result.valid_until.split('T')[0] }}
                                </div>
                            </div>
                            <div v-else-if="app.result.sp_distributed_at">
                                <div class="d-flex gap-2 flex-wrap">
                                    <a :href="`/peserta/hasil/${app.exam_session_id}/${app.student_id}/sp`"
                                       target="_blank" class="btn btn-sm btn-outline-secondary">
                                        <i class="fa fa-envelope-open me-1"></i> Download SP
                                    </a>
                                    <a href="https://tinyurl.com/UmpanbalikAsesmen-Edukia"
                                       target="_blank" class="btn btn-sm btn-outline-success">
                                        <i class="fa fa-comment-dots me-1"></i> Isi Umpan Balik Asesmen
                                    </a>
                                </div>
                                <div v-if="app.result.keputusan === 'LULUS'" class="small text-muted mt-2">
                                    <i class="fa fa-info-circle me-1"></i>
                                    Mohon periksa data pada SP (terutama nama Anda). Segera hubungi LSP jika ada yang perlu
                                    dikoreksi — SK &amp; Sertifikat akan menyusul dikirimkan terpisah.
                                </div>
                            </div>
                            <div v-else class="text-muted small"><i class="fa fa-clock me-1"></i>Dokumen sedang diproses admin.</div>

                            <!-- Tombol Remidi -->
                            <div v-if="app.remidi_open" class="mt-2 pt-2 border-top">
                                <p class="small text-muted mb-2">
                                    <i class="fa fa-redo me-1"></i> Anda belum lulus. Window remidi sedang dibuka.
                                </p>
                                <button class="btn btn-sm btn-warning" @click="confirmRemidi(app)">
                                    <i class="fa fa-redo me-1"></i> Ikut Remidi
                                </button>
                            </div>
                        </div>
                        <div v-else-if="app.result && !app.result.is_finalized && app.result.attempt > 1" class="alert alert-warning p-2 small mt-2 mb-0">
                            <i class="fa fa-redo me-1"></i>
                            <strong>Remidi:</strong> {{ app.result.remidi_labels.join(', ') }}.
                            Kerjakan ulang ujian tersebut di halaman ujian (login dengan No. Peserta); nilai ujian lain tetap dipakai.
                            Wawancara ulang dijadwalkan oleh LSP/asesor.
                        </div>
                        <div v-else-if="app.result && !app.result.is_finalized" class="text-muted small mt-1">
                            <i class="fa fa-hourglass-half me-1"></i> Penilaian sedang dalam proses.
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <!-- Modal: Konfirmasi Remidi -->
    <div v-if="remidiTarget" class="modal d-block" style="background:rgba(0,0,0,.5)">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <div class="modal-header border-0">
                    <h6 class="modal-title fw-bold">
                        <i class="fa fa-redo text-warning me-2"></i>Konfirmasi Remidi
                    </h6>
                    <button class="btn-close" @click="remidiTarget = null"></button>
                </div>
                <div class="modal-body">
                    <p class="small mb-1">Anda akan mengikuti <strong>ujian remidi</strong> untuk skema:</p>
                    <p class="fw-bold mb-3">{{ remidiTarget?.classroom?.title }}</p>
                    <p class="small text-muted mb-0">
                        Remidi hanya mengulang ujian tulis (Pilihan Ganda & Esai). Formulir dan dokumen tidak perlu diisi ulang.
                        Kesempatan remidi hanya <strong>1 kali</strong>.
                    </p>
                </div>
                <div class="modal-footer border-0">
                    <button class="btn btn-warning" @click="doRemidi" :disabled="processing">
                        <i class="fa fa-redo me-1"></i>{{ processing ? 'Memproses...' : 'Konfirmasi Remidi' }}
                    </button>
                    <button class="btn btn-gray-100 border" @click="remidiTarget = null">Batal</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal: Konfirmasi Revisi -->
    <div v-if="revisiTarget" class="modal d-block" style="background:rgba(0,0,0,.5)">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <div class="modal-header border-0">
                    <h6 class="modal-title fw-bold">
                        <i class="fa fa-edit text-warning me-2"></i>Revisi Permohonan
                    </h6>
                    <button class="btn-close" @click="revisiTarget = null"></button>
                </div>
                <div class="modal-body">
                    <p class="small mb-2">Permohonan akan dikembalikan ke status <strong>Draft</strong> sehingga Anda dapat memperbaiki dan submit ulang.</p>
                    <div v-if="revisiTarget.admin_notes" class="alert alert-danger p-2 small">
                        <strong>Alasan penolakan:</strong> {{ revisiTarget.admin_notes }}
                    </div>
                    <p class="small text-muted mb-0">Data formulir, tanda tangan, dan dokumen yang sudah diupload akan tetap tersimpan.</p>
                </div>
                <div class="modal-footer border-0">
                    <button class="btn btn-warning" @click="confirmRevisi" :disabled="processing">
                        <i class="fa fa-edit me-1"></i>{{ processing ? 'Memproses...' : 'Mulai Revisi' }}
                    </button>
                    <button class="btn btn-gray-100 border" @click="revisiTarget = null">Batal</button>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
import LayoutPeserta from '../../../Layouts/Peserta.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { reactive, ref } from 'vue';

export default {
    layout: LayoutPeserta,
    components: { Head, Link },
    props: {
        applications: Array,
        tugas_accept: String,
    },

    setup() {
        const processing   = ref(false);
        const revisiTarget = ref(null);
        const remidiTarget = ref(null);

        // Upload tugas per permohonan (key = application id)
        const tugasFiles     = reactive({});
        const tugasErrors    = reactive({});
        const tugasInputKey  = reactive({});
        const uploadingId    = ref(null);
        const uploadProgress = ref(0);

        const uploadTugas = (app) => {
            const file = tugasFiles[app.id];
            if (!file) return;

            uploadingId.value    = app.id;
            uploadProgress.value = 0;
            tugasErrors[app.id]  = '';

            router.post(`/peserta/aplikasi/${app.id}/tugas`, { file }, {
                forceFormData: true,
                preserveScroll: true,
                onProgress: (e) => { uploadProgress.value = e?.percentage ?? 0; },
                onSuccess: () => {
                    tugasFiles[app.id]    = null;
                    tugasInputKey[app.id] = (tugasInputKey[app.id] ?? 0) + 1; // kosongkan <input type=file>
                },
                onError: (errors) => { tugasErrors[app.id] = errors.file ?? 'Gagal mengunggah tugas.'; },
                onFinish: () => { uploadingId.value = null; },
            });
        };

        const formatDateTime = (dt) =>
            new Date(dt).toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' });

        const statusLabel = (status) => ({
            draft:     'Draft',
            submitted: 'Disubmit',
            approved:  'Disetujui',
            rejected:  'Ditolak',
        }[status] ?? status);

        const statusBadge = (status) => ({
            draft:     'bg-secondary',
            submitted: 'bg-warning text-gray-800',
            approved:  'bg-success',
            rejected:  'bg-danger',
        }[status] ?? 'bg-secondary');

        const appSteps = (app) => [
            { label: 'Formulir',  done: !!app.signature_form_path },
            { label: 'Pakta',     done: !!app.pakta_signed_at },
            { label: 'Dokumen',   done: app.docs_required > 0 && app.docs_uploaded >= app.docs_required },
            { label: 'Submit',    done: app.status !== 'draft' },
        ];

        const openRevisiModal = (app) => { revisiTarget.value = app; };

        const confirmRevisi = () => {
            if (!revisiTarget.value) return;
            processing.value = true;
            router.post(`/peserta/aplikasi/${revisiTarget.value.id}/revisi`, {}, {
                onFinish: () => { processing.value = false; revisiTarget.value = null; },
            });
        };

        const confirmRemidi = (app) => { remidiTarget.value = app; };

        const doRemidi = () => {
            if (!remidiTarget.value) return;
            processing.value = true;
            router.post(`/peserta/remidi/${remidiTarget.value.exam_session_id}`, {}, {
                onFinish: () => { processing.value = false; remidiTarget.value = null; },
            });
        };

        return {
            statusLabel, statusBadge, appSteps, processing, revisiTarget, remidiTarget, openRevisiModal, confirmRevisi, confirmRemidi, doRemidi,
            tugasFiles, tugasErrors, tugasInputKey, uploadingId, uploadProgress, uploadTugas, formatDateTime,
        };
    },
}
</script>
