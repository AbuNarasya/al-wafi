import Alpine from 'alpinejs';
import './cari-dropdown';

window.Alpine = Alpine;

/**
 * rowFilter — padanan RowFilter.tsx app asli (branch dev) untuk Blade/Alpine.
 *
 * Filter inline per-kolom + cari global, murni client-side atas baris tabel yang
 * sudah dirender server. Dipakai di halaman daftar master (data dimuat penuh,
 * tanpa pagination).
 *
 * Konvensi markup (lihat komponen <x-filter-bar> & <x-fcol>):
 *   <div x-data="rowFilter" x-cloak>
 *     <input data-role="global" @input="apply()">        // cari global (OR antar sel)
 *     <table>
 *       <thead>
 *         <tr> …header… </tr>
 *         <tr> <th><input data-col="0"></th> … <select data-col="3"> … </tr>
 *       </thead>
 *       <tbody>
 *         <tr data-row> …sel… </tr>
 *         <tr data-empty style="display:none"> …tak ada data cocok… </tr>
 *       </tbody>
 *     </table>
 *   </div>
 *
 * - data-col = indeks kolom (0-based) yang difilter. <input> = substring, <select>
 *   = cocok persis (opsi diturunkan otomatis dari nilai sel unik).
 * - Antar kolom digabung AND; cari global OR antar semua sel di baris.
 */
document.addEventListener('alpine:init', () => {
    Alpine.data('rowFilter', () => ({
        count: 0,
        hasFilter: false,
        // Baris filter per kolom mustahil dipakai di layar ponsel — ia dilipat
        // dan dibuka lewat tombol "Filter" (lihat <x-filter-bar>). `adaKolom`
        // menahan tombolnya muncul di daftar yang memang tak punya baris filter.
        adaKolom: false,
        filterTampak: false,

        bukaFilter() {
            this.filterTampak = ! this.filterTampak;
            this.$root.toggleAttribute('data-filter-tampak', this.filterTampak);
        },

        init() {
            this.adaKolom = !! this.$root.querySelector('thead tr:nth-child(2) [data-col]');
            // Isi opsi dropdown tiap kolom select dari nilai sel unik.
            this.$root.querySelectorAll('select[data-col]').forEach((sel) => {
                const idx = Number(sel.dataset.col);
                const seen = new Set();
                this.rows().forEach((row) => {
                    const t = this.cellText(row, idx);
                    if (t) seen.add(t);
                });
                [...seen]
                    .sort((a, b) => a.localeCompare(b, 'id'))
                    .forEach((v) => {
                        const o = document.createElement('option');
                        o.value = v;
                        o.textContent = v;
                        sel.appendChild(o);
                    });
            });
            this.apply();
        },

        rows() {
            return [...this.$root.querySelectorAll('tbody tr[data-row]')];
        },

        cellText(row, idx) {
            return (row.children[idx]?.textContent || '').replace(/\s+/g, ' ').trim();
        },

        apply() {
            const root = this.$root;
            const g = root.querySelector('[data-role="global"]');
            const q = (g?.value || '').trim().toLowerCase();
            const filters = [...root.querySelectorAll('[data-col]')]
                .map((el) => ({
                    idx: Number(el.dataset.col),
                    type: el.tagName === 'SELECT' ? 'select' : 'text',
                    val: (el.value || '').trim(),
                }))
                .filter((f) => f.val !== '');

            let shown = 0;
            this.rows().forEach((row) => {
                let ok = true;
                for (const f of filters) {
                    const cell = this.cellText(row, f.idx);
                    if (f.type === 'select') {
                        if (cell !== f.val) { ok = false; break; }
                    } else if (!cell.toLowerCase().includes(f.val.toLowerCase())) {
                        ok = false;
                        break;
                    }
                }
                if (ok && q) {
                    ok = [...row.children].some((c) =>
                        (c.textContent || '').toLowerCase().includes(q));
                }
                row.style.display = ok ? '' : 'none';
                if (ok) shown++;
            });

            this.count = shown;
            this.hasFilter = q !== '' || filters.length > 0;
            const empty = root.querySelector('[data-empty]');
            if (empty) empty.style.display = shown === 0 ? '' : 'none';
        },

        reset() {
            this.$root
                .querySelectorAll('[data-col],[data-role="global"]')
                .forEach((el) => { el.value = ''; });
            this.apply();
        },
    }));
});

/**
 * aksiForm — PAPAN SIMPAN yang melekat di kaki layar pada formulir panjang.
 *
 * Di ponsel, tombol Simpan formulir kas keluar/jurnal/pengajuan berada jauh di
 * bawah beberapa layar gulungan; petugas harus menggulir turun untuk menyimpan,
 * lalu menggulir naik lagi untuk memeriksa. Baris tombolnya dibuat melekat
 * sehingga selalu terjangkau.
 *
 * Barisnya dikenali dari markup yang memang sudah seragam di 50 formulir:
 * pembungkus terakhir di dalam <form> yang berisi tombol kirim. Syarat tambahan
 * menjaga formulir SATU TOMBOL (mis. tombol Hapus di dalam baris tabel) tak ikut
 * dilekatkan — itu akan menempelkan tombol hapus di kaki layar, persis yang tak
 * boleh terjadi.
 *
 * Seperti tabelTumpuk: hanya berjalan di bawah 768px, tak menyentuh DOM desktop.
 */
(function () {
    const SEMPIT = window.matchMedia('(max-width: 767px)');

    function tandai(form) {
        if (form.hasAttribute('data-aksi-siap')) return;
        form.setAttribute('data-aksi-siap', '');

        // Formulir pendek & formulir satu tombol dilewati: melekatkan baris
        // tombolnya justru memakan layar tanpa menolong siapa pun.
        const isian = form.querySelectorAll('input:not([type="hidden"]), select, textarea');
        if (isian.length < 4) return;
        if (form.closest('td, th')) return; // formulir di dalam baris tabel

        const kirim = [...form.querySelectorAll('button')]
            .filter((b) => ! b.type || b.type === 'submit').pop();
        if (! kirim) return;

        const baris = kirim.parentElement;
        // Harus benar-benar BARIS TOMBOL, bukan sel isian yang kebetulan memuatnya.
        if (! baris || baris.querySelector('input:not([type="hidden"]), select, textarea')) return;

        baris.setAttribute('data-aksi-form', '');
    }

    function sapu() {
        if (! SEMPIT.matches) return;
        document.querySelectorAll('form').forEach(tandai);
    }

    document.addEventListener('DOMContentLoaded', sapu);
    SEMPIT.addEventListener('change', sapu);
})();

/**
 * tabelTumpuk — DAFTAR bertabel menjadi KARTU di layar sempit.
 *
 * Aplikasi ini punya 138 tabel di 184 tampilan; menyunting satu per satu tak
 * akan pernah selesai dan hasilnya tak akan seragam. Karena itu judul kolom
 * DISALIN dari <thead> ke tiap sel sebagai `data-label`, lalu CSS di app.css
 * yang menumpuknya. Satu tempat untuk seluruh daftar.
 *
 * Hanya berjalan di bawah 768px, dan tak melakukan apa pun di atas itu — DOM
 * desktop tidak disentuh sama sekali. Kalau jendela dipersempit kemudian
 * (atau ponsel diputar), ia dijalankan sekali saat ambangnya terlewati.
 *
 * Tabel MATRIKS dikecualikan lewat `data-matriks`: barisnya bukan satu benda
 * melainkan sumbu (jalur × komponen biaya, akun × dua belas bulan), dan
 * menumpuknya justru menghancurkan artinya — ia tetap digeser mendatar.
 *
 * Kelasnya SENGAJA bukan utilitas Tailwind: Tailwind hanya memindai Blade,
 * jadi kelas yang dirakit di sini akan hilang saat build tanpa pesan apa pun.
 */
(function () {
    const SEMPIT = window.matchMedia('(max-width: 767px)');

    /**
     * Teks tiap <th> pada baris judul, menurut posisi kolomnya.
     *
     * `null` bila kepalanya memakai colspan/rowspan: pemetaan judul ke sel di
     * sini murni menurut POSISI, dan kepala bertingkat (mis. Ikhwan/Akhwat di
     * dashboard PPSB) akan menghasilkan label yang salah — lebih baik tabelnya
     * dibiarkan digeser mendatar daripada diberi keterangan keliru.
     */
    function judulKolom(tabel) {
        const baris = tabel.querySelector('thead tr');
        if (! baris) return null;

        const bertingkat = [...baris.children].some((th) => th.colSpan > 1 || th.rowSpan > 1);

        return bertingkat ? null : [...baris.children].map((th) => (th.textContent || '').replace(/\s+/g, ' ').trim());
    }

    function siapkan(tabel) {
        if (tabel.hasAttribute('data-tumpuk') || tabel.hasAttribute('data-matriks')) return;

        const judul = judulKolom(tabel);
        if (! judul || judul.length < 2) return; // tabel satu kolom tak perlu ditumpuk

        tabel.querySelectorAll('tbody tr').forEach((baris) => {
            let sudahAdaJudul = false;
            [...baris.children].forEach((sel, i) => {
                // Sel bergabung (baris total, "tidak ada data") jadi satu blok penuh.
                if (sel.colSpan > 1) {
                    sel.setAttribute('data-tumpuk-penuh', '');

                    return;
                }
                const teks = (sel.textContent || '').replace(/\s+/g, ' ').trim();
                // Kosong DAN tanpa elemen apa pun — kolom centang & ikon tak ikut
                // disembunyikan meski teksnya kosong.
                if (teks === '' && sel.children.length === 0) {
                    sel.setAttribute('data-tumpuk-kosong', '');

                    return;
                }

                const label = judul[i] ?? '';
                // Kolom aksi & pegangan urutan tak diberi label: isinya tombol,
                // dan "Aksi: Ubah Hapus" hanya menambah kata tanpa menambah arti.
                if (label === '' || /^(aksi|urutan)$/i.test(label)) {
                    sel.setAttribute('data-tumpuk-aksi', '');
                } else {
                    sel.setAttribute('data-label', label);
                    // Sel berlabel PERTAMA menjadi judul kartu — labelnya
                    // disembunyikan dan tulisannya ditebalkan.
                    if (! sudahAdaJudul) {
                        sel.setAttribute('data-tumpuk-judul', '');
                        sudahAdaJudul = true;
                    }
                }
            });
        });

        // Baris filter per kolom ikut diberi label dari baris judul, supaya saat
        // dibuka di ponsel setiap isian jelas menyaring kolom yang mana.
        const barisFilter = tabel.querySelector('thead tr:nth-child(2)');
        if (barisFilter) {
            [...barisFilter.children].forEach((th, i) => {
                if (th.querySelector('[data-col]')) {
                    th.setAttribute('data-label', judul[i] ?? '');
                } else {
                    th.setAttribute('data-tumpuk-kosong', '');
                }
            });
        }

        tabel.setAttribute('data-tumpuk', '');
    }

    function sapu() {
        if (! SEMPIT.matches) return;
        document.querySelectorAll('table').forEach(siapkan);
    }

    document.addEventListener('DOMContentLoaded', sapu);
    SEMPIT.addEventListener('change', sapu);
})();

/**
 * urutTabel — mengatur URUTAN TAMPIL baris master dengan menyeret barisnya
 * (lihat komponen <x-urut-tabel>, <x-urut-kepala>, <x-urut-sel>).
 *
 * Dipakai master ber-kolom `urutan`: jenjang, tipe biaya, sumber informasi,
 * jalur pendaftaran. Susunan baru langsung dikirim ke server (`fetch`) tanpa
 * memuat ulang halaman, lalu server merapikan nomornya menjadi 1..n.
 *
 * DUA cara memindahkan, sengaja:
 *   • seret pegangan ⠿ — cepat di desktop;
 *   • tombol ▲▼ — satu-satunya yang jalan di layar sentuh, karena drag & drop
 *     bawaan HTML5 tidak mengenal sentuhan sama sekali.
 *
 * DIKUNCI SELAMA FILTER AKTIF: baris yang tersembunyi tak ikut terkirim, jadi
 * menyimpan susunan "yang terlihat saja" akan melemparkan baris tersembunyi ke
 * bawah tanpa disadari siapa pun.
 */
document.addEventListener('alpine:init', () => {
    Alpine.data('urutTabel', (alamat) => ({
        seret: null,      // <tr> yang sedang dipindahkan
        terkunci: false,  // ada baris tersembunyi filter
        status: '',       // '' | 'menyimpan' | 'tersimpan' | 'gagal'
        pesan: '',

        init() {
            // rowFilter (komponen induk) menyembunyikan baris saat init; tunggu
            // giliran berikutnya supaya keadaannya sudah final saat diperiksa.
            this.$nextTick(() => this.periksa());
        },

        baris() {
            return [...this.$root.querySelectorAll('tbody tr[data-row]')];
        },

        periksa() {
            this.terkunci = this.baris().some((tr) => tr.style.display === 'none');
            if (!this.terkunci && this.status === 'gagal' && this.pesan.startsWith('Kosongkan')) {
                this.status = '';
                this.pesan = '';
            }
        },

        tolakBilaTerkunci() {
            this.periksa();
            if (this.terkunci) {
                this.status = 'gagal';
                this.pesan = 'Kosongkan filter dulu — baris yang tersembunyi ikut menentukan urutan.';
            }

            return this.terkunci;
        },

        mulai(ev) {
            const pegangan = ev.target.closest?.('[data-seret]');
            if (!pegangan) return;
            if (this.tolakBilaTerkunci()) { ev.preventDefault(); return; }

            this.seret = pegangan.closest('tr');
            ev.dataTransfer.effectAllowed = 'move';
            // Firefox tak memulai drag sama sekali tanpa data yang di-set.
            ev.dataTransfer.setData('text/plain', this.seret.dataset.kode || '');
            ev.dataTransfer.setDragImage(this.seret, 20, 12);
            this.seret.classList.add('opacity-40');
        },

        lewati(ev) {
            if (!this.seret) return;
            const atas = ev.target.closest?.('tr[data-row]');
            if (!atas || atas === this.seret) return;

            // Separuh atas baris = jatuhkan sebelum, separuh bawah = sesudah.
            const kotak = atas.getBoundingClientRect();
            const sesudah = (ev.clientY - kotak.top) / kotak.height > 0.5;
            atas.parentNode.insertBefore(this.seret, sesudah ? atas.nextSibling : atas);
        },

        selesai() {
            if (!this.seret) return;
            this.seret.classList.remove('opacity-40');
            this.seret = null;
            this.simpan();
        },

        geser(el, arah) {
            if (this.tolakBilaTerkunci()) return;
            const tr = el.closest('tr');
            const semua = this.baris();
            const i = semua.indexOf(tr) + arah;
            if (i < 0 || i >= semua.length) return; // sudah di ujung

            const lawan = semua[i];
            tr.parentNode.insertBefore(arah < 0 ? tr : lawan, arah < 0 ? lawan : tr);
            this.simpan();
        },

        async simpan() {
            const kode = this.baris().map((tr) => tr.dataset.kode);
            this.status = 'menyimpan';
            this.pesan = 'Menyimpan urutan…';
            try {
                const r = await fetch(alamat, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                    },
                    body: JSON.stringify({ kode }),
                });
                const data = await r.json().catch(() => ({}));
                if (!r.ok) throw new Error(data.message || 'Urutan gagal disimpan.');

                this.status = 'tersimpan';
                this.pesan = data.pesan || 'Urutan tersimpan.';
                setTimeout(() => {
                    if (this.status === 'tersimpan') { this.status = ''; this.pesan = ''; }
                }, 2500);
            } catch (e) {
                // Layar TIDAK dikembalikan ke susunan lama: yang terlihat sekarang
                // bukan lagi yang tersimpan, dan itu harus dikatakan terang-terangan.
                this.status = 'gagal';
                this.pesan = e.message + ' Muat ulang halaman untuk melihat urutan yang tersimpan.';
            }
        },
    }));
});

/**
 * unduhKolom — panel "Kolom" pada setiap tombol unduh (lihat komponen <x-unduh>).
 *
 * Daftar kolomnya TIDAK ditulis di layar: ia diminta ke alamat unduhan yang sama
 * dengan `?kolom=daftar`, yang dijawab Exporter dengan nama kolom apa adanya.
 * Jadi kolom yang muncul di panel selalu kolom yang benar-benar akan terbit,
 * termasuk kolom yang baru ditambahkan hari itu.
 *
 * Dua bentuk pemakaian:
 *   • tautan  — komponen merakit href CSV/Excel/PDF berikut `kolom[]`;
 *   • form    — komponen hanya menaruh centang `name="kolom[]"` di dalam form
 *               yang sudah punya tombol formatnya sendiri (halaman Export Data).
 *
 * `alamatFn` sengaja berupa FUNGSI, bukan string: di dashboard alamatnya dirakit
 * dari state Alpine di sekitarnya (panel & mode yang sedang dipilih) dan baru
 * bernilai benar saat ditekan.
 */
document.addEventListener('alpine:init', () => {
    Alpine.data('unduhKolom', (alamatFn, opts = {}) => ({
        terbuka: false,
        // Mulai dari "Data Lengkap": ini perilaku sebelum panel ini ada, jadi
        // yang tak menyentuh panelnya mendapat berkas yang sama seperti dulu.
        lengkap: true,
        kolom: [], // [{ nama, pilih }]
        status: '', // '' | 'memuat' | 'kosong' | 'gagal'

        get dipilih() { return this.kolom.filter((k) => k.pilih).map((k) => k.nama); },
        get formMode() { return !!opts.form; },

        /** Form: alamat + isian form saat ini (tanpa kolom[] & format). */
        alamatDasar() {
            const form = this.formMode ? this.$root.closest('form') : null;
            if (!form) return alamatFn();
            const q = new URLSearchParams();
            new FormData(form).forEach((v, k) => {
                if (k !== 'kolom[]' && k !== 'format' && v !== '') q.append(k, v);
            });
            return form.getAttribute('action') + (q.toString() ? '?' + q : '');
        },

        tautan(format) {
            const u = new URL(this.alamatDasar(), window.location.origin);
            u.searchParams.set('format', format);
            if (!this.lengkap) {
                this.dipilih.forEach((n) => u.searchParams.append('kolom[]', n));
            }
            return u.pathname + u.search;
        },

        async buka() {
            this.terbuka = !this.terbuka;
            if (this.terbuka && !this.kolom.length && this.status !== 'memuat') await this.muat();
        },

        async muat() {
            this.status = 'memuat';
            try {
                const u = new URL(this.alamatDasar(), window.location.origin);
                u.searchParams.set('kolom', 'daftar');
                const r = await fetch(u, { headers: { Accept: 'application/json' } });
                if (!r.ok) throw new Error(r.status);
                const data = await r.json();
                // Semua tercentang di awal supaya mematikan "Data Lengkap" tidak
                // membuat panel berisi nol kolom — orang lalu menekan Unduh dan
                // mengira fasilitasnya rusak.
                this.kolom = (data.kolom || []).map((nama) => ({ nama, pilih: true }));
                // Kolom diturunkan dari baris yang benar-benar akan terbit, jadi
                // daftar tanpa data memang tak punya kolom — dan berkasnya pun
                // akan kosong. Dibedakan dari kegagalan supaya orang tak mengira
                // panelnya rusak padahal memang belum ada yang bisa diunduh.
                this.status = this.kolom.length ? '' : 'kosong';
            } catch (e) {
                this.status = 'gagal';
            }
        },

        semua(pilih) { this.kolom.forEach((k) => { k.pilih = pilih; }); },
    }));
});

/**
 * berkasPreview — pratinjau berkas santri di dalam app (port BerkasSantriModal +
 * PdfViewer.tsx). PDF dirender via PDF.js (pdf-preview.js, dynamic import agar
 * pdfjs-dist tidak masuk bundel utama); gambar via <img>; jenis lain → tautan
 * "Buka di tab baru".
 */
document.addEventListener('alpine:init', () => {
    Alpine.data('berkasPreview', () => ({
        open: false,
        dok: null, // { id, nama, mime, url }
        status: '', // '' | 'memuat' | 'siap' | 'gagal'
        pesan: '',

        get isPdf() { return this.dok?.mime === 'application/pdf'; },
        get isGambar() { return (this.dok?.mime || '').startsWith('image/'); },

        buka(dok) {
            this.dok = dok;
            this.open = true;
            this.status = '';
            this.pesan = '';
            document.body.style.overflow = 'hidden';
            if (this.isPdf) {
                this.$nextTick(() => this.muatPdf());
            }
        },

        tutup() {
            this.open = false;
            this.dok = null;
            document.body.style.overflow = '';
            if (this.$refs.pdfbox) this.$refs.pdfbox.replaceChildren();
        },

        async muatPdf() {
            const box = this.$refs.pdfbox;
            if (!box) return;
            const { renderPdfInto } = await import('./pdf-preview.js');
            await renderPdfInto(box, this.dok.url, (s, m) => {
                this.status = s;
                if (m) this.pesan = m;
            });
        },
    }));
});

/**
 * searchSelect — dropdown yang bisa dicari (ketik untuk memfilter), pengganti
 * <select> polos. Dipakai komponen Blade <x-search-select>. Menulis nilai ke
 * <input type="hidden"> agar tetap terkirim di form biasa.
 */
window.searchSelect = function ({ options = [], value = '' } = {}) {
    return {
        open: false,
        q: '',
        value: value ?? '',
        options: options || [],
        gaya: '', // style panel (position:fixed) — hindari ter-clip overflow container
        filtered() {
            const s = this.q.trim().toLowerCase();
            return s ? this.options.filter((o) => String(o.l).toLowerCase().includes(s)) : this.options;
        },
        label() {
            const o = this.options.find((x) => String(x.v) === String(this.value));
            return o ? o.l : '';
        },
        pick(v) {
            this.value = String(v);
            this.open = false;
            this.q = '';
            // Kabari formulir induk (mis. vendor: Termin → isian hari muncul seketika). 30 Nov 2026.
            this.$dispatch('pilih', this.value);
        },
        posisikan() {
            const r = this.$refs.btn.getBoundingClientRect();
            // Lebar minimal 224px agar daftar panjang tetap terbaca — TETAPI di
            // layar 375px sebuah tombol sempit di sisi kanan akan mendorong
            // panelnya keluar layar. Karena itu lebarnya dibatasi lebar layar,
            // dan posisi kirinya digeser masuk kembali bila tepi kanannya lewat.
            const tepi = 8;
            const lebar = Math.min(Math.max(r.width, 224), window.innerWidth - tepi * 2);
            const kiri = Math.max(tepi, Math.min(r.left, window.innerWidth - lebar - tepi));
            // Buka ke atas bila ruang bawah sempit.
            const ruangBawah = window.innerHeight - r.bottom;
            const top = ruangBawah < 240 && r.top > ruangBawah ? '' : `${r.bottom + 2}px`;
            const bottom = top === '' ? `${window.innerHeight - r.top + 2}px` : '';
            this.gaya = `left:${kiri}px; width:${lebar}px;` + (top ? `top:${top};` : `bottom:${bottom};`);
        },
        buka() {
            this.open = !this.open;
            if (this.open) this.$nextTick(() => { this.posisikan(); this.$refs.q && this.$refs.q.focus(); });
        },
        init() {
            const f = () => { if (this.open) this.posisikan(); };
            window.addEventListener('scroll', f, true);
            window.addEventListener('resize', f);
        },
    };
};

/**
 * inputRupiah — isian nominal berpemisah ribuan. Dipakai komponen <x-input-rupiah>.
 *
 * `<input type="number">` TIDAK BISA menampilkan pemisah ribuan: peramban menolak
 * nilai yang bukan angka murni, jadi "8.000.000" langsung dianggap kosong. Karena
 * itu yang dilihat petugas adalah isian TEKS bertopeng, sementara yang terkirim ke
 * server adalah <input type="hidden"> berisi angka mentah — pola yang sama dengan
 * searchSelect di atas, dan alasan yang sama: form biasa harus tetap jalan.
 *
 * Rupiah utuh saja, tanpa sen. Nominal pesantren tak pernah berpecahan, dan ".00"
 * yang terbawa dari basis data (Money selalu 2 desimal) justru bikin petugas ragu.
 *
 * Posisi kursor dipulihkan lewat HITUNGAN DIGIT sebelum kursor, bukan indeks
 * karakter: setelah diformat ulang, jumlah titik di kiri kursor bisa bertambah
 * atau berkurang, dan memakai indeks karakter membuat kursor melompat tiap kali
 * ribuan baru terbentuk.
 */

/** Nilai dari PHP: "8000000.00" (Money) atau "8000000" (old() setelah gagal validasi). */
function rpDariServer(v) {
    const t = String(v ?? '').trim();
    if (t === '') return '';
    const n = Number(t);

    return Number.isFinite(n) ? String(Math.trunc(Math.abs(n))) : t.replace(/\D/g, '');
}

/**
 * Yang diketik/ditempel petugas, dalam format Indonesia: titik = pemisah ribuan
 * (semua digitnya dipertahankan), koma = pemisah desimal (sennya DIBUANG). Tanpa
 * aturan koma itu, menempel "8000000,00" dari layar lain akan terbaca
 * 800.000.000 — seratus kali lipat, tanpa peringatan apa pun.
 */
function rpDariKetikan(v) {
    return String(v).split(',')[0].replace(/\D/g, '').replace(/^0+(?=\d)/, '');
}

/** Indeks karakter tepat setelah digit ke-n pada teks yang sudah diformat. */
function rpPosisiDigitKe(teks, n) {
    if (n <= 0) return 0;
    let hitung = 0;
    for (let i = 0; i < teks.length; i++) {
        if (teks[i] >= '0' && teks[i] <= '9' && ++hitung === n) return i + 1;
    }

    return teks.length;
}

/** Angka mentah → tampilan berpemisah ribuan. Dipakai juga dari ekspresi Alpine. */
window.fmtRupiah = function (v) {
    const digit = rpDariServer(v);

    return digit === '' ? '' : digit.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
};

/**
 * Penangan `@input` untuk isian rupiah yang nilainya dipegang Alpine (baris
 * berulang cash in/out, jurnal, invoice, termin angsuran — yang totalnya
 * dihitung hidup). Elemennya diformat di tempat, dan yang DIKEMBALIKAN adalah
 * angka mentah supaya penjumlahannya tetap berupa angka:
 *
 *   <input type="text" inputmode="numeric" :value="fmtRupiah(row.nominal)"
 *          @input="row.nominal = ketikRupiah($event)">
 *
 * Pola dua bagian ini dipakai — bukan <x-input-rupiah> — karena baris berulang
 * butuh `:name` dinamis dan nilainya harus mengalir ke state Alpine induknya,
 * dua hal yang tak bisa diberikan komponen ber-hidden-input.
 */
window.ketikRupiah = function (ev) {
    const el = ev.target;
    const digitKiri = rpDariKetikan(el.value.slice(0, el.selectionStart)).length;
    const mentah = rpDariKetikan(el.value);

    el.value = window.fmtRupiah(mentah);
    const pos = rpPosisiDigitKe(el.value, digitKiri);
    el.setSelectionRange(pos, pos);

    return mentah;
};

/**
 * susunBayar — memilih siapa saja dan berapa di satu gelombang bayar gaji (hrd/pembayaran-gaji/_pilih).
 * Cara B memakai angka yang sama dalam PERSEN: bersih = 100, sisa = persen yang belum dipilih.
 * `data` = { idSlip: { bersih, sisa, rekening } } untuk yang masih bersisa. Bawaannya seluruh sisa; yang dikirim satu
 * isian JSON { idSlip: rupiah }. Batasnya diperiksa ulang di server (BayarGaji::pilih).
 */
window.susunBayar = function (data) {
    return {
        pilih: {},
        nominal: Object.fromEntries(Object.entries(data).map(([id, o]) => [id, String(o.sisa)])),
        persen: 50,
        isian: 'sisa',   // yang terakhir dipakai mengisi: 'sisa' | 'persen' | 'ketik'; total tampil di baris itu
        metode: 'transfer',

        terpilih() {
            return Object.keys(data).filter((id) => this.pilih[id]);
        },
        salah(id) {
            const n = Number(this.nominal[id] || 0);

            return !! this.pilih[id] && (n < 1 || n > data[id].sisa);
        },
        total() {
            return this.terpilih().reduce((t, id) => t + Number(this.nominal[id] || 0), 0);
        },
        /** Sisa gaji yang dicentang dalam persen dari gaji bersihnya; `sesudah` = setelah gelombang ini. */
        sisaPersen(sesudah) {
            const t = this.terpilih();
            const bersih = t.reduce((n, id) => n + data[id].bersih, 0);
            const sisa = t.reduce((n, id) => n + (sesudah ? Math.max(0, data[id].sisa - Number(this.nominal[id] || 0)) : data[id].sisa), 0);
            const p = bersih ? (sisa / bersih) * 100 : 0;

            // Sisa beberapa rupiah jangan terbaca 0% seolah sudah lunas.
            return p > 0 && p < 0.1 ? 'kurang dari 0,1%' : p.toLocaleString('id-ID', { maximumFractionDigits: 1 }) + '%';
        },
        tanpaRekening() {
            return this.terpilih().filter((id) => ! data[id].rekening).length;
        },
        /** Centang semua yang TAMPAK saja, supaya bisa disaring dulu (mis. per bagian). */
        pilihTampak(ya) {
            this.$root.querySelectorAll('tr[data-slip]').forEach((tr) => {
                if (data[tr.dataset.slip] && tr.style.display !== 'none') this.pilih[tr.dataset.slip] = ya;
            });
        },
        /** Persen dihitung dari gaji bersih dan dibatasi sisanya; null = seluruh sisa. */
        isiPersen(p) {
            this.isian = p === null ? 'sisa' : 'persen';
            this.terpilih().forEach((id) => {
                const o = data[id];
                this.nominal[id] = String(p === null ? o.sisa : Math.min(o.sisa, Math.round((o.bersih * Number(p || 0)) / 100)));
            });
        },
        kiriman() {
            return JSON.stringify(Object.fromEntries(this.terpilih().map((id) => [id, this.nominal[id]])));
        },
        bolehKirim() {
            const t = this.terpilih();

            return t.length > 0 && ! t.some((id) => this.salah(id)) && ! (this.metode === 'transfer' && this.tanpaRekening());
        },
    };
};

window.inputRupiah = function ({ value = '' } = {}) {
    return {
        mentah: '',

        init() {
            this.mentah = rpDariServer(value);
            this.$refs.tampil.value = window.fmtRupiah(this.mentah);
        },

        ketik() {
            this.mentah = window.ketikRupiah({ target: this.$refs.tampil });
        },
    };
};

/**
 * pushLangganan — tombol "Nyalakan notifikasi di perangkat ini" pada /profil.
 *
 * ══ KENAPA BERTELE-TELE MENJELASKAN KEGAGALAN ══
 * Push notification punya banyak sekali cara gagal yang TIDAK terlihat sebagai
 * galat: peramban lama, iPhone yang belum ditambahkan ke Layar Utama, izin yang
 * pernah ditolak. Tanpa penjelasan, staf akan menekan tombolnya, tak terjadi
 * apa-apa, lalu menyimpulkan aplikasinya rusak — dan tak pernah mencoba lagi.
 *
 * ══ IZIN HANYA BOLEH DIMINTA DARI KETUKAN ══
 * Peramban menolak permintaan izin yang datang sendiri saat halaman dimuat, dan
 * di sebagian peramban penolakan semacam itu dihitung sebagai "ditolak pengguna"
 * — sekali terjadi, tombolnya tak akan pernah berhasil lagi.
 */
/**
 * Pendaftaran pekerja layanan tempat langganan push dibuat.
 *
 * Tanpa `lingkup` (ERP staf): pendaftaran yang menguasai halaman ini ("/").
 * Dengan `lingkup` (portal wali, "/wali/" — 12 Nov 2026): pendaftaran BERLINGKUP ITU, dibuat bila belum ada.
 * Chrome Android menyerahkan notifikasi ke aplikasi terpasang (WebAPK) hanya bila lingkup pekerja layanannya
 * berada di dalam scope manifest aplikasi itu. Manifest wali ber-scope /wali/, jadi langganan yang dibuat dari
 * pekerja berlingkup "/" tampil atas nama Chrome dan ikon "SANAD Wali" tak pernah mendapat angka.
 */
async function pendaftaranPush(lingkup = '') {
    if (! lingkup) {
        return navigator.serviceWorker.ready;
    }

    let reg = await navigator.serviceWorker.getRegistration(lingkup);
    // getRegistration mengembalikan pendaftaran yang MENGUASAI alamat itu — bisa jadi yang berlingkup "/".
    if (! reg || new URL(reg.scope).pathname !== lingkup) {
        reg = await navigator.serviceWorker.register('/sw.js?sw=5', { scope: lingkup });
    }
    if (reg.active) {
        return reg;
    }
    const pekerja = reg.installing || reg.waiting;
    await new Promise((selesai) => {
        if (! pekerja) {
            return selesai();
        }
        pekerja.addEventListener('statechange', () => pekerja.state === 'activated' && selesai());
    });

    return reg;
}

/**
 * Langganan wali LAMA (dibuat dari pekerja berlingkup "/" sebelum 12 Nov 2026) dilepas dari SERVER, sekali per
 * perangkat, supaya kabar tak terkirim dua kali (atas nama Chrome DAN atas nama aplikasi) setelah wali menyalakan
 * ulang. Langganan di peramban sengaja TIDAK dibatalkan: di dev.erp staf & portal berbagi alamat, dan langganan
 * yang sama bisa jadi milik akun staf di peramban itu. Server hanya menghapus baris milik wali yang sedang masuk.
 */
async function pindahkanPushLama(lingkup) {
    const url = document.querySelector('meta[name="push-pindah"]')?.content;
    if (! url) {
        return;
    }
    const akar = await navigator.serviceWorker.getRegistration('/');
    if (! akar || new URL(akar.scope).pathname === lingkup) {
        return;
    }
    const lama = await akar.pushManager.getSubscription();
    if (! lama) {
        return;
    }
    try {
        if (localStorage.getItem('push-wali-dipindah') === lama.endpoint) {
            return;
        }
    } catch (e) { /* penyimpanan diblokir: kirim saja, server memaafkan pengulangan */ }

    const r = await fetch(url, {
        method: 'DELETE',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
        body: JSON.stringify({ endpoint: lama.endpoint }),
    });
    if (r.ok) {
        try { localStorage.setItem('push-wali-dipindah', lama.endpoint); } catch (e) { /* abaikan */ }
    }
}

/**
 * Ajakan di beranda portal: izin notifikasi sudah pernah diberikan di perangkat ini, tetapi belum ada langganan
 * di pekerja berlingkup /wali/ — wali yang menyalakan notifikasi sebelum 12 Nov 2026 perlu menyalakannya ulang.
 * Tak muncul bila wali sendiri yang mematikannya, atau ia menekan "Nanti".
 */
window.ajakanPushUlang = function ({ lingkup = '/wali/' } = {}) {
    return {
        tampil: false,

        async init() {
            if (! ('serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window)) return;
            if (Notification.permission !== 'granted') return;
            try {
                if (localStorage.getItem('push-wali-mati') || localStorage.getItem('push-wali-nanti')) return;
            } catch (e) { /* abaikan */ }
            const reg = await pendaftaranPush(lingkup).catch(() => null);
            this.tampil = !! reg && ! (await reg.pushManager.getSubscription());
        },

        nanti() {
            this.tampil = false;
            try { localStorage.setItem('push-wali-nanti', '1'); } catch (e) { /* abaikan */ }
        },
    };
};

window.pushLangganan = function ({ kunciPublik = '', url = '', lingkup = '' } = {}) {
    return {
        didukung: false,
        aktif: false,
        sibuk: false,
        pesan: '',
        halangan: '',

        async init() {
            this.didukung = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;

            if (! this.didukung) {
                // Ciri iOS: satu-satunya kasus lazim yang bisa DIPERBAIKI sendiri
                // oleh pengguna, jadi ia pantas mendapat kalimatnya sendiri.
                const iOS = /iPad|iPhone|iPod/.test(navigator.userAgent);
                const terpasang = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone;

                this.halangan = iOS && ! terpasang
                    ? 'Di iPhone/iPad, notifikasi hanya bisa dinyalakan setelah aplikasi ini ditambahkan ke Layar Utama. Buka menu Bagikan → Tambahkan ke Layar Utama, lalu buka aplikasinya dari sana.'
                    : 'Peramban di perangkat ini belum mendukung notifikasi. Coba lewat Chrome di Android, atau iPhone dengan iOS 16.4 ke atas.';

                return;
            }

            if (! kunciPublik) {
                this.halangan = 'Push notification belum disiapkan di server ini.';
                this.didukung = false;

                return;
            }

            if (Notification.permission === 'denied') {
                this.halangan = 'Izin notifikasi pernah ditolak di perangkat ini. Pulihkan lewat pengaturan situs di peramban — dari dalam aplikasi tak bisa.';
            }

            const reg = await pendaftaranPush(lingkup).catch(() => null);
            this.aktif = !! (reg && await reg.pushManager.getSubscription());
        },

        async nyalakan() {
            this.sibuk = true;
            this.pesan = '';
            // Dicatat tiap langkah supaya pesan galatnya bisa menyebut DI MANA ia
            // berhenti. Tanpa ini yang sampai ke layar cuma "gagal", dan satu-
            // satunya cara mengetahui sebabnya adalah menyambungkan ponsel ke
            // komputer — yang tak akan pernah dilakukan staf mana pun.
            let langkah = 'meminta izin';

            try {
                const izin = await Notification.requestPermission();
                if (izin !== 'granted') {
                    this.halangan = 'Izinnya belum diberikan, jadi notifikasi tak bisa dikirim ke perangkat ini.';

                    return;
                }

                langkah = 'menunggu pekerja layanan siap';
                const reg = await pendaftaranPush(lingkup);

                langkah = 'mendaftar ke layanan push';
                const langganan = await reg.pushManager.subscribe({
                    userVisibleOnly: true,
                    applicationServerKey: this.keBiner(kunciPublik),
                });

                langkah = 'menyimpan langganan ke server';
                const r = await fetch(url, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': this.token() },
                    body: JSON.stringify(langganan.toJSON()),
                });
                const j = await r.json().catch(() => ({}));

                if (! r.ok || ! j.ok) {
                    // Langganan di peramban DIBATALKAN lagi kalau server menolak.
                    // Kalau dibiarkan, perangkat ini akan menerima push yang tak
                    // pernah bisa dikirim server — dan pengguna melihat tombol
                    // "aktif" untuk sesuatu yang tak pernah bekerja.
                    await langganan.unsubscribe().catch(() => {});
                    this.pesan = j.pesan || 'Server menolak langganan ini.';

                    return;
                }

                this.aktif = true;
                this.halangan = '';
                if (lingkup) {
                    try { localStorage.removeItem('push-wali-mati'); } catch (e) { /* abaikan */ }
                }
                this.pesan = 'Notifikasi dinyalakan untuk perangkat ini (' + (j.perangkat || 'perangkat ini') + ').';
            } catch (e) {
                // Nama DAN kalimat galatnya ikut ditampilkan. Keduanya berbeda
                // guna: `AbortError` menunjuk layanan push yang tak terjangkau
                // (lazim di Android tanpa layanan Google), sedangkan kalimatnya
                // sering menyebut hal yang lebih tepat lagi.
                const nama = e && e.name ? e.name : 'Galat';
                const isi = e && e.message ? e.message : 'tanpa keterangan';
                this.pesan = `Gagal saat ${langkah} — ${nama}: ${isi}`;
                console.error('pushLangganan gagal saat', langkah, e);
            } finally {
                this.sibuk = false;
            }
        },

        async matikan() {
            this.sibuk = true;
            this.pesan = '';

            try {
                const reg = await pendaftaranPush(lingkup);
                const langganan = await reg.pushManager.getSubscription();

                if (langganan) {
                    await fetch(url, {
                        method: 'DELETE',
                        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': this.token() },
                        body: JSON.stringify({ endpoint: langganan.endpoint }),
                    }).catch(() => {});
                    await langganan.unsubscribe().catch(() => {});
                }

                this.aktif = false;
                this.pesan = 'Notifikasi dimatikan untuk perangkat ini.';
                if (lingkup) {
                    try { localStorage.setItem('push-wali-mati', '1'); } catch (e) { /* abaikan */ }
                }
            } finally {
                this.sibuk = false;
            }
        },

        token() {
            return document.querySelector('meta[name="csrf-token"]')?.content || '';
        },

        /** Kunci VAPID dikirim server sebagai base64url; PushManager menuntut Uint8Array. */
        keBiner(base64url) {
            const pad = '='.repeat((4 - (base64url.length % 4)) % 4);
            const mentah = atob((base64url + pad).replace(/-/g, '+').replace(/_/g, '/'));

            return Uint8Array.from([...mentah].map((c) => c.charCodeAt(0)));
        },
    };
};
// SETELAH semua pembantu `window.*` di atas terdefinisi, bukan sebelumnya:
// Alpine.start() langsung menyisir DOM, dan ekspresi `x-data="inputRupiah(…)"`
// yang pembantunya belum ada hanya menghasilkan peringatan di konsol —
// isiannya diam-diam jadi tak berfungsi.
//
// `pushLangganan` sempat ditaruh di bawah sini dan gejalanya persis seperti yang
// diperingatkan: kartunya tampil, tetapi tombol maupun pesan halangannya tak
// pernah muncul — seluruh `x-if` di dalamnya tak sempat dievaluasi.
Alpine.start();

/**
 * TANDA "SEDANG DIPROSES" — bilah kemajuan & tombol yang mengunci diri.
 *
 * Aplikasi ini memuat HALAMAN PENUH setiap kali orang membuka modul, menyimpan
 * isian, atau berpindah halaman daftar. Di antara klik dan halaman berikutnya
 * selalu ada jeda diam, dan pada koneksi pesantren jeda itu bisa beberapa detik.
 * Tanpa tanda apa pun layar tampak tidak bereaksi — lalu yang terjadi bukan
 * orang menunggu, melainkan orang menekan tombolnya sekali lagi. Pada aplikasi
 * yang memegang uang, tekanan kedua itu berarti dua pembayaran.
 *
 * Dipasang SEKALI di sini, bukan di 142 layar satu per satu: tak ada satu pun
 * halaman yang perlu diubah, dan layar yang dibuat kelak ikut tertangani.
 *
 * Tiga hal yang mudah salah dan sengaja ditangani:
 *
 *  • TOMBOL TIDAK DI-`disabled`. Tombol submit yang dimatikan pada saat submit
 *    membuat `name`/`value`-nya TIDAK ikut terkirim — dan form bertombol jamak
 *    ("Simpan" vs "Simpan & Terbitkan") jadi salah aksi tanpa satu pun galat.
 *    Penguncian dilakukan lewat penanda di form + pointer-events, bukan disabled.
 *
 *  • KEMBALI (Back) memulihkan halaman dari bfcache APA ADANYA — termasuk tombol
 *    yang masih bertanda sibuk. Tanpa pembersihan di `pageshow`, orang yang
 *    menekan Back mendapati formnya mati selamanya sampai halaman dimuat ulang.
 *
 *  • UNDUHAN tidak pernah mengganti halaman, jadi bilahnya takkan pernah
 *    diselesaikan oleh apa pun. Karena itu ada batas waktu yang menyelesaikannya
 *    sendiri; bilah yang menggantung selamanya lebih buruk daripada tak ada.
 */
(function () {
    const JEDA_TAMPIL = 150;   // ms — halaman cepat tak perlu berkedip
    const BATAS_WAKTU = 15000; // ms — jaring pengaman untuk unduhan & tab baru

    /**
     * Ambang TIRAI SELAYAR PENUH — sengaja lebih lambat daripada bilahnya.
     *
     * Tiga tingkat, bukan satu: di bawah 150 ms tak ada tanda apa pun (halaman
     * memang sudah datang); di atas itu bilah tipis di puncak layar; dan hanya
     * bila benar-benar lama, tirai yang menutupi layar.
     *
     * Menutupi seluruh layar untuk proses yang selesai dalam sekejap bukan
     * membuat aplikasi terasa responsif melainkan gugup — layar berkedip gelap
     * di tiap klik, dan yang dikerjakan orang justru jadi sulit diikuti.
     */
    const JEDA_TIRAI = 400;

    /**
     * Batas waktu KUNCI FORM — sengaja jauh lebih panjang daripada batas bilah.
     *
     * Pengiriman yang tak jadi mengganti halaman (orang menekan Esc di tengah
     * jalan, atau jaringan putus sebelum jawaban datang) meninggalkan formnya
     * terkunci, dan tanpa pelepas ini satu-satunya jalan keluar adalah memuat
     * ulang halaman — beserta seluruh isian yang sudah diketik.
     *
     * Satu menit, bukan lima belas detik seperti bilahnya: melepas kunci selagi
     * pengirimannya MASIH berjalan mengembalikan persis bahaya yang hendak
     * dicegah, yaitu tekanan kedua yang menerbitkan dokumen kedua. Menunggu
     * terlalu lama itu menjengkelkan; melepas terlalu cepat itu menagih dua kali.
     */
    const BATAS_KUNCI = 60000;

    let bilah = null;
    let tirai = null;
    let timerTampil = null;
    let timerRayap = null;
    let timerBatas = null;
    let timerTirai = null;
    let lebar = 0;

    function buatBilah() {
        if (bilah) return bilah;
        bilah = document.createElement('div');
        bilah.className = 'bilah-muat';
        bilah.setAttribute('role', 'progressbar');
        bilah.setAttribute('aria-label', 'Memuat halaman');
        document.body.appendChild(bilah);

        return bilah;
    }

    function setLebar(persen) {
        lebar = persen;
        if (bilah) bilah.style.width = persen + '%';
    }

    /**
     * Tirai selayar penuh untuk proses yang benar-benar lama.
     *
     * `role="status"` + `aria-live`: pembaca layar mengumumkan "Sedang memproses"
     * begitu ia muncul. Tanpa itu, yang terjadi bagi penggunanya hanyalah semua
     * tombol tiba-tiba berhenti menanggapi tanpa sebab yang bisa didengar.
     */
    function pasangTirai() {
        if (tirai) return;
        tirai = document.createElement('div');
        tirai.className = 'tirai-muat';
        tirai.setAttribute('role', 'status');
        tirai.setAttribute('aria-live', 'polite');
        tirai.innerHTML = '<div class="cincin-muat"><i></i><i></i><span>Memuat</span></div>';
        document.body.appendChild(tirai);
        // Dipaksa reflow dulu supaya transisi opacity benar-benar berjalan;
        // atribut yang dipasang di frame yang sama dengan penyisipan tak
        // menghasilkan transisi apa pun, hanya kemunculan mendadak.
        void tirai.offsetWidth;
        tirai.setAttribute('data-tampil', '');
    }

    function lepasTirai() {
        if (! tirai) return;
        const t = tirai;
        tirai = null;
        t.removeAttribute('data-tampil');
        setTimeout(() => t.remove(), 200);
    }

    /**
     * Merayap ke 90% lalu berhenti menunggu. Tak pernah sampai 100% sendiri:
     * bilah yang penuh padahal halamannya belum datang adalah kebohongan kecil
     * yang justru membuat orang mengira aplikasinya macet.
     */
    function mulaiBilah() {
        if (timerTampil || timerRayap) return; // sudah berjalan

        timerTampil = setTimeout(() => {
            timerTampil = null;
            buatBilah();
            bilah.removeAttribute('data-selesai');
            setLebar(8);
            timerRayap = setInterval(() => setLebar(lebar + (90 - lebar) * 0.12), 250);
        }, JEDA_TAMPIL);

        timerTirai = setTimeout(pasangTirai, JEDA_TIRAI);
        timerBatas = setTimeout(selesaikanBilah, BATAS_WAKTU);
    }

    function selesaikanBilah() {
        clearTimeout(timerTampil);
        clearInterval(timerRayap);
        clearTimeout(timerBatas);
        clearTimeout(timerTirai);
        timerTampil = timerRayap = timerBatas = timerTirai = null;
        lepasTirai();

        if (! bilah) return;
        setLebar(100);
        bilah.setAttribute('data-selesai', '');
        setTimeout(() => {
            if (bilah && bilah.hasAttribute('data-selesai')) {
                bilah.remove();
                bilah = null;
                lebar = 0;
            }
        }, 350);
    }

    /**
     * Tandai form & tombolnya sedang bekerja. Dipanggil juga dari interseptor
     * konfirmasi di bawah: `form.submit()` programatik TIDAK memicu event
     * submit, jadi pendengar biasa takkan pernah tahu form itu terkirim.
     */
    window.mulaiProses = function (form, submitter) {
        if (! form || form.dataset.sibuk) return;
        form.dataset.sibuk = '1';

        const tombol = submitter
            || form.querySelector('button[type="submit"], button:not([type]), input[type="submit"]');
        if (tombol) {
            tombol.classList.add('tombol-sibuk');
            tombol.setAttribute('aria-busy', 'true');
        }

        setTimeout(() => lepasKunci(form), BATAS_KUNCI);
        // Form bertarget tab baru tidak mengganti halaman ini — bilahnya akan
        // menggantung sampai batas waktu, jadi lebih baik tak dinyalakan.
        if (! form.target || form.target === '_self') mulaiBilah();
    };

    /** Lepas kunci satu form beserta tanda pada tombolnya. */
    function lepasKunci(form) {
        if (! form || ! form.dataset.sibuk) return;
        delete form.dataset.sibuk;
        form.querySelectorAll('.tombol-sibuk').forEach((t) => {
            t.classList.remove('tombol-sibuk');
            t.removeAttribute('aria-busy');
        });
    }

    /** Kebalikannya, untuk seisi halaman — saat dipulihkan dari bfcache. */
    function bersihkan() {
        document.querySelectorAll('form[data-sibuk]').forEach(lepasKunci);
        document.querySelectorAll('.tombol-sibuk').forEach((t) => {
            t.classList.remove('tombol-sibuk');
            t.removeAttribute('aria-busy');
        });
        selesaikanBilah();
    }

    // ── Perpindahan halaman lewat tautan ────────────────────────────────────
    document.addEventListener('click', (e) => {
        if (e.defaultPrevented || e.button !== 0) return;
        if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return; // buka di tab baru

        const a = e.target.closest?.('a[href]');
        if (! a || a.hasAttribute('download') || a.dataset.tanpaMuat !== undefined) return;
        if (a.target && a.target !== '_self') return;

        const href = a.getAttribute('href') || '';
        // Jangkar dalam halaman, tautan semu, dan protokol non-web tak memuat
        // apa pun — bilahnya akan menyala tanpa ada yang menyelesaikannya.
        if (href === '' || href.startsWith('#') || /^(javascript|mailto|tel):/i.test(href)) return;

        let tujuan;
        try {
            tujuan = new URL(a.href, location.href);
        } catch {
            return;
        }
        if (tujuan.origin !== location.origin) return;
        if (tujuan.pathname === location.pathname && tujuan.search === location.search && tujuan.hash) return;

        mulaiBilah();
    });

    // ── Pengiriman form ────────────────────────────────────────────────────
    // Form yang DICEGAT dialog konfirmasi ditangani dari sana (lihat blok
    // berikutnya). Yang sampai ke sini: form GET (cari/filter/paginasi) dan
    // form ber-`data-no-confirm` seperti masuk & keluar.
    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (! (form instanceof HTMLFormElement) || e.defaultPrevented) return;
        if (form.dataset.tanpaMuat !== undefined) return;

        window.mulaiProses(form, e.submitter);
    });

    // Halaman dipulihkan dari bfcache (tombol Kembali): tanda sibuk yang ikut
    // tersimpan harus dilepas, kalau tidak formnya mati sampai dimuat ulang.
    window.addEventListener('pageshow', (e) => {
        if (e.persisted) bersihkan();
    });
    window.addEventListener('pagehide', selesaikanBilah);
})();

/**
 * Konfirmasi global — dialog box untuk SETIAP tombol pengambilan keputusan.
 *
 * Semua form yang MENGUBAH data (method != GET) dicegat di fase CAPTURE lalu
 * menampilkan dialog konfirmasi sebelum benar-benar terkirim. Pesannya diambil
 * dari `data-confirm`, atau dibaca ulang dari `onsubmit="return confirm('…')"`
 * lama (jadi 47 form yang sudah punya konfirmasi tak perlu diubah & TIDAK dobel),
 * atau pesan default. Dilewati: form GET (cari/filter) & form ber-`data-no-confirm`
 * (mis. login, logout).
 *
 * Dipakai fase capture + stopPropagation agar handler `onsubmit` lama tidak ikut
 * jalan (mencegah dialog ganda). Setelah dikonfirmasi, form dikirim programatik
 * (`form.submit()`) sehingga tidak memicu ulang interseptor ini.
 */
(function () {
    const PESAN_DEFAULT = 'Yakin memproses tindakan ini? Periksa kembali sebelum melanjutkan.';

    function ambilPesan(form) {
        if (form.dataset.confirm) return form.dataset.confirm;
        const os = form.getAttribute('onsubmit') || '';
        const m = os.match(/confirm\(\s*(['"])([\s\S]*?)\1\s*\)/);
        return m ? m[2] : PESAN_DEFAULT;
    }

    window.konfirmasi = function (pesan) {
        return new Promise((resolve) => {
            const overlay = document.createElement('div');
            overlay.setAttribute('role', 'dialog');
            overlay.setAttribute('aria-modal', 'true');
            overlay.style.cssText = 'position:fixed;inset:0;z-index:9999;display:flex;align-items:center;justify-content:center;background:rgba(0,0,0,.45);padding:16px;';
            overlay.innerHTML =
                '<div style="width:100%;max-width:26rem;background:#fff;border-radius:12px;box-shadow:0 20px 50px rgba(0,0,0,.25);overflow:hidden;font-family:inherit;">'
                + '<div style="padding:20px 20px 6px;font-size:15px;font-weight:600;color:#111827;">Konfirmasi</div>'
                + '<div data-role="pesan" style="padding:0 20px 18px;font-size:14px;color:#4b5563;line-height:1.55;"></div>'
                + '<div style="display:flex;justify-content:flex-end;gap:8px;padding:12px 16px;background:#f9fafb;border-top:1px solid #f0f0f0;">'
                + '<button type="button" data-role="batal" style="border-radius:8px;border:1px solid #d1d5db;background:#fff;padding:8px 16px;font-size:13px;color:#374151;cursor:pointer;">Batal</button>'
                + '<button type="button" data-role="ok" style="border-radius:8px;border:0;background:#164a9e;padding:8px 16px;font-size:13px;font-weight:600;color:#fff;cursor:pointer;">Lanjutkan</button>'
                + '</div></div>';
            overlay.querySelector('[data-role="pesan"]').textContent = pesan;
            document.body.appendChild(overlay);
            const prevOverflow = document.body.style.overflow;
            document.body.style.overflow = 'hidden';

            const tutup = (hasil) => {
                overlay.remove();
                document.body.style.overflow = prevOverflow;
                document.removeEventListener('keydown', onKey, true);
                resolve(hasil);
            };
            const onKey = (e) => {
                if (e.key === 'Escape') { e.preventDefault(); tutup(false); }
                else if (e.key === 'Enter') { e.preventDefault(); tutup(true); }
            };
            overlay.querySelector('[data-role="ok"]').addEventListener('click', () => tutup(true));
            overlay.querySelector('[data-role="batal"]').addEventListener('click', () => tutup(false));
            overlay.addEventListener('click', (e) => { if (e.target === overlay) tutup(false); });
            document.addEventListener('keydown', onKey, true);
            setTimeout(() => overlay.querySelector('[data-role="ok"]').focus(), 30);
        });
    };

    document.addEventListener('submit', function (e) {
        const form = e.target;
        if (!(form instanceof HTMLFormElement)) return;
        if ((form.getAttribute('method') || 'get').toLowerCase() === 'get') return;
        if (form.hasAttribute('data-no-confirm')) return;

        // Sudah terkirim sekali. Menghentikannya DI SINI, di fase capture,
        // adalah satu-satunya tempat yang menangkap semua jalan masuk — termasuk
        // Enter di isian teks, yang tak melewati tombol mana pun.
        if (form.dataset.sibuk) {
            e.preventDefault();
            e.stopPropagation();

            return;
        }

        e.preventDefault();
        e.stopPropagation(); // capture: hentikan sebelum target → onsubmit inline tak jalan

        // Validasi bawaan dulu — jangan minta konfirmasi untuk form yang tak valid.
        if (typeof form.checkValidity === 'function' && !form.checkValidity()) {
            form.reportValidity();
            return;
        }

        const submitter = e.submitter;
        window.konfirmasi(ambilPesan(form)).then((ok) => {
            if (!ok) return;
            // Pertahankan tombol submit yang diklik (untuk form multi-tombol).
            if (submitter && submitter.name) {
                const h = document.createElement('input');
                h.type = 'hidden';
                h.name = submitter.name;
                h.value = submitter.value ?? '';
                form.appendChild(h);
            }
            // Tanda sibuk dinyalakan dari SINI, bukan dari pendengar submit:
            // `form.submit()` programatik tidak memicu event submit sama sekali,
            // jadi pendengar mana pun takkan pernah tahu form ini terkirim.
            window.mulaiProses?.(form, submitter);
            form.submit(); // programatik → tidak memicu interseptor ini lagi
        });
    }, true); // fase capture
})();

/**
 * PWA — pemasangan ke layar utama.
 *
 * CATATAN PENTING: sebelum ini blok di sini MENCABUT semua service worker tanpa
 * syarat (sisa aplikasi React lama). Kalau pencabutan itu dibiarkan sementara
 * pekerja layanan baru didaftarkan, ia akan dimatikan sendiri setiap halaman
 * dimuat — dan gejalanya menyesatkan: PWA-nya "kadang jalan, kadang tidak".
 * Karena itu keduanya kini SATU keputusan, dibaca dari <meta name="pwa">:
 *
 *   aktif → daftarkan /sw.js (pendaftaran lama di lingkup yang sama tergantikan)
 *   mati  → cabut semua pendaftaran, persis perilaku lama
 *
 * Nilainya berasal dari server (env PWA_AKTIF), jadi mematikan PWA di seluruh
 * ponsel staf cukup dengan satu deploy — tak perlu menyentuh perangkatnya.
 */
(function () {
    if (! ('serviceWorker' in navigator)) return;

    const aktif = document.querySelector('meta[name="pwa"]')?.content === 'aktif';

    if (! aktif) {
        navigator.serviceWorker.getRegistrations()
            .then((daftar) => daftar.forEach((r) => r.unregister()))
            .catch(() => {});

        return;
    }

    window.addEventListener('load', () => {
        // ?sw=5 — BUKAN nomor versi, melainkan JALAN MEMUTARI CDN.
        //
        // CDN Hostinger (`hcdn`) menyimpan `/sw.js` polos dengan TTL tujuh hari,
        // dari sebelum `.htaccess` menyetelnya `no-cache`. Selama salinan basi
        // itu masih hidup di simpul-simpul edge, perangkat mengambil pekerja
        // layanan LAMA — bukan yang ada di disk server. Gejalanya menyesatkan:
        // deploy berhasil, `curl` kadang menjawab versi baru (tergantung simpul
        // mana yang melayani), tetapi ponsel terus menjalankan yang lama.
        //
        // Alamat berquery belum pernah di-cache, jadi ia diambil segar dan sejak
        // itu ikut aturan `no-cache` yang baru. Angkanya dinaikkan HANYA bila
        // kelak ada salinan basi lagi yang perlu dilangkahi — bukan tiap deploy,
        // karena `no-cache` sudah menjaga kesegarannya.
        navigator.serviceWorker.register('/sw.js?sw=5').catch(() => {});

        // Portal wali: pekerja layanan kedua berlingkup /wali/ — lihat `pendaftaranPush`.
        const lingkup = document.querySelector('meta[name="pwa-lingkup"]')?.content;
        if (lingkup) {
            pendaftaranPush(lingkup).then(() => pindahkanPushLama(lingkup)).catch(() => {});
        }
    });

    // Ajakan memasang. Peramban menahan tawarannya sampai syaratnya terpenuhi,
    // dan menyembunyikan tombol yang belum tentu bisa dipakai lebih baik
    // daripada tombol yang tak melakukan apa-apa saat ditekan.
    let tawaran = null;
    const tombol = document.querySelector('[data-pasang-pwa]');
    const petunjuk = document.querySelector('[data-petunjuk-pwa]');

    window.addEventListener('beforeinstallprompt', (e) => {
        e.preventDefault();
        tawaran = e;
        if (tombol) tombol.hidden = false;
        if (petunjuk) petunjuk.hidden = true;
        // Kartu "Pasang di HP" Portal Wali (portal/_pasang) memakai tawaran yang sama.
        // Disimpan di window karena peristiwanya bisa datang SEBELUM Alpine menyala.
        window.tawaranPasang = e;
        window.dispatchEvent(new CustomEvent('pwa-bisa-dipasang'));
    });

    // Dipanggil kartu Portal Wali. Tawaran hanya bisa dipakai sekali.
    window.pasangAplikasi = async () => {
        const t = window.tawaranPasang;
        if (! t) return false;
        window.tawaranPasang = null;
        t.prompt();
        const { outcome } = await t.userChoice;

        return outcome === 'accepted';
    };

    tombol?.addEventListener('click', async () => {
        if (! tawaran) return;
        tombol.hidden = true;
        tawaran.prompt();
        await tawaran.userChoice;
        tawaran = null;
    });

    window.addEventListener('appinstalled', () => {
        if (tombol) tombol.hidden = true;
        if (petunjuk) petunjuk.hidden = true;
        window.dispatchEvent(new CustomEvent('pwa-terpasang'));
    });

    // iOS tak mengenal beforeinstallprompt sama sekali — di sana yang bisa
    // diberikan hanya petunjuk, dan hanya bila aplikasinya belum terpasang.
    const iosSafari = /iPad|iPhone|iPod/.test(navigator.userAgent) && ! window.MSStream;
    const sudahTerpasang = window.matchMedia('(display-mode: standalone)').matches
        || window.navigator.standalone === true;
    if (petunjuk && iosSafari && ! sudahTerpasang) petunjuk.hidden = false;
})();

/**
 * SEPARATOR RIBUAN untuk SEMUA isian uang (mis. 750000 → 750.000).
 *
 * MASALAHNYA: `<input type="number">` menolak titik, dan 21 isian uang di app
 * ini terikat `x-model` yang menyuapi total otomatis (total kas masuk, indikator
 * balance jurnal, jumlah termin). Bila teks berformat masuk ke state Alpine,
 * JavaScript membaca "750.000" sebagai 750 → angka keuangan RUSAK diam-diam.
 *
 * SOLUSI: input BERPASANGAN. Input asli tetap ada — hanya disembunyikan — dan
 * tetap memegang `name` + `x-model`, sehingga state Alpine & data terkirim
 * SELALU angka mentah. Di sebelahnya dipasang input teks yang menampilkan versi
 * berformat. Ketikan pengguna disalin balik sebagai angka mentah lalu memicu
 * event `input` agar Alpine ikut menghitung ulang. Sebaliknya, saat Alpine
 * mengisi nilai secara program (mis. nominal = qty × harga, atau "Muat dari PO"),
 * penulisan `value` dicegat agar tampilan ikut diperbarui.
 *
 * Hanya nama field UANG yang diproses; kuantiti, tahun, nilai tes, gelombang,
 * tenor, dan stok sengaja DILEWATI agar tak salah baca. Opt-out: `data-tanpa-pisah`.
 */
(function () {
    const NAMA_UANG = new Set([
        'nominal', 'nominal_uang_muka', 'nominal_realisasi', 'nominal_spp',
        'harga_satuan', 'harga_perolehan', 'nilai_residu', 'akumulasi_depresiasi',
        'potongan', 'pokok_awal', 'margin', 'saldo', 'saldo_bank',
        'debet', 'kredit', 'max_transaksi',
    ]);

    /** "details[0][nominal]" → "nominal"; "saldo_bank" → "saldo_bank". */
    function namaDasar(nama) {
        if (!nama) return '';
        const m = nama.match(/\[([^\[\]]+)\]\s*$/);
        return (m ? m[1] : nama).trim();
    }

    const format = new Intl.NumberFormat('id-ID');

    /** "1234567.5" → "1.234.567,5" (bagian desimal dibiarkan apa adanya). */
    function keTampilan(mentah) {
        const s = String(mentah ?? '').trim();
        if (s === '') return '';
        const minus = s.startsWith('-') ? '-' : '';
        const [bulat, desimal] = s.replace('-', '').split('.');
        if (bulat === '' && desimal === undefined) return '';
        const angka = Number(bulat || '0');
        if (!Number.isFinite(angka)) return s;
        return minus + format.format(angka) + (desimal !== undefined ? ',' + desimal : '');
    }

    /**
     * Buang desimal yang tak berarti: "50000000.00" → "50000000", "1500.50" →
     * "1500.5". Kolom uang di database bertipe decimal(18,2) sehingga nilai bulat
     * pun datang sebagai "…​,00" — mengganggu dibaca di isian.
     *
     * SENGAJA hanya dipakai untuk nilai yang DATANG dari server/Alpine, bukan saat
     * pengguna mengetik: merapikan sambil diketik akan menghapus koma yang baru
     * saja ditekan ("1500," / "1500,0") sebelum angka desimalnya sempat masuk.
     */
    function rapikanDesimal(mentah) {
        const s = String(mentah ?? '').trim();
        if (!s.includes('.')) return s;

        return s.replace(/\.0+$/, '').replace(/(\.\d*[1-9])0+$/, '$1');
    }

    /** "1.234.567,5" → "1234567.5" (titik = pemisah ribuan, koma = desimal). */
    function keMentah(tampilan) {
        const s = String(tampilan ?? '').replace(/\./g, '').replace(',', '.');
        const bersih = s.replace(/[^0-9.\-]/g, '');
        return bersih === '-' || bersih === '' ? '' : bersih;
    }

    function pasang(asli) {
        if (asli.dataset.rpSiap || asli.hasAttribute('data-tanpa-pisah')) return;
        if (!NAMA_UANG.has(namaDasar(asli.getAttribute('name')))) return;
        asli.dataset.rpSiap = '1';

        const tampil = document.createElement('input');
        tampil.type = 'text';
        tampil.inputMode = 'numeric';
        tampil.autocomplete = 'off';
        tampil.className = asli.className;
        if (asli.placeholder) tampil.placeholder = asli.placeholder;
        if (asli.hasAttribute('required')) {
            // Wajib-isi dipindah ke input tampilan: input tersembunyi tak bisa
            // difokuskan browser sehingga validasi HTML5-nya akan macet.
            tampil.required = true;
            asli.removeAttribute('required');
        }
        if (asli.disabled) tampil.disabled = true;
        asli.type = 'hidden';
        asli.after(tampil);

        // Alpine mengendalikan `disabled` pada input asli (mis. baris persediaan)
        // → tampilan mengikuti agar tetap sinkron.
        new MutationObserver(() => { tampil.disabled = asli.disabled; })
            .observe(asli, { attributes: true, attributeFilter: ['disabled'] });

        tampil.value = keTampilan(rapikanDesimal(asli.value));

        // Menandai penulisan yang BERASAL dari ketikan pengguna, agar setter di
        // bawah tak merapikan desimal di tengah ketik (mengetik "1500,0" sebagai
        // langkah menuju "1500,05" akan kehilangan komanya).
        let dariKetikan = false;

        tampil.addEventListener('input', () => {
            const sebelum = tampil.value.slice(0, tampil.selectionStart ?? 0).replace(/\D/g, '').length;
            const mentah = keMentah(tampil.value);
            tampil.value = keTampilan(mentah);
            // Kembalikan kursor ke posisi setara (dihitung dari jumlah digit).
            let digit = 0, pos = 0;
            for (; pos < tampil.value.length && digit < sebelum; pos++) {
                if (/\d/.test(tampil.value[pos])) digit++;
            }
            tampil.setSelectionRange(pos, pos);

            if (asli.value !== mentah) {
                dariKetikan = true;
                asli.value = mentah; // lewat setter asli (lihat intercept di bawah)
                dariKetikan = false;
                asli.dispatchEvent(new Event('input', { bubbles: true }));
                asli.dispatchEvent(new Event('change', { bubbles: true }));
            }
        });

        // Penulisan `value` oleh Alpine/JS lain → perbarui tampilan.
        const desc = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');
        Object.defineProperty(asli, 'value', {
            configurable: true,
            get() { return desc.get.call(this); },
            set(v) {
                desc.set.call(this, v);
                if (dariKetikan) return; // tampilan sudah persis seperti yang diketik
                const baru = keTampilan(rapikanDesimal(v));
                if (tampil.value !== baru) tampil.value = baru;
            },
        });
    }

    function sapu(akar) {
        (akar.querySelectorAll ? akar.querySelectorAll('input[type="number"]') : []).forEach(pasang);
    }

    document.addEventListener('DOMContentLoaded', () => {
        sapu(document);
        // Baris tabel ditambahkan Alpine (kas masuk/keluar, jurnal, PO, termin…)
        // muncul belakangan → tetap ikut diproses.
        new MutationObserver((mutasi) => {
            mutasi.forEach((m) => m.addedNodes.forEach((n) => {
                if (n.nodeType !== 1) return;
                if (n.matches?.('input[type="number"]')) pasang(n);
                sapu(n);
            }));
        }).observe(document.body, { childList: true, subtree: true });
    });
})();

/**
 * AUTO-FILTER: mengetik di kotak cari langsung menyaring, tanpa tombol "Cari".
 *
 * Halaman master menyaring seketika di browser (lihat `rowFilter`), sedangkan
 * daftar BERPAGINASI harus menyaring di server agar hasilnya tetap sahih lintas
 * halaman. Supaya rasanya sama, input ber-`data-filter-auto` mengirim form GET
 * otomatis setelah jeda ketik singkat — pengguna tak perlu menekan tombol.
 *
 * Karena pengiriman form berarti halaman dimuat ulang, fokus & posisi kursor
 * dikembalikan ke kotak yang sama setelah muat, sehingga ketikan bisa
 * dilanjutkan tanpa terasa terputus.
 */
(function () {
    const JEDA = 400; // ms — cukup untuk mengetik beberapa huruf sebelum menyaring
    const KUNCI = 'filterFokus';

    document.addEventListener('input', (e) => {
        // Instans Wafi Mart: cari hanya lewat tombol Cari / Enter (permintaan user 3 Nov 2026) —
        // daftar barangnya besar, memuat ulang tiap ketukan terasa berat. Lihat layouts.app.
        if (document.body.hasAttribute('data-cari-manual')) return;
        const el = e.target.closest?.('[data-filter-auto]');
        if (!el || !el.form) return;

        clearTimeout(el._tundaFilter);
        el._tundaFilter = setTimeout(() => {
            try {
                sessionStorage.setItem(KUNCI, el.name || '');
            } catch { /* mode privat: lewati saja */ }
            el.form.requestSubmit ? el.form.requestSubmit() : el.form.submit();
        }, JEDA);
    });

    document.addEventListener('DOMContentLoaded', () => {
        let nama = null;
        try {
            nama = sessionStorage.getItem(KUNCI);
            sessionStorage.removeItem(KUNCI);
        } catch { /* abaikan */ }
        if (nama === null) return;

        const el = document.querySelector(`[data-filter-auto][name="${nama}"]`) || document.querySelector('[data-filter-auto]');
        if (!el) return;
        el.focus();
        const n = el.value.length;
        el.setSelectionRange?.(n, n); // kursor kembali ke ujung ketikan
    });
})();


/**
 * BATANG GESER ATAS untuk tabel lebar (permintaan user 3 Nov 2026): tabel yang lebih lebar dari layar
 * (pembungkus `.overflow-x-auto`) dulu hanya bisa digeser dari batang di BAWAH tabel — harus menggulir
 * ke dasar dulu. Kini ada kembarannya di atas tabel; keduanya bergerak bersama. Muncul hanya bila
 * tabelnya memang meluap. Lewati pembungkus ber-`data-tanpa-geser-atas`.
 */
(function () {
    function pasang(bungkus) {
        if (bungkus._geserAtas || bungkus.hasAttribute('data-tanpa-geser-atas') || ! bungkus.querySelector('table')) return;
        const atas = document.createElement('div');
        atas.className = 'geser-atas';
        atas.setAttribute('aria-hidden', 'true');
        atas.style.cssText = 'overflow-x:auto;overflow-y:hidden;height:14px;margin-bottom:2px;display:none';
        const isi = document.createElement('div');
        isi.style.height = '1px';
        atas.appendChild(isi);
        bungkus.parentNode.insertBefore(atas, bungkus);
        bungkus._geserAtas = atas;

        // Tanpa kunci: yang sudah sama posisinya tak disetel lagi, jadi pantulan berhenti sendiri.
        const ikut = (dari, ke) => () => {
            if (Math.abs(ke.scrollLeft - dari.scrollLeft) >= 1) ke.scrollLeft = dari.scrollLeft;
        };
        atas.addEventListener('scroll', ikut(atas, bungkus), { passive: true });
        bungkus.addEventListener('scroll', ikut(bungkus, atas), { passive: true });

        const ukur = () => {
            const luap = bungkus.scrollWidth > bungkus.clientWidth + 1;
            atas.style.display = luap ? 'block' : 'none';
            atas.style.width = bungkus.clientWidth + 'px';
            isi.style.width = bungkus.scrollWidth + 'px';
            atas.scrollLeft = bungkus.scrollLeft;
        };
        ukur();
        if (window.ResizeObserver) {
            const ro = new ResizeObserver(ukur);
            ro.observe(bungkus);
            bungkus.querySelectorAll('table').forEach((t) => ro.observe(t));
        } else {
            window.addEventListener('resize', ukur);
        }
    }

    function sapu() {
        document.querySelectorAll('.overflow-x-auto').forEach(pasang);
    }

    document.addEventListener('DOMContentLoaded', () => {
        sapu();
        // Tabel yang dirender Alpine belakangan (atau panel yang dibuka) ikut diproses.
        let tunda;
        new MutationObserver(() => {
            clearTimeout(tunda);
            tunda = setTimeout(sapu, 200);
        }).observe(document.body, { childList: true, subtree: true });
    });
})();
