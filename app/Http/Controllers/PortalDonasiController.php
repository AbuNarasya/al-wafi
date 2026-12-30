<?php

namespace App\Http\Controllers;

use App\Exceptions\AppException;
use App\Exceptions\VaMasihAktif;
use App\Models\DompetWali;
use App\Models\Donasi;
use App\Models\KabarPenggunaanDonasi;
use App\Models\ProgramDonasi;
use App\Models\TransaksiGateway;
use App\Services\Modules\ProgramDonasiService;
use App\Services\PembayaranOnline\PembayaranOnline;
use App\Services\PortalWali\PembayaranPortal;
use App\Services\PortalWali\SesiWali;
use App\Support\MetodeBayar;
use App\Support\Unggahan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/**
 * PORTAL WALI › Donasi (18 Des 2026). Donasi umum + program spesifik (target, pencapaian, laporan penggunaan).
 * Bayar lewat VA, Dompet Wali (PIN), atau transfer + bukti (30 Des 2026) — tidak dari dompet santri (keputusan user). Portal hanya
 * menampilkan angka total; nama donatur tak pernah tampil.
 */
class PortalDonasiController extends Controller
{
    public function index(): View
    {
        $wali = SesiWali::wali();
        $program = ProgramDonasi::tampilPortal()
            ->orderByRaw("CASE jenis WHEN 'umum' THEN 0 ELSE 1 END")
            ->orderByRaw("CASE status WHEN 'aktif' THEN 0 ELSE 1 END")
            ->orderBy('urutan')->orderByDesc('diterbitkan_pada')->get();
        $lihatSebelum = $wali->donasi_dilihat_pada;
        // Membuka menu Donasi = lonceng padam.
        // Lewat query langsung: bukan perubahan data wali, jadi tak menyentuh updated_at / jejak audit.
        \Illuminate\Support\Facades\DB::table('wali')->where('id', $wali->id)->update(['donasi_dilihat_pada' => now()]);

        return view('portal.donasi', [
            'program' => $program, 'angka' => ProgramDonasiService::angka($program), 'lihatSebelum' => $lihatSebelum,
        ]);
    }

    public function lihat(int $id): View
    {
        $p = ProgramDonasi::tampilPortal()->with('kabar')->findOrFail($id);
        $wali = SesiWali::wali();
        $rekening = MetodeBayar::aktif('transfer') ? PortalBayarController::rekening() : [];

        return view('portal.donasi-lihat', [
            'rekening' => $rekening, 'transfer' => $rekening !== [],
            'menunggu' => Donasi::where('id_wali', $wali->id)->where('id_program', $p->id)->where('status', 'menunggu_verifikasi')->latest('id')->get(),
            'p' => $p, 'angka' => ProgramDonasiService::angka([$p])[$p->id] ?? null,
            'online' => PembayaranOnline::tersedia(),
            'dompet' => PembayaranPortal::keluargaBerdompet((int) $wali->id),
            'saldo' => DompetWali::where('id_wali', $wali->id)->value('saldo') ?? '0',
            'pesanan' => TransaksiGateway::where('id_wali', $wali->id)->where('id_program_donasi', $p->id)
                ->where('status', 'menunggu')->latest('id')->get(),
        ]);
    }

    public function online(Request $request, int $id, PembayaranOnline $layanan): RedirectResponse
    {
        $p = ProgramDonasi::tampilPortal()->findOrFail($id);
        $data = $request->validate(['nominal' => ['required', 'integer', 'min:1'], 'penyedia' => ['nullable', 'in:doku,bsi']]);
        try {
            $t = $layanan->mulaiDonasi(SesiWali::wali(), $this->pencatat($request), $p, (string) $data['nominal'], $data['penyedia'] ?? null);
        } catch (AppException $e) {
            return VaMasihAktif::arahkan($e) ?? back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('portal.online.lihat', $t->order_id);
    }

    public function dompet(Request $request, int $id): RedirectResponse
    {
        $p = ProgramDonasi::tampilPortal()->findOrFail($id);
        $data = $request->validate(['nominal' => ['required', 'integer', 'min:1'], 'pin' => ['nullable', 'string']]);
        try {
            $d = (new ProgramDonasiService)->dariDompet(SesiWali::wali(), $this->pencatat($request), $p, (string) $data['nominal'], $data['pin'] ?? null);
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('portal.donasi.riwayat')->with('status',
            __('Donasi :nominal diterima. Jazakumullahu khairan.', ['nominal' => 'Rp '.number_format((float) $d->nominal, 0, ',', '.')]));
    }

    public function transfer(Request $request, int $id): RedirectResponse
    {
        $p = ProgramDonasi::tampilPortal()->findOrFail($id);
        $data = PortalBayarController::validasiTransfer($request);
        $data['bukti_path'] = $request->file('bukti')->store('donasi-bukti', 'local');
        try {
            (new ProgramDonasiService)->dariTransfer(SesiWali::wali(), $this->pencatat($request), $p, $data);
        } catch (AppException $e) {
            Storage::disk('local')->delete($data['bukti_path']);

            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('portal.donasi.riwayat')->with('status',
            __('Bukti transfer terkirim. Donasi tercatat setelah keuangan memverifikasinya.'));
    }

    public function riwayat(): View
    {
        return view('portal.donasi-riwayat', ['donasi' => ProgramDonasiService::riwayat((int) SesiWali::wali()->id)]);
    }

    public function gambar(int $id)
    {
        $p = ProgramDonasi::tampilPortal()->findOrFail($id);
        abort_unless($p->gambar_path && Storage::disk('local')->exists($p->gambar_path), 404);

        return Unggahan::sajikan('local', $p->gambar_path, null);
    }

    public function foto(int $id, int $kabar)
    {
        ProgramDonasi::tampilPortal()->findOrFail($id);
        $k = KabarPenggunaanDonasi::where('id_program', $id)->findOrFail($kabar);
        abort_unless($k->foto_path && Storage::disk('local')->exists($k->foto_path), 404);

        return Unggahan::sajikan('local', $k->foto_path, null);
    }

    /** @return array{id:int,peran:string} */
    private function pencatat(Request $request): array
    {
        return ['id' => (int) SesiWali::wali()->id, 'peran' => (string) SesiWali::peran($request)];
    }
}
