# Relax — POS Kursi Pijat

FE terpisah untuk layanan **kursi pijat** mitra penyedia jasa (Instans **Wafi Mart**).
Backend & API tetap di aplikasi Laravel repo ini (`/api/relax/*`), akun memakai **akun mitra** yang sama
(`users.id_mitra`) dan hanya boleh dipakai mitra yang ditandai **penyedia jasa Relax**.

## Fitur

- **Login mitra** — username & kata sandi akun mitra (token Bearer di localStorage).
- **Kasir** — pilih paket layanan → pilih kursi → scan kartu santri (dompet kartu) → PIN belanja (wajib tiap transaksi) → sesi berjalan dengan hitung mundur; hentikan atau batalkan sesi.
- **Layanan** — mitra menambah, mengubah nama/durasi/harga, dan mengaktifkan/menonaktifkan paket layanannya sendiri.
- **Kiosk** — layar mandiri di tablet/HP: dipasangkan sekali dengan kode 6 karakter dari tab **Kiosk** akun mitra; santri memilih paket, kursi, scan kartu, dan bayar sendiri.
- **Riwayat** — daftar sesi per rentang tanggal (batalkan sesi hari yang sama, cek status belum pasti).
- **Laporan** — total penjualan, jumlah sesi, per hari, per layanan.
- **Saldo** — saldo mitra (gabungan penjualan kantin & Relax), ajukan penarikan, batalkan pengajuan, lihat bukti transfer.

## Menjalankan (demo lokal)

- Backend Laravel (instans **Wafi Mart** + API Relax): `php artisan serve --port=8000` → http://localhost:8000
- Instance dompet **Al Wafi** (penghubung scan kartu): `INSTANS=alwafi php artisan serve --port=8001`
  (`.env`: `PENGHUBUNG_TOKO_URL=http://127.0.0.1:8001`, `PENGHUBUNG_TOKO_RAHASIA=…` sama di keduanya)
- FE Relax: `cd relax && npm install && npm run dev` → http://localhost:3000 (proxy `/api` ke `:8000`)

Data contoh: `php artisan db:seed --class=DemoRelaxSeeder`

| Peran | Masuk di | Username | Sandi |
|---|---|---|---|
| Admin / staf Wafi Mart | http://localhost:8000/login | `admin` | `admin123` |
| Mitra Relax | http://localhost:3000 | `mitra` | `mitra123` |

Santri contoh (taskan kartu di FE Relax):
- **Ahmad Fauzan** — kartu `0012345678`, saldo Rp150.000
- **Siti Aminah** — kartu `0098765432`, saldo Rp75.000
- PIN belanja keduanya `482917` — **wajib di setiap transaksi Relax** (berapa pun nominalnya). Batas harian Rp100.000. Mitra punya saldo bisa ditarik Rp70.000 (2 sesi kemarin).

## Build

```bash
cd relax
npm run build      # hasil di relax/dist (index.html + assets)
```

`base: './'` + hash routing (`#/kasir`, `#/kiosk`, …) membuat `dist/` bisa diletakkan di path mana pun pada
domain yang sama dengan API (mis. `https://erp.al-wafi.sch.id/relax/`) tanpa ubah konfigurasi.
Bila API beda domain, set `VITE_API_BASE=https://domain-api` saat build.

## Alur uang singkat

1. Scan kartu santri → potong **dompet santri** di ERP Al Wafi lewat penghubung (`asal=relax`).
2. Sesi tercatat di `penjualan_mitra` (nomor `RX-…`) + `relax_sesi` → masuk saldo mitra yang sama dengan kantin.
3. Jurnal malam (`mitra:jurnal-penjualan`, Wafi Mart): D Piutang ke Al Wafi / K Hutang ke Mitra Kantin.
4. Mitra mengajukan penarikan di tab **Saldo** → petugas Wafi Mart transfer manual + unggah bukti (menu Mitra Kantin › Penarikan Saldo).

Butuh bantuan? Lihat `docs/bantuan-staf/wafimart.md` bagian Relax.
