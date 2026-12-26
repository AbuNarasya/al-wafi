<?php

use App\Models\ReminderSetting;
use App\Services\Modules\AngsuranUangPangkalService;
use App\Services\Modules\KenaikanTingkatService;
use App\Services\Modules\ReminderTagihanService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('reminder:tagihan', function (ReminderTagihanService $service) {
    $hasil = $service->kirim();
    $this->info("Reminder tagihan: {$hasil['terkirim']} notifikasi baru ({$hasil['kandidat']} tagihan dalam jendela pengingat); {$hasil['wali']} kabar pengingat ke wali.");
})->purpose('Kirim notifikasi reminder tagihan yang mendekati jatuh tempo');

// Jadwal harian pada jam dari pengaturan. try/catch: file ini juga dimuat saat
// DB belum ada (mis. migrate pertama) — jangan sampai artisan gagal boot.
try {
    $jamKirim = ReminderSetting::query()->value('jam_kirim') ?: '07:00';
} catch (Throwable) {
    $jamKirim = '07:00';
}
Schedule::command('reminder:tagihan')->dailyAt($jamKirim);

Artisan::command('santri:terapkan-jadwal', function (KenaikanTingkatService $service) {
    $hasil = $service->terapkanYangJatuhTempo();
    $this->info("Perubahan santri diterapkan: {$hasil['diterapkan']}.");
    foreach ($hasil['gagal'] as $g) {
        $this->warn("Santri #{$g['id_santri']} gagal: {$g['pesan']}");
    }
})->purpose('Nyalakan perubahan santri (naik/mengulang/melanjutkan/lulus) yang tahun ajarannya sudah dimulai');

// Dini hari: pergantian tahun ajaran jatuh pada 1 Juli, dan perubahannya
// sebaiknya sudah menyala sebelum ada yang membuka aplikasi hari itu.
//
// TIDAK BOLEH jadi satu-satunya pemicu. Produksi berjalan di paket gratis yang
// tidur, sehingga cron bisa tak pernah menyala sama sekali — karena itu halaman
// Kenaikan Tingkat & daftar santri ikut memanggilnya (lihat controllernya).
// Penerapnya idempoten, jadi dipanggil dari kedua arah pun aman.
Schedule::command('santri:terapkan-jadwal')->dailyAt('00:30');

// Belanja kartu santri di Wafi Mart (penghubung, Fase 3): jurnal ringkas per tanggal untuk transaksi
// sebelum hari ini — D Titipan Uang Saku / K Hutang ke Wafi Mart. Aman diulang; kosong = tak berbuat apa-apa.
Artisan::command('dompet:jurnal-belanja-toko', function (App\Services\Modules\JurnalDompetToko $j) {
    foreach ($j->jalankan() as $h) {
        if (isset($h['galat'])) {
            $this->error("{$h['tanggal']}: {$h['galat']}");

            continue;
        }
        $this->info("{$h['tanggal']}: {$h['transaksi']} transaksi, bersih Rp {$h['bersih']}".($h['jurnal'] ? " → jurnal #{$h['jurnal']}" : ' (nol, tanpa jurnal)'));
    }
})->purpose('Jurnal ringkas belanja kartu santri di Wafi Mart (penghubung)');
Schedule::command('dompet:jurnal-belanja-toko')->dailyAt('00:15')->withoutOverlapping();

// Nomor kartu santri ERP → ISE (10 Des 2026): antrean dikirim tiap menit. Saklar ISE_SINKRON mati = tak berbuat apa-apa.
Artisan::command('ise:kirim-kartu', function (App\Services\Ise\KirimKartuIse $k) {
    $h = $k->jalankan();
    if ($h['alasan']) {
        $this->line("Tak dikirim: {$h['alasan']}.");

        return;
    }
    $this->info("Kartu ke ISE: {$h['diproses']} diproses — {$h['terkirim']} terkirim, {$h['gagal']} gagal, {$h['menunggu']} menunggu, {$h['lewat']} dilewati.");
})->purpose('Kirim nomor kartu santri yang berubah ke ISE');
Schedule::command('ise:kirim-kartu')->everyMinute()->withoutOverlapping();

// VA BSI (24 Des 2026): tutup yang lewat batas bayar & tanyakan ulang yang sudah diberitahukan Maja. Kosong = tak berbuat apa-apa.
Artisan::command('bsi:periksa-va', function (App\Services\PembayaranOnline\PembayaranOnline $p) {
    $h = $p->periksaBsi();
    $this->info("VA BSI: {$h['diperiksa']} diperiksa, {$h['lunas']} lunas, {$h['gagal']} gagal.");
})->purpose('Periksa VA BSI yang lewat batas bayar atau menunggu kepastian lunas');
Schedule::command('bsi:periksa-va')->everyFiveMinutes()->withoutOverlapping();

// Uji pengiriman email (keputusan user 21 Okt 2026: SMTP Email Hostinger, noreply@al-wafi.sch.id). Email gagal
// SENYAP — kode masuk wali tak sampai tanpa galat di layar — jadi alat ini menampilkan pengaturan & galat SMTP apa adanya.
Artisan::command('email:uji {alamat : Alamat tujuan email uji}', function (string $alamat) {
    $m = config('mail.default');
    $c = config("mail.mailers.{$m}", []);
    $this->line("Mailer: {$m}".($m === 'smtp' ? " · {$c['host']}:{$c['port']} ".($c['scheme'] ?? '').' · user '.($c['username'] ?: '-') : ''));
    $this->line('Pengirim: '.config('mail.from.name').' <'.config('mail.from.address').'>');
    if ($m === 'log') {
        $this->warn('MAIL_MAILER=log — email hanya ditulis ke storage/logs, TIDAK dikirim. Isi pengaturan SMTP di .env lalu `php artisan config:cache`.');
    }
    try {
        Illuminate\Support\Facades\Mail::raw(
            'Ini email uji dari '.config('app.name').' ('.now()->format('d/m/Y H:i:s').'). Bila sampai, pengiriman email sudah berfungsi.',
            fn ($pesan) => $pesan->to($alamat)->subject('Uji email '.config('app.name'))
        );
    } catch (Throwable $e) {
        $this->error('GAGAL: '.class_basename($e).' — '.$e->getMessage());

        return 1;
    }
    $this->info($m === 'log' ? 'Ditulis ke log (tidak terkirim).' : "Terkirim ke {$alamat} — periksa kotak masuk & folder spam.");

    return 0;
})->purpose('Kirim email uji & tampilkan galat SMTP');

// Kabar "tagihan baru" ke keluarga (portal & push wali, kategori tagihan) — satu kabar per anak per sapuan.
// Tagihan dari impor tak dikabarkan. Aman diulang: yang sudah dikabarkan bertanda `dikabarkan_pada`.
Artisan::command('kabar:tagihan-baru', function () {
    $n = App\Services\PortalWali\KabarKeluarga::sapuTagihanBaru();
    if ($n > 0) {
        $this->info("{$n} tagihan baru dikabarkan ke keluarga.");
    }
})->purpose('Kabarkan tagihan baru terbit ke wali (portal & push)');
Schedule::command('kabar:tagihan-baru')->everyFiveMinutes()->withoutOverlapping();

// Sisi Wafi Mart (Fase 3c-2): cocokkan transaksi penghubung kemarin (dan tanggal tertunda ≤ 7 hari) dengan struk toko;
// potongan tanpa struk dikembalikan otomatis ke santri. Di instans Al Wafi tak berbuat apa-apa.
Artisan::command('toko:rekonsiliasi-dompet {--tanggal= : Satu tanggal tertentu (YYYY-MM-DD)}', function (App\Services\Modules\RekonsiliasiDompetToko $r) {
    if (! App\Services\Modules\KasirService::lewatPenghubung()) {
        $this->info('Bukan instans Wafi Mart — dilewati.');

        return;
    }
    $hasil = $this->option('tanggal') ? [$r->jalankan($this->option('tanggal'))] : $r->jalankanTertunda();
    foreach ($hasil as $h) {
        $this->info("{$h->tanggal->toDateString()}: {$h->status} — {$h->jumlah_transaksi} transaksi, {$h->jumlah_yatim} yatim dikembalikan, {$h->perlu_diputus} perlu diputus".($h->pesan ? " ({$h->pesan})" : ''));
    }
})->purpose('Rekonsiliasi malam belanja kartu santri (Wafi Mart ↔ ERP Al Wafi)');
Schedule::command('toko:rekonsiliasi-dompet')->dailyAt('00:40')->withoutOverlapping();

// Sisi Wafi Mart (9 Nov 2026): jurnal ringkas penjualan kartu kantin mitra per tanggal, SESUDAH rekonsiliasi
// (pembayaran yang belum pasti sudah dipastikan). D Piutang ke Al Wafi / K Hutang ke Mitra Kantin.
Artisan::command('mitra:jurnal-penjualan', function (App\Services\Modules\SaldoMitraService $s) {
    if (! App\Services\Modules\KasirService::lewatPenghubung()) {
        $this->info('Bukan instans Wafi Mart — dilewati.');

        return;
    }
    foreach ($s->jurnalPenjualan() as $h) {
        $this->info("{$h['tanggal']}: {$h['transaksi']} transaksi, Rp {$h['total']}".(isset($h['galat']) ? " — GAGAL: {$h['galat']}" : ''));
    }
})->purpose('Jurnal ringkas penjualan kartu kantin mitra (Wafi Mart)');
Schedule::command('mitra:jurnal-penjualan')->dailyAt('00:50')->withoutOverlapping();

// Konsinyasi Wafi Mart (30 Nov 2026): pada hari setor tiap penitip, susun draf setoran atas titipan laku s.d. kemarin.
Artisan::command('konsinyasi:susun-setoran', function (App\Services\Modules\KonsinyasiService $s) {
    if (! App\Support\Instans::modulHidup('konsinyasi')) {
        $this->info('Konsinyasi tak dipakai di instans ini — dilewati.');

        return;
    }
    $nomor = $s->jalankanJadwal();
    $this->info($nomor ? 'Draf tersusun: '.implode(', ', $nomor) : 'Tidak ada draf yang perlu disusun hari ini.');
})->purpose('Draf setoran konsinyasi otomatis (Wafi Mart)');
Schedule::command('konsinyasi:susun-setoran')->dailyAt('01:20')->withoutOverlapping();

// Sisi Wafi Mart (10 Nov 2026): pencairan dari Al Wafi yang belum dicatat diterima → Tugas Saya + notifikasi.
// Daftarnya milik ERP Al Wafi, jadi ditanyakan berkala; hasilnya disimpan di cache untuk angka Tugas Saya.
Artisan::command('toko:cek-pencairan', function (App\Services\Modules\KabarKantin $k, App\Services\Penghubung\KlienDompetToko $klien) {
    if (! App\Services\Modules\KasirService::lewatPenghubung()) {
        $this->info('Bukan instans Wafi Mart — dilewati.');

        return;
    }
    $h = $k->cekPencairan($klien);
    $this->info("{$h['menunggu']} pencairan menunggu diterima, {$h['dikabarkan']} baru dikabarkan.");
})->purpose('Periksa pencairan dari ERP Al Wafi yang belum dicatat diterima (Wafi Mart)');
Schedule::command('toko:cek-pencairan')->everyFifteenMinutes()->withoutOverlapping();

// Potongan uang pangkal per gelombang: setelah tenggatnya lewat, putuskan
// "terkunci" (syarat bayar terpenuhi) atau "hangus" (ditambahkan kembali ke
// tagihan). Dulu hanya lewat tombol Evaluasi atau saat halaman detail dibuka,
// sehingga potongan yang tenggatnya lewat bisa tetap "berlaku" berminggu-minggu.
// Pemicu lain: verifikasi pembayaran uang pangkal & sebelum akrual aktivasi.
// Idempoten — yang sudah diputuskan dilewati.
Artisan::command('potongan:evaluasi', function (AngsuranUangPangkalService $service) {
    $h = $service->evaluasiPotonganSemua();
    $this->info("Potongan gelombang: diperiksa {$h['dievaluasi']}, terkunci {$h['earned']}, hangus {$h['hangus']}, dibatalkan {$h['batal']}.");
})->purpose('Putuskan potongan uang pangkal yang tenggatnya lewat: terkunci, hangus, atau batal');
Schedule::command('potongan:evaluasi')->dailyAt('00:45')->withoutOverlapping();

// Laundry tahap 2 (26 Okt 2026): tanggal 1 menyusun draf kelebihan kuota bulan lalu; sejak tanggal terbit (Pengaturan
// Laundry, bawaan 5) draf yang tersisa terbit otomatis jadi tagihan lain-lain. Aman diulang tiap hari.
Artisan::command('laundry:tagihan', function (App\Services\Modules\TagihanLaundryService $svc) {
    try {
        $h = $svc->jalankanJadwal();
    } catch (App\Exceptions\AppException $e) {
        $this->error($e->getMessage());

        return 1;
    }
    $this->info("{$h['periode']}: ".json_encode($h, JSON_UNESCAPED_UNICODE));
})->purpose('Susun draf & terbitkan tagihan kelebihan kuota laundry bulan lalu');
Schedule::command('laundry:tagihan')->dailyAt('01:15')->withoutOverlapping();

// Perizinan Rutin (4 Nov 2026): sehari sebelum batas pengajuan, keluarga yang anaknya tercakup & belum mengajukan
// dikabari. Sekali per jadwal (pengingat_pada).
Artisan::command('perizinan:pengingat-rutin', function (App\Services\Modules\PerizinanRutinService $svc) {
    $this->info($svc->kirimPengingat().' keluarga dikabari.');
})->purpose('Pengingat batas pengajuan penjengukan/kepulangan');
Schedule::command('perizinan:pengingat-rutin')->dailyAt('07:00')->withoutOverlapping();

// Batch tagihan yang waktu rilisnya sudah lewat. Tiap 5 menit — bukan harian:
// petugas menetapkan waktu rilis sampai ke menitnya, dan menjanjikan "terbit
// pukul 07:00" lalu baru menerbitkannya tengah malam adalah janji yang ingkar.
//
// withoutOverlapping: satu batch bisa berisi ratusan santri dan menulis jurnal.
// Dua proses yang mengerjakannya berbarengan akan saling menimpa.
//
// TIDAK BOLEH jadi satu-satunya pemicu — alasannya sama seperti kenaikan tingkat
// di atas, dan di sini taruhannya lebih besar. BatchTagihanService::pemicuCadangan()
// dipanggil juga dari dalam aplikasi. Penerapnya idempoten.
Schedule::command('tagihan:rilis-terjadwal')->everyFiveMinutes()->withoutOverlapping();

// Pengingat menyusun draft tagihan. Harian, dan SENGAJA tanpa jam yang bisa
// disetel: notifikasi di aplikasi ini hanya terlihat dari dalam aplikasi, jadi
// jam kirim tak membuatnya sampai lebih cepat — yang menentukan tetap kapan
// petugasnya masuk. 05:00 supaya sudah menunggu sebelum jam kerja.
Schedule::command('pengingat:terbit-tagihan')->dailyAt('05:00');

// Dorong notifikasi TUGAS ke perangkat staf. Tiap menit — inilah yang membuat
// jedanya paling lama semenit, dan itu batas yang masih terasa seketika bagi
// orang yang menunggu persetujuan.
//
// SENGAJA tidak dipanggil dari tengah permintaan web: mendorong ke sepuluh
// perangkat berarti sepuluh panggilan HTTPS keluar, dan layar staf akan
// menggantung beberapa detik tiap kali ia menyetujui sesuatu.
//
// Diam sendiri bila kunci VAPID belum diisi di lingkungan ini.
Schedule::command('push:kirim')->everyMinute()->withoutOverlapping();

// HRD (cabang fitur/hrd): izin pemeliharaan IT atas brankas gaji yang lewat waktunya → berakhir & kunci
// datanya dibuang. Pembukaan brankas juga memeriksa waktunya sendiri; jadwal ini merapikan sisanya.
Artisan::command('hrd:bersihkan-izin', function () {
    if (! App\Support\Instans::modulHidup(App\Services\Hrd\BrankasHrd::MODUL)) {
        return;
    }
    $n = App\Services\Hrd\BrankasHrd::bersihkan();
    $this->info("Izin pemeliharaan berakhir: {$n}");
})->purpose('Akhiri izin pemeliharaan brankas HRD yang sudah lewat waktunya');
Schedule::command('hrd:bersihkan-izin')->everyFiveMinutes()->withoutOverlapping();

// HRD tahap A: karyawan yang tanggal keluarnya sudah tiba → nonaktif.
Artisan::command('hrd:karyawan-keluar', function () {
    if (! App\Support\Instans::modulHidup('hrd-kepegawaian')) {
        return;
    }
    $this->info('Dinonaktifkan: '.App\Services\Hrd\ProfilKaryawan::nonaktifkanYangKeluar());
})->purpose('Nonaktifkan karyawan yang tanggal keluarnya sudah tiba');
Schedule::command('hrd:karyawan-keluar')->dailyAt('00:15')->withoutOverlapping();

// HRD tahap F: data pelamar yang tak menjadi karyawan dihapus setelah masa simpan yang disetujuinya.
Artisan::command('hrd:hapus-pelamar', function () {
    if (! App\Support\Instans::modulHidup('hrd-rekrutmen')) {
        return;
    }
    $this->info('Dihapus: '.App\Services\Hrd\Rekrutmen::hapusKedaluwarsa());
})->purpose('Hapus data pelamar kerja yang masa simpannya habis');
Schedule::command('hrd:hapus-pelamar')->dailyAt('02:10')->withoutOverlapping();
