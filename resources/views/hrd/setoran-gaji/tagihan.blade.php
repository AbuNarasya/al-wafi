@extends('layouts.app')

@section('title', 'Tagihan BPJS')

@section('content')
    @php use App\Models\Hrd\SetoranGaji; @endphp
    <div class="mx-auto max-w-5xl space-y-4">
        <div>
            <h2 class="text-lg font-semibold text-gray-900">Tagihan BPJS</h2>
            <p class="text-sm text-gray-500">Isi nominal tagihan asli dari BPJS Kesehatan (EDABU) dan BPJS Ketenagakerjaan (SIPP) tiap bulan.
                Bila sama dengan hitungan payroll, keuangan langsung menyetor; bila berbeda, selisihnya dijurnal setelah disetujui keuangan.</p>
        </div>

        @forelse ($setoran as $idPaket => $baris)
            @php $paket = $baris->first()->paket; @endphp
            <div class="space-y-3 rounded-xl border border-gray-200 bg-white p-4 text-sm shadow-sm">
                <h3 class="font-semibold text-gray-900">Gaji {{ $paket->namaPeriode() }}</h3>
                @foreach ($baris as $s)
                    @php $bisa = in_array($s->status, ['tagihan', 'penyesuaian', 'siap'], true) && ! $s->penyesuaian_journal_id; @endphp
                    <div class="grid gap-3 rounded-lg border border-gray-100 p-3 md:grid-cols-2">
                        <div class="space-y-1">
                            <p><b>{{ SetoranGaji::JENIS[$s->jenis] }}</b> · {{ SetoranGaji::STATUS[$s->status] }}</p>
                            <p class="text-gray-600">Hitungan payroll: <b class="tabular-nums">@rp($s->utang)</b></p>
                            @if ($s->tagihan !== null)
                                <p class="text-gray-600">Tagihan tercatat: <b class="tabular-nums">@rp($s->tagihan)</b>
                                    @if ($s->selisih())<span class="{{ $s->selisih() > 0 ? 'text-red-700' : 'text-green-700' }}">(selisih {{ $s->selisih() > 0 ? '+' : '−' }}@rp(abs($s->selisih())))</span>@endif
                                </p>
                            @endif
                            @php $tolak = collect($s->riwayat ?? [])->last(); @endphp
                            @if ($s->status === 'tagihan' && $tolak && in_array($tolak['aksi'], ['selisih ditolak', 'penyesuaian dibatalkan'], true))
                                <p class="text-amber-700">Dikembalikan keuangan: {{ $tolak['catatan'] }}</p>
                            @endif
                        </div>
                        @if ($bisa)
                            <form method="POST" action="{{ route('hrd.tagihan_bpjs.simpan', $s->id) }}" class="space-y-2">
                                @csrf
                                <label class="block text-xs text-gray-600">Nominal tagihan asli (Rp)
                                    <input type="number" name="tagihan" min="0" step="1" required value="{{ $s->tagihan ?? '' }}" class="mt-1 w-full rounded border-gray-300 text-sm tabular-nums"></label>
                                <input type="text" name="catatan" maxlength="255" value="{{ $s->catatan_tagihan }}" placeholder="Catatan (mis. nomor tagihan, penyebab selisih)" class="w-full rounded border-gray-300 text-sm">
                                <button class="rounded-lg bg-brand px-4 py-2 font-semibold text-white hover:bg-brand-dark">Simpan tagihan</button>
                            </form>
                        @else
                            <p class="text-gray-500">{{ $s->status === 'disetor' ? 'Sudah disetor keuangan.' : 'Selisihnya sudah dijurnal — untuk mengubah tagihan, minta keuangan membatalkan penyesuaiannya.' }}</p>
                        @endif
                    </div>
                @endforeach
            </div>
        @empty
            <div class="rounded-xl border border-gray-200 bg-white p-6 text-center text-sm text-gray-400 shadow-sm">Belum ada iuran BPJS dari paket gaji yang disetujui.</div>
        @endforelse
    </div>
@endsection
