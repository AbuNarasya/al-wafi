@extends('layouts.app')

@section('title', 'Email Slip '.$paket->namaPeriode())

@section('content')
    @php
        $final = in_array($paket->status, \App\Services\Hrd\LaporanGaji::FINAL, true);
        $siap = collect($daftar)->where('siap', true);
        $belumTerkirim = $siap->filter(fn ($d) => ! $d['terkirim'])->count();
    @endphp
    <div class="space-y-4" x-data="kirimSlipEmail()">
        <a href="{{ route('hrd.penggajian.show', $paket->id) }}" class="inline-block text-sm text-gray-500 hover:text-gray-700">&larr; Gaji {{ $paket->namaPeriode() }}</a>

        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
            <h2 class="text-lg font-semibold text-gray-900">Kirim slip gaji lewat email — {{ $paket->namaPeriode() }}</h2>
            <p class="mt-1 text-sm text-gray-600">
                Slip dikirim hanya ke karyawan aktif yang emailnya <strong>terverifikasi</strong>, sebagai PDF yang dikunci sandi buatan
                karyawan sendiri. Pengiriman berjalan bertahap selama halaman ini terbuka — jangan ditutup sampai selesai.
            </p>
            <div class="mt-3 flex flex-wrap gap-4 text-sm">
                <span>Siap dikirim: <strong>{{ $siap->count() }}</strong> dari {{ count($daftar) }}</span>
                <span>Belum terkirim: <strong>{{ $belumTerkirim }}</strong></span>
            </div>
            @if (! $final)
                <div class="mt-3 rounded bg-amber-50 px-3 py-2 text-sm text-amber-800">Paket belum disetujui keuangan — slip belum bisa dikirim.</div>
            @else
                <div class="mt-3 flex flex-wrap items-center gap-2">
                    <button type="button" @click="mulai(false)" :disabled="jalan" class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark disabled:opacity-50"
                            @disabled($belumTerkirim === 0)>Kirim ke {{ $belumTerkirim }} karyawan yang belum terkirim</button>
                    <button type="button" @click="if (confirm('Kirim ULANG slip ke semua karyawan yang siap, termasuk yang sudah pernah dikirimi?')) mulai(true)" :disabled="jalan"
                            class="rounded-lg border border-gray-300 px-3 py-2 text-sm hover:bg-gray-50 disabled:opacity-50" @disabled($siap->isEmpty())>Kirim ulang semua</button>
                    <span class="text-sm text-gray-600" x-show="jalan || selesai" x-text="pesan"></span>
                </div>
            @endif
        </div>

        <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
            <table class="min-w-full divide-y divide-gray-100 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                    <tr><th class="px-3 py-2">Karyawan</th><th class="px-3 py-2">Email</th><th class="px-3 py-2">Status email</th><th class="px-3 py-2">Pengiriman</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @foreach ($daftar as $d)
                        <tr>
                            <td class="px-3 py-2"><a href="{{ route('karyawan.edit', $d['slip']->kode_karyawan) }}" class="text-brand hover:underline">{{ $d['slip']->karyawan?->nama }}</a></td>
                            <td class="px-3 py-2 text-gray-600">{{ $d['email'] ?? '—' }}</td>
                            <td class="px-3 py-2">
                                <span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $d['status'] === 'terverifikasi' ? 'bg-green-100 text-green-800' : ($d['status'] === 'menunggu' ? 'bg-amber-100 text-amber-800' : 'bg-gray-200 text-gray-700') }}">{{ \App\Services\Hrd\EmailSlip::STATUS[$d['status']] }}</span>
                            </td>
                            <td class="px-3 py-2">
                                @if ($d['terkirim'])
                                    <span class="text-green-700">Terkirim {{ $d['terkirim']->dikirim_pada->timezone('Asia/Jakarta')->format('d/m H:i') }}</span>
                                @elseif ($d['siap'])
                                    <span class="text-gray-600">Belum dikirim</span>
                                @else
                                    <span class="text-gray-400">Tidak dikirim — {{ $d['alasan'] }}</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if ($riwayat->isNotEmpty())
            <details class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                <summary class="cursor-pointer font-semibold text-gray-900">Riwayat pengiriman ({{ $riwayat->count() }})</summary>
                <table class="mt-3 min-w-full text-sm">
                    @foreach ($riwayat as $k)
                        <tr class="border-t border-gray-50">
                            <td class="py-1 pr-3 text-gray-500">{{ $k->dikirim_pada->timezone('Asia/Jakarta')->format('d/m/Y H:i') }}</td>
                            <td class="py-1 pr-3">{{ $k->email_samaran }}</td>
                            <td class="py-1 pr-3 {{ $k->status === 'terkirim' ? 'text-green-700' : 'text-red-700' }}">{{ $k->status }}{{ $k->pesan ? ' — '.$k->pesan : '' }}</td>
                            <td class="py-1 text-gray-500">{{ $k->pengirim?->nama }}</td>
                        </tr>
                    @endforeach
                </table>
            </details>
        @endif
    </div>

    <script>
        function kirimSlipEmail() {
            return {
                jalan: false, selesai: false, pesan: '', terkirim: 0, gagal: 0,
                async mulai(ulang) {
                    this.jalan = true; this.selesai = false; this.terkirim = 0; this.gagal = 0;
                    const sudah = [];
                    try {
                        for (;;) {
                            this.pesan = `Mengirim… ${this.terkirim} terkirim${this.gagal ? ', ' + this.gagal + ' gagal' : ''}`;
                            const r = await fetch(@json(route('hrd.penggajian.email.kirim', $paket->id)), {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json',
                                    'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                                body: JSON.stringify({ ulang, sudah }),
                            });
                            const j = await r.json().catch(() => ({}));
                            if (!r.ok) { this.pesan = j.pesan || j.message || 'Gagal (brankas terkunci?). Muat ulang halaman.'; break; }
                            this.terkirim += j.terkirim; this.gagal += j.gagal; sudah.push(...j.diolah);
                            if (j.sisa <= 0 || j.diolah.length === 0) {
                                this.pesan = `Selesai: ${this.terkirim} terkirim${this.gagal ? ', ' + this.gagal + ' gagal (lihat riwayat)' : ''}. Memuat ulang…`;
                                setTimeout(() => location.reload(), 1500);
                                break;
                            }
                        }
                    } finally { this.jalan = false; this.selesai = true; }
                },
            };
        }
    </script>
@endsection
