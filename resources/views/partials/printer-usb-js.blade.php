{{--
  window.PrinterUsb — cetak LANGSUNG ke printer struk USB lewat WebUSB (2 Des 2026, keputusan user: label versi GAMBAR).
  Teruji di tablet + printer Senor via OTG (lebar 512 titik, cara A). Berjalan di Chrome DAN aplikasi ERP terpasang
  (WebAPK = mesin Chrome yang sama; izin perangkat USB melekat ke situs). Setelan (lebar, cara) disimpan per perangkat.

    PrinterUsb.dukung                → bool
    await PrinterUsb.siap()          → true bila printer pernah diizinkan & berhasil dibuka (tanpa memilih ulang)
    await PrinterUsb.sambungkan()    → memunculkan pemilih perangkat (WAJIB dari ketukan pengguna)
    await PrinterUsb.cetakKanvas(k)  → kirim kanvas sebagai gambar hitam-putih
    PrinterUsb.setelan() / simpanSetelan({lebar, cara}) · PrinterUsb.nama()
--}}
<script>
window.PrinterUsb = (() => {
    const ESC = 0x1b, GS = 0x1d, KUNCI = 'printerUsb';
    let alat = null, keluar = null;
    const dukung = 'usb' in navigator && window.isSecureContext;

    function setelan() {
        let s = {};
        try { s = JSON.parse(localStorage.getItem(KUNCI) || '{}') || {}; } catch (e) {}
        // pakai: tablet ini MEMAKAI printer USB (2 Des 2026) — bila printer terputus, label tak membuka dialog cetak PDF
        // melainkan tombol "Sambungkan ulang & cetak" (izin USB hilang tiap kabel dicabut: printer tanpa nomor seri).
        return { lebar: [384, 512, 576].includes(s.lebar) ? s.lebar : 512, cara: ['potong', 'utuh', 'lama'].includes(s.cara) ? s.cara : 'potong',
            potong: s.potong !== false, pakai: s.pakai === true, pakaiDiatur: typeof s.pakai === 'boolean' };
    }
    function simpanSetelan(baru) {
        try { localStorage.setItem(KUNCI, JSON.stringify({ ...setelan(), ...baru })); } catch (e) {}
    }

    async function buka(d) {
        await d.open();
        if (d.configuration === null) await d.selectConfiguration(1);
        const calon = [];
        for (const itf of d.configuration.interfaces) for (const alt of itf.alternates) {
            const out = alt.endpoints.find(e => e.direction === 'out' && e.type === 'bulk');
            if (out) calon.push({ itf, alt, out });
        }
        if (! calon.length) throw new Error('Perangkat ini bukan printer (tak ada jalur kirim).');
        calon.sort((a, b) => (b.alt.interfaceClass === 7) - (a.alt.interfaceClass === 7));
        const c = calon[0];
        if (! c.itf.claimed) await d.claimInterface(c.itf.interfaceNumber);
        alat = d; keluar = c.out.endpointNumber;
        return true;
    }

    async function siap() {
        if (! dukung) return false;
        if (alat && alat.opened) return true;
        try {
            const ds = await navigator.usb.getDevices();
            if (! ds.length) return false;
            return await buka(ds[0]);
        } catch (e) { alat = null; return false; }
    }

    async function sambungkan() {
        const d = await navigator.usb.requestDevice({ filters: [] });
        await buka(d);
        simpanSetelan({ pakai: true });
        return true;
    }

    // Printer dicolok lagi & Chrome masih mengingat izinnya → langsung tersambung tanpa memilih (printer bernomor seri).
    const pendengar = [];
    function saatTersambung(fn) { pendengar.push(fn); }
    if (dukung) navigator.usb.addEventListener('connect', async () => {
        if (await siap()) pendengar.forEach(fn => { try { fn(); } catch (e) {} });
    });

    async function kirim(bytes) {
        if (! (await siap())) throw new Error('Printer USB belum tersambung.');
        for (let i = 0; i < bytes.length; i += 4096) {
            const r = await alat.transferOut(keluar, bytes.slice(i, i + 4096));
            if (r.status !== 'ok') throw new Error('Printer menolak data (' + r.status + ').');
        }
    }

    // Kanvas → ESC/POS raster. A: GS v 0 per 24 baris (teruji) · B: sekaligus · C: ESC * 24 titik (printer lama).
    function dariKanvas(k, cara, potong) {
        const L = k.width - (k.width % 8), T = k.height;
        const data = k.getContext('2d').getImageData(0, 0, L, T).data;
        const hitam = (x, y) => { const i = (y * L + x) * 4; return data[i + 3] > 0 && data[i] + data[i + 1] + data[i + 2] < 384; };
        const lb = L / 8, out = [ESC, 0x40, ESC, 0x61, 1];
        const pita = (y0, n) => {
            out.push(GS, 0x76, 0x30, 0, lb & 255, lb >> 8, n & 255, n >> 8);
            for (let y = y0; y < y0 + n; y++) for (let bx = 0; bx < lb; bx++) {
                let v = 0;
                for (let bit = 0; bit < 8; bit++) if (hitam(bx * 8 + bit, y)) v |= 0x80 >> bit;
                out.push(v);
            }
        };
        if (cara === 'utuh') pita(0, T);
        else if (cara === 'lama') {
            out.push(ESC, 0x33, 24);
            for (let y = 0; y < T; y += 24) {
                out.push(ESC, 0x2a, 33, L & 255, L >> 8);
                for (let x = 0; x < L; x++) for (let k3 = 0; k3 < 3; k3++) {
                    let v = 0;
                    for (let bit = 0; bit < 8; bit++) { const yy = y + k3 * 8 + bit; if (yy < T && hitam(x, yy)) v |= 0x80 >> bit; }
                    out.push(v);
                }
                out.push(0x0a);
            }
            out.push(ESC, 0x32);
        } else for (let y = 0; y < T; y += 24) pita(y, Math.min(24, T - y));
        out.push(ESC, 0x64, 4);
        if (potong) out.push(GS, 0x56, 66, 0);
        return new Uint8Array(out);
    }

    async function cetakKanvas(k) {
        const s = setelan();
        await kirim(dariKanvas(k, s.cara, s.potong));
    }

    if (dukung) navigator.usb.addEventListener('disconnect', (ev) => { if (ev.device === alat) alat = null; });

    return { dukung, siap, sambungkan, cetakKanvas, setelan, simpanSetelan, saatTersambung, nama: () => alat?.productName || (alat ? 'Printer USB' : null) };
})();
</script>
