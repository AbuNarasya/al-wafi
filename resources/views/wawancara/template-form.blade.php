@extends('layouts.app')

@section('title', $tpl->exists ? 'Ubah Template Wawancara' : 'Template Wawancara Baru')

@section('content')
    @php
        $awal = old('struktur') ? json_decode(old('struktur'), true) : $struktur;
        if (! $awal) {
            $awal = [['nama' => '', 'pertanyaan' => [['sub_aspek' => '', 'teks' => '', 'penjelasan' => '', 'tipe' => 'skala', 'opsi' => ['Sangat Kurang', 'Kurang', 'Cukup', 'Baik', 'Baik Sekali'], 'tindak_lanjut' => '', 'wajib' => true]]]];
        }
        $dipilih = old('jenjang', $jenjangDipilih);
    @endphp
    <div class="mx-auto max-w-5xl">
        <a href="{{ $tpl->exists ? route('template_wawancara.show', $tpl) : route('template_wawancara.index') }}" class="text-sm text-brand hover:underline">&larr; Kembali</a>

        @if ($terkunci)
            <p class="mt-3 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
                Template ini sudah dipakai sesi wawancara, jadi tak bisa diubah. Gunakan <b>Duplikat</b> di halaman template.
            </p>
        @else
        <form method="POST" action="{{ $tpl->exists ? route('template_wawancara.update', $tpl) : route('template_wawancara.store') }}"
              x-data="{
                  bagian: @js($awal),
                  skalaBaku: ['Sangat Kurang', 'Kurang', 'Cukup', 'Baik', 'Baik Sekali'],
                  tambahBagian() { this.bagian.push({ nama: '', pertanyaan: [] }); this.tambahSoal(this.bagian.length - 1); },
                  tambahSoal(i) { this.bagian[i].pertanyaan.push({ sub_aspek: '', teks: '', penjelasan: '', tipe: 'skala', opsi: [...this.skalaBaku], tindak_lanjut: '', wajib: true }); },
                  geser(daftar, i, arah) { const j = i + arah; if (j < 0 || j >= daftar.length) return; [daftar[i], daftar[j]] = [daftar[j], daftar[i]]; },
                  gantiTipe(p) { if (p.tipe === 'teks') { p.opsi = []; } else if (p.opsi.length < 2) { p.opsi = p.tipe === 'skala' ? [...this.skalaBaku] : ['Ya', 'Tidak']; } },
              }"
              @submit="$refs.struktur.value = JSON.stringify(bagian)"
              class="mt-3 space-y-4">
            @csrf
            @if ($tpl->exists) @method('PUT') @endif
            <input type="hidden" name="struktur" x-ref="struktur">

            <div class="grid gap-4 rounded-xl border border-gray-200 bg-white p-4 shadow-sm sm:grid-cols-2">
                <label class="block text-sm sm:col-span-2">
                    <span class="font-medium text-gray-700">Nama template</span>
                    <input name="nama" value="{{ old('nama', $tpl->nama) }}" required maxlength="150" class="mt-1 w-full rounded-lg border-gray-300 text-sm focus:border-brand focus:ring-brand">
                </label>
                <label class="block text-sm">
                    <span class="font-medium text-gray-700">Jenis</span>
                    <select name="jenis" class="mt-1 w-full rounded-lg border-gray-300 text-sm focus:border-brand focus:ring-brand">
                        @foreach (\App\Models\TemplateWawancara::JENIS as $k => $label)
                            <option value="{{ $k }}" @selected(old('jenis', $tpl->jenis) === $k)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <div class="text-sm">
                    <span class="font-medium text-gray-700">Berlaku untuk jenjang</span>
                    <div class="mt-2 flex flex-wrap gap-3">
                        @foreach ($jenjang as $j)
                            <label class="inline-flex items-center gap-1.5">
                                <input type="checkbox" name="jenjang[]" value="{{ $j->kode }}" @checked(in_array($j->kode, $dipilih, true)) class="rounded border-gray-300 text-brand focus:ring-brand">
                                {{ $j->nama }}
                            </label>
                        @endforeach
                    </div>
                    <p class="mt-1 text-xs text-gray-500">Tak dicentang satu pun = berlaku untuk semua jenjang.</p>
                </div>
                <label class="block text-sm">
                    <span class="font-medium text-gray-700">Judul di cetakan</span>
                    <input name="judul_cetak" value="{{ old('judul_cetak', $tpl->judul_cetak) }}" maxlength="200" placeholder="Kosong = nama template" class="mt-1 w-full rounded-lg border-gray-300 text-sm focus:border-brand focus:ring-brand">
                </label>
                <label class="block text-sm">
                    <span class="font-medium text-gray-700">Label penanda tangan</span>
                    <input name="penanda" value="{{ old('penanda', $tpl->penanda) }}" maxlength="50" placeholder="mis. Interviewer / Observer" class="mt-1 w-full rounded-lg border-gray-300 text-sm focus:border-brand focus:ring-brand">
                </label>
                <label class="block text-sm sm:col-span-2">
                    <span class="font-medium text-gray-700">Petunjuk pengisian <span class="font-normal text-gray-500">(satu butir per baris)</span></span>
                    <textarea name="petunjuk" rows="3" class="mt-1 w-full rounded-lg border-gray-300 text-sm focus:border-brand focus:ring-brand">{{ old('petunjuk', $tpl->petunjuk) }}</textarea>
                </label>
                <label class="inline-flex items-center gap-2 text-sm sm:col-span-2">
                    <input type="checkbox" name="aktif" value="1" @checked(old('aktif', $tpl->aktif)) class="rounded border-gray-300 text-brand focus:ring-brand">
                    Aktif (bisa dipilih saat membuat sesi wawancara)
                </label>
            </div>

            <template x-for="(b, i) in bagian" :key="i">
                <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                    <div class="flex flex-wrap items-center gap-2 border-b border-gray-100 bg-gray-50 px-4 py-2">
                        <span class="text-sm font-semibold text-gray-500" x-text="'Bagian ' + (i + 1)"></span>
                        <input x-model="b.nama" placeholder="Nama bagian, mis. Nilai-nilai Keluarga" class="min-w-[14rem] flex-1 rounded-lg border-gray-300 py-1 text-sm focus:border-brand focus:ring-brand">
                        <button type="button" @click="geser(bagian, i, -1)" class="rounded px-2 py-1 text-xs text-gray-600 hover:bg-gray-200" title="Naikkan">&uarr;</button>
                        <button type="button" @click="geser(bagian, i, 1)" class="rounded px-2 py-1 text-xs text-gray-600 hover:bg-gray-200" title="Turunkan">&darr;</button>
                        <button type="button" @click="if (confirm('Hapus bagian ini beserta pertanyaannya?')) bagian.splice(i, 1)" class="rounded px-2 py-1 text-xs text-rose-600 hover:bg-rose-50">Hapus bagian</button>
                    </div>
                    <div class="divide-y divide-gray-100">
                        <template x-for="(p, k) in b.pertanyaan" :key="k">
                            <div class="space-y-2 px-4 py-3">
                                <div class="flex flex-wrap items-start gap-2">
                                    <span class="pt-1.5 text-sm font-semibold text-gray-400" x-text="(k + 1) + '.'"></span>
                                    <textarea x-model="p.teks" rows="2" placeholder="Teks pertanyaan" class="min-w-[16rem] flex-1 rounded-lg border-gray-300 text-sm focus:border-brand focus:ring-brand"></textarea>
                                    <div class="flex flex-col gap-1">
                                        <button type="button" @click="geser(b.pertanyaan, k, -1)" class="rounded px-2 text-xs text-gray-600 hover:bg-gray-100">&uarr;</button>
                                        <button type="button" @click="geser(b.pertanyaan, k, 1)" class="rounded px-2 text-xs text-gray-600 hover:bg-gray-100">&darr;</button>
                                    </div>
                                    <button type="button" @click="b.pertanyaan.splice(k, 1)" class="rounded px-2 py-1 text-xs text-rose-600 hover:bg-rose-50">Hapus</button>
                                </div>
                                <div class="grid gap-2 pl-6 sm:grid-cols-3">
                                    <label class="text-xs text-gray-600">Tipe jawaban
                                        <select x-model="p.tipe" @change="gantiTipe(p)" class="mt-0.5 w-full rounded-lg border-gray-300 py-1 text-sm focus:border-brand focus:ring-brand">
                                            @foreach (\App\Models\TemplateWawancaraPertanyaan::TIPE as $k => $label)
                                                <option value="{{ $k }}">{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                    <label class="text-xs text-gray-600">Sub-aspek (opsional)
                                        <input x-model="p.sub_aspek" class="mt-0.5 w-full rounded-lg border-gray-300 py-1 text-sm focus:border-brand focus:ring-brand">
                                    </label>
                                    <label class="inline-flex items-center gap-2 pt-4 text-xs text-gray-600">
                                        <input type="checkbox" x-model="p.wajib" class="rounded border-gray-300 text-brand focus:ring-brand"> Wajib dijawab
                                    </label>
                                    <label class="text-xs text-gray-600 sm:col-span-3">Tujuan / indikator untuk pewawancara (opsional)
                                        <input x-model="p.penjelasan" class="mt-0.5 w-full rounded-lg border-gray-300 py-1 text-sm focus:border-brand focus:ring-brand">
                                    </label>
                                    <div class="sm:col-span-3" x-show="p.tipe !== 'teks'">
                                        <p class="text-xs text-gray-600">Pilihan jawaban (urut dari kiri ke kanan; kolom kosong tetap tampil kosong di cetakan)</p>
                                        <div class="mt-1 flex flex-wrap gap-2">
                                            <template x-for="(o, n) in p.opsi" :key="n">
                                                <div class="flex items-center gap-1">
                                                    <input x-model="p.opsi[n]" class="w-36 rounded-lg border-gray-300 py-1 text-sm focus:border-brand focus:ring-brand">
                                                    <button type="button" @click="p.opsi.splice(n, 1)" class="text-xs text-gray-400 hover:text-rose-600">&times;</button>
                                                </div>
                                            </template>
                                            <button type="button" @click="p.opsi.push('')" class="rounded-lg border border-dashed border-gray-300 px-2 py-1 text-xs text-gray-600 hover:bg-gray-50">+ pilihan</button>
                                        </div>
                                    </div>
                                    <label class="text-xs text-gray-600 sm:col-span-3">Isian lanjutan (opsional, mis. &ldquo;Jika ya, sebutkan…&rdquo;)
                                        <input x-model="p.tindak_lanjut" class="mt-0.5 w-full rounded-lg border-gray-300 py-1 text-sm focus:border-brand focus:ring-brand">
                                    </label>
                                </div>
                            </div>
                        </template>
                    </div>
                    <div class="border-t border-gray-100 px-4 py-2">
                        <button type="button" @click="tambahSoal(i)" class="text-sm font-semibold text-brand hover:underline">+ Pertanyaan</button>
                    </div>
                </div>
            </template>

            <div class="flex flex-wrap items-center justify-between gap-3">
                <button type="button" @click="tambahBagian()" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-sm font-semibold text-gray-700 hover:bg-gray-50">+ Bagian</button>
                <button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Simpan template</button>
            </div>
        </form>
        @endif
    </div>
@endsection
