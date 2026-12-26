{{-- Slip gaji (HRD Fase 8) — satu berkas untuk halaman cetak peramban & PDF (dompdf). $slip = list LaporanGaji::dataSlip(). --}}
@php $rp = fn ($n) => 'Rp '.number_format((float) $n, 0, ',', '.'); @endphp
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="robots" content="noindex">
<title>Slip Gaji</title>
<style>
    @page { size: A5 portrait; margin: 10mm; }
    body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 8.5pt; color: #222; margin: 0; }
    .slip { page-break-after: always; position: relative; }
    .slip:last-child { page-break-after: auto; }
    table { border-collapse: collapse; width: 100%; }
    .kepala td { vertical-align: middle; }
    .kepala img { width: 34px; height: 34px; }
    .lembaga { font-weight: bold; font-size: 10pt; }
    .kecil { font-size: 7.5pt; color: #666; }
    .judul { margin: 8px 0 6px; padding: 4px 6px; background: #f2f2f2; font-weight: bold; font-size: 10pt; }
    .id td { padding: 1px 0; vertical-align: top; }
    .id .lbl { width: 80px; color: #555; }
    .rinci { margin-top: 6px; }
    .rinci th { text-align: left; border-bottom: 1px solid #999; padding: 3px 0; font-size: 8pt; }
    .rinci td { padding: 2px 0; }
    .kanan { text-align: right; }
    .sub td { border-top: 1px solid #ccc; font-weight: bold; padding-top: 3px; }
    .bersih { margin-top: 8px; padding: 6px; border: 1.5px solid #1b4f9c; font-size: 11pt; font-weight: bold; }
    .draf { position: absolute; top: 120px; left: 40px; font-size: 54pt; color: rgba(200, 0, 0, .15); transform: rotate(-25deg); font-weight: bold; }
    .alat { padding: 10px; background: #eef2ff; font-family: Arial, sans-serif; font-size: 10pt; }
    @media print { .alat { display: none; } }
</style>
</head>
<body>
    @unless ($pdf)
        <div class="alat">
            <button onclick="window.print()">Cetak</button>
            <span style="margin-left:8px;color:#555">{{ count($slip) }} slip · satu slip per halaman (A5). Tutup tab ini setelah mencetak.</span>
        </div>
    @endunless
    @foreach ($slip as $d)
        <div class="slip">
            @unless ($d['final'])<div class="draf">DRAF</div>@endunless
            <table class="kepala">
                <tr>
                    @if ($lembaga['logo'])<td style="width:42px"><img src="{{ $lembaga['logo'] }}" alt=""></td>@endif
                    <td><div class="lembaga">{{ $lembaga['nama'] }}</div>@if ($lembaga['alamat'])<div class="kecil">{{ $lembaga['alamat'] }}</div>@endif</td>
                </tr>
            </table>
            <div class="judul">SLIP GAJI — {{ strtoupper($d['periode']) }}</div>
            <table class="id">
                <tr><td class="lbl">Nama</td><td>{{ $d['nama'] }} <span class="kecil">({{ $d['kode'] }})</span></td></tr>
                @if ($d['jabatan'])<tr><td class="lbl">Jabatan</td><td>{{ $d['jabatan'] }}</td></tr>@endif
                <tr><td class="lbl">Bagian</td><td>{{ $d['bagian'] ?? '—' }}{{ $d['unit'] ? ' · '.$d['unit'] : '' }}</td></tr>
                <tr><td class="lbl">Status PTKP</td><td>{{ $d['ptkp'] ?? '—' }}</td></tr>
            </table>

            <table class="rinci">
                <tr><th colspan="2">Pendapatan</th></tr>
                @foreach ($d['pendapatan'] as [$nama, $n])
                    <tr><td>{{ $nama }}</td><td class="kanan">{{ $rp($n) }}</td></tr>
                @endforeach
                <tr class="sub"><td>Jumlah pendapatan</td><td class="kanan">{{ $rp($d['total_pendapatan']) }}</td></tr>
            </table>
            <table class="rinci">
                <tr><th colspan="2">Potongan</th></tr>
                @forelse ($d['potongan'] as [$nama, $n])
                    <tr><td>{{ $nama }}</td><td class="kanan">{{ $rp($n) }}</td></tr>
                @empty
                    <tr><td colspan="2" class="kecil">Tidak ada potongan.</td></tr>
                @endforelse
                <tr class="sub"><td>Jumlah potongan</td><td class="kanan">{{ $rp($d['total_potongan']) }}</td></tr>
            </table>

            <table class="bersih"><tr><td>Gaji bersih diterima</td><td class="kanan">{{ $rp($d['bersih']) }}</td></tr></table>
            <p class="kecil" style="margin-top:6px">
                @foreach ($d['bayar']['daftar'] as $b)
                    Dibayar {{ $b['tanggal'] }} {{ $b['metode'] === 'tunai' ? 'tunai' : 'lewat transfer' }}: {{ $rp($b['nominal']) }}.<br>
                @endforeach
                @if ($d['bayar']['daftar'] && $d['bayar']['sisa'] > 0)<b>Sisa yang belum dibayar: {{ $rp($d['bayar']['sisa']) }}.</b><br>@endif
                @if ($d['rekening'] && collect($d['bayar']['daftar'])->doesntContain('metode', 'tunai'))Rekening tujuan: {{ $d['rekening'] }}.<br>@endif
                Iuran BPJS yang ditanggung yayasan bulan ini: {{ $rp($d['bpjs_yayasan']) }} (tidak dipotong dari gaji).<br>
                Dokumen ini rahasia dan dibuat oleh sistem — tidak memerlukan tanda tangan.
            </p>
        </div>
    @endforeach
</body>
</html>
