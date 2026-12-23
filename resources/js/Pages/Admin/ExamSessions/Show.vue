<template>
    <Head>
        <title>{{ exam_session.title }} - Sesi Ujian</title>
    </Head>
    <div class="container-fluid mb-5 mt-5">
        <div class="row">
            <div class="col-md-12">

                <BackBar href="/admin/exam_sessions">
                    <Link :href="`/admin/exam_sessions/${exam_session.id}/edit`" class="btn btn-md btn-info border-0 shadow">
                        <i class="fa fa-pencil-alt me-2"></i> Edit Sesi
                    </Link>
                </BackBar>

                <SessionNav :session="exam_session" active="peserta" />

                <div v-if="$page.props.session.success" class="alert alert-success border-0 shadow mb-3">
                    {{ $page.props.session.success }}
                </div>
                <div v-if="Object.keys(errors ?? {}).some(k => k !== 'pengambil_keputusan_id')" class="alert alert-danger border-0 shadow mb-3">
                    {{ errors.assignments ?? 'Penugasan gagal disimpan. Muat ulang halaman lalu coba lagi.' }}
                </div>

                <!-- Detail sesi -->
                <SectionCard title="Detail Sesi" icon="fa-stopwatch">
                        <div class="row g-3 small">
                            <div class="col-6 col-md-3">
                                <div class="text-muted">Skema</div>
                                <div class="fw-bolder">{{ skema ?? '—' }}</div>
                            </div>
                            <div class="col-6 col-md-3">
                                <div class="text-muted">Ujian Pilihan Ganda</div>
                                <div class="fw-bolder">{{ exam_session.exam_pg?.title ?? '—' }}</div>
                            </div>
                            <div class="col-6 col-md-3">
                                <div class="text-muted">Ujian Esai</div>
                                <div class="fw-bolder">{{ exam_session.exam_esai?.title ?? '—' }}</div>
                            </div>
                            <div class="col-6 col-md-3">
                                <div class="text-muted">Ujian Praktik/Keterampilan</div>
                                <div class="fw-bolder">
                                    <template v-if="exam_session.exam_praktik">
                                        <span v-if="exam_session.exam_praktik2" class="text-muted fw-normal">1.</span>
                                        {{ exam_session.exam_praktik.title }}
                                        <span class="text-muted fw-normal">· {{ exam_session.exam_praktik.duration ? exam_session.exam_praktik.duration + ' menit' : 'tanpa batas waktu' }}</span>
                                        <!-- Bagian 2: waktu & unggahan sendiri -->
                                        <div v-if="exam_session.exam_praktik2">
                                            <span class="text-muted fw-normal">2.</span>
                                            {{ exam_session.exam_praktik2.title }}
                                            <span class="text-muted fw-normal">· {{ exam_session.exam_praktik2.duration ? exam_session.exam_praktik2.duration + ' menit' : 'tanpa batas waktu' }}</span>
                                        </div>
                                    </template>
                                    <span v-else class="text-muted fw-normal">— (Upload Tugas)</span>
                                </div>
                            </div>
                            <div class="col-6 col-md-3">
                                <div class="text-muted">Wawancara · Verifikasi TUK</div>
                                <div>
                                    <StatusBadge :tone="exam_session.has_wawancara ? 'accent' : 'neutral'" :label="exam_session.has_wawancara ? 'Wawancara' : 'Tanpa wawancara'" />
                                    <StatusBadge v-if="exam_session.verifikasi_tuk" tone="accent" label="FR.TUK.06" class="ms-1" />
                                </div>
                            </div>
                            <div class="col-6 col-md-3">
                                <div class="text-muted">Mulai</div>
                                <div class="fw-bolder">{{ formatDate(exam_session.start_time) }}</div>
                            </div>
                            <div class="col-6 col-md-3">
                                <div class="text-muted">Selesai</div>
                                <div class="fw-bolder">{{ formatDate(exam_session.end_time) }}</div>
                            </div>
                            <!-- Penunjukan Pengambil Keputusan: satu per sesi, berlaku untuk semua peserta -->
                            <div class="col-12 col-md-6">
                                <div class="text-muted">Pengambil Keputusan</div>
                                <div class="d-flex align-items-start gap-2">
                                    <div class="flex-grow-1 pk-select">
                                        <SearchSelect v-model="pkId" :options="pkOptions"
                                            empty-label="— Belum ditunjuk —" search-placeholder="Ketik nama Pengambil Keputusan..." />
                                    </div>
                                    <button v-if="pkDirty" @click="savePk" :disabled="savingPk" class="btn btn-sm btn-success border-0 shadow text-nowrap">
                                        <i class="fa fa-save me-1"></i> {{ savingPk ? 'Menyimpan...' : 'Simpan' }}
                                    </button>
                                </div>
                                <div v-if="errors?.pengambil_keputusan_id" class="text-danger mt-1">{{ errors.pengambil_keputusan_id }}</div>
                                <div v-else-if="!pengambil_keputusan_options.length" class="text-muted mt-1">
                                    <i class="fa fa-info-circle me-1"></i>Belum ada user ber-role Pengambil Keputusan — tambahkan di Kelola User.
                                </div>
                                <div v-else-if="!exam_session.pengambil_keputusan_id" class="text-danger mt-1">
                                    <i class="fa fa-exclamation-circle me-1"></i>Belum ditunjuk — sesi ini belum bisa diverifikasi Pengambil Keputusan.
                                </div>
                                <div v-else class="text-muted mt-1">Berlaku untuk semua peserta sesi ini. Setelah diverifikasi PK, peserta diverifikasi &amp; difinalisasi Manajer Sertifikasi.</div>
                            </div>
                        </div>
                </SectionCard>

                <!-- Peserta & penugasan asesor -->
                <SectionCard title="Peserta & Asesor" icon="fa-users">
                    <template #meta>
                        {{ students.length }} peserta<template v-if="students.length"> · Klik kolom asesor lalu ketik namanya untuk mencari ({{ asesors.length }} asesor).
                        Angka di samping nama = jumlah peserta sesi ini yang sudah ditugaskan ke asesor itu.</template>
                    </template>
                    <template #actions>
                        <Link :href="`/admin/exam_sessions/${exam_session.id}/enrolle/create`" class="btn btn-primary border-0 shadow">
                            <i class="fa fa-user-plus me-1"></i> Enroll Peserta
                        </Link>
                        <button v-if="students.length" @click="save" :disabled="saving" class="btn btn-success border-0 shadow">
                            <i class="fa fa-save me-1"></i> {{ saving ? 'Menyimpan...' : 'Simpan Penugasan' }}
                        </button>
                    </template>

                        <div class="table-responsive">
                            <table class="table table-bordered table-centered mb-0 rounded">
                                <thead class="thead-dark">
                                    <tr class="border-0">
                                        <th class="border-0 rounded-start" style="width:4%">No.</th>
                                        <th class="border-0">No Peserta</th>
                                        <th class="border-0">Nama</th>
                                        <th class="border-0">Permohonan</th>
                                        <th class="border-0" style="min-width:240px">Asesor</th>
                                        <th class="border-0 rounded-end text-center" style="width:6%">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="(row, i) in form" :key="row.student_id">
                                        <td class="fw-bold text-center">{{ i + 1 }}</td>
                                        <td class="text-nowrap">{{ students[i].no_participant }}</td>
                                        <!-- Volt memberi nowrap ke semua sel; nama panjang dibungkus supaya kolom Aksi tidak terdorong keluar -->
                                        <td class="text-wrap" style="min-width:180px">{{ students[i].name }}</td>
                                        <td>
                                            <Link v-if="students[i].application_id"
                                                :href="`/admin/applications/${students[i].application_id}?sesi=${exam_session.id}`"
                                                title="Buka permohonan">
                                                <StatusBadge :tone="statusTone(students[i].application_status)" :label="statusLabel(students[i].application_status)" />
                                            </Link>
                                            <span v-else class="small text-muted" title="Peserta di-enroll manual, tanpa permohonan di sesi ini">— enroll manual</span>
                                        </td>
                                        <td>
                                            <!-- Honor sudah dibayar → asesor dikunci (server juga menolak) -->
                                            <div v-if="students[i].honor_paid">
                                                <span class="fw-bolder">{{ asesorName(students[i].asesor_id) }}</span>
                                                <Link :href="`/admin/honor-asesor?status=dibayar&peran=asesor&penerima=${students[i].asesor_id}`" class="d-block small text-muted">
                                                    <i class="fa fa-lock me-1"></i>Honor sudah dibayar
                                                </Link>
                                            </div>
                                            <SearchSelect v-else v-model="row.user_id" :options="asesorOptions"
                                                empty-label="— Belum ditugaskan —" search-placeholder="Ketik nama asesor..." />
                                            <a v-if="students[i].asesor_id && students[i].fr_ak05_ready"
                                                :href="`/dokumen/laporan-asesmen/${exam_session.id}/${students[i].asesor_id}/download`"
                                                target="_blank" class="d-inline-block small mt-1" title="Download FR.AK.05">
                                                <i class="fa fa-file-pdf me-1"></i>FR.AK.05
                                            </a>
                                            <span v-else-if="students[i].asesor_id" class="d-inline-block small text-muted fst-italic mt-1">
                                                FR.AK.05 belum diisi oleh asesor
                                            </span>
                                        </td>
                                        <td class="text-center">
                                            <button @click.prevent="destroy(students[i])" class="btn btn-sm btn-danger border-0" title="Keluarkan dari sesi">
                                                <i class="fa fa-trash"></i>
                                            </button>
                                        </td>
                                    </tr>
                                    <tr v-if="students.length === 0">
                                        <td colspan="6" class="text-center text-muted py-5">
                                            <i class="fa fa-users fa-2x d-block mb-2 text-gray-300"></i>
                                            <strong class="d-block">Belum ada peserta di sesi ini</strong>
                                            <span class="small">Peserta masuk otomatis saat permohonannya disetujui, atau lewat tombol Enroll Peserta.</span>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <p v-if="inactive_count" class="small text-muted mt-2 mb-0">
                            <i class="fa fa-info-circle me-1"></i>{{ inactive_count }} akun nonaktif (akun lama hasil re-issue / gabung duplikat) tidak ditampilkan.
                        </p>

                        <!-- Muncul selama ada pilihan asesor yang belum disimpan -->
                        <div v-if="asesorDirty" class="unsaved-bar d-flex flex-wrap justify-content-between align-items-center gap-3 bg-gray-800 text-white rounded shadow px-3 py-2">
                            <span class="small"><i class="fa fa-exclamation-circle me-1"></i>Ada {{ changedCount }} perubahan penugasan yang belum disimpan.</span>
                            <button @click="save" :disabled="saving" class="btn btn-sm btn-success border-0">
                                <i class="fa fa-save me-1"></i> {{ saving ? 'Menyimpan...' : 'Simpan Penugasan' }}
                            </button>
                        </div>
                </SectionCard>

            </div>
        </div>
    </div>
</template>

<script>
import LayoutAdmin from '../../../Layouts/Admin.vue';
import StatusBadge from '../../../Components/StatusBadge.vue';
import SessionNav from '../../../Components/SessionNav.vue';
import BackBar from '../../../Components/Admin/BackBar.vue';
import SectionCard from '../../../Components/SectionCard.vue';
import SearchSelect from '../../../Components/SearchSelect.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import Swal from 'sweetalert2';

const UNSAVED_MESSAGE = 'Perubahan penugasan asesor / Pengambil Keputusan belum disimpan. Tinggalkan halaman ini?';

export default {
    layout: LayoutAdmin,
    components: { Head, Link, StatusBadge, SessionNav, SearchSelect, BackBar, SectionCard },
    props: {
        errors:         Object,
        exam_session:   Object,
        // [{ id, no_participant, name, application_id, application_status, asesor_id, honor_paid }]
        students:       Array,
        inactive_count: Number,
        asesors:        Array,
        // User ber-role Pengambil Keputusan [{ id, name }]
        pengambil_keputusan_options: Array,
        // Peserta yang sudah dicentang Verifikasi PK — peringatan saat penunjukan diganti
        pk_verified_count: Number,
    },

    data() {
        return {
            saving:   false,
            form:     this.buildForm(),
            pkId:     this.exam_session.pengambil_keputusan_id ?? null,
            savingPk: false,
        };
    },

    computed: {
        skema() {
            return this.exam_session.exam_pg?.classroom?.title ?? this.exam_session.exam_esai?.classroom?.title
                ?? this.exam_session.exam_praktik?.classroom?.title;
        },
        changedCount() {
            return this.form.filter((row, i) => row.user_id !== (this.students[i]?.asesor_id ?? null)).length;
        },
        asesorDirty() {
            return this.changedCount > 0;
        },
        pkDirty() {
            return this.pkId !== (this.exam_session.pengambil_keputusan_id ?? null);
        },
        dirty() {
            return this.asesorDirty || this.pkDirty;
        },
        pkOptions() {
            return this.pengambil_keputusan_options.map(u => ({ value: u.id, label: u.name }));
        },
        // Pilihan asesor + jumlah peserta sesi ini (di form, termasuk yang belum disimpan) yang ditugaskan kepadanya.
        asesorOptions() {
            const load = {};
            this.form.forEach(r => { if (r.user_id) load[r.user_id] = (load[r.user_id] ?? 0) + 1; });

            return this.asesors.map(a => ({
                value: a.id,
                label: a.name,
                hint:  load[a.id] ? `${load[a.id]} peserta` : '',
            }));
        },
    },

    watch: {
        students() {
            this.form = this.buildForm();
        },
        'exam_session.pengambil_keputusan_id'(id) {
            this.pkId = id ?? null;
        },
    },

    mounted() {
        // Pindah tab / halaman lain saat masih ada pilihan asesor yang belum disimpan → tanya dulu.
        this.removeBeforeVisit = router.on('before', (event) => {
            if (this.dirty && event.detail.visit.method === 'get' && !window.confirm(UNSAVED_MESSAGE)) {
                event.preventDefault();
            }
        });
        window.addEventListener('beforeunload', this.onBeforeUnload);
    },

    beforeUnmount() {
        this.removeBeforeVisit?.();
        window.removeEventListener('beforeunload', this.onBeforeUnload);
    },

    methods: {
        buildForm() {
            return this.students.map(s => ({ student_id: s.id, user_id: s.asesor_id ?? null }));
        },

        // User yang role asesornya sudah dicabut tidak ada di daftar pilihan
        asesorName(id) {
            return this.asesors.find(a => a.id === id)?.name ?? 'Asesor (tidak aktif)';
        },

        onBeforeUnload(event) {
            if (this.dirty) {
                event.preventDefault();
                event.returnValue = '';
            }
        },

        save() {
            this.saving = true;
            router.post(
                `/admin/penilaian/${this.exam_session.id}/penugasan`,
                { assignments: this.form },
                {
                    preserveScroll: true,
                    onFinish: () => { this.saving = false; },
                }
            );
        },

        savePk() {
            const submit = () => {
                this.savingPk = true;
                router.post(
                    `/admin/exam_sessions/${this.exam_session.id}/pengambil-keputusan`,
                    { pengambil_keputusan_id: this.pkId },
                    {
                        preserveScroll: true,
                        onFinish: () => { this.savingPk = false; },
                    }
                );
            };

            // PK lama sudah mencentang sebagian peserta: centang itu tetap tercatat atas namanya.
            if (!this.exam_session.pengambil_keputusan_id || !this.pk_verified_count) {
                submit();
                return;
            }

            Swal.fire({
                title: 'Ganti Pengambil Keputusan?',
                html: `${this.pk_verified_count} peserta sudah dicentang Verifikasi oleh Pengambil Keputusan sebelumnya. `
                    + 'Centang itu tetap tercatat atas nama PK lama; PK baru bisa melepas & mencentang ulang selama peserta belum diverifikasi Manajer Sertifikasi.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Ya, ganti',
                cancelButtonText: 'Batal',
            }).then((result) => { if (result.isConfirmed) submit(); });
        },

        destroy(student) {
            Swal.fire({
                title: 'Keluarkan dari sesi?',
                html: `<b>${this.escape(student.name)}</b> akan dihapus dari semua ujian di sesi ini.`
                    + (this.asesorDirty ? '<br><br>Perubahan penugasan asesor yang belum disimpan akan hilang.' : ''),
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                confirmButtonText: 'Ya, keluarkan',
                cancelButtonText: 'Batal',
            }).then((result) => {
                if (!result.isConfirmed) return;

                router.delete(`/admin/exam_sessions/${this.exam_session.id}/enrolle/${student.id}/destroy`, {
                    preserveScroll: true,
                    onSuccess: () => Swal.fire({ title: 'Dihapus', text: 'Peserta dikeluarkan dari sesi.', icon: 'success', timer: 2000, showConfirmButton: false }),
                });
            });
        },

        escape(text) {
            const el = document.createElement('div');
            el.textContent = text ?? '';
            return el.innerHTML;
        },

        formatDate(dt) {
            return dt
                ? new Date(dt).toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' })
                : '—';
        },

        statusLabel(s) {
            return { draft: 'Draft', submitted: 'Disubmit', approved: 'Disetujui', rejected: 'Ditolak' }[s] ?? s;
        },

        // tone badge senada dengan daftar Permohonan
        statusTone(s) {
            return { draft: 'neutral', submitted: 'secondary', approved: 'success', rejected: 'danger' }[s] ?? 'neutral';
        },
    },
}
</script>

<style scoped>
.pk-select {
    max-width: 360px;
}
/* position: sticky tidak menempel di dalam main.content (Volt memberi overflow: hidden), jadi bar ini fixed */
.unsaved-bar {
    position: fixed;
    right: 1.5rem;
    bottom: 1.5rem;
    z-index: 1030;
    max-width: calc(100vw - 3rem);
}
</style>
