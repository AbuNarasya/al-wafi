<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Keputusan user 2 Jan 2027: modul Rekonsiliasi Rekening Koran DICABUT (tabel & haknya), Settlement VA BSI kembali ke layarnya
 * sendiri, dan Kas Masuk Belum Teridentifikasi diisi manual saja: waktu sampai detik, nomor referensi, deskripsi bank, keterangan.
 *
 * Nomor referensi tak boleh kembar di rekening yang sama selama catatannya aktif; yang di-void boleh dicatat ulang.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['rekening_koran_baris', 'rekening_koran'] as $tabel) {
            if (Schema::hasTable($tabel) && DB::table($tabel)->exists()) {
                throw new RuntimeException("Tabel {$tabel} sudah berisi — periksa dulu sebelum modulnya dicabut.");
            }
        }
        Schema::dropIfExists('rekening_koran_baris');
        Schema::dropIfExists('rekening_koran');
        DB::table('hak_akses_modul')->where('kode_modul', 'rekening-koran')->delete();

        Schema::table('kas_belum_jelas', function (Blueprint $t) {
            $t->renameColumn('keterangan', 'deskripsi');   // tulisan di rekening koran, apa adanya
            $t->renameColumn('ft_bank', 'no_referensi');
        });
        Schema::table('kas_belum_jelas', function (Blueprint $t) {
            $t->string('waktu', 40)->nullable();           // teks bebas, disalin dari rekening koran
            $t->text('keterangan')->nullable();            // catatan staf
        });
        DB::statement("UPDATE kas_belum_jelas SET deskripsi = COALESCE(NULLIF(deskripsi, ''), pengirim, '-'), no_referensi = upper(no_referensi)");
        Schema::table('kas_belum_jelas', function (Blueprint $t) {
            $t->text('deskripsi')->nullable(false)->change();
            $t->dropColumn('pengirim');
        });
        DB::statement("CREATE UNIQUE INDEX kas_belum_jelas_referensi_sekali ON kas_belum_jelas (kode_rekening, no_referensi) WHERE status = 'aktif' AND no_referensi IS NOT NULL");
    }

    /** Hanya kolom kasnya yang dikembalikan; modul rekening korannya sudah tidak ada di kode. */
    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS kas_belum_jelas_referensi_sekali');
        Schema::table('kas_belum_jelas', function (Blueprint $t) {
            $t->dropColumn(['waktu', 'keterangan']);
            $t->string('pengirim', 200)->nullable();
        });
        Schema::table('kas_belum_jelas', function (Blueprint $t) {
            $t->renameColumn('deskripsi', 'keterangan');
            $t->renameColumn('no_referensi', 'ft_bank');
        });
    }
};
