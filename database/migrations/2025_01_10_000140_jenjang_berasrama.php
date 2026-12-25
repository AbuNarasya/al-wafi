<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Jenjang BERASRAMA (keputusan user 17 Des 2026). Anak di jenjang tak berasrama (SDTQ) tidak melihat menu
 * asrama di portal wali: Kehadiran/Penilaian Asrama, Perizinan, Kegiatan, Laundry, dan tab Asrama di Absensi.
 * Bawaan berasrama; jenjang bernama SDTQ disetel tidak berasrama (keputusan user).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('jenjang', function (Blueprint $t) {
            $t->boolean('berasrama')->default(true);
        });

        DB::table('jenjang')->whereRaw('upper(trim(nama)) = ?', ['SDTQ'])->update(['berasrama' => false]);
    }

    public function down(): void
    {
        Schema::table('jenjang', function (Blueprint $t) {
            $t->dropColumn('berasrama');
        });
    }
};
