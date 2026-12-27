<?php

namespace App\Http\Controllers\Hrd;

use App\Exceptions\AppException;
use App\Http\Controllers\Controller;
use App\Models\Hrd\LogAkses;
use App\Models\Hrd\PaketGaji;
use App\Models\Hrd\PembayaranGaji;
use App\Models\Hrd\PengaturanHrd;
use App\Services\Hrd\BayarGaji;
use App\Services\Hrd\BrankasHrd;
use App\Services\Hrd\BrankasTerkunci;
use App\Services\Hrd\LaporanGaji;
use App\Support\Akses;
use App\Support\Instans;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Sisi HRD pembayaran gaji (Fase 7a) — di balik brankas: setelan cara bayar, serahkan daftar gaji, siapkan / tarik pembayaran,
 * unduh berkas transfer, cetak tanda terima gaji tunai. Pencatatan pembayaran oleh keuangan ada di PersetujuanGajiController.
 * index() dipakai BERSAMA (di luar middleware brankas): keuangan melihat gelombang yang menunggu dicatat, sedangkan
 * setelan cara bayar dan penyiapan gelombang hanya tampil bila brankas sesi ini terbuka.
 */
class PembayaranGajiController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        abort_unless(Instans::modulHidup(BrankasHrd::MODUL), 404);
        $user = $request->user();
        $keuangan = Akses::boleh('hrd-persetujuan-gaji', 'lihat');
        $brankas = BrankasHrd::terbuka();
        $calonHrd = BrankasHrd::hakEksplisit($user) || BrankasHrd::pegangan($user) !== null;
        abort_unless($keuangan || $brankas || $calonHrd, 403);
        // HRD yang bukan keuangan tak punya apa-apa untuk dilihat di sini sebelum brankasnya dibuka.
        if (! $brankas && (! $keuangan || $request->boolean('hrd'))) {
            session()->put('hrd_tujuan', route('hrd.pembayaran_gaji.index'));

            return redirect()->route('hrd.brankas.index')->with('error', (new BrankasTerkunci)->getMessage());
        }

        return view('hrd.pembayaran-gaji.index', [
            'keuangan' => $keuangan, 'brankas' => $brankas, 'calonHrd' => $calonHrd,
            'menunggu' => $keuangan ? PembayaranGaji::with(['paket', 'penyiap', 'pemilih'])->whereIn('status', ['diminta', 'siap'])->orderByDesc('status')->orderBy('id')->get() : collect(),
            'cara' => BayarGaji::cara(),
            'setelan' => PengaturanHrd::with('pengubah')->find(BayarGaji::KUNCI_CARA),
            'log' => $brankas ? LogAkses::with('pengguna')->where('kejadian', 'pengaturan')->orderByDesc('dibuat_pada')->limit(20)->get() : collect(),
            'paket' => PaketGaji::with('pembayaran')->whereIn('status', PaketGaji::FINAL)->orderByDesc('periode')->limit(24)->get()
                ->map(fn ($p) => ['paket' => $p, 'r' => BayarGaji::ringkasan($p)]),
        ]);
    }

    public function simpanCara(Request $request): RedirectResponse
    {
        $data = $request->validate(['cara' => ['required', 'in:'.implode(',', array_keys(PembayaranGaji::CARA))]]);
        $berubah = BayarGaji::aturCara($data['cara'], $request->user());

        return back()->with('status', $berubah ? 'Cara bayar gaji diubah. Berlaku untuk gelombang sesudah ini.' : 'Cara bayar tidak berubah.');
    }

    /**
     * Pembayaran satu paket dari sisi HRD: menyerahkan daftar gaji bersih (cara A) atau membuat berkas untuk gelombang
     * yang dipilih keuangan (cara B). Siapa yang didahulukan ditentukan keuangan, bukan di sini.
     */
    public function show(int $id): View|RedirectResponse
    {
        $paket = PaketGaji::with(['pembayaran.rekening', 'pembayaran.penyiap', 'pembayaran.pemilih', 'pembayaran.orang', 'penyerah'])->findOrFail($id);
        if (! $paket->final()) {
            return redirect()->route('hrd.penggajian.show', $paket->id)->with('error', 'Pembayaran baru bisa dimulai setelah paket disetujui keuangan.');
        }
        $posisi = BayarGaji::posisi($paket);

        return view('hrd.pembayaran-gaji.show', [
            'paket' => $paket, 'cara' => BayarGaji::cara(), 'r' => BayarGaji::ringkasan($paket), 'posisi' => $posisi,
            'basi' => BayarGaji::daftarBasi($paket, $posisi),
            'permintaan' => $paket->pembayaran->where('status', 'diminta')->mapWithKeys(fn ($g) => [$g->id => BayarGaji::rupiahPermintaan($g, $posisi)]),
        ]);
    }

    public function serahkan(Request $request, int $id): RedirectResponse
    {
        return $this->jalankan(fn () => BayarGaji::serahkan(PaketGaji::findOrFail($id), $request->user()), 'Daftar gaji diserahkan; keuangan sudah diberi tahu.');
    }

    public function tarikDaftar(Request $request, int $id): RedirectResponse
    {
        return $this->jalankan(fn () => BayarGaji::tarikDaftar(PaketGaji::findOrFail($id), $request->user()), 'Daftar gaji ditarik dari keuangan.');
    }

    public function penuhi(Request $request, int $id, int $bayar): RedirectResponse
    {
        return $this->jalankan(fn () => BayarGaji::penuhi($this->gelombang($id, $bayar), $request->user()), 'Gelombang disiapkan; keuangan sudah diberi tahu.');
    }

    public function tarik(Request $request, int $id, int $bayar): RedirectResponse
    {
        return $this->jalankan(fn () => BayarGaji::tarik($this->gelombang($id, $bayar), $request->user()), 'Pembayaran ditarik.');
    }

    /** Tanda terima gaji tunai, satu lembar per orang supaya penerima tak melihat gaji rekannya. */
    public function tandaTerima(int $id, int $bayar): View
    {
        $p = $this->gelombang($id, $bayar);
        abort_unless($p->metode === 'tunai' && in_array($p->status, ['siap', 'dibayar'], true), 404);
        $baris = BayarGaji::barisGelombang($p)['baris'];
        BrankasHrd::catatUnduh('Tanda terima gaji '.$p->paket->namaPeriode()." gelombang {$p->gelombang} — ".count($baris).' orang');

        return view('hrd.pembayaran-gaji.tanda-terima', ['p' => $p, 'baris' => $baris, 'lembaga' => LaporanGaji::lembaga()]);
    }

    public function berkas(int $id, int $bayar): Response|RedirectResponse
    {
        try {
            $p = $this->gelombang($id, $bayar);
            $isi = BayarGaji::berkas($p);
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return response($isi, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="transfer-gaji-'.$p->paket->periode->format('Y-m').'-gelombang-'.$p->gelombang.'.csv"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    private function gelombang(int $idPaket, int $id): PembayaranGaji
    {
        return PembayaranGaji::where('id_paket', $idPaket)->findOrFail($id);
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
