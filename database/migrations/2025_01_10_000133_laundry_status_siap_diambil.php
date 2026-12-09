<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Status laundry `siap` = "Siap Diambil" (keputusan user 9 Des 2026): sesudah Selesai, kantong baru boleh diserahkan ke
 * santri setelah SAMPAI di bagian penyerahan — lewat konfirmasi serah terima Tim Proses → Tim Penyerahan, atau dimajukan
 * manual oleh tim penyerahan. Kantong Selesai yang serah terimanya sudah dikonfirmasi langsung dijadikan Siap Diambil.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('laundry', function (Blueprint $table) {
            $table->timestamp('siap_pada')->nullable();
            $table->unsignedInteger('siap_oleh')->nullable();
            $table->foreign('siap_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
        });

        DB::statement('ALTER TABLE laundry DROP CONSTRAINT IF EXISTS laundry_status_check');
        DB::statement("ALTER TABLE laundry ADD CONSTRAINT laundry_status_check CHECK (status IN ('diterima', 'diperiksa', 'diproses', 'selesai', 'siap', 'diserahkan', 'dibatalkan'))");

        // Kantong Selesai yang sudah diterima tim penyerahan (serah terima dikonfirmasi & dicentang) → Siap Diambil.
        DB::statement("UPDATE laundry SET status = 'siap', siap_pada = s.diputus_pada, siap_oleh = s.diputus_oleh
            FROM laundry_serah_terima_detail d, laundry_serah_terima s
            WHERE d.id_laundry = laundry.id AND s.id = d.id_serah_terima AND s.arah = 'ke_penyerahan'
              AND s.status = 'diterima' AND d.diterima = true AND laundry.status = 'selesai'");
    }

    public function down(): void
    {
        DB::table('laundry')->where('status', 'siap')->update(['status' => 'selesai']);
        DB::statement('ALTER TABLE laundry DROP CONSTRAINT IF EXISTS laundry_status_check');
        DB::statement("ALTER TABLE laundry ADD CONSTRAINT laundry_status_check CHECK (status IN ('diterima', 'diperiksa', 'diproses', 'selesai', 'diserahkan', 'dibatalkan'))");
        Schema::table('laundry', function (Blueprint $table) {
            $table->dropForeign(['siap_oleh']);
            $table->dropColumn(['siap_pada', 'siap_oleh']);
        });
    }
};
