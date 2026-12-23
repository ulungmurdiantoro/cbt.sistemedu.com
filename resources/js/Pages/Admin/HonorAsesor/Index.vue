<template>
    <Head>
        <title>Honor Asesor &amp; PK - Aplikasi Ujian Online</title>
    </Head>
    <div class="container-fluid mb-5 mt-5">
        <div class="row g-3 mb-4">
            <div v-for="c in cards" :key="c.label" class="col-6 col-md-3">
                <div class="card border-0 shadow h-100">
                    <div class="card-body d-flex align-items-center">
                        <i :class="['fa', c.icon, 'fa-lg me-3', c.color]"></i>
                        <div>
                            <div class="h4 mb-0 num">{{ c.value }}</div>
                            <div class="small text-muted">{{ c.label }}</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div v-if="$page.props.session.success" class="alert alert-success border-0 shadow mb-3">
            {{ $page.props.session.success }}
        </div>

        <ListToolbar v-model="search" placeholder="cari nama atau sesi..." @search="apply">
            <template #actions>
                <button class="btn btn-md btn-success border-0 shadow" :disabled="!selectedRows.length" @click="openModal(selectedRows)">
                    <i class="fa fa-check me-2"></i> Tandai Dibayar<template v-if="selectedRows.length"> ({{ selectedRows.length }})</template>
                </button>
            </template>
            <template #filters>
                <select v-model="peran" class="form-select border-0 shadow w-auto filter-peran" aria-label="Peran" @change="apply">
                    <option value="">Semua peran</option>
                    <option value="asesor">Asesor</option>
                    <option value="pk">Pengambil Keputusan</option>
                </select>
                <select v-model="orang" class="form-select border-0 shadow w-auto filter-orang" aria-label="Penerima" @change="apply">
                    <option value="">Semua penerima</option>
                    <option v-for="a in penerima" :key="a.id" :value="String(a.id)">{{ a.name }}</option>
                </select>
                <select v-model="status" class="form-select border-0 shadow w-auto" aria-label="Status" @change="apply">
                    <option value="belum">Belum dibayar</option>
                    <option value="siap">Belum dibayar, tugas selesai</option>
                    <option value="dibayar">Sudah dibayar</option>
                    <option value="semua">Semua</option>
                </select>
            </template>
        </ListToolbar>

        <div class="card border-0 shadow">
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered table-centered table-list mb-0 rounded">
                        <thead class="thead-dark">
                            <tr class="border-0">
                                <th class="border-0 rounded-start text-center" style="width:4%">
                                    <input type="checkbox" class="form-check-input" aria-label="Pilih semua di halaman ini"
                                        :checked="allSelected" :disabled="!payableRows.length" @change="toggleAll">
                                </th>
                                <th class="border-0">Penerima</th>
                                <th class="border-0">Sesi</th>
                                <th class="border-0" style="width:9%">Peserta</th>
                                <th class="border-0" style="width:12%">Tugas</th>
                                <th class="border-0" style="width:16%">Status</th>
                                <th class="border-0 rounded-end" style="width:10%">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(r, i) in rows.data" :key="r.key">
                                <td class="text-center">
                                    <input v-if="r.status === 'belum'" v-model="selected" type="checkbox" class="form-check-input"
                                        :value="r.key" :aria-label="`Pilih ${r.nama} (${peranLabel(r.peran)}), ${r.sesi}`">
                                </td>
                                <td class="cell-wrap">
                                    <!-- Nama hanya di baris pertama orang & peran itu, supaya terbaca sebagai satu kelompok -->
                                    <template v-if="firstOfGroup(i)">
                                        <span class="fw-bolder">{{ r.nama }}</span>
                                        <div class="my-1"><StatusBadge :tone="r.peran === 'pk' ? 'accent' : 'neutral'" :label="peranLabel(r.peran)" /></div>
                                        <div v-if="totals[`${r.peran}-${r.user_id}`]" class="small text-muted">{{ totals[`${r.peran}-${r.user_id}`] }} peserta belum dibayar</div>
                                    </template>
                                </td>
                                <td class="cell-wrap">
                                    <Link :href="`/admin/exam_sessions/${r.sesi_id}`">{{ r.sesi }}</Link>
                                    <div class="small text-muted">{{ fmtDate(r.tanggal) }}<template v-if="r.kode_batch"> · Batch {{ r.kode_batch }}</template></div>
                                </td>
                                <td class="text-center">
                                    <span class="fw-bolder num">{{ r.jumlah }}</span>
                                    <div v-if="r.belum_ujian" class="small text-muted" title="Tidak masuk hitungan honor">{{ r.belum_ujian }} tidak/belum ujian</div>
                                </td>
                                <td class="text-center">
                                    <span v-if="!r.jumlah" class="text-muted">—</span>
                                    <StatusBadge v-else-if="r.sesi_lama && r.selesai >= r.jumlah" tone="neutral" label="Sesi lama"
                                        title="Penilaian sesi ini belum dilacak per peserta di CBT" />
                                    <StatusBadge v-else :tone="r.selesai >= r.jumlah ? 'success' : 'secondary'" :label="`${r.selesai}/${r.jumlah} ${r.peran === 'pk' ? 'diverifikasi' : 'dinilai'}`" />
                                </td>
                                <td class="text-center">
                                    <template v-if="r.payment">
                                        <StatusBadge tone="success" :label="`Dibayar ${fmtDate(r.payment.paid_at)}`" />
                                        <div v-if="r.payment.nominal !== null" class="small text-muted num">
                                            {{ rupiah(r.payment.nominal) }}<template v-if="r.payment.jumlah_baris > 1"> untuk {{ r.payment.jumlah_baris }} baris</template>
                                        </div>
                                        <div v-if="r.payment.catatan" class="small text-muted text-wrap">{{ r.payment.catatan }}</div>
                                        <div v-if="r.payment.oleh" class="small text-muted">oleh {{ r.payment.oleh }}</div>
                                    </template>
                                    <StatusBadge v-else-if="r.status === 'belum'" tone="danger" label="Belum dibayar" />
                                    <StatusBadge v-else tone="neutral" label="Belum ada ujian" />
                                </td>
                                <td class="text-center">
                                    <button v-if="r.status === 'belum'" class="btn btn-sm btn-success border-0 shadow" @click="openModal([r])">
                                        Tandai dibayar
                                    </button>
                                    <button v-else-if="r.payment" class="btn btn-sm btn-gray-100 border-0 shadow" @click="cancel(r)">
                                        Batalkan
                                    </button>
                                </td>
                            </tr>
                            <tr v-if="rows.data.length === 0">
                                <td colspan="7" class="text-center text-muted py-5">
                                    <i class="fa fa-wallet fa-2x d-block mb-2 text-gray-300"></i>
                                    <strong class="d-block">{{ emptyTitle }}</strong>
                                    <span class="small">Daftar ini terisi dari asesor dan Pengambil Keputusan yang ditunjuk di detail sesi, setelah pesertanya mulai ujian.</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <Pagination :links="rows.links" align="end" :total="rows.total" :from="rows.from" :to="rows.to" entity="baris" />
            </div>
        </div>

        <!-- Tandai dibayar -->
        <div v-if="modal.open" class="modal d-block" style="background:rgba(0,0,0,.5)" role="dialog" aria-modal="true" @keydown.esc="closeModal">
            <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
                <form class="modal-content" @submit.prevent="submit">
                    <div class="modal-header">
                        <h6 class="modal-title fw-bolder mb-0">Tandai honor sudah dibayar</h6>
                        <button type="button" class="btn-close" aria-label="Tutup" @click="closeModal"></button>
                    </div>
                    <div class="modal-body">
                        <ul class="list-unstyled small mb-3">
                            <li v-for="g in modalGroups" :key="g.key" class="mb-1">
                                <span class="fw-bolder">{{ g.nama }}</span> ({{ peranLabel(g.peran) }}): {{ g.peserta }} peserta, {{ g.sesi }} sesi
                            </li>
                        </ul>
                        <div v-if="modalUnfinished" class="alert alert-warning small">
                            {{ modalUnfinished }} peserta belum selesai dinilai atau diverifikasi. Mereka tetap ikut ditandai dibayar.
                        </div>
                        <div v-if="modalErrors.length" class="alert alert-danger small">
                            <div v-for="e in modalErrors" :key="e">{{ e }}</div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="honor-tanggal">Tanggal bayar</label>
                            <input id="honor-tanggal" ref="tanggal" v-model="modal.paid_at" type="date" class="form-control" required>
                        </div>
                        <div v-if="modalUsers === 1" class="mb-3">
                            <label class="form-label" for="honor-nominal">Nominal total <span class="text-muted">(boleh kosong)</span></label>
                            <div class="input-group">
                                <span class="input-group-text">Rp</span>
                                <input id="honor-nominal" :value="nominalText" type="text" inputmode="numeric" class="form-control" autocomplete="off"
                                    @input="onNominal">
                            </div>
                        </div>
                        <p v-else class="small text-muted">Nominal bisa diisi bila yang ditandai hanya satu orang.</p>
                        <div>
                            <label class="form-label" for="honor-catatan">Catatan <span class="text-muted">(boleh kosong)</span></label>
                            <input id="honor-catatan" v-model="modal.catatan" type="text" maxlength="500" class="form-control" placeholder="mis. nomor referensi transfer">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-gray-100" @click="closeModal">Batal</button>
                        <button type="submit" class="btn btn-success" :disabled="saving">
                            <i class="fa fa-check me-1"></i> {{ saving ? 'Menyimpan...' : 'Tandai Dibayar' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</template>

<script>
import LayoutAdmin from '../../../Layouts/Admin.vue';
import Pagination from '../../../Components/Pagination.vue';
import ListToolbar from '../../../Components/Admin/ListToolbar.vue';
import StatusBadge from '../../../Components/StatusBadge.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import Swal from 'sweetalert2';

export default {
    layout: LayoutAdmin,
    components: { ListToolbar, Head, Link, Pagination, StatusBadge },
    props: {
        rows:    Object,
        summary: Object,
        totals:   Object,   // { "peran-user_id": jumlah peserta belum dibayar }
        penerima: Array,
        filters:  Object,
    },

    data() {
        return {
            search:   this.filters?.q ?? '',
            orang:    String(this.filters?.penerima ?? ''),
            peran:    this.filters?.peran ?? '',
            status:   this.filters?.status ?? 'belum',
            selected: [],
            saving:   false,
            modal:    { open: false, rows: [], paid_at: '', nominal: null, catatan: '' },
            modalErrors: [],
        };
    },

    computed: {
        cards() {
            return [
                { label: 'Asesor belum dibayar',       value: this.summary.asesor, icon: 'fa-user-tie',        color: 'text-danger' },
                { label: 'PK belum dibayar',           value: this.summary.pk,     icon: 'fa-gavel',           color: 'text-primary' },
                { label: 'Sesi belum lunas',           value: this.summary.sesi,   icon: 'fa-stopwatch',       color: 'text-warning' },
                { label: 'Honor yang tugasnya selesai', value: this.summary.siap,  icon: 'fa-clipboard-check', color: 'text-success' },
            ];
        },
        payableRows() {
            return this.rows.data.filter(r => r.status === 'belum');
        },
        selectedRows() {
            return this.payableRows.filter(r => this.selected.includes(r.key));
        },
        allSelected() {
            return this.payableRows.length > 0 && this.selectedRows.length === this.payableRows.length;
        },
        modalGroups() {
            const groups = {};
            this.modal.rows.forEach(r => {
                const key = `${r.peran}-${r.user_id}`;
                const g = groups[key] ??= { key, nama: r.nama, peran: r.peran, peserta: 0, sesi: 0 };
                g.peserta += r.jumlah;
                g.sesi    += 1;
            });
            return Object.values(groups);
        },
        // Asesor yang juga PK = satu orang, jadi nominalnya tetap bisa diisi
        modalUsers() {
            return new Set(this.modal.rows.map(r => r.user_id)).size;
        },
        modalUnfinished() {
            return this.modal.rows.reduce((n, r) => n + r.jumlah - r.selesai, 0);
        },
        nominalText() {
            return this.modal.nominal === null ? '' : this.modal.nominal.toLocaleString('id-ID');
        },
        emptyTitle() {
            if (this.filters?.q || this.filters?.penerima || this.filters?.peran) return 'Tidak ada yang cocok dengan pencarian';
            return {
                belum:   'Semua honor sudah dibayar',
                siap:    'Tidak ada honor yang siap dibayar',
                dibayar: 'Belum ada honor yang ditandai dibayar',
            }[this.filters?.status] ?? 'Belum ada asesor atau PK yang ditunjuk';
        },
    },

    watch: {
        // Pindah halaman / filter / setelah menyimpan: pilihan lama tidak boleh terbawa diam-diam
        rows() {
            this.selected = [];
        },
    },

    methods: {
        apply() {
            router.get('/admin/honor-asesor', { q: this.search, peran: this.peran, penerima: this.orang, status: this.status }, { preserveState: true });
        },
        firstOfGroup(i) {
            const [prev, row] = [this.rows.data[i - 1], this.rows.data[i]];
            return this.filters.status === 'dibayar' || !prev || prev.user_id !== row.user_id || prev.peran !== row.peran;
        },
        peranLabel(p) {
            return p === 'pk' ? 'Pengambil Keputusan' : 'Asesor';
        },
        toggleAll(e) {
            this.selected = e.target.checked ? this.payableRows.map(r => r.key) : [];
        },
        openModal(rows) {
            const now = new Date();
            const pad = n => String(n).padStart(2, '0');
            this.modalErrors = [];
            this.modal = {
                open: true, rows: [...rows], nominal: null, catatan: '',
                paid_at: `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`,
            };
            this.$nextTick(() => this.$refs.tanggal?.focus());
        },
        closeModal() {
            if (!this.saving) this.modal.open = false;
        },
        onNominal(e) {
            const digits = e.target.value.replace(/\D/g, '').slice(0, 12);
            this.modal.nominal = digits ? Number(digits) : null;
            e.target.value = this.nominalText;
        },
        submit() {
            this.saving = true;
            router.post('/admin/honor-asesor', {
                rows:    this.modal.rows.map(r => ({ peran: r.peran, user_id: r.user_id, sesi_id: r.sesi_id, student_ids: r.student_ids })),
                paid_at: this.modal.paid_at,
                nominal: this.modalUsers === 1 ? this.modal.nominal : null,
                catatan: this.modal.catatan || null,
            }, {
                preserveScroll: true,
                preserveState:  true,
                onSuccess: () => { this.modal.open = false; },
                onError:   (errors) => { this.modalErrors = Object.values(errors); },
                onFinish:  () => { this.saving = false; },
            });
        },
        cancel(r) {
            const lain = r.payment.jumlah_baris > 1
                ? ` Pembayaran ini mencakup ${r.payment.jumlah_baris} baris, semuanya ikut dibatalkan.`
                : '';
            Swal.fire({
                title: 'Batalkan tanda bayar?',
                text: `Honor ${r.nama} kembali ke daftar belum dibayar.${lain} Tanggal, nominal, dan catatannya dihapus.`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                confirmButtonText: 'Ya, batalkan',
                cancelButtonText: 'Tidak',
            }).then((result) => {
                if (result.isConfirmed) {
                    router.delete(`/admin/honor-asesor/${r.payment.id}`, { preserveScroll: true, preserveState: true });
                }
            });
        },
        rupiah(n) {
            return `Rp ${Number(n).toLocaleString('id-ID')}`;
        },
        fmtDate(t) {
            if (!t) return '—';
            return new Date(t.length === 10 ? `${t}T00:00:00` : t.replace(' ', 'T'))
                .toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
        },
    },
}
</script>

<style scoped>
/* Volt memangkas lebar otomatis; "Pengambil Keputusan" tertutup panah */
.filter-peran {
    min-width: 215px;
}
.filter-orang {
    max-width: 240px;
}
</style>
