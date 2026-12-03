@php $rp = fn ($v) => number_format((float) $v, 0, ',', '.'); @endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Top-up {{ $m->nomor }}</title>
    {{-- Struk top-up kartu saldo 58 mm — gaya sama dengan struk penjualan. --}}
    <style>
        @page { size: 58mm auto; margin: 2mm; }
        body { font-family: ui-monospace, Menlo, Consolas, monospace; font-size: 11px; width: 54mm; margin: 0 auto; color: #000; }
        .tengah { text-align: center; }
        .garis { border-top: 1px dashed #000; margin: 4px 0; }
        table { width: 100%; border-collapse: collapse; }
        td { vertical-align: top; padding: 1px 0; }
        .kanan { text-align: right; white-space: nowrap; }
        .besar { font-size: 13px; font-weight: bold; }
    </style>
</head>
<body @if ($cetak) onload="window.print()" @endif>
    <div class="tengah besar">TOP-UP KARTU SALDO</div>
    <div class="tengah">{{ $m->shift?->lokasi?->nama }}</div>
    @if ($perusahaan)<div class="tengah">{{ $perusahaan->nama_perusahaan }}</div>@endif
    <div class="garis"></div>
    <div>{{ $m->nomor }}</div>
    <div>{{ $m->waktu->format('d/m/Y H:i') }} · {{ $m->pengguna?->nama }}</div>
    @if ($ulang ?? false)<div class="tengah">** CETAK ULANG {{ now()->format('d/m/Y H:i') }} **</div>@endif
    <div class="garis"></div>
    <div>{{ $m->customer?->nama_customer }}</div>
    <table>
        <tr class="besar"><td>Top-up tunai</td><td class="kanan">{{ $rp($m->nominal) }}</td></tr>
        <tr><td>Saldo sekarang</td><td class="kanan">{{ $rp($m->saldo_setelah) }}</td></tr>
    </table>
    <div class="garis"></div>
    <div class="tengah">Simpan struk ini sebagai bukti top-up.</div>
</body>
</html>
