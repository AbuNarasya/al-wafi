@extends('layouts.portal')

@section('title', __('Bayar tagihan'))
@section('kembali', route('portal.tagihan', ['anak' => $tagihan->id_santri]))

@php
    $rp = fn ($n) => 'Rp '.number_format((float) $n, 0, ',', '.');
    $nama = \App\Http\Controllers\PortalKeluargaController::namaTagihan($tagihan);
@endphp

@section('content')
    <div class="rounded-3xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
        <p class="text-sm text-slate-500">{{ $tagihan->santri->nama }}</p>
        <p class="font-semibold text-slate-900">{{ $nama }}</p>
        @if ($ket = \App\Http\Controllers\PortalKeluargaController::keteranganTagihan($tagihan))
            <p class="text-sm text-slate-600">{{ $ket }}</p>
        @endif
        @if ($termin ?? null)
            {{-- Dibayar per termin, berurutan (21 Des 2026). --}}
            <p class="mt-2 text-xs font-semibold uppercase tracking-widest text-slate-500">{{ __('Termin :ke dari :jumlah', ['ke' => $termin['aktif']['urutan'], 'jumlah' => $termin['jumlah']]) }}</p>
            <p class="text-3xl font-bold tabular-nums text-slate-900">{{ $rp($termin['aktif']['sisa']) }}</p>
            <p class="text-xs text-slate-500">{{ __('Sisa seluruh tagihan :nominal', ['nominal' => $rp($tagihan->sisa)]) }}</p>
        @else
            <p class="mt-2 text-xs font-semibold uppercase tracking-widest text-slate-500">{{ __('Sisa tagihan') }}</p>
            <p class="text-3xl font-bold tabular-nums text-slate-900">{{ $rp($tagihan->sisa) }}</p>
        @endif
        @php $diVa = $va->reduce(fn ($n, $p) => $n + (float) \App\Services\PortalWali\PembayaranPortal::bagianVa($p, $tagihan->id), 0.0); @endphp
        @if ((float) $menungguVerifikasi > 0)
            <p class="mt-1 text-sm font-medium text-amber-700">{{ __(':nominal sedang menunggu verifikasi keuangan.', ['nominal' => $rp($menungguVerifikasi)]) }}</p>
        @endif
        @if ($diVa > 0)
            <p class="mt-1 text-sm font-medium text-amber-700">{{ __(':nominal menunggu dibayar lewat Virtual Account.', ['nominal' => $rp($diVa)]) }}</p>
        @endif
    </div>

    @php
        $bisaDompet = \App\Services\PortalWali\PembayaranPortal::bisaDompet($alur);
        // Transfer + bukti bisa dimatikan admin (MetodeBayar) — controller sudah memperhitungkannya.
        $bisaTransfer = $transfer;
        // Kembali dari galat isian transfer → tetap di pilihan transfer.
        $caraAwal = match (true) {
            $bisaTransfer && old('kode_rekening') !== null => 'transfer',
            $bisaDompet => 'dompet',
            $online => 'online',
            default => 'transfer',
        };
        $pilihan = array_filter([
            'dompet' => $bisaDompet ? __('Dompet Wali') : null,
            'online' => $online ? __('Online (VA)') : null,
            'transfer' => $bisaTransfer ? __('Transfer + bukti') : null,
        ]);
    @endphp

    @include('portal._va-menunggu', ['daftar' => $va, 'idTagihan' => $tagihan->id])
    @include('portal._pengumuman-bayar', ['kosong' => $pilihan === []])

    @if ((float) $ruang <= 0)
        {{-- Seluruh sisa sudah tertutup VA / bukti transfer yang menunggu: formulir nominal 0 hanya membingungkan. --}}
        <div class="mt-4 rounded-3xl bg-white p-5 text-sm text-slate-600 shadow-sm ring-1 ring-slate-200">
            @if ($va->isNotEmpty())
                {!! __('Seluruh sisa tagihan ini sudah masuk pesanan Virtual Account di atas. Bayar VA tersebut, atau ketuk <b>Ganti metode</b> untuk membatalkannya dan memilih cara bayar lain.') !!}
            @else
                {{ __('Seluruh sisa tagihan ini sedang diperiksa bagian keuangan. Bila bukti transfer ditolak, tagihan ini bisa dibayar kembali.') }}
            @endif
        </div>
    @else
    <div x-data="{ cara: @js($caraAwal) }">
    {{-- Lebih dari satu cara bayar (dompet / online / transfer): wali memilih. --}}
    @if (count($pilihan) > 1)
        <div @class(['mt-4 grid gap-1 rounded-2xl bg-slate-200 p-1 text-center text-sm', 'grid-cols-2' => count($pilihan) === 2, 'grid-cols-3' => count($pilihan) === 3])>
            @foreach ($pilihan as $kode => $label)
                <button type="button" @click="cara = @js($kode)" :class="cara === @js($kode) ? 'bg-white font-semibold text-slate-900 shadow-sm' : 'text-slate-600'" class="rounded-xl py-2">{{ $label }}</button>
            @endforeach
        </div>
    @endif

    @if ($online)
        <div class="mt-4" x-show="cara === 'online'" @if ($caraAwal !== 'online') x-cloak @endif>
            @include('portal._online', ['aksi' => route('portal.online.tagihan', $tagihan->id), 'nominalAwal' => (int) $ruang,
                'min' => $penuh ? (int) $ruang : 1, 'maks' => (int) $ruang, 'biaya' => $biaya])
        </div>
    @endif

    @if ($bisaDompet)
      <div x-show="cara === 'dompet'">
        <div class="mt-4 flex items-center justify-between rounded-3xl bg-gradient-to-br from-brand to-slate-900 p-4 text-white shadow-lg">
            <div>
                <p class="text-xs font-semibold uppercase tracking-widest text-blue-100/80">{{ __('Saldo Dompet Wali') }}</p>
                <p class="text-2xl font-bold tabular-nums">{{ $rp($saldo) }}</p>
            </div>
            <a href="{{ route('portal.dompet.isi') }}" class="shrink-0 self-center whitespace-nowrap rounded-full bg-accent px-3 py-1 text-xs font-bold leading-5 text-slate-900">{{ __('Isi saldo') }}</a>
        </div>

        @if ((float) $saldo <= 0 || ($penuh && (float) $saldo < (float) $ruang))
            <div class="mt-4 rounded-3xl bg-amber-50 p-4 text-sm text-amber-900 ring-1 ring-amber-200">
                {{ $penuh ? __('Saldo belum cukup untuk melunasi tagihan ini sekaligus.') : __('Saldo belum cukup.') }}
                <a href="{{ route('portal.dompet.isi') }}" class="font-semibold underline">{{ __('Isi Dompet Wali dulu.') }}</a>
            </div>
        @else
            <form method="POST" action="{{ route('portal.bayar.dompet', $tagihan->id) }}" class="mt-4 space-y-3" data-no-confirm
                  x-data="pinPad(@js(\App\Services\PortalWali\SesiWali::punyaPin()), @js(route('portal.pin')))" @submit.prevent="buka()">
                @csrf
                <div>
                    <label for="nominal" class="mb-1 block text-sm font-medium text-slate-700">{{ __('Nominal dibayar') }}</label>
                    @if ($penuh)
                        {{-- Bertermin: tepat sisa termin berjalan, bukan seluruh sisa tagihan (assertTermin menolak selain itu). --}}
                        <input type="hidden" name="nominal" value="{{ (float) $ruang }}">
                        <div class="rounded-2xl bg-slate-50 px-4 py-3 text-base font-semibold text-slate-900">{{ $rp($ruang) }}</div>
                        <p class="mt-1 text-xs text-slate-500">{{ ($termin ?? null) ? __('Dibayar tepat sebesar :nominal.', ['nominal' => $rp($ruang)]) : __('Tagihan ini harus dilunasi sekaligus.') }}</p>
                    @else
                        <input id="nominal" name="nominal" type="number" min="1" step="1" required
                               max="{{ (int) min((float) $ruang, (float) $saldo) }}"
                               value="{{ old('nominal', (int) min((float) $ruang, (float) $saldo)) }}"
                               class="w-full rounded-2xl border border-slate-300 bg-white px-4 py-3 text-base focus:border-brand focus:ring-brand">
                        {{-- Dua batas yang berbeda: sisa tagihan/termin (aturan) dan saldo dompet (dana). Dulu hanya angka terkecil
                             yang tampil sebagai "Maksimal", sehingga saldo Rp 10.000 terbaca seolah batas termin. --}}
                        <p class="mt-1 text-xs text-slate-500">
                            {{ ($termin ?? null) ? __('Boleh dicicil, paling banyak sisa Termin :ke: :nominal.', ['ke' => $termin['aktif']['urutan'], 'nominal' => $rp($ruang)]) : __('Boleh dicicil, paling banyak sisa tagihan: :nominal.', ['nominal' => $rp($ruang)]) }}
                            @if ((float) $saldo < (float) $ruang)
                                {{ __('Saldo dompet Anda baru :saldo, jadi dari dompet paling banyak :saldo.', ['saldo' => $rp($saldo)]) }}
                            @endif
                        </p>
                    @endif
                    @error('nominal')<p class="mt-1 text-xs text-red-700">{{ $message }}</p>@enderror
                </div>
                <button class="w-full rounded-2xl bg-brand py-3 text-sm font-bold text-white">{{ __('Bayar dari Dompet') }}</button>
                <p class="text-center text-xs text-slate-500">{{ __('Saldo langsung terpotong setelah PIN benar.') }}</p>

                @include('portal._pin', ['judul' => __('Bayar :nama dari Dompet Wali', ['nama' => $nama])])
            </form>
        @endif
      </div>
    @endif

    @if ($bisaTransfer)
        <form method="POST" action="{{ route('portal.bayar.transfer', $tagihan->id) }}" enctype="multipart/form-data" class="mt-5"
              x-show="cara === 'transfer'" @if ($caraAwal !== 'transfer') x-cloak @endif
              data-confirm="{{ __('Kirim bukti transfer ini? Keuangan akan memeriksanya sebelum pembayaran diakui.') }}">
            @csrf
            @include('portal._transfer', ['nominalAwal' => (int) $ruang, 'kunciNominal' => $penuh,
                'pesanKunci' => ($termin ?? null) ? __('Dibayar tepat sebesar :nominal.', ['nominal' => $rp($ruang)]) : null])
            @if ($rekening !== [])
                <button class="mt-5 w-full rounded-2xl bg-brand py-3 text-sm font-bold text-white">{{ __('Kirim bukti transfer') }}</button>
            @endif
        </form>
    @endif
    </div>
    @endif
@endsection
