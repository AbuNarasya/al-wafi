{{-- Wawancara & observasi digital (21 Des 2026) — hasil rahasia: hanya pemegang hak wawancara-ppsb.
     $dalamProses = true: tampil sebagai bagian kartu Proses Penerimaan (22 Des 2026, permintaan user). --}}
        @if (\App\Support\Akses::boleh('wawancara-ppsb', 'lihat'))
            @php $sesiWawancara = \App\Models\SesiWawancara::with('template')->where('id_santri', $santri->id)->where('status', '!=', 'dibatalkan')->latest('id')->get(); @endphp
            <div @class(['mb-4 rounded-xl border p-5 shadow-sm bg-white border-gray-200' => empty($dalamProses), 'mb-3 rounded-lg border border-gray-100 bg-gray-50 p-3' => ! empty($dalamProses)])>
                <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                    <h3 class="text-sm font-bold text-gray-800">Wawancara &amp; Observasi</h3>
                    @if (\App\Support\Akses::boleh('wawancara-ppsb', 'buat') && ! in_array($santri->status, array_merge(\App\Services\Ppsb\Tahap::STATUS_FINAL, ['aktif']), true))
                        <a href="{{ route('wawancara.index', ['santri' => $santri->id]) }}" class="text-xs font-semibold text-brand hover:underline">+ Jadwalkan wawancara</a>
                    @endif
                </div>
                @forelse ($sesiWawancara as $sw)
                    <div class="flex flex-wrap items-center justify-between gap-2 border-t border-gray-100 py-1.5 text-sm first:border-0">
                        <span class="text-gray-800">{{ $sw->template?->nama }} <span class="text-xs text-gray-500">· {{ $sw->pewawancara_nama }}{{ $sw->jadwal ? ' · '.$sw->jadwal->translatedFormat('d M Y') : '' }}</span></span>
                        <span class="flex items-center gap-2">
                            @if ($sw->status === 'selesai')
                                <span @class(['rounded-full px-2 py-0.5 text-xs font-semibold', 'bg-emerald-100 text-emerald-800' => $sw->rekomendasi === 'direkomendasikan', 'bg-rose-100 text-rose-800' => $sw->rekomendasi !== 'direkomendasikan'])>{{ $sw->labelRekomendasi() }}</span>
                            @else
                                <span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800">Belum selesai</span>
                            @endif
                            <a href="{{ route('wawancara.show', $sw) }}" class="text-xs font-semibold text-brand hover:underline">Buka</a>
                        </span>
                    </div>
                @empty
                    <p class="text-sm text-gray-500">Belum ada sesi wawancara.</p>
                @endforelse
            </div>
        @endif

