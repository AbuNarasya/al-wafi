<!DOCTYPE html>
{{-- Kartu QR link verifikasi data wali (21 Des 2026) — halaman cetak mandiri, 8 kartu per A4 untuk dipotong. --}}
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Kartu QR Verifikasi Data Wali ({{ $kartu->count() }})</title>
    <style>
        @page { size: A4; margin: 8mm; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: "Segoe UI", Arial, sans-serif; color: #111; background: #f3f4f6; }
        .alat { position: sticky; top: 0; display: flex; gap: 12px; align-items: center; justify-content: space-between; padding: 10px 16px; background: #fff; border-bottom: 1px solid #ddd; font-size: 13px; }
        .alat button { padding: 7px 16px; border: 0; border-radius: 8px; background: #164a9e; color: #fff; font-weight: 600; cursor: pointer; }
        .lembar { display: grid; grid-template-columns: repeat(2, 1fr); gap: 0; width: 194mm; margin: 12px auto; background: #fff; }
        .kartu { height: 69mm; padding: 5mm; border: 1px dashed #9ca3af; display: flex; gap: 4mm; page-break-inside: avoid; break-inside: avoid; }
        .kartu img { width: 38mm; height: 38mm; image-rendering: pixelated; flex-shrink: 0; }
        .isi { min-width: 0; display: flex; flex-direction: column; font-size: 10.5px; line-height: 1.35; }
        .lembaga { font-size: 9px; text-transform: uppercase; letter-spacing: .05em; color: #555; }
        .judul { font-size: 12.5px; font-weight: 700; margin: 1mm 0 2mm; }
        .nama { font-size: 12px; font-weight: 700; }
        .anak { color: #333; margin-top: .5mm; }
        .petunjuk { margin-top: auto; color: #333; }
        .rahasia { margin-top: 1.5mm; font-weight: 700; color: #b91c1c; font-size: 9.5px; }
        .tautan { font-size: 7px; color: #666; word-break: break-all; margin-top: 1mm; }
        @media print { body { background: #fff; } .alat { display: none; } .lembar { margin: 0 auto; } }
    </style>
</head>
<body>
    <div class="alat">
        <span><b>{{ $kartu->count() }}</b> kartu QR verifikasi data wali &middot; potong di garis putus-putus, serahkan dalam amplop hanya kepada wali yang bersangkutan.</span>
        <button type="button" onclick="window.print()">Cetak</button>
    </div>
    <div class="lembar">
        @foreach ($kartu as $k)
            <div class="kartu">
                <div style="display:flex;flex-direction:column;align-items:center">
                    <img src="{{ $k['qr'] }}" alt="QR verifikasi keluarga {{ $k['wali']->nama }}">
                    <div style="font-size:9px;margin-top:1mm;text-align:center">Berlaku s.d.<br><b>{{ $k['sampai']->locale('id')->translatedFormat('j F Y') }}</b></div>
                </div>
                <div class="isi">
                    <div class="lembaga">{{ $lembaga }}</div>
                    <div class="judul">Verifikasi Data Keluarga</div>
                    <div class="nama">Keluarga {{ $k['wali']->nama }}</div>
                    @foreach ($k['wali']->santri as $s)
                        <div class="anak">{{ $s->nama }}{{ $s->kelas ? ' — '.$s->kelas->nama : '' }}</div>
                    @endforeach
                    <div class="petunjuk">Pindai QR dengan kamera HP, periksa &amp; betulkan data keluarga dan santri, lalu masukkan email aktif untuk akun Portal Wali.</div>
                    <div class="rahasia">Khusus keluarga ini — jangan dibagikan.</div>
                    <div class="tautan">{{ $k['url'] }}</div>
                </div>
            </div>
        @endforeach
    </div>
</body>
</html>
