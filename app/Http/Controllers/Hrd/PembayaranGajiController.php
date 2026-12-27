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
 * Sisi HRD pembayaran gaji (Fase 7a) — di balik brankas: setelan cara bayar, siapkan / tarik pembayaran,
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
            'menunggu' => $keuangan ? PembayaranGaji::with(['paket', 'penyiap'])->where('status', 'siap')->orderBy('id')->get() : collect(),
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

        return back()->with('status', $berubah ? 'Cara bayar gaji diubah. Berlaku untuk pembayaran yang disiapkan sesudah ini.' : 'Cara bayar tidak berubah.');
    }

    /** Pembayaran satu paket: gelombang yang sudah ada, dan posisi tiap karyawan untuk menyusun gelombang berikutnya. */
    public function show(int $id): View|RedirectResponse
    {
        $paket = PaketGaji::with(['pembayaran.rekening', 'pembayaran.penyiap'])->findOrFail($id);
        if (! $paket->final()) {
            return redirect()->route('hrd.penggajian.show', $paket->id)->with('error', 'Pembayaran baru bisa disiapkan setelah paket disetujui keuangan.');
        }

        return view('hrd.pembayaran-gaji.show', [
            'paket' => $paket, 'cara' => BayarGaji::cara(), 'r' => BayarGaji::ringkasan($paket),
            'posisi' => BayarGaji::posisi($paket),
        ]);
    }

    public function siapkan(Request $request, int $id): RedirectResponse
    {
        // Satu isian JSON {id slip: rupiah}, bukan satu isian per orang: ratusan karyawan akan melewati max_input_vars.
        $data = $request->validate([
            'metode' => ['required', 'in:'.implode(',', array_keys(PembayaranGaji::METODE))],
            'pilihan' => ['required', 'json'],
        ], ['pilihan.required' => 'Centang dulu karyawan yang akan dibayar.']);
        $pilihan = json_decode($data['pilihan'], true);
        if (! is_array($pilihan) || ! $pilihan) {
            return back()->with('error', 'Centang dulu karyawan yang akan dibayar.');
        }
        foreach ($pilihan as $slip => $n) {
            if (! is_int($slip) || ! preg_match('/^\d{1,12}$/', is_scalar($n) ? (string) $n : '')) {
                return back()->with('error', 'Nominal pembayaran harus berupa angka bulat.');
            }
            $pilihan[$slip] = (int) $n;
        }

        return $this->jalankan(fn () => BayarGaji::siapkan(PaketGaji::findOrFail($id), $request->user(), $pilihan, $data['metode']),
            'Pembayaran disiapkan; keuangan sudah diberi tahu.');
    }

    public function tarik(Request $request, int $id, int $bayar): RedirectResponse
    {
        return $this->jalankan(fn () => BayarGaji::tarik($this->gelombang($id, $bayar), $request->user()), 'Pembayaran ditarik.');
    }

    /** Tanda terima gaji tunai, satu lembar per orang supaya penerima tak melihat gaji rekannya. */
    public function tandaTerima(int $id, int $bayar): View
    {
        $p = $this->gelombang($id, $bayar);
        abort_unless($p->metode === 'tunai' && $p->status !== 'batal', 404);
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
