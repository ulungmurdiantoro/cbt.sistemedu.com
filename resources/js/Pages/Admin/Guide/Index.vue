<template>
    <Head><title>Panduan Admin</title></Head>

    <div class="container-fluid mb-5 mt-5">
        <div class="row">
            <div class="col-lg-10 col-xl-9 mx-auto">

                <!-- Header -->
                <div class="card border-0 shadow mb-4">
                    <div class="card-body">
                        <h5 class="mb-1"><i class="fa fa-life-ring me-2 text-primary"></i>Panduan Admin</h5>
                        <p class="text-muted mb-0 small">
                            Admin menyiapkan seluruh fondasi: data master (tipe ujian, skema, ujian, sesi), akun peserta,
                            lalu memproses pendaftaran sertifikasi dari verifikasi dokumen sampai penerbitan FR.AK.01 —
                            termasuk menugaskan asesor dan menunjuk Pengambil Keputusan tiap sesi. Keputusan kelulusan akhir ada di tangan
                            <strong>Pengambil Keputusan</strong> (verifikasi) dan <strong>Manajer Sertifikasi</strong> (verifikasi ulang &amp; finalisasi), bukan admin.
                        </p>
                    </div>
                </div>

                <div class="accordion" id="panduanAdmin">

                    <!-- 1 -->
                    <div class="accordion-item">
                        <h2 class="accordion-header">
                            <button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#a1">
                                <span class="badge bg-primary me-2">1</span> Lingkup peran &amp; dashboard
                            </button>
                        </h2>
                        <div id="a1" class="accordion-collapse collapse show" data-bs-parent="#panduanAdmin">
                            <div class="accordion-body">
                                <p class="mb-2">Menu di sidebar kiri mengikuti urutan kerja, dari menyiapkan data sampai menutup penilaian:</p>
                                <div class="table-responsive mb-2">
                                    <table class="table table-sm table-bordered mb-0">
                                        <tbody>
                                            <tr><td style="width:190px" class="fw-bolder">Tipe Ujian / Skema / Ujian / Sesi Ujian</td><td>Data master yang harus ada sebelum ujian &amp; sertifikasi bisa jalan.</td></tr>
                                            <tr><td class="fw-bolder">Peserta</td><td>Akun peserta ujian (login soal), termasuk pembagian ke sesi &amp; batch.</td></tr>
                                            <tr><td class="fw-bolder">Permohonan</td><td>Pendaftaran sertifikasi peserta — verifikasi dokumen, approve, terbitkan FR.APL.01 / FR.AK.01.</td></tr>
                                            <tr><td class="fw-bolder">Sesi Ujian (detail sesi)</td><td>Pusat kerja satu sesi: penunjukan Pengambil Keputusan, peserta &amp; penugasan asesor, permohonan sesi itu, Verifikasi TUK, TTD AK.01.</td></tr>
                                            <tr><td class="fw-bolder">Hasil Penilaian</td><td>Rekap nilai PG / Esai / Wawancara per sesi, detail jawaban, unduhan Laporan Nilai (Excel / PDF), dan pengiriman SP / SK.</td></tr>
                                            <tr><td class="fw-bolder">Kelola User</td><td>Akun staf: admin, asesor, Pengambil Keputusan, Manajer Sertifikasi — beserta tanda tangannya.</td></tr>
                                        </tbody>
                                    </table>
                                </div>
                                <div class="note-box small mb-2">
                                    <i class="fa fa-stopwatch me-1"></i>
                                    Semua pekerjaan untuk <strong>satu sesi</strong> bisa dibuka dari satu tempat: menu
                                    <span class="badge bg-gray-200 text-gray-800 border">Sesi Ujian</span> → buka sesi → pindah lewat baris tab
                                    <strong>Peserta &amp; Asesor · Permohonan · Verifikasi TUK · TTD AK.01</strong>.
                                    Tab yang sama muncul di setiap halaman sesi, jadi tidak perlu memilih sesi berulang kali dari menu berbeda.
                                </div>
                                <div class="note-box small mb-0">
                                    Admin bisa memegang lebih dari satu peran. Kalau akun Anda juga asesor / Pengambil Keputusan / Manajer Sertifikasi,
                                    tombol pindah portal muncul di bagian bawah sidebar.
                                </div>
                                <div class="note-box small mb-0 mt-2">
                                    Butuh layar lebih lega (mis. tabel nilai yang lebar)? Klik tombol <i class="fa fa-bars"></i>
                                    di kiri atas untuk mengecilkan sidebar menjadi ikon saja; arahkan kursor ke sidebar untuk
                                    melihat nama menunya. Pilihan ini diingat di browser Anda.
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- 2 -->
                    <div class="accordion-item">
                        <h2 class="accordion-header">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#a2">
                                <span class="badge bg-primary me-2">2</span> Menyiapkan data master
                            </button>
                        </h2>
                        <div id="a2" class="accordion-collapse collapse" data-bs-parent="#panduanAdmin">
                            <div class="accordion-body">
                                <p class="small text-muted mb-2">Urutannya berjenjang — tiap langkah memakai hasil langkah sebelumnya:</p>
                                <ol class="mb-2">
                                    <li><strong>Tipe Ujian</strong> — kategori besar: Pilihan Ganda, Essay, atau Essay Migas (esai dengan unggah berkas).</li>
                                    <li><strong>Skema</strong> — skema sertifikasi: judul, kode skema, KKM (nilai kelulusan), dan daftar <em>dokumen persyaratan</em> (wajib / opsional) yang harus diunggah peserta.</li>
                                    <li><strong>Ujian</strong> — bank soal untuk sebuah skema: soal PG dan/atau esai beserta bobot nilainya.</li>
                                    <li><strong>Sesi Ujian</strong> — jadwal pelaksanaan: waktu mulai/selesai, kode batch, ujian PG &amp; esai yang dipakai, dan apakah ada komponen wawancara.</li>
                                </ol>
                                <div class="alert alert-warning small mb-0">
                                    Bobot PG / Esai / Wawancara pada sesi menentukan cara Nilai Akhir dihitung. Kalau salah satu
                                    komponen tidak dipakai, bobotnya otomatis dinormalisasi ke komponen yang ada.
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- 3 -->
                    <div class="accordion-item">
                        <h2 class="accordion-header">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#a3">
                                <span class="badge bg-primary me-2">3</span> Peserta &amp; akun ujian
                            </button>
                        </h2>
                        <div id="a3" class="accordion-collapse collapse" data-bs-parent="#panduanAdmin">
                            <div class="accordion-body">
                                <p class="small text-muted mb-2">Menu <span class="badge bg-gray-200 text-gray-800 border">Peserta</span> mengatur akun yang dipakai peserta untuk mengerjakan soal.</p>
                                <ul class="mb-2">
                                    <li>Tiap peserta punya <strong>No. Peserta</strong> unik dan terhubung ke satu skema (classroom) serta satu sesi/batch.</li>
                                    <li><strong>Re-issue akun ujian</strong> — dipakai kalau peserta perlu mengulang/masuk ulang: akun lama dinonaktifkan, akun baru dibuat. Jawaban lama tetap tersimpan terpisah.</li>
                                    <li><strong>Ganti Batch</strong> — memindahkan peserta ke sesi/batch lain <em>tanpa</em> membuat akun baru; hanya enrollment sesi yang berubah.</li>
                                </ul>
                                <div class="alert alert-secondary small mb-0">
                                    Setelah re-issue, cek tab <strong>Peserta &amp; Asesor</strong> pada sesi terkait —
                                    penugasan asesor ikut dipindahkan ke akun baru supaya nama peserta tidak tampil dobel saat asesor menilai.
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- 4 -->
                    <div class="accordion-item">
                        <h2 class="accordion-header">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#a4">
                                <span class="badge bg-primary me-2">4</span> Permohonan — verifikasi dokumen &amp; FR.APL.01
                            </button>
                        </h2>
                        <div id="a4" class="accordion-collapse collapse" data-bs-parent="#panduanAdmin">
                            <div class="accordion-body">
                                <p class="small text-muted mb-2">Menu <span class="badge bg-gray-200 text-gray-800 border">Permohonan</span> berisi pendaftaran sertifikasi yang diajukan peserta dari portalnya sendiri.
                                    Untuk melihat permohonan satu sesi saja, buka tab <strong>Permohonan</strong> di halaman sesi — Export Dokumen (ZIP) bisa langsung dipakai dari sana tanpa memilih skema.</p>
                                <ol class="mb-2">
                                    <li>Buka satu permohonan → periksa data diri, data pekerjaan, dan berkas persyaratan yang diunggah.</li>
                                    <li>Setiap dokumen persyaratan ditandai <span class="badge bg-success">Terverifikasi</span> atau <span class="badge bg-danger">Ditolak</span> (dengan catatan alasan).</li>
                                    <li>Status <strong>FR.APL.01</strong> menjadi <span class="badge bg-success">Lengkap</span> begitu semua dokumen <em>wajib</em> terverifikasi — dokumen opsional tidak menghalangi.</li>
                                    <li>FR.APL.01 &amp; FR.APL.03 bisa di-generate sebagai PDF dari halaman permohonan.</li>
                                </ol>
                                <div class="note-box small mb-0">
                                    Verifikasi kelengkapan dokumen ini <strong>tugas admin</strong>, bukan asesor. Pengambil Keputusan
                                    hanya meninjau ulang hasilnya, tidak mengulang dari nol.
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- 5 -->
                    <div class="accordion-item">
                        <h2 class="accordion-header">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#a5">
                                <span class="badge bg-primary me-2">5</span> Approve permohonan &amp; TTD LSP
                            </button>
                        </h2>
                        <div id="a5" class="accordion-collapse collapse" data-bs-parent="#panduanAdmin">
                            <div class="accordion-body">
                                <p class="small text-muted mb-2">Setelah dokumen lengkap, permohonan disetujui — di titik ini tanda tangan pihak LSP dibubuhkan ke FR.AK.01.</p>
                                <ul class="mb-2">
                                    <li>Tombol <span class="badge bg-success">Approve</span> mengunci permohonan dan mencatat nama serta TTD LSP (diambil dari tanda tangan default admin, atur di <span class="badge bg-gray-200 text-gray-800 border">Kelola User</span>).</li>
                                    <li>FR.AK.01 memuat tiga tanda tangan: <strong>Asesi</strong> (peserta, saat menandatangani pakta integritas), <strong>LSP</strong> (saat approve), dan <strong>Asesor</strong> (langkah 6).</li>
                                </ul>
                                <div class="alert alert-warning small mb-0">
                                    <i class="fa fa-stamp me-1"></i>
                                    Meterai elektronik pada FR.AK.01 baru dibubuhkan otomatis <strong>setelah ketiga tanda tangan lengkap</strong> —
                                    bukan saat approve. Lihat bagian 8.
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- 6 -->
                    <div class="accordion-item">
                        <h2 class="accordion-header">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#a6">
                                <span class="badge bg-primary me-2">6</span> Penugasan Asesor, Pengambil Keputusan &amp; TTD AK.01
                            </button>
                        </h2>
                        <div id="a6" class="accordion-collapse collapse" data-bs-parent="#panduanAdmin">
                            <div class="accordion-body">
                                <p class="small text-muted mb-2">Menu <span class="badge bg-gray-200 text-gray-800 border">Sesi Ujian</span> → buka sesi → tab <strong>Peserta &amp; Asesor</strong>
                                    → pilih asesor di kolom Asesor tiap peserta → <strong>Simpan Penugasan</strong>.</p>
                                <ul class="mb-2">
                                    <li>Satu peserta bisa diberi satu asesor. Asesor lalu melihat peserta itu di portalnya untuk menilai esai / wawancara dan mengisi Laporan Asesmen.</li>
                                    <li>Tabel yang sama menampilkan status permohonan tiap peserta (klik untuk membukanya). Selama ada pilihan asesor yang belum disimpan, muncul pengingat di bawah tabel, dan pindah halaman akan ditanya dulu.</li>
                                    <li>Tab <strong>TTD AK.01</strong> — asesor menandatangani FR.AK.01 untuk peserta yang ditugaskan. Bisa dilakukan asesor sendiri dari portalnya, atau oleh admin dari sini bila diperlukan.</li>
                                    <li>Nama &amp; TTD asesor yang muncul di FR.AK.01 diambil dari tanda tangan tersimpan asesor tersebut.</li>
                                    <li><strong>Pengambil Keputusan</strong> ditunjuk <em>per sesi</em> (bukan per peserta) di kartu Detail Sesi pada tab yang sama →
                                        pilih nama → <strong>Simpan</strong>. Hanya PK yang ditunjuk yang melihat sesi itu di portalnya dan bisa memverifikasi
                                        pesertanya; setelah itu Manajer Sertifikasi memverifikasi ulang dan memfinalisasi. Nama &amp; TTD PK ini yang tercetak
                                        di Keputusan Sertifikasi.</li>
                                </ul>
                                <div class="note-box small mb-0">
                                    Kalau di FR.AK.01 nama/TTD asesor kosong padahal sudah ditugaskan — berarti langkah TTD AK.01 belum
                                    dijalankan, atau asesor belum menyimpan tanda tangannya.
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- 7 -->
                    <div class="accordion-item">
                        <h2 class="accordion-header">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#a7">
                                <span class="badge bg-primary me-2">7</span> Hasil, laporan &amp; kelola user
                            </button>
                        </h2>
                        <div id="a7" class="accordion-collapse collapse" data-bs-parent="#panduanAdmin">
                            <div class="accordion-body">
                                <ul class="mb-2">
                                    <li><strong>Hasil Penilaian</strong> — daftar sesi dengan <strong>Progres</strong> per tahap (Ujian → Nilai → PK → MS →
                                        Final → SP → SK) dan kolom <strong>Perlu Tindakan</strong> yang menunjukkan tahap yang sedang macet.</li>
                                    <li><strong>Rekap Hasil</strong> (klik Rekap pada satu sesi) — kartu <strong>Progres Peserta</strong> di atas: klik satu tahap
                                        untuk menampilkan peserta yang belum menyelesaikannya. Di tabel, kolom <strong>Progres</strong> menandai tiap tahap
                                        (hijau = selesai, biru = sedang berjalan, kuning = tidak tercatat, merah = tidak ikut ujian) dan menulis tahap yang
                                        sedang ditunggu beserta siapa yang harus bertindak. Gunakan kotak cari dan filter tahap untuk menyaring peserta.
                                        Klik angka PG / Esai untuk melihat detail jawaban peserta.</li>
                                    <li><strong>Detail peserta</strong> (klik nama atau tombol <span class="badge bg-primary">Detail</span>) — panel berisi nilai,
                                        status setiap tahap (siapa &amp; kapan), semua dokumen (permohonan, FR.AK.01, FR.TUK.06, FR.AK.05, FR.AK.14, SP, SK,
                                        Sertifikat) dan riwayat kejadian peserta itu.</li>
                                    <li><strong>Laporan Nilai</strong> (dulu menu sendiri) — sekarang tombol <span class="badge bg-gray-200 text-gray-800 border">Laporan Nilai</span>
                                        di halaman Rekap Hasil tiap sesi: Excel nilai per ujian, PDF Ringkas (A4), atau PDF Lebar (A0) untuk arsip.</li>
                                    <li><strong>Honor Asesor &amp; PK</strong> — daftar asesor dan Pengambil Keputusan yang honornya belum dibayar, per sesi, dihitung dari peserta yang ikut ujian.
                                        Setelah transfer, centang barisnya lalu klik <strong>Tandai Dibayar</strong>. Selama sudah ditandai dibayar, asesor peserta itu
                                        tidak bisa diganti di detail sesi; klik <strong>Batalkan</strong> bila salah tandai.</li>
                                    <li><strong>Kelola User</strong> — buat/ubah akun staf, tetapkan peran (admin / asesor / Pengambil Keputusan / Manajer Sertifikasi), dan simpan tanda tangan tiap user (gambar langsung atau unggah gambar). TTD ini yang dipakai di dokumen resmi.</li>
                                </ul>
                                <div class="alert alert-secondary small mb-0">
                                    Kelulusan diverifikasi <strong>Pengambil Keputusan</strong> yang ditunjuk di detail sesi, lalu diverifikasi ulang
                                    &amp; difinalisasi (nomor SK / SP / Sertifikat) oleh <strong>Manajer Sertifikasi</strong> — masing-masing di
                                    portalnya sendiri, memakai data yang sudah admin siapkan di atas. Sesi tanpa Pengambil Keputusan tidak muncul di
                                    portal PK mana pun.
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- 8 -->
                    <div class="accordion-item">
                        <h2 class="accordion-header">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#a8">
                                <span class="badge bg-primary me-2">8</span> Materai elektronik
                            </button>
                        </h2>
                        <div id="a8" class="accordion-collapse collapse" data-bs-parent="#panduanAdmin">
                            <div class="accordion-body">
                                <p class="small text-muted mb-2">Pembubuhan meterai (Peruri e-Meterai) berjalan otomatis di latar belakang — admin tidak menekan tombol apa pun.</p>
                                <ul class="mb-2">
                                    <li><strong>FR.AK.01</strong> — meterai dibubuhkan otomatis begitu tanda tangan Asesi + LSP + Asesor <em>ketiganya</em> lengkap.</li>
                                    <li><strong>FR.AK.14</strong> (Surat Pernyataan Pemegang Sertifikat) — ditandatangani peserta yang LULUS setelah finalisasi, lalu dibubuhi meterai otomatis. SK &amp; Sertifikat baru bisa diunduh peserta setelah langkah ini selesai.</li>
                                </ul>
                                <div class="alert alert-danger small mb-0">
                                    Kalau status meterai tersangkut di <em>Sedang Diproses</em> dalam waktu lama, biasanya penyebabnya di
                                    sisi server: <em>queue worker</em> mati, kredensial Peruri salah, atau kuota/saldo habis — perlu
                                    penanganan teknis, bukan diulang dari portal.
                                </div>
                            </div>
                        </div>
                    </div>

                </div>

                <p class="text-muted small text-center mt-4">
                    Alur ringkas: data master → akun peserta → verifikasi dokumen → approve (TTD LSP) → tugaskan asesor (TTD AK.01)
                    → penilaian → Pengambil Keputusan sesi memverifikasi → Manajer Sertifikasi memfinalisasi.
                </p>

            </div>
        </div>
    </div>
</template>

<script>
import LayoutAdmin from '../../../Layouts/Admin.vue';
import guideLayout from '../../../Layouts/guideLayout';
import { Head } from '@inertiajs/vue3';

export default {
    layout: guideLayout(LayoutAdmin),
    components: { Head },
}
</script>

<style scoped>
/* Bootstrap build ini tidak mendefinisikan --bs-accordion-bg / bg-light / text-dark,
   jadi tiap bagian dijadikan kartu putih solid sendiri-sendiri (senada kartu "Panduan"
   di atas) — tidak ada elemen yang transparan lagi. */
.accordion-item {
    background-color: #ffffff;
    border: none;
    border-radius: 0.5rem;
    box-shadow: 0 1px 3px 0 rgba(0, 0, 0, .1), 0 1px 2px 0 rgba(0, 0, 0, .06);
    margin-bottom: 14px;
    overflow: hidden;
}
.accordion-item:last-child { margin-bottom: 0; }
.accordion-button {
    background-color: #ffffff;
    color: #1f2937;
    font-weight: 600;
    box-shadow: none;
}
.accordion-button:not(.collapsed) { background-color: #1f2937; color: #fff; }
.accordion-button:not(.collapsed)::after { filter: invert(1) brightness(2); }
.accordion-button:focus { box-shadow: none; }
.accordion-body { background-color: #ffffff; color: #374151; }
.note-box {
    background-color: #eef2f7;
    border-left: 3px solid #9ca3af;
    border-radius: .375rem;
    padding: .65rem 1rem;
    color: #374151;
}
</style>
