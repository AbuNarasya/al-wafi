<?php

namespace App\Http\Controllers\Hrd;

use App\Http\Controllers\Controller;
use App\Models\Hrd\AturanAbsen;
use App\Models\Hrd\KomponenGaji;
use App\Models\Hrd\PengaturanHrd;
use App\Services\Hrd\Absensi;
use App\Services\Hrd\IzinKaryawan;
use App\Support\Audit\Jejak;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Tingkat potongan telat, tanggal awal periode absensi, dan jatah cuti (HRD tahap E) — hak `hrd-komponen-gaji`. */
class AturanAbsensiController extends Controller
{
    public function index(): View
    {
        return view('hrd.absensi.aturan', [
            'aturan' => AturanAbsen::orderBy('lebih_dari')->get()->groupBy('jenis'),
            'awal' => Absensi::tanggalAwal(), 'batasi' => Absensi::batasi(), 'cuti' => IzinKaryawan::jatahCuti(),
            'potongan' => KomponenGaji::where('cara_hitung', 'absensi')->where('aktif', true)->first(),
            'hadir' => KomponenGaji::where('dari_absensi', true)->where('aktif', true)->pluck('nama'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'jenis' => ['required', Rule::in(array_keys(AturanAbsen::JENIS))],
            'lebih_dari' => ['nullable', 'integer', 'between:0,1440'],
            'cara' => ['required', Rule::in(array_keys(AturanAbsen::CARA))],
            'nilai' => ['required', 'regex:/^\d{1,9}([.,]\d{1,2})?$/'],
        ], ['nilai.regex' => 'Besarnya diisi angka.'], ['lebih_dari' => 'Batas menit', 'nilai' => 'Besarnya']);
        $nilai = str_replace(',', '.', $d['nilai']);
        if ((float) $nilai <= 0 || ($d['cara'] === 'persen' && (float) $nilai > 100) || ($d['cara'] === 'nominal' && str_contains($nilai, '.'))) {
            return back()->withInput()->with('error', $d['cara'] === 'persen' ? 'Persentase harus di antara 0 dan 100.' : 'Nominal harus rupiah utuh, lebih dari 0.');
        }
        $menit = in_array($d['jenis'], AturanAbsen::BERMENIT, true) ? (int) ($d['lebih_dari'] ?? 0) : 0;
        $a = AturanAbsen::updateOrCreate(['jenis' => $d['jenis'], 'lebih_dari' => $menit], ['cara' => $d['cara'], 'nilai' => $nilai]);
        $this->catat($request, $a->label().': '.($a->cara === 'persen' ? $nilai.'%' : 'Rp '.number_format((float) $nilai, 0, ',', '.')));

        return redirect()->route('hrd.aturan_absensi.index')->with('status', 'Aturan disimpan. Berlaku untuk bulan yang belum dikunci.');
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $a = AturanAbsen::findOrFail($id);
        $a->delete();
        $this->catat($request, 'Hapus '.$a->label());

        return redirect()->route('hrd.aturan_absensi.index')->with('status', 'Aturan dihapus.');
    }

    public function setelan(Request $request): RedirectResponse
    {
        $d = $request->validate(['awal' => ['required', 'integer', 'between:1,28'], 'cuti' => ['required', 'integer', 'between:0,60']], [], ['awal' => 'Tanggal awal', 'cuti' => 'Jatah cuti']);
        foreach ([Absensi::KUNCI_AWAL => (string) $d['awal'], IzinKaryawan::KUNCI_CUTI => (string) $d['cuti'], Absensi::KUNCI_BATASI => $request->boolean('batasi') ? '1' : '0'] as $kunci => $nilai) {
            PengaturanHrd::updateOrCreate(['kunci' => $kunci], ['nilai' => $nilai, 'diubah_oleh' => $request->user()->id_pengguna]);
        }
        $this->catat($request, "Periode mulai tanggal {$d['awal']}, jatah cuti {$d['cuti']} hari, batas potongan ".($request->boolean('batasi') ? 'aktif' : 'mati'));

        return redirect()->route('hrd.aturan_absensi.index')->with('status', 'Setelan absensi disimpan. Bulan yang sudah dikunci tidak berubah.');
    }

    private function catat(Request $request, string $detail): void
    {
        Jejak::catat('ubah_aturan_absensi', ['modul' => 'hrd-komponen-gaji', 'ref_jenis' => 'AturanAbsensi', 'ref_id' => '-', 'detail' => $detail, 'id_pengguna' => $request->user()->id_pengguna]);
    }
}
