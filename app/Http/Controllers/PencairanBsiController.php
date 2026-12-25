<?php

namespace App\Http\Controllers;

use App\Exceptions\AppException;
use App\Models\BankAccount;
use App\Models\SettlementGateway as Batch;
use App\Services\PembayaranOnline\PembayaranOnline;
use App\Services\PembayaranOnline\PencairanBsi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** KEUANGAN › Transaksi › Pencairan VA BSI — hak ikut Pindah Buku. Lihat PencairanBsi. */
class PencairanBsiController extends Controller
{
    public function index(): View
    {
        $penampung = PembayaranOnline::kodeRekening('bsi');

        return view('pencairan-va-bsi.index', [
            'belum' => PencairanBsi::belumCair(),
            'batch' => Batch::with(['rekeningTujuan', 'pencatat'])->where('kanal', 'bsi')->orderByDesc('tanggal_cair')->orderByDesc('id')->limit(50)->get(),
            'opsiRekening' => BankAccount::where('status', 'aktif')->where('kode_coa', '!=', $penampung)->orderBy('kode_coa')->get()
                ->mapWithKeys(fn ($b) => [$b->kode_coa => "{$b->kode_coa} — {$b->nama_rekening}"])->all(),
            'bawaanTujuan' => Batch::where('kanal', 'bsi')->where('status', 'aktif')->latest('id')->value('kode_rekening_tujuan'),
        ]);
    }

    public function simpan(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'transaksi' => ['required', 'array', 'min:1'],
            'transaksi.*' => ['integer'],
            'dana_masuk' => ['required', 'numeric', 'gt:0'],
            'tanggal_cair' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'kode_rekening_tujuan' => ['required', 'string'],
            'catatan' => ['nullable', 'string', 'max:200'],
        ], ['transaksi.required' => 'Centang transaksi yang dananya sudah cair.', 'tanggal_cair.before_or_equal' => 'Tanggal cair tidak boleh di masa depan.']);
        try {
            $b = PencairanBsi::simpan($d['transaksi'], (string) $d['dana_masuk'], $d['tanggal_cair'], $d['kode_rekening_tujuan'], $d['catatan'] ?? null, $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('pencairan_bsi.index')->with('status',
            "Pencairan {$b->jumlah_transaksi} transaksi dibukukan: Rp ".number_format((float) $b->total_cair, 0, ',', '.').' ke rekening penerima.');
    }

    public function void(Request $request, int $id): RedirectResponse
    {
        $d = $request->validate(['alasan' => ['required', 'string', 'max:200']]);
        try {
            PencairanBsi::void($id, $d['alasan'], $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Pencairan dibatalkan; jurnalnya dibalik dan transaksinya bisa dicairkan ulang.');
    }
}
