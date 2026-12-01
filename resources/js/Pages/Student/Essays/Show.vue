<template>
  <Head>
    <title>Ujian Soal No. {{ page }} - Aplikasi Ujian Online</title>
  </Head>

  <div class="row mb-5">
    <!-- Soal -->
    <div class="col-md-7">
      <div class="card border-0 shadow" style="border-radius:16px;">
        <div class="card-header bg-white" style="border-top-left-radius:16px;border-top-right-radius:16px;">
          <div class="d-flex justify-content-between align-items-start gap-3">
            <div class="flex-grow-1">
              <div class="d-flex align-items-center gap-2 flex-wrap">
                <h5 class="mb-0">Soal No. <strong>{{ page }}</strong></h5>
                <span v-if="saving" class="badge rounded-pill bg-gray-200 text-gray-800 border px-3 py-2">
                  <i class="fa fa-spinner fa-spin me-1"></i> Menyimpan…
                </span>
                <span v-else-if="isSaved" class="badge rounded-pill bg-success px-3 py-2">
                  <i class="fa fa-check me-1"></i> Tersimpan
                </span>
                <span v-else class="badge rounded-pill bg-warning text-gray-800 px-3 py-2">
                  <i class="fa fa-exclamation-circle me-1"></i> Belum tersimpan
                </span>
              </div>
            </div>
            <div class="text-end">
              <VueCountdown :time="duration" @progress="handleChangeDuration" @end="onTimeUp" v-slot="{ hours, minutes, seconds }">
                <span class="badge bg-info p-2"><i class="fa fa-clock"></i> {{ hours }} jam, {{ minutes }} menit, {{ seconds }} detik.</span>
              </VueCountdown>
            </div>
          </div>
          <div class="mt-2 p-2 px-3 d-flex align-items-center" style="background:#EAF4FF;border:1px solid #CFE6FF;border-radius:12px;">
            <i class="fa fa-info-circle text-primary me-2"></i>
            <span class="fw-bolder">💾 Klik <strong>Simpan Jawaban</strong> setelah selesai mengetik. Jawaban juga disimpan otomatis saat pindah soal.</span>
          </div>
        </div>

        <div class="card-body">
          <div v-if="essay_active">
            <p v-html="essay_active.essay.question" style="user-select:none;"></p>
            <QuillEditor
              ref="editor"
              v-model:content="form.answer"
              contentType="html"
              theme="snow"
              :options="{
                modules: { toolbar: [['bold','italic','underline'],[{align:[]}],[{header:[1,2,3,false]}],[{list:'ordered'},{list:'bullet'}]] },
                placeholder: 'Ketik jawaban Anda di sini...'
              }"
              style="min-height:300px;width:100%;border-radius:12px;"
              @update:content="val => (form.answer = val)"
              @ready="onEditorReady"
            />
            <div v-if="draftNote" class="small text-muted mt-2">
              <i class="fa fa-laptop me-1"></i>{{ draftNote }}
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2 mt-3">
              <button
                @click="submitAnswer"
                class="btn btn-md btn-info border-0 shadow text-white"
                style="border-radius:12px;"
                :disabled="saving"
              >
                <i class="fa fa-save me-2"></i> Simpan Jawaban
              </button>
              <RaguToggle :ragu="isRagu(essay_active.essay_id)" :saving="raguSaving"
                @toggle="toggleRagu(essay_active.essay_id)" />
            </div>
          </div>
        </div>

        <div class="card-footer bg-white" style="border-bottom-left-radius:16px;border-bottom-right-radius:16px;">
          <div class="d-flex justify-content-between">
            <button v-if="page > 1" @click.prevent="prevPage" class="btn btn-gray-400 btn-sm" :disabled="saving">Sebelumnya</button>
            <div></div>
            <button v-if="page < all_essays.length" @click.prevent="nextPage" class="btn btn-gray-400 btn-sm" :disabled="saving">Selanjutnya</button>
          </div>
        </div>
      </div>
    </div>

    <!-- Navigator -->
    <div class="col-md-5">
      <div class="card border-0 shadow" style="border-radius:16px;">
        <div class="card-header text-center bg-white" style="border-top-left-radius:16px;border-top-right-radius:16px;">
          <div class="badge bg-success p-2" style="border-radius:999px;">{{ answeredCount }} / {{ all_essays.length }} soal dikerjakan</div>
        </div>
        <div ref="navigator" class="card-body" style="height:330px;overflow-y:auto;position:relative;">
          <div v-for="(essay, index) in all_essays" :key="index" style="width:20%;float:left;padding:5px;">
            <button @click.prevent="clickQuestion(index)" class="btn btn-sm w-100" style="border-radius:12px;" :disabled="saving"
              :class="{
                'nav-active btn-gray-400': index + 1 === page,
                'btn-warning text-gray-800': index + 1 !== page && isRagu(essay.essay_id),
                'btn-info text-white': index + 1 !== page && !isRagu(essay.essay_id) && answered[essay.essay_id],
                'btn-outline-info': index + 1 !== page && !isRagu(essay.essay_id) && !answered[essay.essay_id],
              }"
            >{{ index + 1 }}</button>
          </div>
        </div>
        <NavigatorLegend :ragu-count="raguCount" />
        <div class="card-footer bg-white" style="border-bottom-left-radius:16px;border-bottom-right-radius:16px;">
          <button @click="showEndModal = true" class="btn btn-danger btn-md border-0 shadow w-100" style="border-radius:12px;" :disabled="saving">
            Akhiri Ujian
          </button>
        </div>
      </div>
    </div>
  </div>

  <ExamEndModals
    v-model="showEndModal"
    :time-up="timeUp"
    :answered="answeredCount"
    :total="all_essays.length"
    :ragu="raguCount"
    :auto-ending="autoEnding"
    :auto-error="autoError"
    @confirm="endExam"
  />
</template>

<script>
import LayoutStudent from '../../../Layouts/Student.vue'
import { Head, router, usePage } from '@inertiajs/vue3'
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { scrollNavigatorToActive } from '../../../Support/examNavigator'
import axios from 'axios'
import VueCountdown from '@chenfengyuan/vue-countdown'
import Swal from 'sweetalert2'
import { QuillEditor } from '@vueup/vue-quill'
import '@vueup/vue-quill/dist/vue-quill.snow.css'
import { useExamTimer } from '../../../Composables/useExamTimer'
import { useRagu } from '../../../Composables/useRagu'
import ExamEndModals from '../../../Components/Exam/ExamEndModals.vue'
import RaguToggle from '../../../Components/Exam/RaguToggle.vue'
import NavigatorLegend from '../../../Components/Exam/NavigatorLegend.vue'
import { readDraft, writeDraft, clearDraft, clearGradeDrafts, plainText } from '../../../Support/essayDraft'

export default {
  layout: LayoutStudent,
  components: { Head, VueCountdown, QuillEditor, ExamEndModals, RaguToggle, NavigatorLegend },
  props: {
    id:             Number,
    page:           Number,
    exam_group:     Object,
    all_essays:     Array,
    essay_answered: Number,
    essay_active:   Object,
    answer_order:   Array,
    duration:       Object,
  },
  setup(props) {
    const studentId = usePage().props.auth?.student?.id
    const gradeId   = props.duration.id
    const essayId   = props.essay_active?.essay_id

    const editor      = ref(null)
    const form        = reactive({ answer: props.essay_active?.answer || '' })
    // Jawaban terakhir yang tersimpan di server, dalam bentuk HTML editor (lihat onEditorReady).
    const savedAnswer = ref(props.essay_active?.answer || '')
    const isSaved     = computed(() => !!savedAnswer.value && form.answer === savedAnswer.value)
    // Ada ketikan yang belum tersimpan di server (jawaban kosong tidak disimpan)
    const isDirty     = computed(() => form.answer !== savedAnswer.value && plainText(form.answer) !== '')
    const saving      = ref(false)
    const draftNote   = ref('')
    let editorReady   = false

    // Soal yang sudah dijawab (diperbarui setelah simpan tanpa memuat ulang halaman)
    const answered = reactive({})
    ;(props.all_essays || []).forEach((e) => { answered[e.essay_id] = e.answer != null })
    const answeredCount = computed(() => Object.values(answered).filter(Boolean).length)

    const { duration, handleChangeDuration, saveDuration } = useExamTimer(
      props.duration.duration,
      props.duration.id,
      '/student/essay-duration/update'
    )

    const { isRagu, raguCount, raguSaving, toggleRagu } = useRagu(
      props.all_essays, 'essay_id', '/student/essay-ragu',
      () => ({ exam_id: props.exam_group.exam.id, exam_session_id: props.exam_group.exam_session.id }),
    )

    const showEndModal = ref(false)
    const timeUp       = ref(false)

    // Panel nomor soal digulir ke nomor soal yang sedang dibuka
    const navigator = ref(null)
    onMounted(() => scrollNavigatorToActive(navigator.value))
    const autoEnding   = ref(false)
    const autoError    = ref('')

    // ── Cadangan ketikan di browser (tanpa beban server) ──────────────────────
    let draftTimer = null
    watch(() => form.answer, () => {
      if (!editorReady || !studentId || !essayId) return
      clearTimeout(draftTimer)
      draftTimer = setTimeout(() => {
        if (isDirty.value) {
          if (writeDraft(studentId, gradeId, essayId, form.answer)) {
            draftNote.value = 'Cadangan ketikan tersimpan di komputer ini — tetap klik Simpan Jawaban.'
          }
        } else {
          clearDraft(studentId, gradeId, essayId)
          draftNote.value = ''
        }
      }, 800)
    })

    async function offerDraft() {
      const d = studentId && essayId ? readDraft(studentId, gradeId, essayId) : null
      if (!d) return
      if (d.html === savedAnswer.value || plainText(d.html) === '') {
        clearDraft(studentId, gradeId, essayId)
        return
      }
      const jam = new Date(d.at).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' })
      const res = await Swal.fire({
        title: 'Pulihkan ketikan?',
        html: `Ada ketikan jawaban soal ini yang <b>belum tersimpan</b> (cadangan di komputer ini, pukul ${jam}).<br>Pulihkan ke kotak jawaban?`,
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Ya, pulihkan',
        cancelButtonText: 'Tidak, buang',
      })
      if (res.isConfirmed) {
        editor.value?.setHTML(d.html)
        form.answer = editor.value?.getHTML?.() ?? d.html
        draftNote.value = 'Ketikan dipulihkan — klik Simpan Jawaban untuk menyimpannya.'
      } else {
        clearDraft(studentId, gradeId, essayId)
      }
    }

    function onEditorReady(quill) {
      disablePaste(quill)
      // Quill menormalkan HTML jawaban tersimpan (mis. menambah <span class="ql-ui"> di tiap butir
      // daftar), sehingga isi editor tampak berubah walau peserta belum mengetik. Proses normalisasi
      // itu sekarang (form.answer ikut diperbarui lewat update:content), lalu jadikan patokan.
      quill.update()
      if (savedAnswer.value) savedAnswer.value = form.answer
      editorReady = true
      offerDraft()
    }

    function disablePaste(quill) {
      quill.root.addEventListener('paste', (e) => {
        e.preventDefault()
        alert('Maaf, fitur paste dinonaktifkan untuk jawaban ini.')
      })
    }

    // ── Simpan ke server (XHR/JSON, tanpa memuat ulang halaman) ───────────────
    async function saveAnswer({ silent }) {
      if (!props.essay_active || saving.value) return false
      const answer = form.answer
      saving.value = true
      try {
        const { data } = await axios.post('/student/essay-answer', {
          exam_id:         props.exam_group.exam.id,
          exam_session_id: props.exam_group.exam_session.id,
          essay_id:        essayId,
          answer,
          duration:        duration.value,
        })
        if (data?.saved !== true) throw new Error('respons tidak dikenal')
        savedAnswer.value = answer
        answered[essayId] = true
        clearDraft(studentId, gradeId, essayId)
        draftNote.value = ''
        if (!silent) Swal.fire({ title: 'Tersimpan!', text: 'Jawaban berhasil disimpan.', icon: 'success', showConfirmButton: false, timer: 2000 })
        return true
      } catch (e) {
        if (!silent) {
          Swal.fire({
            title: 'Gagal menyimpan',
            text: e?.response?.data?.message
              || 'Jawaban gagal disimpan ke server — periksa koneksi lalu klik Simpan Jawaban lagi. Ketikan Anda tetap tersimpan di komputer ini.',
            icon: 'error',
          })
        }
        return false
      } finally {
        saving.value = false
      }
    }

    function submitAnswer() {
      if (plainText(form.answer) === '') {
        Swal.fire({ title: 'Error!', text: 'Jawaban tidak boleh kosong', icon: 'error' })
        return
      }
      saveAnswer({ silent: false })
    }

    // Belum tersimpan → simpan dulu. Gagal (mis. koneksi putus) → tanya peserta; cadangan di komputer tetap ada.
    async function saveBeforeLeaving(aksi) {
      if (!isDirty.value) return true
      if (await saveAnswer({ silent: true })) return true
      const res = await Swal.fire({
        title: 'Jawaban belum tersimpan',
        html: 'Jawaban soal ini <b>gagal disimpan ke server</b> (periksa koneksi).<br>'
          + 'Ketikan tetap tersimpan di komputer ini dan akan ditawarkan lagi saat soal ini dibuka.<br><br>'
          + `Tetap ${aksi}?`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: `Ya, ${aksi}`,
        cancelButtonText: 'Batal',
      })
      return res.isConfirmed
    }

    async function navigate(page) {
      saveDuration()
      if (!(await saveBeforeLeaving('pindah soal'))) return
      router.get(`/student/essay/${props.id}/${page}`)
    }

    const prevPage      = () => navigate(props.page - 1)
    const nextPage      = () => navigate(props.page + 1)
    const clickQuestion = (index) => navigate(index + 1)

    function postEnd() {
      let ended = false
      router.post('/student/essay-end', {
        exam_group_id:   props.exam_group.id,
        exam_id:         props.exam_group.exam.id,
        exam_session_id: props.exam_group.exam_session.id,
      }, {
        onSuccess: () => {
          ended = true
          clearGradeDrafts(studentId, gradeId)
          Swal.fire({ title: 'Ujian Selesai!', icon: 'success', showConfirmButton: false, timer: 4000 })
        },
        onFinish: () => {
          autoEnding.value = false
          if (!ended) autoError.value = 'Ujian gagal diakhiri — periksa koneksi, lalu klik Ya untuk mencoba lagi.'
        },
      })
    }

    async function endExam() {
      if (timeUp.value) {
        // Waktu habis: simpan jawaban terakhir (bila ada) tanpa bertanya, lalu akhiri
        autoEnding.value = true
        autoError.value  = ''
        if (isDirty.value) await saveAnswer({ silent: true })
        postEnd()
        return
      }
      if (!(await saveBeforeLeaving('akhiri ujian'))) return
      postEnd()
    }

    // Waktu habis → simpan & akhiri otomatis (peserta tidak perlu menekan apa pun)
    function onTimeUp() {
      timeUp.value       = true
      showEndModal.value = false
      endExam()
    }

    // Peringatan bila halaman ditutup / dimuat ulang saat ada ketikan yang belum tersimpan
    function beforeUnload(e) {
      if (!isDirty.value || timeUp.value) return
      e.preventDefault()
      e.returnValue = ''
    }
    window.addEventListener('beforeunload', beforeUnload)
    onBeforeUnmount(() => {
      window.removeEventListener('beforeunload', beforeUnload)
      clearTimeout(draftTimer)
    })

    return {
      editor, navigator, form, isSaved, saving, draftNote, answered, answeredCount,
      duration, handleChangeDuration,
      isRagu, raguCount, raguSaving, toggleRagu,
      showEndModal, timeUp, autoEnding, autoError, onTimeUp,
      prevPage, nextPage, clickQuestion, submitAnswer, endExam, onEditorReady,
    }
  },
}
</script>
