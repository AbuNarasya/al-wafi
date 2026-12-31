Panduan ini melengkapi panduan kesantrian dengan empat layar pengaturan PPSB yang jarang dibuka tetapi berpengaruh ke layar lain: Surat Pernyataan Wali, Target Santri, Setting Filter Termin Jatuh Tempo, dan Sumber Informasi. Keempatnya ada di grup **PPSB › Setting Awal**. Jalur menu ditulis persis seperti di sidebar dengan tanda › (grup › sub-grup › menu), dan hak akses disebut dengan nama modulnya seperti di layar Hak Akses Modul. Bila hak Anda kurang, mintalah kepada admin.

## Apa itu Surat Pernyataan Wali dan di mana dipakai?
kata kunci: surat pernyataan, pernyataan wali, persetujuan wali, syarat pendaftaran, pendaftaran portal, centang setuju, perjanjian wali, term

**PPSB › Setting Awal › Surat Pernyataan Wali** berisi teks yang dibaca dan disetujui wali saat mendaftarkan anaknya sendiri lewat portal wali. Di formulir pendaftaran portal, wali membaca teksnya lalu mencentang "Saya telah membaca dan menyetujui surat pernyataan di atas" sebelum bisa mendaftar. Persetujuan itu disimpan bersama salinan teksnya, jadi selalu bisa ditelusuri versi mana yang disetujui seorang wali.

Ada **empat jenis surat**, masing-masing satu tab di bagian atas layar: **SDTQ**, **SMP/SMA**, **SDTQ indent**, dan **SMP/SMA indent**. Portal memilih jenisnya otomatis dari pilihan wali di formulir:
- **SDTQ atau SMP/SMA** mengikuti jenjang. Jenjang yang di **PPSB › Setting Awal › Jenjang** ditandai *tidak berasrama* memakai surat SDTQ, jenjang berasrama memakai surat SMP/SMA.
- **Indent** bila tahun ajaran masuk yang dipilih wali jatuh **setelah** T.A pendaftaran yang sedang dibuka (T.A bertanda *default pendaftaran* di **PPSB › Setting Awal › Tahun Ajaran**). Contoh: PSB sedang membuka 2027/2028 → calon yang mendaftar untuk 2028/2029 memakai surat indent.

Tiap jenis disimpan berversi sendiri (Versi 1, 2, 3, dan seterusnya), dan tiap jenis punya **satu versi aktif**. Tab yang sudah punya versi aktif bertanda hijau "v…"; tab bertitik merah belum punya versi aktif, dan **wali calon jenis itu tidak bisa menyelesaikan pendaftaran di portal** (formulir menampilkan "Surat pernyataan untuk jenjang dan tahun ajaran ini belum tersedia"). Jenis lain tetap bisa mendaftar. Pendaftaran calon oleh petugas lewat **DATA SISWA/SANTRI › Calon Santri** tidak memakai surat ini.

Surat pernyataan juga harus **dicetak**, ditandatangani di atas materai, dan diserahkan wali ke PPSB (tidak diunggah); portal wali menampilkan petunjuk itu. Kotak **Hard copy bermaterai** di halaman ini menentukan apakah hard copy itu **wajib sebelum Siap Aktivasi**: tekan **Jadikan wajib** atau **Jadikan tidak wajib** (butuh hak Ubah; perubahan tercatat di Log Aktivitas). Penerimaannya dicentang per calon lewat **Hard copy diterima** di halaman Berkas Santri.

Persetujuan wali yang sudah masuk sebelumnya tetap tercatat pada jenis dan versinya. Melihat daftar butuh hak Surat Pernyataan Wali (Lihat) — minta admin.

## Bagaimana membuka atau menutup pendaftaran santri baru lewat portal wali?
kata kunci: buka pendaftaran portal, tutup pendaftaran portal, saklar pendaftaran, buat akun baru wali, akun keluarga baru, daftarkan anak lain, pendaftaran online, PSB online, wali tidak bisa daftar, cegah akun ganda

1. Buka **PPSB › Setting Awal › Jalur Pendaftaran**.
2. Kotak paling atas menunjukkan **Pendaftaran baru lewat portal: DIBUKA** (hijau) atau **DITUTUP** (merah), lengkap dengan siapa yang terakhir mengubahnya.
3. Tekan **Buka Pendaftaran** atau **Tutup Pendaftaran**, lalu setujui konfirmasinya.

Selama **DITUTUP** (keadaan bawaan):
- Tombol **Buat Akun & Daftarkan Calon Santri** di halaman depan dan halaman masuk portal hilang, dan halaman daftarnya menampilkan "Pendaftaran belum dibuka".
- Email yang belum tercatat di data keluarga mana pun ditolak di semua pintu masuk portal, jadi tidak ada akun keluarga baru yang terbentuk.
- Wali yang sudah punya akun tetap bisa masuk, tetapi tombol **Daftarkan anak lain** dan menu **Pendaftaran** hilang.
- Pendaftaran calon santri tetap bisa dicatat petugas lewat **DATA SISWA/SANTRI › Calon Santri**.

Selama **DIBUKA**, siapa pun bisa membuat akun keluarga baru dengan email aktif. Akibatnya, keluarga lama yang emailnya belum tercatat bisa tanpa sengaja membuat keluarga kedua dan mendaftarkan anaknya dua kali. Karena itu, buka hanya saat masa pendaftaran berjalan, dan pastikan email keluarga lama sudah terisi. Perubahan saklar tercatat di Log Aktivitas. Butuh hak Jalur Pendaftaran (Ubah) — minta admin.

## Bagaimana membuat atau merevisi surat pernyataan wali?
kata kunci: versi baru surat pernyataan, revisi surat, ubah isi surat pernyataan, tulis surat pernyataan, judul surat, berlaku mulai, tambah butir pernyataan

1. Buka **PPSB › Setting Awal › Surat Pernyataan Wali**, pilih tab jenisnya (SDTQ, SMP/SMA, SDTQ indent, atau SMP/SMA indent), lalu tekan **+ Versi Baru …**.
2. Pastikan isian **Jenis surat** benar; jenis tidak bisa diubah setelah disimpan. Isian **Judul** dan **Isi** sudah tersalin dari versi yang sedang aktif di jenis itu, jadi Anda cukup merevisi butir yang perlu.
3. Isi tanggal **Berlaku mulai**. Tanggal ini hanya keterangan di daftar; yang menentukan surat tampil kepada wali adalah status Aktif.
4. Tulis isi sebagai teks biasa. Baris baru dan penomoran (1. 2. 3.) tampil apa adanya kepada wali.
5. Bila perlu, lampirkan berkas PDF (lihat artikel tentang PDF surat pernyataan).
6. Tekan **Simpan**. Nomor versi diberikan otomatis dan dihitung per jenis.

Versi baru **belum aktif** sampai Anda menekan **Jadikan Aktif** di daftar — kecuali bila itu versi pertama jenis tersebut, yang langsung aktif. Butuh hak Surat Pernyataan Wali (Buat) — minta admin.

## Bagaimana menjadikan versi surat pernyataan aktif?
kata kunci: jadikan aktif, aktifkan surat pernyataan, ganti surat pernyataan, versi aktif, surat yang tampil ke wali, nonaktif, surat baru diperbarui panitia

1. Buka **PPSB › Setting Awal › Surat Pernyataan Wali**, lalu pilih tab jenisnya.
2. Tekan judul versi yang diinginkan untuk membuka isinya dan periksa sekali lagi.
3. Tekan **Jadikan Aktif**, lalu setujui konfirmasinya.

Versi yang sebelumnya aktif **di jenis yang sama** otomatis menjadi Nonaktif; jenis lain tidak tersentuh, dan sejak saat itu wali yang mendaftar membaca versi baru. Wali yang kebetulan sedang membuka formulir ketika versi diganti akan melihat pesan "Surat pernyataan baru saja diperbarui panitia. Muat ulang halaman dan baca kembali sebelum mendaftar." — minta wali memuat ulang halaman, membaca, lalu mendaftar lagi. Persetujuan wali yang sudah masuk sebelumnya tetap tercatat pada versi lama. Butuh hak Surat Pernyataan Wali (Ubah) — minta admin.

## Kenapa surat pernyataan tidak bisa diubah atau dihapus?
kata kunci: surat pernyataan terkunci, tidak bisa ubah surat, tidak bisa hapus surat, disetujui wali, tombol ubah hilang, versi sedang aktif, hapus versi

Ada dua sebab:

1. **Versi itu sudah disetujui wali.** Di daftar tampil label "Disetujui ... wali · terkunci", dan tombol Ubah serta Hapus tidak muncul. Teks yang sudah disetujui wali tidak boleh berubah, supaya satu nomor versi selalu berarti satu teks yang sama. Bila isinya perlu diganti, buat **+ Versi Baru**, lalu **Jadikan Aktif**. Pesan yang mungkin muncul: "Versi ... sudah disetujui ... wali, jadi tak bisa diubah/dihapus. Buat versi baru bila isinya perlu diganti."
2. **Versi itu sedang aktif** (hanya berlaku untuk hapus). Pesannya: "Versi ... sedang aktif. Aktifkan versi lain dulu, baru hapus yang ini."

Versi yang belum disetujui siapa pun masih bisa diubah lewat **Ubah**. Mengubah butuh hak Surat Pernyataan Wali (Ubah), menghapus butuh hak Surat Pernyataan Wali (Hapus) — minta admin.

## Apa yang terjadi bila jenjang atau tahun ajaran calon diubah setelah wali menyetujui surat pernyataan?
kata kunci: setuju ulang, persetujuan ulang, ganti jenjang, pindah tahun ajaran, indent batal, surat pernyataan berubah, jenis surat berubah, surat pernyataan diganti

Bila petugas mengubah jenjang atau tahun ajaran masuk seorang calon (misalnya calon indent dimajukan ke T.A pendaftaran yang sedang dibuka, atau calon pindah dari SDTQ ke SMP), jenis surat pernyataannya bisa berganti. Sistem memeriksanya sendiri:
- Di halaman **Berkas Santri** calon itu, baris **Surat Pernyataan (hard copy)** menampilkan jenis surat yang disetujui di portal. Bila jenisnya berganti, muncul kotak kuning "Jenjang / T.A calon berubah: wali perlu menyetujui ulang surat …".
- Di portal wali, halaman rincian anak menampilkan kotak **Surat pernyataan perlu disetujui ulang** berisi surat jenis baru. Wali membaca, mencentang, lalu menekan **Setujui surat pernyataan**.

Setelah wali menyetujui ulang, persetujuan lama berstatus *diganti* (tetap tersimpan sebagai riwayat), dan centang **Hard copy diterima** dikosongkan karena hard copy surat lama tidak berlaku lagi. Minta wali menyerahkan cetakan bermaterai surat yang baru. Pergeseran T.A pendaftaran setiap tahun **tidak** memicu persetujuan ulang; yang memicu hanya perubahan jenjang atau T.A calon itu sendiri. Santri yang sudah aktif tidak diminta menyetujui ulang. Bila surat jenis baru belum disiapkan, wali melihat pesan untuk menghubungi panitia; siapkan dulu versinya di tab jenis tersebut. Persetujuan ulang tercatat di Log Aktivitas.

## Bagaimana melampirkan PDF surat pernyataan untuk wali?
kata kunci: pdf surat pernyataan, unggah pdf, lampiran surat, unduh surat pernyataan, berkas pdf, hapus pdf, maksimal 2 mb

1. Saat membuat versi baru atau menekan **Ubah** pada versi yang belum disetujui wali, pilih berkas di isian **Berkas PDF** (tidak wajib).
2. Berkas harus PDF dengan ukuran maksimal 2 MB. Bila tidak sesuai, muncul pesan "Berkas surat pernyataan harus PDF." atau "Berkas PDF maksimal 2 MB."
3. Untuk mengganti, pilih berkas baru; untuk membuang, centang **Hapus PDF**, lalu tekan **Perbarui**.

Wali bisa mengunduh PDF itu dari formulir pendaftaran portal ("Unduh surat pernyataan (PDF)"). Yang disetujui wali tetap **teks Isi** di layar, bukan PDF-nya, jadi pastikan isi PDF sama dengan teks Isi. Begitu ada wali yang menyetujui versi itu, PDF-nya ikut terkunci. Versi tanpa PDF bertuliskan "Tanpa PDF — wali hanya membaca teks di atas." Butuh hak Surat Pernyataan Wali (Buat atau Ubah) — minta admin.

## Apa gunanya Target Santri dan bagaimana mengisinya?
kata kunci: target santri, target pendaftar, kuota santri baru, rencana penerimaan, target per jenjang, target tahun ajaran, plan, tambah target

**PPSB › Setting Awal › Target Santri** mencatat berapa santri baru yang ditargetkan per tahun ajaran dan per jenjang. Angka ini dibandingkan dengan capaian nyata di Dashboard PPSB.

1. Buka menunya, tekan **+ Tambah**.
2. Pilih **Tahun Ajaran** (hanya tahun ajaran yang berstatus aktif) dan **Jenjang**.
3. Isi **Target Laki-laki** dan **Target Perempuan**; **Total** terisi otomatis dari keduanya. Bila target belum dirinci per jenis kelamin, kosongkan keduanya dan isi Total saja.
4. Isi **Keterangan** bila perlu, lalu tekan **Simpan**.

Satu tahun ajaran dan satu jenjang hanya boleh punya satu baris target. Bila sudah ada, muncul pesan "Target jenjang ... untuk T.A ... sudah ada. Sunting baris itu." — tekan **Ubah** pada baris yang sudah ada. Menambah butuh hak Target Santri per Tahun Ajaran & Jenjang (Buat) — minta admin.

## Bagaimana mengubah atau menghapus target santri?
kata kunci: ubah target santri, koreksi target, hapus target, target salah, rincian laki-laki perempuan, belum dirinci L/P, total target

1. Buka **PPSB › Setting Awal › Target Santri**. Saring dengan kotak di kepala kolom Tahun Ajaran atau Jenjang bila barisnya banyak.
2. Tekan **Ubah** pada barisnya, perbaiki angkanya, lalu tekan **Perbarui**. Bila Laki-laki atau Perempuan diisi, Total selalu dihitung ulang dari keduanya.
3. Untuk membuang target, tekan **Hapus** dan setujui konfirmasinya.

Di daftar, kolom Target menampilkan rincian "L ... · P ..." atau tulisan "belum dirinci L/P". Selama sebuah target masih ada, tahun ajaran dan jenjangnya tidak bisa dihapus (pesannya menyebut "target santri" sebagai salah satu yang masih memakai); hapus targetnya dulu, atau cukup nonaktifkan tahun ajaran atau jenjang tersebut. Mengubah butuh hak Target Santri per Tahun Ajaran & Jenjang (Ubah), menghapus butuh (Hapus) — minta admin.

## Di mana melihat pencapaian target santri?
kata kunci: pencapaian target, plan vs aktual, dashboard ppsb, aktual santri, persen pencapaian, ikhwan akhwat, target belum tercapai, selisih target

Buka **Dashboard**, tab **PPSB**, lalu lihat tabel **Plan vs Aktual per Jenjang & Jenis Kelamin**. Plan diambil dari Target Santri tahun ajaran yang dipilih; Aktual adalah calon yang **sudah mulai membayar uang pangkal** — bukan sekadar mendaftar atau membayar registrasi. Pencapaian dihitung per jenjang, per jenis kelamin, dan totalnya.

Jenjang yang targetnya belum dirinci per jenis kelamin ditandai "—" pada kolom laki-laki dan perempuan; lengkapi rinciannya di **PPSB › Setting Awal › Target Santri**. Bila targetnya belum diisi sama sekali, persentase pencapaian tidak dihitung. Melihat tab ini butuh hak Dashboard — tab PPSB (Lihat) — minta admin.

## Apa gunanya Setting Filter Termin Jatuh Tempo?
kata kunci: filter termin, termin jatuh tempo, jendela hari, perlu ditagih, pilihan hari, default filter, angsuran uang pangkal, hanya yang lewat

**PPSB › Setting Awal › Setting Filter Termin Jatuh Tempo** mengatur pilihan pada daftar tarik-turun di bagian **Termin jatuh tempo — perlu ditagih** pada layar **PPSB › Transaksi › Angsuran Uang Pangkal**. Tiap angka hari menjadi satu pilihan "≤ n hari + lewat", artinya tampilkan termin yang jatuh tempo dalam n hari ke depan ditambah yang sudah lewat. Pilihan "hanya yang lewat" selalu tersedia.

Rentang hari yang sama juga dipakai untuk bagian **Potongan gelombang — mendekati tenggat 50%** di layar yang sama. Pengaturan ini hanya mengubah apa yang ditampilkan; tidak mengubah jadwal termin, tagihan, atau potongan siapa pun. Melihat butuh hak Setting Filter Termin Jatuh Tempo (Lihat) — minta admin.

## Bagaimana mengubah pilihan dan default filter termin jatuh tempo?
kata kunci: ubah filter termin, pilihan jendela hari, default saat halaman dibuka, 7 14 30 hari, simpan setting filter, pratinjau dropdown, daftar hari dipisah koma

1. Buka **PPSB › Setting Awal › Setting Filter Termin Jatuh Tempo**.
2. Di **Pilihan Jendela Hari**, ketik angka hari dipisah koma, misalnya 7,14,30. Tiap angka harus 1 sampai 365; angka kembar dibuang dan urutannya dirapikan otomatis.
3. Di **Pilihan Default Saat Halaman Dibuka**, pilih yang ingin langsung terpilih saat layar Angsuran Uang Pangkal dibuka, atau "hanya yang lewat".
4. Periksa **Pratinjau dropdown**, lalu tekan **Simpan** dan setujui konfirmasinya.

Pesan yang mungkin muncul: "Isi daftar hari dipisah koma, contoh: 7,14,30 (1–365 hari)." berarti ada isian selain angka dan koma; "Default filter harus salah satu dari daftar pilihan hari (atau "hanya yang lewat")." berarti default yang dipilih tidak ada di daftar. Petugas di layar Angsuran Uang Pangkal tetap bisa memilih rentang lain dari daftar itu kapan saja. Butuh hak Setting Filter Termin Jatuh Tempo (Ubah) — minta admin.

## Apa gunanya Sumber Informasi di PPSB?
kata kunci: sumber informasi, dari mana tahu pesantren, brosur, media sosial, referensi pendaftar, promosi, ranking sumber informasi, pilihan sumber

**PPSB › Setting Awal › Sumber Informasi** berisi daftar pilihan "dari mana calon tahu pesantren ini". Pilihan ini muncul di formulir pendaftaran calon oleh petugas (**DATA SISWA/SANTRI › Calon Santri**), di formulir ubah biodata santri, dan di formulir pendaftaran mandiri portal wali ("Dari mana Anda mengetahui Al Wafi?"). Mengisinya tidak wajib.

Hasilnya dirangkum di **Dashboard**, tab **PPSB**, pada tabel **Ranking Sumber Informasi**, yang menghitung pendaftar yang sudah membayar registrasi pada tahun ajaran yang dipilih. Pendaftar yang tidak memilih sumber dihitung sebagai "Tidak diisi". Melihat daftar butuh hak Sumber Informasi PPSB (Lihat) — minta admin.

## Bagaimana menambah atau mengubah pilihan sumber informasi?
kata kunci: tambah sumber informasi, ubah sumber informasi, kode sumber, nama sumber, minta keterangan tambahan, lainnya sebutkan, sumber baru

1. Buka **PPSB › Setting Awal › Sumber Informasi**, tekan **+ Tambah Sumber**.
2. Isi **Kode** (singkat, misalnya brosur) dan **Nama** yang tampil di formulir (misalnya Brosur / Spanduk). Kode tidak boleh sama dengan kode yang sudah ada dan tidak bisa diganti setelah disimpan.
3. Pilih **Status** Aktif.
4. Centang **Minta keterangan tambahan** bila pendaftar perlu menyebutkan rinciannya sendiri, seperti pilihan "Lainnya". Di formulir, pilihan itu bertanda "(sebutkan)" dan memunculkan isian teks.
5. Tekan **Simpan**.

Untuk mengubah nama, status, atau tanda keterangan, tekan **Ubah** lalu **Perbarui**. Baris bertanda "bawaan" adalah pilihan yang sudah ada sejak awal. Menambah butuh hak Sumber Informasi PPSB (Buat), mengubah butuh (Ubah) — minta admin.

## Bagaimana mengatur urutan pilihan sumber informasi?
kata kunci: urutan sumber informasi, geser baris, seret baris, naikkan turunkan, urutan pilihan formulir, susunan dropdown

Di **PPSB › Setting Awal › Sumber Informasi**, seret pegangan di kiri baris, atau tekan panah naik/turun di sebelahnya. Susunan di daftar ini menjadi urutan pilihan di formulir pendaftaran petugas maupun portal wali. Urutan tidak diatur dari formulir Ubah. Selama saringan di atas tabel menyembunyikan sebagian baris, penggeseran terkunci; kosongkan saringannya dulu. Butuh hak Sumber Informasi PPSB (Ubah) — minta admin.

## Kenapa sumber informasi tidak bisa dihapus?
kata kunci: hapus sumber informasi, tidak bisa hapus, sudah dipilih santri, nonaktifkan sumber, sumber lama, sembunyikan pilihan

Sumber yang sudah dipilih oleh calon atau santri tidak bisa dihapus, supaya riwayat pendaftarannya tetap terbaca. Pesannya: "Sumber "..." sudah dipilih ... santri. Nonaktifkan saja agar tak lagi muncul di formulir, tanpa menghapus riwayatnya."

Caranya: tekan **Ubah**, ganti **Status** menjadi Nonaktif, lalu **Perbarui**. Sumber nonaktif tidak lagi bisa dipilih untuk pendaftar baru, tetapi tetap terhitung dengan namanya di Ranking Sumber Informasi Dashboard PPSB. Santri yang dulu memilihnya tetap menyimpan sumber itu; di formulir ubah biodatanya, sumber lama tersebut tetap tampil sebagai pilihan. Menghapus sumber yang belum pernah dipakai butuh hak Sumber Informasi PPSB (Hapus) — minta admin.

## Di mana mengelola program donasi untuk portal wali?
kata kunci: program donasi, donasi, infaq, sedekah, donasi masjid, donasi bencana, grup lain-lain, menu lain-lain, buat program donasi

Buka **LAIN-LAIN › Program Donasi**. Grup LAIN-LAIN menampung modul di luar grup yang sudah ada. Isinya:
- **Infaq & Sedekah Umum**: satu baris tetap, selalu terbuka, tanpa target dan tanpa laporan penggunaan. Judul, uraian, dan gambarnya boleh diubah, tetapi tidak bisa dihapus.
- **Program spesifik** (mis. bangun masjid, karpet masjid, bencana alam): punya target, pencapaian, dan laporan penggunaan.

Untuk membuat program spesifik:
1. Tekan **+ Program Donasi**.
2. Isi **Judul**, **Uraian (tampil di portal)**, **Gambar sampul** (opsional), **Target donasi**, dan tanggal mulai/selesai (opsional).
3. Pilih **Status**: *Draf* (belum tampil di portal), *Aktif* (tampil dan menerima donasi), atau *Selesai* (tetap tampil dengan laporannya, tetapi tidak menerima donasi).
4. Tekan **Simpan**.

Setiap program spesifik otomatis mendapat dana terikat berkode **DON-…**, yang juga muncul di KEUANGAN › Kontrol › Dana Terikat. Saat program pertama kali Aktif, menu Donasi di portal wali memasang tanda lonceng. Butuh hak Program Donasi (buat untuk menambah, ubah untuk mengubah) — minta admin.

## Akun apa yang dipakai untuk donasi dan bagaimana mengaturnya?
kata kunci: akun donasi, infaq dan sedekah, titipan donasi spesifik, jurnal donasi, pengaturan akun donasi, coa donasi

Di **LAIN-LAIN › Program Donasi**, bagian **Pengaturan akun** di bawah tabel:
- **Akun donasi umum (Infaq dan Sedekah)**: donasi umum dari portal dijurnal D rekening penerima (bila lewat VA atau transfer) atau D Titipan Dompet Wali (bila dari Dompet Wali), K akun ini.
- **Akun donasi spesifik (Titipan Donasi Spesifik)**: donasi program spesifik dikredit ke akun titipan ini dengan tanda dana programnya.

Akun titipan harus sudah ada di COA (buat dulu di SETTING AWAL bila belum ada). Selama salah satu akun kosong, muncul peringatan kuning dan wali belum bisa berdonasi ke program tersebut. Tekan **Simpan akun**. Butuh hak Program Donasi (Ubah).

## Bagaimana angka terkumpul dan terpakai program donasi dihitung?
kata kunci: terkumpul donasi, terpakai donasi, pencapaian donasi, sisa dana donasi, donasi tunai, kas masuk donasi, kas keluar donasi, penggunaan donasi

Angkanya dibaca dari buku besar, bukan diketik:
- **Terkumpul** = jumlah kredit akun Titipan Donasi Spesifik yang bertanda dana program (DON-…).
- **Terpakai** = jumlah debet akun yang sama dengan dana yang sama.
- **Sisa dana** = terkumpul − terpakai.

Donasi dari portal lewat VA atau Dompet Wali tercatat otomatis; yang lewat **Transfer + bukti** baru dihitung setelah diverifikasi keuangan. Donasi tunai/transfer yang diterima kantor dicatat lewat **KEUANGAN › Transaksi › Kas Masuk**: kredit akun Titipan Donasi Spesifik dan pilih dana programnya. Penggunaan dana dicatat lewat **Kas Keluar**: debet akun Titipan Donasi Spesifik dan pilih dana yang sama. Bila dananya tidak dipilih, angka di portal tidak ikut berubah. Jurnal yang di-void tidak dihitung.

## Bagaimana menulis laporan penggunaan donasi untuk wali?
kata kunci: laporan penggunaan donasi, kabar penggunaan, foto penggunaan donasi, rincian penggunaan dana

Buka **LAIN-LAIN › Program Donasi**, tekan **Buka** pada programnya. Di bagian **Kabar penggunaan (tampil di portal)** isi tanggal, uraian, nominal, dan foto (opsional), lalu tekan **+ Tambah kabar**. Kabar langsung tampil di portal sebagai Laporan penggunaan. Bila jumlah kabar berbeda dengan Terpakai di buku besar, muncul peringatan kuning — samakan agar wali melihat angka yang cocok. Kabar bisa dihapus dengan tombol **Hapus**. Butuh hak Program Donasi (Ubah).

## Siapa saja yang sudah berdonasi ke sebuah program?
kata kunci: daftar donatur, nama donatur, siapa yang berdonasi, riwayat donasi program, donasi lewat portal

Buka programnya di **LAIN-LAIN › Program Donasi** (**Buka**). Bagian **Donasi lewat portal** menampilkan nomor, tanggal, nama keluarga, cara bayar (Virtual Account, Dompet Wali, atau transfer bank), dan nominal. Donasi transfer yang menunggu atau ditolak ikut tampil dengan statusnya, tetapi tidak masuk jumlah dan total. Nama donatur hanya terlihat oleh staf; portal wali hanya menampilkan angka total. Donasi tunai yang dicatat lewat Kas Masuk tidak masuk daftar ini, tetapi tetap terhitung di Terkumpul.

## Bagaimana memverifikasi donasi wali lewat transfer bank?
kata kunci: verifikasi donasi, donasi transfer, bukti transfer donasi, donasi menunggu verifikasi, tolak donasi, setujui donasi

Buka **LAIN-LAIN › Program Donasi**. Bila ada yang menunggu, kotak **Donasi transfer menunggu verifikasi** muncul paling atas (jumlahnya juga tampil di Persetujuan Saya dan lonceng):
1. Tekan **Lihat bukti**, lalu cocokkan nominal, tanggal, dan rekening tujuannya dengan mutasi bank.
2. Bila dananya sudah masuk, tekan **Verifikasi**. Jurnal langsung dibuat bertanggal tanggal transfer (transfer sebelum 1 Januari 2027 dibukukan 1 Januari 2027; tanggal aslinya tertulis di bawah tanggalnya): D rekening tujuan, K akun donasi (program spesifik bertanda dananya). Barulah donasi masuk ke angka Terkumpul.
3. Bila tidak cocok, tekan **Tolak** dan isi alasannya. Tidak ada jurnal yang dibuat, dan wali menerima alasan itu.

Jangan mencatatnya lagi lewat Kas Masuk, supaya tidak terhitung dua kali. Bulan yang masih punya donasi transfer menunggu tidak bisa ditutup. Butuh hak Program Donasi (Ubah) dan harus anggota tim keuangan. Pilihan transfer di layar donasi mengikuti saklar **Transfer + bukti** di SETTING AWAL › Setting Umum › Metode Pembayaran Portal.

## Kenapa program donasi tidak bisa dihapus?
kata kunci: hapus program donasi, tidak bisa hapus donasi, tutup program donasi, program selesai

Program yang sudah menerima donasi atau sudah punya jurnal bertanda dananya tidak bisa dihapus, supaya riwayatnya tetap terbaca. Ubah **Status** menjadi *Selesai*: program tetap tampil di portal beserta laporannya, tetapi tidak menerima donasi lagi. Donasi umum tidak pernah bisa dihapus. Menghapus program yang belum dipakai butuh hak Program Donasi (Hapus).
