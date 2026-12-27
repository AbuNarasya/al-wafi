# Rancangan HRD Lanjutan — rekrutmen, data karyawan, payroll lengkap, jurnal otomatis

Disusun 25 Des 2026 atas permintaan user. Status: **rancangan disetujui user 25 Des 2026 dengan empat koreksi (ditandai "keputusan user"). Tahap A dan B selesai dibuat 25 Des 2026.**
Melanjutkan `rencana-modul-hrd.md` (Fase 0–8 sudah jadi). Prinsip lama tetap: gaji per orang di balik brankas,
jurnal disetujui keuangan sebelum diposting, koreksi lewat jurnal balik, kode di cabang `fitur/hrd`.

## 1. Yang diminta dan keadaannya sekarang

| Permintaan | Keadaan | Pekerjaan |
|---|---|---|
| Rekrutmen | belum ada | baru |
| Data karyawan | dasar, kepegawaian, NPWP/rekening | tambah biodata, keluarga, pendidikan, kontrak, dokumen, jabatan |
| 1 Gaji pokok | ada | – |
| 2 Tunjangan fleksibel, bisa dialihkan | komponen bebas sudah ada, nominal diketik per orang | cara hitung otomatis + pengalihan |
| 3 Insentif | ada (isian per slip) | isian massal |
| 4 Lembur | ada (nominal diketik per slip) | hitung dari jam × tarif |
| 5 Tunjangan jabatan struktural & fungsional | satu komponen jabatan | master jabatan, rangkap jabatan, masa berlaku |
| 6 Rapel & prorata | belum ada | baru |
| 7 BPJS otomatis & manual | otomatis ada; dasar upah pengganti ada | nominal manual per orang per bulan |
| 8 Daftar ulang anak karyawan | belum terhubung ke gaji | baru |
| 9 Pinjaman karyawan | ada (otomatis, bisa ditunda) | – |
| 10 Daycare & kelebihan laundry ustadz | belum ada; laundry hanya mengenal santri | baru |
| 11 PPh 21 | ada (TER + hitung setahun) | 1 perbaikan, lihat bagian 7 |
| 12 Potongan absensi/telat | absensi karyawan belum ada | baru |
| 13 Pembayaran bertahap | satu paket hanya boleh satu pembayaran | ubah |

## 2. Data karyawan

- `hrd_biodata` (alamat, HP, kontak darurat, tempat/tanggal lahir); NIK masuk data rahasia brankas.
- `hrd_keluarga`: pasangan & anak. Anak yang bersekolah ditautkan ke `santri` → dasar potongan daftar ulang.
- `hrd_pendidikan`: riwayat; jenjang tertinggi yang diakui → dasar tunjangan pendidikan.
- `hrd_jabatan` (jenis: struktural | fungsional) & `hrd_jabatan_karyawan` (mulai, selesai) — boleh rangkap.
- `hrd_kontrak`: nomor, jenis, mulai, selesai, berkas. Pengingat 60 dan 30 hari sebelum habis di Tugas Saya.
- `hrd_dokumen`: KTP, KK, ijazah, SK, sertifikat — disk privat, tiap pembukaan dicatat.
- Karyawan keluar: tanggal & alasan, daftar periksa (pinjaman tersisa, barang inventaris, akun login).

## 3. Payroll

### 3.1 Cara hitung komponen
Tiap komponen (pendapatan/potongan) punya satu cara hitung, disetel HRD tanpa mengubah kode:

| Cara | Contoh |
|---|---|
| Nominal tetap per orang | gaji pokok |
| Tabel menurut pendidikan | S1 / S2 / S3 |
| Tabel menurut masa kerja | 0–2 th, 3–5 th, … dari tanggal masuk, naik sendiri |
| Tabel menurut jabatan | struktural & fungsional |
| Satuan × tarif | hari hadir, jam pelajaran, jam lembur |
| Persentase komponen lain | 5% × gaji pokok |
| Isian bulanan | insentif, bonus |

**Otomatis & manual untuk SEMUA tunjangan (keputusan user).** Tiap tunjangan punya mode bawaan (otomatis/manual), dan tiap
karyawan bisa dibuat berbeda:
- **Otomatis**: nominal dari cara hitung di atas, ikut berubah saat pendidikan, masa kerja, jabatan, atau kehadiran berubah.
- **Manual**: HRD mengetik nominalnya, berlaku terus sejak tanggal tertentu atau hanya untuk satu bulan (di slip).
- Slip dan layar proses gaji menandai baris manual serta menampilkan angka otomatisnya sebagai pembanding. Tombol
  "Kembalikan ke otomatis" selalu ada. Hitung ulang tidak pernah menimpa isian manual.

Nominal tabel dan isian manual dienkripsi brankas dan berlaku-mulai.
Komponen bisa ditambah atau dinonaktifkan kapan saja; slip lama menyimpan salinannya sendiri sehingga tak berubah.

### 3.2 Pengalihan tunjangan (guru pengganti)
`hrd_pengalihan`: tanggal, komponen, dari, kepada, jumlah satuan, alasan, pencatat.
- Nilai = jumlah jam × tarif **guru yang digantikan** (usulan) → total beban tetap.
- Slip yang digantikan: baris "Dialihkan ke …" minus; slip pengganti: baris "Pengganti …" plus.
- Pajak mengikuti yang menerima. Beban ikut bagian masing-masing karyawan.
- Ditolak bila jamnya melebihi jam mengajar yang digantikan bulan itu, atau paket bulan itu sudah diajukan.

### 3.3 Rapel dan prorata
- **Prorata** otomatis dari tanggal masuk/keluar untuk komponen bertanda "ikut prorata".
  **Dasarnya bisa diatur (keputusan user): hari kerja atau hari kalender.** Satu setelan bawaan untuk semua, dan tiap
  komponen boleh memilih dasar yang berbeda. Rumusnya hari aktif ÷ jumlah hari bulan itu, menurut dasar yang dipilih.
  Slip menyimpan dasar dan jumlah harinya, jadi mengubah setelan tidak mengubah slip yang sudah disetujui.
  Hari kerja dibaca dari pola kerja karyawan (mis. 5 atau 6 hari seminggu, bisa berbeda per kelompok) dikurangi kalender
  hari libur; keduanya disetel HRD. Komponen per satuan (jam, hadir) tidak diprorata lagi. Hasilnya bisa ditimpa manual.
- **Rapel** otomatis: gaji yang tanggal berlakunya mundur dibandingkan dengan slip yang sudah disetujui → selisih per bulan
  diusulkan di paket berjalan; HRD menerima atau menolak. Rapel manual juga bisa, wajib menyebut bulan & alasan.
- Rapel dipajaki pada bulan dibayar. Paket lama dan jurnalnya tidak dibuka lagi.

### 3.4 BPJS manual
Per karyawan per bulan: otomatis (bawaan) atau manual (bagian pegawai & yayasan diketik + alasan). Jurnal, slip, PPh 21,
dan pencocokan tagihan memakai angka yang dipakai slip.

**Batas yang ditetapkan saat tahap B dibuat:**
- Rapel otomatis hanya untuk komponen pendapatan, paling jauh 12 bulan ke belakang. Tidak dibandingkan: isian bulanan,
  komponen yang bulan itu diketik manual di slip, dan komponen yang cara hitungnya sudah diganti sejak slip itu.
- Rapel tidak mengubah dasar iuran BPJS bulan-bulan lalu. Dasar BPJS dihitung bulan penuh, tanpa prorata.
- Nama orang di baris pengalihan hanya tampil di slip; keterangan jurnal tetap nama komponennya saja.
### 3.5 Potongan yang terhubung ke modul lain
`hrd_potongan_karyawan`: karyawan, jenis, sumber, total, dibagi N bulan, sisa, persetujuan karyawan (berkas).

- **Daftar ulang anak**: HRD memilih tagihan daftar ulang anak yang tertaut, dibagi N bulan. Saat paket disetujui keuangan,
  pembayaran santri tercatat otomatis (metode "Potong gaji", tanpa rekening kas) dan tagihan berkurang. Tidak ada jurnal
  kedua: sisi kreditnya ada di jurnal gaji. Bila wali sudah membayar lewat jalur lain, potongan dibatasi sisa tagihan.
- **Daycare (keputusan user: diisi petugas)**: petugas mengisi per bulan karyawan, anak, dan jumlah hari/nominal, lalu mengunci
  bulannya → potongan masuk slip. Hak tersendiri; petugas tidak melihat gaji.
- **Kelebihan laundry ustadz (keputusan user: menyatu dengan modul Laundry yang ada)**, lihat 3.7.
- Bila potongan melewati batas yang disetel (usulan 50% upah, menurut PP 36/2021 — perlu dipastikan ke penasihat
  ketenagakerjaan), slip diberi peringatan dan sisanya bisa ditunda ke bulan berikutnya.

**Keputusan user 27 Des 2026 — satu aturan untuk semua kewajiban karyawan** (menggantikan butir di atas yang berbeda):
- Pinjaman, tagihan anak, daycare, kelebihan laundry, dan piutang lain cukup menyebut *berapa kali potong gaji* dan *mulai gaji
  bulan apa*. Tidak ada jadwal cicilan; jadwal hanya untuk pinjaman yang dibayar tunai / transfer.
- Tiap paket gaji memotong satu bagian sampai lunas. Penundaan diajukan karyawan (`hrd-penundaan`), diputus HRD, dan memundurkan
  pelunasan; bulan berikutnya tidak dobel.
- Potong gaji hanya lahir dari paket gaji. Pencatatan manualnya di pinjaman ditutup selama modul HRD aktif.
- Kewajiban jenis baru = satu baris di `hrd_jenis_piutang` (nama + akun), tanpa program baru.
- Mesinnya `App\Services\Hrd\PotonganTerhubung::sumber()`.

### 3.6 Absensi dan potongan telat
- Sumber data lewat satu pintu impor: berkas dari mesin absensi (tahap pertama), bisa ditambah absen lewat HP kelak.
- Jadwal kerja per kelompok karyawan + hari libur; izin, sakit, cuti disetujui atasan supaya tidak terpotong.
- Aturan potongan bertingkat disetel HRD: toleransi menit, lalu nominal atau persen tunjangan kehadiran per tingkat.
- Rekap bulanan ditinjau dan dikunci HRD sebelum masuk payroll; koreksi per hari wajib beralasan.
- Potongan absensi mengurangi beban gaji & penghasilan kena pajak (bukan utang ke pihak lain).

**Catatan tahap E (26 Des 2026):** tiga hak (`hrd-absensi`, `hrd-izin`, `hrd-setuju-izin`), semuanya tanpa brankas; aturan potongan memakai hak
`hrd-komponen-gaji`. Tap mentah tersimpan apa adanya dan rekap dihitung dari sana; mengunci bulan membekukan rekapnya, dan slip hanya membaca yang terkunci.
Susunan kolom berkas ditebak lalu bisa dibetulkan per mesin, sehingga merek mesin apa pun bisa dicoba. Pilihan bawaan yang belum dikonfirmasi user:
persen = dari tunjangan kehadiran sehari per kejadian; potongan sebulan paling banyak sebesar tunjangan kehadiran; jatah cuti 12 hari hanya informasi.
Belum ada: sif bergilir, absen lewat HP.

### 3.7 Laundry karyawan di modul Laundry
Sekarang `laundry` dan `tagihan_laundry` hanya mengenal santri (`id_santri` wajib). Perubahannya:
- Pemilik kantong = santri **atau** karyawan (`kode_karyawan` baru, `id_santri` jadi boleh kosong, CHECK: tepat satu terisi).
- Karyawan yang tinggal di asrama didaftarkan sebagai peserta laundry (ikhwan/akhwat mengikuti jenis kelamin).
- Petugas memakai layar yang sama: terima & timbang, periksa, cuci, siap diambil, serahkan, label. Karyawan dicari lewat
  nama; kartu dipakai bila kartunya sudah didaftarkan.
- Kuota & tarif kelebihan karyawan disetel tersendiri di Pengaturan Laundry, boleh ada kuota khusus per orang.
- Akhir bulan "Susun kelebihan" menghasilkan juga baris karyawan. Baris itu **tidak** menjadi tagihan santri, melainkan
  potongan gaji di paket bulan itu; dikecualikan bila perlu, seperti pada santri.
- Penahanan cucian karena tunggakan dan kabar ke portal wali tidak berlaku untuk karyawan.
- Risiko: modul Laundry sedang dipakai di produksi. Alur santri dijaga test yang ada, dan laundry karyawan ikut saklar HRD.

## 4. Pembayaran bertahap
- Satu paket boleh punya banyak **gelombang bayar**. HRD mencentang karyawan yang didahulukan → keuangan mencatat gelombang itu.
- **Tiap karyawan bisa dibayar penuh atau dicicil (keputusan user).** Saat menyusun gelombang, HRD memilih penuh (bawaan),
  persentase, atau nominal per orang. Sisanya bisa dimasukkan ke gelombang berikutnya sampai lunas.
- Status per slip: Belum → Dibayar sebagian → Lunas, dengan riwayat tiap pembayaran (tanggal, gelombang, rekening). Status ini
  terbuka tanpa brankas; nominalnya terenkripsi.
- Status paket: Disetujui → Dibayar sebagian → Dibayar. Layar menampilkan jumlah orang & total yang sudah dan belum dibayar.
- Jumlah seluruh cicilan seorang karyawan tak boleh melebihi gaji bersihnya, termasuk yang masih disiapkan di gelombang lain
  (dikunci saat menyusun, supaya tak terbayar dua kali). Slip menampilkan sudah dibayar dan sisanya.
- PPh 21, BPJS, dan potongan dihitung sekali saat paket disetujui; mencicil hanya mengubah kapan uangnya diterima.
- Gaji tunai ikut tersedia: gelombang dari rekening kas, dengan tanda terima.
- Pemeriksa silang: saldo Utang Gaji paket = total sisa gaji semua slip.

**Selesai dibangun 26 Des 2026** (`BayarGaji`, migrasi `100013`). Yang diputuskan saat mengerjakan:
- Pada cara B (berkas) keuangan hanya melihat JUMLAH orang per status, bukan namanya: nama ditambah total gelombang kecil
  sudah cukup untuk menebak gaji seseorang. Status per nama tampil bagi keuangan hanya pada cara A.
- Tanda terima tunai satu lembar potong per orang, bukan satu daftar tanda tangan, supaya penerima tak melihat gaji rekannya.
- Transfer hanya dari rekening jenis bank, tunai hanya dari jenis tunai.
- Pembayaran sebelum tahap ini terbaca sebagai gelombang 1 yang melunasi semua orang (`nominal` kosong = gaji bersih penuh).

## 5. Integrasi jurnal otomatis

Contoh satu karyawan (angka rekaan):

| Saat paket disetujui | Debet | Kredit |
|---|---:|---:|
| Beban gaji pokok, tunjangan, insentif, lembur (per bagian; sudah dikurangi potongan telat 50.000) | 4.450.000 | |
| Beban BPJS bagian yayasan | 300.000 | |
| Utang Gaji (diterima karyawan) | | 3.450.000 |
| Utang PPh 21 | | 10.000 |
| Utang BPJS (yayasan 300.000 + pegawai 120.000) | | 420.000 |
| Piutang karyawan (cicilan pinjaman) | | 200.000 |
| Piutang/pendapatan daftar ulang anak | | 500.000 |
| Pendapatan daycare 150.000 & laundry 20.000 | | 170.000 |
| **Jumlah** | **4.750.000** | **4.750.000** |

| Kejadian berikutnya | Jurnal |
|---|---|
| Tiap gelombang bayar | D Utang Gaji / K Bank atau Kas |
| Setor pajak & BPJS (sudah ada) | D Utang PPh 21, Utang BPJS / K Bank |
| Selisih tagihan BPJS (sudah ada) | D/K Beban BPJS lawan Utang BPJS |
| Persetujuan dibatalkan | jurnal dibalik; cicilan pinjaman, pembayaran daftar ulang, potongan layanan ikut batal |

- Akun daftar ulang diambil dari jenis biaya tagihannya (piutang bila sudah diakrualkan, pendapatan bila belum), bukan dipilih HRD.
- Akun komponen, daycare, laundry dipetakan keuangan sekali di Akun Penggajian. Belum lengkap = paket tak bisa diajukan.
- Persetujuan tak bisa dibatalkan selama ada gelombang yang sudah dibayar.
- Keuangan tetap melihat jumlah per akun & bagian. Pengecualian: potongan daftar ulang terlihat per anak di pembayaran santri.

## 6. Rekrutmen
- **Lowongan**: posisi, bagian, kebutuhan orang, syarat, batas waktu, status; diajukan dan disetujui.
- **Pelamar**: masuk lewat formulir publik per lowongan (data & berkas) atau diketik HRD.
- **Tahap**: Lamaran → Seleksi berkas → Tes / microteaching → Wawancara → Penawaran → Diterima / Ditolak / Cadangan.
  Nilai & catatan tiap penilai; perbandingan pelamar per lowongan.
- **Penawaran** gaji disimpan terenkripsi di brankas.
- **Diterima → Jadikan karyawan**: biodata, pendidikan, berkas, jabatan, dan kontrak tersalin; gaji ditetapkan HRD.
- Data pelamar yang tidak diterima dihapus otomatis setelah masa simpan (usulan 12 bulan); persetujuan pelamar diminta di formulir.
- Hak terpisah: penilai hanya melihat pelamar lowongannya, tanpa gaji.

**Catatan tahap F (26 Des 2026):** tiga hak (`hrd-rekrutmen`, `hrd-setuju-lowongan`, `hrd-nilai-pelamar`); pengaju tak bisa menyetujui sendiri.
Penilai juga tidak melihat kontak, alamat, dan nilai penilai lain. Masa simpan diatur per lowongan (bawaan 12 bulan), dihitung dari perpindahan
tahap terakhir, dan disalin ke pelamar saat melamar. Jejak audit tanpa nama pelamar karena jejak tak bisa dihapus. Lamaran ganda diterima lalu
ditandai di layar HRD, supaya formulir tak membocorkan siapa yang sudah melamar. Email pelamar tidak disalin ke karyawan (kolomnya di brankas).

## 7. Temuan pada kode yang ada
Formulir Komponen Gaji menyebut potongan bertanda "Kena PPh 21" mengurangi penghasilan kena pajak, tetapi
`Penggajian::hitungSlip` hanya menjumlah komponen pendapatan ke bruto. Jadi tanda itu belum berpengaruh untuk potongan.
Wajib dibetulkan sebelum potongan absensi dipakai. **Sudah dibetulkan di tahap B**: potongan bertanda "Kena PPh 21" kini mengurangi
bruto PPh 21 pada slip yang dihitung setelahnya.

**Catatan tahap C (26 Des 2026):** karyawan di laundry dicari lewat nama saja; tap kartu karyawan belum tersedia. Daycare & laundry
masuk slip setelah bulannya dikunci / diterbitkan. Batas potongan (bawaan 50%) hanya memperingatkan, tidak menahan pengajuan.

## 8. Kelebihan, kekurangan, dan risiko

| Kelebihan | Kekurangan / risiko | Penanganan |
|---|---|---|
| Potongan anak, pinjaman, layanan lunas sendiri di modul asalnya | Satu persetujuan mengubah banyak modul | satu transaksi database: semua jadi atau semua batal; test pembatalan |
| HRD mengatur tunjangan tanpa programmer | Banyak pengaturan awal, aturan salah berdampak ke semua orang | pratinjau perbandingan dengan bulan lalu sebelum diajukan |
| Tunjangan bisa manual kapan saja | Angka manual bisa terlupa dan tak ikut berubah | daftar "tunjangan manual" per bulan di layar proses gaji |
| Pembayaran bertahap terlacak per orang | Status bayar per orang terlihat tanpa brankas | nominal tetap terenkripsi |
| Absensi langsung memotong | Data mesin bisa keliru → gaji salah | rekap ditinjau & dikunci HRD |
| Formulir lamaran publik | Spam & data pribadi pelamar | pembatas kirim, berkas privat, hapus otomatis |

## 9. Tahap pengerjaan

| Tahap | Isi | Ukuran | Bergantung pada |
|---|---|---|---|
| A | Data karyawan lengkap: biodata, keluarga, pendidikan, jabatan, kontrak, dokumen | S | – |
| B | Cara hitung komponen (otomatis & manual), pola kerja & hari libur, jabatan, insentif & lembur massal, pengalihan, prorata, rapel, BPJS manual, perbaikan bagian 7 | B | A |
| C | Potongan terhubung: daftar ulang anak, daycare, laundry karyawan di modul Laundry + jurnalnya | B | A |
| D | Pembayaran bertahap, cicilan per orang & gaji tunai | S | – |
| E | Absensi, izin/cuti (memakai pola kerja & hari libur dari B), potongan telat (**selesai 26 Des 2026**; pencocokan akhir menunggu L3 & L7) | B | B |
| F | Rekrutmen (**selesai 26 Des 2026**) | S | A |

Tiap tahap: migrasi `hrd_`, test, artikel `docs/bantuan-staf/hrd.md`, lalu uji di hrd_dev dengan data rekaan.
Sesudahnya tetap jalan paralel 1–2 bulan sebelum dipakai penuh.

## 10. Keputusan

| # | Pertanyaan | Jawaban |
|---|---|---|
| L1 | Tarif guru pengganti | tarif guru yang digantikan (usulan, tidak dikoreksi user) |
| L0 | Tunjangan otomatis atau manual | **user: semua tunjangan punya keduanya** |
| L2 | Dasar prorata | **user: bisa diatur, hari kerja atau hari kalender** (bawaan hari kerja, usulan) |
| L3 | Sumber absensi | impor berkas mesin absensi dulu (perlu contoh berkas & merek mesin) |
| L4 | Pembayaran per orang | **user: bisa penuh, bisa dicicil** |
| L5 | Daycare & laundry ustadz | **user: daycare diisi petugas; laundry menyatu dengan modul Laundry yang ada**; pendapatan milik yayasan (usulan) |
| L6 | Pelamar | formulir publik per lowongan + isian HRD (usulan, tidak dikoreksi user) |
| L7 | Aturan potongan telat | belum dijawab; perlu aturan yang berlaku sekarang (menit & nominal) |
