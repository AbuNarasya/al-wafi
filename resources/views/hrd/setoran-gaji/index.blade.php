@extends('layouts.app')

@section('title', 'Setoran PPh 21 & BPJS')

@section('content')
    @php use App\Models\Hrd\SetoranGaji; @endphp
    <div class="mx-auto max-w-5xl space-y-4">
        <div>
            <h2 class="text-lg font-semibold text-gray-900">Setoran PPh 21 &amp; BPJS</h2>
            <p class="text-sm text-gray-500">Pelunasan utang PPh 21 dan iuran BPJS dari jurnal gaji, per bulan. Tagihan BPJS asli diisi HRD;
                selisihnya dengan hitungan payroll dijurnal setelah disetujui keuangan.</p>
        </div>

        <div class="grid gap-3 sm:grid-cols-2">
            @foreach ($saldo as $a)
                <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                    <p class="text-xs uppercase tracking-wide text-gray-500">Saldo buku besar — {{ $a['nama'] }}</p>
                    <p class="mt-1 text-xl font-semibold tabular-nums {{ $a['saldo'] ? 'text-amber-700' : 'text-gray-900' }}">@rp($a['saldo'])</p>
                    <p class="text-xs text-gray-500">{{ $a['kode_coa'] ?? 'Akun belum dipetakan' }} · termasuk utang di luar penggajian bila ada.</p>
                </div>
            @endforeach
        </div>

        @forelse ($setoran as $idPaket => $baris)
            @php $paket = $baris->first()->paket; @endphp
            <div class="space-y-3 rounded-xl border border-gray-200 bg-white p-4 text-sm shadow-sm">
                <div class="flex items-center justify-between">
                    <h3 class="font-semibold text-gray-900">Gaji {{ $paket->namaPeriode() }}</h3>
                    <a href="{{ route('hrd.persetujuan_gaji.show', $paket->id) }}" class="text-brand hover:underline">Paket gaji</a>
                </div>
                @foreach ($baris as $s)
                    <div class="space-y-2 rounded-lg border p-3 {{ $s->terlambat() ? 'border-red-200 bg-red-50/40' : 'border-gray-100' }}">
                        <div class="flex flex-wrap items-baseline justify-between gap-2">
                            <p><b>{{ SetoranGaji::JENIS[$s->jenis] }}</b> · {{ SetoranGaji::STATUS[$s->status] }}
                                <span class="{{ $s->terlambat() ? 'font-semibold text-red-700' : 'text-gray-500' }}">· jatuh tempo {{ $s->jatuhTempo()->format('d/m/Y') }}{{ $s->terlambat() ? ' (lewat)' : '' }}</span></p>
                        </div>
                        <dl class="grid max-w-lg grid-cols-2 gap-y-1">
                            <dt class="text-gray-600">Hitungan payroll</dt><dd class="text-right tabular-nums">@rp($s->utang)</dd>
                            @if ($s->bpjs())
                                <dt class="text-gray-600">Tagihan asli</dt><dd class="text-right tabular-nums">@if ($s->tagihan !== null)@rp($s->tagihan)@else<span class="text-gray-400">belum diisi HRD</span>@endif</dd>
                                @if ($s->tagihan !== null && $s->selisih() !== 0)
                                    <dt class="text-gray-600">Selisih</dt><dd class="text-right font-semibold tabular-nums {{ $s->selisih() > 0 ? 'text-red-700' : 'text-green-700' }}">{{ $s->selisih() > 0 ? '+' : '−' }}@rp(abs($s->selisih()))</dd>
                                @endif
                            @endif
                            <dt class="text-gray-600">Disetor</dt><dd class="text-right font-semibold tabular-nums">@rp($s->nominalSetor())</dd>
                        </dl>
                        @if ($s->tagihan_oleh)
                            <p class="text-xs text-gray-500">Tagihan diisi {{ $s->pengisiTagihan?->nama ?? '—' }} {{ $s->tagihan_pada?->format('d/m/Y H:i') }}{{ $s->catatan_tagihan ? ' — '.$s->catatan_tagihan : '' }}</p>
                        @endif
                        @if ($s->jurnalPenyesuaian)
                            <p class="text-xs text-gray-500">Jurnal penyesuaian <b>{{ $s->jurnalPenyesuaian->referensi }}</b>.</p>
                        @endif

                        @if ($s->status === 'penyesuaian')
                            @php $pr = $pratinjau[$s->id] ?? ['baris' => [], 'galat' => null]; @endphp
                            @if ($pr['galat'])
                                <p class="text-red-700">{{ $pr['galat'] }}</p>
                            @else
                                <table class="min-w-full divide-y divide-gray-100 text-xs">
                                    <thead class="bg-gray-50 text-left font-semibold uppercase tracking-wide text-gray-500">
                                        <tr><th class="px-2 py-1">Akun</th><th class="px-2 py-1">Bagian / unit</th><th class="px-2 py-1 text-right">Debet</th><th class="px-2 py-1 text-right">Kredit</th></tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-50">
                                        @foreach ($pr['baris'] as $l)
                                            <tr><td class="px-2 py-1">{{ $l['kode_coa'] }} {{ $l['nama_coa'] }}</td><td class="px-2 py-1">{{ $l['nama_bagian'] ?? '' }}{{ $l['nama_unit'] ? ' · '.$l['nama_unit'] : '' }}</td>
                                                <td class="px-2 py-1 text-right tabular-nums">{{ $l['debet'] ? number_format($l['debet'], 0, ',', '.') : '' }}</td>
                                                <td class="px-2 py-1 text-right tabular-nums">{{ $l['kredit'] ? number_format($l['kredit'], 0, ',', '.') : '' }}</td></tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            @endif
                            @if ($boleh)
                                @php $sendiri = $s->tagihan_oleh === auth()->user()->id_pengguna; @endphp
                                <div class="grid gap-3 border-t border-gray-100 pt-3 md:grid-cols-2">
                                    <form method="POST" action="{{ route('hrd.setoran_gaji.penyesuaian.setujui', $s->id) }}" class="space-y-2"
                                          data-confirm="Setujui selisih tagihan {{ SetoranGaji::JENIS[$s->jenis] }} {{ $paket->namaPeriode() }}? Jurnal penyesuaian akan diposting.">
                                        @csrf
                                        <label class="block text-xs text-gray-600">Tanggal jurnal penyesuaian
                                            <input type="date" name="tanggal" required value="{{ $paket->periode->copy()->endOfMonth()->toDateString() }}" class="mt-1 w-full rounded border-gray-300 text-sm"></label>
                                        <button @disabled($sendiri || $pr['galat']) class="rounded-lg bg-green-700 px-4 py-2 font-semibold text-white hover:bg-green-800 disabled:opacity-40">Setujui selisih</button>
                                        @if ($sendiri)<p class="text-xs text-amber-700">Anda yang mengisi tagihan ini — persetujuannya harus oleh orang lain.</p>@endif
                                    </form>
                                    <form method="POST" action="{{ route('hrd.setoran_gaji.penyesuaian.tolak', $s->id) }}" class="space-y-2">
                                        @csrf
                                        <textarea name="catatan" rows="2" required placeholder="Alasan dikembalikan ke HRD" class="w-full rounded border-gray-300 text-sm"></textarea>
                                        <button class="rounded-lg border border-red-300 px-4 py-2 text-red-700 hover:bg-red-50">Kembalikan ke HRD</button>
                                    </form>
                                </div>
                            @endif
                        @elseif ($s->status === 'siap' && $boleh)
                            <form method="POST" action="{{ route('hrd.setoran_gaji.setor', $s->id) }}" class="grid gap-3 border-t border-gray-100 pt-3 md:grid-cols-4"
                                  data-confirm="Catat setoran {{ SetoranGaji::JENIS[$s->jenis] }} {{ $paket->namaPeriode() }} sebesar Rp {{ number_format($s->nominalSetor(), 0, ',', '.') }}? Jurnal pelunasan utang akan diposting.">
                                @csrf
                                <label class="text-xs text-gray-600">Dari rekening
                                    <select name="kode_coa_bank" required class="mt-1 w-full rounded border-gray-300 text-sm">
                                        <option value="">— pilih —</option>
                                        @foreach ($rekeningBank as $rek)
                                            <option value="{{ $rek->kode_coa }}">{{ $rek->nama_rekening ?: $rek->kode_coa }}{{ $rek->nama_bank ? ' — '.$rek->nama_bank : '' }}</option>
                                        @endforeach
                                    </select></label>
                                <label class="text-xs text-gray-600">Tanggal setor
                                    <input type="date" name="tanggal" required value="{{ now()->toDateString() }}" class="mt-1 w-full rounded border-gray-300 text-sm"></label>
                                <label class="text-xs text-gray-600">{{ $s->jenis === 'pph21' ? 'NTPN' : 'Nomor bukti bayar' }}
                                    <input type="text" name="bukti" required maxlength="100" class="mt-1 w-full rounded border-gray-300 text-sm"></label>
                                <div class="flex items-end"><button class="rounded-lg bg-green-700 px-4 py-2 font-semibold text-white hover:bg-green-800">Catat setoran</button></div>
                            </form>
                            @if ($s->penyesuaian_journal_id)
                                <form method="POST" action="{{ route('hrd.setoran_gaji.penyesuaian.batal', $s->id) }}" class="flex flex-wrap items-end gap-2"
                                      data-confirm="Batalkan jurnal penyesuaian? Jurnalnya dibalik dan tagihan kembali ke HRD.">
                                    @csrf
                                    <input type="text" name="catatan" required placeholder="Alasan membatalkan penyesuaian" class="flex-1 rounded border-gray-300 text-sm">
                                    <button class="rounded-lg border border-red-300 px-3 py-1.5 text-red-700 hover:bg-red-50">Batalkan penyesuaian</button>
                                </form>
                            @endif
                        @elseif ($s->status === 'disetor')
                            <p class="text-gray-700">Disetor {{ $s->tanggal_setor?->format('d/m/Y') }} dari <b>{{ $s->rekening?->nama_rekening ?? $s->kode_coa_bank }}</b>
                                · bukti <b>{{ $s->bukti }}</b> · oleh {{ $s->penyetor?->nama ?? '—' }}@if ($s->jurnal) · jurnal <b>{{ $s->jurnal->referensi }}</b>@endif.</p>
                            @if ($boleh)
                                <form method="POST" action="{{ route('hrd.setoran_gaji.batal_setor', $s->id) }}" class="flex flex-wrap items-end gap-2"
                                      data-confirm="Batalkan pencatatan setoran ini? Jurnalnya dibalik.">
                                    @csrf
                                    <input type="text" name="catatan" required placeholder="Alasan pembatalan" class="flex-1 rounded border-gray-300 text-sm">
                                    <button class="rounded-lg border border-red-300 px-3 py-1.5 text-red-700 hover:bg-red-50">Batalkan setoran</button>
                                </form>
                            @endif
                        @endif
                    </div>
                @endforeach
            </div>
        @empty
            <div class="rounded-xl border border-gray-200 bg-white p-6 text-center text-sm text-gray-400 shadow-sm">Belum ada paket gaji yang disetujui.</div>
        @endforelse
    </div>
@endsection
