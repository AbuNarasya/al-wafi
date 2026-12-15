# Rencana Pengembangan Grup Modul HRD — ERP Al Wafi

Disusun 14 Des 2026. Status: **rencana — belum ada kode.**

## A. Keputusan yang sudah disepakati

1. **Dikembangkan terpisah sampai final.** Cabang `fitur/hrd` (folder kerja & database lokal sendiri). Arus kode satu arah: perbaikan ERP ditarik ke HRD, tidak sebaliknya. HRD tidak dikirim ke dev-coba. Menu HRD di balik saklar `HRD_AKTIF`.
2. **Karyawan & Pinjaman Karyawan pindah ke grup HRD** — "pindah rumah": tabel, data, jurnal lama dan kunci hak (`karyawan`, `pinjaman-karyawan`) tetap; hanya letak menunya yang berubah.
3. **Jurnal otomatis, disetujui keuangan** sekali per periode gaji sebelum diposting. Koreksi = jurnal balik + proses ulang, bukan menyunting jurnal.
4. **Kerahasiaan gaji opsi B.** Hanya peran HRD yang membuka data gaji (admin tidak menembus). Kolom gaji per orang, rekening, dan NPWP dienkripsi dengan kunci yang dibuka kata sandi HRD. IT hanya melihat struktur; akses pemeliharaan atas persetujuan HRD, berwaktu, tercatat. Pengujian memakai data gaji rekaan.

## B. Keputusan yang masih ditunggu dari HRD / keuangan

| # | Pertanyaan | Dibutuhkan sebelum |
|---|---|---|
| K1 | Transfer gaji: bendahara melihat nominal per orang, atau HRD membuat berkas transfer bank dan keuangan hanya menyetujui total? | Fase 7 |
| K2 | Pinjaman karyawan tetap terbuka bagi keuangan (tidak dienkripsi)? Saran: ya. | Fase 2 |
| K3 | Daftar komponen gaji (pokok, tunjangan, insentif mengajar, lembur, potongan lain) dan mana yang tetap / tidak tetap. | Fase 3 |
| K4 | Program BPJS yang diikuti (Kesehatan, JHT, JKK, JKM, JP) dan siapa menanggung apa. | Fase 5 |
| K5 | Pemetaan akun: beban gaji per unit / bagian, utang gaji, utang PPh 21, utang BPJS, piutang karyawan. Diisi keuangan. | Fase 6 |
| K6 | Siapa pemegang kunci cadangan (amplop pimpinan yayasan, atau dibagi dua orang)? | Fase 1 |
| K7 | Slip gaji sampai ke karyawan lewat apa: dicetak HRD, PDF berkata sandi lewat email, atau dibuka karyawan sendiri di aplikasi? | Fase 8 |
| K8 | Perlukah absensi, cuti, dan kontrak di tahap pertama, atau setelah penggajian berjalan? | Fase 9 |

## C. Tahapan

Ukuran: **K** kecil · **S** sedang · **B** besar.

### Fase 0 — Penyiapan (K)
- Cabang `fitur/hrd` dari `main`, folder kerja terpisah (git worktree), database lokal `al_wafi_hrd`.
- Saklar `HRD_AKTIF` (bawaan mati) dan grup menu HRD kosong.
- Instans uji `hrd_dev` di VPS: salinan DB produksi untuk COA, periode, unit; dikunci kata sandi (basic auth), tanpa email/WA keluar. Data gaji di sana selalu rekaan.
- Aturan: modul Karyawan & Pinjaman di jalur ERP hanya menerima perbaikan bug sampai HRD rilis.

### Fase 1 — Fondasi keamanan (B) — *harus lebih dulu, semua data gaji bergantung padanya*
- Peran HRD dan hak `hrd-gaji`; pemeriksaan hak yang **tidak** diloloskan untuk admin super.
- **Brankas kunci:** satu kunci data acak; dibungkus terpisah untuk tiap anggota HRD memakai kata sandi brankas masing-masing (terpisah dari kata sandi login). Kunci terbuka hanya selama sesi HRD dan tak pernah tersimpan terbuka di server, `.env`, repo, atau cadangan.
- Kunci cadangan (K6), cara menambah / mencabut anggota HRD, ganti kata sandi brankas.
- Log akses data gaji (siapa, kapan, apa).
- Permintaan akses pemeliharaan IT: diajukan di aplikasi → disetujui HRD → berlaku terbatas → tercatat.
- Test: data di database & hasil `pg_dump` tak terbaca; admin ditolak; kunci yang hilang tanpa cadangan = data tak terbuka.

### Fase 2 — Data kepegawaian (S) — *dikerjakan 15 Des 2026*
Terlaksana: kolom terbuka di `karyawan` (+ tanggal keluar, jenis kelamin); NPWP & rekening di tabel
terpisah `hrd_karyawan_rahasia` (terenkripsi; model Karyawan tetap terbaca modul lain walau brankas
terkunci); riwayat `hrd_riwayat_karyawan` (nilai rahasia tak dicatat); impor CSV dengan pratinjau
(sel kosong = tak diubah, berkas sementara terenkripsi); menu & matriks hak pindah ke grup HRD; plus
**ganti kode cadangan** dan **rotasi kunci data** (`hrd_brankas.versi`, `BrankasHrd::KOLOM_RAHASIA`).
K2 diputus user: pinjaman karyawan tetap terbuka bagi keuangan.

Rencana awal:
- Tambahan kolom `karyawan` (boleh kosong, aman bagi data produksi): tanggal masuk, status kepegawaian, golongan, unit bisnis, status PTKP, nomor BPJS; NPWP & rekening gaji **terenkripsi**.
- Riwayat perubahan data pegawai.
- Impor massal data pegawai dari Excel.
- Menu Karyawan & Pinjaman Karyawan pindah ke grup HRD (aktif bila saklar menyala).

### Fase 3 — Struktur gaji (S) — *dikerjakan 15 Des 2026*
Terlaksana: `hrd_komponen_gaji` (terbuka, hak `hrd-komponen-gaji`, diisi 9 contoh yang boleh diubah —
daftar asli menunggu K3), templat per golongan/jabatan (nominal terenkripsi — keputusan user),
`hrd_gaji_karyawan` berlaku-mulai (nominal terenkripsi, NULL = dihentikan, kenaikan = baris baru),
layar Gaji Karyawan / Templat Gaji (balik brankas.hrd) / Komponen Gaji. Komponen terpakai: jenis &
sifat terkunci, tak bisa dihapus. Hanya komponen TETAP yang diatur per karyawan.

Rencana awal:
- Master komponen gaji: pendapatan / potongan, tetap / tidak tetap, kena PPh 21 atau tidak, dasar BPJS atau tidak.
- Templat gaji per golongan / jabatan; nilai per karyawan (terenkripsi), berlaku mulai tanggal tertentu.

### Fase 4 — PPh 21 (B) — *dikerjakan 15 Des 2026*
Terlaksana: `hrd_aturan_pph21` berlaku-mulai (TER A/B/C + harian dari Lampiran PP 58/2023, PTKP, biaya
jabatan, Pasal 17 — terbuka, hak `hrd-aturan-pajak`, layar Aturan Pajak dengan "versi baru"), mesin
`App\Services\Hrd\Pph21` (TER Jan–Nov, hitung setahun di masa terakhir, lebih dipotong = negatif), layar
Simulasi PPh 21 (balik brankas, tak menyimpan). Patokan test = contoh Tuan A & Tuan B Lampiran PMK 168/2023
(cocok sampai rupiah). Anggapan sementara: PPh 21 dipotong dari gaji pegawai (gross-up menunggu jawaban
HRD no. 17). Premi JKK/JKM & iuran JHT/JP masih isian manual sampai Fase 5. Pegawai tidak tetap / TER
harian belum dihitung (tabelnya sudah tersimpan).

Rencana awal:
- Masa Januari–November: tarif efektif rata-rata (TER) kategori A/B/C menurut PTKP.
- Masa Desember / keluar kerja: hitung ulang setahun dengan tarif Pasal 17, selisih ditagih / dikembalikan.
- Tabel tarif & PTKP disimpan sebagai pengaturan berlaku-mulai (aturan pajak berubah).
- Test memakai contoh hitungan resmi DJP.

### Fase 5 — BPJS (S) — *dikerjakan 15 Des 2026*
Terlaksana: `hrd_aturan_bpjs` per program berlaku-mulai (Kesehatan 4+1% batas Rp12 jt; JHT 3,7+2%; JP 2+1%
batas Rp10.547.400 → Rp11.086.300 sejak Mar 2026; JKK 0,24% ANGGAPAN kelas sangat rendah; JKM 0,3%), satu hak
dengan Aturan Pajak; `hrd_kepesertaan_bpjs` (program diikuti — tanpa baris = ikut semua; dasar upah pengganti
TERENKRIPSI), `App\Services\Hrd\Bpjs`, layar BPJS Karyawan (balik brankas) & Aturan BPJS. Simulasi PPh 21 kini
menghitung BPJS otomatis per bulan (premi Kes/JKK/JKM yayasan → bruto; iuran JHT/JP pegawai → pengurang neto).
Batas BAWAH upah (UMK) dan iuran anggota keluarga tambahan BPJS Kesehatan belum ditangani.

Rencana awal:
- Tarif dan batas atas upah per program sebagai pengaturan berlaku-mulai.
- Hitung bagian karyawan (dipotong dari gaji) dan bagian pemberi kerja (beban).

### Fase 6 — Proses gaji bulanan (B) — *inti; 6a dikerjakan 15 Des 2026*
Disetujui user 15 Des: akun beban PER KOMPONEN (dipecah per bagian); cicilan pinjaman masuk JURNAL GAJI
YANG SAMA (catatan cicilan ditautkan ke jurnal itu); pencatatan AKRUAL lewat Utang Gaji (dilunasi di Fase 7).

**6a terlaksana:** `hrd_paket_gaji` (satu per bulan, status draf…), `hrd_slip_gaji` (snapshot terbuka PTKP/
bagian/unit/masa terakhir; `isian` & `rincian` JSON TERENKRIPSI), `hrd_pph21_awal` (saldo awal tahun berjalan
di luar aplikasi), `App\Services\Hrd\Penggajian`. Karyawan layak = sudah masuk & aktif, atau keluar di bulan
itu. Slip = komponen tetap akhir bulan + isian tidak tetap; BPJS; PPh 21 TER, masa terakhir (Des/bulan
keluar) = setahun − PPh yang sungguh sudah dipotong (slip lalu + saldo awal); cicilan = termin jatuh tempo −
terbayar − yang tertahan di paket lain belum disetujui (HRD boleh menimpa). Peringatan per slip.
Belum: pro-rata karyawan masuk/keluar di tengah bulan; THR/bonus memakai TER yang sama (sesuai PP 58).

**6b terlaksana (15 Des 2026):** `hrd_komponen_gaji.kode_coa` + `hrd_akun_penggajian` (utang gaji/PPh 21/
BPJS, beban BPJS) di layar Akun Penggajian; `App\Services\Hrd\JurnalGaji`: ajukan (hitung ulang, tolak bila
ada peringatan / akun belum lengkap, simpan ringkasan jurnal TERBUKA per akun·bagian·unit), setujui (posting
persis ringkasan, sumber `Penggajian`, tanggal akhir bulan, ref `GJ-YYYY-MM`; cicilan dicatat lewat
`PinjamanKaryawanService::catatPotongGaji` tanpa jurnal kedua; PENGAJU TAK BOLEH MENYETUJUI SENDIRI), tolak
(catatan wajib), batalkan (jurnal balik + cicilan dibatalkan, kembali Draf). Hak baru `hrd-persetujuan-gaji`
(keuangan, tanpa brankas); Tugas Saya + notifikasi. Pengaman tambahan: sesi brankas hanya sah untuk
pengguna yang membukanya.

Rencana awal:
- Paket gaji per periode: **Draf → Diajukan → Disetujui keuangan (jurnal diposting) → Dibayar**; ditolak → kembali Draf dengan catatan.
- Perhitungan di sesi HRD (butuh kunci terbuka): komponen, PPh 21, BPJS, **potongan cicilan pinjaman** lewat cara bayar baru "potong gaji" di `PinjamanKaryawanService` (saldo pinjaman tetap satu sumber).
- Saat **Diajukan**: sistem menyimpan jurnal yang sudah dijumlah per akun & unit (terbuka) — itulah yang dilihat keuangan.
- Layar persetujuan keuangan: pratinjau jurnal, rekap per akun, perbandingan dengan bulan lalu, tombol setujui / tolak. Muncul di Tugas Saya + notifikasi.
- Posting lewat `PostingService` dengan sumber jurnal baru `Penggajian` (didaftarkan di `SumberModul`); taat kunci periode. Pembatalan lewat `ReversalService`.
- Setiap jurnal tertaut ke paket gajinya.

### Fase 7 — Pembayaran, setoran, rekonsiliasi (S)
- Pembayaran gaji, setor PPh 21, dan bayar iuran BPJS lewat **Pengajuan Pembayaran / Kas Keluar** yang sudah ada (bentuk berkas transfer menurut K1).
- Rekonsiliasi BPJS: tagihan asli dibandingkan utang iuran hasil payroll; selisih menjadi jurnal penyesuaian yang **disetujui keuangan**.

**K1 diputus (15 Des): kedua cara disediakan**, dipilih HRD. **7a terlaksana** (bukan lewat Pengajuan Pembayaran /
Kas Keluar — jurnal langsung, supaya gaji per orang tak masuk dokumen keuangan pada cara B):
- Setelan `cara_bayar_gaji` di `hrd_pengaturan` (HRD → Pembayaran Gaji, di balik brankas; tiap perubahan → log brankas
  kejadian `pengaturan`). Cara A `rincian`: daftar nama/bank/rekening/nominal disimpan TERBUKA di `hrd_pembayaran_gaji.rincian`
  dan tampil di layar Persetujuan Gaji (+ unduh Excel). Cara B `berkas`: keuangan hanya melihat jumlah orang & total;
  HRD mengunduh CSV umum (No, Nama, Bank, No Rekening, Atas Nama, Nominal, Keterangan) — `sidik` sha256 saat disiapkan,
  unduhan ditolak bila data berubah. Format unggah bank tertentu menunggu contoh dari bank yayasan.
- Alur (`App\Services\Hrd\BayarGaji`): paket Disetujui → HRD **Siapkan** (tolak bila gaji bersih minus / rekening belum
  lengkap / total ≠ Utang Gaji ringkasan jurnal) → keuangan **Catat pembayaran** (rekening kas/bank aktif + tanggal; jurnal
  `BG-YYYY-MM` D Utang Gaji / K Bank, sumber `Penggajian`; penyiap tak boleh mencatat sendiri) → paket **Dibayar**.
  Batal bayar = jurnal dibalik, kembali Siap. HRD boleh **Tarik** selagi Siap (rincian terbuka dihapus). Membatalkan
  persetujuan paket ikut menarik pembayaran Siap; paket Dibayar tak bisa dibatalkan sebelum pembayarannya dibatalkan.
- Satu pembayaran berlaku per paket (indeks unik parsial). Tugas Saya keuangan: "gaji siap dibayar menunggu dicatat".
- Belum: gaji tunai (karyawan tanpa rekening harus dilengkapi rekeningnya dulu), sebagian dibayar.

**7b terlaksana (15 Des 2026)** — `hrd_setoran_gaji`, satu baris per (paket, jenis): `pph21`, `bpjs_kesehatan`,
`bpjs_ketenagakerjaan` (JHT/JKK/JKM/JP). Dibuat saat paket disetujui (`App\Services\Hrd\SetorGaji::buatUntuk`); ringkasan
jurnal kini menyimpan `bpjs_badan` (total per badan, tanpa angka per orang). Paket lama tanpa `bpjs_badan` dilengkapi dari
slip HANYA saat HRD membuka Tagihan BPJS (halaman keuangan tak pernah menyentuh brankas).
- Status: `tagihan` (BPJS menunggu HRD) → `siap` bila tagihan = payroll, atau `penyesuaian` bila berbeda → keuangan (BUKAN
  pengisi tagihan) setujui (jurnal `PB-YYYY-MM-KES/TK`: selisih lebih D Beban BPJS dibagi sebanding beban BPJS per
  bagian·unit bulan itu / K Utang BPJS; selisih kurang kebalikannya; tanggal dipilih, bawaan akhir bulan) atau kembalikan ke
  HRD → `siap` → keuangan setor (`SG-YYYY-MM-PPH/KES/TK`: D Utang PPh 21 / Utang BPJS, K Bank sebesar tagihan; bukti
  NTPN / nomor bukti wajib) → `disetor`. PPh 21 langsung `siap` sebesar utang.
- Batal setor & batal penyesuaian = jurnal dibalik. Tagihan tak bisa diubah HRD sesudah penyesuaian dijurnal. Membatalkan
  persetujuan paket ditolak selama ada setoran/penyesuaian berjurnal; selain itu baris setoran dihapus.
- Jatuh tempo: PPh 21 & BPJS TK tgl 15, BPJS Kesehatan tgl 10 bulan berikutnya (penanda "lewat"). Halaman keuangan
  menampilkan saldo buku besar Utang PPh 21 & Utang BPJS. Tugas Saya: setoran siap, selisih menunggu, tagihan belum diisi (HRD).
- Belum: denda / bunga keterlambatan (lewat kas keluar biasa), setoran sebagian, pembetulan SPT / penyesuaian PPh 21
  (dikoreksi lewat gaji bulan berikutnya).

### Fase 8 — Laporan & slip (S)
- Rekap gaji per periode / unit, rekap PPh 21 (bahan e-Bupot), rekap BPJS.
- Slip gaji per karyawan (cara penyampaian menurut K7).
- Bukti potong tahunan menyusul bila dibutuhkan.

**Terlaksana (15 Des 2026):** `App\Services\Hrd\LaporanGaji` + `Hrd\LaporanGajiController` (semua di balik brankas).
Slip: `/hrd/penggajian/{id}/cetak` (semua slip, atau `?slip=`; `?pdf=1` → PDF A5 dompdf), cap DRAF bila paket belum
disetujui, rekening disamarkan ••••1234. Laporan `/hrd/laporan-gaji` (rekap per orang + per unit·bagian),
`/pph21?tahun=` (per masa + setahun per karyawan, NPWP; paket belum disetujui hanya bila dicentang), `/bpjs` (per orang
per program + per program); unduh Excel/CSV/PDF. Setiap cetak/unduh dicatat di log akses brankas (kejadian `unduh`).
1721-A1 (butuh NIK) belum.

**8b terlaksana (15 Des 2026, K7 = email aktif terverifikasi):** `App\Services\Hrd\EmailSlip`. Email karyawan di data
rahasia (terenkripsi); HRD kirim tautan verifikasi (7 hari, sekali pakai, tautan baru menggugurkan yang lama) →
karyawan membuka `/slip-gaji/verifikasi/{token}` TANPA akun dan membuat sandi PDF. Sandi disegel kunci turunan token;
token disimpan terenkripsi kunci brankas → hanya HRD (brankas terbuka) yang memindahkannya ke `sandi_slip` (serap).
Status terbaca tanpa brankas lewat HMAC alamat; ganti email = verifikasi gugur. Kirim slip: paket disetujui/dibayar,
karyawan aktif & terverifikasi, PDF dikunci sandi karyawan, SINKRON bertahap 10 per permintaan (antrean tak memegang
kunci brankas & tabel antrean tak terenkripsi), jejak `hrd_kiriman_slip` + log brankas. hrd_dev MAIL_MAILER=log.

### Fase 9 — Opsional (diputuskan K8)
- Absensi, cuti, kontrak & masa kerja. Bila absensi memengaruhi gaji (potongan, lembur), dikerjakan sebelum Fase 6 final.

### Fase 10 — Rilis (S)
1. Suite test penuh + uji di `hrd_dev` bersama HRD & keuangan.
2. Gabung `fitur/hrd` ke cabang kerja → rilis seperti biasa dengan saklar `HRD_AKTIF` **mati** (kolom baru kosong, tak mengubah perilaku ERP).
3. Siapkan brankas: anggota HRD, kunci cadangan; isi pemetaan akun (keuangan); impor data pegawai.
4. **Jalan paralel 1–2 bulan:** gaji tetap dibayar cara lama, sistem menghitung sebagai pembanding (tanpa posting). Selisih dibahas sampai nol.
5. Nyalakan saklar → periode gaji pertama diposting dari sistem.

## D. Risiko & penanganannya

| Risiko | Penanganan |
|---|---|
| Kata sandi brankas & kunci cadangan hilang → data gaji tak terbuka selamanya | Kunci cadangan wajib sebelum data asli masuk; uji pemulihan sekali saat rilis |
| Salah rumus PPh 21 / BPJS terbawa ke banyak jurnal | Test dari contoh resmi, jalan paralel, persetujuan keuangan per periode |
| Cabang HRD tertinggal jauh dari ERP | Tarik perkembangan ERP ke `fitur/hrd` tiap pekan |
| Gaji tertahan karena persetujuan keuangan terlambat | Tenggat di Tugas Saya + notifikasi; batas tanggal proses ditetapkan bersama |
| Masalah data gaji tak bisa ditelusuri IT | Disengaja; akses pemeliharaan lewat persetujuan HRD berwaktu |
| Repo publik | Hanya struktur & rumus yang terbuka; kunci dan data tak pernah masuk repo / log Actions |

## E. Urutan kerja yang disarankan

Fase 0 → **1** → 2 → 3 → 4 & 5 (bisa berdampingan) → **6** → 7 → 8 → 10, dengan Fase 9 disisipkan sesuai K8. Setiap fase diakhiri uji di `hrd_dev` dan persetujuan HRD sebelum fase berikutnya.
