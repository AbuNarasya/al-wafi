/**
 * PENCARIAN DI SETIAP <select> — halaman yang <body>-nya bertanda `data-cari-dropdown` (modul HRD, 27 Des 2026).
 *
 * <select> aslinya TIDAK diganti: nilai, x-model, required, onchange, dan disabled-nya tetap bekerja. Yang diganti hanya
 * daftar bawaan perambannya: klik / Enter / panah bawah membuka panel berisi kotak "Cari…". Memilih = menyetel nilai
 * <select> lalu menyiarkan `input` + `change`, persis seperti dipilih dari daftar bawaan.
 *
 * Pendengarnya di tingkat dokumen, jadi <select> yang dibuat Alpine belakangan ikut tanpa didaftarkan.
 * Mengecualikan satu dropdown: beri atribut `data-tanpa-cari`.
 */
(function () {
    let panel = null;
    let kotak;
    let daftar;
    let asal = null; // <select> yang sedang dibuka
    let sorot = -1;

    const layak = (el) => {
        const s = el instanceof Element ? el.closest('select') : null;
        return s && document.body.hasAttribute('data-cari-dropdown') && !s.multiple && s.size <= 1
            && !s.matches(':disabled') && !s.hasAttribute('data-tanpa-cari') ? s : null;
    };

    function buat() {
        panel = document.createElement('div');
        panel.className = 'fixed flex max-h-60 flex-col overflow-hidden rounded-lg border border-gray-200 bg-white shadow-xl';
        panel.style.zIndex = '70';
        kotak = document.createElement('input');
        kotak.type = 'text';
        kotak.placeholder = 'Cari…';
        kotak.autocomplete = 'off';
        kotak.setAttribute('aria-label', 'Cari pilihan');
        kotak.className = 'w-full shrink-0 border-0 border-b border-gray-200 bg-white px-3 py-2 text-sm focus:outline-none';
        daftar = document.createElement('div');
        daftar.className = 'min-h-0 flex-1 overflow-auto';
        daftar.setAttribute('role', 'listbox');
        panel.append(kotak, daftar);

        kotak.addEventListener('input', () => isi());
        kotak.addEventListener('keydown', tombol);
        // Panel duduk di luar formulirnya; kliknya jangan dibaca sebagai "klik di luar" oleh panel Alpine mana pun.
        ['click', 'mousedown', 'touchstart', 'input', 'change'].forEach((j) => panel.addEventListener(j, (e) => e.stopPropagation()));
    }

    function baris() {
        return [...daftar.querySelectorAll('[role=option]')];
    }

    function isi() {
        const cari = kotak.value.trim().toLowerCase();
        daftar.replaceChildren();
        let grup = null;
        for (const o of asal.options) {
            if (o.hidden || o.disabled || !o.text.toLowerCase().includes(cari)) continue;
            const induk = o.parentElement.tagName === 'OPTGROUP' ? o.parentElement : null;
            if (induk?.disabled) continue;
            if (induk && induk !== grup) {
                const g = document.createElement('div');
                g.className = 'px-3 py-1.5 text-xs font-semibold text-gray-500';
                g.textContent = induk.label;
                daftar.append(g);
            }
            grup = induk;
            const b = document.createElement('div');
            b.setAttribute('role', 'option');
            b.setAttribute('aria-selected', String(o.selected));
            b.className = 'cursor-pointer truncate px-3 py-1.5 text-sm hover:bg-brand-soft ' + (o.selected ? 'font-medium text-brand' : 'text-gray-700');
            b.textContent = o.text.trim() || '—';
            b.title = b.textContent;
            b.addEventListener('click', () => pilih(o));
            daftar.append(b);
        }
        const semua = baris();
        if (semua.length === 0) {
            const k = document.createElement('div');
            k.className = 'px-3 py-2 text-sm text-gray-400';
            k.textContent = 'Tidak ada hasil.';
            daftar.append(k);
        }
        sorotkan(cari ? 0 : Math.max(0, semua.findIndex((b) => b.getAttribute('aria-selected') === 'true')));
    }

    function sorotkan(i) {
        const semua = baris();
        semua[sorot]?.classList.remove('bg-brand-soft');
        sorot = semua.length ? Math.min(Math.max(i, 0), semua.length - 1) : -1;
        semua[sorot]?.classList.add('bg-brand-soft');
        semua[sorot]?.scrollIntoView({ block: 'nearest' });
    }

    function pilih(o) {
        const s = asal;
        const berubah = !o.selected;
        o.selected = true;
        tutup(true);
        if (berubah) {
            s.dispatchEvent(new Event('input', { bubbles: true }));
            s.dispatchEvent(new Event('change', { bubbles: true }));
        }
    }

    function tombol(e) {
        const langkah = { ArrowDown: 1, ArrowUp: -1 }[e.key];
        if (langkah) {
            e.preventDefault();
            sorotkan(sorot + langkah);
        } else if (e.key === 'Enter') {
            e.preventDefault();
            baris()[sorot]?.click();
        } else if (e.key === 'Escape' || e.key === 'Tab') {
            if (e.key === 'Escape') e.preventDefault();
            tutup(true);
        }
        e.stopPropagation();
    }

    /** Ditaruh di bawah dropdown-nya; pindah ke atas bila ruang bawah sempit. Lebarnya tak pernah keluar layar. */
    function posisikan() {
        if (!asal) return;
        if (!asal.isConnected) return tutup();
        const r = asal.getBoundingClientRect();
        const tepi = 8;
        const lebar = Math.min(Math.max(r.width, 224), window.innerWidth - tepi * 2);
        const bawah = window.innerHeight - r.bottom;
        const keAtas = bawah < 240 && r.top > bawah;
        Object.assign(panel.style, {
            width: `${lebar}px`,
            left: `${Math.max(tepi, Math.min(r.left, window.innerWidth - lebar - tepi))}px`,
            top: keAtas ? 'auto' : `${r.bottom + 2}px`,
            bottom: keAtas ? `${window.innerHeight - r.top + 2}px` : 'auto',
        });
    }

    function buka(s) {
        if (asal === s) return tutup(true);
        tutup();
        if (!panel) buat();
        asal = s;
        kotak.value = '';
        (s.closest('dialog') || document.body).append(panel);
        posisikan();
        isi();
        kotak.focus({ preventScroll: true });
    }

    function tutup(kembaliFokus = false) {
        if (!asal) return;
        const s = asal;
        asal = null;
        sorot = -1;
        panel.remove();
        if (kembaliFokus) s.focus({ preventScroll: true });
    }

    document.addEventListener('mousedown', (e) => {
        if (panel?.contains(e.target)) return;
        const s = e.button === 0 ? layak(e.target) : null;
        if (!s) return tutup();
        e.preventDefault();
        buka(s);
    }, true);

    // Layar sentuh: ditangkap di touchend (bukan mousedown) supaya pemilih bawaan ponsel tak sempat terbuka.
    // Jari yang bergeser berarti menggulir halaman, bukan mengetuk.
    let ketuk = null;
    document.addEventListener('touchstart', (e) => {
        const t = e.touches[0];
        ketuk = e.touches.length === 1 && layak(e.target) ? { x: t.clientX, y: t.clientY } : null;
    }, { capture: true, passive: true });
    document.addEventListener('touchend', (e) => {
        const s = ketuk && layak(e.target);
        const t = e.changedTouches[0];
        if (s && Math.hypot(t.clientX - ketuk.x, t.clientY - ketuk.y) < 10) {
            e.preventDefault();
            buka(s);
        }
        ketuk = null;
    }, { capture: true, passive: false });

    document.addEventListener('keydown', (e) => {
        if (['Enter', ' ', 'ArrowDown', 'ArrowUp', 'F4'].includes(e.key)) {
            const s = layak(e.target);
            if (s) {
                e.preventDefault();
                buka(s);
            }
        }
    }, true);

    window.addEventListener('scroll', (e) => { if (asal && !panel.contains(e.target)) posisikan(); }, true);
    window.addEventListener('resize', posisikan);
})();
