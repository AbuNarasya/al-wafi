<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PPSB, 21 Des 2026 (keputusan user):
 *  • `aturan_berkas_pendaftaran` — tiap jenis berkas Wajib / Opsional / Tidak diminta, dibedakan untuk SANTRI BARU
 *    dan SANTRI PINDAHAN; diatur petugas di PPSB › Setting Awal › Berkas Pendaftaran (hak baru `berkas-pendaftaran`,
 *    disalin dari pemegang `jalur-pendaftaran`). Nilai awal = aturan lama, jadi tak ada yang berubah sebelum diatur.
 *  • `jalur_pendaftaran.pindahan` — calon di jalur ini dianggap santri pindahan. Ditandai otomatis untuk jalur
 *    yang namanya memuat "pindahan" (prod: 002 Pindahan, 007 Pindahan Anak Karyawan).
 *  • Surat pernyataan dicetak & bermaterai: `santri.pernyataan_cetak_diterima_pada/_oleh` dicentang petugas;
 *    `pengaturan_pendaftaran_portal.pernyataan_cetak_wajib` = saklar "wajib sebelum Siap Aktivasi" (bawaan MATI).
 */
return new class extends Migration
{
    private const BERKAS = [
        'ktp_ayah', 'ktp_ibu', 'ktp_wali', 'akta_kelahiran', 'kartu_keluarga', 'foto',
        'surat_keterangan_aktif', 'surat_keterangan_kelakuan_baik', 'rapot_terakhir',
        'surat_keterangan_sekolah', 'hasil_medcheck',
    ];

    private const WAJIB_LAMA = ['ktp_ayah', 'ktp_ibu', 'ktp_wali', 'akta_kelahiran', 'kartu_keluarga', 'foto',
        'surat_keterangan_sekolah', 'hasil_medcheck'];

    private const BERKAS_PINDAHAN = ['surat_keterangan_aktif', 'surat_keterangan_kelakuan_baik', 'rapot_terakhir'];

    public function up(): void
    {
        Schema::create('aturan_berkas_pendaftaran', function (Blueprint $t) {
            $t->increments('id');
            $t->string('jenis', 50);
            $t->string('kelompok_santri', 10); // baru | pindahan
            $t->string('aturan', 10);          // wajib | opsional | tidak
            $t->unsignedInteger('diubah_oleh')->nullable();
            $t->timestamps();
            $t->unique(['jenis', 'kelompok_santri']);
        });
        DB::statement("ALTER TABLE aturan_berkas_pendaftaran ADD CONSTRAINT aturan_berkas_kelompok_check CHECK (kelompok_santri IN ('baru','pindahan'))");
        DB::statement("ALTER TABLE aturan_berkas_pendaftaran ADD CONSTRAINT aturan_berkas_aturan_check CHECK (aturan IN ('wajib','opsional','tidak'))");

        $baris = [];
        foreach (['baru', 'pindahan'] as $kelompok) {
            foreach (self::BERKAS as $jenis) {
                $aturan = in_array($jenis, self::WAJIB_LAMA, true) ? 'wajib'
                    : (in_array($jenis, self::BERKAS_PINDAHAN, true) ? ($kelompok === 'pindahan' ? 'opsional' : 'tidak') : 'opsional');
                $baris[] = ['jenis' => $jenis, 'kelompok_santri' => $kelompok, 'aturan' => $aturan, 'created_at' => now(), 'updated_at' => now()];
            }
        }
        DB::table('aturan_berkas_pendaftaran')->insert($baris);

        Schema::table('jalur_pendaftaran', function (Blueprint $t) {
            $t->boolean('pindahan')->default(false)->after('bebas_uang_pangkal');
        });
        DB::table('jalur_pendaftaran')->where('nama', 'ilike', '%pindahan%')->update(['pindahan' => true]);

        Schema::table('santri', function (Blueprint $t) {
            $t->timestamp('pernyataan_cetak_diterima_pada')->nullable();
            $t->unsignedInteger('pernyataan_cetak_diterima_oleh')->nullable();
        });
        Schema::table('pengaturan_pendaftaran_portal', function (Blueprint $t) {
            $t->boolean('pernyataan_cetak_wajib')->default(false);
        });

        foreach (DB::table('hak_akses_modul')->where('kode_modul', 'jalur-pendaftaran')->get() as $h) {
            $isi = array_diff_key((array) $h, array_flip(['id', 'id_pengguna', 'kode_modul']));
            DB::table('hak_akses_modul')->updateOrInsert(['id_pengguna' => $h->id_pengguna, 'kode_modul' => 'berkas-pendaftaran'], $isi);
        }
    }

    public function down(): void
    {
        DB::table('hak_akses_modul')->where('kode_modul', 'berkas-pendaftaran')->delete();
        Schema::table('pengaturan_pendaftaran_portal', fn (Blueprint $t) => $t->dropColumn('pernyataan_cetak_wajib'));
        Schema::table('santri', fn (Blueprint $t) => $t->dropColumn(['pernyataan_cetak_diterima_pada', 'pernyataan_cetak_diterima_oleh']));
        Schema::table('jalur_pendaftaran', fn (Blueprint $t) => $t->dropColumn('pindahan'));
        Schema::dropIfExists('aturan_berkas_pendaftaran');
    }
};
