<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * KELOMPOK AKUN BARANG (28 Des 2026, permintaan user) — akun persediaan / beban pemakaian / selisih diatur sekali per
 * kelompok; di formulir barang yang dipilih hanya kelompoknya.
 *
 * Kolom akun di `inventory` TETAP ada sebagai salinan dari kelompoknya: kasir, PO, invoice, dan opname membacanya dari
 * sana. Barang lama dikelompokkan menurut gabungan akun yang sudah dipakainya, jadi tak satu akun pun berubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kelompok_akun_barang', function (Blueprint $t) {
            $t->string('kode', 20)->primary();
            $t->string('nama', 100);
            $t->string('kode_coa');
            $t->string('kode_coa_beban');
            $t->string('kode_coa_selisih');
            $t->boolean('bawaan')->default(false);
            $t->string('status', 10)->default('aktif');
            $t->timestamps();
            foreach (['kode_coa', 'kode_coa_beban', 'kode_coa_selisih'] as $k) {
                $t->foreign($k)->references('kode_coa')->on('coa_detail');
            }
        });
        DB::statement("ALTER TABLE kelompok_akun_barang ADD CONSTRAINT kelompok_akun_barang_status_check CHECK (status IN ('aktif','nonaktif'))");
        DB::statement('CREATE UNIQUE INDEX kelompok_akun_barang_nama ON kelompok_akun_barang (LOWER(nama))');
        // Paling banyak satu kelompok bawaan.
        DB::statement('CREATE UNIQUE INDEX kelompok_akun_barang_satu_bawaan ON kelompok_akun_barang (bawaan) WHERE bawaan');

        Schema::table('inventory', function (Blueprint $t) {
            $t->string('kode_kelompok', 20)->nullable()->index();
            $t->foreign('kode_kelompok')->references('kode')->on('kelompok_akun_barang');
        });

        $gabungan = DB::table('inventory')->where('konsinyasi', false)
            ->whereNotNull('kode_coa')->whereNotNull('kode_coa_beban')->whereNotNull('kode_coa_selisih')
            ->selectRaw('kode_coa, kode_coa_beban, kode_coa_selisih, COUNT(*) AS n')
            ->groupBy('kode_coa', 'kode_coa_beban', 'kode_coa_selisih')
            ->orderByDesc('n')->orderBy('kode_coa')->orderBy('kode_coa_beban')->orderBy('kode_coa_selisih')->get();
        $terpakai = [];
        foreach ($gabungan as $i => $g) {
            $akun = (string) DB::table('coa_detail')->where('kode_coa', $g->kode_coa)->value('nama_coa');
            $nama = mb_substr(trim((string) preg_replace('/^persediaan\s+/iu', '', $akun)) ?: 'Barang', 0, 90);
            $dasar = $nama;
            for ($n = 2; isset($terpakai[mb_strtolower($nama)]); $n++) {
                $nama = "{$dasar} {$n}";
            }
            $terpakai[mb_strtolower($nama)] = true;
            $kode = 'KAB'.str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT);
            DB::table('kelompok_akun_barang')->insert(['kode' => $kode, 'nama' => $nama, 'kode_coa' => $g->kode_coa,
                'kode_coa_beban' => $g->kode_coa_beban, 'kode_coa_selisih' => $g->kode_coa_selisih,
                'bawaan' => $i === 0, 'status' => 'aktif', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('inventory')->where('konsinyasi', false)->where('kode_coa', $g->kode_coa)
                ->where('kode_coa_beban', $g->kode_coa_beban)->where('kode_coa_selisih', $g->kode_coa_selisih)
                ->update(['kode_kelompok' => $kode]);
            // Barang titipan: akun persediaannya hutang konsinyasi, jadi dicocokkan lewat dua akun lainnya saja.
            DB::table('inventory')->where('konsinyasi', true)->whereNull('kode_kelompok')
                ->where('kode_coa_beban', $g->kode_coa_beban)->where('kode_coa_selisih', $g->kode_coa_selisih)
                ->update(['kode_kelompok' => $kode]);
        }
    }

    public function down(): void
    {
        DB::table('hak_akses_modul')->where('kode_modul', 'kelompok-akun-barang')->delete();
        Schema::table('inventory', function (Blueprint $t) {
            $t->dropForeign(['kode_kelompok']);
            $t->dropColumn('kode_kelompok');
        });
        Schema::dropIfExists('kelompok_akun_barang');
    }
};