<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * KUOTA LAUNDRY KHUSUS PER SANTRI (permintaan user 18 Des 2026): sebagian santri kuotanya tanpa batas (tak pernah
 * ditagih kelebihan), atau kuota sendiri yang menggantikan sel matriks jenjang × ikhwan/akhwat. Alasan wajib.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kuota_laundry_santri', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('id_santri')->unique();
            $t->boolean('tanpa_batas')->default(false);
            $t->decimal('kuota_kg', 8, 2)->nullable();
            $t->string('alasan', 255);
            $t->unsignedInteger('diubah_oleh')->nullable();
            $t->timestamps();

            $t->foreign('id_santri')->references('id')->on('santri')->cascadeOnDelete();
        });
        DB::statement('ALTER TABLE kuota_laundry_santri ADD CONSTRAINT kuota_laundry_santri_isi_check CHECK (tanpa_batas OR kuota_kg IS NOT NULL)');
    }

    public function down(): void
    {
        Schema::dropIfExists('kuota_laundry_santri');
    }
};
