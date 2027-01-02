<?php

namespace Tests\Feature;

use App\Exceptions\AppException;
use App\Models\CoaDetail;
use App\Models\CoaGroup;
use App\Models\CompanySettings;
use App\Models\DompetSantri;
use App\Models\Jenjang;
use App\Models\Level;
use App\Models\PinSantri;
use App\Models\Santri;
use App\Models\Wali;
use App\Services\Modules\KartuSantriService;
use App\Services\Modules\LayananDompetToko;
use App\Services\Ppsb\DompetPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ATURAN PIN RELAX (sisi dompet — ERP Al Wafi): setiap transaksi dengan `asal=relax` WAJIB memakai PIN
 * belanja, berapa pun nominalnya dan berapa pun sisa batas hariannya. Tanpa PIN atau tanpa PIN terpasang
 * di wali → transaksi ditolak, saldo tidak tersentuh.
 */
class RelaxPinTest extends TestCase
{
    use RefreshDatabase;

    private Santri $santri;

    protected function setUp(): void
    {
        parent::setUp();
        config(['instans.kode' => 'alwafi']);
        CoaGroup::create(['kode_grup' => 'ZZRX', 'nama_grup' => 'Relax']);
        CoaDetail::create(['kode_coa' => DompetPolicy::COA_TITIPAN['santri'], 'nama_coa' => 'Titipan Uang Saku', 'kode_grup' => 'ZZRX', 'jenis_saldo' => 'kredit']);
        CompanySettings::updateOrCreate(['id' => 1], ['nama_perusahaan' => 'Yayasan', 'jenis_perusahaan' => 'Yayasan', 'mata_uang' => 'IDR',
            'periode_awal_pembukuan' => '2026-01-01', 'bulan_awal_anggaran' => 1]);
        Level::create(['kode_level' => 'L1', 'nama_level' => 'Staf', 'max_transaksi' => null]);
        Jenjang::create(['kode' => 'SMP', 'nama' => 'SMP', 'jumlah_tingkat' => 3]);
        $wali = Wali::create(['kontak_utama' => 'ibu', 'nama_ibu' => 'Ibu', 'telepon_ibu' => '0811', 'nama' => 'Ibu', 'telepon' => '0811', 'status' => 'aktif']);
        $this->santri = Santri::create(['no_pendaftaran' => 'ZZRX-1', 'nis' => '1001', 'nama' => 'AHMAD', 'jenis_kelamin' => 'L',
            'kode_jenjang' => 'SMP', 'jalur' => 'reguler', 'status' => 'aktif', 'id_wali' => $wali->id]);
        DompetSantri::create(['id_santri' => $this->santri->id, 'saldo' => 150000, 'batas_harian' => 100000]);
        $k = new KartuSantriService;
        $k->pasang($this->santri->id, '0012345678', null);
        $k->pasangPin($this->santri, '482917', '482917', $wali->id, 'ibu');
    }

    private function saldo(): string
    {
        return DompetSantri::where('id_santri', $this->santri->id)->value('saldo');
    }

    public function test_relax_wajib_pin_di_setiap_transaksi_berapa_pun_nominalnya(): void
    {
        $layanan = app(LayananDompetToko::class);

        // Nominal Rp1 pun wajib PIN untuk Relax; di mart biasa (di bawah batas) tidak.
        $this->assertTrue($layanan->cekKartu('0012345678', '1', 'relax')['perlu_pin']);
        $this->assertFalse($layanan->cekKartu('0012345678', '1', 'mart')['perlu_pin']);

        // Tanpa PIN → 409, saldo utuh, tidak dihitung sebagai percobaan PIN gagal.
        try {
            $layanan->potong(['nomor' => 'RX-PIN-1', 'uid' => '0012345678', 'nominal' => '1', 'asal' => 'relax', 'nama_toko' => 'Relax']);
            $this->fail('Seharusnya ditolak');
        } catch (AppException $e) {
            $this->assertSame(409, $e->status);
            $this->assertStringContainsString('wajib memakai PIN', $e->getMessage());
        }
        $this->assertSame('150000.00', $this->saldo());
        $this->assertSame(0, (int) PinSantri::where('id_santri', $this->santri->id)->value('gagal'));

        // PIN salah → 422, saldo utuh.
        try {
            $layanan->potong(['nomor' => 'RX-PIN-2', 'uid' => '0012345678', 'nominal' => '1', 'pin' => '000000', 'asal' => 'relax', 'nama_toko' => 'Relax']);
            $this->fail('Seharusnya ditolak');
        } catch (AppException $e) {
            $this->assertSame(422, $e->status);
        }
        $this->assertSame('150000.00', $this->saldo());

        // PIN benar → berhasil, saldo terpotong.
        $h = $layanan->potong(['nomor' => 'RX-PIN-3', 'uid' => '0012345678', 'nominal' => '1', 'pin' => '482917', 'asal' => 'relax', 'nama_toko' => 'Relax']);
        $this->assertSame('AHMAD', $h['nama']);
        $this->assertSame('149999.00', $this->saldo());
    }

    public function test_relax_tanpa_pin_terpasang_selalu_ditolak(): void
    {
        PinSantri::where('id_santri', $this->santri->id)->delete();
        $layanan = app(LayananDompetToko::class);

        $this->assertFalse((bool) $layanan->cekKartu('0012345678', '25000', 'relax')['punya_pin']);
        try {
            $layanan->potong(['nomor' => 'RX-PIN-4', 'uid' => '0012345678', 'nominal' => '25000', 'pin' => '482917', 'asal' => 'relax', 'nama_toko' => 'Relax']);
            $this->fail('Seharusnya ditolak');
        } catch (AppException $e) {
            $this->assertSame(428, $e->status);
            $this->assertStringContainsString('Relax wajib PIN', $e->getMessage());
        }
        $this->assertSame('150000.00', $this->saldo());
    }
}
