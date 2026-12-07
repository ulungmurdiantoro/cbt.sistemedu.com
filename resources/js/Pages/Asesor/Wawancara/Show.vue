<template>
    <Head><title>Penilaian Wawancara — {{ exam_session.title }}</title></Head>
    <div class="container-fluid mb-5 mt-5">
        <div class="row">
            <div class="col-md-12">

                <SessionHeader title="Penilaian Wawancara" icon="fa-comments" :exam-session="exam_session"
                    :extra="[{ label: 'Bobot', value: `${(bobot * 100).toFixed(1)}% dari nilai akhir` }]" />

                <PageGuide storage-key="asesor.wawancara"><GuideWawancara /></PageGuide>

                <div v-if="successMsg" class="alert alert-success alert-dismissible">
                    {{ successMsg }}
                    <button type="button" class="btn-close" @click="successMsg = ''"></button>
                </div>

                <!-- Rubrik Indikator Penilaian Wawancara — sama untuk semua skema (App\Support\RubrikWawancara) -->
                <div v-if="students.length" class="card border-0 shadow mb-3">
                    <div class="card-body py-3">
                        <button type="button" class="btn btn-link p-0 fw-bolder text-gray-800 text-decoration-none w-100 text-start"
                            @click="openRubrik = !openRubrik">
                            <i :class="openRubrik ? 'fa fa-chevron-down' : 'fa fa-chevron-right'" class="me-2 text-muted"></i>
                            <i class="fa fa-book-open me-1 text-primary"></i> Rubrik Penilaian Wawancara
                            <span class="small text-muted fw-normal ms-1">— indikator per rentang nilai untuk kriteria A–C</span>
                        </button>
                        <div v-if="openRubrik" class="table-responsive mt-3">
                            <table class="table table-bordered table-sm mb-0 rubrik-table">
                                <thead class="table-dark">
                                    <tr>
                                        <th style="min-width:160px">Indikator</th>
                                        <th v-for="p in rubrik.pita" :key="p.kode" class="text-center" style="min-width:180px">{{ p.label }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="(k, kolom, idx) in rubrik.kriteria" :key="kolom">
                                        <td class="fw-bolder">({{ 'ABC'[idx] }}) {{ k.nama }}</td>
                                        <td v-for="p in rubrik.pita" :key="p.kode">{{ k.deskripsi[p.kode] }}</td>
                                    </tr>
                                </tbody>
                            </table>
                            <div class="small text-muted mt-2">
                                Hanya panduan: tetap ketik nilai 0–100 per kriteria. Di bawah setiap isian muncul rentang yang sesuai
                                dengan nilainya (arahkan kursor untuk melihat deskripsinya).
                                <template v-if="!praktik_terpisah">Kriteria (D) Worksheet dinilai dari hasil tugas peserta, tanpa deskripsi indikator.</template>
                            </div>
                        </div>
                    </div>
                </div>

                <div v-if="students.length === 0" class="alert alert-info">
                    Tidak ada peserta yang ditugaskan di sesi ini.
                </div>

                <SectionCard v-else title="Daftar Peserta" icon="fa-users">
                    <template #meta>Selesai dinilai: {{ scoredCount }} / {{ form.length }} · Rata-rata: {{ colAvg('total') }}</template>
                    <template #actions>
                        <button @click="saveAll" :disabled="saving" class="btn btn-success border-0 shadow">
                            <i class="fa fa-save me-1"></i>
                            {{ saving ? 'Menyimpan...' : 'Simpan Semua Nilai' }}
                        </button>
                    </template>

                        <div class="table-responsive">
                            <table class="table table-bordered table-sm align-middle mb-0">
                                <thead class="table-dark">
                                    <tr>
                                        <th class="text-center" style="width:4%">No.</th>
                                        <th class="text-center" style="min-width:100px">No Peserta</th>
                                        <th style="min-width:160px">Nama</th>
                                        <th class="text-center" style="min-width:100px">Tugas</th>
                                        <th class="text-center" style="min-width:100px" title="Gaya Wawancara">(A) Gaya</th>
                                        <th class="text-center" style="min-width:110px" title="Penguasaan Materi">(B) Penguasaan</th>
                                        <th class="text-center" style="min-width:110px" title="Kemampuan Menghadapi Pertanyaan">(C) Pertanyaan</th>
                                        <th v-if="!praktik_terpisah" class="text-center" style="min-width:110px" title="Hasil Pengerjaan Worksheet Ujian Keterampilan">(D) Worksheet</th>
                                        <th class="text-center" style="min-width:100px">Total</th>
                                        <th style="min-width:160px">Catatan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="(row, i) in form" :key="row.student_id">
                                        <td class="text-center">{{ i + 1 }}</td>
                                        <td class="text-center fw-bold">
                                            {{ students[i]?.no_participant ?? '-' }}
                                        </td>
                                        <td>{{ students[i]?.name ?? '-' }}</td>

                                        <td class="text-center text-nowrap">
                                            <template v-if="students[i] && tugas[students[i].id]">
                                                <!-- Satu tombol per unggahan; Ujian Praktik/Keterampilan dua bagian → tombol bernomor bagian -->
                                                <a v-for="t in tugas[students[i].id]" :key="t.bagian"
                                                    :href="tugasUrl(students[i], t.bagian)" target="_blank"
                                                    :title="tugasTitle(t)"
                                                    class="btn btn-sm btn-outline-primary me-1">
                                                    <!-- bagian 0 = tugas yang diunggah sebelum Ujian Praktik ditambahkan (hanya dilihat) -->
                                                    <i class="fa fa-eye"></i><span v-if="t.bagian === 0" class="ms-1">Tugas</span><span v-else-if="hasParts" class="ms-1">{{ t.bagian }}</span>
                                                </a>
                                                <!-- <a :href="`${tugasUrl(students[i])}/unduh`"
                                                    :title="`Unduh ${tugas[students[i].id].original_filename}`"
                                                    class="btn btn-sm btn-outline-primary">
                                                    <i class="fa fa-download"></i>
                                                </a> -->
                                            </template>
                                            <span v-else class="text-muted">-</span>
                                        </td>

                                        <td class="text-center">
                                            <input type="number" min="0" max="100" step="0.01"
                                                v-model.number="row.gaya_wawancara"
                                                @input="recalcTotal(i)"
                                                class="form-control form-control-sm text-center"
                                                style="width:90px;margin:auto"
                                                placeholder="0–100" />
                                            <div v-if="pita(row.gaya_wawancara)" class="pita-hint" :title="rubrik.kriteria.gaya_wawancara.deskripsi[pita(row.gaya_wawancara)]">{{ pitaLabel(row.gaya_wawancara) }}</div>
                                        </td>
                                        <td class="text-center">
                                            <input type="number" min="0" max="100" step="0.01"
                                                v-model.number="row.penguasaan_materi"
                                                @input="recalcTotal(i)"
                                                class="form-control form-control-sm text-center"
                                                style="width:90px;margin:auto"
                                                placeholder="0–100" />
                                            <div v-if="pita(row.penguasaan_materi)" class="pita-hint" :title="rubrik.kriteria.penguasaan_materi.deskripsi[pita(row.penguasaan_materi)]">{{ pitaLabel(row.penguasaan_materi) }}</div>
                                        </td>
                                        <td class="text-center">
                                            <input type="number" min="0" max="100" step="0.01"
                                                v-model.number="row.kemampuan_hadapi_pertanyaan"
                                                @input="recalcTotal(i)"
                                                class="form-control form-control-sm text-center"
                                                style="width:90px;margin:auto"
                                                placeholder="0–100" />
                                            <div v-if="pita(row.kemampuan_hadapi_pertanyaan)" class="pita-hint" :title="rubrik.kriteria.kemampuan_hadapi_pertanyaan.deskripsi[pita(row.kemampuan_hadapi_pertanyaan)]">{{ pitaLabel(row.kemampuan_hadapi_pertanyaan) }}</div>
                                        </td>
                                        <td v-if="!praktik_terpisah" class="text-center">
                                            <input type="number" min="0" max="100" step="0.01"
                                                v-model.number="row.hasil_worksheet"
                                                @input="recalcTotal(i)"
                                                class="form-control form-control-sm text-center"
                                                style="width:90px;margin:auto"
                                                placeholder="0–100" />
                                        </td>
                                        <td class="text-center fw-bold">
                                            <span :class="row.total > 0 ? 'text-success' : 'text-muted'">
                                                {{ row.total.toFixed(2) }}
                                            </span>
                                        </td>
                                        <td>
                                            <input type="text" v-model="row.catatan"
                                                class="form-control form-control-sm"
                                                placeholder="Opsional..." />
                                        </td>
                                    </tr>
                                </tbody>
                                <tfoot class="table-secondary">
                                    <tr>
                                        <td colspan="4" class="fw-bold">Rata-rata Sesi</td>
                                        <td class="text-center fw-bold">{{ colAvg('gaya_wawancara') }}</td>
                                        <td class="text-center fw-bold">{{ colAvg('penguasaan_materi') }}</td>
                                        <td class="text-center fw-bold">{{ colAvg('kemampuan_hadapi_pertanyaan') }}</td>
                                        <td v-if="!praktik_terpisah" class="text-center fw-bold">{{ colAvg('hasil_worksheet') }}</td>
                                        <td class="text-center fw-bold text-success">{{ colAvg('total') }}</td>
                                        <td></td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>

                        <div class="mt-3 small text-muted border-top pt-2">
                            <div class="fw-bolder mb-1">Keterangan Kolom:</div>
                            <div class="row g-1">
                                <div class="col-md-6"><span class="fw-bolder">(A) Gaya</span> — Gaya Wawancara</div>
                                <div class="col-md-6"><span class="fw-bolder">(B) Penguasaan</span> — Penguasaan Materi</div>
                                <div class="col-md-6"><span class="fw-bolder">(C) Pertanyaan</span> — Kemampuan Menghadapi Pertanyaan</div>
                                <div v-if="!praktik_terpisah" class="col-md-6"><span class="fw-bolder">(D) Worksheet</span> — Hasil Pengerjaan Worksheet Ujian Keterampilan</div>
                            </div>
                            <div v-if="praktik_terpisah" class="mt-1">* Total = rata-rata (A + B + C). Ujian Keterampilan dinilai di halaman <strong>Nilai Praktik/Keterampilan</strong> (tombol Praktik/Keterampilan di dashboard).</div>
                            <div class="mt-1">* Total = rata-rata kriteria — bobot {{ (bobot * 100).toFixed(1) }}% baru diterapkan saat menghitung Nilai Akhir</div>
                        </div>
                </SectionCard>

            </div>
        </div>
    </div>
</template>

<script>
import LayoutAsesor from '../../../Layouts/Asesor.vue';
import { Head, router } from '@inertiajs/vue3';
import PageGuide from '../../../Components/PageGuide.vue';
import GuideWawancara from '../../../Components/Guide/Asesor/Wawancara.vue';
import SessionHeader from '../../../Components/Asesor/SessionHeader.vue';
import SectionCard from '../../../Components/SectionCard.vue';

export default {
    layout: LayoutAsesor,
    components: { Head, PageGuide, GuideWawancara, SessionHeader, SectionCard },

    props: {
        exam_session: Object,
        students: Array,
        assessments: Object,
        // { [student_id]: [{ bagian, original_filename }] }
        tugas: Object,
        // Judul bagian Ujian Praktik/Keterampilan { [bagian]: judul } — kosong bila hanya satu bagian
        tugas_parts: { type: Object, default: () => ({}) },
        bobot: Number,
        // Keterampilan dinilai di halaman Nilai Praktik/Keterampilan → kolom (D) Worksheet disembunyikan
        praktik_terpisah: { type: Boolean, default: false },
        // Rubrik Indikator Penilaian Wawancara: { pita: [{kode, label}], kriteria: {kolom: {nama, deskripsi: {kode: teks}}} }
        rubrik: { type: Object, default: () => ({ pita: [], kriteria: {} }) },
    },

    data() {
        return {
            saving: false,
            successMsg: '',
            openRubrik: true,
            form: this.buildForm(),
        };
    },

    computed: {
        hasParts() {
            return Object.keys(this.tugas_parts).length > 1;
        },
        // Peserta yang keempat kriterianya sudah terisi
        scoredCount() {
            const filled = v => v !== null && v !== '' && !isNaN(v);
            const fields = r => [r.gaya_wawancara, r.penguasaan_materi, r.kemampuan_hadapi_pertanyaan]
                .concat(this.praktik_terpisah ? [] : [r.hasil_worksheet]);
            return this.form.filter(r => fields(r).every(filled)).length;
        },
    },

    methods: {
        // Kode pita rubrik untuk nilai n — sama dengan App\Support\RubrikWawancara::pita()
        pita(n) {
            if (n === null || n === '' || isNaN(n)) return null;
            n = Number(n);
            return n > 80 ? 'a' : n >= 71 ? 'b' : n >= 60 ? 'c' : 'd';
        },

        pitaLabel(n) {
            return this.rubrik.pita.find(p => p.kode === this.pita(n))?.label;
        },

        tugasUrl(student, bagian = 1) {
            return `/asesor/penilaian/${this.exam_session.id}/wawancara/tugas/${student.id}` + (bagian !== 1 ? `?bagian=${bagian}` : '');
        },

        tugasTitle(t) {
            if (t.bagian === 0) return `Tugas (diunggah sebelum Ujian Praktik, tidak dinilai): ${t.original_filename}`;
            const part = this.tugas_parts[t.bagian];
            return part ? `Bagian ${t.bagian} (${part}): ${t.original_filename}` : `Lihat ${t.original_filename}`;
        },

        buildForm() {
            return this.students.map(student => {
                const existing = this.assessments[student.id] ?? null;
                const gaya    = existing?.gaya_wawancara              ?? null;
                const peng    = existing?.penguasaan_materi           ?? null;
                const kemp    = existing?.kemampuan_hadapi_pertanyaan ?? null;
                const hasil   = existing?.hasil_worksheet             ?? null;

                return {
                    student_id:                  student.id,
                    gaya_wawancara:              gaya,
                    penguasaan_materi:           peng,
                    kemampuan_hadapi_pertanyaan: kemp,
                    hasil_worksheet:             this.praktik_terpisah ? null : hasil,
                    catatan:                     existing?.catatan ?? '',
                    total: this.calcTotal(gaya, peng, kemp, hasil),
                };
            });
        },

        calcTotal(g, p, k, h) {
            // Rata-rata 4 kriteria (skala 0-100) — SEJAJAR dengan nilai PG & esai.
            // Bobot wawancara diterapkan sekali saat Nilai Akhir dihitung, bukan
            // di sini (dulu double-weighting lewat faktor_wawancara).
            const vals = [g, p, k, h].filter(v => v !== null && v !== '' && !isNaN(v));
            if (!vals.length) return 0;
            const avg = vals.reduce((acc, v) => acc + Number(v), 0) / vals.length;
            return Math.round(avg * 100) / 100;
        },

        recalcTotal(i) {
            const r = this.form[i];
            r.total = this.calcTotal(
                r.gaya_wawancara,
                r.penguasaan_materi,
                r.kemampuan_hadapi_pertanyaan,
                r.hasil_worksheet,
            );
        },

        colAvg(field) {
            const vals = this.form
                .map(r => r[field])
                .filter(v => v !== null && v !== '' && !isNaN(v));
            if (!vals.length) return '—';
            return (vals.reduce((a, b) => a + Number(b), 0) / vals.length).toFixed(2);
        },

        saveAll() {
            this.saving = true;
            router.post(
                `/asesor/penilaian/${this.exam_session.id}/wawancara`,
                {
                    assessments: this.form.map(r => ({
                        student_id:                  r.student_id,
                        gaya_wawancara:              r.gaya_wawancara,
                        penguasaan_materi:           r.penguasaan_materi,
                        kemampuan_hadapi_pertanyaan: r.kemampuan_hadapi_pertanyaan,
                        hasil_worksheet:             r.hasil_worksheet,
                        catatan:                     r.catatan,
                    })),
                },
                {
                    onSuccess: () => { this.successMsg = 'Nilai wawancara berhasil disimpan.'; },
                    onFinish:  () => { this.saving = false; },
                }
            );
        },
    },
}
</script>

<style scoped>
.rubrik-table td { font-size: .8rem; vertical-align: top; white-space: normal; }
.pita-hint { font-size: .7rem; color: #6B7280; margin-top: 2px; cursor: help; white-space: nowrap; }
</style>
