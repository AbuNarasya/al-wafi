<?php

namespace App\Http\Controllers\Hrd;

use App\Exceptions\AppException;
use App\Http\Controllers\Controller;
use App\Models\CoaDetail;
use App\Models\Hrd\AkunPenggajian;
use App\Models\Hrd\KomponenGaji;
use App\Models\Hrd\PaketGaji;
use App\Services\Hrd\JurnalGaji;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Sisi KEUANGAN penggajian (HRD Fase 6b) — tanpa brankas: hanya ringkasan jurnal (per akun & bagian),
 * keputusan setujui / tolak / batalkan, dan pemetaan akun. Hak `hrd-persetujuan-gaji`.
 */
class PersetujuanGajiController extends Controller
{
    public function index(): View
    {
        return view('hrd.persetujuan-gaji.index', [
            'paket' => PaketGaji::with(['pengaju', 'pemutus'])->where('status', '!=', 'draf')->orWhereNotNull('catatan_keuangan')
                ->orderByDesc('periode')->get(),
        ]);
    }

    public function show(int $id): View
    {
        $paket = PaketGaji::with(['pengaju', 'pemutus', 'jurnal'])->findOrFail($id);
        $lalu = PaketGaji::whereDate('periode', '<', $paket->periode->toDateString())->whereNotNull('ringkasan_jurnal')
            ->orderByDesc('periode')->first();

        return view('hrd.persetujuan-gaji.show', [
            'paket' => $paket,
            'lalu' => $lalu,
            'rekap' => $this->rekapAkun($paket->ringkasan_jurnal),
            'rekapLalu' => $this->rekapAkun($lalu?->ringkasan_jurnal),
        ]);
    }

    public function setujui(Request $request, int $id): RedirectResponse
    {
        return $this->putus(fn () => JurnalGaji::setujui(PaketGaji::findOrFail($id), $request->user()), 'Paket gaji disetujui; jurnal diposting.');
    }

    public function tolak(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate(['catatan' => ['required', 'string', 'max:1000']], ['catatan.required' => 'Tulis alasan penolakan untuk HRD.']);

        return $this->putus(fn () => JurnalGaji::tolak(PaketGaji::findOrFail($id), $request->user(), $data['catatan']), 'Paket gaji dikembalikan ke HRD.');
    }

    public function batalkan(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate(['catatan' => ['required', 'string', 'max:1000']], ['catatan.required' => 'Tulis alasan pembatalan.']);

        return $this->putus(fn () => JurnalGaji::batalkan(PaketGaji::findOrFail($id), $request->user(), $data['catatan']), 'Paket gaji dibatalkan; jurnal dibalik dan paket kembali Draf.');
    }

    // ── Pemetaan akun ────────────────────────────────────────────────────

    public function akun(): View
    {
        return view('hrd.persetujuan-gaji.akun', [
            'peta' => AkunPenggajian::peta(),
            'komponen' => KomponenGaji::orderBy('jenis')->orderBy('urutan')->get(),
            'coa' => CoaDetail::orderBy('kode_coa')->get(['kode_coa', 'nama_coa']),
            'kurang' => JurnalGaji::kekuranganAkun(),
        ]);
    }

    public function simpanAkun(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'akun' => ['array'],
            'akun.*' => ['nullable', 'exists:coa_detail,kode_coa'],
            'komponen' => ['array'],
            'komponen.*' => ['nullable', 'exists:coa_detail,kode_coa'],
        ]);
        foreach (array_intersect_key($data['akun'] ?? [], AkunPenggajian::KUNCI) as $kunci => $kode) {
            AkunPenggajian::updateOrCreate(['kunci' => $kunci], ['kode_coa' => $kode ?: null, 'diubah_oleh' => $request->user()->id_pengguna]);
        }
        foreach ($data['komponen'] ?? [] as $kode => $coa) {
            KomponenGaji::whereKey($kode)->update(['kode_coa' => $coa ?: null]);
        }
        $kurang = JurnalGaji::kekuranganAkun();

        return redirect()->route('hrd.akun_penggajian.index')
            ->with($kurang ? 'error' : 'status', $kurang ? 'Disimpan, tetapi belum lengkap: '.implode(' ', $kurang) : 'Akun penggajian disimpan dan lengkap.');
    }

    /** @return array<string,array{nama:string,debet:int,kredit:int}> */
    private function rekapAkun(?array $ringkasan): array
    {
        $r = [];
        foreach ($ringkasan['baris'] ?? [] as $l) {
            $r[$l['kode_coa']] ??= ['nama' => $l['nama_coa'], 'debet' => 0, 'kredit' => 0];
            $r[$l['kode_coa']]['debet'] += $l['debet'];
            $r[$l['kode_coa']]['kredit'] += $l['kredit'];
        }
        ksort($r);

        return $r;
    }

    private function putus(callable $f, string $pesan): RedirectResponse
    {
        try {
            $paket = $f();
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('hrd.persetujuan_gaji.show', $paket->id)->with('status', $pesan);
    }
}
