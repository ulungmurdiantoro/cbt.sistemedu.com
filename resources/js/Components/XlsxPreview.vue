<template>
  <!-- Pratinjau XLSX (dipakai FilePreview): tab per sheet + tabel sel. Data dari Support/xlsxPreview.js -->
  <div class="xlsx-preview bg-white">
    <ul v-if="sheets.length > 1" class="nav nav-tabs px-2 pt-2 bg-gray-100">
      <li v-for="(sheet, i) in sheets" :key="i" class="nav-item">
        <button type="button" class="nav-link py-1 px-3 small" :class="{ active: i === active }" @click="active = i">
          {{ sheet.name }}
        </button>
      </li>
    </ul>

    <div v-if="current" class="xlsx-scroll" :style="{ maxHeight: height }">
      <div v-if="current.empty" class="text-center text-muted py-5">Sheet "{{ current.name }}" kosong.</div>
      <table v-else class="xlsx-table">
        <colgroup>
          <col style="width: 40px">
          <col v-for="(w, i) in current.cols" :key="i" :style="{ width: `${w}px`, minWidth: `${w}px` }" v-show="w > 0">
        </colgroup>
        <thead>
          <tr>
            <th class="xlsx-corner"></th>
            <th v-for="(letter, i) in current.colLetters" :key="i" v-show="current.cols[i] > 0">{{ letter }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="row in current.rows" :key="row.r">
            <th class="xlsx-rownum">{{ row.r }}</th>
            <td v-for="cell in row.cells" :key="cell.key" :rowspan="cell.rowspan" :colspan="cell.colspan"
                :style="cell.style" :class="{ 'xlsx-formula': cell.formula }">{{ cell.text }}</td>
          </tr>
        </tbody>
      </table>
    </div>

    <div class="small text-muted px-2 py-1 border-top">
      <i class="fa fa-info-circle me-1"></i>Pratinjau sederhana: isi sel &amp; hasil rumus terakhir yang tersimpan.
      Grafik, gambar dan format rinci tidak ditampilkan — unduh berkasnya untuk melihat aslinya.
      <template v-if="current && current.truncated"><br><strong>Sheet ini besar — hanya {{ maxRows }} baris × {{ maxCols }} kolom pertama yang ditampilkan.</strong></template>
    </div>
  </div>
</template>

<script>
import { MAX_ROWS, MAX_COLS } from '../Support/xlsxPreview.js';

export default {
  name: 'XlsxPreview',
  props: {
    sheets: { type: Array, required: true },   // hasil readXlsx()
    height: { type: String, default: '80vh' },
  },
  data() {
    return { active: 0, maxRows: MAX_ROWS, maxCols: MAX_COLS };
  },
  computed: {
    current() {
      return this.sheets[this.active] || null;
    },
  },
}
</script>

<style scoped>
.xlsx-scroll {
  overflow: auto;
}
.xlsx-table {
  border-collapse: collapse;
  table-layout: fixed;
  font-family: Calibri, Arial, sans-serif;
  font-size: 13px;
  color: #000;
}
.xlsx-table td {
  border: 1px solid #d9d9d9;
  padding: 2px 4px;
  overflow: hidden;
  line-height: 1.3;
  min-height: 20px;
  height: 20px;
}
.xlsx-table th {
  background: #f3f3f3;
  border: 1px solid #c8c8c8;
  color: #555;
  font-weight: 400;
  font-size: 12px;
  text-align: center;
  position: sticky;
  top: 0;
  z-index: 1;
}
.xlsx-table th.xlsx-rownum {
  position: sticky;
  left: 0;
  top: auto;
  z-index: 1;
}
.xlsx-table th.xlsx-corner {
  left: 0;
  z-index: 2;
}
.xlsx-formula {
  color: #6c757d;
  font-style: italic;
}
</style>
