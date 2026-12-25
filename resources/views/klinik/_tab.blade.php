{{-- Tab Klinik Ikhwan / Akhwat — hanya klinik yang menjadi hak petugas. Butuh: $boleh, $bagian, $rute, $param (opsional). --}}
@if (count($boleh) > 1)
    <div class="mb-4 inline-flex rounded-lg border border-gray-200 bg-white p-1 text-sm shadow-sm">
        @foreach ($boleh as $b)
            <a href="{{ route($rute, ($param ?? []) + ['klinik' => $b]) }}"
               @class(['rounded-md px-4 py-1.5 font-medium', 'bg-brand text-white' => $b === $bagian, 'text-gray-600 hover:bg-gray-50' => $b !== $bagian])>{{ \App\Support\BagianKlinik::label($b) }}</a>
        @endforeach
    </div>
@else
    <p class="mb-4 text-sm font-semibold text-gray-700">{{ \App\Support\BagianKlinik::label($bagian) }}</p>
@endif
