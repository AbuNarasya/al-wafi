<?php

namespace App\Http\Controllers;

use App\Exceptions\AppException;
use App\Http\Requests\BankReconciliationRequest;
use App\Models\Bagian;
use App\Models\BankAccount;
use App\Models\BankReconciliation;
use App\Models\BankReconciliationIsian;
use App\Models\CoaDetail;
use App\Models\CompanySettings;
use App\Services\Modules\BankReconciliationService;
use App\Services\Modules\KasBelumJelasService;
use App\Support\Instans;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Rekonsiliasi Bank (workflow: draft → centang item, isi kas masuk belum dikenali & penyesuaian →
 * simpan & posting). Controller tipis → BankReconciliationService (return array).
 */
class BankReconciliationController extends Controller
{
    public function __construct(private readonly BankReconciliationService $service) {}

    public function index(): View
    {
        $rows = BankReconciliation::query()->orderByDesc('id')->get();
        $namaRek = BankAccount::pluck('nama_rekening', 'kode_coa');

        return view('bank-reconciliation.index', compact('rows', 'namaRek') + ['cepat' => $this->cepat(), 'opsiAkun' => $this->opsiAkun()]);
    }

    public function create(): View
    {
        return view('bank-reconciliation.create', [
            'rekeningOptions' => ['' => '— pilih rekening —'] + BankAccount::where('status', 'aktif')->orderBy('kode_coa')->get()
                ->mapWithKeys(fn ($r) => [$r->kode_coa => "{$r->nama_rekening} ({$r->kode_coa})"])->all(),
        ]);
    }

    public function store(BankReconciliationRequest $request): RedirectResponse
    {
        try {
            $rec = $this->service->create($request->validated(), $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('bank_reconciliation.show', $rec['id'])->with('status', 'Draft rekonsiliasi dibuat.');
    }

    public function show(Request $request, int $id): View
    {
        try {
            $data = $this->service->get($id);
        } catch (AppException $e) {
            abort(404);
        }
        $draf = $data['status'] === 'draft';
        $cepat = $this->cepat();
        $pilih = $cepat[(string) $request->query('cepat', '')] ?? null;

        return view('bank-reconciliation.show', [
            'data' => $data, 'cepat' => $cepat, 'pilih' => $pilih && $pilih['akun'] ? $pilih : null,
            // ?ubah=ID memuat isian itu ke formulirnya.
            'ubahIsian' => $draf ? $data['isian']->firstWhere('id', (int) $request->query('ubah')) : null,
            'coaOptions' => $draf ? $this->opsiAkun($data['kode_coa']) : [],
            'namaCoa' => CoaDetail::whereIn('kode_coa', $data['isian']->pluck('kode_coa_lawan')->filter())->pluck('nama_coa', 'kode_coa'),
            'bagian' => Bagian::where('status', 'aktif')->orderBy('kode_bagian')->pluck('nama_bagian', 'kode_bagian')->all(),
            'ringkasan' => $draf ? $this->service->ringkasan($data['kode_coa'], $data['tanggal']->toDateString()) : null,
            'akunKas' => $akunKas = KasBelumJelasService::akun(), 'namaAkunKas' => $akunKas ? CoaDetail::whereKey($akunKas)->value('nama_coa') : null,
            // Diperiksa tiap kali dibuka: bukti transfer bisa baru datang sesudah isiannya dibuat.
            'peringatan' => $data['isian']->where('jenis', BankReconciliationIsian::KAS)->mapWithKeys(fn ($i) => [$i->id => KasBelumJelasService::peringatan([
                'kode_rekening' => $data['kode_coa'], 'tanggal' => $i->tanggal->toDateString(), 'nominal' => $i->nominal, 'no_referensi' => $i->no_referensi, 'deskripsi' => $i->deskripsi])])->all(),
        ]);
    }

    public function toggleItem(Request $request, int $id, int $itemId): RedirectResponse
    {
        try {
            $this->service->toggleItem($id, $itemId, $request->boolean('cleared'));
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('bank_reconciliation.show', $id);
    }

    public function kasMasuk(Request $request, int $id): RedirectResponse
    {
        abort_unless(Instans::modulHidup(KasBelumJelasService::MODUL), 404);
        $d = $request->validate([
            'tanggal' => ['required', 'date_format:Y-m-d'], 'waktu' => ['nullable', 'string', 'max:40'], 'no_referensi' => ['nullable', 'string', 'max:60'],
            'nominal' => ['required', 'numeric', 'gt:0'], 'deskripsi' => ['required', 'string', 'max:500'], 'keterangan' => ['nullable', 'string', 'max:500'],
            'id_isian' => ['nullable', 'integer'],
        ], ['deskripsi.required' => 'Isi deskripsi yang tertulis di rekening koran.']);

        return $this->jalankan($id, fn () => $this->service->kasMasuk($id, $d, $request->user()->id_pengguna, (int) ($d['id_isian'] ?? 0) ?: null),
            'Kas masuk disimpan di draf. Jurnalnya terbit saat Simpan & posting.');
    }

    public function adjustment(Request $request, int $id): RedirectResponse
    {
        // Nama isiannya dibedakan dari formulir kas masuk yang ada di halaman yang sama, supaya old() tidak tertukar.
        $d = $request->validate([
            'kode_coa_lawan' => ['required', 'string', 'exists:coa_detail,kode_coa'],
            'tanggal_penyesuaian' => ['required', 'date_format:Y-m-d'],
            'nominal_penyesuaian' => ['required', 'numeric', 'gt:0'],
            'arah' => ['required', Rule::in(['tambah', 'kurang'])],
            'kode_bagian' => ['nullable', 'string'],
            'keterangan_penyesuaian' => ['nullable', 'string', 'max:500'],
            'id_isian' => ['nullable', 'integer'],
        ], [], ['kode_coa_lawan' => 'akun lawan', 'tanggal_penyesuaian' => 'tanggal', 'nominal_penyesuaian' => 'nominal']);
        $isi = ['kode_coa_lawan' => $d['kode_coa_lawan'], 'tanggal' => $d['tanggal_penyesuaian'], 'nominal' => $d['nominal_penyesuaian'], 'arah' => $d['arah'],
            'kode_bagian' => $d['kode_bagian'] ?? null, 'keterangan' => $d['keterangan_penyesuaian'] ?? null];

        return $this->jalankan($id, fn () => $this->service->adjustment($id, $isi, $request->user()->id_pengguna, (int) ($d['id_isian'] ?? 0) ?: null),
            'Penyesuaian disimpan di draf. Jurnalnya terbit saat Simpan & posting.');
    }

    public function hapusIsian(int $id, int $isian): RedirectResponse
    {
        return $this->jalankan($id, fn () => $this->service->hapusIsian($id, $isian), 'Isian dihapus dari draf.');
    }

    public function muatUlang(int $id): RedirectResponse
    {
        try {
            $n = $this->service->muatUlang($id);
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('bank_reconciliation.show', $id)->with('status', $n ? "{$n} transaksi baru dimuat. Centang lama tetap tersimpan." : 'Tidak ada transaksi baru.');
    }

    public function pilihanCepat(Request $request): RedirectResponse
    {
        $d = $request->validate(array_fill_keys(array_map(fn ($k) => "akun_{$k}", array_keys(BankReconciliationService::CEPAT)), ['nullable', 'string']));
        try {
            $this->service->simpanCepat(collect(BankReconciliationService::CEPAT)->map(fn ($c, $k) => $d["akun_{$k}"] ?? null)->all(), $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Akun pilihan cepat disimpan.');
    }

    public function finalize(Request $request, int $id): RedirectResponse
    {
        return $this->jalankan($id, fn () => $this->service->finalize($id, $request->user()->id_pengguna), 'Rekonsiliasi selesai. Kas masuk dan penyesuaiannya sudah diposting.');
    }

    private function jalankan(int $id, \Closure $kerja, string $pesan): RedirectResponse
    {
        try {
            $kerja();
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('bank_reconciliation.show', $id)->with('status', $pesan);
    }

    /** @return array<string,string> akun lawan yang boleh dipakai penyesuaian */
    private function opsiAkun(?string $kodeBank = null): array
    {
        return CoaDetail::where('status', 'aktif')->whereNotIn('kode_coa', array_map('strval', array_keys(BankReconciliationService::akunTertutup($kodeBank))))
            ->orderBy('kode_coa')->get()->mapWithKeys(fn ($c) => [$c->kode_coa => "{$c->kode_coa} — {$c->nama_coa}"])->all();
    }

    /** @return array<string,array{label:string,arah:string,kolom:string,akun:?string}> */
    private function cepat(): array
    {
        $s = CompanySettings::query()->first();

        return array_map(fn ($c) => $c + ['akun' => $s?->{$c['kolom']} ?: null], BankReconciliationService::CEPAT);
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        try {
            $this->service->remove($id, $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('bank_reconciliation.index')->with('status', 'Draft rekonsiliasi dihapus.');
    }
}
