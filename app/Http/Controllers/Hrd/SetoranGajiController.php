<?php

namespace App\Http\Controllers\Hrd;

use App\Exceptions\AppException;
use App\Http\Controllers\Controller;
use App\Models\BankAccount;
use App\Models\Hrd\SetoranGaji;
use App\Services\Hrd\SetorGaji;
use App\Support\Akses;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Setoran PPh 21 & iuran BPJS (HRD Fase 7b).
 *  - Sisi KEUANGAN (hak `hrd-persetujuan-gaji`, tanpa brankas): setor, batal setor, putus selisih BPJS.
 *  - Sisi HRD (di balik brankas): isi nominal tagihan BPJS asli.
 */
class SetoranGajiController extends Controller
{
    public function index(): View
    {
        SetorGaji::sinkron();
        $setoran = $this->daftar();
        $pratinjau = [];
        foreach ($setoran as $s) {
            if ($s->status === 'penyesuaian') {
                try {
                    $pratinjau[$s->id] = ['baris' => SetorGaji::barisPenyesuaian($s), 'galat' => null];
                } catch (AppException $e) {
                    $pratinjau[$s->id] = ['baris' => [], 'galat' => $e->getMessage()];
                }
            }
        }

        return view('hrd.setoran-gaji.index', [
            'setoran' => $setoran->groupBy('id_paket'),
            'pratinjau' => $pratinjau,
            'saldo' => SetorGaji::saldoUtang(),
            'rekeningBank' => BankAccount::where('status', 'aktif')->orderBy('kode_coa')->get(),
            'boleh' => Akses::boleh('hrd-persetujuan-gaji', 'ubah'),
        ]);
    }

    public function setor(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate([
            'kode_coa_bank' => ['required', 'string'],
            'tanggal' => ['required', 'date'],
            'bukti' => ['required', 'string', 'max:100'],
        ], ['kode_coa_bank.required' => 'Pilih rekening setoran.', 'bukti.required' => 'Isi NTPN / nomor bukti bayar.']);

        return $this->jalan(fn () => SetorGaji::setor(SetoranGaji::findOrFail($id), $request->user(), $data['kode_coa_bank'], $data['tanggal'], trim($data['bukti'])),
            'Setoran dicatat; jurnal pelunasan utang diposting.');
    }

    public function batalSetor(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate(['catatan' => ['required', 'string', 'max:1000']], ['catatan.required' => 'Tulis alasan pembatalan.']);

        return $this->jalan(fn () => SetorGaji::batalSetor(SetoranGaji::findOrFail($id), $request->user(), $data['catatan']),
            'Setoran dibatalkan; jurnalnya dibalik.');
    }

    public function setujuiPenyesuaian(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate(['tanggal' => ['required', 'date']]);

        return $this->jalan(fn () => SetorGaji::setujuiPenyesuaian(SetoranGaji::findOrFail($id), $request->user(), $data['tanggal']),
            'Selisih disetujui; jurnal penyesuaian diposting dan iuran siap disetor.');
    }

    public function tolakPenyesuaian(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate(['catatan' => ['required', 'string', 'max:1000']], ['catatan.required' => 'Tulis alasan penolakan untuk HRD.']);

        return $this->jalan(fn () => SetorGaji::tolakPenyesuaian(SetoranGaji::findOrFail($id), $request->user(), $data['catatan']),
            'Tagihan dikembalikan ke HRD.');
    }

    public function batalPenyesuaian(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate(['catatan' => ['required', 'string', 'max:1000']], ['catatan.required' => 'Tulis alasan pembatalan.']);

        return $this->jalan(fn () => SetorGaji::batalPenyesuaian(SetoranGaji::findOrFail($id), $request->user(), $data['catatan']),
            'Penyesuaian dibatalkan; jurnalnya dibalik dan tagihan kembali ke HRD.');
    }

    // ── Sisi HRD (brankas) ───────────────────────────────────────────────

    public function tagihan(): View
    {
        SetorGaji::sinkron(denganBrankas: true);

        return view('hrd.setoran-gaji.tagihan', [
            'setoran' => $this->daftar()->filter(fn ($s) => $s->bpjs())->groupBy('id_paket'),
        ]);
    }

    public function simpanTagihan(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate([
            'tagihan' => ['required', 'integer', 'min:0', 'max:9999999999999'],
            'catatan' => ['nullable', 'string', 'max:255'],
        ], ['tagihan.required' => 'Isi nominal tagihan BPJS.']);
        try {
            $s = SetorGaji::isiTagihan(SetoranGaji::findOrFail($id), $request->user(), (int) $data['tagihan'], $data['catatan'] ?? null);
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('hrd.tagihan_bpjs.index')->with('status', $s->status === 'siap'
            ? 'Tagihan cocok dengan payroll — keuangan bisa langsung menyetor.'
            : 'Tagihan disimpan. Selisihnya menunggu persetujuan keuangan.');
    }

    private function daftar()
    {
        return SetoranGaji::with(['paket', 'pengisiTagihan', 'penyetor', 'rekening', 'jurnal', 'jurnalPenyesuaian'])
            ->join('hrd_paket_gaji', 'hrd_paket_gaji.id', '=', 'hrd_setoran_gaji.id_paket')
            ->orderByDesc('hrd_paket_gaji.periode')->orderByRaw("CASE jenis WHEN 'pph21' THEN 1 WHEN 'bpjs_kesehatan' THEN 2 ELSE 3 END")
            ->select('hrd_setoran_gaji.*')->get();
    }

    private function jalan(callable $f, string $pesan): RedirectResponse
    {
        try {
            $f();
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('hrd.setoran_gaji.index')->with('status', $pesan);
    }
}
