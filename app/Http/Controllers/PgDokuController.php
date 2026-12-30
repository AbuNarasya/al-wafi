<?php

namespace App\Http\Controllers;

use App\Exceptions\AppException;
use App\Models\CoaDetail;
use App\Models\CompanySettings;
use App\Models\PengaturanVaBsi;
use App\Services\Ledger\PostingService;
use App\Services\PembayaranOnline\AkunTransit;
use App\Services\PembayaranOnline\KlienDoku;
use App\Services\PembayaranOnline\PembayaranOnline;
use App\Services\PembayaranOnline\TarifPotonganDoku;
use App\Services\PembayaranOnline\TarifVa;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * KEUANGAN › Pengaturan Payment Gateway › DOKU (17 Des 2026) — semua pengaturan DOKU di satu layar, hak `pg-doku`.
 * Nilainya tetap di `company_settings` (akun & batas bayar) dan `tarif_biaya_va` (biaya VA); kunci rahasia tetap di `.env`.
 * Payment gateway lain kelak mendapat modul & layar sendiri di sub-grup yang sama.
 */
class PgDokuController extends Controller
{
    public function edit(): View
    {
        $s = CompanySettings::find(1) ?? new CompanySettings(['id' => 1]);
        $akun = fn ($q) => $q->orderBy('kode_coa')->get()->mapWithKeys(fn ($c) => [$c->kode_coa => "{$c->kode_coa} — {$c->nama_coa}"])->all();

        return view('payment-gateway.doku', [
            's' => $s,
            'penampung' => AkunTransit::pilihan(PengaturanVaBsi::kini()->kode_coa_penampung, $s->kode_coa_doku),
            'pencairan' => AkunTransit::pilihanPencairan(),
            'masihRekening' => AkunTransit::masihRekening(PembayaranOnline::kodeRekening()),
            'kewajiban' => $akun(CoaDetail::where('status', 'aktif')->where('kode_coa', 'like', '2%')),
            // Akun laba rugi (bukan aset/kewajiban/ekuitas) untuk selisih biaya layanan.
            'pendapatan' => $akun(CoaDetail::where('status', 'aktif')->where('kode_coa', 'not like', '1%')
                ->where('kode_coa', 'not like', '2%')->where('kode_coa', 'not like', '3%')),
            'bawaanRekening' => (string) config('services.doku.kode_rekening'),
            'bawaanBiaya' => (string) config('services.doku.akun_biaya'),
            'bawaanMenit' => max(1, (int) config('services.doku.kedaluwarsa_jam')) * 60,
            'menitBerlaku' => PembayaranOnline::menitKedaluwarsa(),
            'status' => [
                'kunci' => KlienDoku::siap(),
                'produksi' => KlienDoku::produksi(),
                'siap' => PembayaranOnline::siap(),
                'tersedia' => PembayaranOnline::tersedia('doku'),
                'bank' => PembayaranOnline::namaBank(),
                'notifikasi' => route('doku.notifikasi'),
            ],
            'biayaVa' => ['berlaku' => TarifVa::berlaku(), 'terjadwal' => TarifVa::terjadwal(), 'riwayat' => TarifVa::riwayat()],
            'potongan' => ['berlaku' => TarifPotonganDoku::berlaku(), 'terjadwal' => TarifPotonganDoku::terjadwal(), 'riwayat' => TarifPotonganDoku::riwayat()],
            // Isian awal dari tautan peringatan Settlement DOKU ("perbarui tarif potongan").
            'usulPotongan' => request()->integer('potongan') ?: null,
        ]);
    }

    public function simpan(Request $request): RedirectResponse
    {
        $d = $request->validate([
            // Setelan lama (rekening bank) boleh ikut tersimpan selama belum diganti — jangan menahan isian lain.
            'kode_coa_doku' => ['nullable', 'string', Rule::notIn(array_filter([PengaturanVaBsi::kini()->kode_coa_penampung])),
                Rule::in(array_keys(AkunTransit::pilihan(null, CompanySettings::whereKey(1)->value('kode_coa_doku'))))],
            'kode_coa_pencairan_doku' => ['nullable', 'string', Rule::exists('bank_accounts', 'kode_coa')->where('status', 'aktif'), 'different:kode_coa_doku'],
            'kode_coa_titipan_biaya_va' => ['nullable', 'string', 'starts_with:2', 'exists:coa_detail,kode_coa'],
            // Pendapatan selisih biaya layanan VA (biaya dipungut − fee aktual DOKU di laporan settlement).
            'kode_coa_selisih_biaya_va' => ['nullable', 'string', 'exists:coa_detail,kode_coa'],
            'menit_kedaluwarsa_va' => ['nullable', 'integer', 'min:'.PembayaranOnline::MENIT_BATAS_MIN, 'max:'.PembayaranOnline::MENIT_BATAS_MAKS],
        ], [
            'kode_coa_doku.not_in' => 'Akun penampung DOKU harus berbeda dari akun penampung VA BSI.',
            'kode_coa_pencairan_doku.exists' => 'Rekening pencairan harus kas/rekening aktif di Kas & Rekening.',
            'kode_coa_pencairan_doku.different' => 'Rekening pencairan harus berbeda dari akun penampung.',
            'kode_coa_doku.in' => 'Akun penampung harus akun aset aktif yang bukan kas/rekening.',
            'menit_kedaluwarsa_va.min' => 'Batas bayar VA paling cepat '.PembayaranOnline::MENIT_BATAS_MIN.' menit.',
            'menit_kedaluwarsa_va.max' => 'Batas bayar VA paling lama 7 hari ('.PembayaranOnline::MENIT_BATAS_MAKS.' menit).',
        ]);
        foreach ($d as $k => $v) {
            $d[$k] = $v === '' ? null : $v;
        }
        // Baris pengaturan dibuat oleh Pengaturan Perusahaan (nama & periode buku wajib) — di sini hanya diubah.
        $s = CompanySettings::find(1);
        if (! $s) {
            return back()->withInput()->with('error', 'Lengkapi SETTING AWAL › Pengaturan Perusahaan lebih dulu.');
        }
        // Model mencatat jejak perubahan (MencatatJejak) — siapa mengganti akun / batas bayar.
        $s->update($d);
        PostingService::lupakanKonteksNeraca();

        return redirect()->route('pg_doku.edit')->with('status', 'Pengaturan DOKU disimpan. Berlaku untuk VA yang terbit sesudah ini.');
    }

    /** Tarif biaya Virtual Account — lihat App\Services\PembayaranOnline\TarifVa. */
    public function simpanBiayaVa(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'biaya_va' => ['required', 'numeric', 'min:0', 'max:100000'],
            'berlaku_mulai' => ['required', 'date', 'after_or_equal:today'],
            'catatan_va' => ['nullable', 'string', 'max:500'],
        ], ['berlaku_mulai.after_or_equal' => 'Tanggal mulai berlaku tidak boleh lampau.']);
        try {
            TarifVa::simpan($d['biaya_va'], $d['berlaku_mulai'], $d['catatan_va'] ?? null, $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('pg_doku.edit')->with('status', Carbon::parse($d['berlaku_mulai'])->isToday()
            ? 'Biaya VA baru berlaku mulai sekarang untuk VA yang terbit sesudah ini.'
            : 'Biaya VA baru dijadwalkan.');
    }

    /** Tarif potongan DOKU per transaksi VA — lihat App\Services\PembayaranOnline\TarifPotonganDoku. */
    public function simpanPotongan(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'potongan_doku' => ['required', 'numeric', 'min:0', 'max:100000'],
            'potongan_mulai' => ['required', 'date', 'after_or_equal:today'],
            'catatan_potongan' => ['nullable', 'string', 'max:500'],
        ], ['potongan_mulai.after_or_equal' => 'Tanggal mulai berlaku tidak boleh lampau.']);
        try {
            TarifPotonganDoku::simpan($d['potongan_doku'], $d['potongan_mulai'], $d['catatan_potongan'] ?? null, $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->to(route('pg_doku.edit').'#potongan-doku')->with('status', Carbon::parse($d['potongan_mulai'])->isToday()
            ? 'Potongan DOKU baru dipakai mulai sekarang untuk VA yang lunas sesudah ini.'
            : 'Potongan DOKU baru dijadwalkan.');
    }

    public function batalPotongan(Request $request, int $id): RedirectResponse
    {
        try {
            TarifPotonganDoku::batalkan($id, $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Tarif potongan terjadwal dibatalkan.');
    }

    public function batalBiayaVa(Request $request, int $id): RedirectResponse
    {
        try {
            TarifVa::batalkan($id, $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Tarif terjadwal dibatalkan.');
    }
}
