<?php

namespace App\Http\Controllers\Hrd;

use App\Exceptions\AppException;
use App\Http\Controllers\Controller;
use App\Models\Hrd\LogAkses;
use App\Models\Hrd\PaketGaji;
use App\Models\Hrd\PembayaranGaji;
use App\Models\Hrd\PengaturanHrd;
use App\Services\Hrd\BayarGaji;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Sisi HRD pembayaran gaji (Fase 7a) — di balik brankas: setelan cara bayar, siapkan / tarik pembayaran,
 * unduh berkas transfer. Pencatatan pembayaran oleh keuangan ada di PersetujuanGajiController.
 */
class PembayaranGajiController extends Controller
{
    public function index(): View
    {
        return view('hrd.pembayaran-gaji.index', [
            'cara' => BayarGaji::cara(),
            'setelan' => PengaturanHrd::with('pengubah')->find(BayarGaji::KUNCI_CARA),
            'log' => LogAkses::with('pengguna')->where('kejadian', 'pengaturan')->orderByDesc('dibuat_pada')->limit(20)->get(),
            'paket' => PaketGaji::with('pembayaran')->whereIn('status', ['disetujui', 'dibayar'])->orderByDesc('periode')->limit(24)->get(),
        ]);
    }

    public function simpanCara(Request $request): RedirectResponse
    {
        $data = $request->validate(['cara' => ['required', 'in:'.implode(',', array_keys(PembayaranGaji::CARA))]]);
        $berubah = BayarGaji::aturCara($data['cara'], $request->user());

        return back()->with('status', $berubah ? 'Cara bayar gaji diubah. Berlaku untuk pembayaran yang disiapkan sesudah ini.' : 'Cara bayar tidak berubah.');
    }

    public function siapkan(Request $request, int $id): RedirectResponse
    {
        return $this->jalankan(fn () => BayarGaji::siapkan(PaketGaji::findOrFail($id), $request->user()),
            'Pembayaran disiapkan; keuangan sudah diberi tahu.');
    }

    public function tarik(Request $request, int $id): RedirectResponse
    {
        return $this->jalankan(fn () => BayarGaji::tarik($this->aktif($id), $request->user()), 'Pembayaran ditarik.');
    }

    public function berkas(int $id): Response|RedirectResponse
    {
        try {
            $p = $this->aktif($id);
            $isi = BayarGaji::berkas($p);
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return response($isi, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="transfer-gaji-'.$p->paket->periode->format('Y-m').'.csv"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    private function aktif(int $idPaket): PembayaranGaji
    {
        $p = PaketGaji::findOrFail($idPaket)->pembayaran;
        if (! $p) {
            throw new AppException(404, 'Paket ini belum punya pembayaran yang disiapkan.');
        }

        return $p;
    }

    private function jalankan(callable $f, string $pesan): RedirectResponse
    {
        try {
            $f();
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', $pesan);
    }
}
