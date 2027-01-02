<?php

namespace Database\Seeders;

use App\Models\CoaDetail;
use App\Models\CompanySettings;
use App\Models\DompetSantri;
use App\Models\KartuSantri;
use App\Models\Level;
use App\Models\Mitra;
use App\Models\PenjualanMitra;
use App\Models\PinSantri;
use App\Models\RelaxKursi;
use App\Models\RelaxLayanan;
use App\Models\RelaxSesi;
use App\Models\Santri;
use App\Models\User;
use App\Models\Wali;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * DATA CONTOH DEMO RELAX (lokal) — akun mitra, admin, santri + saldo dompet, dan saldo mitra.
 * Jalankan SESUDAH `php artisan migrate:fresh --seed` (INSTANS=wafimart):
 *
 *   php artisan db:seed --class=DemoRelaxSeeder
 *
 * Akun demo:
 *   admin / admin123  (staf Wafi Mart, is_admin — layar Mitra Kantin)
 *   mitra / mitra123  (akun mitra Relax penyedia jasa — FE relax/)
 * Santri: Ahmad Fauzan (kartu 0012345678, saldo Rp150.000) & Siti Aminah (kartu 0098765432, saldo Rp75.000);
 * PIN belanja keduanya 482917; batas harian Rp100.000.
 * Mitra punya 2 sesi kemarin (Rp70.000) yang langsung bisa ditarik lewat tab Saldo FE Relax.
 * Idempotent: aman dijalankan berulang (saldo contoh direset ke angka di atas).
 */
class DemoRelaxSeeder extends Seeder
{
    public function run(): void
    {
        if (! Level::query()->exists()) {
            $this->call(DatabaseSeeder::class);
        }
        $level = Level::orderByDesc('kode_level')->value('kode_level');

        // Staf admin (login layar utama :8000)
        User::updateOrCreate(['username' => 'admin'], [
            'nama' => 'Administrator', 'jabatan' => 'Direktur', 'password_hash' => Hash::make('admin123'),
            'kode_level' => $level, 'is_admin' => true, 'tim_keuangan' => false, 'status' => 'aktif',
        ]);

        // Akun COA "Hutang ke Mitra Kantin" — dibuat migrasi hanya bila COA sudah ada saat migrasi;
        // di DB yang di-seed sesudah migrasi, akun ini & pengaturannya dipastikan di sini.
        $akunHutang = CoaDetail::where('nama_coa', 'Hutang ke Mitra Kantin')->value('kode_coa');
        if (! $akunHutang) {
            $n = 13;
            while (CoaDetail::where('kode_coa', sprintf('2.1.01.%03d', $n))->exists()) {
                $n++;
            }
            $akunHutang = sprintf('2.1.01.%03d', $n);
            CoaDetail::updateOrCreate(['kode_coa' => $akunHutang], [
                'nama_coa' => 'Hutang ke Mitra Kantin', 'kode_grup' => '2.1.01', 'jenis_saldo' => 'kredit',
            ]);
        }
        CompanySettings::updateOrCreate(['id' => 1], ['id' => 1, 'kode_coa_hutang_mitra' => $akunHutang]);

        // Mitra penyedia jasa Relax + akunnya (login FE relax/)
        $mitra = Mitra::updateOrCreate(['kode' => 'RX01'], [
            'nama' => 'Relax Pijat Sehat', 'pemilik' => 'Ibu Nur', 'telepon' => '081200000099',
            'bank_nama' => 'BSI', 'bank_rekening' => '7123456789', 'bank_atas_nama' => 'Nur Aisyah',
            'status' => 'aktif', 'penyedia_jasa' => true,
        ]);
        $akunMitra = User::updateOrCreate(['username' => 'mitra'], [
            'nama' => 'Relax Pijat Sehat', 'jabatan' => 'Mitra Relax', 'password_hash' => Hash::make('mitra123'),
            'kode_level' => $level, 'is_admin' => false, 'tim_keuangan' => false, 'status' => 'aktif', 'id_mitra' => $mitra->id,
        ]);

        // Paket layanan & kursi
        foreach ([['Pijat 30 menit', 30, '25000.00'], ['Pijat 60 menit', 60, '45000.00'], ['Pijat 90 menit', 90, '65000.00']] as [$nama, $durasi, $harga]) {
            RelaxLayanan::updateOrCreate(['id_mitra' => $mitra->id, 'nama' => $nama], [
                'durasi_menit' => $durasi, 'harga' => $harga, 'aktif' => true,
            ]);
        }
        foreach (['Kursi 1', 'Kursi 2', 'Kursi 3'] as $nama) {
            RelaxKursi::updateOrCreate(['id_mitra' => $mitra->id, 'nama' => $nama], ['aktif' => true]);
        }

        // Jenjang wajib untuk santri (kolom kode_jenjang NOT NULL)
        $jenjang = \App\Models\Jenjang::firstOrCreate(['kode' => 'J001'], [
            'nama' => 'SMP Al Wafi', 'urutan' => 1, 'status' => 'aktif', 'berasrama' => true,
        ]);

        // Santri contoh + kartu + dompet (saldo) + PIN belanja
        $contoh = [
            ['no' => 'DEMO-2027-001', 'nis' => '20270001', 'nama' => 'Ahmad Fauzan', 'jk' => 'L',
                'uid' => '0012345678', 'saldo' => '150000.00', 'wali' => 'Bapak Hasan', 'telp' => '081200000001'],
            ['no' => 'DEMO-2027-002', 'nis' => '20270002', 'nama' => 'Siti Aminah', 'jk' => 'P',
                'uid' => '0098765432', 'saldo' => '75000.00', 'wali' => 'Bapak Umar', 'telp' => '081200000002'],
        ];
        foreach ($contoh as $s) {
            $wali = Wali::firstOrCreate(['telepon' => $s['telp']], [
                'nama' => $s['wali'], 'kontak_utama' => 'ayah', 'nama_ayah' => $s['wali'], 'status' => 'aktif',
            ]);
            $santri = Santri::updateOrCreate(['no_pendaftaran' => $s['no']], [
                'nis' => $s['nis'], 'nama' => $s['nama'], 'jenis_kelamin' => $s['jk'], 'status' => 'aktif',
                'id_wali' => $wali->id, 'jalur' => 'reguler', 'gelombang' => 1, 'kode_jenjang' => $jenjang->kode,
            ]);
            DompetSantri::updateOrCreate(['id_santri' => $santri->id], [
                'saldo' => $s['saldo'], 'batas_harian' => '100000.00', 'kunci_tarik' => false,
            ]);
            KartuSantri::updateOrCreate(['uid' => $s['uid']], [
                'id_santri' => $santri->id, 'status' => 'aktif', 'alasan_blokir' => null, 'diblokir_pada' => null,
            ]);
            PinSantri::updateOrCreate(['id_santri' => $santri->id], [
                'pin_hash' => Hash::make('482917'), 'gagal' => 0, 'terkunci_sampai' => null,
            ]);
        }

        // Dua sesi KEMARIN untuk mitra → saldo bisa ditarik langsung Rp70.000 di tab Saldo FE Relax.
        $layanan = RelaxLayanan::where('id_mitra', $mitra->id)->pluck('id', 'nama');
        $kursi = RelaxKursi::where('id_mitra', $mitra->id)->pluck('id', 'nama');
        $kemarin = now()->subDay()->setTime(10, 0);
        $riwayat = [
            ['RX-DEMO-0001', 'Pijat 30 menit', 30, '25000.00', 'Kursi 1', '0012345678', 'Ahmad Fauzan'],
            ['RX-DEMO-0002', 'Pijat 60 menit', 60, '45000.00', 'Kursi 2', '0098765432', 'Siti Aminah'],
        ];
        foreach ($riwayat as $i => [$nomor, $nama, $durasi, $harga, $namaKursi, $uid, $namaSantri]) {
            $mulai = $kemarin->copy()->addMinutes($i * 20);
            $jual = PenjualanMitra::firstOrCreate(['nomor' => $nomor], [
                'id_mitra' => $mitra->id, 'id_kasir' => $akunMitra->id_pengguna, 'waktu' => $mulai,
                'total' => $harga, 'uid_kartu' => $uid, 'nama_santri' => $namaSantri, 'status' => 'berhasil',
            ]);
            if ($jual->wasRecentlyCreated) {
                $jual->rincian()->create(['id_menu' => null, 'nama' => 'Relax — '.$nama, 'harga' => $harga,
                    'jumlah' => 1, 'subtotal' => $harga]);
                RelaxSesi::create([
                    'id_penjualan_mitra' => $jual->id, 'id_layanan' => $layanan[$nama] ?? null, 'id_kursi' => $kursi[$namaKursi],
                    'nama_layanan' => $nama, 'durasi_menit' => $durasi, 'mulai' => $mulai,
                    'selesai_rencana' => $mulai->copy()->addMinutes($durasi),
                    'dihentikan_pada' => $mulai->copy()->addMinutes($durasi),
                ]);
            }
        }

        $this->command?->info('Demo Relax siap: admin/admin123 · mitra/mitra123 · kartu 0012345678 (Ahmad, Rp150.000) & 0098765432 (Siti, Rp75.000) · PIN 482917 · saldo mitra Rp70.000.');
    }
}
