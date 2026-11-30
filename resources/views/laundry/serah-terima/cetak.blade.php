{{-- Lembar serah terima laundry — kertas termal 80 mm (area cetak 72 mm, sama dengan label kantong). 30 Nov 2026. --}}
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Serah Terima {{ $st->nomor }}</title>
    <style>
        @page { size: 72mm auto; margin: 2mm 0; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: Arial, Helvetica, sans-serif; color: #000; background: #fff; }
        .lembar { width: 72mm; margin: 0 auto; padding: 1mm 2mm; font-size: 10pt; }
        .judul { text-align: center; font-weight: 700; font-size: 12pt; }
        .tengah { text-align: center; }
        table { width: 100%; border-collapse: collapse; margin-top: 2mm; font-size: 9.5pt; }
        td { padding: .8mm .5mm; border-bottom: 1px dotted #888; vertical-align: top; }
        td.kanan { text-align: right; white-space: nowrap; }
        .garis { border-top: 1px dashed #000; margin: 2mm 0; }
        .ttd { display: flex; gap: 3mm; margin-top: 3mm; text-align: center; font-size: 9pt; }
        .ttd div { flex: 1; }
        .ttd .ruang { height: 12mm; }
        .alat { margin: 12px; font-size: 14px; }
        @media print { .alat { display: none; } }
    </style>
</head>
<body>
    <div class="alat"><button type="button" onclick="window.print()">Cetak</button></div>
    <div class="lembar">
        <div class="judul">SERAH TERIMA LAUNDRY</div>
        <div class="tengah">{{ strtoupper(\App\Support\BagianLaundry::BAGIAN[$st->bagian]['label']) }} · {{ $st->labelArah() }}</div>
        <div class="tengah" style="font-weight:700">{{ $st->nomor }}</div>
        <div class="tengah">{{ $st->dibuat_pada->timezone('Asia/Jakarta')->format('d/m/Y H:i') }}</div>
        <table>
            @foreach ($st->detail as $i => $d)
                <tr><td>{{ $i + 1 }}.</td><td>{{ $d->laundry->nomor }}<br>{{ $d->laundry->santri?->nama }}</td>
                    <td class="kanan">{{ rtrim(rtrim(number_format((float) $d->laundry->berat, 2, ',', '.'), '0'), ',') }} kg<br>{{ $d->laundry->jumlahPotong() }} pcs</td>
                    <td class="kanan">@if ($d->diterima === true) OK @elseif ($d->diterima === false) TIDAK @else [&nbsp;&nbsp;] @endif</td></tr>
            @endforeach
        </table>
        <div style="margin-top:1.5mm"><b>{{ $st->detail->count() }} kantong</b> ·
            {{ rtrim(rtrim(number_format((float) $st->detail->sum(fn ($d) => (float) $d->laundry->berat), 2, ',', '.'), '0'), ',') }} kg</div>
        @if ($st->catatan)<div>Catatan: {{ $st->catatan }}</div>@endif
        @if ($st->catatan_terima)<div>Catatan penerima: {{ $st->catatan_terima }}</div>@endif
        <div class="garis"></div>
        <div class="ttd">
            <div>Yang menyerahkan<div class="ruang"></div>{{ $st->pembuat?->nama }}</div>
            <div>Yang menerima<div class="ruang"></div>{{ $st->pemutus?->nama ?? '( .................. )' }}</div>
        </div>
    </div>
    @if (request()->boolean('cetak'))
        <script>window.addEventListener('load', () => setTimeout(() => window.print(), 200));</script>
    @endif
</body>
</html>
