<template>
    <Head>
        <title>Detail Ujian - Aplikasi Ujian Online</title>
    </Head>
    <div class="container-fluid mb-5 mt-5">
        <div class="row">
            <div class="col-md-12">

                <Link href="/admin/exams" class="btn btn-md btn-primary border-0 shadow mb-3" type="button"><i class="fa fa-long-arrow-alt-left me-2"></i> Kembali</Link>

                <div class="card border-0 shadow mb-4">
                    <div class="card-body">
                        <h5> <i class="fa fa-edit"></i> Detail Ujian</h5>
                        <hr>
                        <div class="table-responsive">
                            <table class="table table-bordered table-centered table-list mb-0 rounded">
                                <tbody>
                                    <tr>
                                        <td style="width:30%" class="fw-bold">Nama Ujian</td>
                                        <td>{{ exam.title }}</td>
                                    </tr>
                                    <tr>
                                        <td class="fw-bold">Skema</td>
                                        <td>{{ exam.classroom.title }}</td>
                                    </tr>
                                    <tr v-if="exam.type != 'Ujian Praktik/Keterampilan'">
                                        <td class="fw-bold">Jumlah Soal</td>
                                        <td v-if="exam.type == 'Essay'">{{ exam.essays.data.length }}</td>
                                        <td v-else>{{ exam.questions.data.length }}</td>
                                    </tr>
                                    <tr>
                                        <td class="fw-bold">Durasi (Menit)</td>
                                        <td>{{ exam.type == 'Ujian Praktik/Keterampilan' && !exam.duration ? 'Tanpa batas waktu' : exam.duration + ' Menit' }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        
                    </div>
                </div>

                <div class="card border-0 shadow">
                    <div v-if="exam.type == 'Pilihan Ganda'" class="card-body">
                        
                        <h5> <i class="fa fa-question-circle"></i> Soal Ujian</h5>
                        <hr>
                        <div class="d-flex flex-wrap gap-2">
                            <Link :href="`/admin/exams/${exam.id}/questions/create`" class="btn btn-md btn-primary border-0 shadow" type="button"><i class="fa fa-plus-circle"></i> Tambah</Link>
                            <Link :href="`/admin/exams/${exam.id}/questions/import`" class="btn btn-md btn-success border-0 shadow text-white" type="button"><i class="fa fa-file-excel"></i> Import</Link>
                            <a :href="`/admin/exams/${exam.id}/export`" class="btn btn-md btn-gray-800 border-0 shadow" title="Unduh bank soal dan kunci jawaban sebagai Excel"><i class="fa fa-download"></i> Export Excel</a>
                        </div>
                        <div class="table-responsive mt-3">
                            <table class="table table-bordered table-centered table-list mb-0 rounded">
                                <thead class="thead-dark">
                                    <tr class="border-0">
                                        <th class="border-0 rounded-start text-nowrap" style="width:60px">No.</th>
                                        <th class="border-0">Soal</th>
                                        <th class="border-0 rounded-end" style="width:15%">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="(question, index) in exam.questions.data" :key="index">
                                        <td class="fw-bold text-center">{{ ++index + (exam.questions.current_page - 1) * exam.questions.per_page }}</td>
                                        <td class="cell-wrap">
                                            <div class="fw-bold" v-html="question.question"></div>
                                            <hr>
                                            <ol type="A">
                                                <li v-html="question.option_1" :class="{ 'text-success fw-bold': question.answer == '1' }"></li>
                                                <li v-html="question.option_2" :class="{ 'text-success fw-bold': question.answer == '2' }"></li>
                                                <li v-html="question.option_3" :class="{ 'text-success fw-bold': question.answer == '3' }"></li>
                                                <li v-html="question.option_4" :class="{ 'text-success fw-bold': question.answer == '4' }"></li>
                                                <li v-html="question.option_5" :class="{ 'text-success fw-bold': question.answer == '5' }"></li>
                                            </ol>
                                        </td>
                                        <td class="text-center">
                                            <Link :href="`/admin/exams/${exam.id}/questions/${question.id}/edit`" class="btn btn-sm btn-info border-0 shadow me-2"
                                                type="button"><i class="fa fa-pencil-alt"></i></Link>
                                            <button @click.prevent="destroy(exam.id, question.id)" class="btn btn-sm btn-danger border-0"><i class="fa fa-trash"></i></button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <Pagination :links="exam.questions.links" align="end" />
                    </div>
                    <!-- Ujian Praktik/Keterampilan: tanpa bank soal — panduan + template -->
                    <div v-else-if="exam.type == 'Ujian Praktik/Keterampilan'" class="card-body">
                        <h5><i class="fa fa-clipboard-check"></i> Ujian Praktik/Keterampilan</h5>
                        <hr>
                        <h6 class="fw-bold">Panduan untuk peserta</h6>
                        <div v-if="exam.praktik_panduan" class="border rounded p-3 mb-3 small" style="white-space: pre-line">{{ exam.praktik_panduan }}</div>
                        <p v-else class="text-muted small">Belum ada panduan.</p>
                        <h6 class="fw-bold">Template</h6>
                        <p class="mb-3">
                            <a v-if="exam.praktik_template_name" :href="`/admin/exams/${exam.id}/praktik-template`"><i class="fa fa-download me-1"></i>{{ exam.praktik_template_name }}</a>
                            <span v-else class="text-danger small">Template belum diunggah.</span>
                        </p>
                        <Link :href="`/admin/exams/${exam.id}/edit`" class="btn btn-md btn-primary border-0 shadow"><i class="fa fa-pencil-alt me-1"></i> Ubah Panduan / Template</Link>
                    </div>
                    <div v-else class="card-body">
                        <h5> <i class="fa fa-question-circle"></i> Soal Ujian</h5>
                        <hr>
                        <div class="d-flex flex-wrap gap-2">
                            <Link :href="`/admin/exams/${exam.id}/essays/create`" class="btn btn-md btn-primary border-0 shadow" type="button"><i class="fa fa-plus-circle"></i> Tambah</Link>
                            <Link :href="`/admin/exams/${exam.id}/essays/import`" class="btn btn-md btn-success border-0 shadow text-white" type="button"><i class="fa fa-file-excel"></i> Import</Link>
                            <a :href="`/admin/exams/${exam.id}/export`" class="btn btn-md btn-gray-800 border-0 shadow" title="Unduh bank soal dan kunci jawaban sebagai Excel"><i class="fa fa-download"></i> Export Excel</a>
                        </div>
                        <div class="table-responsive mt-3">
                            <table class="table table-bordered table-centered table-list mb-0 rounded">
                                <thead class="thead-dark">
                                    <tr class="border-0">
                                        <th class="border-0 rounded-start text-nowrap" style="width:60px">No.</th>
                                        <th class="border-0">Soal</th>
                                        <th class="border-0 rounded-end" style="width:15%">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="(essay, index) in exam.essays.data" :key="index">
                                        <td class="fw-bold text-center">{{ ++index + (exam.essays.current_page - 1) * exam.essays.per_page }}</td>
                                        <td class="cell-wrap">
                                            <div class="fw-bold" v-html="essay.question"></div>
                                            <hr>
                                            <div v-html="essay.answer" :class="{ 'text-success fw-bold': essay.answer }"></div>
                                        </td>
                                        <td class="text-center">
                                            <Link :href="`/admin/exams/${exam.id}/essays/${essay.id}/edit`" class="btn btn-sm btn-info border-0 shadow me-2"
                                                type="button"><i class="fa fa-pencil-alt"></i></Link>
                                            <button @click.prevent="destroyEssay(exam.id, essay.id)" class="btn btn-sm btn-danger border-0"><i class="fa fa-trash"></i></button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <Pagination :links="exam.essays.links" align="end" />
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
    //import layout
    import LayoutAdmin from '../../../Layouts/Admin.vue';

    //import component pagination
    import Pagination from '../../../Components/Pagination.vue';

    //import Heade and Link from Inertia
    import {
        Head,
        Link,
        router
    } from '@inertiajs/vue3';

    //import sweet alert2
    import Swal from 'sweetalert2';

    export default {

        //layout
        layout: LayoutAdmin,

        //register components
        components: {
            Head,
            Link,
            Pagination
        },

        //props
        props: {
            errors: Object,
            exam: Object,
        },

        //inisialisasi composition API
        setup() {

            //define method destroy
            const destroy = (exam_id, question_id) => {
                Swal.fire({
                    title: 'Apakah Anda yakin?',
                    text: "Anda tidak akan dapat mengembalikan ini!",
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#3085d6',
                    cancelButtonColor: '#d33',
                    confirmButtonText: 'Yes, delete it!'
                })
                .then((result) => {
                    if (result.isConfirmed) {

                        router.delete(`/admin/exams/${exam_id}/questions/${question_id}/destroy`);

                        Swal.fire({
                            title: 'Deleted!',
                            text: 'Soal Ujian Berhasil Dihapus!.',
                            icon: 'success',
                            timer: 2000,
                            showConfirmButton: false,
                        });
                    }
                })
            }

            const destroyEssay = (exam_id, essay_id) => {
                Swal.fire({
                    title: 'Apakah Anda yakin?',
                    text: "Anda tidak akan dapat mengembalikan ini!",
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#3085d6',
                    cancelButtonColor: '#d33',
                    confirmButtonText: 'Yes, delete it!'
                })
                .then((result) => {
                    if (result.isConfirmed) {

                        router.delete(`/admin/exams/${exam_id}/essays/${essay_id}/destroy`);

                        Swal.fire({
                            title: 'Deleted!',
                            text: 'Soal Ujian Berhasil Dihapus!.',
                            icon: 'success',
                            timer: 2000,
                            showConfirmButton: false,
                        });
                    }
                })
            }

            //return
            return {
                destroy,
                destroyEssay,
            }

        }

    }

</script>

<style>

</style>
