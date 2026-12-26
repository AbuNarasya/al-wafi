<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * HRD Lanjutan TAHAP D — pembayaran gaji bertahap (docs/rencana-hrd-lanjutan.md bagian 4).
 *
 *  - Satu paket boleh punya banyak pembayaran ("gelombang"), masing-masing `transfer` atau `tunai`.
 *  - `hrd_pembayaran_gaji_orang`: siapa saja di gelombang itu. `nominal` TERENKRIPSI brankas; `pelunas` terbuka,
 *    supaya status Belum / Dibayar sebagian / Lunas terbaca tanpa brankas.
 *  - `nominal` KOSONG = sebesar gaji bersih slipnya. Hanya dipakai pembayaran lama (dulu selalu penuh untuk semua
 *    orang): migrasi berjalan tanpa brankas, jadi angkanya tak mungkin dienkripsi di sini.
 *  - `hrd_slip_gaji.nihil`: gaji bersihnya 0, jadi memang tak ada yang perlu dibayar.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('DROP INDEX IF EXISTS hrd_pembayaran_gaji_satu_aktif');
        Schema::table('hrd_pembayaran_gaji', function (Blueprint $t) {
            $t->unsignedSmallInteger('gelombang')->default(1);
            $t->string('metode', 10)->default('transfer');
        });
        DB::statement("ALTER TABLE hrd_pembayaran_gaji ADD CONSTRAINT hrd_pembayaran_gaji_metode_check CHECK (metode IN ('transfer','tunai'))");
        DB::statement('UPDATE hrd_pembayaran_gaji p SET gelombang = u.n
            FROM (SELECT id, row_number() OVER (PARTITION BY id_paket ORDER BY id) AS n FROM hrd_pembayaran_gaji) u WHERE u.id = p.id');
        Schema::table('hrd_pembayaran_gaji', fn (Blueprint $t) => $t->unique(['id_paket', 'gelombang']));

        Schema::table('hrd_slip_gaji', fn (Blueprint $t) => $t->boolean('nihil')->default(false));

        Schema::create('hrd_pembayaran_gaji_orang', function (Blueprint $t) {
            $t->id();
            $t->foreignId('id_pembayaran')->constrained('hrd_pembayaran_gaji')->cascadeOnDelete();
            $t->foreignId('id_slip')->constrained('hrd_slip_gaji')->cascadeOnDelete();
            $t->text('nominal')->nullable();            // terenkripsi
            $t->boolean('pelunas')->default(false);     // dengan ini seluruh gaji bersihnya sudah teralokasi
            $t->timestamps();
            $t->unique(['id_pembayaran', 'id_slip']);
            $t->index('id_slip');
        });
        DB::statement("INSERT INTO hrd_pembayaran_gaji_orang (id_pembayaran, id_slip, nominal, pelunas, created_at, updated_at)
            SELECT p.id, s.id, NULL, true, now(), now() FROM hrd_pembayaran_gaji p, hrd_slip_gaji s
            WHERE s.id_paket = p.id_paket AND p.status <> 'batal'");
    }

    public function down(): void
    {
        Schema::dropIfExists('hrd_pembayaran_gaji_orang');
        Schema::table('hrd_slip_gaji', fn (Blueprint $t) => $t->dropColumn('nihil'));
        DB::statement('ALTER TABLE hrd_pembayaran_gaji DROP CONSTRAINT IF EXISTS hrd_pembayaran_gaji_metode_check');
        Schema::table('hrd_pembayaran_gaji', function (Blueprint $t) {
            $t->dropUnique(['id_paket', 'gelombang']);
            $t->dropColumn(['gelombang', 'metode']);
        });
        DB::statement("CREATE UNIQUE INDEX hrd_pembayaran_gaji_satu_aktif ON hrd_pembayaran_gaji (id_paket) WHERE status <> 'batal'");
    }
};
