<template>
  <!--
    Indikator koneksi untuk semua halaman portal ujian (PG, Esai, Esai Migas, Praktik/Tugas, dashboard).
    Sekaligus menjaga sesi login tetap hidup: peserta Ujian Praktik bisa berjam-jam bekerja di berkas yang diunduh
    tanpa menyentuh halaman, sehingga sesi (SESSION_LIFETIME) habis dan peserta ter-logout. Ping ringan setiap
    PING_MS (tanpa query database) mencegahnya selama tab ujian tetap terbuka.
  -->
  <div class="conn-status shadow" :class="`conn-${status}`" role="status" aria-live="polite" @click="status !== 'online' && check()">
    <template v-if="status === 'online'">
      <i class="fa fa-wifi me-1"></i> Online
    </template>
    <template v-else-if="status === 'offline'">
      <i class="fa fa-exclamation-triangle me-1"></i>
      <strong>Koneksi terputus.</strong> Jangan tutup atau muat ulang halaman ini — tunggu sampai kembali Online.
      <span class="d-block small mt-1">Klik untuk memeriksa lagi.</span>
    </template>
    <template v-else>
      <i class="fa fa-user-clock me-1"></i>
      <strong>Sesi login berakhir.</strong>
      <a href="/" class="text-white text-decoration-underline ms-1" @click.stop>Login kembali</a> dengan No. Peserta Anda.
      <span class="d-block small mt-1">Jawaban yang sudah tersimpan tidak hilang.</span>
    </template>
  </div>
</template>

<script>
import axios from 'axios'

const PING_MS = 2 * 60 * 1000   // jaga sesi + cek server; hidden tab di-throttle browser ±1 menit, tetap cukup

export default {
  name: 'ConnectionStatus',
  data() {
    return {
      status: typeof navigator !== 'undefined' && navigator.onLine === false ? 'offline' : 'online',
      timer:  null,
    }
  },
  mounted() {
    window.addEventListener('online', this.check)
    window.addEventListener('offline', this.goOffline)
    document.addEventListener('visibilitychange', this.onVisible)
    this.timer = setInterval(this.check, PING_MS)
  },
  beforeUnmount() {
    window.removeEventListener('online', this.check)
    window.removeEventListener('offline', this.goOffline)
    document.removeEventListener('visibilitychange', this.onVisible)
    clearInterval(this.timer)
  },
  methods: {
    goOffline() {
      if (this.status !== 'expired') this.status = 'offline'
    },
    // Kembali ke tab ujian (mis. setelah bekerja di berkas praktik) → cek segera
    onVisible() {
      if (document.visibilityState === 'visible') this.check()
    },
    async check() {
      try {
        const { data } = await axios.get('/student/ping', { timeout: 15000, headers: { 'Cache-Control': 'no-cache' } })
        // Sesi habis → middleware mengalihkan ke halaman login (HTML), bukan JSON {ok: true}
        this.status = data && data.ok === true ? 'online' : 'expired'
      } catch (e) {
        const code = e?.response?.status
        if (code === 401 || code === 419) this.status = 'expired'
        else if (!e?.response) this.status = 'offline'          // tidak ada jawaban server = jaringan putus
        else this.status = 'online'                             // server menjawab (error lain) = koneksi ada
      }
    },
  },
}
</script>

<style scoped>
.conn-status {
  position: fixed;
  left: 16px;
  bottom: 16px;
  z-index: 1080;               /* di atas modal ujian */
  max-width: 340px;
  padding: 6px 12px;
  border-radius: 999px;
  font-size: 0.8rem;
  color: #fff;
  cursor: default;
}
.conn-online {
  background: #10b981;
  opacity: 0.85;
}
.conn-offline,
.conn-expired {
  border-radius: 12px;
  padding: 10px 14px;
  font-size: 0.875rem;
  cursor: pointer;
  opacity: 1;
}
.conn-offline {
  background: #e11d48;
}
.conn-expired {
  background: #d97706;
}
</style>
