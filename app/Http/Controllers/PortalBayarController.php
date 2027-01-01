<?php

namespace App\Http\Controllers;

use App\Exceptions\AppException;
use App\Models\BankAccount;
use App\Models\DompetWali;
use App\Models\TransaksiGateway;
use App\Services\PembayaranOnline\PembayaranOnline;
use App\Services\PortalWali\PembayaranPortal;
use App\Services\PortalWali\SesiWali;
use App\Support\MetodeBayar;
use App\Support\NominalRupiah;
use App\Support\TanggalTransfer;
use App\Support\Unggahan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/**
 * PORTAL WALI — pembayaran. Controller tipis → PembayaranPortal (penjaga) →
 * BayarDompet / DompetService / PembayaranSantriService (aturan uang).
 *
 * Bukti transfer disimpan di tempat yang SAMA dengan yang diunggah staf, supaya
 * keuangan memverifikasinya dari layar yang sudah mereka pakai.
 */
class PortalBayarController extends Controller
{
    private function portal(Request $request): PembayaranPortal
    {
        return PembayaranPortal::dari(SesiWali::wali(), (string) SesiWali::peran($request));
    }

    /** Dipakai juga donasi (PortalDonasiController). */
    public static function rekening(): array
    {
        $lembaga = DB::table('company_settings')->value('nama_perusahaan') ?: 'Al Wafi International Islamic Boarding School';

        return BankAccount::untukPortal()->map(fn (BankAccount $r) => [
            'kode' => $r->kode_coa, 'bank' => $r->nama_bank, 'nomor' => $r->no_rekening,
            'atas_nama' => $r->atas_nama ?: $lembaga,
        ])->all();
    }

    // ---- Bayar satu tagihan ----

    public function form(Request $request, int $id): View|RedirectResponse
    {
        try {
            $t = $this->portal($request)->tagihan($id);
        } catch (AppException) {
            return redirect()->route('portal.tagihan')->with('error', __('Tagihan tidak ditemukan.'));
        }
        [$alur, $alasan] = PembayaranPortal::alur($t);
        if ($alur === null) {
            // Yang paling sering sampai ke sini: tombol kembali sesudah membayar. Itu
            // bukan galat — sampaikan sebagai kabar biasa.
            return redirect()->route('portal.tagihan', ['anak' => $t->id_santri])
                ->with($t->status === 'lunas' ? 'status' : 'error', $t->status === 'lunas' ? __('Tagihan ini sudah lunas.') : $alasan);
        }

        try {
            PembayaranPortal::assertUangPangkalDulu($t);
        } catch (AppException $e) {
            return redirect()->route('portal.tagihan', ['anak' => $t->id_santri])->with('error', $e->getMessage());
        }
        // Tagihan bertermin (21 Des 2026): yang dibayar = termin berjalan, tepat sebesar sisanya.
        $termin = PembayaranPortal::termin($t);

        return view('portal.bayar', [
            'tagihan' => $t, 'alur' => $alur, 'ruang' => PembayaranPortal::ruangTermin($t, $termin), 'termin' => $termin,
            // Termin boleh dicicil sampai sisa termin berjalan (jalan A, 21 Des 2026); yang wajib lunas sekaligus hanya SPP & lain-lain.
            'penuh' => in_array($t->perilaku, PembayaranPortal::PENUH, true), // berlaku di dompet, VA & transfer
            'saldo' => DompetWali::where('id_wali', SesiWali::wali()->id)->value('saldo') ?? '0',
            // Transfer + bukti & VA masing-masing bisa dimatikan admin (MetodeBayar) — Dompet Wali selalu ada.
            'transfer' => PembayaranPortal::bisaTransfer($alur) && MetodeBayar::aktif('transfer'),
            'rekening' => PembayaranPortal::bisaTransfer($alur) && MetodeBayar::aktif('transfer') ? $this->rekening() : [],
            // Bayar online ikut alur transfer (calon santri) — tagihan santri aktif tetap dari dompet.
            'online' => PembayaranPortal::bisaTransfer($alur) && PembayaranOnline::tersedia(),
            // VA yang belum dibayar — satuan MAUPUN gabungan — dan bukti transfer yang menunggu diperiksa:
            // keduanya mengurangi ruang, jadi keduanya disebut terpisah di layar.
            'va' => PembayaranPortal::vaMenunggu(SesiWali::wali()->id, [$t->id]),
            'menungguVerifikasi' => PembayaranPortal::menungguVerifikasi($t->id),
        ]);
    }

    public function dariDompet(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate(['nominal' => ['bail', 'required', new NominalRupiah, 'numeric', 'gt:0'], 'pin' => ['nullable', 'string']]);

        try {
            $p = $this->portal($request)->bayarDariDompet($id, (string) $data['nominal'], $data['pin'] ?? null);
        } catch (AppException $e) {
            return PortalDompetController::tanganiGalat($e, $request);
        }

        return redirect()->route('portal.tagihan', ['anak' => $p->id_santri])
            ->with('status', __('Pembayaran :nominal dari Dompet Wali berhasil.', ['nominal' => 'Rp '.number_format((float) $p->nominal, 0, ',', '.')]));
    }

    public function transfer(Request $request, int $id): RedirectResponse
    {
        $data = $this->validasiTransfer($request);
        $data['bukti_path'] = $request->file('bukti')->store('pembayaran-bukti', 'local');

        try {
            $p = $this->portal($request)->bayarTransfer($id, $data);
        } catch (AppException $e) {
            Storage::disk('local')->delete($data['bukti_path']);

            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('portal.tagihan', ['anak' => $p->id_santri])
            ->with('status', __('Bukti transfer terkirim. Keuangan akan memeriksanya; statusnya berubah setelah diverifikasi.'));
    }

    // ---- Isi dompet ----

    public function formIsi(): View|RedirectResponse
    {
        if (! PortalKeluargaController::punyaDompet()) {
            return redirect()->route('portal.beranda')->with('error', __('Dompet aktif setelah anak Anda berstatus santri aktif.'));
        }

        return view('portal.isi-dompet', [
            'transfer' => MetodeBayar::aktif('transfer'),
            'rekening' => MetodeBayar::aktif('transfer') ? $this->rekening() : [],
            'online' => PembayaranOnline::tersedia(),
            'pesanan' => TransaksiGateway::where('id_wali', SesiWali::wali()->id)->where('jenis', 'isi_dompet')
                ->where('status', 'menunggu')->latest('id')->get(),
        ]);
    }

    public function isi(Request $request): RedirectResponse
    {
        if (! PortalKeluargaController::punyaDompet()) {
            return redirect()->route('portal.beranda');
        }
        $data = $this->validasiTransfer($request);
        $data['bukti_path'] = $request->file('bukti')->store('dompet-bukti', 'local');

        try {
            $this->portal($request)->isiDompet($data);
        } catch (AppException $e) {
            Storage::disk('local')->delete($data['bukti_path']);

            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('portal.dompet')
            ->with('status', __('Bukti transfer terkirim. Saldo bertambah setelah keuangan memverifikasinya.'));
    }

    // ---- Auto-debet ----

    public function autoDebet(Request $request): RedirectResponse
    {
        $aktif = $request->boolean('aktif');
        try {
            $portal = $this->portal($request);
            $portal->setAutoDebet($aktif, $request->input('pin'), (array) $request->input('prioritas', []));
        } catch (AppException $e) {
            return PortalDompetController::tanganiGalat($e, $request);
        }

        $langsung = $portal->hasilAutoDebet;

        return redirect()->route('portal.dompet')->with('status', $aktif
            ? __('Auto-debet aktif. Tagihan rutin dibayar otomatis dari Dompet Wali menurut urutan prioritas Anda, bila saldonya cukup.')
                .(($langsung['tagihan'] ?? 0) > 0 ? ' '.__('Langsung dibayar: :jumlah tagihan, :total.', ['jumlah' => $langsung['tagihan'], 'total' => 'Rp '.number_format((float) $langsung['total'], 0, ',', '.')]) : '')
            : __('Auto-debet dimatikan. Tagihan dibayar manual dari halaman Tagihan.'));
    }

    /** Isian portal._transfer; dipakai juga donasi. */
    public static function validasiTransfer(Request $request): array
    {
        return TanggalTransfer::sesuaikan($request->validate([
            'kode_rekening' => ['required', 'string'],
            'nominal' => ['bail', 'required', new NominalRupiah, 'numeric', 'gt:0'],
            'tanggal' => ['required', 'date', 'before_or_equal:today'],
            'bukti' => Unggahan::aturan(),
        ], [
            'bukti.required' => __('Unggah foto atau PDF bukti transfer.'),
            'bukti.max' => __('Berkas bukti terlalu besar (maksimal :ukuran).', ['ukuran' => Unggahan::maksLabel()]),
            'tanggal.before_or_equal' => __('Tanggal transfer tidak boleh di masa depan.'),
        ]));
    }
}
