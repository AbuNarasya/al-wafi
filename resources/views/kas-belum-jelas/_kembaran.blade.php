{{-- Peringatan di layar verifikasi: uang sebesar bukti ini sudah dicatat di Kas Masuk Belum Teridentifikasi. Butuh $kembaran & $kunci. --}}
@if ($kas = $kembaran[$kunci] ?? null)
    <div class="mt-2 min-w-[14rem] whitespace-normal rounded-lg border border-amber-300 bg-amber-50 p-2 text-left text-xs text-amber-900">
        <b>Uang sebesar ini sudah tercatat</b> sebagai {{ $kas->nomor }}{{ $kas->pengirim ? " dari {$kas->pengirim}" : '' }}, {{ $kas->tanggal->format('d/m/Y') }}.
        Kalau uangnya sama, jangan tekan Verifikasi, supaya tidak tercatat dua kali.
        <div class="mt-1 flex flex-wrap gap-3">
            @if (\App\Support\Akses::boleh('kas-belum-jelas', 'ubah'))
                <form method="POST" action="{{ route('kas_belum_jelas.mutasikan', $kas->id) }}" data-confirm="Verifikasi bukti ini memakai uang {{ $kas->nomor }}?">
                    @csrf
                    <input type="hidden" name="tujuan" value="bukti"><input type="hidden" name="bukti" value="{{ $kunci }}"><input type="hidden" name="tanggal" value="{{ now()->toDateString() }}">
                    <button class="font-semibold text-brand hover:underline">Pakai uang ini</button>
                </form>
            @endif
            @if (\App\Support\Akses::boleh('kas-belum-jelas', 'lihat'))
                <a href="{{ route('kas_belum_jelas.show', $kas->id) }}" target="_blank" class="text-brand hover:underline">Lihat</a>
            @endif
        </div>
    </div>
@endif
