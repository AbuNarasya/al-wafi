@extends('layouts.app')

@section('title', 'Jenis Piutang Karyawan')

@section('content')
    @php $boleh = \App\Support\Akses::boleh('hrd-persetujuan-gaji', 'ubah'); @endphp
    <div class="mx-auto max-w-4xl space-y-4">
        @if (\App\Support\Akses::boleh('hrd-piutang', 'lihat'))<a href="{{ route('hrd.piutang.index') }}" class="inline-block text-sm text-gray-500 hover:text-gray-700">&larr; Piutang Karyawan Lain</a>@endif
        @if ($errors->any())<div class="rounded bg-red-50 px-3 py-2 text-sm text-red-700">{{ $errors->first() }}</div>@endif
        <p class="text-sm text-gray-600">Saat piutang dicatat, jurnalnya debit akun piutang dan kredit akun lawan. Saat dipotong dari gaji, akun piutangnya dikredit oleh jurnal gaji.</p>

        @if ($boleh)
            <form method="POST" action="{{ route('hrd.piutang.jenis.store') }}" class="space-y-4 rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                @csrf <input type="hidden" name="aktif" value="1">
                <h2 class="font-semibold text-gray-900">Tambah jenis</h2>
                <div class="grid gap-4 sm:grid-cols-3">
                    <x-field name="nama" label="Nama jenis" placeholder="mis. Seragam" maxlength="60" required />
                    <x-field name="kode_coa_piutang" label="Akun piutang" :options="$akunPiutang" required />
                    <x-field name="kode_coa_lawan" label="Akun lawan (dikredit)" :options="$akunLawan" required hint="mis. pendapatan penjualan, atau beban yang diganti karyawan" />
                </div>
                <div class="flex justify-end"><button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Simpan</button></div>
            </form>
        @endif

        <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500"><tr><th class="px-4 py-3">Jenis</th><th class="px-4 py-3">Akun Piutang</th><th class="px-4 py-3">Akun Lawan</th><th class="px-4 py-3 text-right">Dipakai</th><th class="px-4 py-3">Status</th><th class="px-4 py-3"></th></tr></thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($rows as $j)
                        <tr>
                            <td class="px-4 py-3 font-medium text-gray-900">{{ $j->nama }}</td><td class="px-4 py-3">{{ $j->piutang?->nama_coa }}</td><td class="px-4 py-3">{{ $j->lawan?->nama_coa }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ $j->dokumen_count }}</td><td class="px-4 py-3">{{ $j->aktif ? 'Aktif' : 'Nonaktif' }}</td>
                            <td class="px-4 py-3 text-right">
                                @if ($boleh)
                                    <form method="POST" action="{{ route('hrd.piutang.jenis.update', $j->id) }}" data-confirm="{{ $j->aktif ? 'Nonaktifkan' : 'Aktifkan' }} jenis {{ $j->nama }}?">
                                        @csrf @method('PUT')
                                        <input type="hidden" name="nama" value="{{ $j->nama }}"><input type="hidden" name="kode_coa_piutang" value="{{ $j->kode_coa_piutang }}"><input type="hidden" name="kode_coa_lawan" value="{{ $j->kode_coa_lawan }}"><input type="hidden" name="aktif" value="{{ $j->aktif ? 0 : 1 }}">
                                        <button class="text-brand hover:underline">{{ $j->aktif ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-8 text-center text-gray-500">Belum ada jenis piutang.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
