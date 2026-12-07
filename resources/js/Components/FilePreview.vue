<template>
  <!--
    Pratinjau berkas unggahan peserta (PDF, gambar, DOCX, XLSX) — dipakai halaman pratinjau tugas asesor/admin
    (TugasPreview) dan halaman tugas/praktik peserta. `url` = endpoint yang mengirim isi berkas (inline).
  -->
  <div>
    <div v-if="!previewable" class="text-center py-4">
      <i class="fa fa-file fa-3x text-gray-400 mb-3"></i>
      <p class="mb-0">File <strong>.{{ String(type || '').toUpperCase() }}</strong> tidak bisa ditampilkan di browser.
        <slot name="not-previewable">Unduh untuk membukanya.</slot></p>
    </div>
    <template v-else>
      <div v-if="loading" class="text-center text-muted py-5">
        <i class="fa fa-spinner fa-spin me-2"></i>Memuat pratinjau...
      </div>
      <div v-if="error" class="alert alert-danger border-0 mb-0">{{ error }}</div>
      <iframe v-if="type === 'pdf' && blobUrl" :src="blobUrl" :title="name"
        class="d-block w-100 border-0 bg-white" :style="{ height }"></iframe>
      <img v-else-if="blobUrl" :src="blobUrl" :alt="name"
        class="d-block mx-auto mw-100 shadow-sm bg-white">
      <div ref="docx" class="docx-wrap" :style="type === 'docx' && !loading && !error ? { maxHeight: height } : null"></div>
      <XlsxPreview v-if="sheets" :sheets="sheets" :height="height" />
    </template>
  </div>
</template>

<script>
import axios from 'axios';
import XlsxPreview from './XlsxPreview.vue';

export const PREVIEWABLE_TYPES = ['pdf', 'jpg', 'jpeg', 'png', 'docx', 'xlsx'];

export default {
  name: 'FilePreview',
  components: { XlsxPreview },
  props: {
    url:         { type: String, required: true },
    type:        { type: String, default: '' },
    name:        { type: String, default: '' },
    previewable: { type: Boolean, default: true },
    height:      { type: String, default: '80vh' },
  },
  data() {
    return { loading: true, error: '', blobUrl: null, sheets: null };
  },
  mounted() {
    if (this.previewable) this.load();
  },
  beforeUnmount() {
    if (this.blobUrl) URL.revokeObjectURL(this.blobUrl);
  },
  methods: {
    // File diambil lewat XHR lalu ditampilkan dari blob: link file langsung sering
    // dicegat pengaturan browser / download manager (IDM) dan malah diunduh.
    async load() {
      try {
        const { data } = await axios.get(this.url, { responseType: 'blob' });

        if (this.type === 'docx') await this.renderDocx(data);
        else if (this.type === 'xlsx') await this.renderXlsx(data);
        else this.blobUrl = URL.createObjectURL(data);
      } catch (e) {
        this.error = e.response
          ? 'Gagal memuat pratinjau. Silakan unduh untuk membukanya.'
          : 'File tidak dapat ditampilkan — kemungkinan rusak atau formatnya tidak sesuai ekstensi.';
      } finally {
        this.loading = false;
      }
    },

    // Dibaca di browser (ExcelJS, dimuat hanya saat perlu) — tidak menambah beban server
    async renderXlsx(blob) {
      const { readXlsx } = await import('../Support/xlsxPreview.js');
      this.sheets = await readXlsx(blob);
    },

    async renderDocx(blob) {
      const { renderAsync } = await import('docx-preview');
      const container = this.$refs.docx;

      // altChunk dirender docx-preview sebagai <iframe srcdoc> berisi HTML dari dalam
      // file (bisa memuat script) — file peserta tidak tepercaya, jadi dimatikan.
      await renderAsync(blob, container, null, {
        renderAltChunks: false,
        renderComments:  false,
        renderChanges:   false,
        useBase64URL:    true,
      });

      // Link di dokumen dibuat mati (href bisa berisi "javascript:").
      container.querySelectorAll('iframe, script, object, embed').forEach(el => el.remove());
      container.querySelectorAll('a[href]').forEach(a => a.removeAttribute('href'));
    },
  },
}
</script>

<style scoped>
.docx-wrap {
  overflow: auto;
}
</style>
