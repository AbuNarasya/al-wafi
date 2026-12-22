<!DOCTYPE html>
{{-- QR link verifikasi SATU keluarga, besar di layar untuk dipindai langsung (22 Des 2026). Kartu cetak: ?cetak=1. --}}
@php $k = $kartu->first(); @endphp
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>QR Verifikasi — Keluarga {{ $k['wali']->nama }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; font-family: "Segoe UI", Arial, sans-serif; color: #111; background: #f3f4f6;
               display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 14px; padding: 20px; text-align: center; }
        .nama { font-size: 22px; font-weight: 700; }
        .anak { font-size: 15px; color: #374151; }
        .qr { background: #fff; padding: 18px; border-radius: 16px; box-shadow: 0 1px 4px rgba(0,0,0,.12); }
        .qr img { display: block; width: min(72vmin, 520px); height: min(72vmin, 520px); image-rendering: pixelated; }
        .ket { font-size: 13px; color: #4b5563; max-width: 520px; }
        .rahasia { font-weight: 700; color: #b91c1c; }
        .tombol { display: flex; gap: 10px; }
        .tombol a, .tombol button { padding: 9px 20px; border-radius: 10px; font-size: 14px; font-weight: 600; cursor: pointer; text-decoration: none; }
        .cetak { border: 0; background: #164a9e; color: #fff; }
        .tutup { border: 1px solid #d1d5db; background: #fff; color: #374151; }
    </style>
</head>
<body>
    <div>
        <div class="nama">Keluarga {{ $k['wali']->nama }}</div>
        @foreach ($k['wali']->santri as $s)
            <div class="anak">{{ $s->nama }}{{ $s->kelas ? ' — '.$s->kelas->nama : '' }}</div>
        @endforeach
    </div>
    <div class="qr"><img src="{{ $k['qr'] }}" alt="QR verifikasi keluarga {{ $k['wali']->nama }}"></div>
    <div class="ket">
        Pindai dengan kamera HP wali. Berlaku s.d. <b>{{ $k['sampai']->locale('id')->translatedFormat('j F Y') }}</b>.
        <div class="rahasia">Khusus keluarga ini — jangan dibagikan.</div>
        <div style="font-size:11px;color:#6b7280;word-break:break-all;margin-top:4px">{{ $k['url'] }}</div>
    </div>
    <div class="tombol">
        <a class="cetak" href="{{ route('wali.verifikasi.qr', ['id' => $id, 'cetak' => 1]) }}">Cetak</a>
        <button type="button" class="tutup" onclick="window.close()">Tutup</button>
    </div>
</body>
</html>