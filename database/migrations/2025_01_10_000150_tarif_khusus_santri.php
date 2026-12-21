<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pendaftaran INDENT (keputusan user 21 Des 2026): calon yang mendaftar untuk T.A depan boleh dikenai tarif T.A lain
 * (biasanya T.A berjalan saat ia mendaftar). Dipilih petugas PPSB PER JENIS BIAYA: registrasi, uang pangkal,
 * perlengkapan, SPP. Daftar ulang tak ikut (selalu tarif yang berlaku). Hanya berlaku untuk tagihan T.A MASUK santri
 * — SPP pun hanya tahun pertama; tahun berikutnya kembali ke tarif yang berlaku.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tarif_khusus_santri', function (Blueprint $t) {
            $t->increments('id');
            $t->unsignedInteger('id_santri');
            $t->string('perilaku', 20);
            $t->string('tahun_ajaran_tarif', 20);
            $t->unsignedInteger('dicatat_oleh')->nullable();
            $t->timestamps();
            $t->unique(['id_santri', 'perilaku']);
            $t->foreign('id_santri')->references('id')->on('santri')->cascadeOnDelete();
        });
        DB::statement("ALTER TABLE tarif_khusus_santri ADD CONSTRAINT tarif_khusus_perilaku_check CHECK (perilaku IN ('registrasi','uang_pangkal','perlengkapan','spp'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('tarif_khusus_santri');
    }
};
