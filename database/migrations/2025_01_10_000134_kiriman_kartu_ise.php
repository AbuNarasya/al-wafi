<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * KIRIMAN NOMOR KARTU ERP → ISE (10 Des 2026, keputusan user "Pilihan A": ERP mendorong nomor kartu ke ISE lewat
 * POST /santri/wallet-number). Satu baris per SANTRI = keadaan kiriman terakhirnya; yang dikirim selalu kartu AKTIF
 * santri saat dikirim (bukan nomor saat diantrekan). Lihat App\Services\Ise\KirimKartuIse.
 *
 *  menunggu  → diantrekan / dicoba ulang otomatis (jaringan / ISE 5xx / ditunda karena penangguhan)
 *  terkirim  → ISE menerima (berubah atau "sudah sama")
 *  pratinjau → mode coba (dry_run) — ISE tak menulis apa pun
 *  gagal     → ditolak ISE (409 nomor dipakai, 404 santri tak dikenal, 422, 401/403) — staf membereskan lalu Kirim ulang
 *  dilewati  → santri tak punya kartu aktif lagi (ISE menolak nomor kosong, jadi pencabutan tak dikirim)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kiriman_kartu_ise', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('id_santri')->unique();
            $table->string('uid', 64)->nullable();
            $table->string('status', 12)->default('menunggu');
            $table->text('pesan')->nullable();
            $table->unsignedSmallInteger('kode_http')->nullable();
            $table->unsignedSmallInteger('percobaan')->default(0);
            $table->timestampTz('diantrekan_pada');
            $table->timestampTz('coba_lagi_pada')->nullable();
            $table->timestampTz('dikirim_pada')->nullable();
            $table->unsignedInteger('diantrekan_oleh')->nullable();
            $table->timestamps();
            $table->index(['status', 'coba_lagi_pada']);
            $table->foreign('id_santri')->references('id')->on('santri')->cascadeOnDelete();
            $table->foreign('diantrekan_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
        });
        DB::statement("ALTER TABLE kiriman_kartu_ise ADD CONSTRAINT kiriman_kartu_ise_status_check
            CHECK (status IN ('menunggu','terkirim','pratinjau','gagal','dilewati'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('kiriman_kartu_ise');
    }
};
