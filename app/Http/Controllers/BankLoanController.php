<?php

namespace App\Http\Controllers;

use App\Exceptions\AppException;
use App\Http\Requests\BankLoanRequest;
use App\Models\Bagian;
use App\Models\BankAccount;
use App\Models\BankLoan;
use App\Models\BusinessUnit;
use App\Models\CoaDetail;
use App\Services\Modules\BankLoanService;
use App\Services\Modules\CicilanService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Pembiayaan Bank (syariah). Controller tipis → BankLoanService. Pencairan
 * opsional memposting jurnal Debit Kas/Bank, Kredit hutang pembiayaan.
 */
class BankLoanController extends Controller
{
    public function __construct(private readonly BankLoanService $service) {}

    public function index(): View
    {
        return view('bank-loans.index', ['rows' => $this->service->list()]);
    }

    public function create(): View
    {
        return view('bank-loans.create', $this->opsi());
    }

    public function store(BankLoanRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['posting_pencairan'] = $request->boolean('posting_pencairan');

        try {
            $loan = $this->service->create($data, $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('bank_loans.show', $loan->id)->with('status', 'Pembiayaan berhasil dicatat.');
    }

    public function show(BankLoan $bank_loan): View
    {
        return view('bank-loans.show', [
            'loan' => $this->service->get($bank_loan->id),
            'cicilan' => (new CicilanService)->keadaan($bank_loan),
        ]);
    }

    /** Atur jadwal cicilan: termin, nominal bulanan, tanggal jatuh tempo, pembagian pokok/margin. */
    public function jadwal(BankLoan $bank_loan): View
    {
        $jadwal = $bank_loan->jadwal()->get();

        return view('bank-loans.jadwal', $this->opsi() + [
            'loan' => $bank_loan,
            'jadwal' => $jadwal,
            'unitOptions' => BusinessUnit::where('status', 'aktif')->orderBy('nama_unit')->pluck('nama_unit', 'kode_unit')->all(),
            'bagianOptions' => Bagian::where('status', 'aktif')->orderBy('nama_bagian')->pluck('nama_bagian', 'kode_bagian')->all(),
        ]);
    }

    public function simpanJadwal(Request $request, BankLoan $bank_loan): RedirectResponse
    {
        $data = $request->validate([
            'tenor' => ['required', 'integer', 'min:1', 'max:600'],
            'cicilan_per_bulan' => ['required', 'numeric', 'gt:0'],
            'hari_jatuh_tempo' => ['required', 'integer', 'min:1', 'max:31'],
            'bulan_pertama' => ['required', 'date_format:Y-m'],
            'kode_rekening_bayar' => ['required', 'string', 'exists:bank_accounts,kode_coa'],
            'kode_unit_bayar' => ['required', 'string', 'exists:business_units,kode_unit'],
            'kode_coa_beban_bunga' => ['nullable', 'string', 'exists:coa_detail,kode_coa'],
            'kode_bagian_bayar' => ['nullable', 'string', 'exists:bagian,kode_bagian'],
            'termin' => ['nullable', 'array'],
            'termin.*.pokok' => ['required_with:termin', 'numeric', 'min:0'],
            'termin.*.margin' => ['nullable', 'numeric', 'min:0'],
        ], [], [
            'tenor' => 'jumlah termin', 'cicilan_per_bulan' => 'nominal cicilan', 'hari_jatuh_tempo' => 'tanggal jatuh tempo',
            'bulan_pertama' => 'bulan termin pertama', 'kode_rekening_bayar' => 'rekening pembayar', 'kode_unit_bayar' => 'unit bisnis',
        ]);
        // Rincian per termin hanya dipakai bila jumlah barisnya sama dengan tenor; selain itu
        // jadwal disusun ulang rata dari nominal cicilan.
        if (count($data['termin'] ?? []) !== (int) $data['tenor']) {
            unset($data['termin']);
        }

        try {
            (new CicilanService)->simpanJadwal($bank_loan, $data);
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('bank_loans.show', $bank_loan->id)->with('status', 'Jadwal cicilan disimpan.');
    }

    public function void(Request $request, BankLoan $bank_loan): RedirectResponse
    {
        $data = $request->validate(['alasan' => ['required', 'string', 'max:255']]);

        try {
            $this->service->void($bank_loan->id, $data['alasan'], $request->user()->id_pengguna, $request->user()->nama);
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('bank_loans.index')->with('status', 'Pembiayaan berhasil di-void.');
    }

    private function opsi(): array
    {
        return [
            'akadOptions' => [
                'murabahah' => 'Murabahah', 'ijarah' => 'Ijarah',
                'musyarakah_mutanaqishah' => 'Musyarakah Mutanaqishah', 'qardh' => 'Qardh',
                'istishna' => 'Istishna', 'lainnya' => 'Lainnya',
            ],
            'coaOptions' => CoaDetail::where('status', 'aktif')->orderBy('kode_coa')->get()
                ->mapWithKeys(fn ($c) => [$c->kode_coa => "{$c->kode_coa} — {$c->nama_coa}"])->all(),
            'rekeningOptions' => BankAccount::where('status', 'aktif')->with('coa')->orderBy('kode_coa')->get()
                ->mapWithKeys(fn ($r) => [$r->kode_coa => "{$r->nama_rekening} ({$r->kode_coa})"])->all(),
        ];
    }
}
