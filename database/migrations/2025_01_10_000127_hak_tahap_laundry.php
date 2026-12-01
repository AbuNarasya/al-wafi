<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Hak per TAHAP laundry (keputusan user 1 Des 2026, App\Support\TahapLaundry). Agar tak ada yang terkunci, pemegang hak
 * laundry lama mendapat tahap yang SETARA dengan haknya sekarang:
 *   Buat di Laundry Ikhwan/Akhwat → Tahap Penerimaan;  Ubah → Tahap Pemeriksaan, Proses, Penyerahan.
 * Admin lalu mencabut tahap yang bukan tugas tiap orang di layar Hak Akses. Data laundry tidak disentuh.
 */
return new class extends Migration
{
    private const TAHAP = ['laundry-tahap-penerimaan', 'laundry-tahap-pemeriksaan', 'laundry-tahap-proses', 'laundry-tahap-penyerahan'];

    public function up(): void
    {
        $hak = DB::table('hak_akses_modul')->whereIn('kode_modul', ['laundry-ikhwan', 'laundry-akhwat'])
            ->selectRaw('id_pengguna, bool_or(buat) AS buat, bool_or(ubah) AS ubah')->groupBy('id_pengguna')->get();
        foreach ($hak as $h) {
            $beri = array_merge($h->buat ? ['laundry-tahap-penerimaan'] : [],
                $h->ubah ? ['laundry-tahap-pemeriksaan', 'laundry-tahap-proses', 'laundry-tahap-penyerahan'] : []);
            foreach ($beri as $kode) {
                DB::table('hak_akses_modul')->updateOrInsert(['id_pengguna' => $h->id_pengguna, 'kode_modul' => $kode],
                    ['lihat' => true, 'buat' => false, 'ubah' => false, 'hapus' => false, 'menu' => true]);
            }
        }
    }

    public function down(): void
    {
        DB::table('hak_akses_modul')->whereIn('kode_modul', self::TAHAP)->delete();
    }
};
