/**
 * Cadangan ketikan jawaban esai di browser (localStorage) — tanpa beban server.
 *
 * Bukan penyimpanan jawaban: isinya hanya ditawarkan kembali ke kotak jawaban peserta yang sama
 * (pulihkan?), lalu tetap harus disimpan lewat server (validasi waktu & pembersihan HTML di server).
 * Komputer ruang ujian dipakai bergantian, jadi:
 * - kunci per peserta + ujian (grade) + soal: `cbt-esai:{student}:{grade}:{essay}`;
 * - dihapus begitu jawaban tersimpan di server, dan seluruh cadangan ujian dihapus saat ujian diakhiri;
 * - cadangan peserta lain dibuang saat halaman ujian dibuka, semua cadangan dibuang saat logout;
 * - cadangan lebih tua dari MAX_AGE_MS dibuang.
 * Semua akses dibungkus try/catch (mode privat / penyimpanan diblokir → fitur diam saja).
 */
const PREFIX     = 'cbt-esai:'
const MAX_AGE_MS = 12 * 60 * 60 * 1000

function storage() {
    try {
        return window.localStorage
    } catch (e) {
        return null
    }
}

function keys() {
    const s = storage()
    if (!s) return []
    const out = []
    try {
        for (let i = 0; i < s.length; i++) {
            const k = s.key(i)
            if (k && k.startsWith(PREFIX)) out.push(k)
        }
    } catch (e) { /* abaikan */ }
    return out
}

function remove(k) {
    try { storage()?.removeItem(k) } catch (e) { /* abaikan */ }
}

const keyOf = (studentId, gradeId, essayId) => `${PREFIX}${studentId}:${gradeId}:${essayId}`

/** @returns {{html: string, at: number}|null} */
export function readDraft(studentId, gradeId, essayId) {
    const k = keyOf(studentId, gradeId, essayId)
    try {
        const raw = storage()?.getItem(k)
        if (!raw) return null
        const d = JSON.parse(raw)
        if (!d || typeof d.html !== 'string' || !(Date.now() - d.at < MAX_AGE_MS)) {
            remove(k)
            return null
        }
        return d
    } catch (e) {
        remove(k)
        return null
    }
}

export function writeDraft(studentId, gradeId, essayId, html) {
    try {
        storage()?.setItem(keyOf(studentId, gradeId, essayId), JSON.stringify({ html, at: Date.now() }))
        return true
    } catch (e) {
        return false   // penyimpanan penuh / diblokir
    }
}

export function clearDraft(studentId, gradeId, essayId) {
    remove(keyOf(studentId, gradeId, essayId))
}

/** Hapus semua cadangan satu ujian (dipanggil saat ujian diakhiri). */
export function clearGradeDrafts(studentId, gradeId) {
    const p = `${PREFIX}${studentId}:${gradeId}:`
    keys().filter(k => k.startsWith(p)).forEach(remove)
}

/** Buang cadangan milik peserta lain dan cadangan kedaluwarsa (komputer dipakai bergantian). */
export function purgeOtherDrafts(studentId) {
    const own = `${PREFIX}${studentId}:`
    keys().forEach((k) => {
        if (!k.startsWith(own)) return remove(k)
        try {
            const d = JSON.parse(storage()?.getItem(k) || 'null')
            if (!d || !(Date.now() - d.at < MAX_AGE_MS)) remove(k)
        } catch (e) {
            remove(k)
        }
    })
}

/** Buang semua cadangan (logout). */
export function purgeAllDrafts() {
    keys().forEach(remove)
}

/** Teks polos dari HTML editor (untuk cek kosong). */
export function plainText(html) {
    return String(html || '').replace(/<(.|\n)*?>/g, '').replace(/&nbsp;/g, ' ').trim()
}
