<?php

namespace App\Http\Controllers;

use App\Models\BusinessUnit;
use App\Models\CoaDetail;
use App\Models\CompanySettings;
use App\Services\Ledger\PostingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Pengaturan perusahaan — baris tunggal (singleton id=1). Hanya edit.
 * periode_awal_pembukuan menggerakkan Laba/Rugi Tahun Berjalan di Neraca.
 */
class CompanySettingsController extends Controller
{
    private const ID = 1;

    public function edit(): View
    {
        $s = CompanySettings::find(self::ID) ?? new CompanySettings(['id' => self::ID, 'mata_uang' => 'IDR', 'bulan_awal_anggaran' => 1]);

        return view('company-settings.edit', [
            's' => $s,
            'opsiUnit' => BusinessUnit::orderBy('kode_unit')->pluck('nama_unit', 'kode_unit')->all(),
            // Akun liabilitas saja (kelompok 2) — penampung barang diterima belum ditagih.
            // Biaya VA pembayaran online (24 Okt 2026; DOKU sejak 16 Des 2026) — hanya instans yang punya portal wali.
            'biayaVa' => \App\Support\Instans::portalWali() ? [
                'berlaku' => \App\Services\PembayaranOnline\TarifVa::berlaku(),
                'terjadwal' => \App\Services\PembayaranOnline\TarifVa::terjadwal(),
                'riwayat' => \App\Services\PembayaranOnline\TarifVa::riwayat(),
                // Potongan aktual DOKU (17 Des 2026) — selisihnya ke akun pendapatan selisih.
                'potongan' => \App\Services\PembayaranOnline\PotonganGateway::daftar(),
                'potonganSemua' => \App\Services\PembayaranOnline\PotonganGateway::berlaku('doku', null),
                'akunSelisih' => \App\Services\PembayaranOnline\PotonganGateway::akunSelisih(),
                'bank' => \App\Models\TransaksiGateway::LABEL_BANK,
            ] : null,
            // Akun pembayaran online DOKU (16 Des 2026) — kosong = pengaturan server.
            'akunDoku' => \App\Support\Instans::portalWali() ? [
                'rekening' => \App\Models\BankAccount::where('status', 'aktif')->orderBy('kode_coa')->get()
                    ->mapWithKeys(fn ($b) => [$b->kode_coa => "{$b->kode_coa} — {$b->nama_rekening}"])->all(),
                'kewajiban' => CoaDetail::where('status', 'aktif')->where('kode_coa', 'like', '2%')->orderBy('kode_coa')->get()
                    ->mapWithKeys(fn ($c) => [$c->kode_coa => "{$c->kode_coa} — {$c->nama_coa}"])->all(),
                'bawaanRekening' => (string) config('services.doku.kode_rekening'),
                'bawaanBiaya' => (string) config('services.doku.akun_biaya'),
                // Akun laba rugi (bukan aset/kewajiban/ekuitas) untuk selisih biaya layanan.
                'pendapatan' => CoaDetail::where('status', 'aktif')->where('kode_coa', 'not like', '1%')->where('kode_coa', 'not like', '2%')
                    ->where('kode_coa', 'not like', '3%')->orderBy('kode_coa')->get()
                    ->mapWithKeys(fn ($c) => [$c->kode_coa => "{$c->kode_coa} — {$c->nama_coa}"])->all(),
            ] : null,
            'opsiGrni' => CoaDetail::where('status', 'aktif')->where('kode_coa', 'like', '2%')->orderBy('kode_coa')->get()
                ->mapWithKeys(fn ($c) => [$c->kode_coa => "{$c->kode_coa} — {$c->nama_coa}"])->all(),
            // Al Wafi saja: Hutang ke Wafi Mart (akun liabilitas, kelompok 2) — 11 Nov 2026.
            'opsiHutangWafiMart' => \App\Support\Instans::adalah('alwafi')
                ? CoaDetail::where('status', 'aktif')->where('kode_coa', 'like', '2%')->orderBy('kode_coa')->get()
                    ->mapWithKeys(fn ($c) => [$c->kode_coa => "{$c->kode_coa} — {$c->nama_coa}"])->all()
                : null,
            // Akun cara bayar kasir (3 Des 2026): aset (QRIS, piutang tempo) & kewajiban (saldo pelanggan).
            'akunKasir' => \App\Support\Instans::modulHidup('pos') ? [
                'aset' => CoaDetail::where('status', 'aktif')->where('kode_coa', 'like', '1%')->orderBy('kode_coa')->get()
                    ->mapWithKeys(fn ($c) => [$c->kode_coa => "{$c->kode_coa} — {$c->nama_coa}"])->all(),
                'kewajiban' => CoaDetail::where('status', 'aktif')->where('kode_coa', 'like', '2%')->orderBy('kode_coa')->get()
                    ->mapWithKeys(fn ($c) => [$c->kode_coa => "{$c->kode_coa} — {$c->nama_coa}"])->all(),
            ] : null,
            // Wafi Mart saja: Piutang ke Al Wafi (akun aset, kelompok 1) — 11 Nov 2026.
            'opsiPiutangAlWafi' => \App\Support\Instans::adalah('wafimart')
                ? CoaDetail::where('status', 'aktif')->where('kode_coa', 'like', '1%')->orderBy('kode_coa')->get()
                    ->mapWithKeys(fn ($c) => [$c->kode_coa => "{$c->kode_coa} — {$c->nama_coa}"])->all()
                : null,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'nama_perusahaan' => ['required', 'string', 'max:255'],
            'jenis_perusahaan' => ['required', 'string', 'max:255'],
            'alamat' => ['nullable', 'string'],
            'telepon' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'npwp' => ['nullable', 'string', 'max:255'],
            'mata_uang' => ['required', 'string', 'max:10'],
            'periode_awal_pembukuan' => ['required', 'date'],
            'bulan_awal_anggaran' => ['required', 'integer', 'between:1,12'],
            'topup_tunai_dompet_santri' => ['nullable', 'boolean'],
            'kode_unit_neraca' => ['nullable', 'string', 'exists:business_units,kode_unit'],
            'kode_coa_grni' => ['nullable', 'string', 'exists:coa_detail,kode_coa'],
            'kode_coa_kartu_santri' => ['nullable', 'string', 'exists:coa_detail,kode_coa'],
            'kode_coa_hutang_toko' => ['nullable', 'string', 'exists:coa_detail,kode_coa'],
            'kode_coa_qris' => ['nullable', 'string', 'exists:coa_detail,kode_coa'],
            'kode_coa_piutang_tempo' => ['nullable', 'string', 'exists:coa_detail,kode_coa'],
            'kode_coa_saldo_pelanggan' => ['nullable', 'string', 'exists:coa_detail,kode_coa'],
            'kode_coa_doku' => ['nullable', 'string', \Illuminate\Validation\Rule::exists('bank_accounts', 'kode_coa')->where('status', 'aktif')],
            'kode_coa_titipan_biaya_va' => ['nullable', 'string', 'starts_with:2', 'exists:coa_detail,kode_coa'],
            // Pendapatan selisih biaya layanan VA (biaya dipungut − potongan aktual penyedia) — 17 Des 2026.
            'kode_coa_selisih_biaya_va' => ['nullable', 'string', 'exists:coa_detail,kode_coa'],
            'batas_jajan_harian' => ['nullable', 'numeric', 'min:0'],
            'kode_unit_wafimart' => ['nullable', 'string', 'exists:business_units,kode_unit'],
            'keterangan' => ['nullable', 'string'],
        ]);
        // Tak terkirim (formulir lama) = biarkan; terkirim kosong = dikosongkan.
        if ($request->has('kode_unit_wafimart')) {
            $data['kode_unit_wafimart'] = ($data['kode_unit_wafimart'] ?? null) ?: null;
        }
        $data['kode_coa_grni'] = ($data['kode_coa_grni'] ?? null) ?: null;
        // Isiannya hanya tampil di instans Wafi Mart — tak terkirim = biarkan nilai tersimpan (di Al Wafi akun ini
        // dipasang migrasi untuk kasir yang belum dipisah).
        if (\App\Support\Instans::adalah('wafimart') && $request->has('kode_coa_kartu_santri')) {
            $data['kode_coa_kartu_santri'] = ($data['kode_coa_kartu_santri'] ?? null) ?: null;
        } else {
            unset($data['kode_coa_kartu_santri']);
        }
        if (\App\Support\Instans::adalah('alwafi') && $request->has('kode_coa_hutang_toko')) {
            $data['kode_coa_hutang_toko'] = ($data['kode_coa_hutang_toko'] ?? null) ?: null;
        } else {
            unset($data['kode_coa_hutang_toko']);
        }
        // Akun kasir (3 Des 2026) — isiannya hanya tampil bila modul kasir hidup; tak terkirim = biarkan.
        // Akun DOKU (16 Des 2026) ikut aturan yang sama: isiannya hanya tampil di instans ber-portal wali.
        foreach (['kode_coa_qris', 'kode_coa_piutang_tempo', 'kode_coa_saldo_pelanggan', 'kode_coa_doku', 'kode_coa_titipan_biaya_va', 'kode_coa_selisih_biaya_va'] as $kolom) {
            if ($request->has($kolom)) {
                $data[$kolom] = ($data[$kolom] ?? null) ?: null;
            } else {
                unset($data[$kolom]);
            }
        }
        // Tak terkirim (formulir lama) = biarkan nilai tersimpan; jangan diam-diam jadi nol.
        if (($data['batas_jajan_harian'] ?? null) === null) {
            unset($data['batas_jajan_harian']);
        }
        // Isiannya tak tampil di instans Wafi Mart — tak terkirim = biarkan nilai tersimpan.
        if ($request->has('topup_tunai_dompet_santri')) {
            $data['topup_tunai_dompet_santri'] = $request->boolean('topup_tunai_dompet_santri');
        }
        $data['kode_unit_neraca'] = ($data['kode_unit_neraca'] ?? null) ?: null;

        CompanySettings::updateOrCreate(['id' => self::ID], $data);

        // Konteks neraca di-cache per proses; tanpa ini, jurnal yang diposting
        // sesudah pengaturannya diubah masih memakai unit penampung yang lama.
        PostingService::lupakanKonteksNeraca();

        return redirect()->route('company_settings.edit')->with('status', 'Pengaturan perusahaan berhasil disimpan.');
    }

    /** Tarif biaya Virtual Account DOKU — lihat App\Services\PembayaranOnline\TarifVa. */
    public function simpanBiayaVa(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'biaya_va' => ['required', 'numeric', 'min:0', 'max:100000'],
            'berlaku_mulai' => ['required', 'date', 'after_or_equal:today'],
            'catatan_va' => ['nullable', 'string', 'max:500'],
        ], ['berlaku_mulai.after_or_equal' => 'Tanggal mulai berlaku tidak boleh lampau.']);
        try {
            \App\Services\PembayaranOnline\TarifVa::simpan($d['biaya_va'], $d['berlaku_mulai'], $d['catatan_va'] ?? null, $request->user()->id_pengguna);
        } catch (\App\Exceptions\AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('company_settings.edit')->with('status', \Illuminate\Support\Carbon::parse($d['berlaku_mulai'])->isToday()
            ? 'Biaya VA baru berlaku mulai sekarang untuk VA yang terbit sesudah ini.'
            : 'Biaya VA baru dijadwalkan.');
    }

    /** Potongan aktual DOKU per transaksi — lihat App\Services\PembayaranOnline\PotonganGateway. */
    public function simpanPotonganVa(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'potongan' => ['required', 'numeric', 'min:0', 'max:100000'],
            'bank' => ['nullable', 'string', \Illuminate\Validation\Rule::in(array_keys(\App\Models\TransaksiGateway::LABEL_BANK))],
            'berlaku_mulai_potongan' => ['required', 'date', 'after_or_equal:today'],
            'catatan_potongan' => ['nullable', 'string', 'max:500'],
        ], ['berlaku_mulai_potongan.after_or_equal' => 'Tanggal mulai berlaku tidak boleh lampau.']);
        try {
            \App\Services\PembayaranOnline\PotonganGateway::simpan('doku', $d['bank'] ?? null, $d['potongan'], $d['berlaku_mulai_potongan'],
                $d['catatan_potongan'] ?? null, $request->user()->id_pengguna);
        } catch (\App\Exceptions\AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('company_settings.edit')->with('status', 'Potongan aktual DOKU disimpan; berlaku untuk pembayaran VA yang lunas sesudah tanggal mulainya.');
    }

    public function batalPotonganVa(Request $request, int $id): RedirectResponse
    {
        try {
            \App\Services\PembayaranOnline\PotonganGateway::batalkan($id, $request->user()->id_pengguna);
        } catch (\App\Exceptions\AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Potongan terjadwal dibatalkan.');
    }

    public function batalBiayaVa(Request $request, int $id): RedirectResponse
    {
        try {
            \App\Services\PembayaranOnline\TarifVa::batalkan($id, $request->user()->id_pengguna);
        } catch (\App\Exceptions\AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Tarif terjadwal dibatalkan.');
    }
}
