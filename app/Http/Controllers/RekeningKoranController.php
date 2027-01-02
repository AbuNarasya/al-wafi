<?php

namespace App\Http\Controllers;

use App\Exceptions\AppException;
use App\Models\BankAccount;
use App\Models\RekeningKoran;
use App\Models\RekeningKoranBaris;
use App\Services\Modules\KasBelumJelasService;
use App\Services\Modules\RekeningKoranService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** KEUANGAN › Transaksi › Rekonsiliasi Rekening Koran — lihat RekeningKoranService. */
class RekeningKoranController extends Controller
{
    public function __construct(private readonly RekeningKoranService $service) {}

    public function index(): View
    {
        $rows = RekeningKoran::with(['rekening', 'pengunggah'])->orderByDesc('sampai')->orderByDesc('id')->paginate(30);

        return view('rekening-koran.index', [
            'rows' => $rows,
            'menunggu' => $rows->getCollection()->mapWithKeys(fn ($k) => [$k->id => $k->baris()->where('status', 'menunggu')->count()]),
            'jumlah' => $rows->getCollection()->mapWithKeys(fn ($k) => [$k->id => $k->baris()->count()]),
        ]);
    }

    public function unggah(Request $request): RedirectResponse
    {
        $request->validate(['berkas' => ['required', 'file', 'max:5120', 'mimes:xlsx']], ['berkas.mimes' => 'Unggah rekening koran berformat .xlsx.']);
        try {
            $koran = $this->service->unggah($request->file('berkas')->getRealPath(), $request->file('berkas')->getClientOriginalName(), $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('rekening_koran.show', $koran->id)->with('status', 'Rekening koran terbaca. Periksa rekomendasinya, lalu tekan Proses. Belum ada yang dibukukan.');
    }

    public function show(RekeningKoran $koran): View
    {
        $koran->load(['rekening', 'pengunggah']);
        $isi = $this->service->susun($koran);

        return view('rekening-koran.show', ['koran' => $koran] + $isi + [
            'opsiRekening' => BankAccount::where('status', 'aktif')->where('kode_coa', '!=', $koran->kode_rekening)->orderBy('kode_coa')->pluck('nama_rekening', 'kode_coa')->all(),
            'akunSiap' => KasBelumJelasService::akun() !== null,
        ]);
    }

    public function proses(Request $request, RekeningKoran $koran): RedirectResponse
    {
        // Satu isian JSON, bukan ratusan isian: batas max_input_vars PHP akan membuang sisanya tanpa suara.
        $d = $request->validate(['pilihan' => ['required', 'json']]);
        $hasil = $this->service->proses($koran, (array) json_decode($d['pilihan'], true), $request->user()->id_pengguna);
        $teks = ['cocok' => 'dicocokkan', 'va_bsi' => 'settlement VA BSI dibukukan', 'belum_jelas' => 'dicatat ke Kas Masuk Belum Teridentifikasi',
            'pindah_buku' => 'pindah buku dicatat', 'lewati' => 'dilewati'];
        $ringkas = collect($hasil['jumlah'])->filter()->map(fn ($n, $j) => "{$n} {$teks[$j]}")->implode(', ');
        $r = redirect()->route('rekening_koran.show', $koran->id);
        if ($ringkas !== '' || $hasil['gagal'] === []) {
            $r->with('status', $ringkas !== '' ? "Diproses: {$ringkas}." : 'Tidak ada baris yang perlu dibukukan.');
        }

        return $hasil['gagal'] === [] ? $r : $r->with('gagalKoran', $hasil['gagal']);
    }

    public function buka(Request $request, RekeningKoranBaris $baris): RedirectResponse
    {
        try {
            $this->service->bukaLagi($baris, $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Baris dibuka lagi.');
    }
}
