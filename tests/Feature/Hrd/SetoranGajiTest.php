<?php

namespace Tests\Feature\Hrd;

use App\Models\BankAccount;
use App\Models\Bagian;
use App\Models\CoaDetail;
use App\Models\CoaGroup;
use App\Models\HakAksesModul;
use App\Models\Hrd\KomponenGaji;
use App\Models\Hrd\PaketGaji;
use App\Models\Hrd\SetoranGaji;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Karyawan;
use App\Models\Level;
use App\Models\User;
use App\Services\Hrd\BrankasHrd;
use App\Services\Hrd\GajiService;
use App\Services\Hrd\JurnalGaji;
use App\Services\Hrd\Penggajian;
use App\Services\Hrd\SetorGaji;
use App\Support\Akses;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** HRD Fase 7b — setoran PPh 21 & BPJS, tagihan BPJS asli (HRD), penyesuaian selisih (keuangan). */
class SetoranGajiTest extends TestCase
{
    use RefreshDatabase;

    private const SANDI = 'sandi-brankas-ani';

    private User $ani;

    private User $budi;

    private string $cookie;

    protected function setUp(): void
    {
        parent::setUp();
        config(['hrd.aktif' => true]);
        Level::create(['kode_level' => 'L1', 'nama_level' => 'Staf', 'max_transaksi' => null]);
        $this->ani = User::create(['username' => 'ani', 'nama' => 'Ani HRD', 'password_hash' => 'x', 'kode_level' => 'L1',
            'is_admin' => true, 'status' => 'aktif'])->fresh();
        $this->budi = User::create(['username' => 'budi', 'nama' => 'Budi Keuangan', 'password_hash' => 'x', 'kode_level' => 'L1',
            'is_admin' => false, 'status' => 'aktif'])->fresh();
        HakAksesModul::create(['id_pengguna' => $this->ani->id_pengguna, 'kode_modul' => 'hrd-gaji', 'lihat' => true,
            'buat' => false, 'ubah' => false, 'hapus' => false, 'menu' => true]);
        HakAksesModul::create(['id_pengguna' => $this->budi->id_pengguna, 'kode_modul' => 'hrd-persetujuan-gaji', 'lihat' => true,
            'buat' => false, 'ubah' => true, 'hapus' => false, 'menu' => true]);
        Akses::lupakan();
        $res = $this->actingAs($this->ani)->post('/hrd/brankas/siapkan', ['sandi' => self::SANDI, 'sandi_confirmation' => self::SANDI, 'paham' => '1']);
        $this->cookie = $res->getCookie(BrankasHrd::COOKIE)->getValue();

        CoaGroup::create(['kode_grup' => 'ZZ', 'nama_grup' => 'Uji Gaji']);
        foreach ([
            '5.ZZ.1' => 'Beban Gaji Pokok', '5.ZZ.2' => 'Beban Tunjangan', '5.ZZ.9' => 'Beban BPJS', '1.ZZ.5' => 'Bank Gaji',
            '2.ZZ.1' => 'Utang Gaji', '2.ZZ.2' => 'Utang PPh 21', '2.ZZ.3' => 'Utang BPJS', '2.ZZ.4' => 'Utang Koperasi',
        ] as $kode => $nama) {
            CoaDetail::create(['kode_coa' => $kode, 'nama_coa' => $nama, 'kode_grup' => 'ZZ', 'jenis_saldo' => $kode[0] === '2' ? 'kredit' : 'debet']);
        }
        BankAccount::create(['kode_coa' => '1.ZZ.5', 'nama_rekening' => 'Rekening Gaji', 'jenis_rekening' => 'bank', 'nama_bank' => 'BSI', 'status' => 'aktif']);

        Bagian::create(['kode_bagian' => 'ZZBAG', 'nama_bagian' => 'Bagian Uji', 'level' => 3]);
        foreach (['K001' => 'Ahmad Fauzi', 'K002' => 'Siti Aminah'] as $kode => $nama) {
            Karyawan::create(['kode' => $kode, 'nama' => $nama, 'status' => 'aktif', 'status_ptkp' => 'TK/0', 'kode_bagian' => 'ZZBAG', 'tanggal_masuk' => '2020-01-01']);
        }
        GajiService::tetapkan(Karyawan::find('K001'), '2026-01-01', ['GAPOK' => '9000000', 'TJAB' => '1000000'], null, $this->ani);
        GajiService::tetapkan(Karyawan::find('K002'), '2026-01-01', ['GAPOK' => '4000000'], null, $this->ani);
    }

    private function terbuka(): static
    {
        return $this->withCookie(BrankasHrd::COOKIE, $this->cookie)->actingAs($this->ani);
    }

    /** Permintaan pengguna lain mengunci brankas di proses test; buka lagi lewat satu permintaan ber-cookie. */
    private function buka(): void
    {
        $this->terbuka()->get('/hrd/penggajian')->assertOk();
    }

    private function paketDisetujui(): PaketGaji
    {
        $komponen = KomponenGaji::pluck('jenis', 'kode')->map(fn ($j, $k) => $j === 'potongan' ? '2.ZZ.4' : ($k === 'GAPOK' ? '5.ZZ.1' : '5.ZZ.2'))->all();
        $this->actingAs($this->budi)->post('/hrd/akun-penggajian', [
            'akun' => ['utang_gaji' => '2.ZZ.1', 'utang_pph21' => '2.ZZ.2', 'utang_bpjs' => '2.ZZ.3', 'beban_bpjs' => '5.ZZ.9'],
            'komponen' => $komponen,
        ])->assertSessionHas('status');
        $this->buka();
        $paket = JurnalGaji::ajukan(Penggajian::buatPaket('2026-01', $this->ani), $this->ani);
        $paket = JurnalGaji::setujui($paket, $this->budi);
        $this->buka();

        return $paket;
    }

    private function saldo(string $kode): int
    {
        return (int) round((float) JournalLine::where('kode_coa', $kode)->selectRaw('COALESCE(SUM(kredit),0) - COALESCE(SUM(debet),0) s')->value('s'));
    }

    private function setoran(string $jenis): SetoranGaji
    {
        return SetoranGaji::where('jenis', $jenis)->firstOrFail();
    }

    public function test_persetujuan_membuat_baris_setoran_lalu_setor_dan_batal_setor_pph21(): void
    {
        $paket = $this->paketDisetujui();
        $t = $paket->ringkasan_jurnal['total'];
        $this->assertSame(3, SetoranGaji::count());
        $pph = $this->setoran('pph21');
        $this->assertSame(['siap', $t['pph']], [$pph->status, $pph->utang]);
        $this->assertGreaterThan(0, $pph->utang);
        $kes = $this->setoran('bpjs_kesehatan');
        $tk = $this->setoran('bpjs_ketenagakerjaan');
        $this->assertSame(['tagihan', 'tagihan'], [$kes->status, $tk->status]);
        $this->assertSame($t['bpjs_pegawai'] + $t['bpjs_yayasan'], $kes->utang + $tk->utang);
        $this->assertSame($kes->utang + $tk->utang, $this->saldo('2.ZZ.3'));
        $this->assertSame('2026-02-15', $pph->jatuhTempo()->toDateString());
        $this->assertSame('2026-02-10', $kes->jatuhTempo()->toDateString());

        $this->actingAs($this->budi)->get('/hrd/setoran-gaji')->assertOk()
            ->assertSee('Setoran PPh 21')->assertSee('BPJS Kesehatan')->assertSee('belum diisi HRD');

        // Bukti wajib; BPJS belum bisa disetor sebelum tagihan diisi.
        $this->actingAs($this->budi)->post("/hrd/setoran-gaji/{$pph->id}/setor", ['kode_coa_bank' => '1.ZZ.5', 'tanggal' => '2026-02-10'])
            ->assertSessionHasErrors('bukti');
        $this->actingAs($this->budi)->post("/hrd/setoran-gaji/{$kes->id}/setor", ['kode_coa_bank' => '1.ZZ.5', 'tanggal' => '2026-02-10', 'bukti' => 'X'])
            ->assertSessionHas('error');

        $this->actingAs($this->budi)->post("/hrd/setoran-gaji/{$pph->id}/setor", ['kode_coa_bank' => '1.ZZ.5', 'tanggal' => '2026-02-10', 'bukti' => 'NTPN0123456789AB'])
            ->assertSessionHas('status');
        $pph->refresh();
        $this->assertSame(['disetor', 'NTPN0123456789AB'], [$pph->status, $pph->bukti]);
        $this->assertSame('SG-2026-01-PPH', $pph->jurnal->referensi);
        $this->assertSame(0, $this->saldo('2.ZZ.2'));
        $this->assertSame($pph->utang, $this->saldo('1.ZZ.5'));   // bank berkurang (kredit) sebesar setoran
        $this->assertSame(0, SetorGaji::saldoUtang()['utang_pph21']['saldo']);

        // Paket tak bisa dibatalkan selama setorannya tercatat.
        $this->actingAs($this->budi)->post("/hrd/persetujuan-gaji/{$paket->id}/batalkan", ['catatan' => 'salah'])->assertSessionHas('error');
        $this->assertSame('disetujui', $paket->fresh()->status);

        $this->actingAs($this->budi)->post("/hrd/setoran-gaji/{$pph->id}/batal-setor", ['catatan' => 'salah NTPN'])->assertSessionHas('status');
        $pph->refresh();
        $this->assertSame(['siap', null, null], [$pph->status, $pph->bukti, $pph->journal_entry_id]);
        $this->assertSame($pph->utang, $this->saldo('2.ZZ.2'));

        // Setelah setoran batal, paket bisa dibatalkan dan baris setorannya ikut hilang.
        $this->actingAs($this->budi)->post("/hrd/persetujuan-gaji/{$paket->id}/batalkan", ['catatan' => 'proses ulang'])->assertSessionHas('status');
        $this->assertSame(0, SetoranGaji::count());
    }

    public function test_tagihan_cocok_langsung_siap_dan_selisih_lebih_butuh_persetujuan_orang_lain(): void
    {
        $this->paketDisetujui();
        $kes = $this->setoran('bpjs_kesehatan');
        $tk = $this->setoran('bpjs_ketenagakerjaan');

        $this->terbuka()->get('/hrd/tagihan-bpjs')->assertOk()->assertSee('BPJS Ketenagakerjaan');
        $this->terbuka()->post("/hrd/tagihan-bpjs/{$kes->id}", ['tagihan' => $kes->utang])->assertSessionHas('status');
        $this->assertSame('siap', $kes->fresh()->status);
        $this->terbuka()->post("/hrd/tagihan-bpjs/{$tk->id}", ['tagihan' => $tk->utang + 1000, 'catatan' => 'iuran JKK beda kelas risiko'])->assertSessionHas('status');
        $tk->refresh();
        $this->assertSame(['penyesuaian', 1000], [$tk->status, $tk->selisih()]);

        // Pengisi tagihan tak boleh menyetujui selisihnya sendiri (ani juga admin).
        $this->terbuka()->post("/hrd/setoran-gaji/{$tk->id}/penyesuaian/setujui", ['tanggal' => '2026-01-31'])->assertSessionHas('error');
        $this->assertSame('penyesuaian', $tk->fresh()->status);

        $this->actingAs($this->budi)->get('/hrd/setoran-gaji')->assertOk()->assertSee('Setujui selisih')->assertSee('Bagian Uji');
        $this->actingAs($this->budi)->post("/hrd/setoran-gaji/{$tk->id}/penyesuaian/setujui", ['tanggal' => '2026-01-31'])->assertSessionHas('status');
        $tk->refresh();
        $this->assertSame('siap', $tk->status);
        $j = JournalEntry::with('lines')->findOrFail($tk->penyesuaian_journal_id);
        $this->assertSame('PB-2026-01-TK', $j->referensi);
        $beban = $j->lines->firstWhere('kode_coa', '5.ZZ.9');
        $this->assertSame([1000.0, 'ZZBAG'], [(float) $beban->debet, $beban->kode_bagian]);
        $this->assertSame(1000.0, (float) $j->lines->firstWhere('kode_coa', '2.ZZ.3')->kredit);

        // Sesudah dijurnal, HRD tak bisa mengubah tagihannya.
        $this->buka();
        $this->terbuka()->post("/hrd/tagihan-bpjs/{$tk->id}", ['tagihan' => $tk->utang])->assertSessionHas('error');

        foreach ([$kes, $tk] as $s) {
            $this->actingAs($this->budi)->post("/hrd/setoran-gaji/{$s->id}/setor", ['kode_coa_bank' => '1.ZZ.5', 'tanggal' => '2026-02-10', 'bukti' => 'BPJS-'.$s->id])
                ->assertSessionHas('status');
        }
        $this->assertSame($tk->utang + 1000, (int) $tk->fresh()->jurnal->lines->firstWhere('kode_coa', '2.ZZ.3')->debet);
        $this->assertSame(0, $this->saldo('2.ZZ.3'));
    }

    public function test_selisih_kurang_ditolak_lalu_disetujui_lalu_dibatalkan(): void
    {
        $this->paketDisetujui();
        $kes = $this->setoran('bpjs_kesehatan');
        $this->terbuka()->post("/hrd/tagihan-bpjs/{$kes->id}", ['tagihan' => $kes->utang - 500]);
        $this->assertSame('penyesuaian', $kes->fresh()->status);

        $this->actingAs($this->budi)->post("/hrd/setoran-gaji/{$kes->id}/penyesuaian/tolak", ['catatan' => 'cek ulang tagihan'])->assertSessionHas('status');
        $this->assertSame('tagihan', $kes->fresh()->status);
        $this->buka();
        $this->terbuka()->get('/hrd/tagihan-bpjs')->assertOk()->assertSee('cek ulang tagihan');
        $this->terbuka()->post("/hrd/tagihan-bpjs/{$kes->id}", ['tagihan' => $kes->utang - 500]);

        $this->actingAs($this->budi)->post("/hrd/setoran-gaji/{$kes->id}/penyesuaian/setujui", ['tanggal' => '2026-01-31'])->assertSessionHas('status');
        $kes->refresh();
        $j = JournalEntry::with('lines')->findOrFail($kes->penyesuaian_journal_id);
        $this->assertSame(500.0, (float) $j->lines->firstWhere('kode_coa', '2.ZZ.3')->debet);
        $this->assertSame(500.0, (float) $j->lines->firstWhere('kode_coa', '5.ZZ.9')->kredit);
        $this->assertSame($kes->utang - 500, $kes->nominalSetor());
        $saldoSesudah = $this->saldo('2.ZZ.3');

        $this->actingAs($this->budi)->post("/hrd/setoran-gaji/{$kes->id}/penyesuaian/batal", ['catatan' => 'tagihan direvisi BPJS'])->assertSessionHas('status');
        $kes->refresh();
        $this->assertSame(['tagihan', null], [$kes->status, $kes->penyesuaian_journal_id]);
        $this->assertSame($saldoSesudah + 500, $this->saldo('2.ZZ.3'));

        // Halaman tagihan hanya untuk pemegang brankas (di akhir: mengosongkan sesi brankas ani).
        $this->actingAs($this->budi)->get('/hrd/tagihan-bpjs')->assertRedirect();
    }

    public function test_paket_lama_tanpa_rincian_badan_dilengkapi_saat_hrd_membuka(): void
    {
        $paket = $this->paketDisetujui();
        $r = $paket->ringkasan_jurnal;
        $badan = $r['bpjs_badan'];
        unset($r['bpjs_badan']);
        $paket->ringkasan_jurnal = $r;
        $paket->save();
        SetoranGaji::query()->delete();

        // Keuangan (tanpa brankas): hanya PPh 21 yang bisa dibuat.
        $this->actingAs($this->budi)->get('/hrd/setoran-gaji')->assertOk();
        $this->assertSame(['pph21'], SetoranGaji::pluck('jenis')->all());

        $this->buka();
        $this->terbuka()->get('/hrd/tagihan-bpjs')->assertOk();
        $this->assertSame(3, SetoranGaji::count());
        $this->assertSame($badan, $paket->fresh()->ringkasan_jurnal['bpjs_badan']);
    }
}
