<?php

namespace Tests\Feature\Hrd;

use App\Exceptions\AppException;
use App\Models\Bagian;
use App\Models\CoaDetail;
use App\Models\CoaGroup;
use App\Models\HakAksesModul;
use App\Models\Hrd\AkunPenggajian;
use App\Models\Hrd\KomponenGaji;
use App\Models\Hrd\PaketGaji;
use App\Models\Hrd\SlipGaji;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Karyawan;
use App\Models\Level;
use App\Models\PembayaranPinjamanKaryawan;
use App\Models\PinjamanKaryawan;
use App\Models\User;
use App\Services\Hrd\BrankasHrd;
use App\Services\Hrd\GajiService;
use App\Services\Hrd\JurnalGaji;
use App\Services\Hrd\Penggajian;
use App\Services\Modules\PinjamanKaryawanService;
use App\Support\Akses;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** HRD Fase 6b — pemetaan akun, ajukan, setujui (jurnal + cicilan), tolak, batalkan (jurnal balik). */
class JurnalGajiTest extends TestCase
{
    use RefreshDatabase;

    private const SANDI = 'sandi-brankas-ani';

    private User $ani;

    private User $budi;

    private string $cookie;

    private PinjamanKaryawan $pinjaman;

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
            '5.ZZ.1' => 'Beban Gaji Pokok', '5.ZZ.2' => 'Beban Tunjangan', '5.ZZ.9' => 'Beban BPJS', '1.ZZ.1' => 'Piutang Karyawan',
            '2.ZZ.1' => 'Utang Gaji', '2.ZZ.2' => 'Utang PPh 21', '2.ZZ.3' => 'Utang BPJS', '2.ZZ.4' => 'Utang Koperasi',
        ] as $kode => $nama) {
            CoaDetail::create(['kode_coa' => $kode, 'nama_coa' => $nama, 'kode_grup' => 'ZZ', 'jenis_saldo' => $kode[0] === '2' ? 'kredit' : 'debet']);
        }

        Bagian::create(['kode_bagian' => 'ZZBAG', 'nama_bagian' => 'Bagian Uji', 'level' => 3]);
        Karyawan::create(['kode' => 'K001', 'nama' => 'Ahmad Fauzi', 'status' => 'aktif', 'status_ptkp' => 'TK/0', 'kode_bagian' => 'ZZBAG', 'tanggal_masuk' => '2020-01-01']);
        GajiService::tetapkan(Karyawan::find('K001'), '2026-01-01', ['GAPOK' => '10000000', 'TJAB' => '5000000', 'POTKOP' => '100000'], null, $this->ani);
        $this->pinjaman = app(PinjamanKaryawanService::class)->create(['kode_karyawan' => 'K001', 'tanggal' => '2025-12-15', 'pokok' => '3000000',
            'kode_coa_piutang' => '1.ZZ.1', 'termin' => [['nominal' => '1000000', 'jatuh_tempo' => '2026-01-25'], ['nominal' => '2000000', 'jatuh_tempo' => '2026-02-25']]],
            $this->ani->id_pengguna);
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

    private function petakan(): void
    {
        $komponen = KomponenGaji::pluck('jenis', 'kode')->map(fn ($j, $k) => $j === 'potongan' ? '2.ZZ.4' : ($k === 'GAPOK' ? '5.ZZ.1' : '5.ZZ.2'))->all();
        $this->actingAs($this->budi)->post('/hrd/akun-penggajian', [
            'akun' => ['utang_gaji' => '2.ZZ.1', 'utang_pph21' => '2.ZZ.2', 'utang_bpjs' => '2.ZZ.3', 'beban_bpjs' => '5.ZZ.9'],
            'komponen' => $komponen,
        ])->assertSessionHas('status');
        $this->buka();
    }

    /** @return array<string,array{d:float,k:float}> */
    private function mutasi(int $entryId): array
    {
        $h = [];
        foreach (JournalLine::where('entry_id', $entryId)->get() as $l) {
            $h[$l->kode_coa] ??= ['d' => 0.0, 'k' => 0.0];
            $h[$l->kode_coa]['d'] += (float) $l->debet;
            $h[$l->kode_coa]['k'] += (float) $l->kredit;
        }

        return $h;
    }

    public function test_pengalihan_antarbagian_menjaga_jurnal_seimbang_tanpa_nama_orang(): void
    {
        Bagian::create(['kode_bagian' => 'ZZLAIN', 'nama_bagian' => 'Bagian Lain', 'level' => 3]);
        Karyawan::create(['kode' => 'K002', 'nama' => 'Budi Pengganti', 'status' => 'aktif', 'status_ptkp' => 'TK/0', 'kode_bagian' => 'ZZLAIN', 'tanggal_masuk' => '2020-01-01']);
        GajiService::tetapkan(Karyawan::find('K002'), '2026-01-01', ['GAPOK' => '8000000'], null, $this->ani);
        $paket = Penggajian::buatPaket('2026-01', $this->ani);
        $beban = fn () => collect(JurnalGaji::susun($paket->fresh(), $paket->slip()->get())['baris'])->where('kode_coa', '5.ZZ.2')
            ->mapWithKeys(fn ($l) => [$l['kode_bagian'] => $l['debet'] - $l['kredit']])->all();
        $this->petakan();
        $this->assertSame(['ZZBAG' => 5000000], $beban());

        \App\Services\Hrd\PengalihanGaji::simpan(['tanggal' => '2026-01-10', 'kode_komponen' => 'TJAB', 'dari' => 'K001', 'kepada' => 'K002',
            'jumlah' => null, 'nominal' => '600000', 'alasan' => 'Uji'], $this->ani);
        $this->assertEquals(['ZZBAG' => 4400000, 'ZZLAIN' => 600000], $beban());
        $json = json_encode(JurnalGaji::ajukan($paket->fresh(), $this->ani)->ringkasan_jurnal);
        $this->assertStringNotContainsString('Budi', $json);
        $this->assertStringNotContainsString('Ahmad', $json);
    }

    public function test_ajukan_butuh_akun_lengkap_lalu_ringkasan_terbuka_seimbang(): void
    {
        $paket = Penggajian::buatPaket('2026-01', $this->ani);
        $this->terbuka()->post("/hrd/penggajian/{$paket->id}/ajukan")->assertSessionHas('error');
        $this->assertSame('draf', $paket->fresh()->status);

        $this->petakan();
        $this->terbuka()->post("/hrd/penggajian/{$paket->id}/ajukan")->assertSessionHas('status');
        $paket->refresh();
        $this->assertSame('diajukan', $paket->status);
        $r = $paket->ringkasan_jurnal;
        $this->assertSame(array_sum(array_column($r['baris'], 'debet')), array_sum(array_column($r['baris'], 'kredit')));
        $this->assertStringNotContainsString('Ahmad', json_encode($r));
        foreach ($r['baris'] as $l) {
            if ($l['kode_coa'][0] === '5') {
                $this->assertSame('ZZBAG', $l['kode_bagian']);
            }
        }
        $this->assertSame([['id' => $this->pinjaman->id, 'nomor' => $this->pinjaman->nomor, 'nominal' => 1000000]], $r['cicilan']);

        // Slip terkunci selama diajukan.
        $s = SlipGaji::firstOrFail();
        $this->terbuka()->put("/hrd/penggajian/{$paket->id}/slip/{$s->id}", ['gaji' => ['tambahan' => ['LEMBUR' => '1']]])->assertSessionHas('error');
    }

    public function test_setujui_memposting_jurnal_dan_mencatat_cicilan(): void
    {
        $this->petakan();
        $paket = JurnalGaji::ajukan(Penggajian::buatPaket('2026-01', $this->ani), $this->ani);
        $r = SlipGaji::firstOrFail()->dataRincian();

        try {
            JurnalGaji::setujui($paket, $this->ani);
            $this->fail('Pengaju tak boleh menyetujui sendiri.');
        } catch (AppException $e) {
            $this->assertSame(403, $e->status);
        }

        $this->actingAs($this->budi)->get("/hrd/persetujuan-gaji/{$paket->id}")->assertOk()->assertSee('Pratinjau jurnal')->assertDontSee('Ahmad');
        $this->actingAs($this->budi)->post("/hrd/persetujuan-gaji/{$paket->id}/setujui")->assertSessionHas('status');
        $paket->refresh();
        $this->assertSame('disetujui', $paket->status);

        $entry = JournalEntry::findOrFail($paket->journal_entry_id);
        $this->assertSame(['Penggajian', '2026-01-31', 'GJ-2026-01'], [$entry->sumber_modul, \Illuminate\Support\Carbon::parse($entry->tanggal)->toDateString(), $entry->referensi]);
        $m = $this->mutasi($entry->id);
        $this->assertEquals(10000000, $m['5.ZZ.1']['d']);
        $this->assertEquals(5000000, $m['5.ZZ.2']['d']);
        $this->assertEquals($r['bpjs']['beban_yayasan'], $m['5.ZZ.9']['d']);
        $this->assertEquals($r['bpjs']['beban_yayasan'] + $r['bpjs']['potongan_gaji'], $m['2.ZZ.3']['k']);
        $this->assertEquals($r['pph']['pph'], $m['2.ZZ.2']['k']);
        $this->assertEquals(100000, $m['2.ZZ.4']['k']);
        $this->assertEquals(1000000, $m['1.ZZ.1']['k']);
        $this->assertEquals($r['bersih'], $m['2.ZZ.1']['k']);

        $this->pinjaman->refresh();
        $this->assertEquals(1000000, (float) $this->pinjaman->terbayar);
        $bayar = PembayaranPinjamanKaryawan::firstOrFail();
        $this->assertSame([$entry->id, $paket->id, 'potong_gaji'], [$bayar->journal_entry_id, $bayar->id_paket_gaji, $bayar->cara]);
        $this->assertSame(1, JournalEntry::count());   // tanpa jurnal cicilan terpisah
    }

    public function test_tolak_kembali_draf_dan_batalkan_membalik_jurnal(): void
    {
        $this->petakan();
        $paket = JurnalGaji::ajukan(Penggajian::buatPaket('2026-01', $this->ani), $this->ani);

        $this->actingAs($this->budi)->post("/hrd/persetujuan-gaji/{$paket->id}/tolak", ['catatan' => ''])->assertSessionHasErrors('catatan');
        $this->actingAs($this->budi)->post("/hrd/persetujuan-gaji/{$paket->id}/tolak", ['catatan' => 'Lembur Januari belum masuk'])->assertSessionHas('status');
        $paket->refresh();
        $this->assertSame(['draf', null, 'Lembur Januari belum masuk'], [$paket->status, $paket->ringkasan_jurnal, $paket->catatan_keuangan]);

        $this->buka();
        $paket = JurnalGaji::ajukan($paket, $this->ani);
        $paket = JurnalGaji::setujui($paket, $this->budi);
        $idJurnal = $paket->journal_entry_id;

        $this->actingAs($this->budi)->post("/hrd/persetujuan-gaji/{$paket->id}/batalkan", ['catatan' => 'Salah PTKP'])->assertSessionHas('status');
        $paket->refresh();
        $this->assertSame(['draf', null], [$paket->status, $paket->journal_entry_id]);
        $this->assertSame('void', JournalEntry::find($idJurnal)->status);
        $this->assertSame(1, JournalEntry::where('reversal_of', $idJurnal)->count());
        $this->assertEquals(0, (float) $this->pinjaman->fresh()->terbayar);
        $this->assertSame(0, PembayaranPinjamanKaryawan::count());
        $this->assertSame(['diajukan', 'ditolak', 'diajukan', 'disetujui', 'dibatalkan'], array_column($paket->riwayat, 'aksi'));
    }

    public function test_keuangan_tanpa_brankas_dan_tanpa_hak_ditolak(): void
    {
        $this->petakan();
        $this->assertSame([], JurnalGaji::kekuranganAkun());
        $this->actingAs($this->budi)->get('/hrd/penggajian')->assertRedirect();         // data gaji tetap di balik brankas
        $this->actingAs($this->budi)->get('/hrd/persetujuan-gaji')->assertOk();
        $this->actingAs($this->budi)->get('/hrd/akun-penggajian')->assertOk()->assertSee('Utang PPh 21');

        $tamu = User::create(['username' => 'tamu', 'nama' => 'Tamu', 'password_hash' => 'x', 'kode_level' => 'L1', 'is_admin' => false, 'status' => 'aktif'])->fresh();
        $this->actingAs($tamu)->get('/hrd/persetujuan-gaji')->assertForbidden();
        $this->assertSame([$this->budi->id_pengguna], JurnalGaji::penyetuju()->reject(fn ($id) => $id === $this->ani->id_pengguna)->values()->all());

        // Akun beban salah golongan ditolak sebagai "belum lengkap".
        AkunPenggajian::whereKey('beban_bpjs')->update(['kode_coa' => '2.ZZ.3']);
        $this->assertNotEmpty(JurnalGaji::kekuranganAkun());
    }
}
