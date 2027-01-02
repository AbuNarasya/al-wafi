<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * REKONSILIASI REKENING KORAN & KAS MASUK BELUM TERIDENTIFIKASI (rancangan disetujui user 2 Jan 2027).
 *
 *  • `rekening_koran` — satu berkas yang diunggah; `rekening_koran_baris` — barisnya. Baris MILIK REKENING, bukan milik
 *    berkas: berkas yang tanggalnya bertumpuk tak melahirkan baris kembar. Satu nomor FT bisa muncul lebih dari sekali
 *    (transfer + biayanya), maka kuncinya FT + arah + jumlah + urutan.
 *  • `kas_belum_jelas` — uang masuk yang pemiliknya belum diketahui (D Bank / K akun penampungnya).
 *    `mutasi_kas_belum_jelas` — pemindahannya ke pemilik; satu uang masuk bisa dibagi ke beberapa tujuan.
 *  • Hak dua modul baru disalin dari Pindah Buku, karena impor rekening koran VA BSI tadinya memakai hak itu.
 */
return new class extends Migration
{
    private const MODUL = ['rekening-koran', 'kas-belum-jelas'];

    public function up(): void
    {
        Schema::create('rekening_koran', function (Blueprint $t) {
            $t->increments('id');
            $t->string('kode_rekening');
            $t->string('no_rekening', 40);
            $t->string('nama_pemilik', 150)->nullable();
            $t->date('dari');
            $t->date('sampai');
            $t->decimal('saldo_awal', 18, 2)->nullable();
            $t->decimal('saldo_akhir', 18, 2)->nullable();
            $t->string('nama_berkas')->nullable();
            $t->unsignedInteger('diunggah_oleh')->nullable();
            $t->timestamps();
            $t->foreign('kode_rekening')->references('kode_coa')->on('bank_accounts');
            $t->foreign('diunggah_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
            $t->index(['kode_rekening', 'sampai']);
        });

        Schema::create('rekening_koran_baris', function (Blueprint $t) {
            $t->increments('id');
            $t->unsignedInteger('id_koran');
            $t->string('kode_rekening');
            $t->dateTime('waktu');
            $t->string('ft', 60);
            $t->string('arah', 6);
            $t->decimal('jumlah', 18, 2);
            $t->unsignedSmallInteger('ke')->default(1);
            $t->decimal('saldo', 18, 2)->nullable();
            $t->text('keterangan');
            $t->string('status', 10)->default('menunggu');
            $t->string('perlakuan', 20)->nullable();   // ditandai staf selagi menunggu, atau hasil akhirnya saat selesai
            $t->string('catatan')->nullable();
            $t->jsonb('entry_ids')->default('[]');     // jurnal ERP pasangannya
            $t->unsignedInteger('diproses_oleh')->nullable();
            $t->timestamp('diproses_pada')->nullable();
            $t->timestamps();
            $t->foreign('id_koran')->references('id')->on('rekening_koran')->cascadeOnDelete();
            $t->foreign('kode_rekening')->references('kode_coa')->on('bank_accounts');
            $t->foreign('diproses_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
            $t->unique(['kode_rekening', 'ft', 'arah', 'jumlah', 'ke'], 'rekening_koran_baris_sekali');
            $t->index(['kode_rekening', 'waktu']);
        });
        DB::statement("ALTER TABLE rekening_koran_baris ADD CONSTRAINT rekening_koran_baris_arah CHECK (arah IN ('masuk','keluar'))");
        DB::statement("ALTER TABLE rekening_koran_baris ADD CONSTRAINT rekening_koran_baris_status CHECK (status IN ('menunggu','selesai'))");

        Schema::create('kas_belum_jelas', function (Blueprint $t) {
            $t->increments('id');
            $t->string('nomor', 30)->unique();
            $t->date('tanggal');
            $t->string('kode_rekening');
            $t->string('kode_coa_penampung');          // akun saat dicatat; menggantinya di setelan tak mengubah yang lama
            $t->decimal('nominal', 18, 2);
            $t->decimal('sisa', 18, 2);
            $t->string('pengirim', 200)->nullable();
            $t->text('keterangan')->nullable();
            $t->string('ft_bank', 60)->nullable();
            $t->string('status', 10)->default('aktif');
            $t->string('alasan_void')->nullable();
            $t->unsignedInteger('journal_entry_id')->nullable();
            $t->unsignedInteger('dicatat_oleh')->nullable();
            $t->timestamps();
            $t->foreign('kode_rekening')->references('kode_coa')->on('bank_accounts');
            $t->foreign('kode_coa_penampung')->references('kode_coa')->on('coa_detail');
            $t->foreign('dicatat_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
        });
        DB::statement("ALTER TABLE kas_belum_jelas ADD CONSTRAINT kas_belum_jelas_status CHECK (status IN ('aktif','void'))");
        DB::statement('ALTER TABLE kas_belum_jelas ADD CONSTRAINT kas_belum_jelas_sisa CHECK (sisa >= 0 AND sisa <= nominal)');

        Schema::create('mutasi_kas_belum_jelas', function (Blueprint $t) {
            $t->increments('id');
            $t->unsignedInteger('id_kas');
            $t->string('nomor', 30)->unique();
            $t->date('tanggal');
            $t->string('tujuan', 12);
            $t->decimal('nominal', 18, 2);
            $t->string('uraian', 255);                 // "SPP Januari — Fulan": tujuan yang dibaca manusia
            $t->string('catatan', 255)->nullable();
            $t->string('ref_jenis', 30)->nullable();   // PembayaranSantri | KelompokBayar | MutasiDompet | Donasi
            $t->string('ref_id', 60)->nullable();
            $t->jsonb('entry_ids')->default('[]');
            $t->string('status', 10)->default('aktif');
            $t->string('alasan_void')->nullable();
            $t->unsignedInteger('dicatat_oleh')->nullable();
            $t->timestamps();
            $t->foreign('id_kas')->references('id')->on('kas_belum_jelas')->cascadeOnDelete();
            $t->foreign('dicatat_oleh')->references('id_pengguna')->on('users')->nullOnDelete();
        });
        DB::statement("ALTER TABLE mutasi_kas_belum_jelas ADD CONSTRAINT mutasi_kas_belum_jelas_tujuan CHECK (tujuan IN ('tagihan','dompet','donasi','akun','kembali','bukti'))");
        DB::statement("ALTER TABLE mutasi_kas_belum_jelas ADD CONSTRAINT mutasi_kas_belum_jelas_status CHECK (status IN ('aktif','void'))");

        Schema::table('company_settings', function (Blueprint $t) {
            $t->string('kode_coa_kas_belum_jelas')->nullable();
            $t->foreign('kode_coa_kas_belum_jelas')->references('kode_coa')->on('coa_detail')->nullOnDelete();
        });
        // Akun yang sudah dibuat user di produksi; instans lain memilihnya di layar modulnya.
        $akun = DB::table('coa_detail')->where('kode_coa', 'like', '2%')->where('status', 'aktif')
            ->where('nama_coa', 'ilike', '%belum teridentifikasi%')->orderBy('kode_coa')->value('kode_coa');
        if ($akun) {
            DB::table('company_settings')->update(['kode_coa_kas_belum_jelas' => $akun]);
        }

        foreach (DB::table('hak_akses_modul')->where('kode_modul', 'book-transfer')->get() as $h) {
            foreach (self::MODUL as $m) {
                DB::table('hak_akses_modul')->insertOrIgnore(['id_pengguna' => $h->id_pengguna, 'kode_modul' => $m, 'lihat' => $h->lihat,
                    'buat' => $h->buat, 'ubah' => $h->buat, 'hapus' => $h->hapus, 'menu' => $h->menu]);
            }
        }
    }

    public function down(): void
    {
        DB::table('hak_akses_modul')->whereIn('kode_modul', self::MODUL)->delete();
        Schema::table('company_settings', function (Blueprint $t) {
            $t->dropForeign(['kode_coa_kas_belum_jelas']);
            $t->dropColumn('kode_coa_kas_belum_jelas');
        });
        Schema::dropIfExists('mutasi_kas_belum_jelas');
        Schema::dropIfExists('kas_belum_jelas');
        Schema::dropIfExists('rekening_koran_baris');
        Schema::dropIfExists('rekening_koran');
    }
};
