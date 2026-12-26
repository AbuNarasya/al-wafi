<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * HRD Lanjutan TAHAP C — potongan gaji yang terhubung ke modul lain (docs/rencana-hrd-lanjutan.md bagian 3.5 & 3.7).
 *
 * 1. `hrd_potongan_karyawan`: rencana potong gaji untuk tagihan daftar ulang anak karyawan.
 * 2. `hrd_daycare_bulan` & `hrd_daycare`: diisi petugas daycare per bulan, lalu dikunci.
 * 3. `hrd_potongan_tercatat`: potongan yang SUDAH disetujui keuangan, per sumber. Sisa sebuah sumber = nilainya − jumlah
 *    di sini, jadi yang ditunda bulan ini otomatis muncul lagi bulan depan.
 * 4. `pembayaran_santri.id_paket_gaji`: pembayaran santri yang lahir dari potong gaji.
 * 5. Laundry karyawan: pemilik kantong & kelebihan kuota = santri ATAU karyawan (tepat satu), plus daftar pesertanya.
 *
 * Tak satu pun angka gaji ada di sini, jadi seluruhnya tidak terenkripsi (petugas daycare & laundry harus bisa membacanya).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hrd_potongan_karyawan', function (Blueprint $t) {
            $t->id();
            $t->string('kode_karyawan')->index();
            $t->unsignedInteger('id_tagihan');
            $t->decimal('total', 18, 2);
            $t->unsignedSmallInteger('jumlah_bulan')->default(1);   // 1 = dipotong penuh sekaligus
            $t->date('mulai');                                      // bulan gaji pertama (tanggal 1)
            $t->foreignId('id_dokumen')->nullable()->constrained('hrd_dokumen')->nullOnDelete(); // persetujuan karyawan
            $t->string('status', 10)->default('aktif');             // aktif | berhenti
            $t->text('catatan')->nullable();
            $t->text('alasan_berhenti')->nullable();
            $t->unsignedInteger('dibuat_oleh')->nullable();
            $t->unsignedInteger('dihentikan_oleh')->nullable();
            $t->timestamps();
            $t->foreign('kode_karyawan')->references('kode')->on('karyawan')->restrictOnDelete();
            $t->foreign('id_tagihan')->references('id')->on('tagihan_santri')->cascadeOnDelete();
            $t->foreign('dibuat_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
            $t->foreign('dihentikan_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
        });
        // Ayah & ibu bisa sama-sama karyawan: satu tagihan tetap hanya boleh dipotong dari satu gaji.
        DB::statement("CREATE UNIQUE INDEX hrd_potongan_karyawan_satu_aktif ON hrd_potongan_karyawan (id_tagihan) WHERE status = 'aktif'");

        Schema::create('hrd_daycare_bulan', function (Blueprint $t) {
            $t->date('periode')->primary();                         // tanggal 1; ada barisnya = bulan terkunci
            $t->unsignedInteger('dikunci_oleh')->nullable();
            $t->timestamp('dikunci_pada');
            $t->foreign('dikunci_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
        });
        Schema::create('hrd_daycare', function (Blueprint $t) {
            $t->id();
            $t->date('periode')->index();
            $t->string('kode_karyawan')->index();
            $t->string('nama_anak');
            $t->decimal('hari', 4, 1)->nullable();
            $t->decimal('nominal', 18, 2);
            $t->string('catatan')->nullable();
            $t->unsignedInteger('dibuat_oleh')->nullable();
            $t->timestamps();
            $t->foreign('kode_karyawan')->references('kode')->on('karyawan')->restrictOnDelete();
            $t->foreign('dibuat_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
        });

        Schema::create('hrd_potongan_tercatat', function (Blueprint $t) {
            $t->id();
            $t->foreignId('id_paket')->constrained('hrd_paket_gaji')->restrictOnDelete();
            $t->string('jenis', 15);                                // daftar_ulang | daycare | laundry
            $t->unsignedBigInteger('id_sumber');
            $t->decimal('nominal', 18, 2);
            $t->timestamps();
            $t->unique(['id_paket', 'jenis', 'id_sumber']);
            $t->index(['jenis', 'id_sumber']);
        });

        Schema::table('pembayaran_santri', fn (Blueprint $t) => $t->foreignId('id_paket_gaji')->nullable()->index()
            ->constrained('hrd_paket_gaji')->restrictOnDelete());

        // ── Laundry karyawan ─────────────────────────────────────────────
        foreach (['laundry', 'tagihan_laundry'] as $tabel) {
            Schema::table($tabel, function (Blueprint $t) {
                $t->unsignedInteger('id_santri')->nullable()->change();
                $t->string('kode_karyawan')->nullable()->index();
                $t->foreign('kode_karyawan')->references('kode')->on('karyawan')->restrictOnDelete();
            });
            DB::statement("ALTER TABLE {$tabel} ADD CONSTRAINT {$tabel}_satu_pemilik CHECK (num_nonnulls(id_santri, kode_karyawan) = 1)");
        }
        Schema::table('tagihan_laundry', fn (Blueprint $t) => $t->unique(['periode', 'kode_karyawan']));

        Schema::create('hrd_peserta_laundry', function (Blueprint $t) {
            $t->string('kode_karyawan')->primary();
            $t->boolean('aktif')->default(true);
            $t->boolean('tanpa_batas')->default(false);
            $t->decimal('kuota_kg', 6, 2)->nullable();              // NULL = kuota bawaan karyawan
            $t->string('catatan')->nullable();
            $t->unsignedInteger('diubah_oleh')->nullable();
            $t->timestamps();
            $t->foreign('kode_karyawan')->references('kode')->on('karyawan')->restrictOnDelete();
            $t->foreign('diubah_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
        });
        Schema::table('pengaturan_laundry', function (Blueprint $t) {
            $t->decimal('kuota_karyawan_kg', 6, 2)->default(20);
            $t->decimal('tarif_karyawan_per_kg', 18, 2)->nullable(); // NULL = sama dengan tarif santri
        });
    }

    public function down(): void
    {
        Schema::table('pengaturan_laundry', fn (Blueprint $t) => $t->dropColumn(['kuota_karyawan_kg', 'tarif_karyawan_per_kg']));
        Schema::dropIfExists('hrd_peserta_laundry');
        foreach (['tagihan_laundry', 'laundry'] as $tabel) {
            DB::statement("ALTER TABLE {$tabel} DROP CONSTRAINT {$tabel}_satu_pemilik");
            DB::table($tabel)->whereNull('id_santri')->delete();
            Schema::table($tabel, function (Blueprint $t) {
                $t->dropForeign(['kode_karyawan']);
                $t->dropColumn('kode_karyawan');
                $t->unsignedInteger('id_santri')->nullable(false)->change();
            });
        }
        Schema::table('pembayaran_santri', fn (Blueprint $t) => $t->dropConstrainedForeignId('id_paket_gaji'));
        foreach (['hrd_potongan_tercatat', 'hrd_daycare', 'hrd_daycare_bulan', 'hrd_potongan_karyawan'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
