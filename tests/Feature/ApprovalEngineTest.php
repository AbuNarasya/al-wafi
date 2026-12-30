<?php

namespace Tests\Feature;

use App\Exceptions\AppException;
use App\Models\ApprovalFlow;
use App\Models\ApprovalInstance;
use App\Models\Bagian;
use App\Models\Level;
use App\Models\User;
use App\Services\Modules\ApprovalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MembuatLevelPengajuan;
use Tests\TestCase;

/** Mesin approval bertingkat: rantai, eskalasi overbudget, tolak & ajukan ulang, dispatch. */
class ApprovalEngineTest extends TestCase
{
    use MembuatLevelPengajuan;
    use RefreshDatabase;

    private ApprovalService $svc;

    private int $staff;
    private int $mudir;
    private int $keuangan;

    protected function setUp(): void
    {
        parent::setUp();
        ApprovalService::resetRegistry();
        $this->svc = new ApprovalService;

        Level::create(['kode_level' => 'L1', 'nama_level' => 'L1', 'max_transaksi' => null]);
        $this->buatLevelPengajuan(1, 'Ketua Yayasan');
        $this->buatLevelPengajuan(3, 'Mudir Bagian');
        $this->buatLevelPengajuan(4, 'Staff');
        Bagian::create(['kode_bagian' => 'B1', 'nama_bagian' => 'Bagian 1', 'level' => 3]);

        $this->staff = User::create(['username' => 'staff', 'nama' => 'Staff', 'password_hash' => 'x', 'kode_level' => 'L1', 'kode_bagian' => 'B1', 'peringkat_pengajuan' => 4])->id_pengguna;
        $this->mudir = User::create(['username' => 'mudir', 'nama' => 'Mudir', 'password_hash' => 'x', 'kode_level' => 'L1', 'kode_bagian' => 'B1', 'peringkat_pengajuan' => 3])->id_pengguna;
        $this->keuangan = User::create(['username' => 'keu', 'nama' => 'Keuangan', 'password_hash' => 'x', 'kode_level' => 'L1', 'tim_keuangan' => true])->id_pengguna;

        // Rantai: Mudir Bagian → [Ketua Yayasan bila overbudget] → Keuangan.
        $flow = ApprovalFlow::create(['kode_flow' => 'FTEST', 'nama_flow' => 'Test', 'jenis_dokumen' => 'TestDoc']);
        $flow->steps()->create(['urutan' => 1, 'nama_tahap' => 'Mudir Bagian', 'peringkat' => 3, 'scope' => 'bagian']);
        $flow->steps()->create(['urutan' => 2, 'nama_tahap' => 'Ketua Yayasan', 'peringkat' => 1, 'scope' => 'yayasan', 'syarat' => 'overbudget']);
        $flow->steps()->create(['urutan' => 3, 'nama_tahap' => 'Keuangan', 'fungsi' => 'keuangan', 'scope' => 'yayasan']);
    }

    private function submit(string $idDok, bool $overbudget = false): ApprovalInstance
    {
        return $this->svc->submit([
            'jenis_dokumen' => 'TestDoc', 'id_dokumen' => $idDok, 'id_pemohon' => $this->staff,
            'kode_bagian' => 'B1', 'nominal' => '1000000',
            'evaluasi' => ['overbudget' => $overbudget, 'belum_dianggarkan' => false],
        ]);
    }

    public function test_rantai_normal_lewati_tahap_overbudget(): void
    {
        $inst = $this->submit('D1');
        $this->assertSame(1, $inst->tahap_sekarang); // mulai di Mudir Bagian

        // Staff (peringkat 4) tak berwenang di tahap Mudir Bagian.
        try {
            $this->svc->approve($inst->id, $this->staff);
            $this->fail('harus 403');
        } catch (AppException $e) {
            $this->assertSame(403, $e->status);
        }

        // Mudir menyetujui → lompat tahap Ketua Yayasan (overbudget=false) ke Keuangan.
        $this->svc->approve($inst->id, $this->mudir);
        $this->assertSame(3, $inst->refresh()->tahap_sekarang);

        // Keuangan menyetujui → selesai (tanpa handler → tetap disetujui, posted false).
        $this->svc->approve($inst->id, $this->keuangan);
        $inst->refresh();
        $this->assertSame('disetujui', $inst->status);
        $this->assertFalse($inst->posted);
    }

    public function test_overbudget_menyertakan_tahap_ketua_yayasan(): void
    {
        $inst = $this->submit('D2', overbudget: true);
        $this->svc->approve($inst->id, $this->mudir);
        // overbudget → tahap Ketua Yayasan (urutan 2) TIDAK dilewati.
        $this->assertSame(2, $inst->refresh()->tahap_sekarang);
    }

    public function test_handler_dijalankan_dan_posted_true(): void
    {
        $dispatched = [];
        ApprovalService::daftarHandler('TestDoc', function ($idDok, $idUser) use (&$dispatched) {
            $dispatched[] = $idDok;
        });

        $inst = $this->submit('D3');
        $this->svc->approve($inst->id, $this->mudir);
        $inst = $this->svc->approve($inst->id, $this->keuangan);

        $this->assertSame(['D3'], $dispatched);
        $this->assertTrue($inst->posted);
    }

    public function test_tolak_lalu_ajukan_ulang(): void
    {
        $inst = $this->submit('D4');
        $this->svc->reject($inst->id, $this->mudir, 'kurang bukti');
        $this->assertSame('ditolak', $inst->refresh()->status);

        // Hanya pemohon (staff) yang boleh ajukan ulang.
        $out = $this->svc->ajukanUlang([
            'jenis_dokumen' => 'TestDoc', 'id_dokumen' => 'D4', 'id_pemohon' => $this->staff,
            'kode_bagian' => 'B1', 'nominal' => '1000000',
            'evaluasi' => ['overbudget' => false, 'belum_dianggarkan' => false],
        ]);
        $this->assertSame('berjalan', $out->status);
        $this->assertSame(1, $out->tahap_sekarang);
    }

    /** Bagian B2 tanpa Mudir Bagian; atasannya Mudir Direktorat di induk (keputusan user 30 Des 2026). */
    private function siapkanTanpaMudirBagian(): array
    {
        $this->buatLevelPengajuan(2, 'Mudir Direktorat');
        Bagian::create(['kode_bagian' => 'D1', 'nama_bagian' => 'Direktorat', 'level' => 2]);
        Bagian::create(['kode_bagian' => 'B2', 'nama_bagian' => 'Bagian 2', 'level' => 3, 'kode_induk' => 'D1']);
        $dir = User::create(['username' => 'dir', 'nama' => 'Direktur', 'password_hash' => 'x', 'kode_level' => 'L1', 'kode_bagian' => 'D1', 'peringkat_pengajuan' => 2])->id_pengguna;
        $flow = ApprovalFlow::create(['kode_flow' => 'FDUA', 'nama_flow' => 'Dua', 'jenis_dokumen' => 'DuaDoc']);
        $flow->steps()->create(['urutan' => 1, 'nama_tahap' => 'Mudir Bagian', 'peringkat' => 3, 'scope' => 'bagian']);
        $flow->steps()->create(['urutan' => 2, 'nama_tahap' => 'Mudir Umum', 'peringkat' => 2, 'scope' => 'induk']);

        return [$dir, fn (string $id) => ['jenis_dokumen' => 'DuaDoc', 'id_dokumen' => $id, 'id_pemohon' => $this->staff, 'kode_bagian' => 'B2',
            'nominal' => '1000', 'evaluasi' => ['overbudget' => false, 'belum_dianggarkan' => false]]];
    }

    public function test_bagian_tanpa_mudir_langsung_ke_mudir_direktorat_dan_tercatat(): void
    {
        [$dir, $isi] = $this->siapkanTanpaMudirBagian();
        $inst = $this->svc->submit($isi('E1'));
        $this->assertSame(2, $inst->tahap_sekarang);
        $log = $inst->logs()->where('aksi', 'lewati')->sole();
        $this->assertSame(['Sistem', 1, 'Dilewati, bagian ini belum memiliki Mudir Bagian.'], [$log->nama_pengguna, (int) $log->urutan, $log->catatan]);
        $t = $this->svc->timeline('DuaDoc', 'E1');
        $this->assertSame([true, false], array_column($t['tahap'], 'dilewati'));
        $this->assertSame(['Direktur'], $t['menunggu']['kandidat']);

        // Mudir Bagian dari bagian LAIN tetap tak berwenang.
        $this->assertFalse($this->svc->bolehMemutuskan('DuaDoc', 'E1', $this->mudir));
        $this->svc->approve($inst->id, $dir);
        $this->assertSame('disetujui', $inst->refresh()->status);
        $html = view('pengajuan._timeline', ['t' => $this->svc->timeline('DuaDoc', 'E1')])->render();
        $this->assertStringContainsString('dilewati', $html);
        $this->assertStringContainsString('Bagian ini belum memiliki Mudir Bagian', $html);
    }

    public function test_pejabat_dinonaktifkan_saat_menunggu_dan_kembali_wajib_bila_diangkat(): void
    {
        [$dir, $isi] = $this->siapkanTanpaMudirBagian();
        $m2 = User::create(['username' => 'm2', 'nama' => 'Mudir 2', 'password_hash' => 'x', 'kode_level' => 'L1', 'kode_bagian' => 'B2', 'peringkat_pengajuan' => 3]);
        $inst = $this->svc->submit($isi('E2'));
        $this->assertSame(1, $inst->tahap_sekarang, 'ada pejabatnya = tetap wajib');
        $this->assertFalse($this->svc->bolehMemutuskan('DuaDoc', 'E2', $dir));
        $this->assertCount(0, $this->svc->inbox($dir));

        $m2->update(['status' => 'nonaktif']);
        $this->assertTrue($this->svc->bolehMemutuskan('DuaDoc', 'E2', $dir));
        $this->assertCount(1, $this->svc->inbox($dir));
        $this->svc->reject($inst->id, $dir, 'kurang');
        $this->assertSame([2, 'ditolak'], [$inst->refresh()->tahap_sekarang, $inst->status]);
        $this->assertSame(1, $inst->logs()->where('aksi', 'lewati')->count());

        // Diangkat lagi → pengajuan ulang kembali lewat Mudir Bagian, dan jejak lewati lama tak ditampilkan.
        $m2->update(['status' => 'aktif']);
        $this->svc->ajukanUlang($isi('E2'));
        $this->assertSame(1, $inst->refresh()->tahap_sekarang);
        $this->assertSame([false, false], array_column($this->svc->timeline('DuaDoc', 'E2')['tahap'], 'dilewati'));
    }

    public function test_tanpa_seorang_pun_penyetuju_tetap_tertahan(): void
    {
        [, $isi] = $this->siapkanTanpaMudirBagian();
        ApprovalFlow::where('kode_flow', 'FDUA')->first()->steps()->where('urutan', 2)->delete();
        $inst = $this->svc->submit($isi('E3'));
        $this->assertSame([1, 'berjalan'], [$inst->tahap_sekarang, $inst->status], 'tak boleh lolos tanpa persetujuan');
        $this->assertSame([], $this->svc->timeline('DuaDoc', 'E3')['menunggu']['kandidat']);
    }
}
