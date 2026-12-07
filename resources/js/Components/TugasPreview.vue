<template>
    <Head><title>Tugas {{ student.no_participant }} — {{ student.name }}</title></Head>
    <div class="container-fluid mb-5 mt-5">
        <div class="row">
            <div class="col-md-12">

                <div class="card border-0 shadow mb-4">
                    <div class="card-body d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div class="text-break">
                            <h5 class="mb-1"><i class="fa fa-file-alt me-2"></i>Tugas Peserta</h5>
                            <div class="small text-muted">{{ student.no_participant }} — {{ student.name }} · {{ examSession.title }}</div>
                            <div v-if="tugas.part_title" class="small fw-bolder mt-1"><template v-if="tugas.bagian">Bagian {{ tugas.bagian }}: </template>{{ tugas.part_title }}</div>
                            <div class="small mt-1">
                                <span class="fw-bolder">{{ tugas.original_filename }}</span>
                                <span class="text-muted"> · {{ fileSize }}<template v-if="uploadedAt"> · diupload {{ uploadedAt }}</template></span>
                            </div>
                        </div>
                        <a :href="`${baseUrl}/unduh${query}`" class="btn btn-primary border-0 shadow">
                            <i class="fa fa-download me-1"></i> Unduh
                        </a>
                    </div>
                </div>

                <div class="card border-0 shadow">
                    <div class="card-body bg-gray-100 p-2 p-md-3">
                        <FilePreview :url="`${baseUrl}/file${query}`" :type="tugas.type" :name="tugas.original_filename"
                            :previewable="tugas.previewable" />
                        <div v-if="!tugas.previewable" class="text-center pb-4">
                            <a :href="`${baseUrl}/unduh${query}`" class="btn btn-primary border-0 shadow">
                                <i class="fa fa-download me-1"></i> Unduh
                            </a>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </div>
</template>

<script>
import { Head } from '@inertiajs/vue3';
import FilePreview from './FilePreview.vue';

// Halaman pratinjau tugas peserta (tab baru) — dipakai portal asesor (Penilaian
// Wawancara) dan admin (Rekap Hasil). baseUrl = route pratinjau masing-masing portal;
// isi file di `${baseUrl}/file`, unduhan di `${baseUrl}/unduh`.
export default {
    components: { Head, FilePreview },

    props: {
        examSession: Object,
        student: Object,
        tugas: Object,
        baseUrl: String,
    },

    computed: {
        // Bagian 2 Ujian Praktik/Keterampilan → ?bagian=2 pada route file/unduh (bagian 1 tanpa query); bagian 0 = tugas sebelum praktik
        query() {
            return this.tugas.bagian !== 1 ? `?bagian=${this.tugas.bagian}` : '';
        },
        fileSize() {
            const kb = (this.tugas.file_size ?? 0) / 1024;
            return kb >= 1024 ? `${(kb / 1024).toFixed(1)} MB` : `${Math.max(1, Math.round(kb))} KB`;
        },
        uploadedAt() {
            return this.tugas.uploaded_at
                ? new Date(this.tugas.uploaded_at).toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' })
                : null;
        },
    },

}
</script>
