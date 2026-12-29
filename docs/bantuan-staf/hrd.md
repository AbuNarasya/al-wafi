Panduan grup menu **HRD**: brankas gaji, data kepegawaian, gaji, PPh 21, BPJS, persetujuan keuangan, pembayaran, dan slip. Jalur menu ditulis persis seperti di sidebar dengan tanda › (grup › sub-grup › menu), dan hak akses disebut dengan nama modulnya seperti di layar Hak Akses Modul. Bila hak Anda kurang, mintalah kepada admin. Asisten Bantuan tidak bisa melihat gaji siapa pun.

## Di mana menu Data Karyawan dan Pinjaman Karyawan setelah modul HRD aktif?
kata kunci: menu karyawan pindah, menu karyawan hilang, pinjaman karyawan di mana, data karyawan, data pegawai, menu HRD

Selama modul HRD aktif, keduanya berada di grup HRD: **HRD › Karyawan › Karyawan Aktif** dan **HRD › Karyawan › Pinjaman Karyawan**. Sebelumnya menu Karyawan ada di SETTING AWAL dan Pinjaman Karyawan di KEUANGAN. Yang berpindah hanya menunya; data dan haknya tetap sama (hak Data Karyawan dan hak Pinjaman Karyawan). Bila panduan lain masih menyebut letak lama, cari menunya di grup HRD.

## Di mana melihat data karyawan yang sudah berhenti atau nonaktif?
kata kunci: karyawan nonaktif, karyawan tidak aktif, mantan karyawan, pegawai lama, arsip karyawan, karyawan berhenti, alasan berhenti, karyawan aktif

Karyawan dipisah menjadi dua menu, seperti Santri Aktif dan Santri Keluar:
- **HRD › Karyawan › Karyawan Aktif**: hanya yang masih bekerja. Tambah karyawan dan impor dari Excel ada di sini.
- **HRD › Karyawan › Karyawan Nonaktif**: yang sudah berhenti, dengan tanggal masuk dan keluar. Yang terakhir keluar ada di atas.

Karyawan berpindah daftar sendiri saat statusnya berubah: lewat tab **Karyawan Keluar** di Profil, atau isian **Status** di tombol **Ubah**. Butuh hak Data Karyawan (Lihat). Kolom **Alasan** hanya tampil bagi yang punya hak Profil Karyawan, Jabatan & Kontrak (HRD).

## Di mana letak tiap menu HRD?
kata kunci: daftar menu HRD, sub grup HRD, cari menu HRD, pengaturan HRD, payroll, administrasi HRD, rekrutmen

Grup HRD dibagi lima. Menu yang tampil hanya yang haknya Anda miliki.
- **Pengaturan**: Pola Kerja & Hari Libur, Aturan Absensi, Aturan Pajak, Aturan BPJS, Komponen Gaji, Jabatan.
- **Rekrutmen**: Lowongan & Pelamar, Persetujuan Lowongan, Penilaian Pelamar.
- **Karyawan**: Karyawan Aktif, Karyawan Nonaktif, Kontrak Karyawan, Pinjaman Karyawan, Piutang Karyawan Lain, Potongan Gaji Karyawan, Penundaan Potong Gaji, Daycare, BPJS Karyawan.
- **Payroll**: Gaji Karyawan, Templat Gaji, Pengalihan Tunjangan, Proses Gaji, Persetujuan Gaji, Pembayaran Gaji, Tagihan BPJS, Setoran PPh 21 & BPJS, Simulasi PPh 21, Laporan Gaji, Akun Penggajian, Brankas Gaji.
- **Administrasi**: Absensi Karyawan, Izin & Cuti, Persetujuan Izin.

## Bagaimana mencari pilihan di dropdown modul HRD?
kata kunci: cari akun, dropdown panjang, ketik untuk mencari, pilih akun, cari di daftar pilihan

Tekan dropdown-nya, lalu ketik sebagian nama atau kodenya di kotak **Cari…** dan pilih hasilnya. Lewat papan ketik: panah atas/bawah untuk berpindah, Enter untuk memilih, Esc untuk menutup. Ini berlaku di semua dropdown modul HRD, termasuk **HRD › Payroll › Akun Penggajian**.

## Bagaimana urutan proses gaji dari awal sampai dibayar?
kata kunci: alur penggajian, urutan gaji, proses gaji bulanan, tahapan payroll, cara menggaji, siapa mengerjakan apa

1. **HRD** membuka brankas di **HRD › Payroll › Brankas Gaji**.
2. **Petugas absensi** mengimpor berkas mesin, meninjau rekap, lalu menekan **Kunci absensi** di **HRD › Administrasi › Absensi Karyawan** (bila gajinya memakai absensi).
3. **HRD** membuat paket bulan itu di **HRD › Payroll › Proses Gaji**, mengisi isian bulanan, pengalihan, dan rapel, memeriksanya di **Periksa**, lalu menekan **Ajukan ke keuangan**.
4. **Keuangan** memeriksa ringkasan jurnal di **HRD › Payroll › Persetujuan Gaji**, lalu menekan **Setujui & posting** atau **Tolak**.
5. **Keuangan** memilih siapa yang dibayar dan berapa di **HRD › Payroll › Pembayaran Gaji**. Pada cara A, HRD lebih dulu menekan **Serahkan ke keuangan** sekali per paket. Pada cara B, HRD menekan **Siapkan** untuk tiap pilihan keuangan.
6. **Keuangan** membayar, lalu menekan **Catat pembayaran**. Langkah 5 dan 6 diulang sampai semua lunas.
7. **HRD** mengirim atau mencetak slip, dan mengisi tagihan BPJS di **HRD › Payroll › Tagihan BPJS**.
8. **Keuangan** menyetor pajak dan iuran, lalu mencatatnya di **HRD › Payroll › Setoran PPh 21 & BPJS**.

Status paket berjalan Draf → Diajukan → Disetujui → Dibayar sebagian → Dibayar. Pada tiap tahap, orang yang mengajukan, menyerahkan, atau menyiapkan tidak boleh menyetujui atau mencatatnya sendiri. HRD butuh hak Brankas & Data Gaji (HRD); keuangan butuh hak Persetujuan Gaji & Akun Penggajian (HRD).

## Apa itu Brankas Gaji dan siapa yang bisa membukanya?
kata kunci: brankas gaji, sandi brankas, gaji rahasia, enkripsi gaji, admin tidak bisa lihat gaji, buka brankas, brankas terkunci

Gaji per orang, nomor rekening, dan NPWP disimpan terenkripsi. Yang bisa membacanya hanya pemegang kunci yang membuka brankas dengan **sandi brankas**, yaitu sandi yang terpisah dari sandi login. Administrator dan tim IT tidak bisa membacanya, kecuali diberi izin pemeliharaan berwaktu oleh anggota HRD.

1. Buka **HRD › Payroll › Brankas Gaji**.
2. Ketik sandi brankas Anda, lalu tekan **Buka**.
3. Setelah selesai, tekan **Kunci sekarang**.

Brankas terkunci sendiri setelah 30 menit tidak dipakai atau saat Anda keluar. Semua pembukaan, cetakan, dan unduhan tercatat di **Log akses** di halaman yang sama. Butuh hak Brankas & Data Gaji (HRD), dan Anda harus sudah disetujui sebagai pemegang kunci.

## Bagaimana menyiapkan brankas gaji pertama kali?
kata kunci: siapkan brankas, brankas belum disiapkan, kode cadangan, amplop, anggota pertama HRD, setup brankas

Penyiapan dilakukan sekali saja oleh pengguna HRD, sebelum data gaji asli dimasukkan.

1. Siapkan printer atau kertas. Kode cadangan hanya tampil **satu kali**.
2. Buka **HRD › Payroll › Brankas Gaji**, isi **Sandi brankas Anda** (minimal 10 karakter) dan ulangi.
3. Centang pernyataan siap menyimpan kode cadangan, lalu tekan **Siapkan brankas**.
4. Cetak atau salin kode cadangan dengan tangan, masukkan ke amplop tersegel, lalu simpan di tempat aman. Jangan difoto atau dikirim lewat chat dan email.
5. Tekan **Sudah saya simpan — lanjut**.

Bila semua sandi brankas dan kode cadangan hilang, data gaji **tidak bisa dipulihkan siapa pun**. Butuh hak Brankas & Data Gaji (HRD).

## Bagaimana menambah atau mencabut anggota HRD yang memegang kunci brankas?
kata kunci: tambah anggota brankas, daftar anggota HRD, setujui anggota, cabut akses gaji, pegawai HRD baru, pegawai HRD keluar

Menambah anggota:
1. Admin memberi hak Brankas & Data Gaji (HRD) kepada orang itu. Hak ini baru membuatnya boleh mendaftar, belum bisa membaca gaji.
2. Orang itu membuka **HRD › Payroll › Brankas Gaji**, menyetel sandi brankasnya sendiri, lalu menekan **Kirim pendaftaran**.
3. Anggota HRD yang brankasnya sedang terbuka menekan **Setujui** pada tabel **Pemegang kunci**.

Mencabut: anggota HRD menekan **Cabut** di tabel yang sama. Orang itu langsung tidak bisa membuka brankas lagi. Lakukan ini begitu petugas HRD pindah tugas atau berhenti.

## Bagaimana bila lupa sandi brankas atau ingin menggantinya?
kata kunci: lupa sandi brankas, ganti sandi brankas, pulihkan brankas, kode cadangan, reset brankas, amplop dibuka

- **Masih ingat sandinya:** buka brankas, lalu pakai bagian **Ganti sandi brankas**.
- **Lupa, tetapi ada anggota HRD lain:** minta anggota itu menekan **Cabut** pada nama Anda, lalu buka **HRD › Payroll › Brankas Gaji** untuk mendaftar ulang dan minta disetujui kembali.
- **Semua sandi anggota hilang:** tekan **Pulihkan dengan kunci cadangan** di **HRD › Payroll › Brankas Gaji**, ketik kode dari amplop, dan setel sandi baru.

Setelah amplop dibuka atau kodenya diragukan, buat kode baru lewat **Ganti kode cadangan / ganti kunci data › Buat kode cadangan baru**. Kode lama langsung tidak berlaku. **Ganti kunci data** hanya untuk dugaan kebocoran serius: semua data dienkripsi ulang dan kode cadangan ikut diganti. Admin dan tim IT tidak bisa menyetel ulang sandi brankas.

## Bagaimana memberi izin tim IT melihat data gaji untuk perbaikan?
kata kunci: izin pemeliharaan, akses IT gaji, IT memperbaiki gaji, izin sementara brankas

1. Petugas IT membuka **HRD › Payroll › Brankas Gaji**, mengisi alasan dan **Lama izin** (paling lama 8 jam), menyetel sandi untuk izin itu, lalu menekan **Ajukan izin**.
2. Anggota HRD memeriksa alasannya di tabel **Pemegang kunci**, lalu menekan **Setujui** atau **Tolak**.

Izin berakhir sendiri sesuai lamanya, bisa dicabut lebih cepat dengan **Cabut**, dan semuanya tercatat di Log akses. Tanpa izin, IT hanya melihat struktur, bukan isi gaji.

## Bagaimana mengisi data kepegawaian, NPWP, dan rekening karyawan?
kata kunci: NIK KTP, data kepegawaian, tanggal masuk, golongan, status PTKP, nomor BPJS, NPWP, rekening karyawan, rekening gaji, karyawan keluar

1. Buka **HRD › Karyawan › Karyawan Aktif**, lalu ubah atau tambah karyawannya.
2. Isi **Kepegawaian**: tanggal masuk dan keluar, status kepegawaian, golongan, unit bisnis, jenis kelamin, status PTKP, dan nomor BPJS.
3. NIK KTP, NPWP, rekening, dan email slip berada di bagian bertanda **rahasia · brankas**. Bagian itu hanya tampil dan bisa diubah saat brankas Anda terbuka; bila terkunci, tekan **Buka brankas**.

Yang wajib lengkap supaya gajinya bisa diproses: **Bagian** (untuk jurnal beban), **Status PTKP** (untuk PPh 21), dan rekening (untuk pembayaran). Riwayat mencatat bahwa isian rahasia pernah diubah, tanpa nilainya. Butuh hak Data Karyawan (Ubah).

## Bagaimana mengimpor data karyawan dari Excel?
kata kunci: impor kontrak karyawan, impor alasan berhenti, impor karyawan, unggah data pegawai, CSV karyawan, template karyawan, import excel karyawan, data massal

1. Buka **HRD › Karyawan › Karyawan Aktif**, tekan **Impor dari Excel**.
2. Tekan **Unduh template CSV**, isi di Excel, lalu simpan sebagai CSV.
3. Unggah berkasnya, tekan **Pratinjau**, dan periksa hasil tiap baris: Baru, Diperbarui, Tak berubah, atau Bermasalah.
4. Tekan **Impor … baris**. Sebelum tombol ini ditekan, belum ada yang tersimpan.

Kode yang sudah ada diperbarui, kode yang belum ada menjadi karyawan baru. **Sel kosong tidak mengosongkan** isian lama. Kolom NIK KTP, NPWP, dan rekening hanya diterima saat brankas Anda terbuka. Ketik NIK sebagai teks di Excel supaya 16 angkanya tidak berubah. Butuh hak Data Karyawan (Buat dan Ubah).

**Alasan berhenti** diisi di kolom `alasan_keluar` dan `catatan_keluar`, hanya untuk karyawan nonaktif atau yang punya tanggal keluar. **Kontrak** diisi di kolom `kontrak_nomor`, `kontrak_jenis`, `kontrak_mulai`, dan `kontrak_selesai`. Satu baris berisi satu kontrak: tanggal mulai yang sudah ada diperbarui, tanggal mulai lain ditambahkan sebagai kontrak baru. Nomor yang dikosongkan ditulis "Belum dicatat". Kolom-kolom ini butuh tambahan hak Profil Karyawan, Jabatan & Kontrak (HRD) (Buat dan Ubah).

## Bagaimana menambah komponen gaji seperti tunjangan, lembur, atau potongan?
kata kunci: komponen gaji, tunjangan, lembur, insentif, THR, bonus, potongan gaji, cara hitung, kena PPh, dasar BPJS

1. Buka **HRD › Pengaturan › Komponen Gaji**, tekan **+ Tambah Komponen**.
2. Pilih jenisnya (pendapatan atau potongan) dan **Cara hitung**:
   - **Nominal tetap per orang**: diisi di **HRD › Payroll › Gaji Karyawan**, misalnya gaji pokok.
   - **Tabel menurut pendidikan**, **masa kerja**, atau **jabatan**: nominalnya diambil dari tabel tarif.
   - **Jumlah satuan × tarif**: misalnya jam mengajar, kehadiran, lembur; jumlahnya diisi tiap bulan.
   - **Persentase komponen lain**: misalnya sekian persen dari gaji pokok.
   - **Nominal diketik tiap bulan**: misalnya insentif, bonus, THR.
   - **Potongan dari rekap absensi**: khusus jenis Potongan, menurut **HRD › Pengaturan › Aturan Absensi**.
   Untuk tunjangan kehadiran, pilih **Jumlah satuan × tarif** lalu centang **Jumlahnya otomatis dari hari hadir**.
3. Pada **Bila belum diatur per orang**, pilih Otomatis agar semua yang memenuhi syarat mendapatkannya, atau Manual agar hanya yang diisi di Gaji Karyawan.
4. Tentukan apakah komponen itu diprorata, **Kena PPh 21**, dan ikut **dasar perhitungan iuran BPJS**, lalu simpan. Potongan yang bertanda Kena PPh 21 mengurangi penghasilan kena pajak.
5. Untuk cara hitung bertabel, tekan **Tabel tarif** dan isi nominalnya.
6. Minta keuangan memilih akunnya di **HRD › Payroll › Akun Penggajian**. Tanpa akun, paket gaji tidak bisa diajukan.

Komponen yang sudah dipakai tidak bisa dihapus dan jenisnya terkunci; nonaktifkan bila tidak diperlukan lagi. Butuh hak Komponen Gaji (HRD).

## Bagaimana mengisi tabel tarif tunjangan pendidikan, masa kerja, jabatan, atau jam mengajar?
kata kunci: tabel tarif, tarif tunjangan, tunjangan pendidikan, tunjangan masa kerja, tunjangan jabatan, tarif jam mengajar, tarif lembur, honor per jam

1. Buka brankas, lalu **HRD › Pengaturan › Komponen Gaji** dan tekan **Tabel tarif** pada komponennya.
2. Isi tanggal **Berlaku mulai** dan nominal tiap baris, lalu tekan **Simpan**. Pada masa kerja, isi batas tahunnya di baris baru.
3. Bila paket gaji bulan itu masih Draf, tekan **Hitung ulang** di halaman paketnya.

- **Pendidikan** memakai ijazah tertinggi yang sudah diakui di profil karyawan.
- **Masa kerja** dihitung dari tanggal masuk dan memakai batas tertinggi yang sudah dicapai.
- **Jabatan** menjumlahkan tarif semua jabatan yang sedang dipegang.

Mengosongkan baris yang terisi menghentikan tarif itu sejak tanggal berlaku. Tombolnya hanya tampak bagi pemegang hak Brankas & Data Gaji (HRD).

## Bagaimana mengubah tunjangan seorang karyawan menjadi manual atau kembali otomatis?
kata kunci: tunjangan manual, tunjangan otomatis, kembalikan otomatis, tarif khusus, ubah nominal bulan ini, koreksi tunjangan, isian manual

- **Seterusnya:** buka brankas, **HRD › Payroll › Gaji Karyawan › Atur**. Di samping komponennya pilih **Manual** lalu isi nominal, atau **Otomatis** untuk kembali ke hitungan. Isi tanggal berlaku, lalu tekan **Simpan**. Manual yang dikosongkan berarti orang itu tidak mendapatkannya. Pada komponen per satuan, isiannya adalah tarif khusus orang itu.
- **Satu bulan saja:** buka slipnya di **HRD › Payroll › Proses Gaji**, buka **Ubah nominal khusus bulan ini**, isi angkanya, lalu tekan **Simpan & hitung ulang**. Kosongkan untuk kembali ke hitungan.

Angka manual tidak pernah ditimpa oleh Hitung ulang dan diberi tanda di slip. Daftarnya bisa dilihat di **HRD › Payroll › Proses Gaji › Periksa**. Butuh hak Brankas & Data Gaji (HRD).

## Bagaimana mencatat guru pengganti supaya tunjangan jamnya pindah?
kata kunci: guru pengganti, menggantikan guru, pengalihan tunjangan, pindah tunjangan, jam pengganti, inval, badal

1. Buka brankas, lalu **HRD › Payroll › Pengalihan Tunjangan**.
2. Isi tanggal, **Yang digantikan**, **Penggantinya**, komponen, jumlah jam atau nominal, dan alasannya.
3. Tekan **Simpan**. Bila paket gaji bulan itu sudah ada, kedua slip langsung dihitung ulang.

Slip yang digantikan berkurang dan slip penggantinya bertambah dengan jumlah yang sama. Jam dihitung dengan tarif orang yang digantikan. Pengalihan yang melebihi jam miliknya ditolak atau diberi peringatan di slip. Setelah paket diajukan, pengalihan bulan itu tidak bisa diubah. Butuh hak Brankas & Data Gaji (HRD).

## Bagaimana membayar rapel atau kekurangan gaji bulan sebelumnya?
kata kunci: rapel, gaji tertinggal, kekurangan gaji, kenaikan mundur, kelebihan bayar gaji, koreksi gaji, selisih gaji bulan lalu

1. Atur gaji, tarif, pendidikan, atau jabatan dengan tanggal berlaku yang sebenarnya, walau sudah lewat.
2. Di **HRD › Payroll › Proses Gaji**, buka paket yang masih Draf lalu tekan **Hitung ulang**. Selisih terhadap slip 12 bulan terakhir yang sudah disetujui muncul sebagai usulan.
3. Buka **Rapel**, centang usulannya, lalu tekan **Terima yang dicentang** atau **Tolak yang dicentang**.

Paket tidak bisa diajukan selama ada usulan yang belum diputus. Angka minus berarti dulu kelebihan bayar. Selisih yang tidak terbaca otomatis bisa ditambahkan lewat **Tambah rapel manual** dengan alasan. Isian bulanan dan angka yang bulan itu diketik manual di slip tidak ikut dibandingkan. Rapel dikenai PPh 21 di bulan dibayarkan. Butuh hak Brankas & Data Gaji (HRD).

## Bagaimana prorata gaji karyawan yang masuk atau keluar di tengah bulan?
kata kunci: prorata, prorate, karyawan baru tengah bulan, hari kerja, hari kalender, pola kerja, hari libur karyawan, gaji tidak penuh

Komponen bertanda **Diprorata** dihitung otomatis: hari aktif dibagi jumlah hari bulan itu, menurut tanggal masuk dan tanggal keluar karyawan.

1. Buka **HRD › Pengaturan › Pola Kerja & Hari Libur**. Pilih **Dasar prorata**: hari kerja atau hari kalender.
2. Bila memakai hari kerja, isi pola kerja, pola tiap karyawan, dan hari libur karyawan.
3. Untuk satu komponen yang dasarnya berbeda, atur di **HRD › Pengaturan › Komponen Gaji › Ubah**.
4. Tekan **Hitung ulang** pada paket yang masih Draf.

Hari libur di sini terpisah dari kalender libur santri. Butuh hak Komponen Gaji (HRD).

## Bagaimana menetapkan atau menaikkan gaji karyawan?
kata kunci: atur gaji, naik gaji, kenaikan gaji, ubah gaji pokok, gaji karyawan baru, templat gaji, gaji per golongan, hentikan tunjangan

1. Buka brankas, lalu buka **HRD › Payroll › Gaji Karyawan** dan tekan **Atur** pada karyawannya.
2. Bila ada templat yang cocok, pilih di **Isi dari templat** dan tekan **Isikan**. Nominalnya masih bisa diubah.
3. Isi tanggal berlaku dan nominal tiap komponen, lalu tekan **Simpan**.

Kenaikan gaji dicatat sebagai nilai baru mulai tanggal berlakunya; riwayat lama tidak ditimpa. **Mengosongkan** komponen yang sebelumnya terisi berarti komponen itu dihentikan sejak tanggal itu.

Templat per golongan atau jabatan dibuat di **HRD › Payroll › Templat Gaji**. Mengubah templat tidak mengubah gaji karyawan yang sudah ditetapkan. Keduanya butuh hak Brankas & Data Gaji (HRD) dan brankas terbuka.

## Bagaimana membuat dan mengajukan paket gaji bulanan?
kata kunci: buat paket gaji, proses gaji, hitung gaji, isi lembur, ajukan gaji, hitung ulang, slip gaji, gaji bulan ini

1. Buka brankas, lalu **HRD › Payroll › Proses Gaji**. Pilih bulannya dan tekan **Buat paket gaji**. Tiap karyawan yang digaji bulan itu mendapat slip, dihitung dari gaji yang berlaku di akhir bulan, BPJS, PPh 21, cicilan pinjaman, serta potongan daftar ulang anak, daycare, dan laundry.
2. Isi lembur, jam mengajar, atau insentif banyak orang sekaligus lewat **Isian massal**, atau satu orang lewat **Isi** pada slipnya lalu **Simpan & hitung ulang**.
3. Catat guru pengganti lewat **Pengalihan tunjangan** dan putuskan usulan di **Rapel**.
4. Tekan **Periksa** untuk melihat selisih dengan bulan lalu dan daftar angka yang diketik manual.
5. Selesaikan semua baris bertanda ⚠. Bila gaji atau data karyawan baru saja diubah, tekan **Hitung ulang**; isian per slip tetap dipakai.
6. Tekan **Ajukan ke keuangan**. Slip terkunci sampai keuangan memutus.

Karyawan yang tidak perlu digaji bulan itu bisa dilepas lewat **Keluarkan dari paket** di slipnya. Paket Draf yang keliru bisa dihapus dengan **Hapus paket**. Satu bulan hanya punya satu paket.

## Kenapa paket gaji tidak bisa diajukan ke keuangan?
kata kunci: gagal ajukan gaji, peringatan slip, tanda seru slip, akun penggajian belum lengkap, PTKP kosong, gaji bersih negatif, bagian kosong

Biasanya karena masih ada peringatan pada slip:
- **Belum ada gaji tetap yang berlaku** → tetapkan di **HRD › Payroll › Gaji Karyawan**.
- **Status PTKP kosong** atau **Bagian kosong** → lengkapi di **HRD › Karyawan › Karyawan Aktif**.
- **Dasar upah BPJS nol** → periksa komponen bertanda Dasar BPJS, atau isi dasar upah pengganti di **HRD › Karyawan › BPJS Karyawan**.
- **Belum ada aturan BPJS** → tambahkan di **HRD › Pengaturan › Aturan BPJS**.
- **Gaji bersih negatif** → kurangi cicilan pinjaman atau potongan bulan itu.
- **Tarif belum ada** → isi lewat **Tabel tarif** di **HRD › Pengaturan › Komponen Gaji**.
- **Absensi belum dikunci** → tinjau lalu tekan **Kunci absensi** di **HRD › Administrasi › Absensi Karyawan**.
- **Yang dialihkan melebihi yang dimiliki** → betulkan isian jamnya atau catatan di **HRD › Payroll › Pengalihan Tunjangan**.

Setelah dibetulkan, tekan **Hitung ulang** di halaman paketnya. Bila pesannya **usulan rapel yang belum diputus**, tekan **Hitung ulang**, lalu buka **Rapel** dan terima atau tolak usulannya. Bila pesannya **Pemetaan akun penggajian belum lengkap**, minta keuangan melengkapinya di **HRD › Payroll › Akun Penggajian**.

## Bagaimana cicilan pinjaman karyawan dipotong dari gaji?
kata kunci: potong gaji pinjaman, cicilan pinjaman, kasbon, tunda cicilan, pinjaman karyawan potong gaji

1. Buka **HRD › Karyawan › Pinjaman Karyawan**, tekan **+ Pinjaman Baru**, lalu isi karyawan, tanggal, dan pokoknya.
2. Pada **Cara Bayar** pilih **Potong gaji**. Isi **Berapa kali potong gaji** dan **Mulai gaji bulan**. Tidak perlu jadwal cicilan.
3. Tekan **Simpan**.

Setiap paket gaji dibuat, pokok dibagi jumlah kali itu dipotong sendiri sampai lunas. Slip menulis urutannya, misalnya potongan ke-2 dari 6. Pinjamannya berkurang dan jurnalnya terbit saat keuangan menyetujui paket gaji; bila persetujuannya dibatalkan, semuanya kembali.

Pinjaman bercara bayar **Tunai / transfer** tidak pernah ikut slip; di situlah jadwal termin dipakai. Untuk mengganti cara bayar atau jumlah kalinya, buka pinjamannya lalu tekan **Ubah cara bayar**; yang berubah hanya sisanya. Pelunasan lebih cepat dicatat di **Catat Pembayaran Tunai / Transfer** pada halaman yang sama. Butuh hak Pinjaman Karyawan.

## Bagaimana mencatat piutang karyawan selain pinjaman, misalnya seragam atau ganti rugi?
kata kunci: piutang karyawan lain, seragam karyawan, ganti rugi barang, belanja kredit karyawan, jenis piutang, tambah potongan baru

1. Keuangan menambahkan jenisnya sekali: **HRD › Karyawan › Piutang Karyawan Lain**, tombol **Jenis Piutang**. Isi nama, akun piutang, dan akun lawannya, lalu tekan **Simpan**. Butuh hak Persetujuan Gaji & Akun Penggajian (HRD).
2. Di **HRD › Karyawan › Piutang Karyawan Lain** tekan **+ Piutang Baru**. Isi karyawan, jenis, tanggal, dan jumlahnya.
3. Pilih **Potong gaji** lalu isi berapa kali dan mulai gaji bulan apa, atau pilih **Tunai / transfer**. Tekan **Simpan**.

Jurnal piutangnya terbit saat disimpan. Matikan **Catat jurnalnya sekarang** bila piutangnya sudah ada sebelum aplikasi dipakai. Potongannya berjalan sama seperti pinjaman. Salah catat: selama belum ada pembayaran, buka datanya, tulis alasan, lalu tekan **Batalkan piutang**; jurnalnya ikut dibalik. Butuh hak Piutang Karyawan Lain (HRD).

## Bagaimana mengajukan penundaan potong gaji?
kata kunci: tunda potong gaji, penundaan cicilan, bulan ini jangan dipotong, minta keringanan potongan, setujui penundaan

1. Buka **HRD › Karyawan › Penundaan Potong Gaji**.
2. Pilih potongannya dan gaji bulan apa yang ditunda, tulis alasannya, lalu tekan **Ajukan**.
3. HRD menekan **Setujui** atau **Tolak** di halaman yang sama.

Bulan yang disetujui tidak dipotong dan pelunasannya mundur satu bulan. Bulan berikutnya dipotong seperti biasa, tidak dobel. HRD juga bisa mengajukan atas nama karyawan, tetapi yang memutus harus orang lain. Penundaan hanya bisa selama paket gaji bulan itu belum diajukan ke keuangan, dan paket tidak bisa diajukan selama masih ada penundaan yang belum diputus. Butuh hak Penundaan Potong Gaji (HRD): Buat untuk mengajukan, Ubah untuk memutus. Karyawan hanya melihat miliknya dan akunnya harus tertaut di data karyawan.

## Bagaimana memotong tagihan anak karyawan (daftar ulang, uang pangkal, SPP) dari gaji?
kata kunci: potong gaji daftar ulang, potong gaji SPP anak, potong gaji uang pangkal, persetujuan belum diunggah, unggah surat persetujuan, daftar ulang anak karyawan, anak guru sekolah di sini, cicil daftar ulang, potongan kewajiban anak, hentikan potong gaji

1. Pastikan anaknya sudah ditautkan ke data santri di **HRD › Karyawan › Karyawan Aktif**, tombol **Profil**, tab **Keluarga**, isian **Santri di Sini**.
2. Buka **HRD › Karyawan › Potongan Gaji Karyawan**. Tagihan yang belum lunas tampil di bagian **Tagihan anak karyawan, belum diatur**. Biaya registrasi tidak ikut.
3. Tekan nama anaknya, isi jumlah yang dipotong, berapa kali potong gaji (1 = sekaligus), dan mulai gaji bulan apa. Lampirkan persetujuan karyawan bila ada; surat yang menyusul diunggah lewat **Unggah persetujuan** di bagian **Tagihan anak yang dipotong dari gaji**.
4. Tekan **Simpan rencana**. Potongannya masuk ke slip saat paket gaji dibuat atau dihitung ulang.

Tulisan **Persetujuan belum diunggah** berarti surat bertanda tangan karyawan belum dilampirkan. Itu hanya pengingat; potongannya tetap berjalan.

Tagihan anak baru berkurang saat keuangan menyetujui paket gaji. Pembayarannya tercatat otomatis di pembayaran santri sebagai **Potong gaji**, jadi jangan dicatat lagi secara manual. Bila wali sudah membayar sebagian lewat jalan lain, yang dipotong tidak pernah melebihi sisa tagihannya. Selama masih dipotong dari gaji, tagihan itu tidak ikut auto-debet dompet. SPP dipilih per bulan, tidak otomatis tiap bulan. Untuk berhenti, tekan **Hentikan** pada rencananya dan tulis alasannya; sisa tagihannya dibayar seperti biasa. Butuh brankas gaji terbuka dan hak Brankas & Data Gaji (HRD).

## Bagaimana petugas mengisi biaya daycare anak karyawan?
kata kunci: daycare, penitipan anak, biaya daycare, potongan daycare, kunci daycare, petugas daycare

1. Buka **HRD › Karyawan › Daycare**, pilih bulannya, lalu tekan **Tampilkan**.
2. Pilih karyawan, isi nama anak, jumlah hari bila perlu, dan nominalnya, lalu tekan **Simpan**.
3. Setelah semua anak terisi, tekan **Kunci bulan ini**.

Hanya bulan yang sudah dikunci yang dipotong dari gaji, sekaligus di gaji bulan itu. Supaya dicicil, HRD menekan **Ubah jadi dicicil** di **HRD › Karyawan › Potongan Gaji Karyawan**; kelebihan laundry juga begitu. Salah isi sebelum dikunci: tekan **Hapus**, lalu isi ulang. Sesudah dikunci, tekan **Buka kunci** selama belum masuk paket gaji yang diajukan atau disetujui. Layar ini tidak menampilkan gaji siapa pun. Butuh hak Daycare Anak Karyawan (HRD).

## Bagaimana mengurangi potongan karyawan bulan ini langsung di slip gaji?
kata kunci: ubah potongan di slip, tunda potongan, potongan terlalu besar, batas potongan gaji, melewati batas 50 persen, kurangi potongan, potongan bulan depan

1. Buka paketnya di **HRD › Payroll › Proses Gaji**, lalu buka slip karyawannya.
2. Di bagian **Pinjaman dan piutang karyawan** atau **Tagihan anak, daycare, dan laundry**, isi nominal yang lebih kecil, atau **0** untuk tidak memotong bulan itu. Kosong berarti otomatis.
3. Tekan **Simpan & hitung ulang**. Bulan berikutnya tetap dipotong sebesar biasanya; pelunasannya yang mundur.

Slip diberi tanda bila seluruh potongannya melewati batas, misalnya 50% dari pendapatan. Tanda ini hanya mengingatkan; paketnya tetap bisa diajukan. Batasnya diatur di bawah halaman **HRD › Karyawan › Potongan Gaji Karyawan**. Permintaan dari karyawan sebaiknya lewat **HRD › Karyawan › Penundaan Potong Gaji** supaya alasannya tercatat. Butuh brankas gaji terbuka dan hak Brankas & Data Gaji (HRD).

## Bagaimana PPh 21 karyawan dihitung dan bagaimana mencocokkannya?
kata kunci: PPh 21, pajak karyawan, TER, tarif efektif, PTKP, simulasi pajak, pajak Desember, lebih potong, saldo awal PPh 21

Januari sampai bulan sebelum masa pajak terakhir memakai tarif efektif bulanan (TER) sesuai status PTKP. Pada masa pajak terakhir, yaitu Desember atau bulan karyawan berhenti, pajak setahun dihitung ulang dan dikurangi yang sudah dipotong. Karena itu potongan bulan itu bisa jauh berbeda, atau malah dikembalikan bila sebelumnya lebih dipotong.

- Untuk mencocokkan dengan hitungan manual, buka **HRD › Payroll › Simulasi PPh 21**. Layar ini tidak menyimpan apa pun.
- Bila aplikasi baru dipakai di tengah tahun, isi dulu gaji dan pajak bulan-bulan sebelumnya lewat **HRD › Payroll › Proses Gaji › Saldo awal PPh 21**. Tanpa itu, hitungan masa pajak terakhir keliru.
- Bila peraturan pajak berubah, buka **HRD › Pengaturan › Aturan Pajak** dan tekan **+ Versi baru dari aturan ini** dengan tanggal berlakunya. Bulan sebelumnya tetap memakai aturan lama. Butuh hak Aturan Pajak & BPJS (HRD).

## Bagaimana mengatur BPJS karyawan dan tarif iurannya?
kata kunci: BPJS karyawan, BPJS Kesehatan, BPJS Ketenagakerjaan, JHT, JP, JKK, JKM, iuran BPJS, kepesertaan, batas upah, tarif BPJS

**Per karyawan:** buka brankas, lalu **HRD › Karyawan › BPJS Karyawan** dan tekan **Atur**. Tentukan program yang diikuti. Isi **Dasar upah pengganti** hanya bila upah yang dilaporkan ke BPJS berbeda dari jumlah komponen bertanda Dasar BPJS.

**Tarif dan batas upah:** buka **HRD › Pengaturan › Aturan BPJS**, isi program, tarif, batas atas upah, dan tanggal berlaku, lalu tekan **Simpan aturan**. Perubahan dicatat sebagai baris baru sehingga bulan sebelumnya tidak berubah. Butuh hak Aturan Pajak & BPJS (HRD).

**Isi manual satu bulan:** buka slipnya di **HRD › Payroll › Proses Gaji**, buka **Isi iuran BPJS manual**, isi bagian yayasan dan pegawai beserta alasannya, lalu tekan **Simpan & hitung ulang**. Program yang dikosongkan tetap otomatis.

Bagian pegawai dipotong dari gaji, sedangkan bagian yayasan menjadi beban yayasan dan tidak mengurangi gaji bersih.

## Bagaimana keuangan menyetujui atau menolak gaji?
kata kunci: persetujuan gaji, setujui gaji, tolak gaji, posting jurnal gaji, jurnal penggajian, batalkan gaji, ringkasan jurnal gaji

1. Buka **HRD › Payroll › Persetujuan Gaji**, lalu tekan **Buka** pada paket berstatus Diajukan.
2. Periksa rekap, perbandingan dengan bulan sebelumnya, dan **Pratinjau jurnal**. Yang tampil hanya jumlah per akun, bagian, dan unit, tanpa nama dan angka per orang.
3. Tekan **Setujui & posting**, atau **Tolak** dengan catatan supaya HRD memperbaikinya.

Jurnal diposting bertanggal akhir bulan gaji, dan cicilan pinjaman ikut tercatat. Potongan daftar ulang anak karyawan juga langsung mengurangi tagihan santrinya. Orang yang mengajukan tidak boleh menyetujuinya sendiri. Bila ternyata salah, tekan **Batalkan persetujuan**: jurnalnya dibalik, cicilan pinjaman dan pembayaran daftar ulangnya dibatalkan, dan paket kembali Draf. Bila sudah ada gaji yang dibayar atau setoran yang dicatat, batalkan dulu semua pembayaran dan setorannya. Butuh hak Persetujuan Gaji & Akun Penggajian (HRD).

## Bagaimana mengatur akun untuk jurnal gaji?
kata kunci: akun penggajian, akun beban gaji, utang gaji, utang PPh 21, utang BPJS, COA gaji, pemetaan akun gaji

1. Buka **HRD › Payroll › Akun Penggajian**.
2. Pilih akun tetapnya, seperti utang gaji, utang PPh 21, utang BPJS, dan beban BPJS.
   Akun pendapatan daycare dan laundry hanya perlu diisi bila ada karyawan yang dipotong untuk itu.
3. Pilih akun tiap komponen: komponen pendapatan memakai akun beban, komponen potongan memakai akun yang dikredit, misalnya utang ke koperasi.
4. Simpan. Kotak peringatan di atas menyebut akun yang masih kurang.

Beban gaji dipecah otomatis menurut bagian karyawan. Potongan daftar ulang anak memakai akun jenis biaya tagihannya, jadi tidak dipilih di sini. Selama belum lengkap, HRD tidak bisa mengajukan paket gaji. Pekerjaan ini milik keuangan; butuh hak Persetujuan Gaji & Akun Penggajian (HRD).

## Bagaimana membayar gaji ke rekening karyawan?
kata kunci: bayar gaji, transfer gaji, berkas transfer, CSV gaji, payroll bank, cara A cara B, catat pembayaran gaji, bendahara lihat gaji, serahkan ke keuangan, siapa yang menentukan pembayaran gaji

Keuangan yang menentukan siapa didahulukan dan berapa yang dibayar. HRD memilih caranya sekali di **HRD › Payroll › Pembayaran Gaji**:
- **Cara A — keuangan melihat gaji bersih per orang.** HRD menyerahkan daftarnya sekali per paket, sesudah itu keuangan memilih, mentransfer, dan mencatat sendiri.
- **Cara B — keuangan memilih nama dan persen saja.** Keuangan tidak melihat gaji per orang. HRD menghitung nominal dan membuat berkas transfernya untuk tiap gelombang.

**Cara A**
1. HRD membuka paket yang sudah disetujui di **HRD › Payroll › Proses Gaji**, menekan **Buka pembayaran**, lalu **Serahkan ke keuangan**. Cukup sekali per paket.
2. Keuangan membuka **HRD › Payroll › Pembayaran Gaji**, menekan **Pilih yang dibayar**, mencentang karyawan, mengisi nominal, memilih **Transfer**, lalu menekan **Buat gelombang**.
3. Keuangan mentransfer sesuai daftarnya, memilih rekening dan tanggal, lalu menekan **Catat pembayaran**.

**Cara B**
1. Keuangan membuka **HRD › Payroll › Pembayaran Gaji**, menekan **Pilih yang dibayar**, mencentang karyawan, mengisi persennya, lalu menekan **Kirim ke HRD**.
2. HRD membuka paketnya, menekan **Buka pembayaran**, lalu **Siapkan** pada gelombang itu dan **Unduh berkas transfer (CSV)**. Susunan CSV masih umum, jadi mungkin perlu disesuaikan dengan format bank.
3. Setelah berkasnya diunggah ke internet banking, keuangan menekan **Catat pembayaran**.

Aplikasi tidak mentransfer uang sendiri. Karyawan yang rekeningnya belum lengkap hanya bisa dibayar tunai. Bila rekeningnya baru dilengkapi di **HRD › Karyawan › Karyawan Aktif**, pada cara A HRD menekan **Perbarui daftar**. Orang yang menyerahkan daftar atau menyiapkan gelombang tidak boleh mencatat pembayarannya. HRD butuh hak Brankas & Data Gaji (HRD); keuangan butuh hak Persetujuan Gaji & Akun Penggajian (HRD).

## Kenapa isi menu Pembayaran Gaji berbeda antara HRD dan keuangan?
kata kunci: pembayaran gaji tidak terlihat, gelombang tidak muncul, admin tidak bisa bayar gaji, brankas terkunci pembayaran gaji, menunggu dibayar, tempat keuangan bayar gaji, menunggu HRD menyerahkan daftar gaji

Menu **HRD › Payroll › Pembayaran Gaji** dipakai bersama, dan isinya mengikuti hak yang membukanya:
- **Keuangan dan admin** memilih siapa yang dibayar, melihat daftar **Menunggu dibayar**, dan menekan **Catat pembayaran**, tanpa brankas. Butuh hak Persetujuan Gaji & Akun Penggajian (HRD).
- **HRD** memilih cara bayar, menyerahkan daftar gaji (cara A), atau membuat berkas transfer (cara B) setelah membuka brankas. Butuh hak Brankas & Data Gaji (HRD).

Bila keuangan melihat **Menunggu HRD menyerahkan daftar gaji**, HRD belum menekan **Serahkan ke keuangan** di paket itu. Orang yang punya kedua hak melihat bagian keuangan dulu; tekan **Buka brankas** untuk menampilkan bagian HRD.

## Bagaimana mendahulukan gaji sebagian karyawan atau mencicilnya?
kata kunci: gaji bertahap, gaji parsial, gelombang bayar, cicil gaji, gaji sebagian, siapa yang belum digaji, gaji belum lunas, dahulukan gaji, sisa gaji

Keuangan yang menentukannya:
1. Buka **HRD › Payroll › Pembayaran Gaji**, lalu tekan **Pilih yang dibayar** pada paketnya.
2. Centang karyawan yang didahulukan. Bila perlu, saring dulu menurut nama atau bagian; kotak paling atas hanya mencentang yang sedang tampil.
3. Kolom **Dibayar sekarang** terisi seluruh sisanya. Untuk mencicil, ketik angkanya, atau tekan **% dari gaji bersih** dan isi persennya untuk semua yang dicentang. Totalnya tampil hijau di sebelah tombol yang dipakai. Untuk tombol persen, di bawah totalnya tertulis berapa persen yang belum dibayar sekarang dan sesudah gelombang ini; gelombang yang masih menunggu dicatat sudah dikurangkan. Pada cara A isinya rupiah; pada cara B isinya persen dari gaji bersih.
4. Tekan **Buat gelombang** (cara A) atau **Kirim ke HRD** (cara B). Ulangi untuk karyawan lain atau sisa cicilannya.

Salah memilih? Tekan **Batalkan gelombang ini** selama belum ditransfer. Pada cara B, gelombang yang sudah disiapkan HRD hanya bisa ditarik HRD.

Kolom **Status** menunjukkan siapa yang **Belum**, **Dibayar sebagian**, dan **Lunas**, dan bisa disaring. Jumlah semua cicilan tidak bisa melebihi gaji bersih, termasuk yang masih menunggu dicatat, jadi tidak ada yang terbayar dua kali. Slip gaji ikut menampilkan tanggal pembayaran dan sisanya. PPh 21, BPJS, dan potongan tidak berubah karena mencicil.

Pada cara B, keuangan tetap melihat total tiap gelombang. Gelombang berisi satu atau dua orang membuat gaji mereka mudah ditebak, jadi gabungkan dengan karyawan lain bila memungkinkan. Butuh hak Persetujuan Gaji & Akun Penggajian (HRD).

## Sampai kapan keuangan bisa melihat daftar gaji bersih karyawan?
kata kunci: daftar gaji diserahkan, tarik daftar gaji, kerahasiaan gaji, siapa bisa melihat gaji, ganti cara bayar gaji, perbarui daftar gaji

Hanya pada cara A, dan hanya sejak HRD menekan **Serahkan ke keuangan** sampai semua gaji di paket itu lunas. Sesudah lunas daftarnya terhapus sendiri; yang tersisa hanya rincian gelombang yang sudah dibayar. Daftar itu terlihat oleh pemegang hak Persetujuan Gaji & Akun Penggajian (HRD).

HRD bisa menghentikannya lebih awal dengan **Tarik daftar** di halaman pembayaran paketnya, atau dengan mengganti ke cara B di **HRD › Payroll › Pembayaran Gaji**. Gelombang yang sudah dibuat keuangan tetap ada. Butuh brankas gaji terbuka dan hak Brankas & Data Gaji (HRD).

## Bagaimana membayar gaji secara tunai?
kata kunci: gaji tunai, gaji cash, bayar gaji dari kas, tanda terima gaji, karyawan tanpa rekening, kuitansi gaji

1. Keuangan menekan **Pilih yang dibayar** di **HRD › Payroll › Pembayaran Gaji**, mencentang karyawannya, lalu memilih **Tunai**. Tekan **Buat gelombang** (cara A) atau **Kirim ke HRD** (cara B). Pada cara B, HRD kemudian menekan **Siapkan**.
2. Tekan **Cetak tanda terima** di gelombang itu. Tiap orang mendapat lembar sendiri; potong di garis putus-putus supaya penerima tidak melihat gaji rekannya.
3. Setelah uangnya diserahkan, keuangan memilih rekening kas dan tanggalnya, lalu menekan **Catat pembayaran**.

Rekening kas harus terdaftar sebagai jenis tunai dan aktif. Pada cara A keuangan bisa mencetak tanda terimanya; pada cara B hanya HRD. HRD butuh hak Brankas & Data Gaji (HRD); keuangan butuh hak Persetujuan Gaji & Akun Penggajian (HRD).

## Bagaimana membatalkan pembayaran gaji yang salah dicatat?
kata kunci: batal bayar gaji, salah rekening gaji, salah tanggal bayar gaji, utang gaji tidak cocok, jurnal pembayaran gaji

Keuangan membuka paketnya di **HRD › Payroll › Pembayaran Gaji**, menekan **Batalkan pembayaran ini** pada gelombang yang salah, mengisi alasan, lalu menekan **Batalkan pembayaran**. Jurnalnya dibalik dan gelombang itu kembali menunggu dicatat, jadi bisa langsung dicatat ulang dengan rekening atau tanggal yang benar. Gelombang lain tidak berubah.

Bila yang salah orang atau nominalnya, tekan juga **Batalkan gelombang ini** (cara A), atau minta HRD menekan **Tarik pembayaran** (cara B), lalu pilih ulang. Halaman itu juga mencocokkan sisa Utang Gaji di jurnal dengan sisa gaji yang belum dibayar. Bila tertulis **Tidak cocok**, periksa apakah ada jurnal gaji yang dibatalkan langsung dari menu jurnal. Butuh hak Persetujuan Gaji & Akun Penggajian (HRD).

## Bagaimana menyetor PPh 21 dan iuran BPJS dari gaji?
kata kunci: setor PPh 21, bayar BPJS, tagihan BPJS, selisih BPJS, NTPN, rekonsiliasi BPJS, EDABU, SIPP, jatuh tempo pajak gaji

1. **HRD** membuka **HRD › Payroll › Tagihan BPJS**, mengisi nominal tagihan asli dari BPJS Kesehatan dan BPJS Ketenagakerjaan, lalu menekan **Simpan tagihan**. PPh 21 tidak perlu diisi.
2. Bila tagihan berbeda dari hitungan gaji, **keuangan** membuka **HRD › Payroll › Setoran PPh 21 & BPJS**, memeriksa jurnalnya, lalu menekan **Setujui selisih** atau **Kembalikan ke HRD**.
3. Setelah menyetor, **keuangan** mengisi rekening, tanggal setor, dan nomor bukti (NTPN untuk PPh 21), lalu menekan **Catat setoran**.

Layar itu menandai setoran yang lewat jatuh tempo. Denda keterlambatan dicatat lewat kas keluar biasa. Tagihan yang selisihnya sudah dijurnal baru bisa diubah setelah keuangan menekan **Batalkan penyesuaian**.

## Bagaimana mengirim atau mencetak slip gaji?
kata kunci: slip gaji, kirim slip email, cetak slip, PDF slip, sandi slip gaji, lupa sandi slip, verifikasi email slip, slip tidak terkirim

**Cetak:** buka paketnya di **HRD › Payroll › Proses Gaji**, tekan **Cetak semua slip** atau **PDF semua slip**. Untuk satu orang, buka slipnya. Slip yang belum disetujui keuangan bercap DRAF.

**Kirim lewat email:**
1. Isi email karyawan di **HRD › Karyawan › Karyawan Aktif** (brankas terbuka), simpan, lalu tekan **Kirim tautan verifikasi**.
2. Karyawan membuka tautannya dalam 7 hari dan membuat sandi PDF sendiri, minimal 6 karakter.
3. Setelah paket disetujui, tekan **Kirim slip lewat email** di halaman paket, lalu kirim. Jangan tutup halamannya sampai selesai.

Slip hanya terkirim ke karyawan aktif yang emailnya Terverifikasi. Karyawan yang lupa sandi PDF dikirimi tautan baru lewat **Kirim ulang tautan (ganti sandi PDF)**. HRD tidak perlu menanyakan sandi itu. Mengganti email membatalkan verifikasi lama.

## Di mana laporan gaji, rekap PPh 21, dan rekap BPJS?
kata kunci: laporan gaji, rekap gaji, rekap PPh 21, rekap BPJS, unduh gaji excel, bukti potong, 1721-A1, e-bupot

Buka brankas, lalu **HRD › Payroll › Laporan Gaji**. Tersedia rekap gaji per orang serta per unit dan bagian, rekap PPh 21 per masa dan setahun, dan rekap BPJS per orang serta per program. Semuanya bisa diunduh sebagai Excel, CSV, atau PDF.

Paket yang belum disetujui keuangan angkanya masih bisa berubah. Setiap unduhan tercatat di log brankas, dan berkas hasil unduhan tidak lagi terlindungi brankas, jadi simpan dengan hati-hati. Bukti potong 1721-A1 belum tersedia; rekap PPh 21 setahun bisa dipakai sebagai bahannya. Butuh hak Brankas & Data Gaji (HRD).

## Bagaimana mengisi profil lengkap karyawan: biodata, keluarga, pendidikan, dan dokumen?
kata kunci: profil karyawan, biodata karyawan, alamat karyawan, keluarga karyawan, anak karyawan, sambungkan karyawan dengan santri, tautkan anak karyawan, ijazah, dokumen karyawan, KTP karyawan, kontak darurat

1. Buka **HRD › Karyawan › Karyawan Aktif**, lalu tekan **Profil** pada baris karyawannya.
2. Pilih tab: **Biodata**, **Keluarga**, **Pendidikan**, **Jabatan**, **Kontrak**, **Dokumen**, atau **Karyawan Keluar**.
3. Isi formulir di bawah daftar, lalu tekan **Simpan**. Untuk mengubah baris yang sudah ada, tekan **Ubah**.

Anak karyawan yang bersekolah di sini sebaiknya ditautkan di tab Keluarga: pilih **Hubungan** anak, lalu cari dan pilih santrinya di **Santri di Sini**. Isian **Nama** terisi sendiri sama dengan nama santri itu. Di tab Pendidikan, isi **Diakui Mulai** bila ijazahnya menjadi dasar tunjangan pendidikan. Berkas dokumen berupa PDF atau gambar, dan setiap kali dibuka tercatat siapa yang membukanya.

NIK KTP tidak ada di profil. Isiannya di **HRD › Karyawan › Karyawan Aktif**, tombol **Ubah**, dan hanya tampil saat brankas gaji terbuka. Butuh hak Profil Karyawan, Jabatan & Kontrak (HRD). Hak Data Karyawan saja tidak membuka profil.

## Bagaimana mengatur jabatan struktural dan fungsional, termasuk rangkap jabatan?
kata kunci: jabatan struktural, jabatan fungsional, rangkap jabatan, kepala sekolah, wali kelas, SK jabatan, master jabatan, tambah jabatan

1. Daftarkan jabatannya di **HRD › Pengaturan › Jabatan**: nama, jenis (struktural atau fungsional), lalu tekan **Simpan**.
2. Buka **HRD › Karyawan › Karyawan Aktif**, tekan **Profil**, lalu tab **Jabatan**.
3. Pilih jabatan, isi tanggal mulai dan nomor SK, lalu tekan **Simpan**. Kosongkan tanggal selesai selama masih dipangku.

Satu karyawan boleh merangkap beberapa jabatan yang berbeda. Jabatan yang sama tidak bisa dicatat dua kali pada masa yang sama. Saat jabatan berakhir, isi tanggal selesainya dan jangan dihapus, supaya riwayatnya tetap ada. Jabatan yang pernah dipangku hanya bisa dinonaktifkan. Butuh hak Profil Karyawan, Jabatan & Kontrak (HRD).

## Bagaimana mencatat kontrak karyawan dan mengetahui kontrak yang akan habis?
kata kunci: kontrak kerja, PKWT, kontrak habis, perpanjang kontrak, masa percobaan, pengingat kontrak, honorer

1. Buka **HRD › Karyawan › Karyawan Aktif**, tekan **Profil**, lalu tab **Kontrak**.
2. Isi nomor, jenis, tanggal mulai dan selesai, lampirkan berkasnya bila ada, lalu tekan **Simpan**.
3. Untuk memperpanjang, tambahkan kontrak baru. Kontrak lama tidak perlu diubah.

Semua kontrak yang berjalan tampil di **HRD › Karyawan › Kontrak Karyawan**, yang paling dekat habisnya di atas. Pengingat muncul di Tugas Saya mulai 60 hari sebelum habis dan ditandai mendesak mulai 30 hari. Pengingat hilang setelah kontrak barunya dicatat, status kepegawaiannya diubah menjadi pegawai tetap, atau karyawannya dicatat keluar. Butuh hak Profil Karyawan, Jabatan & Kontrak (HRD).

## Bagaimana mencatat karyawan yang keluar atau berhenti?
kata kunci: karyawan keluar, resign, mengundurkan diri, pensiun, berhenti kerja, nonaktifkan karyawan, gaji terakhir

1. Buka **HRD › Karyawan › Karyawan Aktif**, tekan **Profil**, lalu tab **Karyawan Keluar**.
2. Periksa bagian **Yang perlu diselesaikan**: pinjaman berjalan, akun login, dan jabatan yang masih berlaku.
3. Isi tanggal keluar dan alasan, centang daftar periksa yang sudah beres, lalu tekan **Simpan**.

Bila tanggalnya hari ini atau sudah lewat, karyawan langsung dinonaktifkan. Bila tanggalnya masih nanti, karyawan tetap aktif sampai hari itu lalu dinonaktifkan otomatis. Gaji bulan terakhirnya tetap ikut diproses. Salah catat bisa diperbaiki dengan **Batalkan, aktifkan kembali**. Akun login tidak ikut dimatikan, jadi mintalah kepada admin. Butuh hak Profil Karyawan, Jabatan & Kontrak (HRD).

## Bagaimana membuka lowongan kerja?
kata kunci: rekrutmen, lowongan kerja, buka lowongan, cari guru baru, rekrut karyawan, iklan lowongan, batas lamaran

1. Buka **HRD › Rekrutmen › Lowongan & Pelamar**, tekan **+ Lowongan**.
2. Isi posisi, jumlah yang dibutuhkan, uraian, syarat, dan batas lamaran. Centang siapa saja penilainya.
3. Tekan **Simpan**, lalu **Ajukan**.
4. Sesudah disetujui, statusnya menjadi **Dibuka** dan alamat formulir lamaran tampil di halaman lowongan itu untuk dibagikan.

Posisi, jumlah, dan penempatan terkunci sesudah disetujui; uraian, syarat, batas lamaran, dan penilai masih bisa diubah. Setelah batas lamaran lewat, formulirnya tertutup sendiri tetapi seleksi tetap berjalan sampai Anda menekan **Tutup lowongan**. Butuh hak Rekrutmen: Lowongan & Pelamar (HRD).

## Siapa yang menyetujui lowongan kerja?
kata kunci: setujui lowongan, persetujuan lowongan, lowongan belum dibuka, lowongan dikembalikan

Orang yang memegang hak Persetujuan Lowongan Kerja (HRD), lewat **HRD › Rekrutmen › Persetujuan Lowongan**. Ia menekan **Setujui**, atau **Kembalikan** dengan alasan. Yang mengajukan tidak bisa menyetujui lowongannya sendiri. Lowongan yang dikembalikan menjadi draf, alasannya tampil di halaman lowongan, dan bisa diajukan lagi setelah diperbaiki.

## Bagaimana cara pelamar mengirim lamaran?
kata kunci: formulir lamaran, link lamaran, alamat lowongan, kirim lamaran, CV pelamar, pelamar datang langsung

Bagikan alamat formulir yang tampil di halaman lowongannya. Pelamar mengisi data, melampirkan CV (wajib) dan ijazah, mencentang persetujuan penggunaan data, lalu mendapat nomor lamaran. Semua lowongan yang sedang dibuka juga tampil lewat tautan **Lihat halaman lowongan untuk umum** di **HRD › Rekrutmen › Lowongan & Pelamar**. Pelamar tidak perlu akun.

Lamaran yang datang langsung diketik HRD: buka lowongannya, tekan **+ Pelamar**. Bila tertulis "HP/email sama dengan pelamar lain", orang itu mungkin melamar dua kali; periksa lalu hapus salah satunya.

## Bagaimana menyeleksi pelamar kerja?
kata kunci: seleksi pelamar, tahap lamaran, wawancara karyawan, microteaching, bandingkan pelamar, tolak pelamar, cadangan

1. Buka **HRD › Rekrutmen › Lowongan & Pelamar**, pilih lowongannya. Pelamar terurut dari rata-rata nilai tertinggi.
2. Centang pelamar, pilih tahap tujuan di bawah tabel, lalu tekan **Pindahkan**. Bisa juga satu per satu dari halaman pelamar, dengan catatan.

Tahapnya: Lamaran, Seleksi Berkas, Tes / Microteaching, Wawancara, Penawaran, lalu Diterima, Cadangan, atau Ditolak. Penilai baru melihat pelamar sejak tahap Seleksi Berkas. Rata-rata dihitung per tahap dulu, lalu dirata-ratakan antar tahap. Butuh hak Rekrutmen: Lowongan & Pelamar (HRD).

## Bagaimana penilai memberi nilai pelamar?
kata kunci: nilai pelamar, penilai, penilaian wawancara, nilai microteaching, pelamar tidak muncul

Buka **HRD › Rekrutmen › Penilaian Pelamar**, pilih pelamarnya, baca berkasnya, isi nilai 0–100, saran, dan catatan, lalu tekan **Simpan**. Nilainya bisa diperbaiki selama pelamar masih di tahap yang sama.

Yang tampil hanya pelamar pada lowongan yang ditugaskan kepada Anda dan sedang di tahap Seleksi Berkas, Tes, atau Wawancara. Kontak pelamar, nilai penilai lain, dan gaji tidak ditampilkan. Bila kosong, minta HRD mencentang nama Anda sebagai penilai di lowongannya. Butuh hak Penilai Pelamar Kerja (HRD).

## Di mana mencatat penawaran gaji ke pelamar?
kata kunci: penawaran kerja, gaji ditawarkan, offering, pelamar menolak tawaran, jawaban pelamar

Di halaman pelamar, bagian **Penawaran**. Isi tanggal mulai kerja, batas berlaku, dan jawabannya. Bila jawabannya diterima, pelamar otomatis berpindah ke **Diterima**; bila ditolak, ke **Ditolak**.

Angka gajinya hanya bisa diisi dan dilihat saat brankas gaji terbuka, dan tersimpan terenkripsi. Petugas rekrutmen tanpa brankas tetap bisa mencatat tanggal dan jawabannya.

## Bagaimana menjadikan pelamar sebagai karyawan?
kata kunci: pelamar diterima, jadikan karyawan, karyawan baru, pindahkan data pelamar

1. Buka halaman pelamar yang tahapnya **Diterima**.
2. Di bagian **Jadikan karyawan**, isi kode karyawan, tanggal masuk, status kepegawaian, dan bila sudah ada, jabatan serta kontraknya.
3. Tekan **Jadikan karyawan**.

Biodata, pendidikan, dan berkasnya pindah ke profil karyawan. Tiga hal diisi sesudahnya: gaji di **HRD › Payroll › Gaji Karyawan**, email slip gaji di data karyawan saat brankas terbuka, dan tanggal **Diakui mulai** pada pendidikan bila ijazahnya menjadi dasar tunjangan. Butuh hak Rekrutmen: Lowongan & Pelamar (HRD) dan hak menambah Karyawan.

## Berapa lama data pelamar kerja disimpan?
kata kunci: hapus data pelamar, data pribadi pelamar, masa simpan lamaran, pelamar minta dihapus

Pelamar yang tidak menjadi karyawan terhapus otomatis beserta berkas dan nilainya, bawaan 12 bulan sejak tahapnya terakhir berubah. Tanggalnya tertulis di halaman pelamar. Lamanya diatur per lowongan sebelum diajukan, dan tertulis di formulir yang disetujui pelamar.

Bila pelamar meminta datanya dihapus lebih cepat, tekan **Hapus** di halamannya. Penghapusan tidak bisa dibatalkan. Butuh hak hapus pada Rekrutmen: Lowongan & Pelamar (HRD).

## Bagaimana memasukkan data mesin absensi karyawan?
kata kunci: impor absensi, mesin fingerprint, sidik jari, unggah absen, berkas absensi, nomor mesin, attlog

1. Buka **HRD › Administrasi › Absensi Karyawan › Impor mesin**. Pilih mesinnya, atau tulis nama mesin baru.
2. Pilih berkas ekspor dari mesin (CSV, TXT, DAT, atau XLSX, paling besar 2 MB), lalu tekan **Periksa berkas**. Berkas .xls lama disimpan ulang dulu sebagai .xlsx di Excel.
3. Bila ada nomor yang belum dikenal, pilih karyawannya dan tekan **Simpan nomor**. Cukup sekali; impor berikutnya sudah mengenalinya.
4. Bila tanggal atau jamnya salah terbaca, buka **Susunan kolom**, betulkan, lalu simpan. Jangan mencentang jam jadwal sebagai jam tap.
5. Tekan **Impor**.

Berkas yang sama boleh diimpor lagi, rekapnya tidak menjadi dobel. Impor yang keliru bisa dihapus selama bulannya belum dikunci. Nomor tiap karyawan juga bisa diisi langsung di **HRD › Administrasi › Absensi Karyawan › Nomor mesin**; di sana pula ditandai karyawan yang **tidak wajib absen**. Butuh hak Absensi Karyawan (HRD).

## Bagaimana meninjau, mengoreksi, dan mengunci rekap absensi?
kata kunci: rekap absensi, koreksi absen, lupa absen, mesin mati, kunci absensi, buka kunci absensi, tanpa keterangan, tap kurang

1. Buka **HRD › Administrasi › Absensi Karyawan** dan pilih bulannya. Kolom **Tinjau** menandai yang perlu dilihat.
2. Tekan nama karyawan untuk melihat tiap harinya. Tekan **Koreksi**, isi status atau jamnya beserta alasan, lalu simpan. Petugas tidak bisa mengoreksi absensinya sendiri.
3. Setelah periodenya selesai, tekan **Kunci absensi**. Rekap itu yang dipakai slip gaji.
4. Bila paket gajinya sudah dibuat, tekan **Hitung ulang** di **HRD › Payroll › Proses Gaji**.

**Buka kunci** masih bisa selama paket gaji bulan itu belum diajukan. Penguncian ditolak bila belum ada data mesin, periodenya belum selesai, atau ada karyawan wajib absen yang belum punya nomor mesin. Butuh hak ubah pada Absensi Karyawan (HRD).

## Bagaimana mengatur jam kerja dan potongan terlambat?
kata kunci: potongan telat, aturan absensi, toleransi terlambat, jam masuk, pulang cepat, potongan kehadiran, denda telat, sif malam

1. Isi jam masuk dan pulang tiap hari di **HRD › Pengaturan › Pola Kerja & Hari Libur**. Hari yang jamnya kosong tidak dinilai telat. Jam pulang yang lebih kecil dari jam masuk berarti sif malam.
2. Buka **HRD › Pengaturan › Aturan Absensi**. Pilih kejadiannya (terlambat, pulang lebih awal, tap tidak lengkap, atau tanpa keterangan), batas menitnya, dan besar potongannya dalam rupiah atau persen tunjangan kehadiran sehari.
3. Atur tanggal awal periode absensi, misalnya 21 untuk tanggal 21 sampai 20.
4. Di **HRD › Pengaturan › Komponen Gaji**, tambah komponen berjenis Potongan dengan cara hitung **Potongan dari rekap absensi**, lalu pilih tunjangan kehadiran yang dipotong.
5. Minta keuangan memilih akun beban untuk potongan itu di **HRD › Payroll › Akun Penggajian**.

Untuk satu kejadian hanya tingkat tertinggi yang dipakai. Potongan sebulan dibatasi sebesar tunjangan kehadiran bulan itu bila batasnya dicentang. Jadwal sif yang berganti tiap minggu belum didukung; pakai koreksi atau tandai tidak wajib absen. Butuh hak Komponen Gaji (HRD).

## Bagaimana karyawan mengajukan izin, sakit, atau cuti?
kata kunci: izin karyawan, cuti, sakit, surat dokter, dinas luar, izin datang terlambat, izin pulang awal, jatah cuti, batal cuti

1. Buka **HRD › Administrasi › Izin & Cuti**.
2. Pilih jenisnya, tanggalnya, dan tulis keterangan. Lampirkan surat bila ada.
3. Tekan **Ajukan**. Izin baru berlaku setelah disetujui atasan.

Pengajuan yang belum diputus bisa dibatalkan sendiri. Yang sudah disetujui dibatalkan oleh petugas absensi dengan alasan. Bila muncul pesan akun belum ditautkan, minta HRD mengisi Akun Login di data karyawan. Bulan yang absensinya sudah dikunci tidak bisa diajukan izin lagi. Butuh hak Izin & Cuti Karyawan (HRD); petugas absensi bisa mengajukan untuk karyawan lain.

## Siapa yang menyetujui izin dan cuti karyawan?
kata kunci: setujui izin, tolak cuti, persetujuan izin, atasan, keputusan cuti

Atasan yang punya hak Persetujuan Izin & Cuti Karyawan (HRD), untuk karyawan di bagiannya dan sub-bagiannya. Buka **HRD › Administrasi › Persetujuan Izin**, lalu tekan **Setujui** atau **Tolak**; penolakan wajib disertai catatan. Untuk cuti, jumlah yang sudah terpakai tahun itu ditampilkan sebagai pertimbangan.

Izin milik sendiri atau yang diajukannya sendiri tidak bisa diputus. Pemegang hak itu yang sekaligus petugas absensi bisa memutus semua bagian. Bila daftarnya kosong, pastikan bagian terisi di data penggunanya.
