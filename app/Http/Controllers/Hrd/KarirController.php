<?php

namespace App\Http\Controllers\Hrd;

use App\Exceptions\AppException;
use App\Http\Controllers\Controller;
use App\Models\Hrd\Lowongan;
use App\Services\Hrd\Rekrutmen;
use App\Support\Instans;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Lowongan & formulir lamaran PUBLIK (tahap F), tanpa akun. Lamaran ganda sengaja diterima apa adanya (ditandai di
 * layar HRD): menolaknya di sini akan membocorkan siapa saja yang sudah melamar.
 */
class KarirController extends Controller
{
    public function index(): View
    {
        $this->hidup();

        return view('karir.index', ['rows' => Lowongan::sedangMenerima()->with('bagian')->orderBy('batas_lamaran')->orderBy('posisi')->get()]);
    }

    public function show(string $token): View
    {
        $l = $this->lowongan($token);

        return view('karir.show', ['l' => $l, 'terima' => $l->menerima() && $l->pelamar()->count() < Rekrutmen::MAKS_PELAMAR, 'nomor' => session('nomor_lamaran')]);
    }

    public function kirim(Request $request, string $token): RedirectResponse
    {
        $l = $this->lowongan($token);
        // Isian jebakan: tak terlihat manusia. Robot diberi jawaban yang sama supaya tak belajar.
        if (filled($request->input('situs_web'))) {
            return redirect()->route('karir.show', $token)->with('nomor_lamaran', 'LMR-'.strtoupper(substr(md5((string) microtime()), 0, 8)));
        }
        $data = $request->validate(PelamarController::aturan(true) + PelamarController::aturanBerkas(true) + ['setuju' => ['accepted']],
            PelamarController::PESAN, PelamarController::LABEL + ['berkas.cv' => 'CV', 'berkas.ijazah' => 'Ijazah', 'berkas.sertifikat' => 'Sertifikat', 'berkas.lainnya' => 'Berkas lainnya']);
        try {
            $p = Rekrutmen::daftarkan($l, PelamarController::isian($data), (array) $request->file('berkas', []), null);
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('karir.show', $token)->with('nomor_lamaran', $p->nomor);
    }

    /** Draf & yang masih menunggu persetujuan tak pernah tampak dari luar, walau alamatnya diketahui. */
    private function lowongan(string $token): Lowongan
    {
        $this->hidup();

        return Lowongan::with('bagian')->where('token', $token)->where('formulir_publik', true)->whereIn('status', ['dibuka', 'ditutup'])->firstOrFail();
    }

    private function hidup(): void
    {
        abort_unless(Instans::modulHidup(Rekrutmen::MODUL), 404);
    }
}
