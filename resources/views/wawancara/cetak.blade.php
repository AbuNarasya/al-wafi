{{-- Cetak hasil wawancara / observasi PPSB (21 Des 2026) — halaman A4 berdiri sendiri. RAHASIA: hanya untuk panitia seleksi. --}}
@php
    $tpl = $sesi->template;
    $s = $sesi->santri;
    $sekolah = \App\Models\CompanySettings::query()->value('nama_perusahaan') ?: 'Al Wafi International Islamic Boarding School';
    $petunjuk = collect(preg_split('/\R/', (string) $tpl->petunjuk))->map(fn ($b) => trim($b))->filter()->values();
    $no = 0;
@endphp
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $tpl->judul_cetak ?: $tpl->nama }} · {{ $s?->nama }}</title>
    <style>
        @page { size: A4; margin: 12mm; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: Arial, Helvetica, sans-serif; color: #111; background: #f1f5f9; font-size: 10pt; }
        .lembar { width: 186mm; margin: 0 auto; background: #fff; padding: 8mm 6mm; }
        .alat { max-width: 186mm; margin: 12px auto; display: flex; justify-content: space-between; align-items: center; font-size: 14px; }
        .alat a { color: #164a9e; text-decoration: none; font-weight: 600; }
        .alat button { background: #164a9e; color: #fff; border: 0; border-radius: 10px; padding: 10px 16px; font-weight: 700; cursor: pointer; }
        h1 { font-size: 14pt; text-align: center; margin: 0 0 1mm; text-transform: uppercase; }
        .sub { text-align: center; margin: 0 0 4mm; color: #444; }
        table { width: 100%; border-collapse: collapse; }
        .identitas td { padding: 1mm 0; vertical-align: top; }
        .identitas td:first-child { width: 38mm; color: #444; }
        .soal th, .soal td { border: 1px solid #999; padding: 1.5mm 2mm; vertical-align: top; text-align: left; }
        .soal th { background: #eef2f7; font-size: 9pt; }
        .bagian td { background: #f7f7f7; font-weight: 700; }
        .kecil { font-size: 8.5pt; color: #555; }
        .petunjuk { margin: 3mm 0; padding: 2mm 3mm; border: 1px solid #ccc; }
        .petunjuk ol { margin: 1mm 0 0 5mm; padding: 0; }
        .hasil { margin-top: 4mm; border: 1px solid #999; padding: 3mm; page-break-inside: avoid; }
        .ttd { margin-top: 8mm; display: flex; justify-content: flex-end; page-break-inside: avoid; }
        .ttd div { width: 60mm; text-align: center; }
        .rahasia { text-align: right; font-size: 8pt; color: #b91c1c; letter-spacing: 1px; }
        @media print { body { background: #fff; } .alat { display: none; } .lembar { width: auto; padding: 0; } tr { page-break-inside: avoid; } }
    </style>
</head>
<body>
<div class="alat">
    <a href="{{ route('wawancara.show', $sesi) }}">&larr; Kembali</a>
    <button type="button" onclick="window.print()">Cetak</button>
</div>
<div class="lembar">
    <p class="rahasia">RAHASIA — PANITIA SELEKSI</p>
    <h1>{{ $tpl->judul_cetak ?: $tpl->nama }}</h1>
    <p class="sub">{{ $sekolah }}</p>

    <table class="identitas">
        <tr><td>Nama calon</td><td>: <b>{{ $s?->nama }}</b></td></tr>
        <tr><td>No. pendaftaran</td><td>: {{ $s?->no_pendaftaran ?? '—' }}</td></tr>
        <tr><td>Jenjang</td><td>: {{ $s?->jenjang?->nama }}</td></tr>
        @if ($tpl->jenis === 'orang_tua' && $s?->wali)
            <tr><td>Orang tua / wali</td><td>: {{ collect([$s->wali->nama_ayah, $s->wali->nama_ibu])->filter()->implode(' & ') ?: $s->wali->nama }}</td></tr>
        @endif
        <tr><td>Tanggal</td><td>: {{ ($sesi->jadwal ?? $sesi->selesai_pada)?->locale('id')->translatedFormat('l, j F Y') }}{{ $sesi->tempat ? ' · '.$sesi->tempat : '' }}</td></tr>
        <tr><td>{{ $tpl->penanda }}</td><td>: {{ $sesi->pewawancara_nama }}</td></tr>
    </table>

    @if ($petunjuk->isNotEmpty())
        <div class="petunjuk"><b>Petunjuk pengisian</b>
            <ol>@foreach ($petunjuk as $b)<li>{{ $b }}</li>@endforeach</ol>
        </div>
    @endif

    <table class="soal">
        <thead><tr><th style="width:8mm">No</th><th>Pertanyaan</th><th style="width:45mm">Jawaban</th><th style="width:45mm">Keterangan</th></tr></thead>
        <tbody>
            @foreach ($tpl->bagian as $b)
                <tr class="bagian"><td colspan="4">{{ $loop->iteration }}. {{ $b->nama }}</td></tr>
                @foreach ($b->pertanyaan as $p)
                    @php $no++; $j = $jawaban[$p->id] ?? null; @endphp
                    <tr>
                        <td>{{ $no }}</td>
                        <td>
                            @if ($p->sub_aspek)<span class="kecil"><b>{{ $p->sub_aspek }}</b></span><br>@endif
                            {{ $p->teks }}
                            @if ($p->tindak_lanjut && $j?->tindak_lanjut)<br><span class="kecil">{{ $p->tindak_lanjut }}</span>@endif
                        </td>
                        <td><b>{{ $j?->jawaban ?? '—' }}</b>@if ($j?->tindak_lanjut)<br>{{ $j->tindak_lanjut }}@endif</td>
                        <td>{{ $j?->keterangan }}</td>
                    </tr>
                @endforeach
            @endforeach
        </tbody>
    </table>

    <div class="hasil">
        <b>Hasil dan rekomendasi:</b> {{ $sesi->labelRekomendasi() ?? '—' }}
        @if ($sesi->catatan_hasil)<p style="margin:2mm 0 0; white-space:pre-line">{{ $sesi->catatan_hasil }}</p>@endif
    </div>

    <div class="ttd">
        <div>
            {{ ($sesi->selesai_pada ?? now())->locale('id')->translatedFormat('j F Y') }}<br>
            {{ $tpl->penanda }}<br><br><br><br>
            <b>{{ $sesi->pewawancara_nama }}</b>
        </div>
    </div>
</div>
</body>
</html>
