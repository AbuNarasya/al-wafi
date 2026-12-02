{{-- Label kantong laundry — kertas termal 80 mm sejak 10 Nov 2026 (dulu 58 mm; paket 1, 3 Nov 2026) — ditempel/diikat di kantong sejak diterima sampai diserahkan.
     TANPA QR sejak 10 Nov 2026 (permintaan user): cukup nomor kantong, data santri, dan rincian cucian. Pemeriksaan &
     penyerahan memakai ketik nomor/nama/NIS dan tombol Cocok manual. ?cetak=1 → dialog cetak terbuka sendiri. --}}
@php
    $s = $l->santri;
    $akhwat = \App\Support\BagianLaundry::dariJk($s?->jenis_kelamin) === 'akhwat';
@endphp
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Label {{ $l->nomor }}</title>
    <style>
        /* Kertas termal 80 mm (10 Nov 2026). Halaman = TEPAT area cetak 72 mm tanpa margin samping (30 Nov 2026):
           halaman 80 mm + margin 4 mm membuat isi bergeser dari tengah di printer ber-area cetak 576 titik (RawBT). */
        @page { size: 72mm auto; margin: 2mm 0; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: Arial, Helvetica, sans-serif; color: #000; background: #fff; }
        .label { width: 72mm; margin: 0 auto; padding: 1mm 2mm; text-align: center; }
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
        /* Tombol layar sentuh (2 Des 2026): dulu tombol polos 83×21 px — sulit diketuk di tablet. */
        .alat .tombol { display: inline-block; padding: 12px 22px; border-radius: 10px; border: 0; background: #1e3a8a; color: #fff;
            font-size: 17px; font-weight: 700; text-decoration: none; cursor: pointer; }
        .lanjut { display: inline-block; margin: 8px 0 0 4px; padding: 10px 4px; font-size: 16px; color: #1e3a8a; }
        .petugas { margin-top: 2mm; font-size: 9pt; text-align: left; }
        .catatan-kantong { margin-top: 2mm; border: 1px solid #000; padding: 1mm 1.5mm; font-size: 10pt; text-align: left; white-space: pre-line; }
        .catatan-kantong b { display: block; font-size: 8pt; }
        .alat { margin: 12px; font-size: 14px; }
        @media print { .alat { display: none; } }
    </style>
</head>
<body>
    {{-- "Cetak label" memuat ULANG halaman dengan ?cetak=1 (2 Des 2026): Chrome Android diam-diam mengabaikan dialog cetak
         yang dipanggil berulang dari halaman yang sama (sesudah dialog otomatis ditutup), sehingga tombol terasa mati. --}}
    <div class="alat"><a class="tombol" href="{{ request()->fullUrlWithQuery(['cetak' => 1, 'ulang' => now()->timestamp]) }}">Cetak label</a>
        {{-- Datang dari "Sekalian periksa & cetak label" di penerimaan (1 Des 2026). --}}
        @if (request()->boolean('lanjut'))
            <a href="{{ route('laundry.terima') }}" class="lanjut">&larr; Terima cucian berikutnya</a>
        @endif
    </div>
    <div class="label">
        <span class="bagian">LAUNDRY {{ $akhwat ? 'AKHWAT' : 'IKHWAN' }}</span>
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
        @if ($penerima || $pemeriksa)
            <div class="petugas">Terima: {{ $penerima ?? '—' }} · Periksa: {{ $pemeriksa ?? '—' }}</div>
        @endif
        {{-- Catatan kantong (1 Des 2026): dari penerimaan & meja Pemeriksaan — dulu tersimpan tapi tak tercetak. --}}
        @if (filled($l->catatan))
            <div class="catatan-kantong"><b>CATATAN</b>{{ $l->catatan }}</div>
        @endif
    </div>
    @if (request()->boolean('cetak'))
        <script>window.addEventListener('load', () => setTimeout(() => window.print(), 200));</script>
    @endif
</body>
</html>
