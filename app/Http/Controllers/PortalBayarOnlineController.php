<?php

namespace App\Http\Controllers;

use App\Exceptions\AppException;
use App\Exceptions\VaMasihAktif;
use App\Models\TagihanSantri;
use App\Models\TransaksiGateway;
use App\Services\PembayaranOnline\PembayaranOnline;
use App\Services\PortalWali\SesiWali;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

/**
 * PORTAL WALI — bayar online lewat DOKU (Virtual Account). Controller tipis →
 * PembayaranOnline. Halaman pesanan juga menyinkronkan status ke DOKU, jadi
 * wali yang kembali dari bank langsung melihat hasilnya walau notifikasinya telat
 * (atau, di laptop pengembang, tak pernah sampai).
 */
class PortalBayarOnlineController extends Controller
{
    public function __construct(private readonly PembayaranOnline $layanan) {}

    /** @return array{id:int,peran:string} */
    private function pencatat(Request $request): array
    {
        return ['id' => SesiWali::wali()->id, 'peran' => (string) SesiWali::peran($request)];
    }

    public function isiDompet(Request $request): RedirectResponse
    {
        $data = $request->validate(['nominal' => ['required', 'integer', 'min:'.PembayaranOnline::MIN_ISI_DOMPET], 'penyedia' => ['nullable', 'in:doku,bsi']], [
            'nominal.min' => __('Isi saldo online minimal :nominal.', ['nominal' => 'Rp '.number_format(PembayaranOnline::MIN_ISI_DOMPET, 0, ',', '.')]),
        ]);

        try {
            $t = $this->layanan->mulaiIsiDompet(SesiWali::wali(), $this->pencatat($request), (string) $data['nominal'], $data['penyedia'] ?? null);
        } catch (AppException $e) {
            return VaMasihAktif::arahkan($e) ?? back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('portal.online.lihat', $t->order_id);
    }

    public function bayarTagihan(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate(['nominal' => ['required', 'integer', 'min:1'], 'penyedia' => ['nullable', 'in:doku,bsi']]);
        $tagihan = TagihanSantri::with(['santri', 'jenis'])->find($id);
        if (! $tagihan) {
            return redirect()->route('portal.tagihan')->with('error', __('Tagihan tidak ditemukan.'));
        }

        try {
            $t = $this->layanan->mulaiBayarTagihan(SesiWali::wali(), $this->pencatat($request), $tagihan, (string) $data['nominal'], $data['penyedia'] ?? null);
        } catch (AppException $e) {
            return VaMasihAktif::arahkan($e) ?? back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('portal.online.lihat', $t->order_id);
    }

    public function lihat(string $orderId): View|RedirectResponse
    {
        $t = $this->milikSaya($orderId);
        if ($t->status === 'menunggu') {
            try {
                $t = $this->layanan->sinkron($t->order_id) ?? $t;
            } catch (AppException $e) {
                Log::info('Status DOKU belum bisa diperiksa', ['order_id' => $orderId, 'pesan' => $e->getMessage()]);
            }
        }

        return view('portal.bayar-online', [
            't' => $t->load(['tagihan.santri', 'tagihan.jenis', 'rincian.tagihan.santri', 'rincian.tagihan.jenis', 'programDonasi']),
        ]);
    }

    /**
     * Dipantau halaman pesanan tiap beberapa detik. Biasanya cuma membaca basis data
     * (notifikasi DOKU yang membukukan); paling sering sekali per 20 detik ia
     * bertanya sendiri ke DOKU — cadangan bila notifikasinya tak kunjung datang.
     */
    public function status(string $orderId): JsonResponse
    {
        $t = $this->milikSaya($orderId);
        if ($t->status === 'menunggu' && Cache::add('online-sinkron:'.$t->id, 1, 20)) {
            try {
                $t = $this->layanan->sinkron($t->order_id) ?? $t;
            } catch (AppException) {
                // Dicoba lagi pada putaran berikutnya.
            }
        }

        return response()->json(['status' => $t->status]);
    }

    /**
     * Batalkan pesanan VA. Dengan `ganti=1` ("Ganti metode pembayaran") wali langsung dibawa kembali
     * ke layar bayar — tagihan yang dipilih (`tagihan`, hanya bila memang isi pesanan ini), tagihan
     * pesanan satuan, atau daftar tagihan untuk pesanan gabungan.
     */
    public function batal(Request $request, string $orderId): RedirectResponse
    {
        $t = $this->milikSaya($orderId);
        try {
            $t = $this->layanan->batalkan($t);
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        if ($t->status === 'lunas' || ! $request->boolean('ganti')) {
            return redirect()->route('portal.online.lihat', $t->order_id)->with('status',
                $t->status === 'lunas' ? __('Pembayaran ini ternyata sudah lunas.') : __('Pesanan pembayaran dibatalkan.'));
        }

        $isi = $t->jenis === 'bayar_kelompok' ? $t->rincian()->pluck('id_tagihan')->all() : array_filter([$t->id_tagihan]);
        $pilih = (int) $request->input('tagihan');
        $ke = match (true) {
            in_array($pilih, $isi, false) => route('portal.bayar', $pilih),
            $t->jenis === 'bayar_tagihan' => route('portal.bayar', $t->id_tagihan),
            $t->jenis === 'isi_dompet' => route('portal.dompet.isi'),
            $t->jenis === 'donasi' => route('portal.donasi.lihat', $t->id_program_donasi),
            default => route('portal.tagihan'),
        };

        return redirect($ke)->with('status', __('Pesanan Virtual Account dibatalkan. Silakan pilih cara bayar lain.'));
    }

    private function milikSaya(string $orderId): TransaksiGateway
    {
        $t = TransaksiGateway::where('order_id', $orderId)->first();
        abort_unless($t && $t->id_wali === SesiWali::wali()->id, 404);

        return $t;
    }
}
