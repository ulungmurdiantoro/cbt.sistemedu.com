import { computed, reactive, ref } from 'vue'
import axios from 'axios'
import Swal from 'sweetalert2'

/**
 * Tanda "ragu-ragu" per soal (PG & Esai). Disimpan di server (kolom `ragu`) supaya tetap ada setelah
 * pindah soal / muat ulang / ganti komputer. Hanya penanda navigasi peserta — tidak memengaruhi nilai.
 *
 * @param {Array}    items    - daftar jawaban peserta (all_questions / all_essays), masing-masing punya `ragu`
 * @param {string}   idKey    - kunci id soal di item ('question_id' / 'essay_id')
 * @param {string}   url      - endpoint POST toggle ('/student/exam-ragu' / '/student/essay-ragu')
 * @param {Function} payload  - () => ({ exam_id, exam_session_id })
 */
export function useRagu(items, idKey, url, payload) {
    const state = reactive({})
    ;(items || []).forEach((item) => { state[item[idKey]] = !!item.ragu })

    const raguSaving = ref(false)
    const raguCount  = computed(() => Object.values(state).filter(Boolean).length)
    const isRagu     = (id) => !!state[id]

    async function toggleRagu(id) {
        if (raguSaving.value || id == null) return
        const next = !state[id]
        raguSaving.value = true
        try {
            const { data } = await axios.post(url, { ...payload(), [idKey]: id, ragu: next })
            if (typeof data?.ragu !== 'boolean') throw new Error('respons tidak dikenal')
            state[id] = data.ragu
        } catch (e) {
            Swal.fire({
                title: 'Gagal',
                text: e?.response?.data?.message || 'Tanda ragu-ragu gagal disimpan. Periksa koneksi lalu coba lagi.',
                icon: 'error',
            })
        } finally {
            raguSaving.value = false
        }
    }

    return { isRagu, raguCount, raguSaving, toggleRagu }
}
