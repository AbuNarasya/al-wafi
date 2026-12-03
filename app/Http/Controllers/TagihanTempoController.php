<?php

namespace App\Http\Controllers;

use App\Exceptions\AppException;
use App\Models\BankAccount;
use App\Models\CompanySettings;
use App\Models\Customer;
use App\Models\TagihanTempo;
use App\Services\Modules\TempoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * TAGIHAN TEMPO PELANGGAN (3 Des 2026) — struk tempo kasir dikumpulkan jadi tagihan bulanan per pelanggan,
 * lalu dilunasi (boleh dicicil). Hak: tagihan-tempo lihat / buat (terbitkan) / ubah (pelunasan) / hapus (batal).
 * Logika: [[TempoService]].
 */
class TagihanTempoController extends Controller
{
    public function __construct(private readonly TempoService $tempo) {}

    public function index(Request $request): View
    {
        $periode = $request->query('periode') ?: now()->subMonthNoOverflow()->format('Y-m');
        $status = (string) $request->query('status', 'terbit');
        $bulan = Carbon::parse($periode.'-01');
        $siap = TempoService::strukSiapTagih($bulan);

        return view('tagihan-tempo.index', [
            'rows' => TagihanTempo::with('customer')->when($status !== '', fn ($q) => $q->where('status', $status))
                ->orderByDesc('periode')->orderByDesc('id')->paginate(30)->withQueryString(),
            'siap' => $siap->groupBy('kode_customer')->map(fn ($s) => ['nama' => $s->first()->customer?->nama_customer, 'struk' => $s->count(), 'total' => (float) $s->sum('total')]),
            'piutang' => Customer::where('boleh_tempo', true)->orderBy('nama_customer')->get()
                ->map(fn ($c) => ['nama' => $c->nama_customer, 'piutang' => (float) TempoService::piutang($c->kode_customer), 'batas' => $c->batas_tempo])
                ->filter(fn ($p) => $p['piutang'] != 0 || $p['batas'] !== null)->values(),
            'filter' => compact('periode', 'status'),
            'akunSiap' => (bool) CompanySettings::query()->value('kode_coa_piutang_tempo') || Customer::where('boleh_tempo', true)->whereNotNull('kode_coa_piutang')->exists(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'periode' => ['required', 'date_format:Y-m'],
            'jatuh_tempo' => ['nullable', 'date'],
        ]);
        try {
            $hasil = $this->tempo->terbitkan($d['periode'].'-01', null, $d['jatuh_tempo'] ?? null, $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('tagihan_tempo.index', ['periode' => $d['periode']])
            ->with('status', count($hasil).' tagihan terbit: '.collect($hasil)->pluck('nomor')->implode(', ').'.');
    }

    public function show(TagihanTempo $tagihan): View
    {
        return view('tagihan-tempo.show', [
            't' => $tagihan->load(['customer', 'struk.details.persediaan', 'struk.retur', 'pembayaran.pengguna', 'pengguna']),
            'kasOptions' => BankAccount::where('status', 'aktif')->orderBy('kode_coa')->get()
                ->mapWithKeys(fn ($b) => [$b->kode_coa => "{$b->kode_coa} — {$b->nama_rekening}"])->all(),
        ]);
    }

    /** Lembar tagihan untuk dicetak / dikirim ke pelanggan, dengan lampiran struk. */
    public function cetak(TagihanTempo $tagihan): View
    {
        return view('tagihan-tempo.cetak', [
            't' => $tagihan->load(['customer', 'struk.details.persediaan', 'struk.retur']),
            'perusahaan' => CompanySettings::find(1),
        ]);
    }

    public function bayar(Request $request, TagihanTempo $tagihan): RedirectResponse
    {
        $d = $request->validate([
            'tanggal' => ['required', 'date'],
            'nominal' => ['required', 'numeric', 'gt:0'],
            'kode_coa_kas' => ['required', 'string'],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ]);
        try {
            $this->tempo->bayar($tagihan->id, $d['tanggal'], $d['nominal'], $d['kode_coa_kas'], $d['keterangan'] ?? null, $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Pembayaran tercatat & dijurnal.');
    }

    public function batal(Request $request, TagihanTempo $tagihan): RedirectResponse
    {
        try {
            $this->tempo->batal($tagihan->id, $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('tagihan_tempo.index')->with('status', "Tagihan {$tagihan->nomor} dibatalkan — struknya bisa ditagih ulang.");
    }
}
