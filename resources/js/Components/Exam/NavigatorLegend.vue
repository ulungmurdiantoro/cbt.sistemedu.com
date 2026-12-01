<template>
  <!-- Keterangan warna nomor soal di navigator ujian -->
  <div class="small text-gray-700 px-3 pb-2 d-flex flex-wrap gap-3">
    <span><span class="legend-box bg-info"></span>Sudah dijawab</span>
    <span><span class="legend-box legend-empty"></span>Belum dijawab</span>
    <span><span class="legend-box bg-warning"></span>Ragu-ragu<template v-if="raguCount"> ({{ raguCount }})</template></span>
  </div>
</template>

<script>
export default {
  name: 'NavigatorLegend',
  props: {
    raguCount: { type: Number, default: 0 },
  },
}
</script>

<style scoped>
.legend-box {
  display: inline-block;
  width: 12px;
  height: 12px;
  border-radius: 3px;
  margin-right: 5px;
  vertical-align: -1px;
}
.legend-empty {
  border: 1px solid #2361ce;  /* = btn-outline-info tema Volt */
  background: #fff;
}
</style>
