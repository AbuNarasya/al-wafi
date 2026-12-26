{{-- Tanda terima gaji tunai (tahap D): satu lembar potong per orang, tiga per halaman A4. $baris = nama & nominal. --}}
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="robots" content="noindex">
<title>Tanda Terima Gaji {{ $p->paket->namaPeriode() }}</title>
<style>
    @page { size: A4 portrait; margin: 10mm; }
    body { font-family: Arial, sans-serif; font-size: 10pt; color: #222; margin: 0; }
    .lembar { box-sizing: border-box; height: 90mm; padding: 6mm 4mm; border-bottom: 1px dashed #999; break-inside: avoid; }
    .lembaga { font-weight: bold; font-size: 11pt; }
    .judul { margin: 2mm 0 3mm; font-weight: bold; }
    table { border-collapse: collapse; width: 100%; }
    td { padding: 1mm 0; vertical-align: top; }
    .lbl { width: 32mm; color: #555; }
    .nominal { font-size: 12pt; font-weight: bold; }
    .ttd { margin-top: 5mm; text-align: center; }
    .ttd td { width: 50%; }
    .garis { padding-top: 15mm; }
    .alat { padding: 10px; background: #eef2ff; }
    @media print { .alat { display: none; } }
</style>
</head>
<body>
    <div class="alat">
        <button onclick="window.print()">Cetak</button>
        <span style="margin-left:8px;color:#555">{{ count($baris) }} tanda terima, tiga per halaman. Potong di garis putus-putus supaya penerima tidak melihat gaji rekannya.</span>
    </div>
    @foreach ($baris as $b)
        <div class="lembar">
            <div class="lembaga">{{ $lembaga['nama'] }}</div>
            <div class="judul">TANDA TERIMA GAJI TUNAI</div>
            <table>
                <tr><td class="lbl">Nama</td><td>{{ $b['nama'] }}</td></tr>
                <tr><td class="lbl">Untuk</td><td>Gaji {{ $p->paket->namaPeriode() }}, pembayaran gelombang {{ $p->gelombang }}</td></tr>
                <tr><td class="lbl">Jumlah</td><td><span class="nominal">Rp {{ number_format($b['nominal'], 0, ',', '.') }}</span><br><i>{{ ucfirst(\App\Support\Terbilang::rupiah($b['nominal'])) }}</i></td></tr>
            </table>
            <table class="ttd">
                <tr><td>Yang menyerahkan,</td><td>Tanggal ____ / ____ / ________<br>Yang menerima,</td></tr>
                <tr><td class="garis">( ____________________ )</td><td class="garis">( {{ $b['nama'] }} )</td></tr>
            </table>
        </div>
    @endforeach
</body>
</html>
