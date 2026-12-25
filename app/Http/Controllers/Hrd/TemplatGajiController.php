<?php

namespace App\Http\Controllers\Hrd;

use App\Http\Controllers\Controller;
use App\Models\Hrd\KomponenGaji;
use App\Models\Hrd\TemplatGaji;
use App\Models\Hrd\TemplatGajiRinci;
use App\Services\Hrd\GajiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Templat gaji per golongan / jabatan (HRD Fase 3). Nominalnya terenkripsi → seluruh layar di balik
 * middleware brankas.hrd. Templat hanya PENGISI AWAL form gaji karyawan; mengubah templat tidak mengubah
 * gaji karyawan yang sudah ditetapkan.
 */
class TemplatGajiController extends Controller
{
    public function index(): View
    {
        $komponen = KomponenGaji::all()->keyBy('kode');

        return view('hrd.templat.index', [
            'rows' => TemplatGaji::with('rinci')->orderBy('golongan')->orderBy('nama')->get()
                ->map(fn ($t) => [$t, GajiService::rekap($t->nominal(), $komponen)]),
        ]);
    }

    public function create(): View
    {
        return $this->form(new TemplatGaji(['aktif' => true]), true);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->simpan(new TemplatGaji, $request);

        return redirect()->route('hrd.templat.index')->with('status', 'Templat gaji ditambahkan.');
    }

    public function edit(int $id): View
    {
        return $this->form(TemplatGaji::with('rinci')->findOrFail($id), false);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $this->simpan(TemplatGaji::findOrFail($id), $request);

        return redirect()->route('hrd.templat.index')->with('status', 'Templat gaji diperbarui.');
    }

    public function destroy(int $id): RedirectResponse
    {
        TemplatGaji::findOrFail($id)->delete();

        return redirect()->route('hrd.templat.index')->with('status', 'Templat gaji dihapus. Gaji karyawan yang sudah ditetapkan tidak berubah.');
    }

    private function form(TemplatGaji $row, bool $baru): View
    {
        $nilai = $baru ? [] : $row->nominal();
        $komponen = KomponenGaji::tetapAktif();
        // Komponen yang kini nonaktif tapi masih ada di templat tetap ditampilkan supaya bisa dikosongkan.
        $lain = KomponenGaji::whereIn('kode', array_keys($nilai))->whereNotIn('kode', $komponen->pluck('kode'))->get();

        return view('hrd.templat.form', ['row' => $row, 'baru' => $baru, 'komponen' => $komponen->concat($lain), 'nilai' => $nilai]);
    }

    private function simpan(TemplatGaji $t, Request $request): void
    {
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:255'],
            'golongan' => ['nullable', 'string', 'max:50'],
            'jabatan' => ['nullable', 'string', 'max:255'],
            'keterangan' => ['nullable', 'string'],
            'gaji' => ['array'],
            'gaji.*' => ['nullable', 'regex:/^\d{1,12}$/'],
        ], ['gaji.*.regex' => 'Nominal harus angka rupiah utuh.']);
        $nominal = $data['gaji'] ?? [];
        $boleh = KomponenGaji::where('cara_hitung', 'tetap')->pluck('kode')->all();

        DB::transaction(function () use ($t, $data, $nominal, $boleh, $request) {
            $t->fill(collect($data)->only(['nama', 'golongan', 'jabatan', 'keterangan'])->all() + ['aktif' => $request->boolean('aktif')])->save();
            foreach ($nominal as $kode => $v) {
                if (! in_array($kode, $boleh, true)) {
                    continue;
                }
                $v = GajiService::normal($v);
                if ($v === null) {
                    TemplatGajiRinci::where('id_templat', $t->id)->where('kode_komponen', $kode)->delete();
                } else {
                    TemplatGajiRinci::updateOrCreate(['id_templat' => $t->id, 'kode_komponen' => $kode], ['nominal' => $v]);
                }
            }
        });
    }
}
