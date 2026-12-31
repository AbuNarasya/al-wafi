<?php

namespace App\Http\Controllers;

use App\Exceptions\AppException;
use App\Exceptions\VaMasihAktif;
use App\Models\BankAccount;
use App\Models\DompetWali;
use App\Services\PembayaranOnline\PembayaranOnline;
use App\Services\PortalWali\PembayaranPortal;
use App\Services\PortalWali\SesiWali;
use App\Support\Unggahan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/**
 * PORTAL WALI — bayar beberapa tagihan sekaligus (keputusan user 13 Okt 2026).
 * Controller tipis → PembayaranPortal::keranjang() (penjaga) & tiga cara bayarnya.
 * Isian `nominal[id_tagihan]`; cara bayar yang ditawarkan = yang sah untuk SEMUA isinya.
 */
class PortalBayarBanyakController extends Controller
{
    private function portal(Request $request): PembayaranPortal
    {
        return PembayaranPortal::dari(SesiWali::wali(), (string) SesiWali::peran($request));
    }

    /** @return array<int,string> [id_tagihan => nominal] */
    private function isian(Request $request): array
    {
        $data = $request->validate(['nominal' => ['required', 'array', 'min:1', 'max:'.PembayaranPortal::MAKS_KERANJANG],
            'nominal.*' => ['required', 'integer', 'min:1']], ['nominal.required' => __('Pilih minimal satu tagihan.')]);

        return collect($data['nominal'])->mapWithKeys(fn ($n, $id) => [(int) $id => (string) $n])->all();
    }

    /** ?t[]=1&t[]=2 — nominal awal = sisa yang belum tertutup setoran lain. */
    public function form(Request $request): View|RedirectResponse
    {
        $ids = collect((array) $request->query('t'))->map(fn ($i) => (int) $i)->filter()->unique()->values();
        try {
            $isian = $ids->mapWithKeys(fn ($id) => [$id => PembayaranPortal::ruangTermin($this->portal($request)->tagihan($id))])->all();
            $k = $this->portal($request)->keranjang($isian);
        } catch (AppException $e) {
            return redirect()->route('portal.tagihan')->with('error', $e->getMessage());
        }

        $lembaga = DB::table('company_settings')->value('nama_perusahaan') ?: 'Al Wafi International Islamic Boarding School';

        return view('portal.bayar-banyak', $k + [
            'saldo' => DompetWali::where('id_wali', SesiWali::wali()->id)->value('saldo') ?? '0',
            'rekening' => in_array('transfer', $k['cara'], true) ? BankAccount::untukPortal()->map(fn (BankAccount $r) => [
                'kode' => $r->kode_coa, 'bank' => $r->nama_bank, 'nomor' => $r->no_rekening, 'atas_nama' => $r->atas_nama ?: $lembaga,
            ])->all() : [],
        ]);
    }

    public function dompet(Request $request): RedirectResponse
    {
        $isian = $this->isian($request);
        try {
            $hasil = $this->portal($request)->bayarKelompokDariDompet($isian, $request->input('pin'));
        } catch (AppException $e) {
            return PortalDompetController::tanganiGalat($e, $request);
        }

        return redirect()->route('portal.tagihan')->with('status', __(':jumlah tagihan dibayar dari Dompet Wali, total :nominal.', [
            'jumlah' => $hasil->count(),
            'nominal' => 'Rp '.number_format((float) $hasil->sum(fn ($p) => (float) $p->nominal), 0, ',', '.'),
        ]));
    }

    public function transfer(Request $request): RedirectResponse
    {
        $isian = $this->isian($request);
        $data = \App\Support\TanggalTransfer::sesuaikan($request->validate([
            'kode_rekening' => ['required', 'string'],
            'tanggal' => ['required', 'date', 'before_or_equal:today'],
            'bukti' => Unggahan::aturan(),
        ], [
            'bukti.required' => __('Unggah foto atau PDF bukti transfer.'),
            'bukti.max' => __('Berkas bukti terlalu besar (maksimal :ukuran).', ['ukuran' => Unggahan::maksLabel()]),
            'tanggal.before_or_equal' => __('Tanggal transfer tidak boleh di masa depan.'),
        ]));
        $data['bukti_path'] = $request->file('bukti')->store('pembayaran-bukti', 'local');

        try {
            $baris = $this->portal($request)->bayarKelompokTransfer($isian, $data);
        } catch (AppException $e) {
            Storage::disk('local')->delete($data['bukti_path']);

            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('portal.tagihan')->with('status', __('Bukti transfer untuk :jumlah tagihan terkirim. Keuangan akan memeriksanya; statusnya berubah setelah diverifikasi.', [
            'jumlah' => $baris->count(),
        ]));
    }

    public function online(Request $request, PembayaranOnline $layanan): RedirectResponse
    {
        $penyedia = $request->validate(['penyedia' => ['nullable', 'in:doku,bsi']])['penyedia'] ?? null;
        $isian = $this->isian($request);
        try {
            $t = $layanan->mulaiBayarKelompok(SesiWali::wali(),
                ['id' => SesiWali::wali()->id, 'peran' => (string) SesiWali::peran($request)], $isian, $penyedia);
        } catch (AppException $e) {
            return VaMasihAktif::arahkan($e) ?? back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('portal.online.lihat', $t->order_id);
    }
}
