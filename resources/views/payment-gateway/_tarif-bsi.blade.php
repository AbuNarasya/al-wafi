{{-- Satu kotak tarif VA BSI (biaya wali / potongan Maja) — lihat App\Services\PembayaranOnline\TarifVaBsi. --}}
<div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
    <h2 class="text-base font-semibold text-gray-900">{{ $judul }}</h2>
    <p class="mt-1 text-sm text-gray-500">{{ $ket }}</p>
    @if ($tarif['berlaku'] === null)
        <div class="mt-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900 ring-1 ring-amber-200">Belum diisi.</div>
    @else
        <div class="mt-4 rounded-lg bg-gray-50 px-4 py-3 text-sm">Berlaku sekarang: <b>@rp($tarif['berlaku'])</b> per VA</div>
    @endif
    @foreach ($tarif['terjadwal'] as $j)
        <div class="mt-2 flex items-center justify-between gap-3 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900 ring-1 ring-amber-200">
            <span>Terjadwal: <b>@rp($j->nominal)</b> mulai {{ \Illuminate\Support\Carbon::parse($j->berlaku_mulai)->translatedFormat('j F Y') }}</span>
            @if ($bolehUbah)
                <form method="POST" action="{{ route('pg_bsi.tarif.batal', $j->id) }}" data-confirm="Batalkan tarif terjadwal ini?">
                    @csrf @method('DELETE')
                    <button class="text-xs font-semibold text-amber-800 underline">Batalkan</button>
                </form>
            @endif
        </div>
    @endforeach
    @if ($bolehUbah)
        <form method="POST" action="{{ route('pg_bsi.tarif', $jenis) }}" class="mt-4 grid gap-4 sm:grid-cols-2">
            @csrf
            <div>
                <label class="mb-1 block text-sm font-medium text-gray-700">{{ $tarif['label'] }} baru</label>
                <x-input-rupiah class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm" :name="'nominal_'.$jenis" :value="old('nominal_'.$jenis)" required placeholder="mis. 3000" />
                @error('nominal_'.$jenis)<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>
            <x-field :name="'mulai_'.$jenis" label="Berlaku mulai" type="date" :value="old('mulai_'.$jenis, now()->toDateString())" required />
            <div class="sm:col-span-2"><x-field :name="'catatan_'.$jenis" label="Catatan" :value="old('catatan_'.$jenis)" /></div>
            <div class="flex justify-end sm:col-span-2">
                <button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Simpan {{ $tarif['label'] }}</button>
            </div>
        </form>
    @endif
    @if ($tarif['riwayat']->isNotEmpty())
        <div class="mt-6 overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="text-left text-xs uppercase tracking-wide text-gray-500">
                    <tr><th class="py-2 pr-3">Berlaku mulai</th><th class="py-2 pr-3 text-right">Nominal</th><th class="py-2 pr-3">Dicatat</th><th class="py-2">Catatan</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($tarif['riwayat'] as $r)
                        <tr>
                            <td class="py-2 pr-3">{{ \Illuminate\Support\Carbon::parse($r->berlaku_mulai)->translatedFormat('j M Y H:i') }}</td>
                            <td class="py-2 pr-3 text-right tabular-nums">@rp($r->nominal)</td>
                            <td class="py-2 pr-3 text-gray-600">{{ $r->nama_pencatat ?? '—' }}</td>
                            <td class="py-2 text-gray-600">{{ $r->catatan ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
