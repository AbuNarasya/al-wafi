# Al Wafi — catatan kerja

Aplikasi keuangan & kesantrian pesantren. Laravel 12 + Blade + Alpine + Tailwind, PostgreSQL.
Bahasa kode & antarmuka: **Indonesia** (nama kelas/method/variabel ikut bahasa Indonesia — teruskan gaya itu).

**Sebelum coding, sampaikan dulu konfirmasi pemahaman** atas permintaannya — selalu, tanpa kecuali.

- **Perubahan kecil** (label, menyembunyikan isian, salah ketik, satu-dua berkas tanpa akibat
  ke data): cukup pemahamannya saja, lalu kerjakan.
- **Perubahan berdampak** (skema database, jurnal & akuntansi, hak akses, alur uang, hal yang
  menyentuh banyak berkas, atau yang sulit dibalik): tambahkan pro & kontra berikut kelebihan
  & kekurangannya, dan tunggu persetujuan sebelum menulis kode.

**Setiap perubahan sistem WAJIB ikut memperbarui artikel Asisten Bantuan** (aturan user 16 Des 2026):
`docs/bantuan-staf/*.md` untuk layar staf, `docs/bantuan-wali/*.md` untuk portal wali — fitur baru ditulis,
langkah/nama menu yang berubah dibetulkan, dalam commit yang SAMA dengan kodenya. Format artikel: `## Pertanyaan?`,
baris `kata kunci: …`, lalu jawaban berjalur menu persis + hak yang dibutuhkan. Asisten membaca artikel dari
DATABASE (`artikel_bantuan`); `ke-vps.sh` & `ke-dev.sh` menjalankan `php artisan bantuan:sinkron` sesudah migrasi
(berkas dipilih per instans di `SinkronArtikelBantuan::daftarBerkas()` — berkas panduan BARU wajib didaftarkan di sana).

Riwayat panjang & keputusan bisnis ada di memori sesi (`handoff-resume.md`). Berkas ini hanya
rujukan cepat: perintah, konvensi, dan jebakan yang sudah pernah termakan.

## Perintah

```bash
C:/php/php.exe artisan test --filter=NamaTest   # ~13 s — PAKAI INI saat iterasi
C:/php/php.exe artisan test --parallel          # ~1 mnt 56 s (309 test) — sekali sebelum melapor
C:/php/php.exe -l <berkas.php>                  # wajib setelah menyunting PHP
C:/php/php.exe artisan view:cache               # wajib setelah menyunting Blade
npm run build                                   # wajib setelah menyunting app.js / app.css
serve.bat                                       # jalankan server dev (port 8123)
bash deploy/ke-dev.sh                           # kirim commit HEAD ke dev.erp (lihat di bawah)
bash deploy/ke-vps.sh wafimart_dev              # Wafi Mart DEV di VPS (wafimart.erp.al-wafi.sch.id), sesudah ke-dev.sh
bash deploy/ke-vps.sh erp_dev                   # ERP UJI di VPS (uji.erp.al-wafi.sch.id), sesudah ke-dev.sh
bash deploy/ke-vps.sh erp main                  # ERP PRODUKSI — hanya saat user bilang "rilis"
bash deploy/ke-vps.sh wafimart main             # Wafi Mart PRODUKSI — hanya saat user bilang "rilis"
```

**"Rilis" dari user = cadangkan DB erp produksi, majukan `main` ke HEAD (maju lurus) LALU `bash deploy/ke-vps.sh erp main`
DAN `bash deploy/ke-vps.sh wafimart main`.** Sejak 20 Okt 2026 erp.al-wafi.sch.id (produksi) berjalan di VPS mengikuti
cabang `main` dan TIDAK ikut "commit"; Wafi Mart produksi (wafimart.al-wafi.sch.id) ikut `main` sejak 22 Okt 2026.

**Modul HRD (sejak 14 Des 2026) dikembangkan TERPISAH di cabang `fitur/hrd`** (worktree
`..\Project Aplikasi Al Wafi HRD`, DB lokal `al_wafi_hrd`, port 8125 `serve-hrd.bat` — 8124 milik Wafi Mart lokal; test di folder HRD:
`DB_DATABASE=al_wafi_hrd_test C:/php/php.exe artisan test --filter=…`; rencana di `docs/rencana-modul-hrd.md`).
Cabang itu membawa berkas penanda **`.cabang-hrd`**: `ke-vps.sh` hanya mengirimnya ke `hrd_dev`
(hrd.erp.al-wafi.sch.id) dan `hrd_dev` hanya menerima kode bertanda; `ke-dev.sh`, "Kirim ke Dev" & "Rilis Produksi"
menolaknya. **"Gas HRD" dari user = commit di folder HRD (cabang `fitur/hrd`) LALU `bash deploy/ke-hrd.sh`**
(push fitur/hrd → cadangkan DB hrd_dev → ke-vps.sh hrd_dev → cek /up; padanan tablet: Actions "Kirim ke HRD Dev").
"Commit" saja tetap berarti jalur ERP. Arus kode SATU ARAH: cabang kerja ERP digabung ke `fitur/hrd` (rutin), tak pernah
sebaliknya sampai HRD final — saat itu `.cabang-hrd` DIHAPUS dalam commit penggabungannya. Saat rilis manual dari PC,
periksa dulu `git cat-file -e HEAD:.cabang-hrd` gagal sebelum `git push origin HEAD:main`. Selama HRD belum final, modul
Karyawan & Pinjaman Karyawan di jalur ERP hanya menerima perbaikan bug. Data gaji di hrd_dev selalu REKAAN.

**Kirim/rilis lewat GitHub Actions (sejak 12 Des 2026, untuk dari tablet), dijalankan manual dari tab Actions:**
**"Kirim ke Dev"** (`.github/workflows/kirim-dev.yml`) → `cabang` ditimpakan paksa ke `dev-coba`, cadangkan DB, lalu
`ke-vps.sh wafimart_dev` & `erp_dev` (dev.erp Hostinger TIDAK ikut — tetap `ke-dev.sh` dari PC). **"Rilis Produksi"**
(`.github/workflows/rilis.yml`) → menunggu persetujuan Environment `produksi`, lalu langkah "rilis" di atas persis (cadangan → main maju lurus ke `cabang` → erp main →
wafimart main). Memakai ulang `ke-vps.sh` & `deploy/cadangan-rilis-vps.sh` — ubah skripnya, kedua jalur ikut. Kunci SSH
Actions = secret `VPS_SSH_KEY` (kunci terpisah dari `alwafi_ed25519`), `VPS_KNOWN_HOSTS`. Cadangan pra-rilis di
`~deploy/cadangan-rilis/` (20 terakhir per instans). Repo publik → log Actions terbaca publik. Rilis dari PC tetap sah.

**"Commit" dari user = commit LALU `bash deploy/ke-dev.sh` LALU `bash deploy/ke-vps.sh wafimart_dev` LALU
`bash deploy/ke-vps.sh erp_dev`** (keputusan 14 Okt 2026; Wafi Mart dev terpisah sejak 22 Okt 2026; erp_dev sejak 14 Nov 2026).
**erp_dev (uji.erp.al-wafi.sch.id)** = instans uji ERP di VPS untuk integrasi ISE (kunci ISE hanya berlaku dari IP VPS):
salinan DB erp produksi 14 Nov (push/sesi/OTP/perangkat dikosongkan), MAIL=log, tanpa VAPID/Midtrans/AI/penghubung,
header `X-Robots-Tag: noindex`. Basic auth DILEPAS 15 Nov (permintaan user; cadangan konfigurasi nginx lama di
`~deploy/erp_dev-nginx-sebelum-lepas-basicauth.conf`) → karena itu OTP TIDAK tampil di layar (data asli terbuka publik);
wali uji masuk dengan password. Kirim ke ISE dari
sini WAJIB dibatasi santri berawalan "UJI" (saklar `ISE_SINKRON=uji`). VPS = `ssh vps-alwafi` (deploy@31.97.108.145,
akun Hostinger pemilik al-wafi.sch.id). Penghubung RFID: Wafi Mart DEV (`/var/www/wafimart_dev`, cabang `dev-coba`,
salinan DB produksi 22 Okt) → dev.erp; Wafi Mart PRODUKSI (`/var/www/wafimart`) → erp produksi. ke-dev.sh: skripnya
membangun aset, mem-push cabang kerja + menimpa paksa cabang `dev-coba`, mengirim `public/build`,
lalu di server menyamakan kode ke `dev-coba` + migrate + cache. dev.erp = tempat coba-coba;
**`main` disisihkan untuk rilis ERP sungguhan** — jangan dimajukan tanpa diminta. Push gagal
"Could not resolve host" = internet putus sesaat, cukup ulangi.

Angka terukur di mesin ini (4 core), supaya tak salah pilih:

| | biasa | `--parallel` |
|---|---:|---:|
| seluruh suite (309 test) | 2 mnt 42 s | **1 mnt 56 s** |
| satu berkas (14 test) | **12,6 s** | 16,2 s |

`--parallel` (paratest) hanya menguntungkan untuk suite penuh — untuk satu berkas ia malah lebih
lambat karena menyiapkan 4 database pekerja (`al_wafi_php_test_test_1` … `_4`). Lari paralel PERTAMA
setelah migrasi baru lebih lambat (±2 mnt 15 s) karena keempat database dimigrasi ulang.

**Sejak 18 Okt 2026 (±100 tabel, 1343 test) `--parallel` gagal ±7 test** dengan `SQLSTATE[53200]
out of shared memory … max_locks_per_transaction`: keempat pekerja men-drop seluruh tabel serentak
dan PostgreSQL lokal (bawaan 64) kehabisan lock. BUKAN bug kode. Obatnya di sisi user (butuh restart
layanan PostgreSQL): `ALTER SYSTEM SET max_locks_per_transaction = 256;`. Sampai itu dilakukan, suite
penuh dijalankan SERIAL, langsung lewat phpunit supaya batas memori ikut (`artisan test` memanggil
subproses yang kembali ke 128 MB dan mati ±test ke-1300):

```bash
C:/php/php.exe -d memory_limit=1G vendor/phpunit/phpunit/phpunit   # ~7 mnt 15 s (1343 test)
```
**Jalankan `composer` & `artisan` dari folder proyek** — dijalankan dari home, composer akan membuat
proyek baru di sana alih-alih memasang ke sini.

- Login dev: **admin / admin123**, buka di **localhost:8123** (BUKAN 127.0.0.1 — sesi terikat host).
- DB kerja `al_wafi_php`, DB test `al_wafi_php_test` (lihat `phpunit.xml`), user `postgres`.
- `migrate:fresh` = 5 s untuk 96 migrasi, jadi menyetel ulang DB test itu murah.
- **`ExampleTest::test_the_application_returns_a_successful_response` SELALU gagal** (`/` → 302
  karena butuh login). Bawaan Laravel, tak relevan — jangan dikejar, jangan dihitung sebagai regresi.

## Aturan menyunting (mahal dipelajari)

- **JANGAN pakai `sed`/`perl`/skrip regex untuk menyunting kode.** Pernah mengosongkan
  `cash-out/index.blade.php` jadi 0 byte, dan pernah membuat sebuah trait test memanggil dirinya
  sendiri karena sed ikut mengenai berkasnya sendiri. Pakai Edit tool. Kalau terpaksa massal:
  `git diff` sesudahnya, tanpa kecuali.
- **JANGAN menulis tag `<x-komponen>` di dalam komentar `//` atau `/* */` pada Blade** — Blade tetap
  mengompilasinya → "Undefined variable $component" di semua halaman pemakai. Komentar `{{-- --}}` aman.
- **JANGAN menempelkan dua direktif Blade tanpa pemisah**: `@endif@if ($x)` membuat `@if` kedua TIDAK
  terkompilasi (regex Blade memakai `\B@`, dan posisi sesudah huruf `f` bukan non-word boundary),
  sehingga `@endif` pasangannya jadi yatim → "syntax error, unexpected token endif". Beri spasi,
  komentar `{{-- --}}`, atau baris baru di antaranya. `}}@if(...)` aman (didahului non-huruf).
- **JANGAN memakai `@rp()` di dalam ATRIBUT HTML** (`data-confirm`, `title`, `placeholder`, …). Ia
  mengeluarkan `<span class="rp">Rp&nbsp;…</span>`, dan kutip pada `class="rp"` menutup atributnya
  lebih awal → sisa markupnya tercetak sebagai kalimat di layar. Di dalam atribut pakai
  `Rp {{ number_format((float) $nilai, 0, ',', '.') }}`.
- **Nama kelas Tailwind harus muncul di Blade**, bukan dirakit di controller/service. Tailwind
  memindai `resources/views` + `storage/framework/views`, TIDAK memindai `app/**`.
- `artisan tinker --execute` dengan kutip bersarang sering gagal escaping. Untuk pemeriksaan lebih
  dari satu baris: tulis skrip PHP ke scratchpad lewat heredoc, jalankan dengan `C:/php/php.exe`.
- Berkas pratinjau sementara di `public/_uji*.html` **wajib dihapus** setelah dipakai.

## PostgreSQL — jebakan nyata

- `UPDATE t SET … FROM a JOIN b ON b.x = t.y` **ILEGAL**: tabel target tak bisa dirujuk dari klausa
  JOIN. Pakai koma di `FROM`, syaratnya di `WHERE`.
- **Dua NULL dianggap BERBEDA** oleh unique index. Untuk kolom nullable pakai
  `CREATE UNIQUE INDEX … (COALESCE(kol,'-'), …)`.
- Pencocokan yang harus menganggap NULL = NULL: `WHERE kol IS NOT DISTINCT FROM ?`.
- Enum Laravel = varchar + CHECK. Menambah nilai berarti **DROP lalu ADD CONSTRAINT** ulang
  (lihat migrasi `tambah_perilaku_perlengkapan`).
- Kunci asing di sini `ON UPDATE NO ACTION`, jadi **mengganti nilai primary key ditolak**. Caranya:
  sisipkan baris baru → alihkan semua perujuk → hapus baris lama (lihat `kode_jenjang_berformat_j001`).
- Urutan dalam satu migrasi penting: sisipkan baris baru **sebelum** kolom NOT NULL-nya dibuang,
  tapi susun rencananya **selagi** kolom lama masih ada.

## Portal Wali — mode verifikasi

Masuk lewat link verifikasi WhatsApp (`LinkVerifikasi`; saklarnya di layar staf Verifikasi Data Wali,
tabel `pengaturan_verifikasi_wali` — `.env` `VERIFIKASI_WALI_AKTIF` hanya nilai awal migrasi 000062) membuka
sesi TERBATAS: middleware `PortalWali` hanya meloloskan alamat **`wali/data*` dan `wali/verifikasi*`**
(dicocokkan lewat alamat, bukan nama rute). **Jangan pernah menaruh fitur uang / PIN / transaksi di
bawah `/wali/data`** — pemegang link (belum membuktikan email) otomatis ikut bisa membukanya.

## Primary key yang bukan `id`

Kebanyakan master ber-PK **string** bernama `kode`/`kode_*`, bukan `id` auto-increment. Yang paling
sering menjebak:

| Model | PK |
|---|---|
| `TahunAjaran` | **`id`** (integer!) — `find('2026/2027')` melempar galat tipe; pakai `where('kode', …)` |
| `User` | `id_pengguna` |
| `Jenjang`, `JalurPendaftaran`, `TipeBiaya`, `JenisBiaya`, `SumberInformasi`, `Karyawan` | `kode` (string) |
| `CoaDetail`, `BankAccount` | `kode_coa` (string) |
| `BusinessUnit` | `kode_unit` · `Bagian` → `kode_bagian` · `Level` → `kode_level` |

`jenis_biaya.tipe` ber-kunci asing ke `tipe_biaya.kode` — baris tipenya harus ada dulu sebelum
jenis biaya dibuat (fixture test pun).

## Arsitektur yang perlu diketahui sebelum menyentuh biaya

- **`jenis_biaya` = identitas akuntansi saja**: nama, perilaku (lewat `tipe`), jenjang, akun COA,
  unit bisnis. Satu baris per (jenjang, perilaku). **Tanpa nominal, tanpa tahun ajaran, tanpa jalur.**
- **`tarif_biaya` = besarannya**, per (T.A, jenjang, jalur, perilaku). Tiga keadaan sel yang WAJIB
  tetap berbeda: nominal terisi = berlaku · `bebas` = sengaja tak dipungut, tagihan tak terbit ·
  tak ada barisnya = belum diisi, penagihan BERHENTI dengan pesan. Nol adalah angka sah.
- Pencarian tarif: T.A & jenjang **cocok persis**; satu-satunya cadangan adalah jalur → baris Umum.
  Hasilnya selalu membawa `asal` yang ditampilkan di layar.
- `daftar_ulang` & `spp` tak mengenal jalur (`TarifService::TANPA_JALUR`).
- **`tagihan_santri` menyimpan `perilaku`, `kode_jenjang`, `tahun_ajaran`** sebagai snapshot, dijaga
  indeks unik parsial `tagihan_santri_sekali_per_ta`. `tahun_ajaran` di sini = **tahun TAGIHAN**,
  sedangkan `santri.tahun_ajaran` = tahun MASUK/angkatan yang tak pernah maju — jangan disamakan.
- Perilaku yang dikenal: `registrasi`, `uang_pangkal`, `perlengkapan`, `daftar_ulang`, `spp`, `lain`.
  Program **selalu menyaring lewat perilaku**, bukan kode tipe (kode tipe dibuat sendiri tiap pesantren).
- Menambah perilaku berarti menyentuh juga: `PembayaranSantriService::TIPE_LINGKUP`,
  `PembayaranSantriController::tipe()`, `TugasSaya`, `JenisBiayaService::PERILAKU_TUNGGAL`, label index
  jenis biaya. Terlewat satu → tagihannya jadi tak bisa dibayar dari mana pun.

## Test

- Fixture jenis biaya + tarif lewat trait **`Tests\Concerns\MembuatTarif`** (`buatBiaya()`,
  `pasangTarif()`). Jangan membangun `jenis_biaya` langsung di test baru — perubahan skema jadi
  menyentuh puluhan berkas.
- Kalau memeriksa isi dropdown, **periksa markup `<option>`-nya**, bukan sekadar "namanya muncul di
  halaman": blob JSON Alpine memuat nama itu juga walau dropdown-nya kosong.
- Kewajiban isian ditegakkan di **CONTROLLER**, bukan service — menaruh `tingkat` wajib di
  `SantriService::create` pernah memecahkan 96 test sekaligus.
- Seeder **wajib ada testnya** (`DatabaseSeederTest`): 259 test pernah lulus sementara seeder rusak,
  dan itu baru ketahuan saat deploy mati di produksi.

## Jangan diulang

- **Docker TIDAK terpasang** di mesin ini (Windows 10 build 18362, terlalu tua untuk Docker Desktop).
  Semua `Dockerfile`/devcontainer di repo **belum pernah dibangun lokal** — jangan menulis skrip
  lingkungan lalu menganggapnya jalan. Kalau menyentuh berkas deploy: sebutkan bahwa itu belum
  teruji, dan minta lognya.
- Codespaces & Hugging Face **sudah dicoba dan gugur**. Jangan diarahkan ke sana lagi.
- Produksi = Render paket gratis + Neon. Tidur 15 menit, cold start ±1 menit, **tanpa disk permanen**
  (berkas unggahan hilang tiap restart). Jangan push tanpa diminta.
