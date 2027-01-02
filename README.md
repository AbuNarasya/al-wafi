---
title: Al Wafi ERP — Akuntansi & Kesantrian
emoji: 🏫
colorFrom: indigo
colorTo: green
sdk: docker
app_port: 7860
pinned: false
---

# Al Wafi ERP — Sistem Akuntansi & Kesantrian

Aplikasi internal pesantren: akuntansi (COA, jurnal, kas, hutang, anggaran,
pengajuan pembayaran) dan kesantrian/PPSB (calon santri, registrasi, uang
pangkal & angsuran, SPP, dompet santri, dashboard PPSB).

Laravel 13 · PHP 8.4 · PostgreSQL · Tailwind 4 · Alpine.js

## Menjalankan di komputer sendiri

```bash
composer install && npm install && npm run build
cp .env.example .env && php artisan key:generate
php artisan migrate --seed
php artisan serve
```

Login awal: `admin` / `admin123`.

## Cara deploy

| Berkas | Isi |
| ------ | --- |
| [HUGGINGFACE.md](HUGGINGFACE.md) | Hugging Face Spaces + Neon — gratis, tanpa kartu |
| [DEPLOY-RENDER.md](DEPLOY-RENDER.md) | Render — gratis, tetapi akun perlu verifikasi kartu |
| [CODESPACES.md](CODESPACES.md) | GitHub Codespaces — untuk mencoba sendiri, bukan agar diakses orang lain |

Blok metadata di paling atas berkas ini dibaca Hugging Face Spaces (jenis SDK
dan port aplikasi). Jangan dihapus selama Space masih dipakai; ia tidak
mengganggu tampilan halaman repo di GitHub.

---

## Usulan: Relax — POS Layanan Kursi Pijat (branch `fitur/relax`)

> **Status:** usulan di branch **`fitur/relax`** — belum digabung ke `main`.
> Pull request: <https://github.com/AbuNarasya/al-wafi/pull/new/fitur/relax>

**Relax** adalah POS terpisah untuk layanan **kursi pijat**. Mitra yang ditandai sebagai **penyedia jasa** menjual paket pijat yang dibayar dari **dompet kartu santri** (lewat penghubung dompet yang sudah ada), lengkap dengan **layar login mitra** dan **layar kiosk** mandiri di samping kursi. Tampilan (FE) berdiri sendiri di folder **`relax/`** (React + Vite), sedangkan backend & seluruh API tetap di aplikasi Laravel ini (`/api/relax/*`).

### Isi usulan

| Bagian | Perubahan |
| --- | --- |
| **Basis data** | Migrasi `2025_01_10_000170_relax_kursi_pijat.php` (kolom `mitra.penyedia_jasa`; tabel `relax_layanan`, `relax_kursi`, `relax_sesi`, `relax_perangkat`, `relax_token`) & `2025_01_10_000171_transaksi_dompet_toko_asal_relax.php` (CHECK `asal` dompet menerima `relax`; `relax` masuk daftar bawaan blokir penangguhan kartu) |
| **Model & service** | `RelaxLayanan`, `RelaxKursi`, `RelaxSesi`, `RelaxPerangkat`, `RelaxToken`; `RelaxService` (master layanan/kursi, token mitra, kode pasang kiosk), `KasirRelaxService` (mulai/cek/hentikan/batal sesi), `Support\RelaxTampilan` |
| **API mitra** | `/api/relax/*` — 29 rute; token Bearer dari `POST /api/relax/masuk` (akun mitra yang sama, hanya `mitra.penyedia_jasa`) |
| **Layar staf** | WAFI MART › Mitra Kantin: centang **Penyedia jasa Relax** di form mitra; bagian **Relax — Kursi Pijat** di halaman mitra untuk mengatur Paket Layanan (nama, durasi menit, harga) & Kursi Pijat |
| **FE terpisah** | Folder `relax/` (React + Vite, tema sendiri): Login, **Kasir**, **Layanan** (mitra tambah/ubah nama, durasi, harga, aktif/nonaktif), **Kiosk** (kode pasang perangkat + layar kiosk `#/kiosk`), **Riwayat**, **Laporan**, **Saldo** (ajukan penarikan, batalkan, lihat bukti transfer) |
| **Dokumentasi** | 7 artikel Relax di `docs/bantuan-staf/wafimart.md`; panduan FE di [`relax/README.md`](relax/README.md) |
| **Test** | `tests/Feature/RelaxTest.php` (7 test) & `tests/Feature/RelaxPinTest.php` (2 test); `phpunit.xml` menyetel `INSTANS=alwafi` agar suite tak terpengaruh `.env` lokal |

### Alur uang

1. Santri memilih paket & kursi di **Kasir** (operator mitra) atau **Kiosk**, menempelkan kartu, lalu mengetik **PIN belanja**.
2. Backend Relax (instans **Wafi Mart**) memanggil penghubung dompet di ERP Al Wafi (`POST /api/dompet-toko/v1/potong`, `asal=relax`) → saldo **dompet santri** terpotong.
3. Penjualan dicatat di **`penjualan_mitra`** (nomor `RX-…`) + detail sesi di `relax_sesi` → otomatis masuk **saldo mitra yang sama dengan kantin**, laporan, **jurnal malam** (`mitra:jurnal-penjualan`: D Piutang ke Al Wafi / K Hutang ke Mitra Kantin) dan rekonsiliasi malam.
4. Mitra mengajukan **penarikan saldo langsung dari FE Relax** (tab Saldo) → petugas Wafi Mart memproses transfer & bukti di WAFI MART › Mitra Kantin › Penarikan Saldo.
5. Batal hanya di hari yang sama dengan alasan → uang kembali ke dompet santri; **Hentikan** membebaskan kursi lebih awal tanpa refund.

### Keamanan

- **PIN belanja WAJIB di setiap transaksi Relax** — berapa pun nominalnya, di kasir maupun kiosk. Ditegakkan di server sisi dompet (ERP Al Wafi, `DompetBelanja::lewatBatas()` untuk `asal=relax`) — bukan di tampilan. Tanpa PIN → `409` (saldo utuh), PIN salah → `422`, PIN belum dipasang wali → `428` (ditolak). FE selalu menampilkan kolom PIN dan tidak membolehkan bayar tanpa PIN.
- Kiosk memakai token perangkat terpisah (`X-Kiosk-Token`) hasil pemasangan **kode 6 karakter** (berlaku 15 menit, sekali pakai); kiosk hanya bisa cek kartu & memulai sesi — **tidak bisa menarik saldo**; perangkat bisa dicabut dari akun mitra.
- Harga diambil dari master di server; potong saldo memakai kunci baris & idempoten (nomor rujukan `RX-…`), kunci klien mencegah pemotongan ganda; kartu tunduk pada aturan dompet yang sama (kartu aktif, saldo cukup, penangguhan kartu, batas harian & PIN wali).
- Akun mitra nonaktif / bukan penyedia jasa ditolak (`401/403`); token mitra & kiosk disimpan sebagai hash SHA-256.

### Akun & data contoh (lokal)

`php artisan db:seed --class=DemoRelaxSeeder` (hanya untuk demo lokal; sandi contoh **wajib diganti** di produksi):

| Peran | Masuk di | Username | Sandi |
| --- | --- | --- | --- |
| Admin / staf Wafi Mart | http://localhost:8000/login | `admin` | `admin123` |
| Mitra Relax ("Relax Pijat Sehat") | http://localhost:3000 | `mitra` | `mitra123` |

- Santri **Ahmad Fauzan** — kartu `0012345678`, saldo **Rp150.000**
- Santri **Siti Aminah** — kartu `0098765432`, saldo **Rp75.000**
- PIN belanja keduanya `482917` (wajib tiap transaksi); batas harian Rp100.000. Mitra punya saldo bisa ditarik Rp70.000 (2 sesi kemarin).

### Menjalankan lokal

```bash
# 1. Backend (instans Wafi Mart + API Relax) — .env: INSTANS=wafimart
php artisan migrate:fresh --seed
php artisan db:seed --class=DemoRelaxSeeder
php artisan serve --host=127.0.0.1 --port=8000

# 2. Instance dompet Al Wafi (penghubung scan kartu) — port 8001
#    .env: PENGHUBUNG_TOKO_URL=http://127.0.0.1:8001, PENGHUBUNG_TOKO_RAHASIA=<acak, sama>
INSTANS=alwafi php artisan serve --host=127.0.0.1 --port=8001

# 3. FE Relax di port 3000 (proxy /api → :8000)
cd relax && npm install && npm run dev
```

FE juga bisa di-build (`cd relax && npm run build` → `relax/dist`) lalu diletakkan di path/domain yang sama dengan API (mis. `/relax/`); bila API beda domain, set `VITE_API_BASE` saat build. Kiosk dibuka di `#/kiosk`.

### API ringkas

| Metode & jalur | Fungsi |
| --- | --- |
| `POST /api/relax/masuk`, `POST /api/relax/keluar`, `GET /api/relax/saya` | Login / keluar / profil mitra (token Bearer) |
| `GET /api/relax/layanan`, `GET/POST/PUT /api/relax/kelola/layanan[/{id}]` | Daftar layanan aktif; kelola layanan & harga milik mitra |
| `GET /api/relax/kursi` | Daftar kursi aktif |
| `POST /api/relax/kartu`, `GET /api/relax/sesi`, `POST /api/relax/sesi`, `POST /api/relax/sesi/{id}/cek`, `POST /api/relax/sesi/{id}/hentikan`, `POST /api/relax/sesi/{id}/batal` | Cek kartu, mulai sesi, cek status belum pasti, hentikan, batalkan (hari sama) |
| `GET /api/relax/riwayat`, `GET /api/relax/laporan` | Riwayat & laporan penjualan |
| `GET /api/relax/saldo`, `POST /api/relax/saldo/tarik`, `POST /api/relax/saldo/tarik/{id}/batal`, `GET /api/relax/saldo/tarik/{id}/bukti` | Saldo & penarikan dari FE Relax |
| `GET/POST /api/relax/kiosk`, `POST /api/relax/kiosk/kode`, `DELETE /api/relax/kiosk/{id}` | Kelola perangkat kiosk (kode pasang & cabut) |
| `POST /api/relax/kiosk/pasang` (publik) | Perangkat kiosk menukar kode pasang → token perangkat |
| `GET /api/relax/kiosk/info`, `GET /api/relax/kiosk/sesi`, `POST /api/relax/kiosk/kartu`, `POST /api/relax/kiosk/sesi`, `POST /api/relax/kiosk/sesi/{id}/cek` | Layar kiosk (token `X-Kiosk-Token`) |

### Test

```bash
php artisan test --filter='RelaxTest|RelaxPinTest'
```

### Keputusan desain & batasan

- Backend Relax hanya hidup di **instans Wafi Mart** (`INSTANS=wafimart`); di instans Al Wafi rute `/api/relax/*` → 404.
- Paket **durasi tetap**; hitung mundur hanya di aplikasi (belum ada kontrol hardware kursi); hentikan lebih awal tanpa refund.
- Saldo Relax **digabung** dengan saldo kantin mitra, 100% ke mitra (biaya transfer dipotong saat penarikan).
- `asal=relax` ikut jatah batas harian bucket Wafi Mart (bukan jatah kantin) dan saklar "belanja kantin" wali tidak mematikannya; PIN tetap selalu wajib.
- Belum ada perubahan pada skrip deploy/VPS — migrasi, build `relax/dist`, dan penyajian FE perlu ditambahkan saat rilis `main`.
