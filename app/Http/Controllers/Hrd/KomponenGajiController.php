<?php

namespace App\Http\Controllers\Hrd;

use App\Http\Controllers\Controller;
use App\Models\Hrd\KomponenGaji;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Master Komponen Gaji (HRD Fase 3). Hanya STRUKTUR (tanpa angka per orang) → memakai matriks hak akses
 * biasa (`hrd-komponen-gaji`), tidak butuh brankas.
 */
class KomponenGajiController extends Controller
{
    public function index(): View
    {
        return view('hrd.komponen.index', [
            'pemegang' => \App\Services\Hrd\BrankasHrd::hakEksplisit(request()->user()),
            'rows' => KomponenGaji::orderBy('jenis')->orderBy('urutan')->orderBy('kode')->get(),
        ]);
    }

    public function create(): View
    {
        return view('hrd.komponen.form', [
            'row' => new KomponenGaji(['jenis' => 'pendapatan', 'cara_hitung' => 'tetap', 'prorata' => true, 'kena_pph' => true,
                'objek_pph' => 'teratur', 'dasar_bpjs' => false, 'urutan' => 100, 'aktif' => true]),
            'baru' => true, 'terpakai' => false, 'dasar' => $this->calonDasar(null), 'dasarHadir' => $this->calonDasar(null, true),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        KomponenGaji::create($this->validasi($request, null));

        return redirect()->route('hrd.komponen.index')->with('status', 'Komponen gaji ditambahkan.');
    }

    public function edit(string $kode): View
    {
        $row = KomponenGaji::findOrFail($kode);

        return view('hrd.komponen.form', ['row' => $row, 'baru' => false, 'terpakai' => $row->terpakai(), 'dasar' => $this->calonDasar($row), 'dasarHadir' => $this->calonDasar($row, true)]);
    }

    public function update(Request $request, string $kode): RedirectResponse
    {
        $row = KomponenGaji::findOrFail($kode);
        $row->update($this->validasi($request, $row));

        return redirect()->route('hrd.komponen.index')->with('status', 'Komponen gaji diperbarui.');
    }

    public function destroy(string $kode): RedirectResponse
    {
        $row = KomponenGaji::findOrFail($kode);
        if ($row->terpakai()) {
            return back()->with('error', "Komponen \"{$row->nama}\" sudah dipakai di gaji karyawan / templat — nonaktifkan saja.");
        }
        $row->delete();

        return redirect()->route('hrd.komponen.index')->with('status', 'Komponen gaji dihapus.');
    }

    /** @return array<string,string> komponen yang boleh dipersenkan (`hadir`: juga tunjangan per hari hadir, untuk potongan absensi) */
    private function calonDasar(?KomponenGaji $row, bool $hadir = false): array
    {
        return KomponenGaji::where(fn ($q) => $q->whereIn('cara_hitung', KomponenGaji::DASAR_PERSEN)->when($hadir, fn ($w) => $w->orWhere('dari_absensi', true)))->where('jenis', 'pendapatan')
            ->when($row?->kode, fn ($q, $kode) => $q->where('kode', '!=', $kode))->orderBy('urutan')->pluck('nama', 'kode')->all();
    }

    private function validasi(Request $request, ?KomponenGaji $row): array
    {
        $data = $request->validate([
            'kode' => $row ? ['prohibited'] : ['required', 'string', 'max:20', 'regex:/^[A-Z0-9_]+$/', Rule::unique('hrd_komponen_gaji', 'kode')],
            'nama' => ['required', 'string', 'max:255'],
            'jenis' => ['required', Rule::in(array_keys(KomponenGaji::JENIS))],
            'cara_hitung' => ['required', Rule::in(array_keys(KomponenGaji::CARA))],
            'mode_bawaan' => ['nullable', Rule::in(array_keys(KomponenGaji::MODE))],
            'satuan' => ['nullable', 'required_if:cara_hitung,satuan', 'string', 'max:20'],
            'kode_dasar' => ['nullable', 'required_if:cara_hitung,persen', Rule::in(array_keys($this->calonDasar($row)))],
            'persen' => ['nullable', 'required_if:cara_hitung,persen', 'regex:/^\d{1,3}([.,]\d{1,2})?$/'],
            'kode_dasar_hadir' => ['nullable', Rule::in(array_keys($this->calonDasar($row, true)))],
            'dasar_prorata' => ['nullable', Rule::in(array_keys(KomponenGaji::DASAR_PRORATA))],
            'objek_pph' => ['required', Rule::in(array_keys(KomponenGaji::OBJEK_PPH))],
            'urutan' => ['required', 'integer', 'min:0', 'max:9999'],
            'keterangan' => ['nullable', 'string'],
        ], ['kode.regex' => 'Kode hanya huruf besar, angka, dan garis bawah (mis. TJAB).',
            'satuan.required_if' => 'Isi nama satuannya, mis. jam.', 'kode_dasar.required_if' => 'Pilih komponen yang dipersenkan.',
            'persen.required_if' => 'Isi persentasenya.', 'persen.regex' => 'Persentase paling banyak dua angka di belakang koma.']);
        $cara = $data['cara_hitung'];
        if ($cara === 'absensi') {
            if ($data['jenis'] !== 'potongan') {
                throw \Illuminate\Validation\ValidationException::withMessages(['jenis' => 'Cara hitung dari rekap absensi hanya untuk komponen berjenis Potongan.']);
            }
            if ($request->boolean('aktif') && KomponenGaji::where('cara_hitung', 'absensi')->where('aktif', true)->when($row, fn ($q) => $q->where('kode', '!=', $row->kode))->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['cara_hitung' => 'Potongan absensi yang aktif hanya boleh satu, supaya tidak terpotong dua kali.']);
            }
        }
        $dasarHadir = $data['kode_dasar_hadir'] ?? null;
        unset($data['kode_dasar_hadir']);
        $data = ['sifat' => KomponenGaji::sifatDari($cara),
            'mode_bawaan' => in_array($cara, ['tetap', 'bulanan', 'absensi'], true) ? 'otomatis' : ($data['mode_bawaan'] ?? 'otomatis'),
            'satuan' => $cara === 'satuan' ? $data['satuan'] : null,
            'kode_dasar' => match ($cara) { 'persen' => $data['kode_dasar'], 'absensi' => $dasarHadir, default => null },
            'dari_absensi' => $cara === 'satuan' && $data['jenis'] === 'pendapatan' && $request->boolean('dari_absensi'),
            'persen' => $cara === 'persen' ? str_replace(',', '.', $data['persen']) : null,
            // Satuan & isian bulanan sudah mengikuti jumlah nyatanya, jadi tak pernah diprorata lagi.
            'prorata' => ! in_array($cara, ['satuan', 'bulanan', 'absensi'], true) && $request->boolean('prorata'),
        ] + $data;
        $data += [
            'kena_pph' => $request->boolean('kena_pph'),
            'dasar_bpjs' => $request->boolean('dasar_bpjs'),
            'aktif' => $request->boolean('aktif'),
        ];

        $perujuk = $row ? KomponenGaji::where('kode_dasar', $row->kode)->pluck('cara_hitung') : collect();
        if (! in_array($cara, KomponenGaji::DASAR_PERSEN, true) && ($perujuk->contains('persen') || ($perujuk->contains('absensi') && ! $data['dari_absensi']))) {
            throw \Illuminate\Validation\ValidationException::withMessages(['cara_hitung' => 'Komponen ini menjadi dasar persentase komponen lain, jadi cara hitungnya tidak bisa diganti ke pilihan itu.']);
        }
        // Komponen yang sudah dipakai: jenis & sifat terkunci — mengubahnya membalik hitungan riwayat
        // (pendapatan jadi potongan) atau meninggalkan nominal tetap yang tak lagi terbaca.
        if ($row && $row->terpakai() && ($data['jenis'] !== $row->jenis || $data['sifat'] !== $row->sifat)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['jenis' => 'Komponen sudah dipakai — jenisnya tak bisa diubah, dan cara hitungnya tak bisa berpindah antara nilai tetap dan isian bulanan / per satuan. Buat komponen baru, lalu nonaktifkan yang ini.']);
        }

        return $data;
    }
}
