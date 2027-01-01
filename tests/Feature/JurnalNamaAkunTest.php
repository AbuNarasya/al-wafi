<?php

namespace Tests\Feature;

use App\Models\BusinessUnit;
use App\Models\CoaDetail;
use App\Models\CoaGroup;
use App\Models\JournalLine;
use App\Models\Level;
use App\Models\User;
use App\Services\Ledger\PostingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Daftar & rincian Jurnal Umum menyebut NAMA akun, bukan kodenya saja —
 * termasuk jurnal otomatis (DOKU, dompet) yang diposting tanpa salinan nama.
 */
class JurnalNamaAkunTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        CoaGroup::create(['kode_grup' => 'ZZNA', 'nama_grup' => 'Grup Uji']);
        CoaDetail::create(['kode_coa' => '1.1.01.ZZNA', 'nama_coa' => 'Rekening DOKU Uji', 'kode_grup' => 'ZZNA', 'jenis_saldo' => 'debet']);
        CoaDetail::create(['kode_coa' => '2.1.01.ZZNA', 'nama_coa' => 'Titipan Biaya Admin VA Uji', 'kode_grup' => 'ZZNA', 'jenis_saldo' => 'kredit']);
        BusinessUnit::create(['kode_unit' => 'ZZNAU', 'nama_unit' => 'Unit Uji']);
        Level::create(['kode_level' => 'L1', 'nama_level' => 'Admin', 'max_transaksi' => null]);
        $this->admin = User::create(['username' => 'adm', 'nama' => 'Admin', 'password_hash' => 'x',
            'kode_level' => 'L1', 'is_admin' => true, 'tim_keuangan' => true, 'status' => 'aktif']);
    }

    private function posting(): int
    {
        return PostingService::postJournal([
            'referensi' => 'UJI/NAMA', 'tanggal' => '2026-12-16', 'kode_unit' => 'ZZNAU',
            'sumber_modul' => 'MutasiDompet', 'id_pengguna' => $this->admin->id_pengguna,
            'lines' => [
                ['kode_coa' => '2.1.01.ZZNA', 'debet' => '5000', 'kredit' => '0'],
                ['kode_coa' => '1.1.01.ZZNA', 'debet' => '0', 'kredit' => '5000'],
            ],
        ])->id;
    }

    public function test_posting_tanpa_nama_menyalin_nama_dari_daftar_akun(): void
    {
        $this->posting();

        $this->assertSame('Rekening DOKU Uji', JournalLine::where('kode_coa', '1.1.01.ZZNA')->value('nama_coa'));
    }

    public function test_daftar_dan_rincian_jurnal_menampilkan_nama_akun_baris_lama(): void
    {
        $id = $this->posting();
        // Baris lama yang tersimpan tanpa nama tetap tampil dengan namanya.
        JournalLine::query()->update(['nama_coa' => null]);

        $this->actingAs($this->admin)->get(route('journal.index'))->assertOk()
            ->assertSee('2.1.01.ZZNA — Titipan Biaya Admin VA Uji')
            ->assertSee('1.1.01.ZZNA — Rekening DOKU Uji');

        $this->actingAs($this->admin)->get(route('journal.index', ['q' => 'Biaya Admin VA']))->assertOk()
            ->assertSee('UJI/NAMA');

        $this->actingAs($this->admin)->get(route('journal.show', $id))->assertOk()
            ->assertSee('1.1.01.ZZNA — Rekening DOKU Uji');
    }

    public function test_jam_pencatatan_tampil_sampai_detik_di_daftar_dan_rincian(): void
    {
        $id = $this->posting();

        DB::table('journal_entries')->where('id', $id)->update(['created_at' => '2026-12-16 15:55:47']);
        foreach ([route('journal.index'), route('journal.show', $id)] as $alamat) {
            $this->actingAs($this->admin)->get($alamat)->assertOk()->assertSee('15:55:47')->assertDontSee('dicatat 16 Dec');
        }

        // Dicatat di hari lain: tanggal catatnya ikut disebut.
        DB::table('journal_entries')->where('id', $id)->update(['created_at' => '2026-12-20 08:01:09']);
        foreach ([route('journal.index'), route('journal.show', $id)] as $alamat) {
            $this->actingAs($this->admin)->get($alamat)->assertOk()->assertSee('dicatat 20 Dec 2026 08:01:09');
        }
    }
}
