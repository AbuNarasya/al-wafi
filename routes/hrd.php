<?php

use App\Http\Controllers\Hrd\AturanBpjsController;
use App\Http\Controllers\Hrd\AturanPajakController;
use App\Http\Controllers\Hrd\BpjsKaryawanController;
use App\Http\Controllers\Hrd\BrankasController;
use App\Http\Controllers\Hrd\DaycareController;
use App\Http\Controllers\Hrd\GajiKaryawanController;
use App\Http\Controllers\Hrd\JabatanController;
use App\Http\Controllers\Hrd\KomponenGajiController;
use App\Http\Controllers\Hrd\LaporanGajiController;
use App\Http\Controllers\Hrd\LowonganController;
use App\Http\Controllers\Hrd\PelamarController;
use App\Http\Controllers\Hrd\PembayaranGajiController;
use App\Http\Controllers\Hrd\PengalihanController;
use App\Http\Controllers\Hrd\PenggajianController;
use App\Http\Controllers\Hrd\PenilaianPelamarController;
use App\Http\Controllers\Hrd\PenundaanPotonganController;
use App\Http\Controllers\Hrd\PersetujuanGajiController;
use App\Http\Controllers\Hrd\PiutangKaryawanController;
use App\Http\Controllers\Hrd\AbsensiController;
use App\Http\Controllers\Hrd\AturanAbsensiController;
use App\Http\Controllers\Hrd\IzinController;
use App\Http\Controllers\Hrd\MesinAbsensiController;
use App\Http\Controllers\Hrd\PolaKerjaController;
use App\Http\Controllers\Hrd\PotonganKaryawanController;
use App\Http\Controllers\Hrd\ProfilKaryawanController;
use App\Http\Controllers\Hrd\SetoranGajiController;
use App\Http\Controllers\Hrd\SimulasiPph21Controller;
use App\Http\Controllers\Hrd\SlipEmailController;
use App\Http\Controllers\Hrd\TarifKomponenController;
use App\Http\Controllers\Hrd\TemplatGajiController;
use Illuminate\Support\Facades\Route;

/*
| Rute modul HRD (cabang fitur/hrd — rencana di docs/rencana-modul-hrd.md). Dimuat dari routes/web.php
| di dalam grup `auth`. Seluruhnya 404 selama HRD_AKTIF mati (Instans::modulHidup menutup modul hrd-*).
| Halaman DATA GAJI kelak memakai ->middleware('brankas.hrd'): hanya pemegang yang brankasnya terbuka.
*/

Route::prefix('hrd/brankas')->name('hrd.brankas.')->controller(BrankasController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/siapkan', 'siapkan')->name('siapkan')->middleware('throttle:5,1');
    Route::post('/daftar', 'daftar')->name('daftar')->middleware('throttle:5,1');
    Route::post('/pemeliharaan', 'ajukanPemeliharaan')->name('pemeliharaan')->middleware('throttle:5,1');
    Route::post('/buka', 'buka')->name('buka')->middleware('throttle:10,1');
    Route::post('/kunci', 'kunci')->name('kunci');
    Route::post('/pemegang/{id}/setujui', 'setujui')->name('setujui')->whereNumber('id');
    Route::post('/pemegang/{id}/tolak', 'tolak')->name('tolak')->whereNumber('id');
    Route::post('/pemegang/{id}/cabut', 'cabut')->name('cabut')->whereNumber('id');
    Route::post('/ganti-sandi', 'gantiSandi')->name('ganti_sandi')->middleware('throttle:5,1');
    Route::post('/ganti-kode-cadangan', 'gantiKodeCadangan')->name('ganti_cadangan')->middleware('throttle:5,1');
    Route::post('/rotasi', 'rotasi')->name('rotasi')->middleware('throttle:3,1');
    Route::get('/pulihkan', 'formPulihkan')->name('pulihkan.form');
    Route::post('/pulihkan', 'pulihkan')->name('pulihkan')->middleware('throttle:5,1');
});

// ── Lanjutan tahap A: profil karyawan, jabatan, kontrak ─────────────────
Route::prefix('hrd/karyawan/{kode}/profil')->name('hrd.profil.')->controller(ProfilKaryawanController::class)->group(function () {
    $bagian = array_keys(\App\Services\Hrd\ProfilKaryawan::BAGIAN);
    Route::get('/', 'show')->name('show')->middleware('hakakses:hrd-kepegawaian,lihat');
    Route::put('/biodata', 'simpanBiodata')->name('biodata')->middleware('hakakses:hrd-kepegawaian,ubah');
    Route::post('/keluar', 'keluar')->name('keluar')->middleware('hakakses:hrd-kepegawaian,ubah');
    Route::delete('/keluar', 'batalKeluar')->name('keluar.batal')->middleware('hakakses:hrd-kepegawaian,ubah');
    Route::post('/{bagian}', 'store')->name('store')->whereIn('bagian', $bagian)->middleware('hakakses:hrd-kepegawaian,buat');
    Route::put('/{bagian}/{id}', 'update')->name('update')->whereIn('bagian', $bagian)->whereNumber('id')->middleware('hakakses:hrd-kepegawaian,ubah');
    Route::delete('/{bagian}/{id}', 'destroy')->name('destroy')->whereIn('bagian', $bagian)->whereNumber('id')->middleware('hakakses:hrd-kepegawaian,hapus');
});
Route::get('hrd/dokumen-karyawan/{id}', [ProfilKaryawanController::class, 'berkas'])->name('hrd.dokumen.berkas')
    ->whereNumber('id')->middleware('hakakses:hrd-kepegawaian,lihat');
Route::get('hrd/kontrak', [JabatanController::class, 'kontrak'])->name('hrd.kontrak.index')->middleware('hakakses:hrd-kepegawaian,lihat');
Route::prefix('hrd/jabatan')->name('hrd.jabatan.')->controller(JabatanController::class)->group(function () {
    Route::get('/', 'index')->name('index')->middleware('hakakses:hrd-kepegawaian,lihat');
    Route::post('/', 'store')->name('store')->middleware('hakakses:hrd-kepegawaian,buat');
    Route::put('/{id}', 'update')->name('update')->whereNumber('id')->middleware('hakakses:hrd-kepegawaian,ubah');
    Route::delete('/{id}', 'destroy')->name('destroy')->whereNumber('id')->middleware('hakakses:hrd-kepegawaian,hapus');
});

// ── Lanjutan tahap F: rekrutmen (formulir publiknya di routes/web.php, /karir) ──
Route::prefix('hrd/lowongan')->name('hrd.lowongan.')->controller(LowonganController::class)->group(function () {
    Route::get('/', 'index')->name('index')->middleware('hakakses:hrd-rekrutmen,lihat');
    Route::get('/create', 'create')->name('create')->middleware('hakakses:hrd-rekrutmen,buat');
    Route::post('/', 'store')->name('store')->middleware('hakakses:hrd-rekrutmen,buat');
    Route::get('/{id}', 'show')->name('show')->whereNumber('id')->middleware('hakakses:hrd-rekrutmen,lihat');
    Route::get('/{id}/edit', 'edit')->name('edit')->whereNumber('id')->middleware('hakakses:hrd-rekrutmen,ubah');
    Route::put('/{id}', 'update')->name('update')->whereNumber('id')->middleware('hakakses:hrd-rekrutmen,ubah');
    Route::delete('/{id}', 'destroy')->name('destroy')->whereNumber('id')->middleware('hakakses:hrd-rekrutmen,hapus');
    Route::post('/{id}/{aksi}', 'aksi')->name('aksi')->whereNumber('id')->whereIn('aksi', ['ajukan', 'tarik', 'tutup', 'buka-lagi'])
        ->middleware('hakakses:hrd-rekrutmen,ubah');
    Route::post('/{id}/pindah', 'pindah')->name('pindah')->whereNumber('id')->middleware('hakakses:hrd-rekrutmen,ubah');
});
Route::get('hrd/persetujuan-lowongan', [LowonganController::class, 'persetujuan'])->name('hrd.setuju_lowongan.index')->middleware('hakakses:hrd-setuju-lowongan,lihat');
Route::post('hrd/persetujuan-lowongan/{id}', [LowonganController::class, 'putuskan'])->name('hrd.setuju_lowongan.putuskan')
    ->whereNumber('id')->middleware('hakakses:hrd-setuju-lowongan,ubah');
Route::name('hrd.pelamar.')->controller(PelamarController::class)->group(function () {
    Route::get('hrd/lowongan/{lowongan}/pelamar/create', 'create')->name('create')->whereNumber('lowongan')->middleware('hakakses:hrd-rekrutmen,buat');
    Route::post('hrd/lowongan/{lowongan}/pelamar', 'store')->name('store')->whereNumber('lowongan')->middleware('hakakses:hrd-rekrutmen,buat');
    Route::prefix('hrd/pelamar/{id}')->whereNumber('id')->group(function () {
        Route::get('/', 'show')->name('show')->middleware('hakakses:hrd-rekrutmen,lihat');
        Route::get('/edit', 'edit')->name('edit')->middleware('hakakses:hrd-rekrutmen,ubah');
        Route::put('/', 'update')->name('update')->middleware('hakakses:hrd-rekrutmen,ubah');
        Route::delete('/', 'destroy')->name('destroy')->middleware('hakakses:hrd-rekrutmen,hapus');
        Route::post('/tahap', 'tahap')->name('tahap')->middleware('hakakses:hrd-rekrutmen,ubah');
        Route::post('/penawaran', 'penawaran')->name('penawaran')->middleware('hakakses:hrd-rekrutmen,ubah');
        Route::post('/penawaran/gaji', 'gaji')->name('gaji')->middleware(['hakakses:hrd-rekrutmen,ubah', 'brankas.hrd']);
        // Membuat data karyawan → perlu juga hak menambah karyawan.
        Route::post('/karyawan', 'jadikanKaryawan')->name('karyawan')->middleware(['hakakses:hrd-rekrutmen,ubah', 'hakakses:karyawan,buat']);
        Route::post('/berkas', 'unggah')->name('unggah')->middleware('hakakses:hrd-rekrutmen,ubah');
        Route::get('/berkas/{berkas}', 'berkas')->name('berkas')->whereNumber('berkas')->middleware('hakakses:hrd-rekrutmen,lihat');
        Route::delete('/berkas/{berkas}', 'hapusBerkas')->name('berkas.hapus')->whereNumber('berkas')->middleware('hakakses:hrd-rekrutmen,ubah');
    });
});
Route::prefix('hrd/penilaian-pelamar')->name('hrd.nilai_pelamar.')->controller(PenilaianPelamarController::class)->group(function () {
    Route::get('/', 'index')->name('index')->middleware('hakakses:hrd-nilai-pelamar,lihat');
    Route::get('/{id}', 'show')->name('show')->whereNumber('id')->middleware('hakakses:hrd-nilai-pelamar,lihat');
    Route::post('/{id}', 'simpan')->name('simpan')->whereNumber('id')->middleware('hakakses:hrd-nilai-pelamar,buat');
    Route::get('/{id}/berkas/{berkas}', 'berkas')->name('berkas')->whereNumber(['id', 'berkas'])->middleware('hakakses:hrd-nilai-pelamar,lihat');
});

// ── Fase 3: struktur gaji ────────────────────────────────────────────────
// Komponen = STRUKTUR saja → matriks hak akses biasa.
Route::prefix('hrd/komponen-gaji')->name('hrd.komponen.')->controller(KomponenGajiController::class)->group(function () {
    Route::get('/', 'index')->name('index')->middleware('hakakses:hrd-komponen-gaji,lihat');
    Route::get('/create', 'create')->name('create')->middleware('hakakses:hrd-komponen-gaji,buat');
    Route::post('/', 'store')->name('store')->middleware('hakakses:hrd-komponen-gaji,buat');
    Route::get('/{kode}/edit', 'edit')->name('edit')->middleware('hakakses:hrd-komponen-gaji,ubah');
    Route::put('/{kode}', 'update')->name('update')->middleware('hakakses:hrd-komponen-gaji,ubah');
    Route::delete('/{kode}', 'destroy')->name('destroy')->middleware('hakakses:hrd-komponen-gaji,hapus');
});

// Pola kerja, hari libur karyawan & dasar prorata (tahap B) — aturan, tanpa angka gaji.
Route::prefix('hrd/pola-kerja')->name('hrd.pola_kerja.')->controller(PolaKerjaController::class)->group(function () {
    Route::get('/', 'index')->name('index')->middleware('hakakses:hrd-komponen-gaji,lihat');
    Route::post('/', 'simpanPola')->name('store')->middleware('hakakses:hrd-komponen-gaji,buat');
    Route::put('/{id}', 'simpanPola')->name('update')->whereNumber('id')->middleware('hakakses:hrd-komponen-gaji,ubah');
    Route::delete('/{id}', 'hapusPola')->name('destroy')->whereNumber('id')->middleware('hakakses:hrd-komponen-gaji,hapus');
    Route::post('/karyawan', 'simpanKaryawan')->name('karyawan')->middleware('hakakses:hrd-komponen-gaji,ubah');
    Route::post('/dasar', 'simpanDasar')->name('dasar')->middleware('hakakses:hrd-komponen-gaji,ubah');
    Route::post('/libur', 'simpanLibur')->name('libur.store')->middleware('hakakses:hrd-komponen-gaji,buat');
    Route::delete('/libur/{id}', 'hapusLibur')->name('libur.destroy')->whereNumber('id')->middleware('hakakses:hrd-komponen-gaji,hapus');
});

// Absensi (tahap E): rekap, impor mesin, koreksi, penguncian. Tanpa brankas, tanpa angka gaji.
Route::prefix('hrd/absensi')->name('hrd.absensi.')->group(function () {
    Route::controller(AbsensiController::class)->group(function () {
        Route::get('/', 'index')->name('index')->middleware('hakakses:hrd-absensi,lihat');
        Route::get('/karyawan/{kode}', 'show')->name('show')->middleware('hakakses:hrd-absensi,lihat');
        Route::post('/karyawan/{kode}/koreksi', 'koreksi')->name('koreksi')->middleware('hakakses:hrd-absensi,ubah');
        Route::delete('/koreksi/{id}', 'hapusKoreksi')->name('koreksi.hapus')->whereNumber('id')->middleware('hakakses:hrd-absensi,ubah');
        Route::post('/kunci', 'kunci')->name('kunci')->middleware('hakakses:hrd-absensi,ubah');
        Route::post('/buka', 'buka')->name('buka')->middleware('hakakses:hrd-absensi,ubah');
    });
    Route::controller(MesinAbsensiController::class)->group(function () {
        Route::get('/impor', 'index')->name('impor')->middleware('hakakses:hrd-absensi,buat');
        Route::post('/impor', 'unggah')->name('unggah')->middleware('hakakses:hrd-absensi,buat');
        Route::get('/impor/periksa', 'periksa')->name('periksa')->middleware('hakakses:hrd-absensi,buat');
        Route::post('/impor/kolom', 'simpanPeta')->name('peta')->middleware('hakakses:hrd-absensi,buat');
        Route::post('/impor/nomor', 'simpanNomorBerkas')->name('nomor_berkas')->middleware('hakakses:hrd-absensi,buat');
        Route::post('/impor/jalankan', 'jalankanImpor')->name('jalankan')->middleware('hakakses:hrd-absensi,buat');
        Route::post('/impor/buang', 'buang')->name('buang')->middleware('hakakses:hrd-absensi,buat');
        Route::delete('/impor/{id}', 'hapusImpor')->name('impor.hapus')->whereNumber('id')->middleware('hakakses:hrd-absensi,hapus');
        Route::get('/nomor', 'nomor')->name('nomor')->middleware('hakakses:hrd-absensi,lihat');
        Route::post('/nomor', 'simpanNomor')->name('nomor.simpan')->middleware('hakakses:hrd-absensi,ubah');
        Route::delete('/nomor/{id}', 'hapusAbaikan')->name('nomor.hapus')->whereNumber('id')->middleware('hakakses:hrd-absensi,ubah');
    });
});
Route::prefix('hrd/aturan-absensi')->name('hrd.aturan_absensi.')->controller(AturanAbsensiController::class)->group(function () {
    Route::get('/', 'index')->name('index')->middleware('hakakses:hrd-komponen-gaji,lihat');
    Route::post('/', 'store')->name('store')->middleware('hakakses:hrd-komponen-gaji,ubah');
    Route::post('/setelan', 'setelan')->name('setelan')->middleware('hakakses:hrd-komponen-gaji,ubah');
    Route::delete('/{id}', 'destroy')->name('destroy')->whereNumber('id')->middleware('hakakses:hrd-komponen-gaji,ubah');
});
Route::prefix('hrd/izin')->name('hrd.izin.')->controller(IzinController::class)->group(function () {
    Route::get('/', 'index')->name('index')->middleware('hakakses:hrd-izin,lihat');
    Route::post('/', 'store')->name('store')->middleware('hakakses:hrd-izin,buat');
    Route::post('/{id}/batal', 'batal')->name('batal')->whereNumber('id')->middleware('hakakses:hrd-izin,buat');
    Route::get('/{id}/berkas', 'berkas')->name('berkas')->whereNumber('id'); // hak diperiksa controller: pemilik, petugas absensi, atau atasannya
});
Route::get('hrd/persetujuan-izin', [IzinController::class, 'persetujuan'])->name('hrd.setuju_izin.index')->middleware('hakakses:hrd-setuju-izin,lihat');
Route::post('hrd/persetujuan-izin/{id}', [IzinController::class, 'putuskan'])->name('hrd.setuju_izin.putuskan')->whereNumber('id')->middleware('hakakses:hrd-setuju-izin,ubah');

// Piutang karyawan selain pinjaman; aturannya sama dengan Pinjaman Karyawan. Jenis & akunnya diisi keuangan.
Route::prefix('hrd/piutang')->name('hrd.piutang.')->controller(PiutangKaryawanController::class)->group(function () {
    Route::get('/', 'index')->name('index')->middleware('hakakses:hrd-piutang,lihat');
    Route::get('/buat', 'create')->name('create')->middleware('hakakses:hrd-piutang,buat');
    Route::post('/', 'store')->name('store')->middleware('hakakses:hrd-piutang,buat');
    Route::get('/jenis', 'jenis')->name('jenis')->middleware('hakakses:hrd-persetujuan-gaji,lihat');
    Route::post('/jenis', 'simpanJenis')->name('jenis.store')->middleware('hakakses:hrd-persetujuan-gaji,ubah');
    Route::put('/jenis/{id}', 'simpanJenis')->name('jenis.update')->whereNumber('id')->middleware('hakakses:hrd-persetujuan-gaji,ubah');
    Route::get('/{id}', 'show')->name('show')->whereNumber('id')->middleware('hakakses:hrd-piutang,lihat');
    Route::post('/{id}/bayar', 'bayar')->name('bayar')->whereNumber('id')->middleware('hakakses:hrd-piutang,ubah');
    Route::post('/{id}/cara', 'aturCara')->name('cara')->whereNumber('id')->middleware('hakakses:hrd-piutang,ubah');
    Route::post('/{id}/batal', 'batalkan')->name('batal')->whereNumber('id')->middleware('hakakses:hrd-piutang,hapus');
});
// Penundaan potong gaji: diajukan karyawan, diputus HRD. Tanpa brankas — yang tampil hanya potongannya, bukan gajinya.
Route::prefix('hrd/penundaan')->name('hrd.penundaan.')->controller(PenundaanPotonganController::class)->group(function () {
    Route::get('/', 'index')->name('index')->middleware('hakakses:hrd-penundaan,lihat');
    Route::post('/', 'store')->name('store')->middleware('hakakses:hrd-penundaan,buat');
    Route::post('/{id}/batal', 'batal')->name('batal')->whereNumber('id')->middleware('hakakses:hrd-penundaan,buat');
    Route::post('/{id}/putuskan', 'putuskan')->name('putuskan')->whereNumber('id')->middleware('hakakses:hrd-penundaan,ubah');
});

// Daycare (tahap C): diisi petugas daycare, tanpa brankas — petugas tak melihat gaji.
Route::prefix('hrd/daycare')->name('hrd.daycare.')->controller(DaycareController::class)->group(function () {
    Route::get('/', 'index')->name('index')->middleware('hakakses:hrd-daycare,lihat');
    Route::post('/', 'store')->name('store')->middleware('hakakses:hrd-daycare,buat');
    Route::post('/kunci', 'kunci')->name('kunci')->middleware('hakakses:hrd-daycare,ubah');
    Route::post('/buka', 'buka')->name('buka')->middleware('hakakses:hrd-daycare,ubah');
    Route::delete('/{id}', 'destroy')->name('destroy')->whereNumber('id')->middleware('hakakses:hrd-daycare,hapus');
});

// Nominal gaji (templat & per karyawan) TERENKRIPSI → hanya pemegang kunci yang brankasnya terbuka.
Route::middleware('brankas.hrd')->group(function () {
    Route::prefix('hrd/templat-gaji')->name('hrd.templat.')->controller(TemplatGajiController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{id}/edit', 'edit')->name('edit')->whereNumber('id');
        Route::put('/{id}', 'update')->name('update')->whereNumber('id');
        Route::delete('/{id}', 'destroy')->name('destroy')->whereNumber('id');
    });
    Route::get('hrd/komponen-gaji/{kode}/tarif', [TarifKomponenController::class, 'show'])->name('hrd.komponen.tarif');
    Route::post('hrd/komponen-gaji/{kode}/tarif', [TarifKomponenController::class, 'simpan'])->name('hrd.komponen.tarif.simpan');
    Route::prefix('hrd/pengalihan')->name('hrd.pengalihan.')->controller(PengalihanController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::delete('/{id}', 'destroy')->name('destroy')->whereNumber('id');
    });
    // Semua potongan berjalan, tagihan anak karyawan lewat potong gaji & batas potongan.
    Route::prefix('hrd/potongan')->name('hrd.potongan.')->controller(PotonganKaryawanController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::post('/batas', 'simpanBatas')->name('batas');
        Route::post('/layanan/{jenis}/{id}', 'aturLayanan')->name('layanan')->whereIn('jenis', ['daycare', 'laundry'])->whereNumber('id');
        Route::post('/{id}/hentikan', 'hentikan')->name('hentikan')->whereNumber('id');
        Route::get('/{id}/berkas', 'berkas')->name('berkas')->whereNumber('id');
        Route::post('/{id}/berkas', 'unggahPersetujuan')->name('berkas.store')->whereNumber('id');
    });
    Route::prefix('hrd/gaji')->name('hrd.gaji.')->controller(GajiKaryawanController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{kode}', 'show')->name('show');
        Route::post('/{kode}', 'tetapkan')->name('tetapkan');
    });
    // Fase 4: simulasi PPh 21 memakai gaji → ikut di balik brankas. POST tanpa redirect: isian tak masuk URL/sesi.
    Route::get('/hrd/pph21', [SimulasiPph21Controller::class, 'form'])->name('hrd.pph21.form');
    Route::post('/hrd/pph21', [SimulasiPph21Controller::class, 'hitung'])->name('hrd.pph21.hitung');
    // Fase 5: iuran BPJS per karyawan (dasar upah = angka gaji).
    Route::prefix('hrd/bpjs')->name('hrd.bpjs.')->controller(BpjsKaryawanController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{kode}', 'show')->name('show');
        Route::put('/{kode}', 'update')->name('update');
    });
    // Fase 6a: proses gaji bulanan (paket draf + slip).
    Route::prefix('hrd/penggajian')->name('hrd.penggajian.')->controller(PenggajianController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/saldo-awal', 'saldoAwal')->name('saldo_awal');
        Route::post('/saldo-awal', 'simpanSaldoAwal')->name('saldo_awal.simpan');
        Route::get('/{id}', 'show')->name('show')->whereNumber('id');
        Route::post('/{id}/hitung', 'hitungUlang')->name('hitung')->whereNumber('id');
        Route::post('/{id}/ajukan', 'ajukan')->name('ajukan')->whereNumber('id');
        Route::get('/{id}/isian-massal', 'isianMassal')->name('massal')->whereNumber('id');
        Route::post('/{id}/isian-massal', 'simpanMassal')->name('massal.simpan')->whereNumber('id');
        Route::get('/{id}/periksa', 'periksa')->name('periksa')->whereNumber('id');
        Route::get('/{id}/rapel', 'rapel')->name('rapel')->whereNumber('id');
        Route::post('/{id}/rapel', 'tambahRapel')->name('rapel.store')->whereNumber('id');
        Route::post('/{id}/rapel/putuskan', 'putuskanRapel')->name('rapel.putuskan')->whereNumber('id');
        Route::delete('/{id}/rapel/{rapel}', 'hapusRapel')->name('rapel.destroy')->whereNumber(['id', 'rapel']);
        Route::get('/{id}/cetak', [LaporanGajiController::class, 'cetakSlip'])->name('cetak')->whereNumber('id');
        // Fase 8b: slip lewat email terverifikasi.
        Route::get('/{id}/email', [SlipEmailController::class, 'index'])->name('email')->whereNumber('id');
        Route::post('/{id}/email/kirim', [SlipEmailController::class, 'kirim'])->name('email.kirim')->whereNumber('id')->middleware('throttle:60,1');
        // Fase 7a & tahap D: pembayaran gaji bergelombang (sisi HRD).
        Route::get('/{id}/bayar', [PembayaranGajiController::class, 'show'])->name('bayar')->whereNumber('id');
        Route::post('/{id}/bayar/serahkan', [PembayaranGajiController::class, 'serahkan'])->name('bayar.serahkan')->whereNumber('id');
        Route::post('/{id}/bayar/tarik-daftar', [PembayaranGajiController::class, 'tarikDaftar'])->name('bayar.tarik_daftar')->whereNumber('id');
        Route::post('/{id}/bayar/{bayar}/penuhi', [PembayaranGajiController::class, 'penuhi'])->name('bayar.penuhi')->whereNumber(['id', 'bayar']);
        Route::post('/{id}/bayar/{bayar}/tarik', [PembayaranGajiController::class, 'tarik'])->name('bayar.tarik')->whereNumber(['id', 'bayar']);
        Route::get('/{id}/bayar/{bayar}/berkas', [PembayaranGajiController::class, 'berkas'])->name('bayar.berkas')->whereNumber(['id', 'bayar']);
        Route::get('/{id}/bayar/{bayar}/tanda-terima', [PembayaranGajiController::class, 'tandaTerima'])->name('bayar.tanda_terima')->whereNumber(['id', 'bayar']);
        Route::delete('/{id}', 'destroy')->name('destroy')->whereNumber('id');
        Route::get('/{id}/slip/{slip}', 'slip')->name('slip')->whereNumber(['id', 'slip']);
        Route::put('/{id}/slip/{slip}', 'simpanSlip')->name('slip.simpan')->whereNumber(['id', 'slip']);
        Route::delete('/{id}/slip/{slip}', 'keluarkan')->name('slip.keluarkan')->whereNumber(['id', 'slip']);
    });
    Route::post('hrd/karyawan/{kode}/verifikasi-email', [SlipEmailController::class, 'kirimVerifikasi'])
        ->name('hrd.slip_email.kirim_verifikasi')->middleware('throttle:20,1');
    // Fase 7a: setelan cara bayar gaji (menentukan apakah gaji per orang terbuka ke keuangan).
    Route::post('hrd/pembayaran-gaji/cara', [PembayaranGajiController::class, 'simpanCara'])->name('hrd.pembayaran_gaji.cara');
    // Fase 7b: HRD mengisi nominal tagihan BPJS asli (rekonsiliasi dengan hasil payroll).
    Route::get('hrd/tagihan-bpjs', [SetoranGajiController::class, 'tagihan'])->name('hrd.tagihan_bpjs.index');
    Route::post('hrd/tagihan-bpjs/{id}', [SetoranGajiController::class, 'simpanTagihan'])->name('hrd.tagihan_bpjs.simpan')->whereNumber('id');
    // Fase 8: laporan gaji (angka per orang).
    Route::prefix('hrd/laporan-gaji')->name('hrd.laporan_gaji.')->controller(LaporanGajiController::class)->group(function () {
        Route::get('/', 'rekap')->name('rekap');
        Route::get('/pph21', 'pph21')->name('pph21');
        Route::get('/bpjs', 'bpjs')->name('bpjs');
    });
});

// ── Fase 4: aturan PPh 21 (peraturan publik → hak biasa) ─────────────────
Route::prefix('hrd/aturan-pajak')->name('hrd.aturan_pajak.')->controller(AturanPajakController::class)->group(function () {
    Route::get('/', 'index')->name('index')->middleware('hakakses:hrd-aturan-pajak,lihat');
    Route::get('/create', 'create')->name('create')->middleware('hakakses:hrd-aturan-pajak,buat');
    Route::post('/', 'store')->name('store')->middleware('hakakses:hrd-aturan-pajak,buat');
});

// ── Fase 5: aturan BPJS (peraturan publik → satu hak dengan Aturan Pajak) ──
Route::prefix('hrd/aturan-bpjs')->name('hrd.aturan_bpjs.')->controller(AturanBpjsController::class)->group(function () {
    Route::get('/', 'index')->name('index')->middleware('hakakses:hrd-aturan-pajak,lihat');
    Route::post('/', 'store')->name('store')->middleware('hakakses:hrd-aturan-pajak,buat');
});

// ── Fase 6b: sisi keuangan penggajian — ringkasan jurnal terbuka, tanpa brankas ──
Route::prefix('hrd/persetujuan-gaji')->name('hrd.persetujuan_gaji.')->controller(PersetujuanGajiController::class)->group(function () {
    Route::get('/', 'index')->name('index')->middleware('hakakses:hrd-persetujuan-gaji,lihat');
    Route::get('/{id}', 'show')->name('show')->whereNumber('id')->middleware('hakakses:hrd-persetujuan-gaji,lihat');
    Route::post('/{id}/setujui', 'setujui')->name('setujui')->whereNumber('id')->middleware('hakakses:hrd-persetujuan-gaji,ubah');
    Route::post('/{id}/tolak', 'tolak')->name('tolak')->whereNumber('id')->middleware('hakakses:hrd-persetujuan-gaji,ubah');
    Route::post('/{id}/batalkan', 'batalkan')->name('batalkan')->whereNumber('id')->middleware('hakakses:hrd-persetujuan-gaji,ubah');
    // Fase 7a: keuangan mencatat pembayaran yang disiapkan HRD.
    Route::post('/{id}/bayar/{bayar}', 'bayar')->name('bayar')->whereNumber(['id', 'bayar'])->middleware('hakakses:hrd-persetujuan-gaji,ubah');
    Route::post('/{id}/bayar/{bayar}/batal', 'batalBayar')->name('batal_bayar')->whereNumber(['id', 'bayar'])->middleware('hakakses:hrd-persetujuan-gaji,ubah');
    Route::get('/{id}/bayar/{bayar}/rincian', 'rincianBayar')->name('rincian_bayar')->whereNumber(['id', 'bayar'])->middleware('hakakses:hrd-persetujuan-gaji,lihat');
    Route::get('/{id}/bayar/{bayar}/tanda-terima', 'tandaTerima')->name('tanda_terima')->whereNumber(['id', 'bayar'])->middleware('hakakses:hrd-persetujuan-gaji,lihat');
});
// Menu Pembayaran Gaji dipakai bersama HRD & keuangan: pintunya dijaga di controller (keuangan tanpa brankas).
Route::get('hrd/pembayaran-gaji', [PembayaranGajiController::class, 'index'])->name('hrd.pembayaran_gaji.index');
Route::get('hrd/pembayaran-gaji/{id}', [PersetujuanGajiController::class, 'pembayaran'])->name('hrd.pembayaran_gaji.show')->whereNumber('id')
    ->middleware('hakakses:hrd-persetujuan-gaji,lihat');
// Keuangan yang menentukan siapa didahulukan dan berapa dibayar.
Route::post('hrd/pembayaran-gaji/{id}/pilih', [PersetujuanGajiController::class, 'pilih'])->name('hrd.pembayaran_gaji.pilih')->whereNumber('id')
    ->middleware('hakakses:hrd-persetujuan-gaji,ubah');
Route::post('hrd/pembayaran-gaji/{id}/gelombang/{bayar}/batal', [PersetujuanGajiController::class, 'batalPilih'])->name('hrd.pembayaran_gaji.batal_pilih')
    ->whereNumber(['id', 'bayar'])->middleware('hakakses:hrd-persetujuan-gaji,ubah');
// ── Fase 7b: setoran PPh 21 & BPJS, putusan selisih tagihan BPJS (keuangan) ──
Route::prefix('hrd/setoran-gaji')->name('hrd.setoran_gaji.')->controller(SetoranGajiController::class)->group(function () {
    Route::get('/', 'index')->name('index')->middleware('hakakses:hrd-persetujuan-gaji,lihat');
    Route::post('/{id}/setor', 'setor')->name('setor')->whereNumber('id')->middleware('hakakses:hrd-persetujuan-gaji,ubah');
    Route::post('/{id}/batal-setor', 'batalSetor')->name('batal_setor')->whereNumber('id')->middleware('hakakses:hrd-persetujuan-gaji,ubah');
    Route::post('/{id}/penyesuaian/setujui', 'setujuiPenyesuaian')->name('penyesuaian.setujui')->whereNumber('id')->middleware('hakakses:hrd-persetujuan-gaji,ubah');
    Route::post('/{id}/penyesuaian/tolak', 'tolakPenyesuaian')->name('penyesuaian.tolak')->whereNumber('id')->middleware('hakakses:hrd-persetujuan-gaji,ubah');
    Route::post('/{id}/penyesuaian/batal', 'batalPenyesuaian')->name('penyesuaian.batal')->whereNumber('id')->middleware('hakakses:hrd-persetujuan-gaji,ubah');
});
Route::prefix('hrd/akun-penggajian')->name('hrd.akun_penggajian.')->controller(PersetujuanGajiController::class)->group(function () {
    Route::get('/', 'akun')->name('index')->middleware('hakakses:hrd-persetujuan-gaji,lihat');
    Route::post('/', 'simpanAkun')->name('simpan')->middleware('hakakses:hrd-persetujuan-gaji,ubah');
});
