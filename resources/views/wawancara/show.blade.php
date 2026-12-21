@extends('layouts.app')

@section('title', 'Wawancara: '.$sesi->santri?->nama)

@section('content')
    @php
        $bolehUbah = \App\Support\Akses::boleh('wawancara-ppsb', 'ubah');
        $no = 0;
    @endphp
    <div class="mx-auto max-w-5xl space-y-4">
        <a href="{{ route('wawancara.index') }}" class="text-sm text-brand hover:underline">&larr; Daftar sesi</a>

        <div class="flex flex-wrap items-start justify-between gap-3 rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
            <div class="text-sm">
                <h2 class="text-lg font-semibold text-gray-900">{{ $sesi->template->nama }}</h2>
                <p class="mt-1 text-gray-700">
                    Calon: <a href="{{ route('santri.show', $sesi->id_santri) }}" class="font-medium text-brand hover:underline">{{ $sesi->santri?->nama }}</a>
                    ({{ $sesi->santri?->jenjang?->nama }}{{ $sesi->santri?->no_pendaftaran ? ' · '.$sesi->santri->no_pendaftaran : '' }})
                </p>
                <p class="text-gray-700">Pewawancara: <b>{{ $sesi->pewawancara_nama }}</b></p>
                <p class="text-gray-500">Jadwal: {{ $sesi->jadwal?->translatedFormat('l, d M Y H:i') ?? '—' }}{{ $sesi->tempat ? ' · '.$sesi->tempat : '' }}</p>
                <p class="mt-2">
                    @if ($sesi->status === 'selesai')
                        <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-800">Selesai {{ $sesi->selesai_pada?->translatedFormat('d M Y H:i') }}</span>
                    @elseif ($sesi->status === 'dibatalkan')
                        <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-semibold text-gray-600">Dibatalkan</span>
                    @elseif ($sesi->terikat_pada)
                        <span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800">Terikat ke HP pewawancara sejak {{ $sesi->terikat_pada->translatedFormat('d M H:i') }}</span>
                        @if ($sesi->dibuka_terakhir)<span class="ml-1 text-xs text-gray-500">terakhir dibuka {{ $sesi->dibuka_terakhir->diffForHumans() }}</span>@endif
                    @else
                        <span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800">Belum dipindai pewawancara</span>
                    @endif
                    @if ($sesi->status === 'belum' && $sesi->berlaku_sampai)
                        <span class="ml-1 text-xs text-gray-500">link berlaku s.d. {{ $sesi->berlaku_sampai->translatedFormat('d M Y') }}</span>
                    @endif
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                @if ($sesi->status === 'belum' && $bolehUbah)
                    <a href="{{ route('wawancara.qr', $sesi) }}" class="rounded-lg bg-brand px-3 py-1.5 text-sm font-semibold text-white hover:bg-brand-dark">Tampilkan QR</a>
                    @if ($sesi->terikat_pada)
                        <form method="POST" action="{{ route('wawancara.ikat_ulang', $sesi) }}" data-confirm="Lepas HP {{ $sesi->pewawancara_nama }} dan buat QR baru? Link lama langsung mati; isian yang sudah tersimpan tetap ada.">
                            @csrf
                            <button class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-sm font-semibold text-gray-700 hover:bg-gray-50">Ikat ulang HP</button>
                        </form>
                    @endif
                    <form method="POST" action="{{ route('wawancara.batalkan', $sesi) }}" data-confirm="Batalkan sesi wawancara ini? Link-nya langsung mati.">
                        @csrf
                        <button class="rounded-lg border border-rose-300 bg-white px-3 py-1.5 text-sm font-semibold text-rose-700 hover:bg-rose-50">Batalkan</button>
                    </form>
                @endif
                @if ($sesi->status === 'selesai')
                    <a href="{{ route('wawancara.cetak', $sesi) }}" target="_blank" class="rounded-lg bg-brand px-3 py-1.5 text-sm font-semibold text-white hover:bg-brand-dark">Cetak hasil</a>
                    @if ($bolehUbah)
                        <form method="POST" action="{{ route('wawancara.buka_ulang', $sesi) }}" data-confirm="Buka ulang sesi ini agar pewawancara bisa memperbaiki isiannya? Ia harus memindai QR baru di depan petugas.">
                            @csrf
                            <button class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-sm font-semibold text-gray-700 hover:bg-gray-50">Buka ulang</button>
                        </form>
                    @endif
                @endif
            </div>
        </div>

        @if ($sesi->status === 'selesai' || $sesi->rekomendasi)
            <div @class(['rounded-xl border p-4 text-sm', 'border-emerald-200 bg-emerald-50 text-emerald-900' => $sesi->rekomendasi === 'direkomendasikan', 'border-rose-200 bg-rose-50 text-rose-900' => $sesi->rekomendasi === 'tidak_direkomendasikan', 'border-gray-200 bg-white' => ! $sesi->rekomendasi])>
                <p class="font-semibold">Hasil: {{ $sesi->labelRekomendasi() ?? 'belum dipilih' }}{{ $sesi->status !== 'selesai' ? ' (draf)' : '' }}</p>
                @if ($sesi->catatan_hasil)<p class="mt-1 whitespace-pre-line">{{ $sesi->catatan_hasil }}</p>@endif
            </div>
        @endif

        @if ($jawaban->isEmpty())
            <p class="rounded-xl border border-gray-200 bg-white p-4 text-sm text-gray-500">Belum ada jawaban yang diisi pewawancara.</p>
        @else
            @foreach ($sesi->template->bagian as $b)
                <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                    <div class="border-b border-gray-100 bg-gray-50 px-4 py-2 text-sm font-semibold text-gray-800">{{ $loop->iteration }}. {{ $b->nama }}</div>
                    <ul class="divide-y divide-gray-100">
                        @foreach ($b->pertanyaan as $p)
                            @php $no++; $j = $jawaban[$p->id] ?? null; @endphp
                            <li class="px-4 py-2.5 text-sm">
                                <p class="text-gray-700"><span class="text-gray-400">{{ $no }}.</span> @if ($p->sub_aspek)<span class="text-xs font-semibold text-brand">{{ $p->sub_aspek }} —</span>@endif {{ $p->teks }}</p>
                                <p class="mt-0.5 pl-5 font-medium text-gray-900">{{ $j?->jawaban ?? '—' }}</p>
                                @if ($j?->tindak_lanjut)<p class="pl-5 text-gray-700"><span class="text-xs text-gray-500">{{ $p->tindak_lanjut ?: 'Isian lanjutan' }}:</span> {{ $j->tindak_lanjut }}</p>@endif
                                @if ($j?->keterangan)<p class="pl-5 text-gray-600"><span class="text-xs text-gray-500">Keterangan:</span> {{ $j->keterangan }}</p>@endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        @endif
    </div>
@endsection
