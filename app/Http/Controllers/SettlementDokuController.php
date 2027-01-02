<?php

namespace App\Http\Controllers;

use App\Exceptions\AppException;
use App\Models\BankAccount;
use App\Models\CoaDetail;
use App\Models\SettlementGateway as Batch;
use App\Services\Modules\KasBelumJelasService;
use App\Services\PembayaranOnline\AkunTransit;
use App\Services\PembayaranOnline\PembayaranOnline;
use App\Services\PembayaranOnline\SettlementGateway;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * KEUANGAN › Settlement MIT › Settlement DOKU (17 Des 2026): unggah laporan settlement XLSX dari DOKU → pratinjau
 * → satu jurnal per batch (fee aktual & selisih biaya layanan). Hak ikut Pindah Buku. Lihat SettlementGateway.
 */
class SettlementDokuController extends Controller
{
    public function index(): View
    {
        $belum = SettlementGateway::belumCair();

        return view('settlement-doku.index', [
            'batch' => Batch::with(['rekeningTujuan', 'pencatat'])->where('kanal', 'doku')->orderByDesc('tanggal_cair')->orderByDesc('id')->limit(50)->get(),
            'belum' => $belum,
            // Total − potongan yang sudah dijurnal saat lunas = yang semestinya tampil sebagai Ready to Settle di DOKU.
            'totalBelum' => SettlementGateway::saldoDitahan(),
            'opsiRekening' => $this->opsiRekening(),
        ]);
    }

    public function pratinjau(Request $request): View|RedirectResponse
    {
        $request->validate(['berkas' => ['required', 'file', 'max:5120', 'mimes:xlsx']],
            ['berkas.mimes' => 'Unggah laporan settlement DOKU berformat .xlsx.']);
        try {
            $laporan = SettlementGateway::baca($request->file('berkas')->getRealPath());
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }
        $token = (string) Str::uuid();
        Cache::put("settlement-doku:{$token}", ['laporan' => $laporan, 'berkas' => $request->file('berkas')->getClientOriginalName(),
            'oleh' => $request->user()->id_pengguna], now()->addHour());

        $cek = SettlementGateway::periksa($laporan);

        return view('settlement-doku.pratinjau', [
            'token' => $token, 'laporan' => $laporan, 'cek' => $cek,
            'kembar' => $cek['tanggal_cair'] ? KasBelumJelasService::kembaranSettlement([['tanggal' => $cek['tanggal_cair'], 'nominal' => $cek['total']['cair']]]) : [],
            'opsiRekening' => $this->opsiRekening(), 'namaAkun' => CoaDetail::whereIn('kode_coa', array_keys($cek['per_akun']))->pluck('nama_coa', 'kode_coa'),
            'bawaanTujuan' => AkunTransit::bawaanPencairan('doku'),
        ]);
    }

    public function simpan(Request $request): RedirectResponse
    {
        $d = $request->validate(['token' => ['required', 'string'], 'kode_rekening_tujuan' => ['required', 'string']]);
        $simpanan = Cache::get("settlement-doku:{$d['token']}");
        if (! $simpanan || $simpanan['oleh'] !== $request->user()->id_pengguna) {
            return redirect()->route('settlement_doku.index')->with('error', 'Pratinjau kedaluwarsa. Unggah ulang laporannya.');
        }
        try {
            $batch = SettlementGateway::simpan($simpanan['laporan'], $d['kode_rekening_tujuan'], $request->user()->id_pengguna, $simpanan['berkas']);
        } catch (AppException $e) {
            return redirect()->route('settlement_doku.index')->with('error', $e->getMessage());
        }
        Cache::forget("settlement-doku:{$d['token']}");

        return redirect()->route('settlement_doku.index')->with('status',
            "Settlement {$batch->jumlah_transaksi} transaksi dibukukan: Rp ".number_format((float) $batch->total_cair, 0, ',', '.').' ke rekening penerima.');
    }

    public function void(Request $request, int $id): RedirectResponse
    {
        $d = $request->validate(['alasan' => ['required', 'string', 'max:200']]);
        try {
            SettlementGateway::void($id, $d['alasan'], $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Settlement dibatalkan; jurnalnya dibalik dan transaksinya bisa diimpor ulang.');
    }

    /** @return array<string,string> rekening bank aktif selain penampung DOKU (setelan lama) */
    private function opsiRekening(): array
    {
        $doku = PembayaranOnline::kodeRekening();

        return BankAccount::where('status', 'aktif')->where('kode_coa', '!=', $doku)->orderBy('kode_coa')->get()
            ->mapWithKeys(fn ($b) => [$b->kode_coa => "{$b->kode_coa} — {$b->nama_rekening}"])->all();
    }
}
