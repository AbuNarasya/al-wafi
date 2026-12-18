<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PROGRAM DONASI (permintaan user 18 Des 2026) — grup menu baru LAIN-LAIN.
 *
 *  • `program_donasi` — satu baris per program. Jenis `umum` (selalu terbuka, tanpa target/laporan) atau
 *    `spesifik` (target, pencapaian, laporan penggunaan). Program spesifik memiliki satu DANA TERIKAT
 *    (`kode_dana`) supaya pencapaian & penggunaannya dibaca dari buku besar, bukan diketik tangan.
 *  • `donasi` — riwayat donasi wali dari portal (VA DOKU atau Dompet Wali). Donasi tunai/transfer yang
 *    dicatat staf lewat Kas Masuk ikut terhitung di pencapaian (lewat jurnal), tapi tak punya baris di sini.
 *  • `kabar_penggunaan_donasi` — rincian penggunaan yang ditulis staf untuk dibaca wali.
 *  • Akun: donasi umum → `kode_coa_donasi_umum` (Infaq dan Sedekah), donasi spesifik → `kode_coa_donasi_spesifik`
 *    (Titipan Donasi Spesifik) — keputusan user. Keduanya dipilih di layar Program Donasi › Pengaturan Akun.
 *  • `wali.donasi_dilihat_pada` — tanda lonceng di menu Donasi portal bila ada program spesifik yang terbit sesudahnya.
 *  • transaksi_gateway & mutasi_dompet mendapat jenis `donasi`.
 *  • Hak `program-donasi` disalin dari pemegang hak `dana` (Dana Terikat).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('program_donasi', function (Blueprint $t) {
            $t->id();
            $t->string('judul', 150);
            $t->string('jenis', 10); // umum | spesifik
            $t->text('deskripsi')->nullable();
            $t->string('gambar_path')->nullable();
            $t->decimal('target', 18, 2)->nullable();
            $t->date('tanggal_mulai')->nullable();
            $t->date('tanggal_selesai')->nullable();
            $t->string('status', 10)->default('draf'); // draf | aktif | selesai
            $t->string('kode_dana')->nullable()->unique();
            $t->timestamp('diterbitkan_pada')->nullable();
            $t->integer('urutan')->default(0);
            $t->timestamps();

            $t->foreign('kode_dana')->references('kode_dana')->on('dana')->restrictOnDelete();
            $t->index(['status', 'jenis']);
        });
        DB::statement("ALTER TABLE program_donasi ADD CONSTRAINT program_donasi_jenis_check CHECK (jenis IN ('umum','spesifik'))");
        DB::statement("ALTER TABLE program_donasi ADD CONSTRAINT program_donasi_status_check CHECK (status IN ('draf','aktif','selesai'))");
        // Program spesifik WAJIB punya dana; donasi umum tak pernah.
        DB::statement("ALTER TABLE program_donasi ADD CONSTRAINT program_donasi_dana_check CHECK ((jenis = 'spesifik') = (kode_dana IS NOT NULL))");
        // Hanya SATU program donasi umum.
        DB::statement("CREATE UNIQUE INDEX program_donasi_satu_umum ON program_donasi (jenis) WHERE jenis = 'umum'");

        Schema::create('kabar_penggunaan_donasi', function (Blueprint $t) {
            $t->id();
            $t->foreignId('id_program')->constrained('program_donasi')->cascadeOnDelete();
            $t->date('tanggal');
            $t->string('uraian', 255);
            $t->decimal('nominal', 18, 2)->default(0);
            $t->string('foto_path')->nullable();
            $t->unsignedInteger('dicatat_oleh')->nullable();
            $t->timestamps();
        });

        Schema::create('donasi', function (Blueprint $t) {
            $t->id();
            $t->string('nomor', 40)->unique();
            $t->foreignId('id_program')->constrained('program_donasi')->restrictOnDelete();
            $t->unsignedInteger('id_wali');
            $t->string('peran', 10);
            $t->decimal('nominal', 18, 2);
            $t->string('metode', 10); // va | dompet
            $t->date('tanggal');
            $t->unsignedInteger('id_transaksi_gateway')->nullable();
            $t->unsignedInteger('id_mutasi')->nullable();
            $t->unsignedInteger('journal_entry_id')->nullable();
            $t->timestamps();

            $t->foreign('id_wali')->references('id')->on('wali')->restrictOnDelete();
            $t->index(['id_wali', 'tanggal']);
        });
        DB::statement("ALTER TABLE donasi ADD CONSTRAINT donasi_metode_check CHECK (metode IN ('va','dompet'))");

        Schema::table('wali', fn (Blueprint $t) => $t->timestamp('donasi_dilihat_pada')->nullable());

        Schema::table('company_settings', function (Blueprint $t) {
            $t->string('kode_coa_donasi_umum')->nullable();
            $t->string('kode_coa_donasi_spesifik')->nullable();
        });

        Schema::table('transaksi_gateway', fn (Blueprint $t) => $t->foreignId('id_program_donasi')->nullable()->constrained('program_donasi')->restrictOnDelete());
        DB::statement('ALTER TABLE transaksi_gateway DROP CONSTRAINT IF EXISTS transaksi_midtrans_jenis_check');
        DB::statement("ALTER TABLE transaksi_gateway ADD CONSTRAINT transaksi_midtrans_jenis_check CHECK (jenis IN ('isi_dompet','bayar_tagihan','bayar_kelompok','donasi'))");
        DB::statement("ALTER TABLE transaksi_gateway ADD CONSTRAINT transaksi_gateway_donasi_check CHECK ((jenis = 'donasi') = (id_program_donasi IS NOT NULL))");

        DB::statement('ALTER TABLE mutasi_dompet DROP CONSTRAINT IF EXISTS mutasi_dompet_jenis_check');
        DB::statement("ALTER TABLE mutasi_dompet ADD CONSTRAINT mutasi_dompet_jenis_check CHECK (jenis IN ('topup','distribusi_keluar','distribusi_masuk','tabung_keluar','tabung_masuk','bayar_tagihan','jajan','tarik','donasi'))");

        // Donasi umum: satu baris tetap, langsung terbuka.
        DB::table('program_donasi')->insert([
            'judul' => 'Infaq & Sedekah Umum', 'jenis' => 'umum', 'status' => 'aktif',
            'deskripsi' => 'Infaq dan sedekah untuk kebutuhan pesantren secara umum. Selalu terbuka.',
            'diterbitkan_pada' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        // Akun bawaan dari COA yang sudah ada (cocok nama). Kosong bila belum ada — dipilih di layar.
        if (DB::table('company_settings')->exists()) {
            $umum = DB::table('coa_detail')->where(fn ($q) => $q->where('nama_coa', 'ilike', '%infaq%sedekah%')
                ->orWhere('nama_coa', 'ilike', '%infak%sedekah%'))->orderBy('kode_coa')->value('kode_coa');
            $spesifik = DB::table('coa_detail')->where('nama_coa', 'ilike', '%titipan%donasi%')->orderBy('kode_coa')->value('kode_coa');
            DB::table('company_settings')->update(['kode_coa_donasi_umum' => $umum, 'kode_coa_donasi_spesifik' => $spesifik]);
        }

        foreach (DB::table('hak_akses_modul')->where('kode_modul', 'dana')->get() as $h) {
            $baris = (array) $h;
            unset($baris['id']);
            DB::table('hak_akses_modul')->updateOrInsert(['id_pengguna' => $h->id_pengguna, 'kode_modul' => 'program-donasi'],
                array_diff_key($baris, array_flip(['id_pengguna', 'kode_modul'])) + ['kode_modul' => 'program-donasi']);
        }
    }

    public function down(): void
    {
        DB::table('hak_akses_modul')->where('kode_modul', 'program-donasi')->delete();
        DB::statement('ALTER TABLE mutasi_dompet DROP CONSTRAINT IF EXISTS mutasi_dompet_jenis_check');
        DB::statement("ALTER TABLE mutasi_dompet ADD CONSTRAINT mutasi_dompet_jenis_check CHECK (jenis IN ('topup','distribusi_keluar','distribusi_masuk','tabung_keluar','tabung_masuk','bayar_tagihan','jajan','tarik'))");
        DB::statement('ALTER TABLE transaksi_gateway DROP CONSTRAINT IF EXISTS transaksi_gateway_donasi_check');
        DB::statement('ALTER TABLE transaksi_gateway DROP CONSTRAINT IF EXISTS transaksi_midtrans_jenis_check');
        DB::statement("ALTER TABLE transaksi_gateway ADD CONSTRAINT transaksi_midtrans_jenis_check CHECK (jenis IN ('isi_dompet','bayar_tagihan','bayar_kelompok'))");
        Schema::table('transaksi_gateway', fn (Blueprint $t) => $t->dropConstrainedForeignId('id_program_donasi'));
        Schema::table('company_settings', fn (Blueprint $t) => $t->dropColumn(['kode_coa_donasi_umum', 'kode_coa_donasi_spesifik']));
        Schema::table('wali', fn (Blueprint $t) => $t->dropColumn('donasi_dilihat_pada'));
        Schema::dropIfExists('donasi');
        Schema::dropIfExists('kabar_penggunaan_donasi');
        Schema::dropIfExists('program_donasi');
    }
};
