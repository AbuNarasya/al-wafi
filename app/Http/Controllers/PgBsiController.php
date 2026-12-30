<?php

namespace App\Http\Controllers;

use App\Exceptions\AppException;
use App\Models\CoaDetail;
use App\Models\PengaturanVaBsi;
use App\Services\Ledger\PostingService;
use App\Services\PembayaranOnline\AkunTransit;
use App\Services\PembayaranOnline\KlienMaja;
use App\Services\PembayaranOnline\PembayaranOnline;
use App\Services\PembayaranOnline\TarifVaBsi;
use App\Support\MetodeBayar;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * KEUANGAN › Pengaturan Payment Gateway › BSI (24 Des 2026) — VA BSI host-to-host lewat Maja, hak `pg-bsi`.
 * Kunci Maja tetap di `.env` server; saklarnya di Metode Pembayaran Portal, sama seperti DOKU.
 */
class PgBsiController extends Controller
{
    public function edit(): View
    {
        $akun = fn ($q) => $q->where('status', 'aktif')->orderBy('kode_coa')->get()
            ->mapWithKeys(fn ($c) => [$c->kode_coa => "{$c->kode_coa} — {$c->nama_coa}"])->all();

        return view('payment-gateway.bsi', [
            'p' => PengaturanVaBsi::kini(),
            'penampung' => AkunTransit::pilihan(PembayaranOnline::kodeRekening(), PengaturanVaBsi::kini()->kode_coa_penampung),
            'pencairan' => AkunTransit::pilihanPencairan(),
            'masihRekening' => AkunTransit::masihRekening(PengaturanVaBsi::kini()->kode_coa_penampung),
            'kewajiban' => $akun(CoaDetail::where('kode_coa', 'like', '2%')),
            'pendapatan' => $akun(CoaDetail::where('kode_coa', 'not like', '1%')->where('kode_coa', 'not like', '2%')->where('kode_coa', 'not like', '3%')),
            'kurang' => PembayaranOnline::kurangBsi(),
            'kunci' => KlienMaja::siap(), 'produksi' => KlienMaja::produksi(),
            'saklar' => MetodeBayar::aktif('bsi'),
            'tarif' => collect(TarifVaBsi::LABEL)->map(fn ($label, $jenis) => ['label' => $label, 'berlaku' => TarifVaBsi::berlaku($jenis),
                'terjadwal' => TarifVaBsi::terjadwal($jenis), 'riwayat' => TarifVaBsi::riwayat($jenis)])->all(),
        ]);
    }

    public function simpan(Request $request): RedirectResponse
    {
        $d = $request->validate([
            // Setelan lama (rekening bank) boleh ikut tersimpan selama belum diganti — jangan menahan isian lain.
            'kode_coa_penampung' => ['nullable', 'string', Rule::notIn([PembayaranOnline::kodeRekening()]),
                Rule::in(array_keys(AkunTransit::pilihan(null, PengaturanVaBsi::kini()->kode_coa_penampung)))],
            'kode_coa_pencairan' => ['nullable', 'string', Rule::exists('bank_accounts', 'kode_coa')->where('status', 'aktif'), 'different:kode_coa_penampung'],
            'kode_coa_titipan_biaya' => ['nullable', 'string', 'starts_with:2', 'exists:coa_detail,kode_coa'],
            'kode_coa_selisih' => ['nullable', 'string', 'exists:coa_detail,kode_coa'],
            'menit_kedaluwarsa' => ['nullable', 'integer', 'min:'.PembayaranOnline::MENIT_BATAS_MIN, 'max:'.PembayaranOnline::MENIT_BATAS_MAKS],
            'awalan_va' => ['nullable', 'digits_between:1,12'],
            'panjang_va' => ['nullable', 'integer', 'min:6', 'max:20'],
            'awalan_tampil' => ['nullable', 'digits_between:1,12'],
            'petunjuk_bayar' => ['nullable', 'string', 'max:2000'],
        ], [
            'kode_coa_penampung.not_in' => 'Akun penampung VA BSI harus berbeda dari akun penampung DOKU.',
            'kode_coa_pencairan.exists' => 'Rekening pencairan harus kas/rekening aktif di Kas & Rekening.',
            'kode_coa_pencairan.different' => 'Rekening pencairan harus berbeda dari akun penampung.',
            'kode_coa_penampung.in' => 'Akun penampung harus akun aset aktif yang bukan kas/rekening.',
            'menit_kedaluwarsa.min' => 'Batas bayar VA paling cepat '.PembayaranOnline::MENIT_BATAS_MIN.' menit.',
            'menit_kedaluwarsa.max' => 'Batas bayar VA paling lama 7 hari ('.PembayaranOnline::MENIT_BATAS_MAKS.' menit).',
            'awalan_va.digits_between' => 'Awalan nomor VA hanya angka, paling banyak 12.',
            'awalan_tampil.digits_between' => 'Kode di depan nomor VA hanya angka, paling banyak 12.',
        ]);
        // Nomor keluarga + satu angka pemeriksa butuh ruang; terlalu pendek = pesanan baru gagal.
        if (filled($d['panjang_va'] ?? null) && (int) $d['panjang_va'] - strlen((string) ($d['awalan_va'] ?? '')) < 6) {
            return back()->withInput()->withErrors(['panjang_va' => 'Sisakan paling sedikit 6 angka di belakang awalan untuk nomor keluarga.']);
        }
        $d = array_map(fn ($v) => $v === '' ? null : $v, $d);
        PengaturanVaBsi::kini()->fill($d)->save();
        PostingService::lupakanKonteksNeraca();

        return redirect()->route('pg_bsi.edit')->with('status', 'Pengaturan VA BSI disimpan. Berlaku untuk VA yang terbit sesudah ini.');
    }

    /** Biaya yang dipungut dari wali / potongan Maja, dengan tanggal mulai berlaku — lihat TarifVaBsi. */
    public function simpanTarif(Request $request, string $jenis): RedirectResponse
    {
        $d = $request->validate([
            "nominal_{$jenis}" => ['required', 'numeric', 'min:0', 'max:100000'],
            "mulai_{$jenis}" => ['required', 'date', 'after_or_equal:today'],
            "catatan_{$jenis}" => ['nullable', 'string', 'max:500'],
        ], ["mulai_{$jenis}.after_or_equal" => 'Tanggal mulai berlaku tidak boleh lampau.']);
        try {
            TarifVaBsi::simpan($jenis, $d["nominal_{$jenis}"], $d["mulai_{$jenis}"], $d["catatan_{$jenis}"] ?? null, $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('pg_bsi.edit')->with('status', TarifVaBsi::LABEL[$jenis].(Carbon::parse($d["mulai_{$jenis}"])->isToday()
            ? ' baru berlaku mulai sekarang.' : ' baru dijadwalkan.'));
    }

    public function batalTarif(Request $request, int $id): RedirectResponse
    {
        try {
            TarifVaBsi::batalkan($id, $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Tarif terjadwal dibatalkan.');
    }
}
