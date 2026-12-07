<template>
  <!-- Berkas yang sudah diunggah peserta + pratinjau (PDF, gambar, DOCX) untuk memastikan berkasnya benar -->
  <div class="alert alert-success border-0 shadow">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
      <div class="text-break">
        <i class="fa fa-check-circle me-2"></i>
        {{ label }}: <strong>{{ file.name }}</strong>
        <div class="small text-muted">
          <template v-if="size">{{ size }}</template>
          <template v-if="size && uploadedAt"> · </template>
          <template v-if="uploadedAt">Diunggah pada {{ uploadedAt }}</template>
        </div>
      </div>
      <div class="d-flex flex-wrap gap-2">
        <button v-if="file.previewable" type="button" class="btn btn-sm btn-outline-success bg-white" @click="open = !open">
          <i class="fa me-1" :class="open ? 'fa-eye-slash' : 'fa-eye'"></i>{{ open ? 'Tutup Pratinjau' : 'Lihat Pratinjau' }}
        </button>
        <a v-if="downloadUrl" :href="downloadUrl" class="btn btn-sm btn-outline-success bg-white" download>
          <i class="fa fa-download me-1"></i>Unduh
        </a>
      </div>
    </div>
    <div v-if="!file.previewable" class="small mt-2 text-gray-800">
      <i class="fa fa-info-circle me-1"></i>Pratinjau hanya tersedia untuk PDF, gambar (JPG/PNG) dan DOCX.
      Berkas .{{ String(file.type || '').toUpperCase() }} tidak bisa ditampilkan<template v-if="downloadUrl"> — tekan <strong>Unduh</strong>
      lalu buka berkasnya untuk memastikan isinya benar</template><template v-else> — pastikan isinya sudah benar sebelum mengunggah</template>.
    </div>
    <div v-if="open && file.previewable" class="mt-3 bg-gray-100 rounded p-2">
      <FilePreview :key="`${url}|${file.uploaded_at}`" :url="url" :type="file.type" :name="file.name" height="70vh" />
    </div>
  </div>
</template>

<script>
import FilePreview from '../FilePreview.vue'

export default {
  name: 'UploadedFileCard',
  components: { FilePreview },
  props: {
    // { name, size, uploaded_at, type, previewable }
    file:  { type: Object, required: true },
    url:   { type: String, required: true },   // endpoint isi berkas (inline)
    downloadUrl: { type: String, default: '' }, // unduh berkas apa adanya (semua tipe)
    label: { type: String, default: 'Sudah diunggah' },
  },
  data() {
    return { open: false }
  },
  computed: {
    size() {
      const b = this.file.size
      if (!b) return ''
      const kb = b / 1024
      return kb >= 1024 ? `${(kb / 1024).toFixed(1)} MB` : `${Math.max(1, Math.round(kb))} KB`
    },
    // Tanggal dari server (ISO UTC) → waktu lokal perangkat peserta
    uploadedAt() {
      const d = this.file.uploaded_at ? new Date(this.file.uploaded_at) : null
      return d && !isNaN(d) ? d.toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' }) : ''
    },
  },
  watch: {
    // Berkas diganti → tutup pratinjau lama
    'file.uploaded_at'() {
      this.open = false
    },
  },
}
</script>
