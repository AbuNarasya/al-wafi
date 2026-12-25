<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * KLINIK IKHWAN / AKHWAT + PERSEDIAAN OBAT (keputusan user 17 Des 2026).
 *
 *  • Hak `klinik` dipecah `klinik-ikhwan` (santri L) & `klinik-akhwat` (santri P) — kunjungan, catatan kesehatan, dan
 *    stok tiap klinik hanya untuk petugasnya (App\Support\BagianKlinik). Pemegang hak lama mendapat KEDUANYA dengan
 *    centang sama (pola laundry 000101); admin mempersempit lewat layar Hak Akses.
 *  • `obat_klinik` — daftar obat BERSAMA (nama, satuan). `stok_obat_klinik` — stok & minimal PER KLINIK (tak boleh minus).
 *  • `mutasi_obat_klinik` — kartu stok per klinik: masuk (+kedaluwarsa opsional), keluar_santri (otomatis dari kunjungan),
 *    keluar_karyawan (nama + keluhan singkat), penyesuaian (alasan wajib, ±), pindah (antar klinik, dua baris).
 *    Jumlah saja — tanpa jurnal.
 *  • `obat_kunjungan_klinik.id_obat` — obat dari persediaan (mengurangi stok); kosong = obat lain/bawaan santri.
 */
return new class extends Migration
{
    private const BARU = ['klinik-ikhwan', 'klinik-akhwat'];

    public function up(): void
    {
        Schema::create('obat_klinik', function (Blueprint $table) {
            $table->increments('id');
            $table->string('nama', 150);
            $table->string('satuan', 30);
            $table->text('keterangan')->nullable();
            $table->boolean('aktif')->default(true);
            $table->timestamps();
        });
        DB::statement('CREATE UNIQUE INDEX obat_klinik_nama_unik ON obat_klinik (lower(trim(nama)))');

        Schema::create('stok_obat_klinik', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('id_obat');
            $table->string('klinik', 10);
            $table->integer('stok')->default(0);
            $table->integer('stok_minimal')->default(0);
            $table->timestamps();
            $table->foreign('id_obat')->references('id')->on('obat_klinik')->cascadeOnDelete();
            $table->unique(['id_obat', 'klinik']);
        });
        DB::statement("ALTER TABLE stok_obat_klinik ADD CONSTRAINT stok_obat_klinik_klinik CHECK (klinik IN ('ikhwan', 'akhwat'))");
        DB::statement('ALTER TABLE stok_obat_klinik ADD CONSTRAINT stok_obat_klinik_tak_minus CHECK (stok >= 0)');

        Schema::create('mutasi_obat_klinik', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('id_obat');
            $table->string('klinik', 10);
            $table->date('tanggal');
            $table->enum('jenis', ['masuk', 'keluar_santri', 'keluar_karyawan', 'penyesuaian', 'pindah']);
            $table->integer('jumlah'); // + masuk, − keluar
            $table->integer('saldo_sesudah');
            $table->date('kedaluwarsa')->nullable();
            $table->unsignedInteger('id_kunjungan')->nullable();
            $table->string('nama_karyawan', 150)->nullable();
            $table->string('keluhan', 255)->nullable();
            $table->text('keterangan')->nullable();
            $table->unsignedInteger('dicatat_oleh')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->foreign('id_obat')->references('id')->on('obat_klinik');
            $table->foreign('id_kunjungan')->references('id')->on('kunjungan_klinik')->nullOnDelete();
            $table->foreign('dicatat_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
            $table->index(['klinik', 'id_obat', 'id']);
            $table->index(['klinik', 'jenis', 'tanggal']);
        });
        DB::statement("ALTER TABLE mutasi_obat_klinik ADD CONSTRAINT mutasi_obat_klinik_klinik CHECK (klinik IN ('ikhwan', 'akhwat'))");

        Schema::table('obat_kunjungan_klinik', function (Blueprint $table) {
            $table->unsignedInteger('id_obat')->nullable();
            $table->foreign('id_obat')->references('id')->on('obat_klinik')->nullOnDelete();
        });

        foreach (DB::table('hak_akses_modul')->where('kode_modul', 'klinik')->get() as $h) {
            foreach (self::BARU as $kode) {
                $baris = (array) $h;
                unset($baris['id']);
                DB::table('hak_akses_modul')->updateOrInsert(['id_pengguna' => $h->id_pengguna, 'kode_modul' => $kode],
                    array_diff_key($baris, array_flip(['id_pengguna', 'kode_modul'])) + ['kode_modul' => $kode]);
            }
        }
        DB::table('hak_akses_modul')->where('kode_modul', 'klinik')->delete();
    }

    public function down(): void
    {
        foreach (DB::table('hak_akses_modul')->where('kode_modul', 'klinik-ikhwan')->get() as $h) {
            $baris = (array) $h;
            unset($baris['id']);
            DB::table('hak_akses_modul')->updateOrInsert(['id_pengguna' => $h->id_pengguna, 'kode_modul' => 'klinik'],
                array_diff_key($baris, array_flip(['id_pengguna', 'kode_modul'])) + ['kode_modul' => 'klinik']);
        }
        DB::table('hak_akses_modul')->whereIn('kode_modul', self::BARU)->delete();
        Schema::table('obat_kunjungan_klinik', function (Blueprint $table) {
            $table->dropForeign(['id_obat']);
            $table->dropColumn('id_obat');
        });
        Schema::dropIfExists('mutasi_obat_klinik');
        Schema::dropIfExists('stok_obat_klinik');
        Schema::dropIfExists('obat_klinik');
    }
};
