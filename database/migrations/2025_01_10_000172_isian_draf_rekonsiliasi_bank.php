<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Isian draf Rekonsiliasi Bank (disetujui user 2 Jan 2027): kas masuk belum dikenali & penyesuaian ditampung dulu di draf,
 * baru dijurnal serentak saat "Simpan & posting", masing-masing pada tanggalnya sendiri.
 */
return new class extends Migration
{
    public const AKUN = ['kode_coa_rekon_admin', 'kode_coa_rekon_pajak', 'kode_coa_rekon_bagi_hasil'];

    public function up(): void
    {
        Schema::create('bank_reconciliation_isian', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('id_rekonsiliasi')->index();
            $t->string('jenis', 20);                          // kas_masuk | penyesuaian
            $t->date('tanggal');
            $t->string('arah', 10);                           // tambah | kurang (saldo bank)
            $t->decimal('nominal', 18, 2);
            $t->text('keterangan')->nullable();
            // kas_masuk
            $t->string('waktu', 40)->nullable();
            $t->string('no_referensi', 60)->nullable();
            $t->text('deskripsi')->nullable();
            // penyesuaian
            $t->string('kode_coa_lawan')->nullable();
            $t->string('kode_bagian')->nullable();
            $t->unsignedInteger('journal_entry_id')->nullable(); // terisi = sudah diposting
            $t->unsignedInteger('dicatat_oleh')->nullable();
            $t->timestamps();

            $t->foreign('id_rekonsiliasi')->references('id')->on('bank_reconciliations')->cascadeOnDelete();
        });
        Schema::table('company_settings', function (Blueprint $t) {
            foreach (self::AKUN as $kolom) {
                $t->string($kolom)->nullable();               // pilihan cepat penyesuaian
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_reconciliation_isian');
        Schema::table('company_settings', fn (Blueprint $t) => $t->dropColumn(self::AKUN));
    }
};
