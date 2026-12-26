{{-- Unggahan berkas pelamar. $cvWajib --}}
<div class="grid gap-4 sm:grid-cols-2">
    @foreach (\App\Models\Hrd\PelamarBerkas::JENIS as $jenis => $label)
        <div>
            <label for="berkas-{{ $jenis }}" class="mb-1 block text-sm font-medium text-gray-700">{{ $label }} @if ($cvWajib && $jenis === 'cv')<span class="text-red-500">*</span>@endif</label>
            <input id="berkas-{{ $jenis }}" type="file" name="berkas[{{ $jenis }}]" accept=".pdf,.jpg,.jpeg,.png,.webp" @required($cvWajib && $jenis === 'cv')
                   class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
            @error("berkas.{$jenis}")<p class="mt-1 text-xs text-red-700">{{ $message }}</p>@enderror
        </div>
    @endforeach
</div>
<p class="text-xs text-gray-500">PDF atau gambar, maksimal {{ \App\Support\Unggahan::maksLabel() }} per berkas.</p>
