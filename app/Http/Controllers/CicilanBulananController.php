<?php

namespace App\Http\Controllers;

use App\Exceptions\AppException;
use App\Models\Bagian;
use App\Models\BankAccount;
use App\Models\BankLoan;
use App\Models\BusinessUnit;
use App\Services\Modules\CicilanService;
use App\Support\Akses;
use App\Support\TugasSaya;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Pengingat Cicilan Bulanan — menagih & membayar cicilan berjadwal. Jadwalnya
 * sendiri diatur di Register Kewajiban (BankLoanController::jadwal).
 */
class CicilanBulananController extends Controller
{
    public function index(): View
    {
        return view('cicilan-bulanan.index', [
            'baris' => (new CicilanService)->daftarPengingat(),
            'bolehBayar' => Akses::boleh('bank-loans', 'buat'),
            'rekeningOptions' => BankAccount::where('status', 'aktif')->orderBy('kode_coa')->get()
                ->mapWithKeys(fn ($r) => [$r->kode_coa => "{$r->nama_rekening} ({$r->kode_coa})"])->all(),
            'unitOptions' => BusinessUnit::where('status', 'aktif')->orderBy('nama_unit')->pluck('nama_unit', 'kode_unit')->all(),
            'bagianOptions' => Bagian::where('status', 'aktif')->orderBy('nama_bagian')->pluck('nama_bagian', 'kode_bagian')->all(),
            'bulan' => Carbon::today(),
        ]);
    }

    public function bayar(Request $request, BankLoan $bank_loan): RedirectResponse
    {
        $data = $request->validate([
            'tanggal' => ['required', 'date'],
            'termin_ke' => ['required', 'integer', 'min:1'],
            'pokok' => ['required', 'numeric', 'min:0'],
            'margin' => ['nullable', 'numeric', 'min:0'],
            'kode_rekening' => ['required', 'string', 'exists:bank_accounts,kode_coa'],
            'kode_unit' => ['required', 'string', 'exists:business_units,kode_unit'],
            'kode_bagian' => ['nullable', 'string', 'exists:bagian,kode_bagian'],
            'referensi' => ['nullable', 'string', 'max:255'],
            'keterangan' => ['nullable', 'string', 'max:500'],
        ], [], ['kode_rekening' => 'rekening', 'kode_unit' => 'unit bisnis']);

        try {
            $kk = (new CicilanService)->bayar($bank_loan, $data, $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        TugasSaya::lupakan();

        return redirect()->route('cicilan_bulanan.index')
            ->with('status', "Pembayaran cicilan {$bank_loan->nama_bank} tercatat ({$kk->nomor_transaksi}).");
    }
}
