<?php

namespace App\Http\Controllers\Hrd;

use App\Http\Controllers\Controller;
use App\Models\Hrd\AturanBpjs;
use App\Models\Hrd\KepesertaanBpjs;
use App\Models\Hrd\RiwayatKaryawan;
use App\Models\Karyawan;
use App\Services\Hrd\Bpjs;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Kepesertaan & iuran BPJS per karyawan (HRD Fase 5) — di balik brankas.hrd (dasar upah = angka gaji).
 */
class BpjsKaryawanController extends Controller
{
    public function index(Request $request): View
    {
        $tanggal = $this->tanggal($request->query('per'));
        $karyawan = Karyawan::where('status', 'aktif')->orderBy('nama')->get();

        return view('hrd.bpjs.index', [
            'tanggal' => $tanggal,
            'rows' => $karyawan->map(fn ($k) => [$k, Bpjs::untuk($k->kode, $tanggal)]),
        ]);
    }

    public function show(Request $request, string $kode): View
    {
        $k = Karyawan::findOrFail($kode);
        $tanggal = $this->tanggal($request->query('per'));

        return view('hrd.bpjs.show', [
            'k' => $k,
            'kp' => KepesertaanBpjs::find($k->kode),
            'tanggal' => $tanggal,
            'hasil' => Bpjs::untuk($k->kode, $tanggal),
        ]);
    }

    public function update(Request $request, string $kode): RedirectResponse
    {
        $k = Karyawan::findOrFail($kode);
        $data = $request->validate([
            'ikut' => ['array'],
            'ikut.*' => ['in:'.implode(',', array_keys(AturanBpjs::PROGRAM))],
            'gaji' => ['array'],
            'gaji.dasar_upah' => ['nullable', 'regex:/^\d{1,12}$/'],
            'keterangan' => ['nullable', 'string', 'max:500'],
        ], ['gaji.dasar_upah.regex' => 'Dasar upah harus angka rupiah utuh.']);

        $ikut = $data['ikut'] ?? [];
        $kp = KepesertaanBpjs::firstOrNew(['kode_karyawan' => $k->kode]);
        $lamaIkut = $kp->exists ? array_keys(array_filter($kp->ikut())) : array_keys(AturanBpjs::PROGRAM);
        foreach (array_keys(AturanBpjs::PROGRAM) as $p) {
            $kp->{$p} = in_array($p, $ikut, true);
        }
        $dasarBaru = ($data['gaji']['dasar_upah'] ?? '') === '' ? null : (string) (int) $data['gaji']['dasar_upah'];
        $dasarBerubah = $kp->exists ? $kp->dasar_upah !== $dasarBaru : $dasarBaru !== null;
        $kp->dasar_upah = $dasarBaru;
        $kp->keterangan = $data['keterangan'] ?? null;
        $kp->save();

        $baruIkut = array_keys(array_filter($kp->ikut()));
        $sekarang = now();
        if ($lamaIkut !== $baruIkut) {
            $nama = fn ($l) => $l ? implode(', ', array_map(fn ($p) => strtoupper($p), $l)) : 'tidak ada';
            RiwayatKaryawan::create(['kode_karyawan' => $k->kode, 'id_pengguna' => $request->user()->id_pengguna, 'sumber' => 'bpjs',
                'kolom' => 'bpjs_program', 'nilai_lama' => $nama($lamaIkut), 'nilai_baru' => $nama($baruIkut), 'rahasia' => false, 'dibuat_pada' => $sekarang]);
        }
        if ($dasarBerubah) {
            RiwayatKaryawan::create(['kode_karyawan' => $k->kode, 'id_pengguna' => $request->user()->id_pengguna, 'sumber' => 'bpjs',
                'kolom' => 'bpjs_dasar_upah', 'nilai_baru' => $dasarBaru === null ? 'kembali ke komponen Dasar BPJS' : null,
                'rahasia' => true, 'dibuat_pada' => $sekarang]);
        }

        return redirect()->route('hrd.bpjs.show', $k->kode)->with('status', 'Kepesertaan BPJS disimpan.');
    }

    private function tanggal(?string $v): Carbon
    {
        try {
            return $v ? Carbon::parse($v)->startOfDay() : now()->startOfDay();
        } catch (\Throwable) {
            return now()->startOfDay();
        }
    }
}
