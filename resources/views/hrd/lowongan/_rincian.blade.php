{{-- Isi lowongan untuk layar HRD & layar persetujuan. $l = Lowongan --}}
<dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
    <div><dt class="text-xs text-gray-500">Dibutuhkan</dt><dd class="text-gray-900">{{ $l->kebutuhan }} orang</dd></div>
    <div><dt class="text-xs text-gray-500">Batas lamaran</dt><dd class="text-gray-900">{{ $l->batas_lamaran->format('d/m/Y') }}</dd></div>
    <div><dt class="text-xs text-gray-500">Bagian / unit</dt><dd class="text-gray-900">{{ $l->bagian?->nama_bagian ?? '—' }} / {{ $l->unitBisnis?->nama_unit ?? '—' }}</dd></div>
    <div><dt class="text-xs text-gray-500">Jabatan</dt><dd class="text-gray-900">{{ $l->jabatan?->nama ?? '—' }}</dd></div>
    <div><dt class="text-xs text-gray-500">Formulir di internet</dt><dd class="text-gray-900">{{ $l->formulir_publik ? 'Ya' : 'Tidak, pelamar diketik HRD' }}</dd></div>
    <div><dt class="text-xs text-gray-500">Data pelamar disimpan</dt><dd class="text-gray-900">{{ $l->simpan_bulan }} bulan bila tidak menjadi karyawan</dd></div>
    @if ($l->uraian)<div class="sm:col-span-2"><dt class="text-xs text-gray-500">Uraian pekerjaan</dt><dd class="whitespace-pre-line text-gray-900">{{ $l->uraian }}</dd></div>@endif
    @if ($l->syarat)<div class="sm:col-span-2"><dt class="text-xs text-gray-500">Syarat</dt><dd class="whitespace-pre-line text-gray-900">{{ $l->syarat }}</dd></div>@endif
</dl>
