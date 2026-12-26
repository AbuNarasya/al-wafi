@extends('karir.kerangka')

@section('title', $l->posisi)

@section('isi')
    @if ($nomor)
        <div class="space-y-2 rounded-xl border border-green-200 bg-green-50 p-5 text-sm text-green-900">
            <p class="font-semibold">Lamaran Anda sudah kami terima.</p>
            <p>Nomor lamaran: <b class="text-base">{{ $nomor }}</b>. Simpan nomor ini dan sebutkan bila menghubungi kami.</p>
            <p>Kami menghubungi pelamar yang lolos seleksi berkas lewat HP atau email yang diisikan.</p>
        </div>
    @endif
    <div class="space-y-4 rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
        <div>
            <h1 class="text-lg font-semibold text-gray-900">{{ $l->posisi }}</h1>
            <p class="text-sm text-gray-600">{{ $l->bagian ? $l->bagian->nama_bagian.' · ' : '' }}dibutuhkan {{ $l->kebutuhan }} orang · lamaran sampai {{ $l->batas_lamaran->locale('id')->translatedFormat('j F Y') }}</p>
        </div>
        @foreach (['Uraian pekerjaan' => $l->uraian, 'Syarat' => $l->syarat] as $judul => $teks)
            @if ($teks)<div class="text-sm"><h2 class="font-medium text-gray-900">{{ $judul }}</h2><p class="mt-1 whitespace-pre-line text-gray-700">{{ $teks }}</p></div>@endif
        @endforeach
    </div>

    @if (! $nomor && ! $terima)
        <p class="rounded-xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-900">Lowongan ini sudah tidak menerima lamaran. <a href="{{ route('karir.index') }}" class="font-medium underline">Lihat lowongan lain</a></p>
    @elseif (! $nomor)
        <form method="POST" action="{{ route('karir.kirim', $l->token) }}" enctype="multipart/form-data" class="space-y-4 rounded-xl border border-gray-200 bg-white p-5 shadow-sm" data-no-confirm>
            @csrf
            <h2 class="font-semibold text-gray-900">Formulir lamaran</h2>
            @if (session('error'))<p class="rounded bg-red-50 px-3 py-2 text-sm text-red-700">{{ session('error') }}</p>@endif
            @if ($errors->any())<p class="rounded bg-red-50 px-3 py-2 text-sm text-red-700">{{ $errors->first() }} Berkas perlu dipilih ulang.</p>@endif
            @include('hrd.pelamar._isian', ['row' => new \App\Models\Hrd\Pelamar, 'publik' => true])
            @include('hrd.pelamar._berkas', ['cvWajib' => true])
            <div style="position:absolute;left:-9999px" aria-hidden="true"><label>Situs web <input name="situs_web" tabindex="-1" autocomplete="off"></label></div>
            <label class="flex items-start gap-2 rounded-lg bg-gray-50 p-3 text-sm text-gray-700">
                <input type="checkbox" name="setuju" value="1" required class="mt-1">
                <span>Saya menyetujui data dan berkas ini dipakai {{ \App\Support\Instans::subjudul() }} untuk seleksi lowongan ini. Bila saya tidak diterima, data saya dihapus paling lama {{ $l->simpan_bulan }} bulan sesudah seleksi, atau lebih cepat atas permintaan saya.</span>
            </label>
            <button class="w-full rounded-lg bg-brand px-4 py-3 text-sm font-semibold text-white hover:bg-brand-dark">Kirim lamaran</button>
        </form>
    @endif
@endsection
