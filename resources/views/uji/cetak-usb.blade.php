@extends('layouts.app')

@section('title', 'Uji Cetak Printer USB')

@section('content')
    {{--
      UJI COBA WebUSB (2 Des 2026, permintaan user): halaman web mengirim perintah ESC/POS LANGSUNG ke printer struk USB
      (tablet + kabel OTG), tanpa RawBT & tanpa dialog cetak. Khusus admin, tak menyentuh data apa pun.
      Dua cara diuji: (1) teks printer — tajam & cepat; (2) gambar — label digambar di kanvas lalu dikirim sebagai raster.
      Semua JS sengaja di halaman ini (bukan app.js) — halaman uji, dibuang/dipindah bila hasilnya sudah jelas.
    --}}
    <div class="mx-auto max-w-2xl space-y-4">
        <div class="rounded-xl border border-gray-200 bg-white p-5 text-sm shadow-sm">
            <h2 class="text-base font-semibold text-gray-900">Uji cetak langsung ke printer USB (WebUSB)</h2>
            <ol class="mt-2 list-decimal space-y-1 ps-5 text-gray-600">
                <li>Nyalakan printer, colokkan ke tablet lewat kabel/adaptor OTG (aktifkan OTG di setelan tablet bila ada).</li>
                <li>Tekan <b>Sambungkan printer USB</b>, pilih printernya, lalu izinkan Chrome mengakses perangkat USB.</li>
                <li>Tekan <b>Cetak contoh teks</b>, lalu <b>Cetak contoh gambar</b>. Laporkan hasilnya (keluar / tidak / pesan galat di bawah).</li>
            </ol>
            <p id="dukungan" class="mt-3 rounded-lg px-3 py-2 text-xs"></p>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-5 text-sm shadow-sm">
            <div class="flex flex-wrap gap-2">
                <button type="button" id="tSambung" class="rounded-lg bg-brand px-4 py-3 font-semibold text-white">Sambungkan printer USB</button>
                <button type="button" id="tTeks" disabled class="rounded-lg bg-emerald-600 px-4 py-3 font-semibold text-white disabled:opacity-40">Cetak contoh teks</button>
                <button type="button" id="tGambar" disabled class="rounded-lg bg-sky-600 px-4 py-3 font-semibold text-white disabled:opacity-40">Cetak contoh gambar</button>
                <button type="button" id="tPutus" disabled class="rounded-lg border border-gray-300 px-4 py-3 text-gray-700 disabled:opacity-40">Putuskan</button>
            </div>
            <label class="mt-3 flex items-center gap-2 text-xs text-gray-600"><input type="checkbox" id="pPotong" checked class="rounded border-gray-300"> Potong kertas sesudah mencetak (bila printer punya pemotong)</label>
            {{-- Uji 2 (2 Des 2026): Senor mencetak ±42 kolom (garis 48 terpotong) → area ±512 titik; gambar 576 titik tak keluar. --}}
            <div class="mt-3 grid gap-3 text-xs text-gray-600 sm:grid-cols-2">
                <label class="block">Lebar kertas printer
                    <select id="pLebar" class="mt-1 w-full rounded-lg border-gray-300 text-sm">
                        <option value="512" selected>512 titik · 42 kolom (printer Senor)</option>
                        <option value="576">576 titik · 48 kolom</option>
                        <option value="384">384 titik · 32 kolom (kertas 58 mm)</option>
                    </select></label>
                <label class="block">Cara kirim gambar
                    <select id="pCara" class="mt-1 w-full rounded-lg border-gray-300 text-sm">
                        <option value="potong" selected>A · GS v 0 per potongan 24 baris</option>
                        <option value="utuh">B · GS v 0 sekaligus</option>
                        <option value="lama">C · ESC * (cara lama, paling didukung)</option>
                    </select></label>
            </div>
            <p class="mt-3 text-xs font-semibold text-gray-700">Printer tersambung:</p>
            <pre id="info" class="mt-1 whitespace-pre-wrap rounded-lg bg-gray-50 px-3 py-2 text-xs text-gray-700">—</pre>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-5 text-sm shadow-sm">
            <p class="text-xs font-semibold text-gray-700">Catatan proses (kirimkan bila gagal):</p>
            <pre id="log" class="mt-1 max-h-72 overflow-y-auto whitespace-pre-wrap rounded-lg bg-gray-900 px-3 py-2 text-[11px] text-emerald-200"></pre>
        </div>
    </div>

    <script>
    (() => {
        const $ = (id) => document.getElementById(id);
        const log = (m) => { const t = new Date().toLocaleTimeString('id-ID'); $('log').textContent += `[${t}] ${m}\n`; $('log').scrollTop = 1e9; };
        let alat = null, keluar = null, antarmuka = null;

        const didukung = 'usb' in navigator && window.isSecureContext;
        $('dukungan').className += didukung ? ' bg-emerald-50 text-emerald-800' : ' bg-red-50 text-red-700';
        $('dukungan').textContent = didukung
            ? 'Peramban ini mendukung WebUSB.'
            : 'Peramban ini TIDAK mendukung WebUSB (butuh Chrome/Edge dan alamat https). Cetak langsung tak bisa dipakai di sini.';
        if (! didukung) { $('tSambung').disabled = true; return; }

        function aturTombol() {
            const ok = alat !== null && keluar !== null;
            $('tTeks').disabled = $('tGambar').disabled = $('tPutus').disabled = ! ok;
        }

        // Cari antarmuka dengan endpoint BULK keluar — utamakan kelas printer (7).
        async function buka(d) {
            try {
                await d.open();
                if (d.configuration === null) await d.selectConfiguration(1);
                const calon = [];
                for (const itf of d.configuration.interfaces) {
                    for (const alt of itf.alternates) {
                        const out = alt.endpoints.find(e => e.direction === 'out' && e.type === 'bulk');
                        if (out) calon.push({ itf, alt, out });
                    }
                }
                if (! calon.length) throw new Error('Tidak ada jalur kirim (endpoint bulk OUT) di perangkat ini — mungkin bukan printer.');
                calon.sort((a, b) => (b.alt.interfaceClass === 7) - (a.alt.interfaceClass === 7));
                const c = calon[0];
                await d.claimInterface(c.itf.interfaceNumber);
                if (c.itf.alternates.length > 1) await d.selectAlternateInterface(c.itf.interfaceNumber, c.alt.alternateSetting);
                alat = d; keluar = c.out.endpointNumber; antarmuka = c.itf.interfaceNumber;
                $('info').textContent = [
                    `Nama     : ${d.productName || '(tanpa nama)'}`,
                    `Pembuat  : ${d.manufacturerName || '-'}`,
                    `ID       : vendor 0x${d.vendorId.toString(16).padStart(4, '0')} · produk 0x${d.productId.toString(16).padStart(4, '0')}`,
                    `Antarmuka: #${antarmuka} kelas ${c.alt.interfaceClass}${c.alt.interfaceClass === 7 ? ' (printer)' : ''} · endpoint OUT ${keluar}`,
                ].join('\n');
                log(`Tersambung ke ${d.productName || 'perangkat USB'}.`);
            } catch (e) {
                log(`GAGAL membuka printer: ${e.name}: ${e.message}`);
                if (e.name === 'SecurityError') log('→ Perangkat ini dikunci oleh sistem/peramban (mis. diklaim driver lain).');
                if (e.name === 'NetworkError') log('→ Antarmuka sedang dipakai aplikasi lain (mis. RawBT). Tutup aplikasi itu / cabut-colok kabel, lalu coba lagi.');
                alat = keluar = null;
            }
            aturTombol();
        }

        $('tSambung').addEventListener('click', async () => {
            try {
                const d = await navigator.usb.requestDevice({ filters: [] });
                await buka(d);
            } catch (e) {
                log(e.name === 'NotFoundError' ? 'Tidak ada printer yang dipilih (atau tidak ada perangkat USB terdeteksi — periksa kabel OTG).' : `Gagal: ${e.name}: ${e.message}`);
            }
        });

        $('tPutus').addEventListener('click', async () => {
            try { await alat?.close(); } catch (e) {}
            alat = keluar = null; $('info').textContent = '—'; aturTombol(); log('Diputus.');
        });

        navigator.usb.addEventListener('disconnect', (ev) => {
            if (ev.device === alat) { alat = keluar = null; $('info').textContent = '—'; aturTombol(); log('Printer dicabut / mati.'); }
        });

        // Printer yang pernah diizinkan langsung disambungkan lagi tanpa memilih.
        navigator.usb.getDevices().then(ds => { if (ds.length) { log('Menyambungkan ulang printer yang pernah diizinkan…'); buka(ds[0]); } });

        async function kirim(bytes) {
            const UKURAN = 4096;
            for (let i = 0; i < bytes.length; i += UKURAN) {
                const r = await alat.transferOut(keluar, bytes.slice(i, i + UKURAN));
                if (r.status !== 'ok') throw new Error('status ' + r.status);
            }
        }

        // ---- ESC/POS ----
        const ESC = 0x1b, GS = 0x1d;
        const teks = (s) => Array.from(s.normalize('NFKD').replace(/[^\x20-\x7e\n]/g, ''), ch => ch.charCodeAt(0));
        const penutup = () => [ESC, 0x64, 4, ...($('pPotong').checked ? [GS, 0x56, 66, 0] : [])];   // maju 4 baris, lalu potong

        const lebar = () => parseInt($('pLebar').value, 10);       // titik
        const kolom = () => Math.floor(lebar() / 12);               // huruf A = 12 titik

        function contohTeks() {
            const b = [ESC, 0x40];                              // reset
            const tengah = [ESC, 0x61, 1], kiri = [ESC, 0x61, 0];
            const tebal = (on) => [ESC, 0x45, on ? 1 : 0];
            const besar = (n) => [GS, 0x21, n];                 // 0x00 normal · 0x11 dua kali · 0x22 tiga kali
            const garis = teks('-'.repeat(kolom()) + '\n');
            b.push(...tengah, ...tebal(true), ...teks('LAUNDRY IKHWAN\n'), ...tebal(false));
            b.push(...besar(0x22), ...teks('LDI-2612-0001\n'), ...besar(0x00));
            b.push(...besar(0x11), ...tebal(true), ...teks('AHMAD FAUZI\n'), ...tebal(false), ...besar(0x00));
            b.push(...teks('242507001 - 8 AMMAN\n'), ...teks('Diterima 02/12/2026 14:30 - 3,5 kg\n'));
            b.push(...kiri, ...garis, ...tebal(true), ...teks('DAFTAR CUCIAN\n'), ...tebal(false));
            for (const [n, j] of [[3, 'Gamis - hitam'], [2, 'Kaos'], [1, 'Handuk']]) b.push(...teks(`${String(n).padStart(3)}  ${j.padEnd(kolom() - 10)}[  ]\n`));
            b.push(...garis, ...teks('Total 6 potong\n'), ...teks('Kode : ______________________\n'));
            b.push(...tengah, ...teks('\n-- UJI CETAK WebUSB --\n'), ...penutup());
            return new Uint8Array(b);
        }

        // Kanvas selebar kertas printer → hitam-putih. Tiga cara kirim (uji 2): A GS v 0 per potongan 24 baris (buffer
        // printer kecil), B GS v 0 sekaligus, C ESC * 24-titik (printer lama yang tak kenal GS v 0).
        function contohGambar() {
            const L = lebar(), T = 360, k = document.createElement('canvas'); k.width = L; k.height = T;
            const g = k.getContext('2d'), s = L / 576;          // skala huruf ikut lebar
            g.fillStyle = '#fff'; g.fillRect(0, 0, L, T); g.fillStyle = '#000'; g.strokeStyle = '#000'; g.textAlign = 'center';
            g.font = `bold ${Math.round(26 * s)}px Arial`; g.fillText('LAUNDRY IKHWAN', L / 2, 34);
            g.font = `bold ${Math.round(62 * s)}px Arial`; g.fillText('LDI-2612-0001', L / 2, 108);
            g.font = `bold ${Math.round(40 * s)}px Arial`; g.fillText('AHMAD FAUZI', L / 2, 160);
            g.font = `${Math.round(24 * s)}px Arial`; g.fillText('Diterima 02/12/2026 14:30 · 3,5 kg', L / 2, 196);
            g.lineWidth = 3; g.strokeRect(12, 216, L - 24, 120);
            g.textAlign = 'left'; g.font = `${Math.round(26 * s)}px Arial`;
            ['3  Gamis · hitam', '2  Kaos', '1  Handuk'].forEach((t, i) => { g.fillText(t, 30, 254 + i * 34); g.strokeRect(L - 60, 232 + i * 34, 24, 24); });
            const data = g.getImageData(0, 0, L, T).data;
            const hitam = (x, y) => { const i = (y * L + x) * 4; return data[i] + data[i + 1] + data[i + 2] < 384; };
            const lebarByte = L / 8;
            const barisRaster = (y0, n) => {
                const r = new Uint8Array(lebarByte * n);
                for (let y = 0; y < n; y++) for (let x = 0; x < L; x++) if (hitam(x, y0 + y)) r[y * lebarByte + (x >> 3)] |= 0x80 >> (x & 7);
                return r;
            };
            const gsv0 = (y0, n) => [GS, 0x76, 0x30, 0, lebarByte & 255, lebarByte >> 8, n & 255, n >> 8, ...barisRaster(y0, n)];
            const b = [ESC, 0x40, ESC, 0x61, 1];
            const cara = $('pCara').value;
            if (cara === 'utuh') {
                b.push(...gsv0(0, T));
            } else if (cara === 'potong') {
                for (let y = 0; y < T; y += 24) b.push(...gsv0(y, Math.min(24, T - y)));
            } else {
                // ESC * 33 = 24 titik tegak, kepadatan ganda; tiap kolom 3 byte. Spasi baris 24 agar potongan menyambung.
                b.push(ESC, 0x33, 24);
                for (let y = 0; y < T; y += 24) {
                    b.push(ESC, 0x2a, 33, L & 255, L >> 8);
                    for (let x = 0; x < L; x++) for (let k3 = 0; k3 < 3; k3++) {
                        let v = 0;
                        for (let bit = 0; bit < 8; bit++) { const yy = y + k3 * 8 + bit; if (yy < T && hitam(x, yy)) v |= 0x80 >> bit; }
                        b.push(v);
                    }
                    b.push(0x0a);
                }
                b.push(ESC, 0x32);                              // spasi baris kembali bawaan
            }
            log(`Gambar ${L}×${T} titik, cara ${cara === 'utuh' ? 'B' : cara === 'potong' ? 'A' : 'C'}, ${b.length} byte.`);
            return new Uint8Array([...b, ...penutup()]);
        }

        async function cetak(nama, susun) {
            try {
                const t = performance.now();
                await kirim(susun());
                log(`${nama}: terkirim ke printer (${Math.round(performance.now() - t)} ms). Periksa kertasnya.`);
            } catch (e) {
                log(`${nama} GAGAL: ${e.name}: ${e.message}`);
            }
        }
        $('tTeks').addEventListener('click', () => cetak('Contoh teks', contohTeks));
        $('tGambar').addEventListener('click', () => cetak('Contoh gambar', contohGambar));
    })();
    </script>
@endsection
