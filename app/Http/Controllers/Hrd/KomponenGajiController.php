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
            'rows' => KomponenGaji::orderBy('jenis')->orderBy('urutan')->orderBy('kode')->get(),
        ]);
    }

    public function create(): View
    {
        return view('hrd.komponen.form', [
            'row' => new KomponenGaji(['jenis' => 'pendapatan', 'sifat' => 'tetap', 'kena_pph' => true,
                'objek_pph' => 'teratur', 'dasar_bpjs' => false, 'urutan' => 100, 'aktif' => true]),
            'baru' => true, 'terpakai' => false,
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

        return view('hrd.komponen.form', ['row' => $row, 'baru' => false, 'terpakai' => $row->terpakai()]);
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

    private function validasi(Request $request, ?KomponenGaji $row): array
    {
        $data = $request->validate([
            'kode' => $row ? ['prohibited'] : ['required', 'string', 'max:20', 'regex:/^[A-Z0-9_]+$/', Rule::unique('hrd_komponen_gaji', 'kode')],
            'nama' => ['required', 'string', 'max:255'],
            'jenis' => ['required', Rule::in(array_keys(KomponenGaji::JENIS))],
            'sifat' => ['required', Rule::in(array_keys(KomponenGaji::SIFAT))],
            'objek_pph' => ['required', Rule::in(array_keys(KomponenGaji::OBJEK_PPH))],
            'urutan' => ['required', 'integer', 'min:0', 'max:9999'],
            'keterangan' => ['nullable', 'string'],
        ], ['kode.regex' => 'Kode hanya huruf besar, angka, dan garis bawah (mis. TJAB).']);
        $data += [
            'kena_pph' => $request->boolean('kena_pph'),
            'dasar_bpjs' => $request->boolean('dasar_bpjs'),
            'aktif' => $request->boolean('aktif'),
        ];

        // Komponen yang sudah dipakai: jenis & sifat terkunci — mengubahnya membalik hitungan riwayat
        // (pendapatan jadi potongan) atau meninggalkan nominal tetap yang tak lagi terbaca.
        if ($row && $row->terpakai() && ($data['jenis'] !== $row->jenis || $data['sifat'] !== $row->sifat)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['jenis' => 'Komponen sudah dipakai — jenis & sifatnya tak bisa diubah. Buat komponen baru, lalu nonaktifkan yang ini.']);
        }

        return $data;
    }
}
