<?php

namespace App\Http\Controllers\Hrd;

use App\Exceptions\AppException;
use App\Http\Controllers\Controller;
use App\Models\CoaDetail;
use App\Models\Hrd\AkunPenggajian;
use App\Models\Hrd\KomponenGaji;
use App\Models\BankAccount;
use App\Models\Hrd\PaketGaji;
use App\Models\Hrd\PembayaranGaji;
use App\Services\Hrd\BayarGaji;
use App\Services\Hrd\LaporanGaji;
use App\Support\Export\Exporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use App\Services\Hrd\JurnalGaji;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Sisi KEUANGAN penggajian (HRD Fase 6b) — tanpa brankas: hanya ringkasan jurnal (per akun & bagian),
 * keputusan setujui / tolak / batalkan, pencatatan pembayaran, dan pemetaan akun. Hak `hrd-persetujuan-gaji`.
 */
class PersetujuanGajiController extends Controller
{
    public function index(): View
    {
        return view('hrd.persetujuan-gaji.index', [
            'paket' => PaketGaji::with(['pengaju', 'pemutus'])->where('status', '!=', 'draf')->orWhereNotNull('catatan_keuangan')
                ->orderByDesc('periode')->get(),
        ]);
    }

    public function show(int $id): View
    {
        $paket = PaketGaji::with(['pengaju', 'pemutus', 'jurnal', 'pembayaran'])->findOrFail($id);
        $lalu = PaketGaji::whereDate('periode', '<', $paket->periode->toDateString())->whereNotNull('ringkasan_jurnal')
            ->orderByDesc('periode')->first();

        return view('hrd.persetujuan-gaji.show', [
            'paket' => $paket,
            'lalu' => $lalu,
            'rekap' => $this->rekapAkun($paket->ringkasan_jurnal),
            'rekapLalu' => $this->rekapAkun($lalu?->ringkasan_jurnal),
            'bayar' => $paket->final() ? BayarGaji::ringkasan($paket) : null,
        ]);
    }

    /** Status bayar per nama, TANPA nominal. */
    private function perOrang(PaketGaji $paket): array
    {
        if (! $paket->final() || $paket->pembayaran->isEmpty()) {
            return [];
        }
        $status = BayarGaji::statusOrang($paket);

        return $paket->slip()->with('karyawan:kode,nama')->get(['id', 'id_paket', 'kode_karyawan'])
            ->map(fn ($s) => ['nama' => $s->karyawan?->nama ?? $s->kode_karyawan] + $status[$s->id])
            ->sortBy('nama', SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
    }

    public function setujui(Request $request, int $id): RedirectResponse
    {
        return $this->putus(fn () => JurnalGaji::setujui(PaketGaji::findOrFail($id), $request->user()), 'Paket gaji disetujui; jurnal diposting.');
    }

    public function tolak(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate(['catatan' => ['required', 'string', 'max:1000']], ['catatan.required' => 'Tulis alasan penolakan untuk HRD.']);

        return $this->putus(fn () => JurnalGaji::tolak(PaketGaji::findOrFail($id), $request->user(), $data['catatan']), 'Paket gaji dikembalikan ke HRD.');
    }

    public function batalkan(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate(['catatan' => ['required', 'string', 'max:1000']], ['catatan.required' => 'Tulis alasan pembatalan.']);

        return $this->putus(fn () => JurnalGaji::batalkan(PaketGaji::findOrFail($id), $request->user(), $data['catatan']), 'Paket gaji dibatalkan; jurnal dibalik dan paket kembali Draf.');
    }

    // ── Pembayaran gaji (Fase 7a) ────────────────────────────────────────

    /** Halaman keuangan untuk mencatat gelombang yang disiapkan HRD — dibuka dari menu Pembayaran Gaji, tanpa brankas. */
    public function pembayaran(int $id): View|RedirectResponse
    {
        $paket = PaketGaji::with(['penyerah', 'pembayaran.pemilih', 'pembayaran.penyiap', 'pembayaran.pembayar', 'pembayaran.rekening', 'pembayaran.jurnal'])->findOrFail($id);
        if (! $paket->final()) {
            return redirect()->route('hrd.persetujuan_gaji.show', $paket->id)->with('error', 'Paket ini belum disetujui, jadi belum ada pembayarannya.');
        }

        return view('hrd.pembayaran-gaji.catat', [
            'paket' => $paket,
            'rekeningBank' => BankAccount::where('status', 'aktif')->orderBy('kode_coa')->get(),
            'bayar' => BayarGaji::ringkasan($paket),
            'utangJurnal' => BayarGaji::sisaUtangJurnal($paket),
            'perOrang' => $this->perOrang($paket),
            'pilihan' => BayarGaji::pilihan($paket),
        ]);
    }

    /** Keuangan menentukan siapa didahulukan dan berapa: rupiah (cara A) atau persen (cara B). */
    public function pilih(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate([
            'metode' => ['required', 'in:'.implode(',', array_keys(PembayaranGaji::METODE))],
            'pilihan' => ['required', 'json'],
        ], ['pilihan.required' => 'Centang dulu karyawan yang akan dibayar.']);

        return $this->putus(fn () => BayarGaji::pilih(PaketGaji::findOrFail($id), $request->user(), BayarGaji::bacaPilihan($data['pilihan']), $data['metode'])->paket,
            BayarGaji::cara() === 'berkas' ? 'Pilihan dikirim ke HRD. Gelombangnya bisa dibayar setelah HRD membuat berkasnya.'
            : 'Gelombang dibuat. Transfer sesuai daftarnya, lalu tekan Catat pembayaran.', 'hrd.pembayaran_gaji.show');
    }

    /** Keuangan membatalkan gelombang yang ia pilih sendiri dan belum dicatat. */
    public function batalPilih(Request $request, int $id, int $bayar): RedirectResponse
    {
        $p = $this->gelombang($id, $bayar);
        abort_unless($p->bisaDibatalkanKeuangan(), 422, 'Gelombang ini hanya bisa ditarik HRD.');

        return $this->putus(function () use ($p, $request) {
            BayarGaji::tarik($p, $request->user(), true);

            return $p->paket;
        }, 'Gelombang dibatalkan; karyawannya bisa dipilih lagi.', 'hrd.pembayaran_gaji.show');
    }

    public function bayar(Request $request, int $id, int $bayar): RedirectResponse
    {
        $data = $request->validate([
            'kode_coa_bank' => ['required', 'string'],
            'tanggal' => ['required', 'date'],
        ], ['kode_coa_bank.required' => 'Pilih rekening pembayaran.']);

        return $this->putus(fn () => BayarGaji::bayar($this->gelombang($id, $bayar), $request->user(), $data['kode_coa_bank'], $data['tanggal'])->paket,
            'Pembayaran gaji dicatat; jurnal pelunasan utang gaji diposting.', 'hrd.pembayaran_gaji.show');
    }

    public function batalBayar(Request $request, int $id, int $bayar): RedirectResponse
    {
        $data = $request->validate(['catatan' => ['required', 'string', 'max:1000']], ['catatan.required' => 'Tulis alasan pembatalan.']);

        return $this->putus(fn () => BayarGaji::batalBayar($this->gelombang($id, $bayar), $request->user(), $data['catatan'])->paket,
            'Pembayaran dibatalkan; jurnalnya dibalik dan pembayaran kembali menunggu dicatat.', 'hrd.pembayaran_gaji.show');
    }

    /** Unduh daftar transfer per orang — hanya cara rincian (daftarnya memang diserahkan HRD ke keuangan). */
    public function rincianBayar(int $id, int $bayar): Response|StreamedResponse|JsonResponse
    {
        $p = $this->gelombang($id, $bayar);
        abort_unless($p->cara === 'rincian' && $p->rincian && $p->metode === 'transfer', 404);
        $baris = [];
        foreach (array_values($p->rincian) as $i => $b) {
            $baris[] = ['No' => $i + 1, 'Nama' => $b['nama'], 'Bank' => $b['bank'], 'No Rekening' => $b['no_rekening'],
                'Atas Nama' => $b['atas_nama'], 'Nominal' => $b['nominal']];
        }

        return Exporter::download((string) request()->query('format', 'xlsx'), 'Transfer-Gaji-'.$p->paket->periode->format('Y-m').'-gelombang-'.$p->gelombang,
            'Transfer gaji '.$p->paket->namaPeriode().' gelombang '.$p->gelombang, $baris);
    }

    /** Tanda terima gaji tunai dari daftar yang diserahkan HRD (cara rincian). Cara berkas: dicetak HRD. */
    public function tandaTerima(int $id, int $bayar): View
    {
        $p = $this->gelombang($id, $bayar);
        abort_unless($p->metode === 'tunai' && $p->cara === 'rincian' && $p->rincian, 404);

        return view('hrd.pembayaran-gaji.tanda-terima', ['p' => $p, 'baris' => $p->rincian, 'lembaga' => LaporanGaji::lembaga()]);
    }

    private function gelombang(int $idPaket, int $id): PembayaranGaji
    {
        return PembayaranGaji::where('id_paket', $idPaket)->findOrFail($id);
    }

    // ── Pemetaan akun ────────────────────────────────────────────────────

    public function akun(): View
    {
        return view('hrd.persetujuan-gaji.akun', [
            'peta' => AkunPenggajian::peta(),
            'komponen' => KomponenGaji::orderBy('jenis')->orderBy('urutan')->get(),
            'coa' => CoaDetail::orderBy('kode_coa')->get(['kode_coa', 'nama_coa']),
            'kurang' => JurnalGaji::kekuranganAkun(),
        ]);
    }

    public function simpanAkun(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'akun' => ['array'],
            'akun.*' => ['nullable', 'exists:coa_detail,kode_coa'],
            'komponen' => ['array'],
            'komponen.*' => ['nullable', 'exists:coa_detail,kode_coa'],
        ]);
        foreach (array_intersect_key($data['akun'] ?? [], AkunPenggajian::KUNCI) as $kunci => $kode) {
            AkunPenggajian::updateOrCreate(['kunci' => $kunci], ['kode_coa' => $kode ?: null, 'diubah_oleh' => $request->user()->id_pengguna]);
        }
        foreach ($data['komponen'] ?? [] as $kode => $coa) {
            KomponenGaji::whereKey($kode)->update(['kode_coa' => $coa ?: null]);
        }
        $kurang = JurnalGaji::kekuranganAkun();

        return redirect()->route('hrd.akun_penggajian.index')
            ->with($kurang ? 'error' : 'status', $kurang ? 'Disimpan, tetapi belum lengkap: '.implode(' ', $kurang) : 'Akun penggajian disimpan dan lengkap.');
    }

    /** @return array<string,array{nama:string,debet:int,kredit:int}> */
    private function rekapAkun(?array $ringkasan): array
    {
        $r = [];
        foreach ($ringkasan['baris'] ?? [] as $l) {
            $r[$l['kode_coa']] ??= ['nama' => $l['nama_coa'], 'debet' => 0, 'kredit' => 0];
            $r[$l['kode_coa']]['debet'] += $l['debet'];
            $r[$l['kode_coa']]['kredit'] += $l['kredit'];
        }
        ksort($r);

        return $r;
    }

    private function putus(callable $f, string $pesan, string $tujuan = 'hrd.persetujuan_gaji.show'): RedirectResponse
    {
        try {
            $paket = $f();
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route($tujuan, $paket->id)->with('status', $pesan);
    }
}
