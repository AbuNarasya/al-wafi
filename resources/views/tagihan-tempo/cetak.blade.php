@php
    $rp = fn ($v) => 'Rp '.number_format((float) $v, 0, ',', '.');
    $angka = fn ($v) => rtrim(rtrim(number_format((float) $v, 4, ',', '.'), '0'), ',');
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Tagihan {{ $t->nomor }}</title>
    {{-- Lembar tagihan A4 — gaya ditulis di sini supaya utuh saat dicetak. --}}
    <style>
        @page { size: A4; margin: 15mm; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 12px; color: #000; }
        h1 { font-size: 18px; margin: 0 0 4px; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th, td { border: 1px solid #999; padding: 4px 6px; vertical-align: top; text-align: left; }
        th { background: #eee; }
        .kanan { text-align: right; white-space: nowrap; }
        .ringkas td { border: none; padding: 2px 6px 2px 0; }
        .ttd { margin-top: 40px; display: flex; justify-content: space-between; text-align: center; }
        .ttd div { width: 40%; }
        @media print { .tombol { display: none; } }
    </style>
</head>
<body>
    <button class="tombol" onclick="window.print()">Cetak</button>
    <h1>TAGIHAN BELANJA TEMPO</h1>
    <div>{{ $perusahaan?->nama_perusahaan }}{{ $perusahaan?->alamat ? ' — '.$perusahaan->alamat : '' }}</div>
    <table class="ringkas">
        <tr><td>Nomor</td><td>: <b>{{ $t->nomor }}</b></td><td>Kepada</td><td>: <b>{{ $t->customer?->nama_customer }}</b></td></tr>
        <tr><td>Tanggal</td><td>: {{ $t->tanggal->format('d/m/Y') }}</td><td>Bulan</td><td>: {{ $t->periode->translatedFormat('F Y') }}</td></tr>
        <tr><td>Jatuh tempo</td><td>: {{ $t->jatuh_tempo?->format('d/m/Y') ?? '—' }}</td><td>Status</td><td>: {{ \App\Models\TagihanTempo::STATUS[$t->status] }}</td></tr>
    </table>

    <table>
        <thead><tr><th>No. struk</th><th>Tanggal</th><th>Diambil oleh</th><th>Barang</th><th class="kanan">Jumlah</th></tr></thead>
        <tbody>
            @foreach ($t->struk as $j)
                <tr>
                    <td>{{ $j->nomor }}</td>
                    <td>{{ $j->waktu->format('d/m/Y H:i') }}</td>
                    <td>{{ $j->nama_pengambil }}</td>
                    <td>@foreach ($j->details as $d)<div>{{ $angka($d->kuantiti_input) }} {{ $d->satuan }} {{ $d->persediaan?->nama_persediaan }} — {{ $rp($d->total) }}</div>@endforeach</td>
                    <td class="kanan">{{ $rp($j->total) }}
                        @if ($j->retur->sum('total') > 0)<div>retur −{{ $rp($j->retur->sum('total')) }}</div>@endif</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr><th colspan="4" class="kanan">Total tagihan</th><th class="kanan">{{ $rp($t->total) }}</th></tr>
            @if ((float) $t->terbayar > 0)
                <tr><th colspan="4" class="kanan">Sudah dibayar</th><th class="kanan">{{ $rp($t->terbayar) }}</th></tr>
                <tr><th colspan="4" class="kanan">Sisa</th><th class="kanan">{{ $rp($t->sisa()) }}</th></tr>
            @endif
        </tfoot>
    </table>

    <div class="ttd">
        <div>Penerima tagihan<br><br><br><br>( ............................ )</div>
        <div>Hormat kami,<br><br><br><br>( ............................ )</div>
    </div>
</body>
</html>
