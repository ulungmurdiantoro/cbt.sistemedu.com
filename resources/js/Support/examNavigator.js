/**
 * Panel nomor soal (PG & Esai) bisa digulir (tinggi tetap). Pada soal bernomor besar (mis. no. 87 dari 100) nomor aktif
 * berada di luar area yang terlihat setelah halaman dimuat ulang → gulir panel (bukan halaman) supaya nomor aktif di tengah.
 * Kontainer harus `position: relative` supaya offsetTop tombol dihitung dari kontainer; tombol aktif berkelas `nav-active`.
 */
export function scrollNavigatorToActive(container) {
    const active = container?.querySelector('.nav-active')
    if (!active) return
    const top = active.offsetTop - container.clientHeight / 2 + active.offsetHeight / 2
    container.scrollTop = Math.max(0, top)
}
