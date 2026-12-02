{{-- Label kantong laundry — kertas termal 80 mm sejak 10 Nov 2026 (dulu 58 mm; paket 1, 3 Nov 2026) — ditempel/diikat di kantong sejak diterima sampai diserahkan.
     TANPA QR sejak 10 Nov 2026 (permintaan user): cukup nomor kantong, data santri, dan rincian cucian. Pemeriksaan &
     penyerahan memakai ketik nomor/nama/NIS dan tombol Cocok manual. ?cetak=1 → langsung dicetak.
     SATU halaman untuk SATU atau BANYAK label (cetak massal dari papan, 2 Des 2026): `$label` = daftar dari
     LaundryController::dataLabel(), `$massal` = datang dari papan. Dialog cetak: satu label per halaman kertas. --}}
@php
    $pertama = $label[0];
    $jumlah = count($label);
    $papan = route('laundry.papan', $pertama['akhwat'] ? 'akhwat' : 'ikhwan');
@endphp
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $massal ? "Label {$jumlah} kantong" : 'Label '.$pertama['l']->nomor }}</title>
    <style>
        /* Kertas termal 80 mm (10 Nov 2026). Halaman = TEPAT area cetak 72 mm tanpa margin samping (30 Nov 2026):
           halaman 80 mm + margin 4 mm membuat isi bergeser dari tengah di printer ber-area cetak 576 titik (RawBT). */
        @page { size: 72mm auto; margin: 2mm 0; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: Arial, Helvetica, sans-serif; color: #000; background: #fff; }
        .label { width: 72mm; margin: 0 auto; padding: 1mm 2mm; text-align: center; }
        /* Banyak label: dipisah di layar, satu label per halaman saat dicetak lewat dialog. */
        .label + .label { margin-top: 6mm; border-top: 2px dashed #999; padding-top: 5mm; }
        @media print { .label + .label { break-before: page; page-break-before: always; margin-top: 0; border-top: 0; padding-top: 1mm; } }
        .bagian { font-size: 10pt; font-weight: 700; letter-spacing: 1px; border: 1px solid #000; display: inline-block; padding: 0 3mm; }
        .nomor { font-size: 20pt; font-weight: 700; margin-top: 1mm; letter-spacing: .3px; }
        .nama { font-size: 14pt; font-weight: 700; line-height: 1.15; }
        .kecil { font-size: 10pt; margin-top: 1mm; }
        .daftar { margin-top: 2.5mm; border-top: 1px dashed #000; padding-top: 2mm; text-align: left; }
        .daftar .judul { font-size: 10pt; font-weight: 700; text-align: center; margin-bottom: 1.5mm; }
        .daftar table { width: 100%; border-collapse: collapse; font-size: 11pt; }
        .daftar td { padding: 1mm .5mm; border-bottom: 1px dotted #888; vertical-align: top; }
        .daftar td.jml { width: 10mm; text-align: right; font-weight: 700; padding-right: 2mm; }
        .daftar td.cek { width: 7mm; text-align: center; }
        .daftar td.catatan { width: 24mm; border-left: 1px dotted #888; }
        .daftar tr.kepala td { font-size: 8pt; font-weight: 700; padding-top: 0; padding-bottom: .5mm; }
        .kode { font-size: 11pt; margin-top: 2mm; text-align: left; display: flex; align-items: flex-end; gap: 1mm; }
        .kode .garis { flex: 1; border-bottom: 1px dotted #000; height: 5mm; }
        .kotak { display: inline-block; width: 4mm; height: 4mm; border: 1px solid #000; }
        .daftar .total { font-size: 11pt; font-weight: 700; margin-top: 1.5mm; display: flex; justify-content: space-between; }
        .daftar .kosong { font-size: 10pt; text-align: center; font-style: italic; }
        .daftar td .warna { font-size: 9pt; }
        .petugas { margin-top: 2mm; font-size: 9pt; text-align: left; }
        .catatan-kantong { margin-top: 2mm; border: 1px solid #000; padding: 1mm 1.5mm; font-size: 10pt; text-align: left; white-space: pre-line; }
        .catatan-kantong b { display: block; font-size: 8pt; }
        /* Tombol layar sentuh (2 Des 2026): dulu tombol polos 83×21 px — sulit diketuk di tablet. */
        .alat { margin: 12px; font-size: 14px; }
        .alat .tombol { display: inline-block; padding: 12px 22px; border-radius: 10px; border: 0; background: #1e3a8a; color: #fff;
            font-size: 17px; font-weight: 700; text-decoration: none; cursor: pointer; margin: 0 6px 6px 0; }
        .lanjut { display: inline-block; margin: 8px 0 0 4px; padding: 10px 4px; font-size: 16px; color: #1e3a8a; }
        .alat.navigasi { margin-bottom: 0; font-size: 16px; }
        .alat.navigasi a { display: inline-block; padding: 8px 2px; color: #1e3a8a; text-decoration: none; font-weight: 600; }
        [hidden] { display: none !important; }   /* .tombol ber-display sendiri — tanpa ini atribut hidden tak berlaku */
        /* Cetak langsung ke printer USB (2 Des 2026). */
        .alat .tombol.usb { background: #047857; }
        .alat .usb-atur { margin-top: 8px; font-size: 13px; color: #374151; }
        .alat .usb-atur summary { cursor: pointer; color: #1e3a8a; padding: 6px 0; }
        .alat .usb-atur select, .alat .usb-atur button { font-size: 14px; padding: 6px 8px; margin: 4px 6px 4px 0; }
        .alat .pesan-usb { margin-top: 8px; font-size: 14px; font-weight: 700; }
        .alat .tanya-cetak { margin-top: 10px; padding: 10px 12px; border-radius: 10px; background: #fef3c7; font-size: 15px; }
        .alat .tanya-cetak b { display: block; margin-bottom: 8px; }
        .alat .tombol.abu { background: #6b7280; }
        @media print { .alat { display: none; } }
    </style>
</head>
<body>
    {{-- Jalan pulang (2 Des 2026): halaman ini tanpa menu, dan aplikasi ERP terpasang tak punya tombol kembali peramban. --}}
    <div class="alat navigasi">
        @unless ($massal)<a href="{{ route('laundry.show', $pertama['l']->id) }}">&larr; Detail kantong</a> · @endunless
        <a href="{{ $papan }}">{{ $massal ? '← ' : '' }}Papan Laundry</a>
        @if ($massal) <span style="color:#6b7280;font-weight:400"> · {{ $jumlah }} label</span>@endif
    </div>
    {{-- "Cetak" memuat ULANG halaman dengan ?cetak=1 (2 Des 2026): Chrome Android diam-diam mengabaikan dialog cetak
         yang dipanggil berulang dari halaman yang sama (sesudah dialog otomatis ditutup), sehingga tombol terasa mati. --}}
    <div class="alat"><a class="tombol" href="{{ request()->fullUrlWithQuery(['cetak' => 1, 'ulang' => now()->timestamp]) }}">{{ $massal ? "Cetak {$jumlah} label" : 'Cetak label' }}</a>
        {{-- Cetak LANGSUNG ke printer USB (WebUSB, 2 Des 2026): label digambar ulang di kanvas lalu dikirim sebagai gambar.
             Tombol & pengaturan hanya tampil di peramban yang mendukung (Chrome / aplikasi ERP terpasang di Android). --}}
        <button type="button" class="tombol usb" id="usbCetak" hidden>{{ $massal ? "Cetak {$jumlah} label langsung (USB)" : 'Cetak langsung (USB)' }}</button>
        {{-- Tablet yang memakai printer USB tapi printernya terputus (kabel dicabut → izin USB hilang): satu ketukan
             menyambung ulang lalu langsung mencetak, tanpa membuka Pengaturan (2 Des 2026). --}}
        <button type="button" class="tombol usb" id="usbUlang" hidden>Sambungkan ulang &amp; cetak (USB)</button>
        {{-- Datang dari "Sekalian periksa & cetak label" di penerimaan (1 Des 2026). --}}
        @if (! $massal && request()->boolean('lanjut'))
            <a href="{{ route('laundry.terima') }}" class="lanjut">&larr; Terima cucian berikutnya</a>
        @endif
        <div class="pesan-usb" id="usbPesan" hidden></div>
        {{-- Sesudah dialog cetak ditutup (2 Des 2026, keputusan user B): Chrome tak memberi tahu apakah benar dicetak,
             jadi petugas yang menjawab — baru dicatat sebagai sudah dicetak bila "Ya". --}}
        <div class="tanya-cetak" id="tanyaCetak" hidden>
            <b>{{ $massal ? "Ke-{$jumlah} label itu" : 'Labelnya' }} sudah tercetak?</b>
            <button type="button" class="tombol" id="cetakYa">Ya, sudah</button>
            <button type="button" class="tombol abu" id="cetakBelum">Belum</button>
        </div>
        <details class="usb-atur" id="usbAtur" hidden>
            <summary>Pengaturan printer USB — <span id="usbStatus">belum tersambung</span></summary>
            <button type="button" id="usbSambung">Sambungkan printer USB</button>
            <label>Lebar <select id="usbLebar"><option value="512">512 titik (printer 80 mm umum)</option><option value="576">576 titik</option><option value="384">384 titik (58 mm)</option></select></label>
            <label>Cara <select id="usbCara"><option value="potong">A · per potongan</option><option value="utuh">B · sekaligus</option><option value="lama">C · cara lama</option></select></label>
            <label><input type="checkbox" id="usbPotong"> Potong kertas</label>
            <label><input type="checkbox" id="usbPakai"> Pakai printer USB di tablet ini (bila terputus, tak membuka dialog cetak)</label>
        </details>
    </div>

    @foreach ($label as $x)
        @php $l = $x['l']; $s = $l->santri; @endphp
        <div class="label">
            <span class="bagian">LAUNDRY {{ $x['akhwat'] ? 'AKHWAT' : 'IKHWAN' }}</span>
            <div class="nomor">{{ $l->nomor }}</div>
            <div class="nama" style="margin-top:1.5mm">{{ $s?->nama }}</div>
            <div class="kecil">{{ $s?->nis }}{{ $s?->kelas ? ' · '.$s->kelas->nama : ($s?->jenjang ? ' · '.$s->jenjang->nama : '') }}</div>
            <div class="kecil">Diterima {{ $l->diterima_pada?->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} · {{ rtrim(rtrim(number_format((float) ($l->berat_terima ?? $l->berat), 2, ',', '.'), '0'), ',') }} kg</div>
            {{-- Diisi tangan oleh petugas (30 Nov 2026). --}}
            <div class="kode">Kode : <span class="garis"></span></div>

            {{-- Daftar cucian (10 Nov 2026): alat cek saat packing cucian yang sudah selesai. Daftarnya baru ada sesudah
                 meja Pemeriksaan — label yang dicetak saat penerimaan memberi tahu hal itu. --}}
            <div class="daftar">
                @if ($l->item->isNotEmpty())
                    <div class="judul">DAFTAR CUCIAN{{ $l->diperiksa_pada ? ' · '.rtrim(rtrim(number_format((float) $l->berat, 2, ',', '.'), '0'), ',').' kg' : '' }}</div>
                    {{-- Kolom Catatan khusus (30 Nov 2026): kosong, ditulis tangan saat cek packing. --}}
                    <table>
                        <tr class="kepala"><td class="jml"></td><td></td><td class="cek">Cek</td><td class="catatan">Catatan khusus</td></tr>
                        @foreach ($l->item as $it)
                            <tr><td class="jml">{{ $it->jumlah }}</td><td>{{ $it->nama_pakaian }}@if (filled($it->warna))<span class="warna"> · {{ $it->warna }}</span>@endif</td><td class="cek"><span class="kotak"></span></td><td class="catatan"></td></tr>
                        @endforeach
                    </table>
                    <div class="total"><span>Total</span><span>{{ $l->jumlahPotong() }} potong</span></div>
                @else
                    <div class="kosong">Daftar cucian diisi di meja Pemeriksaan — cetak ulang label sesudahnya untuk cek packing.</div>
                @endif
            </div>
            @if ($x['penerima'] || $x['pemeriksa'])
                <div class="petugas">Terima: {{ $x['penerima'] ?? '—' }} · Periksa: {{ $x['pemeriksa'] ?? '—' }}</div>
            @endif
            {{-- Catatan kantong (1 Des 2026): dari penerimaan & meja Pemeriksaan — dulu tersimpan tapi tak tercetak. --}}
            @if (filled($l->catatan))
                <div class="catatan-kantong"><b>CATATAN</b>{{ $l->catatan }}</div>
            @endif
        </div>
    @endforeach

    @include('partials.printer-usb-js')
    <script>
    (() => {
        const DAFTAR = @js(array_column($label, 'isi')), $ = (id) => document.getElementById(id);
        const otomatis = @js(request()->boolean('cetak'));

        // Tombol KEMBALI perangkat (◀ Android) → Papan Laundry bagian santri ini (2 Des 2026, permintaan user): halaman
        // label tanpa menu, dan di aplikasi terpasang tombol kembali dulu keluar / balik ke formulir. CloseWatcher
        // (Chrome 120+) memang menangkap tombol kembali; Chrome lama → entri riwayat tambahan + popstate.
        const papan = @js($papan);
        if ('CloseWatcher' in window) {
            new CloseWatcher().onclose = () => location.replace(papan);
        } else {
            history.pushState({ label: true }, '');
            window.addEventListener('popstate', () => location.replace(papan));
        }

        // Satu label → kanvas selebar kertas printer (skala dari tata letak 576 titik).
        function gambarLabel(D, L) {
            const s = L / 576, k = document.createElement('canvas'); k.width = L; k.height = 3000;
            const g = k.getContext('2d'), px = (n) => Math.round(n * s), kiri = px(10), kanan = L - px(10);
            g.fillStyle = '#fff'; g.fillRect(0, 0, L, k.height); g.fillStyle = '#000'; g.strokeStyle = '#000';
            // Garis titik-titik dari kotak HITAM PEKAT yang pas di petak piksel (2 Des 2026): garis 1 px berantialias jadi
            // abu-abu dan hilang saat diubah ke hitam-putih — dulu pemisah baris & kolom Catatan khusus tak tercetak.
            const titikDatar = (x1, y0, x2, tebal = 2) => { y0 = Math.round(y0); for (let x = Math.round(x1); x < x2; x += 7) g.fillRect(x, y0, Math.min(4, x2 - x), tebal); };
            const titikTegak = (x0, y1, y2) => { x0 = Math.round(x0); for (let yy = Math.round(y1); yy < y2; yy += 7) g.fillRect(x0, yy, 2, Math.min(4, y2 - yy)); };
            const huruf = (uk, tebal) => { g.font = `${tebal ? 'bold ' : ''}${px(uk)}px Arial, Roboto, sans-serif`; };
            // Huruf mengecil sampai muat satu baris (nomor & nama panjang).
            const pas = (t, uk, tebal, lebar) => { let u = uk; huruf(u, tebal); while (u > 14 && g.measureText(t).width > lebar) { u -= 2; huruf(u, tebal); } return u; };
            const bungkus = (t, lebar) => {
                const hasil = [];
                for (const par of String(t).split('\n')) {
                    let baris = '';
                    for (const kata of par.split(' ')) {
                        const coba = baris ? baris + ' ' + kata : kata;
                        if (g.measureText(coba).width > lebar && baris) { hasil.push(baris); baris = kata; } else baris = coba;
                    }
                    hasil.push(baris);
                }
                return hasil;
            };
            let y = px(6);
            g.textAlign = 'center'; g.textBaseline = 'top';
            huruf(22, true); const wb = g.measureText(D.bagian).width + px(24);
            g.lineWidth = Math.max(2, px(2)); g.strokeRect((L - wb) / 2, y, wb, px(32)); g.fillText(D.bagian, L / 2, y + px(5)); y += px(40);
            const uN = pas(D.nomor, 60, true, kanan - kiri); g.fillText(D.nomor, L / 2, y); y += px(uN + 6);
            const uM = pas(D.nama, 38, true, kanan - kiri); g.fillText(D.nama, L / 2, y); y += px(uM + 8);
            huruf(22, false);
            if (D.sub) { g.fillText(D.sub, L / 2, y); y += px(28); }
            g.fillText(D.diterima, L / 2, y); y += px(36);
            g.textAlign = 'left'; huruf(24, false); g.fillText('Kode :', kiri, y);
            const xk = kiri + g.measureText('Kode : ').width;
            titikDatar(xk, y + px(26), kanan); y += px(40);
            titikDatar(kiri, y, kanan); y += px(10);

            if (D.item.length) {
                g.textAlign = 'center'; huruf(22, true); g.fillText(D.judul, L / 2, y); y += px(32);
                const xJml = kiri + px(44), xCek = kanan - px(168), xCat = kanan - px(128);
                g.textAlign = 'left'; huruf(15, true); g.fillText('Cek', xCek - px(4), y); g.fillText('Catatan khusus', xCat + px(6), y); y += px(22);
                for (const it of D.item) {
                    huruf(24, false); const baris = bungkus(it.nama, xCek - xJml - px(14)); const tinggi = Math.max(1, baris.length) * px(28) + px(8);
                    huruf(24, true); g.textAlign = 'right'; g.fillText(String(it.n), xJml, y + px(4));
                    huruf(24, false); g.textAlign = 'left'; baris.forEach((b, i) => g.fillText(b, xJml + px(10), y + px(4) + i * px(28)));
                    g.lineWidth = Math.max(2, px(2)); g.strokeRect(xCek, y + px(6), px(22), px(22));
                    titikTegak(xCat, y, y + tinggi);
                    titikDatar(kiri, y + tinggi - 1, kanan);
                    y += tinggi;
                }
                y += px(8); huruf(24, true); g.textAlign = 'left'; g.fillText('Total', kiri, y);
                g.textAlign = 'right'; g.fillText(D.potong + ' potong', kanan, y); y += px(36);
            } else {
                g.textAlign = 'center'; huruf(20, false); g.font = 'italic ' + g.font;
                for (const b of bungkus(D.kosong, kanan - kiri)) { g.fillText(b, L / 2, y); y += px(26); }
                y += px(6);
            }
            g.textAlign = 'left';
            if (D.petugas) { huruf(20, false); for (const b of bungkus(D.petugas, kanan - kiri)) { g.fillText(b, kiri, y); y += px(26); } y += px(4); }
            if (D.catatan) {
                huruf(22, false); const baris = bungkus(D.catatan, kanan - kiri - px(16)); const tinggi = px(30) + baris.length * px(28) + px(8);
                g.lineWidth = Math.max(2, px(2)); g.strokeRect(kiri, y, kanan - kiri, tinggi);
                huruf(16, true); g.fillText('CATATAN', kiri + px(8), y + px(6));
                huruf(22, false); baris.forEach((b, i) => g.fillText(b, kiri + px(8), y + px(30) + i * px(28)));
                y += tinggi + px(6);
            }
            // Potong kanvas setinggi isi (kelipatan 8).
            const T = Math.ceil((y + px(10)) / 8) * 8, h = document.createElement('canvas'); h.width = L; h.height = T;
            h.getContext('2d').drawImage(k, 0, 0); return h;
        }

        window.gambarLabelLaundry = (L, i = 0) => gambarLabel(DAFTAR[i], L);   // untuk pratinjau/diagnosis dari konsol
        // Status cetak label (2 Des 2026): dicatat di server — USB per label terkirim, dialog sesudah dijawab "Ya".
        const alamatTanda = @js(route('laundry.label_dicetak')), token = @js(csrf_token());
        async function tandai(ids) {
            try {
                await fetch(alamatTanda, { method: 'POST', credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token },
                    body: JSON.stringify({ id: ids }) });
            } catch (e) { /* gagal mencatat tak menggagalkan cetak */ }
        }
        window.addEventListener('afterprint', () => { $('tanyaCetak').hidden = false; });
        $('cetakYa').onclick = async () => {
            await tandai(DAFTAR.map(d => d.id));
            $('tanyaCetak').hidden = true;
            $('usbPesan').hidden = false; $('usbPesan').style.color = '#047857';
            $('usbPesan').textContent = DAFTAR.length > 1 ? `${DAFTAR.length} label dicatat sudah dicetak.` : 'Label dicatat sudah dicetak.';
        };
        $('cetakBelum').onclick = () => { $('tanyaCetak').hidden = true; };

        const P = window.PrinterUsb;
        const pesan = (t, ok) => { $('usbPesan').hidden = false; $('usbPesan').textContent = t; $('usbPesan').style.color = ok ? '#047857' : '#b91c1c'; };
        const status = () => { $('usbStatus').textContent = P.nama() ? 'tersambung: ' + P.nama() : 'belum tersambung'; };

        // Cetak SEMUA label berurutan (satu label = satu potongan kertas). Gagal di tengah → berhenti & beri tahu urutan
        // yang sudah keluar, supaya petugas tak mencetak ganda yang sudah ada.
        let sudah = 0;
        async function cetakUsb() {
            $('usbCetak').disabled = $('usbUlang').disabled = true;
            try {
                for (let i = sudah; i < DAFTAR.length; i++) {
                    if (DAFTAR.length > 1) pesan(`Mencetak ${i + 1} dari ${DAFTAR.length}…`, true);
                    await P.cetakKanvas(gambarLabel(DAFTAR[i], P.setelan().lebar));
                    tandai([DAFTAR[i].id]);   // per label yang benar-benar terkirim — gagal di tengah tetap akurat
                    sudah = i + 1;
                }
                pesan(DAFTAR.length > 1 ? `${DAFTAR.length} label tercetak ke printer USB.` : 'Tercetak ke printer USB.', true);
                sudah = 0;   // cetak lagi = dari awal
                tandaiPemakai();
                return true;
            } catch (e) {
                pesan(`Gagal cetak USB${DAFTAR.length > 1 ? ` (${sudah} dari ${DAFTAR.length} sudah keluar; ketuk lagi untuk melanjutkan sisanya)` : ''}: ` + e.message, false);
                return false;
            } finally { $('usbCetak').disabled = $('usbUlang').disabled = false; status(); }
        }

        if (! P.dukung) {
            // Peramban tanpa WebUSB: perilaku lama (dialog cetak).
            if (otomatis) window.addEventListener('load', () => setTimeout(() => window.print(), 200));
            return;
        }
        $('usbAtur').hidden = false;
        const st = P.setelan();
        $('usbLebar').value = st.lebar; $('usbCara').value = st.cara; $('usbPotong').checked = st.potong;
        $('usbLebar').onchange = () => P.simpanSetelan({ lebar: parseInt($('usbLebar').value, 10) });
        $('usbCara').onchange = () => P.simpanSetelan({ cara: $('usbCara').value });
        $('usbPotong').onchange = () => P.simpanSetelan({ potong: $('usbPotong').checked });
        $('usbPakai').checked = st.pakai;
        $('usbPakai').onchange = () => { P.simpanSetelan({ pakai: $('usbPakai').checked }); tampil(!! P.nama()); };

        // Tablet yang sudah memakai printer USB tercatat sendiri (2 Des 2026) — dulu hanya lewat tombol Sambungkan di
        // Pengaturan, sehingga tablet yang tersambung sebelum fitur ini tetap jatuh ke dialog PDF saat kabel dicabut.
        // Centang yang SENGAJA dimatikan petugas (pakai=false tersimpan) tidak ditimpa.
        function tandaiPemakai() {
            if (P.setelan().pakaiDiatur) return;
            P.simpanSetelan({ pakai: true });
            $('usbPakai').checked = true;
        }

        // Tombol menurut keadaan: tersambung → "Cetak langsung"; tablet pemakai USB tapi terputus → "Sambungkan ulang & cetak".
        let belumTercetak = otomatis;
        function tampil(tersambung) {
            status();
            $('usbCetak').hidden = ! tersambung;
            $('usbUlang').hidden = tersambung || ! P.setelan().pakai;
        }
        const galatSambung = (e) => pesan(e.name === 'NotFoundError'
            ? 'Tidak ada printer yang dipilih — periksa kabel OTG terpasang & printer menyala.' : 'Gagal menyambung: ' + e.message, false);
        $('usbSambung').onclick = async () => {
            try { await P.sambungkan(); $('usbPakai').checked = true; pesan('Printer USB tersambung.', true); } catch (e) { galatSambung(e); }
            tampil(!! P.nama());
        };
        $('usbUlang').onclick = async () => {
            try { await P.sambungkan(); } catch (e) { galatSambung(e); tampil(false); return; }
            tampil(true);
            if (await cetakUsb()) belumTercetak = false;
        };
        $('usbCetak').onclick = async () => { if (await cetakUsb()) belumTercetak = false; };

        // Printer dicolok lagi & izinnya masih diingat Chrome → tersambung sendiri; label yang menunggu langsung tercetak.
        P.saatTersambung(async () => {
            tampil(true);
            if (belumTercetak && await cetakUsb()) belumTercetak = false;
        });

        // ?cetak=1: tersambung → cetak USB. Tablet pemakai USB tapi terputus → JANGAN buka dialog PDF, tunggu tombol
        // "Sambungkan ulang & cetak". Tablet lain → dialog cetak biasa (RawBT / printer Bluetooth).
        P.siap().then(async (ok) => {
            if (ok) tandaiPemakai();
            tampil(ok);
            if (! otomatis) return;
            if (ok && await cetakUsb()) { belumTercetak = false; return; }
            if (P.setelan().pakai) {
                pesan('Printer USB belum tersambung — colokkan kabelnya, lalu ketuk "Sambungkan ulang & cetak".', false);
                return;
            }
            setTimeout(() => window.print(), 200);
        });
    })();
    </script>
</body>
</html>
