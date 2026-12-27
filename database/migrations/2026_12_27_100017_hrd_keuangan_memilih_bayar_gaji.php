<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * KEUANGAN yang menentukan siapa didahulukan dan berapa dibayar (keputusan user 27 Des 2026); HRD memilih caranya.
 *
 *  - Cara A (`rincian`): HRD menyerahkan daftar gaji bersih sekali per paket → `hrd_paket_gaji.daftar_bayar`, TERBUKA
 *    (tak terenkripsi) karena memang untuk keuangan. Dikosongkan saat paket lunas, dibatalkan, atau HRD menariknya.
 *  - Cara B (`berkas`): keuangan memilih nama + `persen`, gelombangnya berstatus `diminta` sampai HRD membuat berkasnya.
 *  - `nominal_terbuka`: rupiah per orang di gelombang cara A. Keuangan menyusunnya tanpa brankas, jadi tak bisa dienkripsi.
 *  - `dipilih_oleh`: orang keuangan yang menyusun gelombang. `disiapkan_oleh` tetap pihak HRD-nya (tak boleh mencatat).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hrd_paket_gaji', function (Blueprint $t) {
            $t->json('daftar_bayar')->nullable();
            $t->unsignedInteger('diserahkan_oleh')->nullable();
            $t->timestamp('diserahkan_pada')->nullable();
            $t->foreign('diserahkan_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
        });
        Schema::table('hrd_pembayaran_gaji', function (Blueprint $t) {
            $t->unsignedInteger('dipilih_oleh')->nullable();
            $t->foreign('dipilih_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
        });
        Schema::table('hrd_pembayaran_gaji_orang', function (Blueprint $t) {
            $t->bigInteger('nominal_terbuka')->nullable();
            $t->unsignedSmallInteger('persen')->nullable();
        });
        DB::statement('ALTER TABLE hrd_pembayaran_gaji DROP CONSTRAINT IF EXISTS hrd_pembayaran_gaji_status_check');
        DB::statement("ALTER TABLE hrd_pembayaran_gaji ADD CONSTRAINT hrd_pembayaran_gaji_status_check CHECK (status IN ('diminta','siap','dibayar','batal'))");
    }

    public function down(): void
    {
        DB::statement("UPDATE hrd_pembayaran_gaji SET status = 'batal' WHERE status = 'diminta'");
        DB::statement('ALTER TABLE hrd_pembayaran_gaji DROP CONSTRAINT IF EXISTS hrd_pembayaran_gaji_status_check');
        DB::statement("ALTER TABLE hrd_pembayaran_gaji ADD CONSTRAINT hrd_pembayaran_gaji_status_check CHECK (status IN ('siap','dibayar','batal'))");
        Schema::table('hrd_pembayaran_gaji_orang', fn (Blueprint $t) => $t->dropColumn(['nominal_terbuka', 'persen']));
        Schema::table('hrd_pembayaran_gaji', function (Blueprint $t) {
            $t->dropForeign(['dipilih_oleh']);
            $t->dropColumn('dipilih_oleh');
        });
        Schema::table('hrd_paket_gaji', function (Blueprint $t) {
            $t->dropForeign(['diserahkan_oleh']);
            $t->dropColumn(['daftar_bayar', 'diserahkan_oleh', 'diserahkan_pada']);
        });
    }
};
