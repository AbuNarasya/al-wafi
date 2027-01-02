<?php

namespace App\Http\Controllers;

use App\Exceptions\AppException;
use App\Models\BankAccount;
use App\Models\SettlementGateway as Batch;
use App\Services\Modules\KasBelumJelasService;
use App\Services\PembayaranOnline\AkunTransit;
use App\Services\PembayaranOnline\PembayaranOnline;
use App\Services\PembayaranOnline\PencairanBsi;
use App\Services\PembayaranOnline\RekeningKoranBsi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** KEUANGAN › Settlement MIT › Settlement VA BSI — hak ikut Pindah Buku. Lihat PencairanBsi. */
class PencairanBsiController extends Controller
{
    public function index(): View
    {
        $belum = PencairanBsi::belumCair();

        return view('pencairan-va-bsi.index', [
            'belum' => $belum,
            // Dana yang mestinya masuk per transaksi menurut tarif potongan Maja (null = tarif belum diisi).
            'harap' => $belum->mapWithKeys(fn ($t) => [$t->id => ($h = PencairanBsi::perkiraanMasuk(collect([$t]))) === null ? null : (float) $h]),
            'batch' => Batch::with(['rekeningTujuan', 'pencatat'])->where('kanal', 'bsi')->orderByDesc('tanggal_cair')->orderByDesc('id')->limit(50)->get(),
            'opsiRekening' => $this->opsiRekening(),
            'bawaanTujuan' => AkunTransit::bawaanPencairan('bsi'),
        ]);
    }

    /** Unggah rekening koran BSI → cocokkan → tampilkan sebelum dibukukan. */
    public function pratinjau(Request $request): View|RedirectResponse
    {
        $request->validate(['berkas' => ['required', 'file', 'max:5120', 'mimes:xlsx']],
            ['berkas.mimes' => 'Unggah rekening koran (Account Statement) BSI berformat .xlsx.']);
        try {
            $koran = RekeningKoranBsi::baca($request->file('berkas')->getRealPath());
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }
        $token = (string) Str::uuid();
        Cache::put("pencairan-bsi:{$token}", ['koran' => $koran, 'berkas' => $request->file('berkas')->getClientOriginalName(),
            'oleh' => $request->user()->id_pengguna], now()->addHour());

        return view('pencairan-va-bsi.pratinjau', [
            'token' => $token, 'koran' => $koran, 'cek' => $cek = RekeningKoranBsi::periksa($koran),
            // Hanya baris yang akan dibukukan: kas belum teridentifikasi yang ternyata dana VA ini.
            'kembar' => KasBelumJelasService::kembaranSettlement(collect($cek['baris'])->where('status', 'cocok')
                ->map(fn ($b) => ['tanggal' => substr($b['waktu'], 0, 10), 'nominal' => $b['jumlah'], 'ft' => $b['ft']])->values()->all()),
            'opsiRekening' => $this->opsiRekening(),
            'rekeningErp' => $asli = RekeningKoranBsi::rekeningErp($koran), 'bawaanTujuan' => $asli ?? AkunTransit::bawaanPencairan('bsi'),
            // Rekening korannya bukan rekening pencairan di pengaturan → salah unduh, atau pengaturannya perlu diganti.
            'bedaPengaturan' => $asli !== null && ! in_array(AkunTransit::pencairan('bsi'), [null, $asli], true),
        ]);
    }

    public function impor(Request $request): RedirectResponse
    {
        $d = $request->validate(['token' => ['required', 'string'], 'kode_rekening_tujuan' => ['required', 'string']]);
        $simpanan = Cache::get("pencairan-bsi:{$d['token']}");
        if (! $simpanan || $simpanan['oleh'] !== $request->user()->id_pengguna) {
            return redirect()->route('pencairan_bsi.index')->with('error', 'Pratinjau kedaluwarsa. Unggah ulang rekening korannya.');
        }
        try {
            $batch = collect(PencairanBsi::imporKoran($simpanan['koran'], $d['kode_rekening_tujuan'], $request->user()->id_pengguna, $simpanan['berkas']));
        } catch (AppException $e) {
            return redirect()->route('pencairan_bsi.index')->with('error', $e->getMessage());
        }
        Cache::forget("pencairan-bsi:{$d['token']}");

        return redirect()->route('pencairan_bsi.index')->with('status', "Pencairan {$batch->sum('jumlah_transaksi')} transaksi dibukukan: Rp "
            .number_format((float) $batch->sum('total_cair'), 0, ',', '.')." ke rekening penerima ({$batch->count()} tanggal).");
    }

    /** @return array<string,string> rekening bank aktif selain penampung */
    private function opsiRekening(): array
    {
        return BankAccount::where('status', 'aktif')->where('kode_coa', '!=', PembayaranOnline::kodeRekening('bsi'))->orderBy('kode_coa')->get()
            ->mapWithKeys(fn ($b) => [$b->kode_coa => "{$b->kode_coa} — {$b->nama_rekening}"])->all();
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
