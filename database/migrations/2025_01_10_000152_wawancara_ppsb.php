<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * WAWANCARA & OBSERVASI PPSB (21 Des 2026, keputusan user) — pindahan dari daftar.al-wafi.sch.id.
 *
 *  • Template (PPSB › Setting Awal › Template Wawancara, hak `template-wawancara`): bagian → pertanyaan, tipe
 *    teks / skala / pilihan (+ isian tindak lanjut "jika ya…"), berlaku per jenjang. 4 template lama disalin dari
 *    database/data/template-wawancara-awal.json. Template yang sudah dipakai sesi tak bisa diubah — diduplikat.
 *  • Sesi (PPSB › Proses Seleksi › Wawancara, hak `wawancara-ppsb`): calon + template + pewawancara (nama tertulis,
 *    dipilih PPSB) + jadwal. Pewawancara TANPA akun ERP: memindai QR yang hanya tampil di layar staf, dan link-nya
 *    TERIKAT ke HP pertama yang memindai (`perangkat_hash`). Selesai = link terkunci.
 *  • Hasilnya rahasia: tak tampil di portal wali, tak dikirim ke ISE.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('template_wawancara', function (Blueprint $t) {
            $t->id();
            $t->string('nama', 150);
            $t->string('jenis', 20); // orang_tua | calon | observasi
            $t->string('judul_cetak', 200)->nullable();
            $t->string('penanda', 50)->default('Pewawancara'); // label tanda tangan di cetakan
            $t->text('petunjuk')->nullable(); // satu butir per baris
            $t->boolean('aktif')->default(true);
            $t->unsignedInteger('dibuat_oleh')->nullable();
            $t->unsignedInteger('diubah_oleh')->nullable();
            $t->timestamps();
        });
        DB::statement("ALTER TABLE template_wawancara ADD CONSTRAINT template_wawancara_jenis_check CHECK (jenis IN ('orang_tua','calon','observasi'))");

        Schema::create('template_wawancara_jenjang', function (Blueprint $t) {
            $t->foreignId('id_template')->constrained('template_wawancara')->cascadeOnDelete();
            $t->string('kode_jenjang');
            $t->foreign('kode_jenjang')->references('kode')->on('jenjang');
            $t->primary(['id_template', 'kode_jenjang']);
        });

        Schema::create('template_wawancara_bagian', function (Blueprint $t) {
            $t->id();
            $t->foreignId('id_template')->constrained('template_wawancara')->cascadeOnDelete();
            $t->unsignedSmallInteger('urutan');
            $t->string('nama', 200);
        });

        Schema::create('template_wawancara_pertanyaan', function (Blueprint $t) {
            $t->id();
            $t->foreignId('id_bagian')->constrained('template_wawancara_bagian')->cascadeOnDelete();
            $t->unsignedSmallInteger('urutan');
            $t->string('sub_aspek', 150)->nullable();
            $t->text('teks');
            $t->text('penjelasan')->nullable(); // tujuan / indikator untuk pewawancara
            $t->string('tipe', 10); // teks | skala | pilihan
            $t->json('opsi')->nullable(); // label kolom; posisi kosong dipertahankan untuk cetak
            $t->text('tindak_lanjut')->nullable(); // isian lanjutan, mis. "Jika ya, sebutkan…"
            $t->boolean('wajib')->default(false);
        });
        DB::statement("ALTER TABLE template_wawancara_pertanyaan ADD CONSTRAINT template_wawancara_pertanyaan_tipe_check CHECK (tipe IN ('teks','skala','pilihan'))");

        Schema::create('sesi_wawancara', function (Blueprint $t) {
            $t->id();
            $t->foreignId('id_santri')->constrained('santri')->cascadeOnDelete();
            $t->foreignId('id_template')->constrained('template_wawancara');
            $t->string('pewawancara_nama', 150);
            $t->string('kode_karyawan')->nullable();
            $t->foreign('kode_karyawan')->references('kode')->on('karyawan')->nullOnDelete();
            $t->timestamp('jadwal')->nullable();
            $t->string('tempat', 150)->nullable();
            $t->string('status', 12)->default('belum'); // belum | selesai | dibatalkan
            $t->string('rekomendasi', 25)->nullable(); // direkomendasikan | tidak_direkomendasikan
            $t->text('catatan_hasil')->nullable();
            $t->string('token_hash', 64)->nullable()->unique();
            $t->text('token_enkripsi')->nullable();
            $t->string('perangkat_hash', 64)->nullable();
            $t->timestamp('terikat_pada')->nullable();
            $t->timestamp('dibuka_terakhir')->nullable();
            $t->timestamp('berlaku_sampai')->nullable();
            $t->timestamp('selesai_pada')->nullable();
            $t->unsignedInteger('dibuat_oleh')->nullable();
            $t->timestamps();
            $t->index(['id_santri', 'status']);
        });
        DB::statement("ALTER TABLE sesi_wawancara ADD CONSTRAINT sesi_wawancara_status_check CHECK (status IN ('belum','selesai','dibatalkan'))");
        DB::statement("ALTER TABLE sesi_wawancara ADD CONSTRAINT sesi_wawancara_rekomendasi_check CHECK (rekomendasi IS NULL OR rekomendasi IN ('direkomendasikan','tidak_direkomendasikan'))");

        Schema::create('jawaban_wawancara', function (Blueprint $t) {
            $t->id();
            $t->foreignId('id_sesi')->constrained('sesi_wawancara')->cascadeOnDelete();
            $t->foreignId('id_pertanyaan')->constrained('template_wawancara_pertanyaan');
            $t->text('jawaban')->nullable();
            $t->text('tindak_lanjut')->nullable();
            $t->text('keterangan')->nullable();
            $t->timestamps();
            $t->unique(['id_sesi', 'id_pertanyaan']);
        });

        $this->salinTemplateLama();

        // Hak baru (keputusan user): template disalin dari pemegang Jalur Pendaftaran (pengatur Setting Awal PPSB),
        // sesi wawancara dari pemegang Jadwal Ujian Seleksi (panitia seleksi).
        foreach (['template-wawancara' => 'jalur-pendaftaran', 'wawancara-ppsb' => 'jadwal-ujian'] as $modul => $sumber) {
            foreach (DB::table('hak_akses_modul')->where('kode_modul', $sumber)->get() as $h) {
                $isi = array_diff_key((array) $h, array_flip(['id', 'id_pengguna', 'kode_modul']));
                DB::table('hak_akses_modul')->updateOrInsert(['id_pengguna' => $h->id_pengguna, 'kode_modul' => $modul], $isi);
            }
        }
    }

    /** 4 template dari daftar.al-wafi.sch.id (disalin 21 Des 2026). Jenjang dicocokkan lewat NAMA jenjang. */
    private function salinTemplateLama(): void
    {
        $berkas = database_path('data/template-wawancara-awal.json');
        if (! is_file($berkas)) {
            return;
        }
        $jenjang = DB::table('jenjang')->pluck('kode', 'nama')->mapWithKeys(fn ($k, $n) => [mb_strtoupper(trim($n)) => $k]);
        foreach (json_decode(file_get_contents($berkas), true) as $tpl) {
            $id = DB::table('template_wawancara')->insertGetId([
                'nama' => $tpl['nama'], 'jenis' => $tpl['jenis'], 'judul_cetak' => $tpl['judul_cetak'],
                'penanda' => $tpl['penanda'], 'petunjuk' => implode("\n", $tpl['petunjuk']),
                'aktif' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach (explode('/', $tpl['jenjang_label']) as $nama) {
                if ($kode = $jenjang[mb_strtoupper(trim($nama))] ?? null) {
                    DB::table('template_wawancara_jenjang')->insert(['id_template' => $id, 'kode_jenjang' => $kode]);
                }
            }
            foreach ($tpl['bagian'] as $i => $b) {
                $idBagian = DB::table('template_wawancara_bagian')->insertGetId(['id_template' => $id, 'urutan' => $i + 1, 'nama' => $b['nama']]);
                foreach ($b['pertanyaan'] as $j => $p) {
                    DB::table('template_wawancara_pertanyaan')->insert([
                        'id_bagian' => $idBagian, 'urutan' => $j + 1, 'sub_aspek' => $p['sub_aspek'], 'teks' => $p['teks'],
                        'penjelasan' => $p['penjelasan'], 'tipe' => $p['tipe'],
                        'opsi' => $p['tipe'] === 'teks' ? null : json_encode($p['opsi'], JSON_UNESCAPED_UNICODE),
                        'tindak_lanjut' => $p['tindak_lanjut'], 'wajib' => $p['wajib'],
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        DB::table('hak_akses_modul')->whereIn('kode_modul', ['template-wawancara', 'wawancara-ppsb'])->delete();
        Schema::dropIfExists('jawaban_wawancara');
        Schema::dropIfExists('sesi_wawancara');
        Schema::dropIfExists('template_wawancara_pertanyaan');
        Schema::dropIfExists('template_wawancara_bagian');
        Schema::dropIfExists('template_wawancara_jenjang');
        Schema::dropIfExists('template_wawancara');
    }
};
