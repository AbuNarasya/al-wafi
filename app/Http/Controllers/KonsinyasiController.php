<?php

namespace App\Http\Controllers;

use App\Exceptions\AppException;
use App\Models\CoaDetail;
use App\Models\DokumenTitipan;
use App\Models\Inventory;
use App\Models\Invoice;
use App\Models\LokasiPersediaan;
use App\Models\SetoranKonsinyasi;
use App\Models\Vendor;
use App\Services\Ledger\InventoryMovement;
use App\Services\Modules\KonsinyasiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Konsinyasi Wafi Mart (30 Nov 2026) — aturan di KonsinyasiService. */
class KonsinyasiController extends Controller
{
    public function __construct(private KonsinyasiService $svc) {}

    public function index(Request $request): View
    {
        $tab = in_array($request->query('tab'), ['barang', 'dokumen', 'setoran'], true) ? $request->query('tab') : 'barang';
        $barang = Inventory::with('penitip:kode_vendor,nama_vendor')->where('konsinyasi', true)->orderBy('nama_persediaan')->get();
        $stok = InventoryMovement::stokPerLokasi($barang->pluck('kode_persediaan')->all());
        $sampai = now()->toDateString();
        $penitip = Vendor::whereIn('kode_vendor', $barang->pluck('kode_vendor_penitip')->unique())->orderBy('nama_vendor')->get()
            ->map(fn ($v) => ['vendor' => $v, 'belum' => $this->svc->belumDisetor($v->kode_vendor, $sampai),
                'draf' => SetoranKonsinyasi::where('kode_vendor', $v->kode_vendor)->where('status', 'draf')->first()]);

        return view('konsinyasi.index', [
            'tab' => $tab, 'barang' => $barang, 'stok' => $stok, 'penitip' => $penitip, 'sampai' => $sampai,
            'dokumen' => $tab === 'dokumen' ? DokumenTitipan::with(['vendor:kode_vendor,nama_vendor', 'lokasi:kode,nama'])->withCount('details')
                ->orderByDesc('tanggal')->orderByDesc('id')->paginate(30)->withQueryString() : null,
            'setoran' => $tab === 'setoran' ? SetoranKonsinyasi::with(['vendor:kode_vendor,nama_vendor', 'invoice:id_invoice,nomor_ref_internal,status,sisa_hutang'])
                ->orderByDesc('id')->paginate(30)->withQueryString() : null,
        ]);
    }

    public function createDokumen(Request $request): View
    {
        $jenis = $request->query('jenis') === 'kembali' ? 'kembali' : 'terima';
        $barang = Inventory::where('konsinyasi', true)->where('status', 'aktif')->orderBy('nama_persediaan')
            ->get(['kode_persediaan', 'nama_persediaan', 'satuan', 'kode_vendor_penitip', 'harga_titip']);

        return view('konsinyasi.dokumen-form', [
            'jenis' => $jenis,
            'penitip' => Vendor::whereIn('kode_vendor', $barang->pluck('kode_vendor_penitip')->unique())->orderBy('nama_vendor')->pluck('nama_vendor', 'kode_vendor')->all(),
            'lokasi' => LokasiPersediaan::pilihan(),
            'barang' => $barang->map(fn ($b) => ['v' => $b->kode_persediaan, 'l' => "{$b->nama_persediaan} ({$b->satuan})", 'penitip' => $b->kode_vendor_penitip,
                'harga' => (float) $b->harga_titip])->values()->all(),
        ]);
    }

    public function storeDokumen(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'jenis' => ['required', Rule::in(array_keys(DokumenTitipan::JENIS))],
            'kode_vendor' => ['required', 'string'], 'kode_lokasi' => ['required', 'string'], 'tanggal' => ['required', 'date'],
            'keterangan' => ['nullable', 'string', 'max:1000'],
            'details' => ['required', 'array', 'min:1', 'max:200'], 'details.*.kode_persediaan' => ['required', 'string'], 'details.*.kuantiti' => ['required', 'numeric', 'gt:0'],
        ], ['details.required' => 'Isi minimal satu barang.', 'details.*.kode_persediaan.required' => 'Pilih barangnya di tiap baris.']);
        try {
            $dok = $this->svc->catatDokumen($d, $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('konsinyasi.dokumen', $dok->id)->with('status', DokumenTitipan::JENIS[$dok->jenis]." {$dok->nomor} tersimpan.");
    }

    public function showDokumen(DokumenTitipan $dokumen): View
    {
        return view('konsinyasi.dokumen-show', ['dok' => $dokumen->load(['details.persediaan', 'vendor', 'lokasi', 'pembuat'])]);
    }

    public function batalDokumen(Request $request, DokumenTitipan $dokumen): RedirectResponse
    {
        $d = $request->validate(['alasan' => ['required', 'string', 'max:500']]);
        try {
            $this->svc->batalDokumen($dokumen, $d['alasan'], $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', "{$dokumen->nomor} dibatalkan.");
    }

    public function susun(Request $request): RedirectResponse
    {
        $d = $request->validate(['kode_vendor' => ['required', 'string'], 'sampai' => ['required', 'date', 'before_or_equal:today']]);
        try {
            $s = $this->svc->susunSetoran($d['kode_vendor'], $d['sampai'], $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }
        if (! $s) {
            return back()->with('error', 'Tidak ada barang titipan laku yang belum disetor s.d. tanggal itu.');
        }

        return redirect()->route('konsinyasi.setoran', $s->id)->with('status', "Draf setoran {$s->nomor} tersusun.");
    }

    public function showSetoran(SetoranKonsinyasi $setoran): View
    {
        // Akun hutang usaha bawaan: yang paling sering dipakai invoice, atau 2.1.01.001.
        $bawaan = Invoice::where('status', '!=', 'void')->selectRaw('kode_coa_hutang, COUNT(*) AS n')->groupBy('kode_coa_hutang')
            ->orderByDesc('n')->value('kode_coa_hutang') ?: (CoaDetail::whereKey('2.1.01.001')->exists() ? '2.1.01.001' : null);

        return view('konsinyasi.setoran-show', [
            's' => $setoran->load(['details.persediaan', 'vendor', 'invoice', 'pembuat']),
            'akunHutang' => CoaDetail::where('status', 'aktif')->where('kode_coa', 'like', '2.%')->orderBy('kode_coa')
                ->get(['kode_coa', 'nama_coa'])->mapWithKeys(fn ($c) => [$c->kode_coa => "{$c->kode_coa} — {$c->nama_coa}"])->all(),
            'bawaan' => $bawaan,
        ]);
    }

    public function terbitkan(Request $request, SetoranKonsinyasi $setoran): RedirectResponse
    {
        $d = $request->validate(['tanggal' => ['required', 'date'], 'kode_coa_hutang' => ['required', 'string', 'exists:coa_detail,kode_coa']]);
        try {
            $s = $this->svc->terbitkan($setoran, $d['tanggal'], $d['kode_coa_hutang'], $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', "Setoran {$s->nomor} terbit sebagai invoice — bayar lewat Kas Keluar → Pembayaran Invoice.");
    }

    public function batalSetoran(Request $request, SetoranKonsinyasi $setoran): RedirectResponse
    {
        $d = $request->validate(['alasan' => ['required', 'string', 'max:500']]);
        try {
            $this->svc->batalSetoran($setoran, $d['alasan']);
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('konsinyasi.index', ['tab' => 'setoran'])->with('status', "Draf {$setoran->nomor} dibatalkan — penjualannya bisa disusun ulang.");
    }
}
