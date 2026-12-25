<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Surat pernyataan wali PER JENIS (keputusan user 22 Des 2026): SDTQ, SMP/SMA, SDTQ indent, SMP/SMA indent.
 *
 *  • term_template.jenis — tiap jenis punya penomoran versi & versi aktifnya sendiri (unik: jenis + versi).
 *    Baris lama dianggap SMP/SMA (saat diputuskan, surat di produksi masih kosong).
 *  • persetujuan_term boleh LEBIH DARI SATU per santri: bila jenjang / T.A calon diubah petugas sehingga jenis
 *    suratnya berganti, wali menyetujui ulang. Persetujuan lama tetap disimpan berstatus `diganti`; yang
 *    berlaku hanya satu (indeks unik parsial status `disetujui`).
 *  • Persetujuan menyimpan JENIS surat dan jenjang + T.A calon SAAT disetujui, supaya "perlu setuju ulang"
 *    hanya terpicu oleh perubahan data calon — bukan oleh bergesernya T.A pendaftaran tiap tahun.
 */
return new class extends Migration
{
    private const JENIS = ['sdtq', 'smp_sma', 'sdtq_indent', 'smp_sma_indent'];

    public function up(): void
    {
        Schema::table('term_template', function (Blueprint $t) {
            $t->string('jenis', 20)->default('smp_sma');
        });
        $daftar = "'".implode("','", self::JENIS)."'";
        DB::statement("ALTER TABLE term_template ADD CONSTRAINT term_template_jenis_check CHECK (jenis IN ({$daftar}))");
        Schema::table('term_template', function (Blueprint $t) {
            $t->dropUnique('term_template_versi_unique');
            $t->unique(['jenis', 'versi']);
        });

        Schema::table('persetujuan_term', function (Blueprint $t) {
            $t->string('jenis_surat', 20)->nullable();
            $t->string('kode_jenjang_saat_setuju')->nullable();
            $t->string('tahun_ajaran_saat_setuju')->nullable();
        });
        DB::statement('ALTER TABLE persetujuan_term DROP CONSTRAINT IF EXISTS persetujuan_term_status_check');
        DB::statement("ALTER TABLE persetujuan_term ADD CONSTRAINT persetujuan_term_status_check CHECK (status IN ('menunggu','disetujui','batal','diganti'))");
        Schema::table('persetujuan_term', function (Blueprint $t) {
            $t->dropUnique('persetujuan_term_id_santri_unique');
            $t->index('id_santri');
        });
        DB::statement("CREATE UNIQUE INDEX persetujuan_term_satu_berlaku ON persetujuan_term (id_santri) WHERE status = 'disetujui'");

        // Persetujuan lama: jenis dari templatenya, jenjang & T.A dari data calon sekarang.
        DB::statement('UPDATE persetujuan_term p SET jenis_surat = t.jenis, kode_jenjang_saat_setuju = s.kode_jenjang,
            tahun_ajaran_saat_setuju = s.tahun_ajaran FROM term_template t, santri s
            WHERE t.id = p.id_term_template AND s.id = p.id_santri');
    }

    public function down(): void
    {
        if (DB::table('persetujuan_term')->where('status', 'diganti')->exists()) {
            throw new RuntimeException('Rollback ditolak: sudah ada persetujuan surat pernyataan yang diganti (setuju ulang).');
        }
        if (DB::table('term_template')->select('versi')->groupBy('versi')->havingRaw('count(*) > 1')->exists()) {
            throw new RuntimeException('Rollback ditolak: nomor versi surat pernyataan sudah kembar antar jenis.');
        }

        DB::statement('DROP INDEX IF EXISTS persetujuan_term_satu_berlaku');
        Schema::table('persetujuan_term', function (Blueprint $t) {
            $t->dropIndex(['id_santri']);
            $t->unique('id_santri');
            $t->dropColumn(['jenis_surat', 'kode_jenjang_saat_setuju', 'tahun_ajaran_saat_setuju']);
        });
        DB::statement('ALTER TABLE persetujuan_term DROP CONSTRAINT IF EXISTS persetujuan_term_status_check');
        DB::statement("ALTER TABLE persetujuan_term ADD CONSTRAINT persetujuan_term_status_check CHECK (status IN ('menunggu','disetujui','batal'))");

        Schema::table('term_template', function (Blueprint $t) {
            $t->dropUnique(['jenis', 'versi']);
            $t->unique('versi');
        });
        DB::statement('ALTER TABLE term_template DROP CONSTRAINT IF EXISTS term_template_jenis_check');
        Schema::table('term_template', function (Blueprint $t) {
            $t->dropColumn('jenis');
        });
    }
};
