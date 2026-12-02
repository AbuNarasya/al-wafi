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

        function contohTeks() {
            const b = [ESC, 0x40];                              // reset
            const tengah = [ESC, 0x61, 1], kiri = [ESC, 0x61, 0];
            const tebal = (on) => [ESC, 0x45, on ? 1 : 0];
            const besar = (n) => [GS, 0x21, n];                 // 0x00 normal · 0x11 dua kali · 0x22 tiga kali
            const garis = teks('-'.repeat(48) + '\n');
            b.push(...tengah, ...tebal(true), ...teks('LAUNDRY IKHWAN\n'), ...tebal(false));
            b.push(...besar(0x22), ...teks('LDI-2612-0001\n'), ...besar(0x00));
            b.push(...besar(0x11), ...tebal(true), ...teks('AHMAD FAUZI\n'), ...tebal(false), ...besar(0x00));
            b.push(...teks('242507001 - 8 AMMAN\n'), ...teks('Diterima 02/12/2026 14:30 - 3,5 kg\n'));
            b.push(...kiri, ...garis, ...tebal(true), ...teks('DAFTAR CUCIAN\n'), ...tebal(false));
            for (const [n, j] of [[3, 'Gamis - hitam'], [2, 'Kaos'], [1, 'Handuk']]) b.push(...teks(`${String(n).padStart(3)}  ${j.padEnd(30)}[  ]\n`));
            b.push(...garis, ...teks('Total 6 potong\n'), ...teks('Kode : ______________________\n'));
            b.push(...tengah, ...teks('\n-- UJI CETAK WebUSB --\n'), ...penutup());
            return new Uint8Array(b);
        }

        // Kanvas 576 titik (72 mm @ 203 dpi) → raster hitam-putih (GS v 0).
        function contohGambar() {
            const L = 576, T = 360, k = document.createElement('canvas'); k.width = L; k.height = T;
            const g = k.getContext('2d');
            g.fillStyle = '#fff'; g.fillRect(0, 0, L, T); g.fillStyle = '#000'; g.textAlign = 'center';
            g.font = 'bold 26px Arial'; g.fillText('LAUNDRY IKHWAN', L / 2, 34);
            g.font = 'bold 64px Arial'; g.fillText('LDI-2612-0001', L / 2, 108);
            g.font = 'bold 40px Arial'; g.fillText('AHMAD FAUZI', L / 2, 160);
            g.font = '24px Arial'; g.fillText('Diterima 02/12/2026 14:30 · 3,5 kg', L / 2, 196);
            g.lineWidth = 3; g.strokeRect(20, 216, L - 40, 120);
            g.textAlign = 'left'; g.font = '26px Arial';
            ['3  Gamis · hitam', '2  Kaos', '1  Handuk'].forEach((s, i) => { g.fillText(s, 40, 254 + i * 34); g.strokeRect(L - 76, 232 + i * 34, 24, 24); });
            const data = g.getImageData(0, 0, L, T).data, lebarByte = L / 8;
            const raster = new Uint8Array(lebarByte * T);
            for (let y = 0; y < T; y++) for (let x = 0; x < L; x++) {
                const i = (y * L + x) * 4;
                if (data[i] + data[i + 1] + data[i + 2] < 384) raster[y * lebarByte + (x >> 3)] |= 0x80 >> (x & 7);
            }
            return new Uint8Array([ESC, 0x40, ESC, 0x61, 1, GS, 0x76, 0x30, 0, lebarByte & 255, lebarByte >> 8, T & 255, T >> 8, ...raster, ...penutup()]);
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
