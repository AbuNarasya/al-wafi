<nav class="flex flex-wrap gap-2 text-sm" aria-label="Halaman absensi">
    @foreach (['hrd.absensi.index' => ['Rekap', 'lihat'], 'hrd.absensi.impor' => ['Impor mesin', 'buat'], 'hrd.absensi.nomor' => ['Nomor mesin', 'lihat']] as $rute => [$nama, $aksi])
        @if (\App\Support\Akses::boleh('hrd-absensi', $aksi))
            <a href="{{ route($rute) }}" @if (request()->routeIs($rute)) aria-current="page" @endif class="rounded-lg border px-3 py-1.5 {{ request()->routeIs($rute) ? 'border-brand bg-brand font-semibold text-white' : 'border-gray-300 bg-white hover:bg-gray-50' }}">{{ $nama }}</a>
        @endif
    @endforeach
    @if (\App\Support\Akses::boleh('hrd-komponen-gaji', 'lihat'))<a href="{{ route('hrd.aturan_absensi.index') }}" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 hover:bg-gray-50">Aturan potongan</a>@endif
</nav>
