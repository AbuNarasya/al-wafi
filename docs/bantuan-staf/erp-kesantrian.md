Panduan ini menjawab pertanyaan staf ERP Al Wafi tentang pekerjaan harian kesantrian dan keuangan santri: data santri dan wali, PPSB, pengaturan biaya, SPP dan tagihan lain, pembayaran, tunggakan, dompet dan kartu santri, tarik tunai kegiatan, laundry, perizinan, kehadiran asrama, klinik, serta pengaturan portal wali. Jalur menu ditulis persis seperti di sidebar dengan tanda › (grup › sub-grup › menu), dan hak akses disebut dengan nama modulnya seperti di layar Hak Akses Modul. Bila hak Anda kurang, mintalah kepada admin.

## Apa saja daftar santri yang ada dan apa bedanya?
kata kunci: daftar santri, santri aktif, calon santri, alumni, santri keluar, siap aktivasi, mengundurkan diri, data santri, cari santri, list santri

Semua daftar ada di grup **DATA SISWA/SANTRI**. Orangnya satu data yang sama; yang berbeda hanya tahapnya:

1. **Calon Santri** — pendaftar yang masih diproses PPSB.
2. **Calon Santri Siap Aktivasi** — berkas tuntas, menunggu tahun ajarannya dimulai.
3. **Calon Mengundurkan Diri** — calon yang mundur (arsip).
4. **Santri Aktif** — seluruh jenjang dalam satu daftar; saring jenjang, tingkat, jalur, status, dan status bayar di kepala tabel.
5. **Alumni** — yang sudah diluluskan.
6. **Santri Keluar** — yang keluar lewat alur pengunduran diri.

Kotak cari menerima nama, nomor pendaftaran, NISN, atau NIS. Butuh hak Calon Santri & Santri (Lihat), atau hak Ubah Data Santri (Lihat).

## Bagaimana cara mendaftarkan calon santri baru?
kata kunci: daftar calon, tambah calon santri, pendaftaran baru, input pendaftar, registrasi santri baru, daftarkan calon, psb, ppsb

1. Buka **DATA SISWA/SANTRI › Calon Santri**, tekan **+ Daftarkan Calon**.
2. **Cari wali** yang sudah ada (kakak-adik satu keluarga), atau isi data keluarga baru (kontak utama, nama, telepon, email, pekerjaan, alamat). Data keluarga baru wajib memuat nama ayah dan nama ibu (walau sudah meninggal), serta nama, telepon, dan email **Kontak Utama (Penanggung Jawab)**.
3. Isi data calon: nama, jenis kelamin, tempat dan tanggal lahir, NISN, jenjang, asal sekolah.
4. Pilih **Tahun Ajaran**, **Jalur**, dan **Gelombang** (wajib). Pilih "Tanpa Gelombang" untuk pindahan dan kasus khusus — tidak mendapat potongan.
5. Simpan dengan tombol **Daftarkan**.

Tagihan registrasi terbit otomatis sesuai tarif tahun ajaran, jenjang, dan jalur yang dipilih. Butuh hak Calon Santri & Santri (Buat). Pesan "NISN ... sudah terdaftar atas nama ..." berarti anak itu kemungkinan sudah pernah didaftarkan; lanjutkan dari data lamanya.

## Kenapa pilihan jalur atau gelombang kosong saat mendaftarkan calon?
kata kunci: jalur tidak muncul, gelombang kosong, tanpa gelombang, jalur disembunyikan, belum ada jalur aktif, tidak bisa pilih jalur

- **Jalur**: sebagian jalur disembunyikan bila tidak berlaku untuk jenjang dan tahun ajaran yang dipilih. Bila tertulis "belum ada jalur aktif", tambahkan dulu di **PPSB › Setting Awal › Jalur Pendaftaran**.
- **Gelombang**: hanya gelombang yang periodenya sedang berjalan untuk tahun ajaran itu yang ditawarkan. Bila belum ada, tertulis bahwa hanya "Tanpa Gelombang" yang bisa dipilih — atur periodenya di **PPSB › Setting Awal › Gelombang**.

Pilih dulu tahun ajaran dan jenjang, karena keduanya menentukan isi kedua pilihan itu.

## Kenapa calon santri tertahan di status Calon dan tidak bisa diproses?
kata kunci: calon tertahan, tidak bisa lanjut, pendaftaran macet, status calon tidak berubah, registrasi dihapus, koreksi registrasi nol, tidak bisa melanjutkan proses

Status **Calon** baru maju ke **Registrasi Terbayar** saat tagihan registrasinya lunas (pembayaran diverifikasi keuangan, atau dibayar wali lewat VA/Dompet Wali). Periksa tagihan registrasinya di halaman detail calon: bila masih **Belum bayar**, calon memang menunggu pembayaran. Bila tagihan registrasi dikoreksi menjadi **0** (status **Dihapus**), atau tarif registrasi jalurnya **Bebas**/**0**, calon langsung maju sendiri tanpa pembayaran. Bila calon tetap tertahan padahal tidak ada tagihan registrasi yang bisa dibayar, laporkan ke admin sistem.

## Bagaimana membebaskan biaya registrasi seorang calon?
kata kunci: bebas registrasi, gratis pendaftaran, pembebasan registrasi, tidak bayar registrasi, biaya daftar gratis

Di form **+ Daftarkan Calon** ada kotak pembebasan biaya registrasi beserta isian **Alasan pembebasan**. Kotak itu hanya muncul bagi pemegang hak Pembebasan Biaya Registrasi (Buat); tanpa hak itu centangnya tidak tampil sama sekali. Ini pembebasan per anak. Untuk membebaskan seluruh pendaftar satu jalur, yang dipakai adalah tanda **Bebas** pada sel tarif registrasi di menu Tarif.

## Bagaimana alur proses penerimaan calon santri dari daftar sampai diterima?
kata kunci: alur ppsb, tahap penerimaan, proses penerimaan, verifikasi berkas, seleksi, pengumuman, med check, status calon

Buka halaman detail calon (tekan namanya), lalu ikuti kotak **Proses Penerimaan**. Tahapnya berurutan dan tidak bisa dilompati:

1. **Calon** → **Registrasi Terbayar**: maju sendiri begitu tagihan registrasi lunas dan pembayarannya diverifikasi keuangan. Calon yang tak punya biaya registrasi — tarifnya **Bebas** atau **0**, dibebaskan per anak, atau tagihan registrasinya dikoreksi menjadi 0 lewat Koreksi Tagihan — langsung maju ke Registrasi Terbayar tanpa perlu membayar.
2. **Verifikasi Berkas** → status Berkas Terverifikasi.
3. Jalankan wawancara/observasi lewat bagian **Wawancara & Observasi** di bagian atas kotak Proses Penerimaan (**+ Jadwalkan wawancara**), lalu isi nilai baca Qur'an, nilai akademik, dan catatan seleksi, kemudian **Selesai Seleksi**. Hasil wawancara tidak lagi diketik di form seleksi — ia tersimpan di sesi wawancara digital.
4. **Umumkan: Diterima** atau **Umumkan: Tidak Lulus**.
5. **Med Check: Lolos** atau **Med Check: Gagal**. Gagal membatalkan penerimaan dan, seperti pengunduran diri, menutup tagihan registrasi/uang pangkal/perlengkapan yang belum lunas (yang sudah dibayar tidak dikembalikan otomatis). Bila masih ada setoran yang menunggu verifikasi, verifikasi atau tolak dulu.
6. Terbitkan tagihan uang pangkal & perlengkapan, lalu **Siap di Aktifkan**.

Semua tombol tahap butuh hak Calon Santri & Santri (Ubah).

## Kenapa calon masih berstatus "Calon" padahal wali sudah membayar registrasi?
kata kunci: status tidak berubah, masih calon, registrasi sudah bayar, belum terbayar, verifikasi berkas tidak muncul, tahap macet

Status naik ke **Registrasi Terbayar** hanya bila tagihan registrasi **lunas** dan pembayarannya sudah **diverifikasi** keuangan. Periksa di **PPSB › Transaksi › Pembayaran Tagihan PPSB**: bila pembayarannya masih berstatus menunggu verifikasi, minta tim keuangan memverifikasinya. Bila yang dibayar baru sebagian, statusnya tetap Calon sampai lunas.

## Bagaimana mengelola berkas calon atau santri (KTP, akta, KK, med check)?
kata kunci: berkas santri, dokumen santri, upload berkas, akta, kartu keluarga, ktp, kelengkapan berkas, berkas fisik, perlu diganti

1. Di halaman detail santri, tekan **📎 Berkas Santri**.
2. Bagian **Kelengkapan Berkas** menampilkan status tiap jenis berkas. Tekan **Terima** (atau **Terima (fisik)** bila diserahkan dalam bentuk kertas tanpa diunggah), atau **Perlu diganti** dengan alasan — wali dikabari.
3. Untuk mengunggah, pilih **Jenis Berkas**, pilih berkasnya, isi keterangan (wajib bila jenisnya "Lainnya").

Berkas yang tidak wajib bertanda **opsional**; berkas yang diatur "Tidak diminta" tidak tampil (lihat artikel "Bagaimana mengatur berkas wajib dan opsional untuk santri baru dan pindahan?"). Di bawahnya ada baris **Surat Pernyataan (hard copy)**: tekan **Hard copy diterima** setelah wali menyerahkan surat pernyataan bercetak yang ditandatangani di atas materai (tekan **Batalkan** bila salah centang). Untuk calon pindahan ada isian **Wali Kelas Sekolah Asal** sebagai kontak konfirmasi. Butuh hak Berkas Santri (Lihat untuk membuka, Buat untuk mengunggah/memutus/mencentang hard copy, Hapus untuk membuang).

## Bagaimana mengatur berkas wajib dan opsional untuk santri baru dan pindahan?
kata kunci: berkas wajib, berkas opsional, dokumen mandatory, berkas tidak diminta, setting berkas, berkas pindahan, rapot terakhir, aturan berkas, berkas pendaftaran

1. Buka **PPSB › Setting Awal › Berkas Pendaftaran**.
2. Untuk setiap berkas, pilih **Wajib**, **Opsional**, atau **Tidak diminta** di kolom **Santri baru** dan kolom **Santri pindahan**.
3. Tekan **Simpan aturan berkas**.

Berkas **Wajib** harus sudah **diterima** petugas sebelum calon bisa ditandai Siap di Aktifkan; berkas setelah lulus (Surat Keterangan Sekolah, Hasil Med Check) baru dituntut sesudah calon dinyatakan lulus. Berkas **Opsional** boleh dikosongkan, dan berkas **Tidak diminta** disembunyikan dari portal wali. Hitungan "x dari y berkas wajib" di portal wali ikut aturan ini. KTP Wali tetap hanya diminta dari keluarga yang punya wali tersendiri; Dokumen Lainnya selalu opsional.

Kolom **Santri pindahan** berlaku untuk calon di jalur yang dicentang **Jalur santri pindahan** di **PPSB › Setting Awal › Jalur Pendaftaran**. Perubahan aturan tercatat di Log Aktivitas. Butuh hak Berkas Pendaftaran (Lihat untuk membuka, Ubah untuk menyimpan).

## Bagaimana memakai tarif T.A lain untuk calon santri indent?
kata kunci: indent, tarif indent, daftar tahun depan, tarif tahun lalu, tarif lama, tarif khusus calon, biaya sama dengan tahun ini, tarif terkunci

Calon yang mendaftar untuk T.A depan (mis. T.A 2028/2029 saat T.A berjalan 2027/2028) boleh dikenai tarif T.A lain, dipilih per jenis biaya:

1. Buka detail calon santri, cari kotak **Tarif Indent**.
2. Untuk **Registrasi**, **Uang Pangkal**, **Perlengkapan**, dan **SPP (tahun pertama)**, pilih **Tarif T.A …** atau biarkan **Tarif normal**.
3. Tekan **Simpan tarif indent**.

Tarif pilihan hanya berlaku untuk tagihan T.A masuk calon itu; SPP hanya tahun pertama, tahun berikutnya kembali ke tarif yang berlaku. **Daftar ulang** selalu mengikuti tarif yang berlaku. Tagihan registrasi yang belum dibayar sepeser pun langsung disesuaikan (tercatat sebagai Koreksi Tagihan); bila sudah dibayar sebagian, atau uang pangkal/perlengkapan sudah terbit, sesuaikan nominalnya dengan **Koreksi Tagihan**. Usulan nominal di kotak **Tagihkan Uang Pangkal & Perlengkapan** dan nominal SPP mengikuti pilihan ini. Perubahan tercatat di Log Aktivitas. Butuh hak Calon Santri & Santri (Ubah). Bila tarif registrasi T.A pilihan berstatus **Bebas** atau belum diisi, tagihan registrasi yang sudah terbit tidak diubah — layar menyebutkannya; pakai **Koreksi Tagihan** ke 0 bila memang dibebaskan.

## Bagaimana menerbitkan tagihan uang pangkal dan perlengkapan untuk calon yang diterima?
kata kunci: tagih uang pangkal, terbitkan uang pangkal, biaya perlengkapan, tagihan up, uang gedung, uang masuk, potongan gelombang

Tagihan ini hanya bisa diterbitkan setelah calon dinyatakan **Diterima**.

1. Buka detail calon, cari kotak **Tagihkan Uang Pangkal & Perlengkapan**.
2. Isi **Nominal Normal** uang pangkal (angka usulan dari tarif sudah terisi dan boleh diubah). Bila gelombangnya berpotongan, tagihan terbit sebesar nominal normal dikurangi potongan.
3. Isi **Biaya Perlengkapan** — tidak dipotong potongan gelombang. Kosongkan bila tidak dipungut; 0 = gratis.
4. Isi **Jatuh Tempo** dan **Keterangan** (wajib bila nominal 0).
5. Periksa blok **SPP Bulanan**: bila calon ini punya SPP khusus, tekan ubah dan isi nominalnya. SPP tidak ikut terbit sekarang.
6. Tekan **Terbitkan Tagihan**.

Tahap ini belum menerbitkan jurnal; jurnalnya terbit saat santri diaktifkan. Butuh hak Calon Santri & Santri (Ubah).

## Muncul pesan "Tarif ... belum diisi" saat menagih, apa yang harus dilakukan?
kata kunci: tarif belum diisi, tarif kosong, isi selnya, tidak bisa menagih, gagal terbit, tarif tidak ditemukan, belum ada tarif

Artinya sel tarif untuk tahun ajaran, jenjang, jalur (dan tingkat, bila tarifnya bertingkat) itu masih kosong. Aplikasi sengaja berhenti, bukan menagih nol.

1. Catat tahun ajaran, jenjang, dan jalur yang disebut di pesan.
2. Buka **SETTING AWAL › Setting Biaya › Tarif**, pilih tahun ajaran dan jenjangnya.
3. Isi angkanya, atau centang **Bebas** bila memang tidak dipungut, lalu simpan.
4. Ulangi penagihan.

Mengisi tarif butuh hak Tarif (Ubah). Pesan serupa: "Tahun ajaran santri belum terisi" atau "tingkat santri ini belum terisi" berarti data santrinya yang perlu dilengkapi dulu.

## Bagaimana mengoreksi nominal uang pangkal atau perlengkapan yang salah ketik?
kata kunci: koreksi uang pangkal, salah nominal, salah ketik tagihan, ubah nominal perlengkapan, koreksi tagihan ppsb, ralat nominal

Di detail santri, pada baris **Uang pangkal tertagih** (atau perlengkapan), tekan tombol koreksi. Isi **Nominal Normal yang Benar**, jatuh tempo, dan **Alasan Koreksi**, lalu **Simpan Koreksi**. Sisa tagihan dihitung ulang dan potongan gelombang tetap berlaku.

Koreksi ditolak bila:
- masih ada pembayaran yang **menunggu verifikasi** — selesaikan dulu;
- tagihannya **sudah diakrualkan** saat aktivasi — koreksinya harus lewat jurnal penyesuaian oleh keuangan;
- nominal baru lebih kecil dari yang sudah dibayar — kelebihannya diselesaikan keuangan dulu.

Bila santri punya rencana angsuran aktif, rencana itu dinonaktifkan dan terminnya perlu disusun ulang. Butuh hak Calon Santri & Santri (Ubah).

## Bagaimana menandai calon siap diaktifkan dan mengaktifkan santri?
kata kunci: aktivasi santri, aktifkan santri, siap diaktifkan, daftar ulang calon, jadi santri aktif, aktifkan sekarang, santri masuk tengah tahun

1. Setelah calon **Lolos Kesehatan**, tekan **Siap di Aktifkan** di detail calon. Santri **belum** aktif saat itu; ia pindah ke daftar **Calon Santri Siap Aktivasi**.
2. Aktivasinya menyala sendiri saat tahun ajaran masuknya dimulai, beserta jurnal akrual uang pangkal dan perlengkapan. Sampai saat itu ia belum ditagih SPP dan belum ikut kenaikan tingkat.
3. Untuk santri yang masuk di tengah tahun ajaran, tekan **Aktifkan Sekarang** di detailnya.

Pesan "Santri ini tidak punya jadwal aktivasi yang menunggu" berarti tombol **Siap di Aktifkan** belum ditekan. Semua berkas wajib harus sudah **diterima** staf di Berkas Santri; bila belum, tombol menolak dengan pesan "Berkas ... belum lengkap". Butuh hak Calon Santri & Santri (Ubah).

## Bagaimana mengaktifkan banyak calon sekaligus?
kata kunci: aktivasi massal, aktifkan banyak, aktifkan semua, centang santri, aktifkan yang dicentang, satu angkatan

1. Buka **DATA SISWA/SANTRI › Calon Santri Siap Aktivasi**.
2. Centang calon yang ingin diaktifkan sekarang.
3. Tekan **Aktifkan yang Dicentang** dan konfirmasi.

Jurnal akrual uang pangkal dan perlengkapan terbit untuk masing-masing. Satu santri yang gagal tidak menahan yang lain; namanya dan sebabnya disebut di pesan. Butuh hak Calon Santri & Santri (Ubah).

## Bagaimana mengubah biodata santri?
kata kunci: ubah data santri, edit santri, ganti nama santri, salah nama, perbaiki biodata, ubah nis, koreksi data santri

1. Buka detail santri, tekan **✏️ Ubah Data**.
2. Perbaiki isiannya, lalu simpan.

Yang **tidak** bisa diubah di sini: status (punya tahapnya sendiri), gelombang, tahun ajaran masuk, dan nomor pendaftaran — karena menentukan tarif tagihan yang sudah terbit. Nominal SPP khusus diatur di menu SPP. **Nama** dan **Jalur pendaftaran** hanya bisa diubah oleh admin atau pemegang hak Ubah Data Santri (Ubah), dan perubahannya tercatat di Jejak Audit. Mengubah jalur wajib disertai alasan; tagihan registrasi, uang pangkal, dan perlengkapan yang sudah terbit TIDAK ikut berubah (daftarnya ditampilkan di formulir) — bila nominalnya harus mengikuti jalur baru, sesuaikan lewat Koreksi Nominal Tagihan. NIS boleh dikoreksi bila salah ketik, asal tidak sama dengan santri lain. Butuh hak Calon Santri & Santri (Ubah) atau Ubah Data Santri (Ubah).

## Bagaimana mencatat calon yang mengundurkan diri?
kata kunci: calon mundur, batal daftar, mengundurkan diri calon, tidak jadi masuk, hapus calon, calon batal

Di detail calon, tekan **Mengundurkan Diri**, tulis alasannya, lalu **Konfirmasi**. Calon pindah ke daftar **Calon Mengundurkan Diri** dan riwayatnya tetap tersimpan. Bila calon sudah berstatus **Siap Diaktifkan**, jadwal aktivasinya ikut ditarik (berstatus dibatalkan), dan link wawancara yang belum selesai ikut tertutup. Calon yang sudah melewati tahap awal tidak bisa dihapus — pesan "Santri berstatus ... tidak boleh dihapus" meminta Anda memakai pengunduran diri ini. Untuk santri yang **sudah aktif**, tombol ini tidak berlaku; pakai alur Pengunduran Diri Santri Aktif. Butuh hak Calon Santri & Santri (Ubah).

## Bagaimana mengajukan pengunduran diri santri aktif?
kata kunci: santri keluar, pengunduran diri, berhenti sekolah, pindah sekolah, keluar pesantren, resign santri, undur diri santri aktif

Santri aktif hanya bisa keluar lewat alur Pengunduran Diri. Wali bisa mengajukan dari portal, atau staf mengajukan atas namanya:

1. Buka detail santri, cari kotak **Pengunduran Diri Santri Aktif**.
2. Isi **Alasan**, **Rencana tanggal keluar**, dan unggah **Surat pengajuan dari wali** (wajib).
3. Tekan **Kirim ke Wali Kelas**. Wali dikabari lewat portal.

Seluruh tagihan (SPP, sisa uang pangkal dan perlengkapan, tagihan lain) **tetap ditagih**. Butuh hak Pengunduran Diri Santri (Buat).

## Bagaimana memproses pengajuan pengunduran diri sampai santri dikeluarkan?
kata kunci: proses pengunduran diri, clearance, wali kelas, kepala sekolah, keluarkan santri, dapodik, verifikasi pengunduran

Buka **DATA SISWA/SANTRI › Pengunduran Diri**. Tab **Perlu tindakan saya** berisi pengajuan yang menunggu Anda. Urutannya:

1. **Verifikasi wali kelas** — **Verifikasi & teruskan**, atau **Kembalikan ke wali** dengan catatan.
2. **Persetujuan kepala sekolah** jenjangnya — **Ya, setujui** atau **Tidak** (catatan wajib).
3. **Clearance** keuangan, kesantrian, dan admin sekolah — tiap pihak menekan **Beri clearance ✓** (bisa mengunggah dokumen).
4. **Pengeluaran & Dapodik** — di tab **Siap dikeluarkan**, centang lalu tekan **Keluarkan santri (proses akhir bulan)**.

Wali kelas diatur di master Kelas, kepala sekolah di master Jenjang. Clearance butuh hak Clearance Pengunduran Diri sesuai pihaknya; mengeluarkan butuh hak Clearance Pengunduran Diri — Admin Sekolah (Ubah). Setelah dikeluarkan, sisa tagihan PPSB dibatalkan, tetapi SPP dan tagihan lain tetap tertagih.

## Bagaimana menerbitkan NIS santri?
kata kunci: nis, nomor induk, generate nis, terbitkan nis, buat nis, format nis, nomor induk santri

1. Buka **KEPENDIDIKAN › Administrasi › Generate NIS**.
2. Centang santri yang akan diberi NIS, lalu terbitkan dan konfirmasi.

NIS diterbitkan massal dan manual karena nomornya berurut menurut **abjad nama** dalam satu angkatan jenjang. Nomor yang sudah terbit tidak bisa ditarik kembali. Formatnya bisa diatur di layar yang sama (misalnya kode tahun ajaran dan tingkat masuk); mengubah format tidak mengubah NIS yang sudah ada. Menerbitkan butuh hak NIS (Buat); mengubah format butuh hak NIS (Ubah).

## Bagaimana menaikkan tingkat atau meluluskan santri di akhir tahun ajaran?
kata kunci: naik kelas, kenaikan tingkat, naik tingkat, kelulusan, luluskan, mengulang, tinggal kelas, alumni, akhir tahun

1. Buka **KEPENDIDIKAN › Administrasi › Kenaikan Tingkat & Kelulusan**.
2. Pilih tahun ajaran tujuan dan jenjang.
3. Tiap baris punya keputusan: **Naik tingkat**, **Mengulang**, **Melanjutkan (daftar ke jenjang berikutnya)**, **Lulus (alumni)**, atau **Lewati**. Isi tanggal lulus untuk yang diluluskan.
4. Tetapkan dan konfirmasi.

Keputusan ini **dijadwalkan**: data santri baru berubah saat tahun ajaran tujuan dimulai. Jalankan kenaikan tingkat **sebelum** Penagihan Daftar Ulang, karena tarif daftar ulang mengikuti tingkat yang baru. Menyaring hanya menyembunyikan baris; keputusan baris tersembunyi tetap ikut terkirim. Tunggakan tidak dihapus — alumni tetap bisa ditagih. Butuh hak Kenaikan Tingkat & Kelulusan (Lihat untuk pratinjau, Buat untuk menetapkan).

## Bagaimana santri naik ke jenjang berikutnya (misalnya SMP ke SMA)?
kata kunci: naik jenjang, pendaftaran lanjutan, jenjang lanjutan, lanjut sma, lanjut smp, daftar jenjang berikutnya, santri internal

Santri internal melewati PPSB jenjang berikutnya lewat **pendaftaran lanjutan**:

1. Pilih **Melanjutkan** di Kenaikan Tingkat, atau buka kotak **Jenjang Lanjutan** di detail santri lalu pilih **Tahun Ajaran Tujuan**.
2. Tagihan registrasi jenjang lanjutan terbit bila tarifnya diisi. Tahapnya maju sendiri begitu tagihan itu lunas dan diverifikasi.
3. Tahap berkas dilewati; lanjutkan **Simpan Seleksi**, **Diterima**, dan **Med Check: Lolos**.
4. Terakhir isi tingkat baru, uang pangkal, perlengkapan, dan jatuh tempo, lalu eksekusi kenaikan.

Selama prosesnya, santri tetap aktif di jenjang lama dan tetap ditagih SPP. Bila jenjangnya tidak punya jenjang lanjutan, santrinya menjadi alumni. Butuh hak Calon Santri & Santri (Ubah).

## Apakah alumni dan santri keluar masih bisa ditagih?
kata kunci: alumni nunggak, tagihan alumni, santri keluar bayar, tunggakan lulusan, piutang alumni, bayar setelah lulus

Ya. Alumni dan santri keluar tetap muncul di pemilih santri pembayaran, karena keduanya bisa meninggalkan tunggakan yang masih sah ditagih. Catat pembayarannya seperti biasa di **KEPENDIDIKAN › Transaksi › Pembayaran SPP & Tagihan Lain**. Yang tidak lagi muncul di pemilih adalah calon yang mengundurkan diri. Untuk memeriksa sisa kewajiban dua arah (hutang santri dan titipan dompet) sebelum santri pergi, pakai **KEPENDIDIKAN › Kontrol › Bebas Tanggungan**.

## Bagaimana memasukkan santri lama yang sudah bersekolah tanpa lewat PPSB?
kata kunci: input manual santri, santri lama, santri susulan, tanpa ppsb, data lama, migrasi santri, tunggakan awal

Buka **SETTING AWAL › Setting Umum › Input Manual Santri Aktif**. Layar ini untuk satu-dua santri yang sudah bersekolah sebelum aplikasi dipakai; untuk banyak santri sekaligus pakai **Impor Data Awal**.

1. Isi identitas: **NIS** asli, nama lengkap, jenis kelamin, jenjang, **Tingkat**, **Jalur**, dan **T.A Masuk (angkatan)** — tahun ia masuk, bukan tahun berjalan.
2. Bila ada tunggakan lama, tambahkan barisnya beserta perlakuan posting.

Santri langsung berstatus Aktif tanpa tagihan registrasi dan tanpa potongan gelombang. Jangan dipakai untuk pendaftar baru. Perlakuan "Saldo awal" dan "Kas basis" (tanpa jurnal) khusus admin; staf lain hanya bisa memakai "Akrual sekarang". Butuh hak Input Manual Santri Aktif (Buat).

## Bagaimana mengatur kelas dan menempatkan santri ke kelas?
kata kunci: kelas, rombel, penempatan kelas, bagi kelas, wali kelas, pindah kelas, tambah kelas

1. Buat kelas di **DATA SISWA/SANTRI › Kelas** (pilih jenjang, tekan **Tambah kelas**). Wali kelas ditetapkan di sini.
2. Buka **DATA SISWA/SANTRI › Penempatan Kelas**, centang santri, pilih kelasnya, tekan **Tempatkan**.

Daftar penempatan hanya berisi santri aktif yang belum berkelas; centang **Tampilkan juga yang sudah berkelas** untuk memindahkan. Kenaikan tingkat mengosongkan kelas, jadi santrinya muncul lagi untuk ditempatkan ke kelas baru. Butuh hak Kelas (rombel) & Penempatan Kelas (Buat untuk kelas baru, Ubah untuk menempatkan).

## Bagaimana menambah atau mengubah data wali/keluarga?
kata kunci: data wali, tambah wali, ubah wali, keluarga santri, orang tua, nomor hp wali, kontak utama, ganti telepon wali

1. Buka **DATA SISWA/SANTRI › Wali / Keluarga**. Cari lewat nama atau telepon.
2. Tekan **+ Tambah Wali** untuk keluarga baru, atau ubah pada barisnya.
3. Pilih **Kontak Utama (Penanggung Jawab)**, lalu lengkapi isian wajibnya:
   - **Nama ayah** dan **nama ibu** selalu wajib, walaupun sudah meninggal dunia.
   - Kontak utama wajib lengkap: **nama, telepon, dan email**.
   - Telepon dan email orang tua yang bukan kontak utama boleh kosong. Data wali hanya wajib bila wali menjadi kontak utama.

Aturan ini sama dengan portal wali, tempat wali juga bisa memilih atau mengganti penanggung jawabnya sendiri lewat menu Data Wali (staf pemegang hak ubah santri menerima kabar setiap kali diganti). Karena itu, saat mengubah data keluarga lama yang belum lengkap, sistem akan meminta nama ibu/ayah atau email kontak utama yang masih kosong. Pesan "Nomor ... sudah dipakai wali ..." berarti keluarga itu sudah ada — bila kakak-adik, pakai data wali itu. Wali yang masih menaungi santri tidak bisa dihapus; nonaktifkan saja. Email dipakai wali untuk masuk portal. Butuh hak Wali / Keluarga Santri (Buat atau Ubah).

## Bagaimana mengunduh daftar wali beserta ID wali dan anaknya?
kata kunci: unduh wali, excel wali, export wali, id wali, id erp wali, id erp anak, daftar wali santri, saldo mywafi, cocokkan saldo wali

1. Buka **DATA SISWA/SANTRI › Wali / Keluarga**.
2. Bila hanya perlu sebagian, cari dulu nama atau teleponnya; hasil pencarian itu yang terunduh.
3. Di baris **Unduh**, tekan **Excel** (atau **CSV** / **PDF**). Tombol **Kolom** untuk memilih kolom tertentu saja.

Isinya satu baris per keluarga: **ID Wali**, **Nama Wali** (kontak utama), **Anak**, **ID ERP Anak**, dan **NIS Anak**. Anak yang aktif, alumni, dan sudah keluar ikut; calon santri tidak. Nomor HP dan email tidak ikut. Saringan per kolom di kepala tabel tidak memengaruhi unduhan. Untuk mencocokkan saldo dompet MyWafi, pakai **ID ERP Anak**, bukan nama wali, karena kontak utama di ERP bisa ibu sedangkan di MyWafi ayah. Butuh hak Wali / Keluarga Santri (Lihat).

## Bagaimana mengirim link verifikasi data wali lewat WhatsApp?
kata kunci: verifikasi data wali, link verifikasi, kirim link wa, whatsapp wali, salin pesan, buat link, verifikasi keluarga

1. Buka **DATA SISWA/SANTRI › Wali / Keluarga**, tekan **Verifikasi Data Wali**.
2. Pastikan saklar di atas berbunyi **Verifikasi data: AKTIF**.
3. Pilih tanggal **Mulai berlaku**, lalu tekan **Buat link untuk semua yang belum punya**, atau **Buat link** per keluarga.
4. Pada baris keluarga, tekan tombol kirim WhatsApp, atau **Salin pesan** lalu tempel di WhatsApp.

Wali membuka link, memeriksa dan membetulkan data keluarga dan santri, lalu membuktikan email aktifnya dengan kode — email itu langsung menjadi akun portal. Link berlaku 30 hari sejak tanggal mulai. Butuh hak Wali / Keluarga Santri (Lihat untuk membuka, Ubah untuk membuat dan mengirim link).

## Bagaimana membuat atau mencetak QR code link verifikasi data wali?
kata kunci: qr code verifikasi, kode qr wali, cetak qr, kartu qr, scan qr verifikasi, pindai qr, link verifikasi qr, bagikan lewat wali kelas

1. Buka **DATA SISWA/SANTRI › Wali / Keluarga**, tekan **Verifikasi Data Wali** (saklar harus **AKTIF**).
2. Untuk satu keluarga: pada barisnya tekan **QR** — QR berukuran besar terbuka di tab baru, siap dipindai wali langsung dari layar. Bila ingin mencetaknya, tekan **Cetak** di bawah QR: terbuka kartu siap cetak, lalu tekan **Cetak** sekali lagi.
3. Untuk banyak keluarga: pilih saringan **jenjang** dan/atau **kelas** bila perlu, lalu tekan **Cetak kartu QR**. Terbuka halaman siap cetak A4 (8 kartu per lembar) berisi nama keluarga, nama dan kelas anak, QR, batas berlaku, dan petunjuk singkat. Tekan **Cetak**, lalu potong di garis putus-putus.

QR berisi link verifikasi yang sama dengan pesan WhatsApp, jadi status (Dibuka/Selesai), cabut, dan kedaluwarsa tetap berlaku. Hanya link yang masih berlaku dan belum selesai yang dicetak; keluarga tanpa link perlu dibuatkan link dulu. Kartu QR adalah kunci masuk data keluarga itu — serahkan dalam amplop hanya kepada wali yang bersangkutan; bila kartu hilang, **Cabut** link-nya lalu buat yang baru. Setiap tampil/cetak QR tercatat di Log Aktivitas. Butuh hak Wali / Keluarga Santri (Ubah).

## Apa arti status link verifikasi dan bagaimana mencabut atau mengulang?
kata kunci: status verifikasi, belum dikirim, terkirim, sudah dibuka, selesai, kedaluwarsa, cabut link, verifikasi ulang, akhiri verifikasi

Status di layar **Verifikasi Data Wali**: **Belum ada link**, **Belum mulai**, **Belum dikirim**, **Terkirim**, **Sudah dibuka**, **Selesai**, dan **Kedaluwarsa**.

- **Cabut** — link keluarga itu tidak bisa dibuka lagi.
- **Buat link baru** — untuk link yang kedaluwarsa atau dicabut.
- **Verifikasi ulang** — untuk keluarga yang sudah selesai; akun portalnya tetap berlaku.
- **Akhiri verifikasi** — mencabut sekaligus semua link yang belum diselesaikan.
- Saklar **AKTIF/NONAKTIF** — menahan sementara semua link tanpa mencabutnya; menyalakannya lagi menghidupkan link lama.

Butuh hak Wali / Keluarga Santri (Ubah).

## Kenapa ada wali yang belum bisa masuk portal?
kata kunci: wali tidak bisa login portal, kesiapan portal, email wali kosong, email kembar, akun portal wali, portal wali belum bisa

Buka **DATA SISWA/SANTRI › Wali / Keluarga**, tekan **Kesiapan Portal Wali**. Halaman ini menghitung keluarga dengan anak aktif atau masih dalam proses PSB, berapa yang sudah bisa masuk dan yang belum, beserta sebabnya — misalnya email belum diisi atau satu email dipakai dua keluarga. Wali masuk portal dengan email, jadi perbaikannya cukup lewat tombol **Ubah** di tiap baris: isi email ayah, ibu, atau wali (siapa pun yang akan memakai portal). Butuh hak Wali / Keluarga Santri (Lihat, dan Ubah untuk memperbaiki).

## Bagaimana menambah tahun ajaran baru?
kata kunci: tahun ajaran, ta baru, tambah tahun ajaran, tanggal mulai, periode tahun ajaran, ganti tahun ajaran

1. Buka **PPSB › Setting Awal › Tahun Ajaran**, tambah baru.
2. Isi **Tahun Ajaran** berformat YYYY/YYYY, **Tanggal Mulai**, **Tanggal Selesai**, dan status.

Kode tahun ajaran tidak bisa diubah setelah disimpan karena menjadi rujukan data lain. Tanggal mulai dan selesai wajib benar: penerbitan SPP mencari tahun ajaran dari rentang tanggal ini. Pesan "Belum ada tahun ajaran yang memuat periode ..." saat menerbitkan SPP berarti tahun ajarannya belum dibuat atau tanggalnya belum mencakup bulan itu. Butuh hak Tahun Ajaran (Buat).

## Bagaimana mengatur jalur pendaftaran?
kata kunci: jalur pendaftaran, jalur reguler, jalur beasiswa, jalur pindahan, tambah jalur, jalur setelah naik jenjang, bebas uang pangkal

Buka **PPSB › Setting Awal › Jalur Pendaftaran**. Isi **Kode**, **Nama Jalur**, **Jalur Setelah Naik Jenjang** (jalur yang berlaku sesudah santri naik ke jenjang berikutnya — menentukan tarif uang pangkal lanjutannya), keterangan, dan status. Jalur berlaku untuk semua tahun ajaran; besaran biayanya per jalur diisi di menu **Tarif**. Jalur bertanda bebas uang pangkal tidak ditagih uang pangkal sama sekali, apa pun isi sel tarifnya. Centang **Jalur santri pindahan** untuk jalur pindahan: calonnya mengikuti kolom Santri pindahan di **PPSB › Setting Awal › Berkas Pendaftaran**. Butuh hak Jalur Pendaftaran (Buat/Ubah).

Di bagian atas halaman yang sama ada saklar **Pendaftaran baru lewat portal** (Buka / Tutup Pendaftaran) — lihat artikel tentang membuka atau menutup pendaftaran santri baru lewat portal wali.

## Bagaimana mengatur gelombang pendaftaran dan potongannya?
kata kunci: gelombang, potongan gelombang, diskon gelombang, gelombang 1, early bird, masa berlaku potongan, potongan uang pangkal

1. **PPSB › Setting Awal › Gelombang**: pilih tahun ajaran, tambah gelombang dengan **Kode Gelombang**, **Nama Gelombang**, periode **Mulai**–**Sampai**, dan **Masa Berlaku (hari)**.
2. **PPSB › Setting Awal › Potongan Gelombang**: isi besaran potongan per gelombang × jenjang, lalu **Simpan Potongan**.

Di luar periodenya gelombang tidak ditawarkan saat registrasi; memperpanjang tanggal selesai menghidupkannya lagi. **Masa Berlaku** adalah tenggat tiap calon memenuhi syarat bayar minimal agar potongannya tidak hangus, dihitung sejak uang pangkal ditagihkan. Potongan hanya berlaku untuk uang pangkal, tidak untuk perlengkapan. Mengganti **Kode Gelombang** ikut mengalihkan potongan, data calon santri, dan jadwal ujian gelombang itu ke kode baru. Gelombang yang masih dipakai calon santri atau jadwal ujian tidak bisa dihapus — ubah statusnya menjadi Arsip. Butuh hak Gelombang & Potongan Uang Pangkal.

## Bagaimana mengatur jadwal ujian seleksi, mencetak kartu peserta, dan mencatat kehadiran?
kata kunci: jadwal ujian, kartu peserta, kartu ujian, daftar hadir ujian, absen ujian, scan qr, seleksi masuk

1. **PPSB › Setting Awal › Jadwal Ujian & Kartu Peserta**: tambah jadwal per tahun ajaran (**Tambah jadwal**) dan atur isi kartu peserta (termasuk daftar PERHATIAN).
2. Kartu peserta bisa dicetak atau disimpan sebagai PDF (**Cetak / Simpan PDF**).
3. Saat ujian, panitia memindai QR di kartu peserta dengan kamera HP (masuk ERP). Kehadirannya muncul di **PPSB › Transaksi › Daftar Hadir Ujian**.

Tanggal ujian peserta dicari dari yang paling khusus: tanggal khusus peserta (diisi di detail santri), lalu jadwal umum. Butuh hak Jadwal Ujian Seleksi & Kartu Peserta, dan Absensi Ujian Seleksi untuk memindai.

## Bagaimana mengatur template wawancara dan observasi calon santri?
kata kunci: template wawancara, form interview, form observasi, pertanyaan wawancara, wawancara orang tua, wawancara calon, ubah pertanyaan, duplikat template

1. Buka **PPSB › Setting Awal › Template Wawancara**. Empat template dari sistem pendaftaran lama sudah tersalin: Interview Orang Tua SDTQ, Interview Orang Tua SMP/SMA, Interview Calon Siswa SMP/SMA, dan Observasi Calon Siswa SDTQ.
2. **+ Template Baru** untuk membuat sendiri: isi nama, jenis (Wawancara Orang Tua / Wawancara Calon Santri / Observasi), jenjang yang memakai (kosong = semua jenjang), judul cetakan, label penanda tangan, dan petunjuk pengisian (satu butir per baris).
3. Susun **Bagian** lalu **Pertanyaan**. Tiap pertanyaan punya tipe **Isian bebas**, **Skala**, atau **Pilihan** (minimal dua pilihan), boleh diberi sub-aspek, tujuan/indikator untuk pewawancara, isian lanjutan ("Jika ya, sebutkan…"), dan tanda **Wajib dijawab**.
4. **Simpan template**. Hanya template **Aktif** yang bisa dipilih saat membuat sesi.

Template yang sudah dipakai sesi wawancara terkunci (supaya hasil lama tetap cocok dengan pertanyaannya) dan tak bisa dihapus. Untuk mengubahnya tekan **Duplikat** — salinannya dibuat nonaktif — ubah salinan itu, aktifkan, lalu buka template lama dan tekan **Nonaktifkan**. Tombol **Aktifkan / Nonaktifkan** di halaman template tetap bisa dipakai walau isinya terkunci; template nonaktif tak lagi ditawarkan untuk sesi baru, sesi lama tidak terpengaruh. Butuh hak Template Wawancara & Observasi (Ubah untuk aktif/nonaktif).

## Bagaimana mewajibkan wawancara sebelum Selesai Seleksi?
kata kunci: wawancara wajib, wajib wawancara, selesai seleksi ditolak, belum wawancara, saklar wawancara, syarat seleksi

Buka **PPSB › Setting Awal › Template Wawancara**. Di kotak **Wawancara** di atas daftar template, tekan **Jadikan wajib** (tekan **Jadikan tidak wajib** untuk mematikannya). Bawaannya tidak wajib. Selama wajib, tombol **Selesai Seleksi** di detail calon ditolak dengan pesan "Wawancara wajib sebelum Selesai Seleksi" bila calon belum punya minimal satu sesi wawancara berstatus **Selesai** — sesi yang belum selesai atau dibatalkan tidak dihitung. Calon yang memang tidak bisa diwawancara: matikan saklarnya sebentar. Setiap perubahan saklar tercatat di Log Aktivitas. Butuh hak Template Wawancara & Observasi (Ubah).

## Bagaimana melihat rekap hasil wawancara semua calon?
kata kunci: rekap wawancara, hasil wawancara semua calon, rekomendasi wawancara, daftar hasil interview, belum diwawancara, rapat penerimaan

Buka **PPSB › Proses Seleksi › Wawancara**, lalu tab **Rekap**. Satu baris per calon pada tahun ajaran terpilih, dengan kolom **Wawancara Orang Tua**, **Wawancara Calon Santri**, dan **Observasi** (sesi terakhir yang tidak dibatalkan: rekomendasinya atau "Belum selesai", beserta nama pewawancara) dan **Kesimpulan**: Direkomendasikan, Ada yang tidak direkomendasikan, atau Belum diwawancara. Saring per tahun ajaran, jenjang, gelombang, hasil, atau nama, lalu **Tampilkan**. Tekan hasil di sebuah kolom untuk membuka sesinya. Rekap tidak menampilkan jawaban; setiap pembukaan rekap tercatat di Log Aktivitas karena hasil wawancara rahasia. Butuh hak Wawancara & Observasi Calon (Lihat).

## Bagaimana menjalankan wawancara calon santri secara digital?
kata kunci: wawancara, interview, observasi, pewawancara, interviewer, qr wawancara, jadwal wawancara, hasil wawancara, rekomendasi, cetak hasil wawancara, wawancara pakai laptop, kode masuk wawancara

1. Buka **PPSB › Proses Seleksi › Wawancara** (atau **+ Jadwalkan wawancara** di bagian Wawancara & Observasi, di dalam kotak Proses Penerimaan pada detail calon).
2. Di **Sesi baru** pilih calon santri, template, pewawancara (dari daftar karyawan, atau **Bukan karyawan? Tulis namanya**), jadwal, dan tempat, lalu **Buat sesi**.
3. Saat pewawancara datang ke PPSB, buka sesinya dan tekan **Tampilkan QR**. Pastikan orangnya sesuai nama di layar, lalu minta ia memindai QR dengan kamera HP-nya sendiri. Bila ia memakai **laptop** (tanpa kamera untuk memindai), minta ia membuka alamat **/wawancara** di ERP (tertera di layar QR) lalu mengetik **kode 6 digit** yang tampil di bawah QR — kode berlaku 10 menit, sekali pakai; buka ulang layar QR untuk kode baru. Pewawancara **tidak perlu akun ERP**.
4. Pewawancara mengisi jawaban di HP-nya, bisa **Simpan draf** dan dilanjutkan, lalu memilih **Direkomendasikan / Tidak direkomendasikan**, menulis catatan, dan menekan **Selesai & kunci**.
5. Hasil tampil di halaman sesi dan di detail calon. **Cetak hasil** membuka lembar A4 siap cetak/PDF.

Link pewawancara terikat ke perangkat pertama yang membukanya (HP lewat QR, atau laptop lewat kode 6 digit) — perangkat lain ditolak, dan kode 6 digit tak lagi tampil. Bila pewawancara berganti perangkat, tekan **Ikat ulang HP** lalu ia memindai QR baru atau mengetik kode barunya (link lama langsung mati). Link mati setelah Selesai, saat sesi **Batalkan**, saat calon tidak lulus / gagal med check / mengundurkan diri, atau paling lama 14 hari sesudah jadwal — batas ini tidak bisa diperpanjang dengan menampilkan QR lagi (buat sesi baru bila perlu); untuk memperbaiki isian yang sudah selesai pakai **Buka ulang** (QR baru, dipindai di depan petugas). QR tidak boleh dikirim lewat WhatsApp — tidak ada tombol salin link. Hasil wawancara rahasia: tidak tampil di portal wali dan tidak dikirim ke ISE; setiap tampil QR, buka hasil, cetak, dan percobaan dari HP lain tercatat di Log Aktivitas. Lihat hasil butuh hak Wawancara & Observasi Calon (Lihat); membuat sesi (Buat); QR, ikat ulang, batal, buka ulang (Ubah).

## Bagaimana membuat rencana angsuran uang pangkal?
kata kunci: angsuran uang pangkal, cicilan, termin, kredit uang pangkal, jadwal bayar, cicil uang masuk, rencana angsuran

1. Buka **PPSB › Transaksi › Angsuran Uang Pangkal**, tekan **+ Buat Rencana**.
2. Ketik nomor pendaftaran, NIS, atau nama santri.
3. Isi **Disepakati Pada** dan susun termin uang pangkal serta perlengkapan (masing-masing tabel sendiri). Total termin harus sama dengan total tagihan.
4. Simpan.

Di portal wali, setiap termin tampil sebagai tagihan terpisah ("Uang Pangkal — Termin 1 dari 3") dan wajib dibayar **berurutan**: termin berikutnya terkunci sampai termin sebelumnya lunas, dan nominal bayarnya paling banyak sebesar sisa termin yang berjalan — termin boleh dicicil, tetapi tak bisa melompat ke termin berikutnya (berlaku untuk VA, transfer, dan Dompet Wali; setoran yang menunggu verifikasi atau VA yang belum dibayar mengurangi sisanya). Di pembukuan tetap satu tagihan; pembayaran dialokasikan ke termin terawal. Uang pangkal harus sudah ditagihkan (calon berstatus Diterima). Bila potongan gelombang masih berlaku, termin pertama sudah diisikan mengikuti syarat potongan; setoran yang telat mencapai ambang membuat potongan hangus. Rencana angsuran tidak menerbitkan jurnal — hanya pembayaran nyata yang berjurnal. Butuh hak Angsuran Uang Pangkal (Buat).

**Uang pangkal dulu, baru perlengkapan.** Sesuai kebijakan, setiap pembayaran diakui untuk uang pangkal lebih dulu. Selama uang pangkal santri masih bersisa, tagihan perlengkapan (termin mana pun) tidak bisa dibayar — di loket **PPSB › Transaksi › Pembayaran Tagihan PPSB** maupun di portal wali — dengan pesan "Biaya perlengkapan baru bisa dibayar setelah Uang Pangkal lunas". Pembayaran uang pangkal yang masih **menunggu verifikasi** (transfer wali) ikut dihitung menutup sisa. Di portal, wali boleh mencentang perlengkapan bersama uang pangkal di **Bayar sekaligus** asalkan seluruh sisa uang pangkal ikut terlunasi dalam keranjang yang sama.

## Bagaimana mengubah jadwal angsuran yang sudah disepakati (renegosiasi)?
kata kunci: renegosiasi, ubah termin, jadwal ulang angsuran, wali minta diperingan, versi baru termin, geser cicilan

Buka detail rencana angsuran santri dari **PPSB › Transaksi › Angsuran Uang Pangkal**. Pada komponen yang ingin diubah, susun termin baru, isi **Disepakati pada** dan **Alasan** (mis. wali minta diperingan), lalu **Simpan Versi Baru**. Totalnya tetap sama — renegosiasi hanya menata ulang jadwal, dan versi lama tetap tersimpan di riwayat kesepakatan. Butuh hak Angsuran Uang Pangkal (Ubah).

## Bagaimana memantau termin angsuran yang jatuh tempo dan potongan yang hangus?
kata kunci: termin jatuh tempo, ingatkan wali, sudah diingatkan, evaluasi potongan, potongan hangus, tagih angsuran

Di **PPSB › Transaksi › Angsuran Uang Pangkal**, bagian **Termin jatuh tempo — perlu ditagih** berisi termin yang mendekati atau lewat jatuh tempo. Setelah menghubungi wali, tekan **Sudah diingatkan**. Tombol **Evaluasi Potongan** memeriksa semua tagihan berpotongan: bila syarat bayar minimal gelombangnya belum terpenuhi sampai tenggat, potongan hangus dan tagihan naik ke nominal normal. Bila wali sudah menyetor tepat waktu tetapi setorannya masih **menunggu verifikasi** (atau VA-nya belum lunas), penilaiannya ditunda: begitu setoran diverifikasi, potongan aman (tanggal setoran yang dipakai); bila ditolak, potongan hangus pada penilaian berikutnya. Rekap dan detail bisa dicetak. Butuh hak Angsuran Uang Pangkal (Ubah).

## Apa urutan mengisi pengaturan biaya sebelum menagih?
kata kunci: setting biaya, urutan setting, persiapan tagihan, awal tahun ajaran, jenjang tipe jenis tarif, setup biaya

Isi berurutan di **SETTING AWAL › Setting Biaya**:

1. **Jenjang Pendidikan** — jenjang dan jumlah tingkatnya.
2. **Tipe Biaya** — perilaku tiap biaya (registrasi, uang pangkal, perlengkapan, daftar ulang, SPP, lain-lain).
3. **Jenis Biaya** — identitas akuntansi tiap biaya: akun, unit bisnis, dan jenjangnya. Tanpa nominal.
4. **Tarif** — besaran per tahun ajaran × jenjang × jalur.

Sebelumnya pastikan **Tahun Ajaran** dan **Jalur Pendaftaran** (grup PPSB) sudah ada. Tiap tahun ajaran baru, cukup isi ulang sel Tarif-nya.

## Bagaimana mengatur jenjang pendidikan?
kata kunci: jenjang, jenjang pendidikan, sdtq, smp, sma, jumlah tingkat, jenjang lanjutan, kepala sekolah, tingkat dimulai, berasrama, tanpa asrama, menu asrama portal

Buka **SETTING AWAL › Setting Biaya › Jenjang Pendidikan**. Isi **Kode Jenjang**, **Nama Jenjang**, **Jumlah Tingkat**, **Tingkat Dimulai Dari**, **Jenjang Lanjutan** (tujuan bila santri naik jenjang), dan **Kepala sekolah** (yang memutus pengunduran diri). Jumlah tingkat wajib diisi: tanpa itu, tarif daftar ulang per tingkat tidak bisa diisi dan muncul pesan "Jumlah tingkat jenjang ... belum diisi".

Centang **Berasrama** untuk jenjang yang santrinya tinggal di asrama; lepas centangnya untuk jenjang seperti SDTQ (di daftar jenjang tampil label **tanpa asrama**). Wali yang anaknya hanya di jenjang tanpa asrama tidak melihat menu Kehadiran asrama, Penilaian Asrama, Perizinan Insidental, Perizinan Rutin, Kegiatan, dan Laundry di portal, dan tab **Asrama** di menu Absensi hilang. Bila wali juga punya anak di jenjang berasrama (misalnya kakaknya di SMP), menu itu tetap tampil, tetapi pilihan anak di dalamnya hanya anak yang berasrama. Menu Laundry juga mengikuti centang jenjang di Pengaturan Laundry. Butuh hak Jenjang Pendidikan.

## Apa itu Tipe Biaya dan perilakunya?
kata kunci: tipe biaya, perilaku biaya, jenis tagihan, registrasi, uang pangkal, daftar ulang, spp, lain-lain, tipe baru

Tipe biaya menentukan **alur** sebuah biaya. Tipe buatan sendiri wajib memilih salah satu perilaku bawaan:

- **Registrasi** — terbit otomatis saat calon mendaftar.
- **Uang Pangkal** — dengan potongan gelombang dan angsuran termin.
- **Perlengkapan** — terbit bersama uang pangkal, tanpa potongan gelombang, termin sendiri.
- **Daftar Ulang** — tagihan tahunan santri aktif, diterbitkan massal.
- **SPP** — terbit berkala per periode.
- **Lain-lain** — ditagihkan manual per santri.

Atur di **SETTING AWAL › Setting Biaya › Tipe Biaya**. Butuh hak Tipe Biaya.

## Bagaimana mengisi Jenis Biaya?
kata kunci: jenis biaya, akun biaya, akun piutang, akun pendapatan, unit bisnis biaya, cara menagih, ditagih tiap bulan, biaya baru

Buka **SETTING AWAL › Setting Biaya › Jenis Biaya**. Jenis biaya adalah identitas akuntansi: **Kode**, **Nama**, **Jenjang**, tipe, **Unit Bisnis**, **Pengakuan**, **Akun Pendapatan**, **Akun Piutang**, **Akun Pendapatan Diterima di Muka**, dan status. **Besarannya tidak diisi di sini**, melainkan di menu Tarif (atau Matriks Tarif Kegiatan untuk kegiatan berpeserta).

Untuk tipe lain-lain ada **Cara Menagih** (Langsung, atau Menurut kepesertaan) dan centang **Ditagih tiap bulan**. Akun piutang wajib untuk biaya yang diakui akrual; bila kosong, penerbitan berhenti dengan pesan "Jenis biaya ... belum punya akun piutang". Butuh hak Jenis Biaya.

## Bagaimana mengisi tarif biaya?
kata kunci: tarif, isi tarif, besaran biaya, nominal spp, tarif daftar ulang, tarif uang pangkal, tarif registrasi, harga biaya

1. Buka **SETTING AWAL › Setting Biaya › Tarif**, pilih **Tahun Ajaran** dan **Jenjang**.
2. Bagian **Biaya santri aktif** berisi SPP per bulan (satu angka untuk seluruh jalur) dan daftar ulang per tingkat tujuan (ditagih setelah naik tingkat).
3. Bagian **Biaya masuk** berisi registrasi, uang pangkal, dan perlengkapan per jalur pendaftaran. Untuk jalur santri pindahan, uang pangkal dan perlengkapan diisi **per kelas** di tabel tersendiri di bawahnya.
4. Isi angka, centang **Bebas**, atau biarkan kosong, lalu tekan **Simpan Tarif**.

Tiap jalur diisi sendiri-sendiri; jalur yang selnya kosong tidak mengikuti jalur lain. Akun dan unit bisnisnya diatur di Jenis Biaya. Butuh hak Tarif (Ubah).

## Bagaimana mengisi tarif santri pindahan per kelas?
kata kunci: tarif pindahan, uang pangkal pindahan, perlengkapan pindahan, tarif per kelas, pindahan kelas berapa, biaya pindahan

Uang pangkal dan perlengkapan jalur pindahan dibedakan menurut kelas yang dimasuki.

1. Buka **SETTING AWAL › Setting Biaya › Tarif**, pilih **Tahun Ajaran** dan **Jenjang**.
2. Di bawah tabel **Biaya masuk** ada tabel **per kelas yang dimasuki** untuk tiap jalur pindahan.
3. Isi angka atau centang **Bebas** untuk setiap kelas, lalu tekan **Simpan Tarif**.

Kelas yang dikosongkan tidak mengikuti kelas lain: penagihannya berhenti sampai diisi. Biaya registrasi tetap satu angka per jenjang. Tabel ini muncul untuk jalur yang dicentang **Jalur santri pindahan** di **PPSB › Setting Awal › Jalur Pendaftaran**. Tagihan yang sudah terbit tidak berubah. Butuh hak Tarif (Ubah).

## Bagaimana calon pindahan mendaftar tanpa gelombang?
kata kunci: tanpa gelombang, pindahan tanpa gelombang, pindahan tahun berjalan, gelombang pindahan, arsip gelombang, daftar pindahan portal

- **Lewat SANAD Wali**: wali memilih **Tanpa gelombang (pindahan)** di isian Gelombang pendaftaran. Pilihan ini selalu untuk tahun ajaran yang sedang berjalan, dan hanya bisa dipakai dengan jalur pindahan yang ditampilkan di portal.
- **Lewat staf**: di **DATA SISWA/SANTRI › Calon Santri › + Daftarkan Calon**, pilih **Tanpa Gelombang**.

Keduanya tidak mendapat potongan gelombang. Bila tahun ajaran berjalan hanya menerima pindahan, gelombangnya boleh diubah statusnya menjadi **Arsip** di **PPSB › Setting Awal › Gelombang**; pendaftaran pindahan tetap bisa berjalan.

## Apa arti tiga keadaan sel tarif (angka, Bebas, kosong)?
kata kunci: tarif bebas, tarif kosong, tarif nol, sel kosong, belum diisi, tidak dipungut, gratis, arti bebas

Setiap sel tarif punya tiga keadaan yang berbeda artinya:

- **Angka** (termasuk **0**) — tarif berlaku. Nol adalah angka sah: tagihan tetap terbit sebesar nol. Pengecualian: tarif **registrasi** 0 diperlakukan seperti Bebas — tagihannya tidak terbit dan calon langsung maju ke Registrasi Terbayar.
- **Bebas** dicentang — sengaja tidak dipungut; tagihannya **tidak terbit**.
- **Kosong** — belum diisi; penagihan **berhenti** dan meminta sel itu dilengkapi.

Jangan mengosongkan sel untuk maksud "gratis" — pakai Bebas atau 0. Untuk keringanan satu santri, jangan mengubah sel tarif; pakai Kebijakan Khusus atau nominal SPP khusus.

## Bagaimana menerbitkan tagihan SPP bulanan?
kata kunci: terbitkan spp, tagihan spp, generate spp, spp bulan ini, buat tagihan spp, penerbitan spp, spp bulanan

1. Buka **KEPENDIDIKAN › Administrasi › Penagihan SPP**.
2. Pilih **Periode (YYYY-MM)**, tekan **Pratinjau**.
3. Periksa **Total Tagihan per Jenjang**: berapa santri siap terbit, tanpa tarif, dan sudah ada. Saring kolom Status untuk menemukan yang bermasalah.
4. Isi **Tanggal Terbit**, tekan **Terbitkan ... Tagihan**, dan konfirmasi.

Santri yang tagihan periodenya sudah ada dilewati, jadi aman diulang. Nominal mengikuti tarif jenjang, kecuali ada nominal SPP khusus atau Kebijakan Khusus yang berlaku. Saldo prabayar dan Dompet Wali (bila keluarga mengizinkan auto-debet) dapat langsung memotong tagihan saat terbit. Besaran SPP diisi di SETTING AWAL › Setting Biaya › Tarif. Butuh hak Penagihan SPP (Ubah).

## Kenapa sebagian santri berstatus "tanpa tarif" di pratinjau SPP?
kata kunci: tanpa tarif, spp tidak terbit, santri tertahan, tarif spp kosong, belum punya jenjang, spp bebas, gagal spp

Santri "tanpa tarif" tidak ikut terbit. Saring kolom Status untuk menemukan siapa saja, lalu perhatikan jenjang dan tingkatnya. Sebab yang umum:

- Sel SPP jenjang itu di menu **Tarif** belum diisi untuk tahun ajaran periodenya — isi selnya.
- Santri belum punya jenjang — lengkapi datanya.
- Tarif SPP jenjang/jalur itu bertanda **Bebas**.

Setelah diperbaiki, ulangi **Pratinjau** lalu terbitkan lagi; santri yang sudah terbit tidak tertagih dua kali.

## Muncul peringatan "Lintas tahun ajaran" saat menerbitkan SPP, apa artinya?
kata kunci: lintas tahun ajaran, spp bulan lalu, spp terlewat, alasan lintas, beda tahun ajaran, menyusul spp

Peringatan ini muncul bila periode yang dipilih termasuk tahun ajaran yang **berbeda** dari tahun ajaran yang sedang berjalan, misalnya menyusulkan SPP bulan yang terlewat. Penerbitan tetap boleh, tetapi **Alasan menerbitkan di luar T.A berjalan** wajib diisi dan tercatat di log aktivitas. Bila Anda tidak bermaksud menerbitkan bulan itu, periksa lagi pilihan periodenya. Tahun ajaran ditentukan oleh periode, bukan oleh angkatan santri.

## Bagaimana memberi nominal SPP khusus untuk seorang santri?
kata kunci: spp khusus, nominal khusus, beasiswa spp, keringanan spp, spp beda, spp tahfizh, spp gratis

1. Di **KEPENDIDIKAN › Administrasi › Penagihan SPP**, tekan **Nominal Khusus Santri**.
2. Pilih santri, isi **Nominal SPP** dan **Alasan** (mis. beasiswa 50%), lalu **Simpan**.

Nominal **0** = beasiswa penuh (tagihan tetap terbit senilai nol). **Kosongkan** nominal untuk kembali ke tarif jenjang. Berlaku untuk penerbitan berikutnya, bukan tagihan yang sudah terbit. Nominal ini juga bisa diisi saat menagih uang pangkal calon. Untuk keringanan dengan alasan, persetujuan, dan masa berlaku tertulis, lebih baik memakai **Kebijakan Khusus Santri**. Butuh hak Penagihan SPP (Ubah).

## Bagaimana mencatat setoran SPP di muka (prabayar)?
kata kunci: prabayar, bayar di muka, setoran spp, bayar spp beberapa bulan, deposit spp, spp dimuka, titip spp

1. Di **KEPENDIDIKAN › Administrasi › Penagihan SPP**, tekan **Setoran Prabayar**.
2. Pilih santri, isi **Nominal**, pilih **Sumber Dana** (Setoran tunai / transfer, atau Dompet Wali).
3. Untuk tunai/transfer, pilih **Kas/Rekening** penerima.
4. Tekan **Terima Setoran**.

Setoran melunasi **tunggakan tertua** lebih dulu; kelebihannya menjadi saldo prabayar yang otomatis dipakai saat tagihan SPP berikutnya terbit. Hanya untuk santri aktif. Pesan "Saldo Dompet Wali tidak cukup" atau "Keluarga ini belum punya Dompet Wali" muncul bila sumbernya Dompet Wali. Butuh hak Penagihan SPP (Buat).

## Bagaimana mengunduh daftar nominal SPP per periode?
kata kunci: unduh spp, download spp, excel spp, daftar nominal spp, rekap spp periode, export spp

Di **KEPENDIDIKAN › Administrasi › Penagihan SPP**, pilih periode lalu **Pratinjau**. Di bagian ringkasan ada tombol **Unduh: CSV / Excel / PDF**. Isinya nama santri dan nominal SPP periode itu persis seperti pratinjau (tarif jenjang, nominal khusus, dan Kebijakan Khusus sudah dihitung), dengan status Siap terbit, Sudah terbit, atau Tarif belum diisi. Santri yang tagihannya sudah terbit membawa nominal tagihan itu. Butuh hak Penagihan SPP (Lihat).

## Bagaimana menerbitkan tagihan daftar ulang tahunan?
kata kunci: daftar ulang, tagihan daftar ulang, her registrasi, daftar ulang tahunan, penagihan daftar ulang, biaya tahunan

1. Pastikan **Kenaikan Tingkat** sudah dijalankan dan berlaku, karena tarifnya mengikuti tingkat BARU.
2. Buka **KEPENDIDIKAN › Administrasi › Penagihan Daftar Ulang**.
3. Pilih T.A tagihan, jenjang, dan saringan angkatan bila perlu.
4. Periksa usulan nominal tiap baris; ubah angkanya atau lepas centang santri yang tidak ditagih.
5. Terbitkan dan konfirmasi.

Otomatis dilewati: santri tingkat 1 dan santri pada tahun masuknya (termasuk pindahan). Penerbitan berjalan dalam satu kali proses: bila satu baris gagal, seluruhnya dibatalkan. Menyaring hanya menyembunyikan — untuk mengeluarkan santri, lepas centangnya. Butuh hak Penagihan Daftar Ulang (Buat).

## Bagaimana memakai Batch Tagihan untuk menerbitkan tagihan terjadwal?
kata kunci: batch tagihan, tagihan terjadwal, rilis otomatis, jadwal terbit, otorisasi tagihan, draft tagihan, terbit nanti

Batch dipakai bila hasil tagihan perlu diperiksa dulu, atau rilisnya harus tetap jalan saat petugas libur.

1. Buka **KEPENDIDIKAN › Administrasi › Batch Tagihan**, susun batch baru.
2. Pilih **Modul** (SPP, daftar ulang, atau tagihan lain) dan isiannya, simpan sebagai draft. Belum ada tagihan yang terbit.
3. Buka batchnya, periksa baris per baris, lalu otorisasi. Isi **Waktu rilis otomatis** bila ingin terbit sendiri pada tanggal/jam tertentu; kosongkan bila rilis hanya lewat tombol.
4. Rilis sekarang dengan tombol rilis, atau tunggu jadwalnya.

Angka dikunci saat otorisasi. Baris bermasalah saat rilis dilewati dan dilaporkan. Batch yang belum dirilis bisa dibatalkan. Butuh hak Batch Tagihan, **ditambah** hak modulnya: Penagihan SPP (Ubah), Penagihan Daftar Ulang (Buat), atau Tagihan Lain-lain (Buat).

## Bagaimana mengajukan dan menyetujui Kebijakan Khusus (keringanan, potongan, beasiswa)?
kata kunci: kebijakan khusus, keringanan, potongan, beasiswa, diskon santri, surat permohonan, persetujuan yayasan, keringanan spp

1. Buka **KEPENDIDIKAN › Kontrol › Kebijakan Khusus Santri**.
2. Isi **Santri**, **Jenis** (Keringanan, Potongan, Beasiswa, Lainnya), **Biaya yang Terdampak**, **Cara** (Nominal khusus, Potong sejumlah rupiah, Potong sekian persen), **Besaran**, **Tahun Ajaran** (kosong = semua), masa berlaku, dan **Alasan**. Tekan **Ajukan**.
3. Pada barisnya, unggah dua surat lewat tautan **Permohonan wali** dan **Persetujuan yayasan**.
4. Tekan **Putuskan** lalu **Setujui** (atau **Tolak** dengan alasan). Tombol tertulis "Surat belum lengkap" selama surat belum terlampir.

Tagihan yang sudah terbit tidak berubah; yang berubah penerbitan berikutnya. Kebijakan berlaku bisa diakhiri dengan **Akhiri**. Pesan "Santri ini sudah punya kebijakan yang BERLAKU ..." berarti akhiri dulu yang lama. Butuh hak Kebijakan Khusus Santri (Buat untuk mengajukan, Ubah untuk memutus).

## Bagaimana mengoreksi nominal tagihan yang sudah terbit?
kata kunci: koreksi tagihan, ubah nominal tagihan, salah nominal spp, edit tagihan, ralat tagihan, bebaskan tagihan terbit

- **SPP**: buka **KEPENDIDIKAN › Kontrol › Daftar Outstanding SPP**, tekan **Edit tagihan** pada barisnya, isi **Nominal yang Benar**, jatuh tempo, dan **Alasan Koreksi**, lalu **Simpan Koreksi**. Selisihnya diterbitkan sebagai jurnal penyesuaian. Nominal 0 sah untuk membebaskan santri yang telanjur tertagih. Butuh hak Outstanding SPP (Ubah).
- **Tagihan lain-lain dan daftar ulang**: lewat **Daftar Outstanding Tagihan Lain**, butuh hak Outstanding Tagihan Lain (Ubah).
- **Tagihan lain di detail santri**: tombol **Koreksi Tagihan**, butuh hak Koreksi Nominal Tagihan (Ubah) — hak khusus kepala keuangan.

Koreksi ditolak selama masih ada pembayaran yang menunggu verifikasi, atau bila nominalnya sama dengan yang sekarang.

## Bagaimana menerbitkan tagihan lain-lain (seragam, kegiatan, denda)?
kata kunci: tagihan lain, tagihan lain-lain, seragam, denda, biaya kegiatan, tagihan manual, terbitkan tagihan lain

1. Buka **TAGIHAN LAIN-LAIN › Transaksi › Daftar & Terbitkan**, tekan **+ Terbitkan Tagihan**.
2. Pilih jenis biayanya dulu — daftar santri menyesuaikan.
3. Isi **Nominal per Santri**, **Tanggal**, **Jatuh Tempo** (agar masuk Reminder), dan **Keterangan** (tampil di tagihan dan kuitansi wali).
4. Untuk jenis yang ditagih tiap bulan, pilih bulannya; santri yang sudah ditagih bulan itu dilewati.
5. Centang santri (ada **Pilih semua yang tampil**), lalu **Terbitkan**.

Butuh hak Tagihan Lain-lain (Buat).

## Bagaimana menagih kegiatan yang hanya untuk peserta (ekskul, umroh)?
kata kunci: peserta kegiatan, ekskul, umroh, kegiatan berpeserta, kepesertaan, matriks tarif kegiatan, daftar peserta

1. Pastikan jenis biayanya bertipe lain-lain dengan **Cara Menagih: Menurut kepesertaan**.
2. Isi besaran per jenjang di **TAGIHAN LAIN-LAIN › Setting Tagihan Lain Lain › Matriks Tarif Kegiatan**, lalu **Simpan Tarif**. Sel kosong berarti jenjang itu **tidak ikut** (berbeda dari menu Tarif); 0 tetap menerbitkan tagihan Rp 0.
3. Di **Peserta Kegiatan**, pilih kegiatannya, **Tambah peserta** (nominal khusus opsional).
4. Tekan **Terbitkan** untuk menagih seluruh peserta berstatus Ikut.

Santri hanya bisa didaftarkan pada jenjang yang selnya terisi. Butuh hak Matriks Tarif Kegiatan (Ubah) dan Tagihan Lain-lain (Ubah untuk peserta, Buat untuk menerbitkan).

## Kenapa tagihan lain-lain tidak bisa dibayar sebagian?
kata kunci: tidak bisa cicil, harus lunas, bayar sebagian ditolak, lunasi sekaligus, cicil tagihan lain

Tagihan lain-lain harus dilunasi sekaligus. Bila nominal yang dicatat kurang dari sisanya, muncul pesan "Tagihan lain-lain harus dilunasi sekaligus, tidak bisa dicicil. Yang harus dibayar ..., bukan ...". Catat ulang dengan nominal sebesar sisa tagihan. SPP, uang pangkal, dan perlengkapan tetap boleh dibayar sebagian.

## Bagaimana membatalkan tagihan lain-lain yang salah terbit?
kata kunci: batalkan tagihan, hapus tagihan lain, salah terbit, tagihan dobel, cancel tagihan

Di **TAGIHAN LAIN-LAIN › Transaksi › Daftar & Terbitkan**, tekan **Batalkan** pada baris tagihannya dan konfirmasi. Butuh hak Tagihan Lain-lain (Hapus). Tagihan yang sudah punya pembayaran, atau sudah diakrualkan ke buku besar, ditolak saat dibatalkan — pakai koreksi nominal di Daftar Outstanding Tagihan Lain; kelebihan bayarnya dipindahkan ke Dompet Wali sebagai titipan.

## Bagaimana mencatat pembayaran santri yang datang langsung (tunai atau transfer)?
kata kunci: catat pembayaran, bayar spp, terima pembayaran, setor tunai, input pembayaran, bayar tagihan, kuitansi, transfer manual

1. Untuk SPP, daftar ulang, dan tagihan lain: **KEPENDIDIKAN › Transaksi › Pembayaran SPP & Tagihan Lain**. Untuk registrasi, uang pangkal, dan perlengkapan: **PPSB › Transaksi › Pembayaran Tagihan PPSB**.
2. Tekan **+ Catat Pembayaran**.
3. Ketik nomor pendaftaran, NIS, atau nama santri, lalu pilih **Tagihan**.
4. Isi **Tanggal**, **Nominal**, **Kas/Rekening Penerima**, **Metode** (Tunai / Transfer ...), unggah **Bukti Transfer** (JPG, PNG, WebP, PDF), dan catatan.
5. Tekan **Catat Pembayaran**.

Pembayaran berstatus menunggu verifikasi dan **belum berjurnal** sampai tim keuangan memverifikasinya. Nominal tidak boleh melebihi sisa tagihan yang belum tercatat. Butuh hak Pembayaran SPP & Tagihan Lain (Buat) atau Pembayaran Tagihan PPSB (Buat).

## Bagaimana memverifikasi pembayaran dan bukti transfer dari wali?
kata kunci: verifikasi pembayaran, cek bukti transfer, konfirmasi bayar, menunggu verifikasi, verifikasi kelompok, bukti tf wali, approve pembayaran

1. Buka **KEPENDIDIKAN › Transaksi › Pembayaran SPP & Tagihan Lain** atau **PPSB › Transaksi › Pembayaran Tagihan PPSB**. Angka merah menunjukkan jumlah yang menunggu.
2. Buka bukti transfer pada barisnya, cocokkan dengan mutasi rekening.
3. Tekan **Verifikasi** dan konfirmasi. Jurnal terbit saat itu. Untuk calon santri, setoran **perlengkapan** baru bisa diverifikasi setelah **uang pangkal** anak itu lunas — verifikasi setoran uang pangkalnya lebih dulu; bila setoran uang pangkal ditolak, tolak juga setoran perlengkapannya.
4. Bila wali membayar beberapa tagihan dengan satu transfer, barisnya bertanda **Kelompok ... tagihan**: cocokkan **total**nya dengan mutasi bank, lalu tekan **Verifikasi kelompok** di baris kepalanya.

Hanya **Anggota Tim Keuangan** (atau admin) yang boleh memverifikasi, ditambah hak Ubah pada modul pembayarannya. Pesan "Pembayaran ini bagian dari transfer berkelompok" berarti gunakan Verifikasi kelompok. Kuitansi bisa dicetak per pembayaran atau **🖨 Gabungan** untuk kelompok.

## Bagaimana menolak pembayaran yang buktinya tidak cocok?
kata kunci: tolak pembayaran, bukti palsu, transfer tidak masuk, salah transfer, tolak kelompok, reject pembayaran, alasan penolakan, catatan penolakan, siapa yang menolak

Pada baris pembayaran yang menunggu verifikasi, tekan **Tolak**, tulis alasannya, lalu tekan tombol tolak. Untuk transfer berkelompok, pakai **Tolak kelompok**. Pembayaran yang ditolak tidak berjurnal dan sisa tagihannya kembali seperti semula, sehingga wali bisa membayar ulang. Butuh hak Hapus pada modul pembayarannya. Bila tagihannya sudah dibatalkan atau dihapus, pembayarannya harus ditolak.

**Melihat alasan penolakan:** pilih **Ditolak** di saringan kolom **Status**. Di bawah tulisan Ditolak tampil alasannya, siapa yang menolak, dan kapan.

## Bagaimana membayar tagihan santri dari saldo Dompet Wali?
kata kunci: bayar dari dompet, potong dompet wali, saldo wali, bayar pakai saldo, dompet wali bayar tagihan

1. Di layar pembayaran (Kependidikan atau PPSB), tekan **Bayar dari Dompet Wali**.
2. Pilih santri dan **Tagihan**, isi **Tanggal** dan **Nominal**, lalu simpan.

Pembayaran ini **langsung berlaku** tanpa menunggu verifikasi, karena dananya sudah diperiksa saat top-up. Bila saldo kurang, bayar sebagian lebih dulu (kecuali tagihan lain-lain yang harus lunas sekaligus). Pesan "Keluarga ini belum punya Dompet Wali" berarti lakukan top-up dulu. Butuh hak Buat pada modul pembayarannya.

## Apakah pembayaran wali lewat Virtual Account perlu diverifikasi?
kata kunci: virtual account, va, midtrans, bayar online, pembayaran otomatis, va lunas, va belum masuk

Tidak. Pembayaran lewat Virtual Account (DOKU maupun VA BSI) dicatat **langsung terverifikasi** beserta jurnalnya begitu bank melaporkan lunas. Biaya VA ditanggung wali; tagihan berkurang sebesar nominal tagihannya. Bila staf mencatat pembayaran manual untuk tagihan yang masih punya VA belum dibayar, layar memperingatkan bahwa VA itu dapat dibatalkan bila nominalnya tak lagi muat di sisa tagihan. Yang perlu diverifikasi manual hanya transfer dengan unggahan bukti.

## Muncul pesan "Tagihan berjenis ... bukan urusan modul ...", apa artinya?
kata kunci: bukan urusan modul, salah modul pembayaran, tagihan tidak muncul, pakai modul ppsb, pakai modul kependidikan

Setiap layar pembayaran hanya melayani perilakunya sendiri:

- **Pembayaran Tagihan PPSB**: registrasi, uang pangkal, perlengkapan.
- **Pembayaran SPP & Tagihan Lain**: SPP, daftar ulang, tagihan lain-lain.

Pindah ke layar yang disebut di pesan, lalu catat pembayarannya di sana.

## Bagaimana melihat riwayat tagihan dan pembayaran seorang santri?
kata kunci: rekap pembayaran, riwayat bayar, kartu pembayaran, cetak rekap, histori tagihan, lihat tagihan santri

Buka **KEPENDIDIKAN › Transaksi › Rekap Pembayaran Santri**, cari santrinya, lalu buka detailnya untuk melihat seluruh tagihan dan riwayat pembayaran (registrasi, uang pangkal, SPP, tagihan lain). Rekap bisa dicetak. Menu dengan nama yang sama di **PPSB › Transaksi** hanya memuat santri yang masih punya kewajiban uang pangkal atau perlengkapan. Dari detail santri juga bisa lewat tombol **🧾 Rekap Pembayaran**. **Sisa** diambil dari tagihan itu sendiri, jadi bila ada potongan gelombang atau koreksi nominal, di bawah Sisa tertulis "sesudah potongan/koreksi Rp …" — karena itu Total Tagihan − Sudah Dibayar bisa lebih besar dari Sisa. Tagihan yang dibatalkan atau dihapus tidak dihitung. Butuh hak Rekap Pembayaran Santri (Lihat).

## Bagaimana melihat daftar tunggakan SPP?
kata kunci: outstanding spp, tunggakan spp, belum bayar spp, daftar nunggak, piutang spp, spp belum lunas

Buka **KEPENDIDIKAN › Kontrol › Daftar Outstanding SPP**. Isinya tagihan SPP yang sudah terbit tetapi belum lunas; baris hilang sendiri begitu lunas. Saring menurut **Tahun Ajaran**, **Periode**, **Jenjang**, atau cari NIS/nama, lalu tekan **Saring**. Tagihan yang langsung terpotong saldo prabayar atau Dompet Wali saat terbit tidak muncul di sini. Butuh hak Outstanding SPP (Lihat).

## Bagaimana melihat tunggakan tagihan lain-lain dan daftar ulang?
kata kunci: outstanding lain, tunggakan daftar ulang, tunggakan laundry, tagihan lain belum lunas, piutang lain

Buka **KEPENDIDIKAN › Kontrol › Daftar Outstanding Tagihan Lain**. Isinya tagihan lain-lain dan daftar ulang yang sudah terbit tetapi belum lunas, dengan yang lewat jatuh tempo di depan. Baris hilang sendiri begitu lunas. SPP punya layarnya sendiri di Daftar Outstanding SPP. Butuh hak Outstanding Tagihan Lain (Lihat).

## Bagaimana mencatat penagihan tunggakan ke wali dan janji bayarnya?
kata kunci: penagihan tunggakan, tagih wali, janji bayar, catatan penagihan, follow up tunggakan, telepon wali, nunggak lewat jatuh tempo

1. Buka **KEPENDIDIKAN › Kontrol › Penagihan Tunggakan**. Isinya santri dengan tagihan lewat jatuh tempo, semua jenis dan jenjang. Saring menurut jenjang, kelas, lama menunggak, atau status penagihan.
2. Buka santrinya, centang tagihan yang ditagihkan.
3. Isi **Tanggal ditagih**, **Cara menagih** (Telepon, WhatsApp, Tatap muka, Surat, Lainnya), **Tanggapan wali**, **Janji bayar** (tanggal dan nominal, bila ada), dan **Langkah berikutnya**.
4. Tekan **Simpan catatan penagihan**.

Catatan tidak bisa diubah atau dihapus; bila keliru, tulis catatan baru. Janji bayar yang lewat muncul di Tugas Saya. Butuh hak Penagihan Tunggakan (Lihat, dan Buat untuk mencatat).

## Bagaimana mengatur reminder tagihan dan tanggal jatuh tempo SPP?
kata kunci: reminder, pengingat tagihan, jatuh tempo, jatuh tempo spp, notifikasi tagihan, h-7, pengingat wali

Buka **SETTING AWAL › Setting Biaya › Reminder Tagihan Jatuh Tempo**.

1. Centang **Aktifkan reminder otomatis**.
2. Isi **Titik Pengingat** (hari sebelum jatuh tempo, dipisah koma, mis. 7,3,1; 0 = tepat hari jatuh tempo) dan **Jam Kirim Harian**.
3. Isi **Tanggal Jatuh Tempo SPP Bawaan** (1–31). Dipakai saat SPP terbit tanpa jatuh tempo; saat disimpan, SPP belum lunas yang jatuh temponya kosong ikut terisi.
4. Pilih sumber tagihan yang dipantau dan penerimanya, lalu **Simpan**.

Bila sumber **Tagihan santri** aktif, wali ikut diingatkan lewat portal dan notifikasi HP, plus satu kali sesudah lewat jatuh tempo. Tombol kirim sekarang menjalankan pengiriman tanpa menunggu jadwal; titik yang sudah terkirim tidak dikirim ulang. Butuh hak Reminder Tagihan Jatuh Tempo (Ubah).

## Bagaimana melihat penerimaan uang santri per periode?
kata kunci: laporan penerimaan, uang masuk, penerimaan per bulan, setoran terverifikasi, rekap penerimaan, pemasukan santri

Buka **KEPENDIDIKAN › Kontrol › Laporan Penerimaan per Periode**. Isinya setoran yang **sudah diverifikasi**, dikelompokkan per jenis biaya dan per bulan — uang yang masuk, bukan tagihan yang terbit. Tanpa saringan, laporan membandingkan jumlahnya dengan jurnal setoran di buku besar (tanpa biaya VA dan selisih potongan DOKU, dan tanpa jurnal akrual/pembatalan tagihan) dan menyebut "Cocok" atau besar selisihnya. Saat disaring per jenjang/perilaku, perbandingan itu dimatikan. Bisa diunduh CSV/Excel/PDF. Butuh hak Rekap Pembayaran Santri (Lihat).

## Bagaimana memeriksa santri sudah bebas tanggungan?
kata kunci: bebas tanggungan, clearance, cek tunggakan, santri lulus, sisa saldo santri, surat bebas tanggungan

Buka **KEPENDIDIKAN › Kontrol › Bebas Tanggungan**. Pemeriksaannya dua arah: tagihan santri yang masih bersisa, dan titipan pesantren yang masih ada (saldo Dompet Santri dan Tabungan). Centang tampilkan yang sudah bersih bila ingin melihat semua. Dompet Wali sengaja tidak ikut dihitung karena milik keluarga. Butuh hak Rekap Pembayaran Santri (Lihat).

## Bagaimana mencatat top-up Dompet Wali dan memverifikasinya?
kata kunci: top up dompet, isi saldo wali, setor dompet wali, topup, verifikasi top up, saldo wali bertambah

1. Buka **KEPENDIDIKAN › Transaksi › Dompet & Tabungan**, cari walinya lalu tekan **Lihat**.
2. Di kotak top-up, isi nominal dan **Kas/Rekening** penerima, tekan **Catat Top-up**.
3. Top-up masuk **Buku Mutasi Dompet** berstatus menunggu verifikasi. Setelah dana dipastikan masuk, tim keuangan menekan **Verifikasi** (atau **Tolak**).

Top-up dari portal (transfer dengan bukti) juga muncul di sini untuk diverifikasi; top-up lewat VA langsung berlaku. Mencatat butuh hak Dompet & Tabungan Santri (Buat); verifikasi butuh hak (Ubah) dan Anggota Tim Keuangan; menolak butuh (Hapus).

## Bagaimana melihat mutasi dompet satu keluarga saja?
kata kunci: buku mutasi dompet, mutasi dompet, riwayat dompet, mutasi banyak sekali, mutasi keluarga lain, mutasi semua keluarga, pemilik dompet, filter status mutasi, top up ditolak, alasan penolakan top up

Buka **KEPENDIDIKAN › Transaksi › Dompet & Tabungan**, pilih walinya, lalu tekan **Lihat**. **Buku Mutasi Dompet** hanya menampilkan mutasi Dompet Wali itu beserta dompet dan tabungan anak-anaknya. Kolom **Pemilik** menyebut nama wali atau santrinya.

Saring lewat kolom **Status**: Menunggu verifikasi, Terverifikasi, atau Ditolak. Baris yang ditolak menampilkan alasannya, siapa yang menolak, dan kapan.

Bila belum ada wali yang dipilih (atau setelah menekan **Lihat semua keluarga**), tabel menampilkan mutasi seluruh keluarga. Keduanya memuat paling banyak 100 baris terbaru, dan top-up yang menunggu verifikasi selalu di urutan teratas. Butuh hak Dompet & Tabungan Santri (Lihat).

## Bagaimana menyetor tunai langsung ke Dompet Santri?
kata kunci: setor tunai santri, isi uang saku, dompet santri, titip uang saku, top up santri

Di **KEPENDIDIKAN › Transaksi › Dompet & Tabungan**, tekan **Setor Tunai Santri**. Pilih santri, nominal, kas/rekening, dan keterangan, lalu **Simpan & Kirim ke Keuangan**. Saldo baru bertambah setelah diverifikasi keuangan. Jalur ini bisa dimatikan di **Dompet & Tabungan › Pengaturan**; bila mati, muncul pesan agar mengisi lewat Dompet Wali lalu dipindahkan. Dompet hanya untuk santri aktif. Butuh hak Dompet & Tabungan Santri (Buat).

## Di mana mengatur setor tunai ke Dompet Santri dan batas belanja kartu harian?
kata kunci: pengaturan dompet, matikan auto debet, nyalakan auto debet, saklar potong otomatis, setor tunai langsung, izinkan setor tunai, batas belanja kartu, batas jajan harian, batas bawaan, hak pengaturan dompet

Buka **KEPENDIDIKAN › Transaksi › Dompet & Tabungan**, tekan tombol **Pengaturan** di kanan atas:
- **Izinkan setor tunai langsung ke Dompet Santri**: bila dimatikan, Setor Tunai Santri ditolak dan uang santri diisi lewat Dompet Wali lalu dipindahkan.
- **Batas belanja kartu harian (bawaan)**: untuk santri yang batasnya belum diatur wali. Belanja sampai batas ini cukup tempel kartu; di atasnya santri mengetik PIN belanja yang dipasang walinya.
- **Aktifkan auto-debet (potong otomatis) Dompet Wali**: bawaannya **mati**. Selama mati tidak ada saldo yang terpotong otomatis, tombol **Jalankan Auto-Debet** hilang, dan pilihannya tidak tampil di portal wali maupun di data wali. Bila dinyalakan, izin yang pernah diberikan keluarga berlaku lagi.

Tekan **Simpan**; perubahannya tercatat di jejak audit. Pemegang hak Dompet & Tabungan Santri bisa melihat nilainya, tetapi mengubahnya butuh hak terpisah **Pengaturan Dompet Santri (Ubah)**. Dua isian pertama dulu ada di Pengaturan Perusahaan.
## Bagaimana memindahkan saldo antar dompet (wali, santri, tabungan)?
kata kunci: pindah saldo, transfer dompet, uang saku, kirim ke santri, ke tabungan, pindah dompet, distribusi saldo

Di **KEPENDIDIKAN › Transaksi › Dompet & Tabungan**, buka keluarganya, isi kotak pemindahan: **dari** (Dompet Wali atau Dompet Santri), **ke**, santri, dan nominal, lalu **Pindahkan**.

Arah yang sah: Wali → Santri, Wali → Tabungan, Santri → Tabungan, dan Santri → Wali. Tabungan → Wali hanya lewat pengajuan wali yang disetujui keuangan. Pemindahan tidak menggerakkan kas — hanya menggeser antar akun titipan. Butuh hak Dompet & Tabungan Santri (Ubah).

## Bagaimana menyerahkan uang titipan secara tunai (tarik titipan)?
kata kunci: tarik titipan, ambil saldo, cairkan dompet, tarik tunai dompet, uang dikembalikan, kembalikan saldo alumni

Di **KEPENDIDIKAN › Transaksi › Dompet & Tabungan**, pada kotak tarik titipan pilih pemilik (wali, santri, atau tabungan) dan dompetnya, kas/rekening sumber, nominal, nama penerima, dan keterangan, lalu **Tarik Titipan**. Jurnalnya terbit seketika dan uangnya dianggap sudah diserahkan. Ditolak bila saldo tidak cukup, bila Dompet Santri sedang **Terkunci**, atau bila sebagian saldo santri sedang dicadangkan untuk tarik tunai kegiatan. Butuh hak Dompet & Tabungan Santri (Ubah).

## Apa fungsi Kunci Tarik pada Dompet Santri?
kata kunci: kunci tarik, dompet terkunci, buka kunci dompet, kunci dompet santri, gembok dompet

Di tabel **Dompet & Tabungan Santri** pada keluarga yang dibuka, kolom **Kunci Tarik** menampilkan **🔓 Terbuka** atau **🔒 Terkunci**. Tekan tombolnya untuk mengganti. Saat terkunci, saldo Dompet Santri tidak bisa ditarik tunai (pesan "Dompet santri ini sedang dikunci dari penarikan") dan tidak bisa dipakai untuk penarikan tunai kegiatan. Pemindahan antar dompet tidak terhalang kunci ini. Butuh hak Dompet & Tabungan Santri (Ubah).

## Bagaimana menyetujui permintaan wali menarik tabungan ke Dompet Wali?
kata kunci: tarik tabungan, tabungan ke dompet wali, persetujuan tabungan, pencairan tabungan, setujui tabungan

Pengajuan wali dari portal muncul di **KEPENDIDIKAN › Transaksi › Dompet & Tabungan**. Tekan setujui untuk memindahkan saldo Tabungan ke Dompet Wali — jurnal reklasifikasinya terbit seketika — atau **Tolak** dengan alasan lalu **Kirim**. Butuh hak Dompet & Tabungan Santri (Ubah untuk menyetujui, Hapus untuk menolak).

## Apa itu auto-debet dan kapan dijalankan?
kata kunci: auto debet, autodebet, potong otomatis, bayar otomatis, dompet wali otomatis, lunasi otomatis, prioritas auto debet, urutan prioritas tagihan

Auto-debet hanya bekerja bila dinyalakan di **Dompet & Tabungan › Pengaturan** (bawaannya mati). Selama mati, tombolnya tidak tampil dan tidak ada dompet yang terpotong otomatis.

Yang mengaktifkan untuk keluarganya adalah **wali sendiri** di SANAD (halaman **Dompet**), dan ia wajib memilih urutan prioritas tagihannya, misalnya SPP lalu Laundry. Staf melihat urutan itu di **DATA SISWA/SANTRI › Wali / Keluarga**, saat data keluarganya dibuka untuk diubah, dan di sana hanya bisa **mematikannya** atas permintaan wali. Bila saldo belum cukup untuk tagihan prioritas pertama, tagihan berikutnya yang cukup tetap dilunasi.

Tombol **Jalankan Auto-Debet** di **KEPENDIDIKAN › Transaksi › Dompet & Tabungan** memotong saldo Dompet Wali untuk melunasi tagihan, **hanya** bagi keluarga yang mengaktifkannya, menurut **urutan prioritas jenis tagihan yang dipilih wali**; dalam jenis yang sama dimulai dari tunggakan tertua (tagihan tanpa jatuh tempo, mis. tunggakan pindahan, diurutkan menurut bulan periodenya). Yang dipotong hanya **tagihan rutin bulanan**: SPP dan jenis biaya yang ditandai berulang/bulanan (mis. laundry, ekskul berbayar) — itu pun hanya bila saldo cukup melunasinya. Uang pangkal, perlengkapan, daftar ulang, registrasi, dan tagihan lain-lain sekali jalan tidak pernah dipotong otomatis. Konfirmasi muncul sebelum dijalankan.

Selain lewat tombol ini, auto-debet berjalan sendiri, juga hanya untuk keluarga yang mengizinkannya:

- begitu wali **mengaktifkannya atau mengubah urutannya** di SANAD;
- saat SPP atau tagihan bulanan lain diterbitkan;
- saat saldo Dompet Wali bertambah (top-up diverifikasi atau VA lunas);
- **setiap hari pukul 06.00**, untuk tagihan yang terlewat.

Potongan dicatat dengan tanggal hari pemotongannya, bukan tanggal setoran. Keluarga menerima kabar di SANAD setiap ada potongan. Bila pemotongan satu keluarga gagal, keluarga lain tetap diproses; sebabnya disebut sesudah tombol ditekan, dan yang gagal dicoba lagi pada jadwal pagi. Tagihan yang sudah terpotong tidak muncul di Daftar Outstanding SPP. Butuh hak Dompet & Tabungan Santri (Ubah).

## Apa arti mutasi "Saldo awal" di Dompet Santri?
kata kunci: saldo awal dompet, saldo pindahan wafi pay, saldo wafi pay, saldo legacy, saldo lama santri, pindahan dompet, mutasi saldo awal

**Saldo awal** adalah saldo Wafi Pay yang dipindahkan ke Dompet Santri dan Dompet Wali di ERP, dengan keterangan "Saldo pindahan Wafi Pay". Mutasi ini tidak membuat jurnal. Jumlahnya masuk sendiri sebagai baris turunan di **KEUANGAN › Kontrol › Saldo Awal** dan diakui saat Saldo Awal difinalisasi. Sebelum difinalisasi, total dompet dan akun titipan di buku besar memang belum sama. Butuh hak Dompet & Tabungan Santri (Lihat).

## Bagaimana mencocokkan saldo dompet dengan buku besar?
kata kunci: saldo dompet, daftar saldo, cek saldo titipan, selisih dompet, rekonsiliasi dompet, total titipan

Buka **KEPENDIDIKAN › Kontrol › Daftar Saldo Dompet**. Layar ini menampilkan saldo titipan seluruh wali dan santri (Dompet Wali, Dompet Santri, Tabungan). Totalnya harus sama dengan saldo akun titipan di buku besar; bila berselisih, daftar ini menunjukkan selisihnya pada siapa. Centang **Hanya yang bersaldo** untuk meringkas. Bisa diunduh. Butuh hak Dompet & Tabungan Santri (Lihat).

## Bagaimana memasang, mengganti, atau memblokir kartu santri (RFID)?
kata kunci: kartu santri, rfid, pasang kartu, ganti kartu, kartu hilang, blokir kartu, buka blokir, kartu belanja

1. Buka **DATA SISWA/SANTRI › Kartu Santri (RFID)**, cari santri (saring **Belum berkartu** bila perlu).
2. Tekan **Pasang kartu** atau **Ganti kartu**, tempelkan kartu ke pembaca, lalu **Simpan**.
3. Kartu hilang: tekan **Blokir**. Bila ditemukan, buka blokir dari daftar kartu terblokir.
4. **Hapus pendaftaran** melepas kartu agar bisa dipasang ke santri lain; riwayat transaksinya tetap atas nama santri lama.

Kartu bisa juga ditangguhkan sementara lewat tombol **Tangguhkan**. Banyak kartu sekaligus lewat **Impor Data Awal → Kartu Santri (RFID)**. Batas harian dan PIN belanja diatur wali dari portal. Butuh hak Kartu Santri (Buat untuk pasang/ganti, Ubah untuk blokir/buka, Hapus untuk hapus pendaftaran).

## Bagaimana mengatur belanja kartu santri di kantin mitra?
kata kunci: belanja kantin, kantin mitra, batas kantin, gabung pisah, batas jajan, kantin basah, saklar wali kantin

Buka **DATA SISWA/SANTRI › Belanja Kartu di Kantin**.

1. **Batas belanja harian**: **Gabung** (satu batas untuk Wafi Mart dan semua kantin) atau **Pisah** (batas Wafi Mart dan batas kantin dihitung sendiri; semua kantin berbagi satu batas).
2. Saklar pilihan wali: bila nyala, wali bisa mematikan belanja kantin per anak dari portal; bila mati, semua santri boleh belanja di kantin dan pilihan wali tetap tersimpan.
3. Tekan **Simpan**.

Uangnya tetap dari Dompet Santri, dengan PIN belanja anak bila melewati batas harian. Batas belanja kartu harian bawaan diubah di **KEPENDIDIKAN › Transaksi › Dompet & Tabungan › Pengaturan**. Butuh hak Belanja Kartu di Kantin (Ubah).

## Bagaimana keuangan menjalankan sesi Penarikan Tunai Kegiatan (outbound, rihlah)?
kata kunci: tarik tunai kegiatan, uang saku kegiatan, outbound, rihlah, sesi tarik tunai, distribusi uang saku, ambil dana bank

1. Buka **KEUANGAN › Transaksi › Penarikan Tunai Kegiatan**, buka **+ Buat sesi baru**, pilih peserta (jenjang, tingkat), batas nominal, dan rekening, lalu **Buat sesi**.
2. Di halaman sesi, tekan **Buka untuk wali** agar wali bisa mengajukan dari portal. Peserta bisa ditambah lewat NIS atau dikeluarkan.
3. Setelah pengajuan disetujui kesantrian, catat dana sudah diambil dari bank (jurnal terbit).
4. Tekan **Buka layar distribusi**: santri menempelkan kartu, petugas menekan **Serahkan**. Tanpa kartu, pakai **Tanpa kartu** dengan alasan.
5. Hitung uang fisik sisa, lalu **Selesaikan sesi** — pengajuan yang belum diambil dilepas dan jurnal penutup dibukukan.

Rekap per sesi bisa dicetak. Butuh hak Sesi Penarikan Tunai Kegiatan (Buat untuk membuat, Ubah untuk langkah berikutnya, Hapus untuk membatalkan sesi atau penyerahan).

## Bagaimana menyetujui pengajuan wali untuk uang saku tunai kegiatan?
kata kunci: persetujuan tarik tunai, setujui uang saku, tolak pengajuan tarik, pengajuan wali kegiatan, uang saku outbound

Buka **KEPENDIDIKAN › Transaksi › Persetujuan Tarik Tunai Kegiatan**. Wali mengajukan dari Dompet Santri dengan kelipatan Rp 50.000, dan saldonya langsung dicadangkan. Tekan **Setujui** sesuai pengajuan, atau isi nominal yang **lebih kecil** (tetap kelipatan Rp 50.000). Untuk menolak, tekan **Tolak**, tulis alasan (dikirim ke wali), lalu **Tolak pengajuan**. Pengajuan yang belum diputus saat batas persetujuan lewat akan gugur dan cadangannya dilepas. Butuh hak Persetujuan Penarikan Tunai Kegiatan (Ubah).

## Bagaimana menerima cucian santri di laundry?
kata kunci: terima cucian, laundry masuk, setor laundry, timbang cucian, tap kartu laundry, cucian kotor, kantong laundry

1. Buka **LAUNDRY › Terima Cucian (tap kartu)**.
2. Santri menempelkan kartu. Bila kartu tertinggal, cari lewat nama atau NIS (tercatat sebagai pencarian manual).
3. Timbang dan isi beratnya. Jenis dan jumlah pakaian belum perlu dicatat — itu dikerjakan di meja Pemeriksaan.
4. Tekan **Simpan & terima**. Tekan **Cetak label** bila ingin mencetak label kantong.

Santri harus aktif dan jenis kelaminnya terisi (menentukan laundry ikhwan atau akhwat). Berat harus lebih dari 0 dan dalam batas wajar. Santri yang cuciannya tertahan karena tunggakan tetap boleh menyetor cucian kotor. Sesudah disimpan, tekan Cetak label untuk mencetak label kantong. Butuh hak Laundry Ikhwan atau Laundry Akhwat (Buat).

## Bagaimana memeriksa dan menimbang ulang cucian?
kata kunci: pemeriksaan cucian, timbang ulang, daftar pakaian, cek cucian, hitung pakaian, meja pemeriksaan, berat final

1. Buka **LAUNDRY › Pemeriksaan Cucian (timbang ulang)**.
2. Ketik nomor kantong atau cari nama santri, tekan **Buka**.
3. Isi **Berat timbang ulang (kg)** — selisih dari penerimaan ditampilkan — dan catat jenis serta jumlah tiap pakaian (tombol − / + atau ketik angkanya, 1–200).
4. Tekan **Simpan pemeriksaan**, lalu **Cetak label + daftar cucian** bila perlu untuk cek saat packing.

Berat pemeriksaan inilah yang menjadi berat final, dipakai kuota, dan dilihat wali di portal. Daftar pakaian wajib diisi. Hanya kantong berstatus Diterima yang diperiksa. Butuh hak Laundry Ikhwan atau Laundry Akhwat (Ubah).

## Bagaimana memajukan proses cucian di papan laundry?
kata kunci: papan laundry, proses cucian, cucian selesai, status laundry, diproses, ikhwan, akhwat, majukan status

Buka **LAUNDRY › Papan Laundry**, lalu pilih **Ikhwan** atau **Akhwat** di atas papan (pilihan hanya muncul bila Anda berhak atas keduanya). Kolomnya: Diterima → (meja Pemeriksaan) → Diperiksa → Diproses → Selesai → Siap Diambil. Centang kantong di sebuah kolom, lalu tekan tombol **... kantong → Diproses** (atau **→ Selesai**). Selesai → Siap Diambil hanya bisa dilakukan tim penyerahan; hanya kantong Siap Diambil yang bisa diserahkan lewat Serahkan Cucian. Membuka papan butuh hak Laundry Ikhwan/Akhwat (Lihat); memajukan butuh (Ubah). Petugas hanya melihat cucian bagiannya.

## Bagaimana menyerahkan cucian bersih ke santri?
kata kunci: serahkan cucian, ambil laundry, cucian bersih, cocokkan kantong, pakaian kurang, tap kartu serahkan

1. Buka **LAUNDRY › Serahkan Cucian (tap kartu)**. Santri menempelkan kartu (atau cari manual).
2. Muncul kantong santri yang berstatus **Siap Diambil**. Bila ingin mencocokkan, ketik nomor di label lalu Enter atau tekan **Cocok** — tidak wajib.
3. Periksa jumlah pakaian. Bila ada yang kurang, isi catatan (dicari dulu / diganti / sudah dikonfirmasi santri).
4. Tekan **Serahkan**.

Peringatan "... BUKAN kantong santri ini — jangan diserahkan" muncul bila nomor yang diketik milik santri lain. Kantong yang masih Selesai belum bisa diserahkan — majukan dulu ke Siap Diambil dari Papan Laundry. Butuh hak Laundry Ikhwan atau Laundry Akhwat (Ubah) dan Laundry · Tahap Penyerahan (Lihat).

## Kenapa cucian santri "TERTAHAN" dan bagaimana memberi izin mendesak?
kata kunci: cucian tertahan, laundry ditahan, tunggakan laundry, izin mendesak, tidak bisa ambil cucian, tahan cucian

Bila tagihan kelebihan laundry santri sudah lewat jatuh tempo dan belum lunas sebanyak jumlah periode yang diatur, layar Serahkan menampilkan "Cucian TERTAHAN" dan tombolnya terkunci. Santri tetap boleh menyetor cucian kotor. Untuk keadaan mendesak, pemegang hak Laundry — Izin mengambil cucian tertahan (Ubah) mengisi **Alasan izin mendesak** lalu menekan **Izinkan & serahkan (mendesak)**. Alasannya tercatat di Jejak Audit. Cara terbaik tetap melunasi tunggakannya. Jumlah periode penahanan diatur di Pengaturan Laundry (0 = penahanan mati).

## Bagaimana mengubah data kantong laundry yang salah input atau membatalkannya?
kata kunci: ubah laundry, salah berat, koreksi berat laundry, batalkan kantong, salah input laundry, edit kantong

Buka kantongnya (dari papan atau **LAUNDRY › Riwayat Laundry**). Tekan **Ubah data (salah input berat / pakaian / catatan)**, perbaiki, tulis alasan, lalu **Simpan perubahan**. Bila kelebihan bulan itu sudah ditagih, berat terkunci (pakaian dan catatan masih bisa diubah); koreksi nilainya lewat Koreksi Nominal Tagihan. Kantong yang belum dicuci (Diterima atau Diperiksa) bisa dibatalkan dengan tombol **Batalkan** beserta alasannya. Mengubah butuh hak Laundry Ikhwan/Akhwat (Ubah); membatalkan butuh (Hapus). Label kantong bisa dicetak ulang lewat **Cetak label kantong**.

## Bagaimana menyusun dan menerbitkan tagihan kelebihan kuota laundry?
kata kunci: tagihan laundry, kelebihan kuota, kuota laundry, tagih kelebihan, laundry bulanan, kecualikan santri

1. Buka **LAUNDRY › Kuota & Tagihan**, pilih bulan, tekan **Tampilkan**.
2. Tanggal 1 tiap bulan draf tagihan bulan lalu disusun otomatis. Bila perlu, tekan **Susun ulang draf**.
3. Periksa daftarnya; **kecualikan** santri bila perlu (dengan alasan), atau **tarik pengecualian**.
4. Tekan **Terbitkan sekarang**, atau biarkan terbit otomatis pada tanggal yang diatur bila saklar terbit otomatis **NYALA**.

Selama bulan berjalan, tagihan belum bisa disusun. Santri yang masih punya kantong belum diperiksa ditunda tagihannya. Pesan "Tarif kelebihan per kg belum diatur" berarti isi dulu Pengaturan Laundry. Butuh hak Laundry — Kuota & Tagihan Kelebihan (Buat; Ubah untuk mengecualikan).

## Di mana melihat tagihan laundry yang lunas dan belum lunas?
kata kunci: status tagihan laundry, laundry lunas, sudah bayar laundry, tunggakan laundry, over laundry, laundry belum dibayar, tagihan laundry pindahan, outstanding laundry, laundry belum lunas

Buka **LAUNDRY › Kuota & Tagihan**, lalu tab **Lunas / Belum lunas**. Kolom **Status** bertanda hijau **Lunas** atau merah **Belum lunas** (bila baru dibayar sebagian, sisanya tertulis di bawahnya); yang belum lunas ada di atas, dan jumlah keduanya tertulis di atas tabel. Isinya semua tagihan laundry: yang bertanda **Pindahan** (catatan sebelum ERP dipakai, bulannya tertulis di keterangan) dan yang **Terbit di ERP** dari kelebihan kuota. Bisa disaring menurut nama/NIS, ikhwan/akhwat, jenjang, dan status (Semua, Belum lunas, atau Lunas). Di tab **Per bulan**, tagihan bulan itu yang sudah terbit memakai tanda yang sama; yang belum terbit tertulis **Draf**. Butuh hak Laundry — Kuota & Tagihan Kelebihan (Lihat).

Tunggakan pindahan tidak ikut menahan pengambilan cucian. Tagihan yang sama juga tampil di **KEPENDIDIKAN › Kontrol › Daftar Outstanding Tagihan Lain**; koreksi nominalnya dilakukan keuangan di sana.

## Bagaimana mengatur tarif kelebihan, kuota, dan penahanan laundry?
kata kunci: pengaturan laundry, kuota per bulan, tarif per kg, kuota ikhwan, kuota akhwat, penahanan laundry, terbit otomatis

Buka **LAUNDRY › Pengaturan Laundry (tarif & kuota)**:

1. **Tarif kelebihan per kg** dan **Jenis biaya penagihan (bawaan)**.
2. **Matriks kuota per bulan (kg)** per jenjang untuk ikhwan dan akhwat. Baris **Bawaan** berlaku untuk jenjang yang selnya dikosongkan.
3. **Penerbitan tagihan kelebihan**: tanggal terbit dan centang **Terbitkan otomatis pada tanggal itu**.
4. **Tahan bila menunggak (periode)**: 0 = tidak ada penahanan.

Kuota dihitung per bulan kalender dari tanggal cucian diterima; sisa kuota tidak terbawa. Jurnal tagihan yang terbit otomatis dicatat atas nama orang yang terakhir menyimpan pengaturan. Butuh hak Laundry — Jenis Pakaian & Pengaturan (Ubah).

## Bagaimana memberi santri kuota laundry tanpa batas atau kuota khusus?
kata kunci: kuota tanpa batas, unlimited laundry, kuota khusus santri, bebas kelebihan laundry, tidak ditagih laundry, kuota laundry santri tertentu, cabut kuota khusus

Buka **LAUNDRY › Pengaturan Laundry (tarif & kuota)**, gulir ke **Kuota khusus per santri**:

1. Ketik nama, kelas, atau NIS di kolom **Santri aktif**, lalu pilih santrinya.
2. Pilih **Tanpa batas**, atau **Kuota sendiri** lalu isi kg-nya.
3. Isi **Alasan** (wajib), misalnya anak pengurus atau beasiswa, lalu tekan **Simpan kuota khusus**. Menyimpan lagi untuk santri yang sama mengganti kuota khususnya.

Kuota khusus menggantikan matriks jenjang untuk santri itu. Santri **Tanpa batas** tidak pernah masuk draf tagihan kelebihan, tidak memicu kabar "over kuota" ke wali, tidak terhitung di Monitor sebagai melebihi kuota, dan di layar petugas serta portal wali tertulis **tanpa batas**; berat cuciannya tetap tercatat. Tekan **Cabut** di daftarnya untuk mengembalikan santri ke kuota jenjangnya. Tagihan yang sudah terbit tidak berubah; draf bulan yang belum terbit ikut menyesuaikan saat disusun ulang. Setiap perubahan tercatat di jejak audit. Butuh hak Laundry — Jenis Pakaian & Pengaturan (Ubah).

## Bagaimana memantau pemakaian dan tunggakan laundry?
kata kunci: monitor laundry, dashboard laundry, pemakaian laundry, tunggakan laundry, grafik laundry, kelebihan kuota

- **LAUNDRY › Monitor Kelebihan Laundry**: pemakaian dibanding kuota, tagihan kelebihan yang sudah terbit, dan daftar tunggakan yang lewat jatuh tempo. Butuh hak Laundry — Monitor Kelebihan (Lihat).
- **LAUNDRY › Dashboard Laundry**: grafik dan angka 12 bulan (pemakaian, penyerahan per santri, lama proses, jenis pakaian terbanyak, nilai tagihan). Tanda ≈ berarti perkiraan karena tagihan bulan itu belum disusun. Butuh hak Laundry — Dashboard (Lihat).
- **LAUNDRY › Riwayat Laundry**: riwayat kantong; centang **hanya yang kurang** untuk penyerahan dengan pakaian kurang; saringan **Diubah** menampilkan kantong yang datanya pernah dikoreksi.

## Bagaimana menambah jenis pakaian laundry?
kata kunci: jenis pakaian, tambah pakaian, daftar pakaian, master pakaian, nonaktifkan pakaian

Buka **LAUNDRY › Jenis Pakaian**. Ketik nama di kotak **Jenis pakaian baru**, tekan **Tambah**. Nama dan status bisa diubah per baris lalu **Simpan**. Jenis yang nonaktif tidak muncul di pemeriksaan baru; riwayat lama tetap memakai nama saat dicatat. Butuh hak Laundry — Jenis Pakaian & Pengaturan (Buat/Ubah).

## Bagaimana memproses pengajuan izin insidental dari wali?
kata kunci: perizinan, izin pulang, izin sakit, setujui izin, tolak izin, izin keluar, persetujuan izin, izin santri

1. Buka **KEPENDIDIKAN › Absensi dan Perizinan › Perizinan Insidental**. Saring menurut status bila perlu.
2. Buka pengajuannya untuk melihat jenis izin, waktu keluar dan kembali, keperluan, penjemput, dan lampiran.
3. Tekan **Setujui**, atau **Tolak** dengan alasan.

Bila dua tingkat persetujuan aktif, tingkat 1 memutus lebih dulu lalu tingkat 2. Jenis izin bertanda persetujuan otomatis langsung disetujui. Pesan "Anda tidak berhak menyetujui pengajuan pada tingkat ini" berarti tingkat yang sedang menunggu bukan tingkat Anda. Butuh hak Perizinan — persetujuan tingkat 1 atau tingkat 2 (Ubah). Santri yang terlambat kembali ditandai di atas daftar.

## Bagaimana mencatat izin santri atas nama wali?
kata kunci: izin atas nama wali, catat izin, wali telepon, santri sakit mendadak, buat izin, input izin staf

1. Di **KEPENDIDIKAN › Absensi dan Perizinan › Perizinan Insidental**, tekan **+ Atas nama wali**.
2. Pilih santri, jenis izin, waktu keluar dan kembali, keperluan (wajib untuk jenis tertentu), dan penjemput (dijemput wali atau diwakilkan).
3. Tekan **Catat izin**.

Batas waktu pengajuan tidak berlaku bagi staf; persetujuan tetap mengikuti pengaturan jenis izinnya, dan wali dikabari. Izin keluar lingkungan ma'had harus kembali di hari yang sama. Penjengukan dan kepulangan rutin tidak dicatat di sini, melainkan lewat Perizinan Rutin. Butuh hak Perizinan Insidental (Buat).

## Bagaimana mencatat santri keluar dan kembali di pos?
kata kunci: pos keluar masuk, catat keluar, catat kembali, satpam, tap kartu pos, santri pulang, gerbang

1. Buka **KEPENDIDIKAN › Absensi dan Perizinan › Pos Keluar/Masuk Santri**.
2. Santri menempelkan kartu (atau cari nama/NIS bila kartu tertinggal).
3. Cocokkan data penjemput yang tampil (termasuk foto identitas bila diwakilkan).
4. Tekan **Catat KELUAR** atau **Catat KEMBALI**.

Bila tertulis "Tidak ada izin yang disetujui untuk santri ini — tidak boleh keluar", santri belum punya izin yang disetujui. Butuh hak Perizinan Insidental (Ubah).

## Santri tertahan di pos karena tunggakan, apa yang bisa dilakukan?
kata kunci: tertahan tunggakan, tidak boleh keluar, izin tunggakan, santri nunggak izin, tahan di pos, izinkan keluar

Bila jenis izinnya memakai kebijakan tunggakan, santri dengan tagihan lewat jatuh tempo yang belum lunas bisa tertahan: "Izin tidak diberikan" (tak bisa diajukan dan tertahan di pos keluar), atau "Boleh keluar, tidak boleh kembali" (tertahan di pos masuk). Di pos, tombolnya berubah menjadi **Izinkan keluar** / **Izinkan masuk** dan alasan wajib diisi; keputusannya tercatat di Jejak Audit atas nama petugas. Hanya pemegang hak Perizinan — izinkan santri yang tertahan tunggakan di pos (Ubah) yang bisa melakukannya. Lebih baik arahkan wali melunasi tunggakannya.

## Bagaimana mengatur tingkat persetujuan dan jenis izin?
kata kunci: pengaturan perizinan, tingkat persetujuan, batas pengajuan, h-14, persetujuan otomatis, penjemput diwakilkan, jenis izin

Buka **KEPENDIDIKAN › Absensi dan Perizinan › Pengaturan Perizinan**:

1. **Tingkat persetujuan** — aktifkan tingkat 1, tingkat 2, atau keduanya.
2. **Jenis izin** — per jenis atur **Batas** (wali mengajukan paling lambat H-n; kosong = tanpa batas; 0 = hari itu juga), **Persetujuan otomatis**, dan **Kebijakan tunggakan**.
3. **Penjemput diwakilkan** — centang isian yang wajib diisi wali bila penjemputnya bukan wali.

Penyetuju tiap tingkat adalah pemegang hak Perizinan — persetujuan tingkat 1/2 (Ubah). Butuh hak Perizinan — pengaturan (Ubah).

## Bagaimana membuat jadwal penjengukan dan kepulangan rutin?
kata kunci: perizinan rutin, jadwal penjengukan, jadwal kepulangan, jenguk santri, pulang rutin, matriks jadwal, tiadakan jadwal

1. Buka **KEPENDIDIKAN › Absensi dan Perizinan › Jadwal Perizinan Rutin**.
2. Atur matriks tiap jenis rutin (per jenjang dan ikhwan/akhwat).
3. Tekan **Buat jadwal** di kotak **Buat jadwal dari matriks**. Aman ditekan berulang — jadwal yang sudah ada tidak dibuat ulang.
4. Untuk tanggal di luar pola, pakai **Tambah jadwal khusus** dengan catatan untuk wali.

Di daftar **Jadwal mendatang**, jadwal bisa diubah waktunya (pengajuan yang belum keluar ikut bergeser), **Tiadakan** dengan alasan (pengajuan dibatalkan dan wali dikabari), **Aktifkan lagi**, atau **Hapus**. Bila jadwal bulan depan belum dibuat, muncul tugas di Beranda. Butuh hak Perizinan Rutin — matriks & jadwal (Ubah).

## Bagaimana menyetujui pengajuan penjengukan atau kepulangan rutin?
kata kunci: setujui penjengukan, setujui kepulangan, perizinan rutin, setujui semua, pengajuan rutin wali

Buka **KEPENDIDIKAN › Absensi dan Perizinan › Perizinan Rutin**, lalu tekan jadwalnya. Di halaman jadwal terlihat santri, pengajuan wali, dan statusnya. Tekan **Setujui semua (n)** untuk menyetujui seluruh pengajuan yang menunggu keputusan Anda sekaligus, atau buka pengajuan satu per satu. Pencatatan keluar dan kembalinya tetap lewat Pos Keluar/Masuk Santri. Butuh hak Perizinan — persetujuan tingkat 1 atau 2 (Ubah).

## Di mana melihat kehadiran asrama dari ISE?
kata kunci: absensi asrama, kehadiran asrama, ise, absen asrama, data absen, santri tidak cocok

Buka **KEPENDIDIKAN › Absensi dan Perizinan › Absensi Asrama (ISE)**. Isinya catatan absen asrama yang dikirim aplikasi ISE ke ERP, yang juga tampil di portal wali. Satu tanggal memuat absen pukul 00.00 sampai 23.59 WIB, jadi absen Magrib dan Isya masuk hari itu juga. Ada daftar santri dari kiriman ISE yang tidak cocok dengan santri ERP — betulkan NIS-nya di ISE atau ERP, dan kiriman berikutnya otomatis tercocok — serta log kiriman. Bila tertulis pintu penerima ISE belum aktif, hubungi admin aplikasi. Butuh hak Absensi Asrama dari ISE (Lihat).

## Data wali apa yang bisa dibaca aplikasi ISE dari ERP?
kata kunci: api walsan, api wali santri, api key ise, kunci api ise, id wali, sinkron saldo wali, migrasi saldo mywafi

Untuk mencocokkan saldo dompet wali MyWafi yang akan dipindah ke ERP, ISE dapat membaca **ID wali**, **nama wali** (kontak utama keluarga), dan **anaknya** (ID ERP, NIS, nama). Nomor HP, email, alamat, saldo, dan tagihan tidak dikirim. Aksesnya hanya membaca, memakai kunci tersendiri, dan mati selama kunci belum dipasang. Kunci tidak diatur dari layar: pemasangan dan pencabutannya dilakukan admin aplikasi di server.

## Bagaimana mencatat kunjungan santri ke klinik?
kata kunci: klinik, catat kunjungan, santri sakit, berobat, uks, tap kartu klinik, keluhan, rujuk rumah sakit, observasi uks, beri obat, obat dari stok

1. Buka **KLINIK › Catat Kunjungan (tap kartu)**. Santri menempelkan kartu, atau cari manual.
2. Isi keluhan, pemeriksaan (suhu, tensi, nadi, berat), dan **Therapi** (penanganan yang diberikan).
3. Obat: di tiap baris tekan kotak obat, ketik sebagian nama obat untuk mencarinya, lalu pilih dari daftar persediaan yang tampil dengan sisa stoknya (Enter memilih hasil pertama yang masih ada stoknya; obat yang stoknya habis tidak bisa dipilih). Isi dosis dan jumlah (angka bulat, satuannya mengikuti daftar). Untuk obat di luar persediaan, misalnya obat bawaan santri, pilih **Obat lain / bawaan santri** dan ketik namanya. Tekan **+ obat** untuk menambah baris.
4. Pilih tindak lanjut: Kembali ke kelas, Istirahat di asrama, Observasi di UKS, Dirujuk ke rumah sakit (sebutkan fasilitasnya), atau Dijemput wali.
5. Tekan **Simpan kunjungan**.

Obat dari persediaan langsung mengurangi stok klinik santri itu: santri putra dari Klinik Ikhwan, santri putri dari Klinik Akhwat. Bila stoknya tidak cukup, kunjungan ditolak dengan pesan sisa stok; catat stok masuk dulu atau kurangi jumlahnya. Wali langsung dikabari lewat notifikasi. Daftar hari ini ada di **KLINIK › Klinik Hari Ini**, ringkasan di **KLINIK › Rekap Klinik** dan **KLINIK › Dashboard Klinik**. Butuh hak Klinik Ikhwan (Buat) untuk santri putra atau Klinik Akhwat (Buat) untuk santri putri.

## Bagaimana menyelesaikan observasi di UKS dan menerbitkan tagihan klinik?
kata kunci: selesai observasi, selesai rawat, observasi uks, pulang ke asrama, tagihan klinik, biaya klinik, biaya obat, tagih wali klinik

Santri yang sedang observasi di UKS tampil di kotak **Sedang observasi di UKS** pada **KLINIK › Klinik Hari Ini**. Buka kunjungannya:
- **Selesai**: isi catatan kondisi, tekan **Selesai / pulang ke asrama**. Wali dikabari. Butuh hak Klinik Ikhwan/Akhwat (Ubah) sesuai santrinya.
- **Tagihan**: pilih jenis biaya, isi nominal, tekan **Terbitkan tagihan**. Butuh hak Klinik Ikhwan/Akhwat (Buat) sesuai santrinya dan juga Tagihan Lain-lain (Buat).

Jenis biaya harus bertipe Lain-lain dan aktif (misalnya "Biaya Klinik"); bila belum ada, layar memberi tahu agar dibuat di master Jenis Biaya. Satu kunjungan hanya bisa punya satu tagihan.

## Bagaimana pembagian Klinik Ikhwan dan Klinik Akhwat serta hak aksesnya?
kata kunci: klinik ikhwan, klinik akhwat, hak klinik, petugas klinik putra, petugas klinik putri, catatan kesehatan terpisah, hak akses klinik

Klinik dibagi dua: **Klinik Ikhwan** melayani santri putra dan **Klinik Akhwat** melayani santri putri, berdasarkan jenis kelamin di data santri. Hak aksesnya juga dua, diatur di layar Hak Akses pengguna:
- **Klinik Ikhwan**: kunjungan, catatan kesehatan, dan stok obat santri putra.
- **Klinik Akhwat**: kunjungan, catatan kesehatan, dan stok obat santri putri.

Lihat = Klinik Hari Ini, Dashboard, riwayat, rekap, stok, dan kartu stok. Buat = mencatat kunjungan, stok masuk, keluar karyawan, penyesuaian, dan pindah stok. Ubah = menyelesaikan observasi di UKS, mengatur stok minimal, dan mengelola daftar obat. Petugas hanya melihat santri dan stok kliniknya; kunjungan santri klinik lain ditolak. Petugas yang melayani kedua klinik diberi kedua hak. Pemegang hak Klinik lama otomatis mendapat kedua hak saat fitur ini dipasang, jadi admin perlu mencabut klinik yang bukan bagiannya. Daftar obat (nama dan satuan) dipakai bersama oleh kedua klinik.

## Bagaimana mencatat stok obat klinik (stok masuk, karyawan, penyesuaian, pindah)?
kata kunci: persediaan obat, stok obat, obat masuk, beli obat, obat karyawan, karyawan minta obat, penyesuaian stok, obat rusak, obat kedaluwarsa, pindah stok klinik, kartu stok obat, tambah obat, stok minimal

Buka **KLINIK › Persediaan Obat**, pilih tab **Klinik Ikhwan** atau **Klinik Akhwat** (hanya klinik yang menjadi hak Anda).
- **Obat baru**: isi nama, satuan (tablet, strip, botol, dan sebagainya), dan keterangan, lalu tekan **Tambah obat**. Daftar ini dipakai kedua klinik; nama kembar ditolak.
- **Stok masuk**: di kotak **Catat mutasi stok**, pilih **Stok masuk**, pilih obat, isi jumlah, tanggal, kedaluwarsa (opsional), dan keterangan (misalnya beli atau donasi), lalu **Simpan**.
- **Keluar untuk karyawan**: pilih **Keluar untuk karyawan**, isi nama karyawan (nama yang pernah dicatat muncul sebagai saran), keluhan singkat, obat, dan jumlah. Yang dicatat hanya nama dan keluhan singkat, bukan rekam medis.
- **Penyesuaian**: untuk obat rusak, kedaluwarsa, atau selisih hitung fisik. Pilih **Kurangi** atau **Tambah**, isi jumlah dan **Alasan** (wajib). Penyesuaian tercatat di jejak audit.
- **Pindah ke klinik lain**: memindahkan stok, misalnya dari Klinik Ikhwan ke Klinik Akhwat. Butuh hak Buat di kedua klinik.

Pemberian obat ke santri tidak dicatat di sini: stok berkurang sendiri saat obat dipilih di **Catat Kunjungan**. Stok tidak bisa minus; keluar melebihi sisa ditolak. Tekan **Kartu stok** pada sebuah obat untuk melihat semua mutasi klinik itu dengan saldo berjalan dan pencatatnya, dan untuk mengatur **Stok minimal** (peringatan) serta mengubah atau menonaktifkan obat. Obat yang stoknya di bawah minimal atau stok masuknya kedaluwarsa dalam 30 hari tampil sebagai peringatan di Persediaan Obat, Klinik Hari Ini, dan Dashboard Klinik. Stok hanya dalam satuan, tanpa nilai rupiah; pembelian obat tetap dicatat lewat Kas Keluar. Butuh hak Klinik Ikhwan/Akhwat sesuai kliniknya.

## Apa isi Dashboard Klinik?
kata kunci: dashboard klinik, statistik klinik, grafik kunjungan klinik, keluhan terbanyak, santri sering sakit, obat terbanyak, pemakaian obat karyawan

Buka **KLINIK › Dashboard Klinik**, pilih tab **Klinik Ikhwan** atau **Klinik Akhwat** (hanya klinik yang menjadi hak Anda). Isinya: kunjungan hari ini, santri yang sedang observasi di UKS, yang dirujuk dan dijemput hari ini, kunjungan bulan ini, grafik kunjungan 30 hari terakhir, keluhan terbanyak dan tindak lanjut bulan ini, santri yang berkunjung dua kali atau lebih dalam 30 hari (klik nama untuk riwayatnya), stok menipis dan segera kedaluwarsa, obat paling banyak dipakai bulan ini, serta pemakaian obat karyawan bulan ini. Butuh hak Klinik Ikhwan atau Klinik Akhwat (Lihat).
## Bagaimana melihat rekap kunjungan klinik per petugas atau per santri?
kata kunci: rekap klinik, laporan klinik, petugas klinik, penanganan per petugas, daftar kunjungan klinik, filter tindak lanjut, kunjungan santri klinik

Buka **KLINIK › Klinik Hari Ini**, lalu tekan **Rekap**. Pilih rentang tanggal, dan bila perlu saring per **petugas** (petugas yang mencatat dan menangani kunjungan), per **santri**, atau per **tindak lanjut**, lalu **Tampilkan**. Kartu **Penanganan per petugas** menunjukkan berapa kunjungan yang ditangani tiap petugas pada periode itu — tekan nama petugas untuk langsung menyaringnya. Di bawahnya ada **Daftar kunjungan** berisi waktu, santri dan kelasnya, keluhan, tindak lanjut, serta nama petugas; tekan waktunya untuk membuka detail kunjungan. **Hapus saringan** mengembalikan tampilan semua petugas dan santri. Hanya kunjungan klinik yang menjadi hak Anda (Ikhwan/Akhwat) yang tampil. Butuh hak Klinik Ikhwan atau Klinik Akhwat (Lihat).
## Bagaimana mengatur metode pembayaran di portal wali?
kata kunci: metode pembayaran, cara bayar portal, matikan va, transfer bukti, pengumuman wali, va gangguan, midtrans mati

Buka **SETTING AWAL › Setting Umum › Metode Pembayaran Portal**. Nyalakan atau matikan **Online (VA DOKU)**, **VA BSI**, dan **Transfer + bukti**. Bila kedua Virtual Account nyala, wali memilih salah satunya dan melihat biaya masing-masing. **Dompet Wali selalu aktif**, dan minimal satu metode lain harus tetap nyala. Isi **Pengumuman untuk wali** bila perlu (mis. "VA sedang gangguan, silakan gunakan Transfer + bukti"). Kalimat oranye di bawah unggahan bukti transfer wali diubah di isian **Catatan di layar transfer bank**; kosongkan untuk kembali ke kalimat bawaan. Lalu **Simpan**. Mematikan metode hanya menahan pesanan baru: VA yang sudah terbit tetap bisa dibayar dan bukti transfer yang menunggu tetap diverifikasi. Butuh hak Metode Pembayaran Portal (Ubah).

## Bagaimana mengubah biaya payment gateway (biaya Virtual Account DOKU)?
kata kunci: biaya payment gateway, biaya va, biaya virtual account, tarif doku, biaya admin va, ubah biaya va, potongan doku, fee doku

Buka **KEUANGAN › Pengaturan Payment Gateway › DOKU**, kotak **Biaya Virtual Account**:

1. Isi **Biaya VA baru (termasuk PPN)**, yaitu biaya yang dipungut dari wali per VA.
2. Isi **Berlaku mulai**: hari ini berarti langsung berlaku; tanggal nanti berarti terjadwal (bisa **Batalkan** selama belum berlaku).
3. Isi **Catatan** (mis. dasar perubahan dari DOKU), lalu tekan **Simpan biaya VA**.

Biaya ini boleh berbeda dari **potongan DOKU** (fee yang dipotong DOKU, diatur terpisah — lihat artikel "Bagaimana mengatur potongan DOKU supaya saldo ERP sama dengan DOKU?"); selisihnya masuk ke Akun Pendapatan Selisih Biaya Layanan. Bila potongan DOKU lebih besar dari biaya VA, layar DOKU memberi peringatan karena kekurangannya ditanggung pesantren. VA yang sudah terbit tidak berubah; biaya baru berlaku untuk VA yang terbit sesudahnya. Riwayat perubahan tampil di tabel di bawahnya dan tercatat di jejak audit. Butuh hak DOKU (Ubah).

## Bagaimana mengatur potongan DOKU supaya saldo ERP sama dengan DOKU?
kata kunci: potongan doku, fee doku, tarif doku berubah, saldo doku beda, ready to settle, general ledger doku, rekening doku tidak sama, lupa update biaya admin doku, potongan berubah

DOKU memotong fee-nya **seketika** saat VA lunas (terlihat di dashboard DOKU › General Ledger / Ready to Settle). Supaya saldo akun penampung DOKU di ERP sama persis, isi tarif potongannya:

1. Buka **KEUANGAN › Pengaturan Payment Gateway › DOKU**, kotak **Potongan DOKU per transaksi VA**.
2. Isi **Potongan DOKU baru (termasuk PPN)**, mis. 4.440 (saat ini sama untuk semua bank), dan **Berlaku mulai** (hari ini = langsung; tanggal nanti = terjadwal, bisa **Batalkan** selama belum berlaku).
3. Isi **Catatan** bila perlu, lalu tekan **Simpan potongan DOKU**.

Sesudah itu setiap VA lunas dijurnal: Debet akun penampung DOKU (nominal + biaya VA − potongan), Kredit akun tujuan (nominal), dan selisih biaya VA − potongan (mis. 5.500 − 4.440 = Rp 1.060) ke **Akun Pendapatan Selisih Biaya Layanan** (akun ini wajib dipilih di kotak Akun & batas bayar). VA yang lunas sebelum tarif diisi tetap tercatat penuh; potongannya dibukukan saat settlement diimpor.

**Lupa memperbarui saat DOKU mengubah tarif?** Angkanya tetap benar pada akhirnya: saat laporan settlement diimpor, selisih antara fee di laporan dan potongan yang sudah dijurnal dikoreksi otomatis. Pratinjau settlement menampilkan peringatan **Potongan DOKU berubah?** dengan tautan **perbarui tarif potongan** (angka barunya sudah terisi), dan pemegang hak DOKU (Ubah) mendapat notifikasi lonceng. Tarif tidak bisa diberlakukan surut; jurnal lama dikoreksi oleh settlement. Butuh hak DOKU (Ubah).

## Bagaimana mencatat settlement DOKU ke rekening bank?
kata kunci: settlement doku, pencairan doku, dana doku masuk bsi, laporan settlement, impor settlement, fee doku, potongan aktual doku, selisih biaya layanan, pendapatan selisih, biaya va 5000, potongan 4440, rekening doku tidak nol, pindah buku doku

Saat VA lunas, akun penampung DOKU dicatat sebesar nominal + biaya VA dikurangi **potongan DOKU** (bila tarif potongan sudah diisi), sama dengan saldo Ready to Settle di dashboard DOKU. Saat DOKU mencairkan dana ke bank (settlement, biasanya H+1), catat dari laporan settlement:

1. Di DOKU Dashboard › **Finance › Settlement**, unduh laporan settlement batch yang dananya sudah masuk ke bank (berkas **.xlsx**, mis. "Settlement BNK-….xlsx").
2. Buka **KEUANGAN › Settlement MIT › Settlement DOKU**, pilih berkasnya di kotak **Impor laporan settlement**, tekan **Pratinjau**.
3. Periksa pratinjau: jumlah transaksi, Total VA, Fee DOKU, Selisih, dan **Dana cair ke bank** harus sama dengan mutasi bank. Setiap baris harus berketerangan **Cocok**.
4. Pastikan **Rekening bank penerima dana** (terisi dari Rekening pencairan di pengaturan DOKU), tekan **Bukukan settlement**.

Satu laporan berisi puluhan atau ratusan transaksi cukup diimpor sekali; terbit satu jurnal per batch bertanggal Pay Out Date: Debet rekening bank (dana cair), Kredit akun penampung DOKU (sebesar yang tercatat di sana). Bila fee di laporan berbeda dari potongan yang sudah dijurnal, selisihnya ke **Akun Pendapatan Selisih Biaya Layanan** dan pratinjau menampilkan peringatan **Potongan DOKU berubah?**. Transaksi yang lunas sebelum tarif potongan diisi juga mendebet Titipan Biaya Admin VA, dengan selisih biaya − fee ke akun yang sama (sisi debet bila fee DOKU lebih besar). Akun itu dipilih lebih dulu di **KEUANGAN › Pengaturan Payment Gateway › DOKU**, kotak Akun & batas bayar.

Laporan ditolak seluruhnya bila ada invoice yang tidak dikenal, belum lunas, nominalnya berbeda, sudah pernah di-settle, atau batch yang sama sudah diimpor. Transaksi refund belum didukung (catat dengan **Jurnal Umum**). Transaksi yang lunas sebelum layar Settlement DOKU dipasang dibukukan dengan cara lama dan ditolak impor; settlement-nya dicatat dengan **Jurnal Umum**. Salah impor dibatalkan dengan **Void** di daftar settlement (jurnalnya dibalik dan laporan bisa diimpor ulang).

Kotak **Belum di-settle** di layar yang sama menampilkan pembayaran VA yang dananya masih ditahan DOKU; totalnya mestinya sama dengan saldo di dashboard DOKU dan saldo akun penampung DOKU di buku besar. Butuh hak Pindah Buku (Lihat untuk membuka, Buat untuk mengimpor, Hapus untuk void).

## Bagaimana mengganti akun (COA) penampung DOKU?
kata kunci: akun penampung va, money in transit, uang dalam perjalanan, akun transit, akun penampung tidak muncul, rekening doku, akun doku, coa doku, ganti akun payment gateway, titipan biaya admin va, susun ulang coa bank, akun selisih biaya layanan

Buka **KEUANGAN › Pengaturan Payment Gateway › DOKU**, kotak **Akun & batas bayar**. Pilih **Akun penampung DOKU**, **Rekening pencairan (kas/bank)** yaitu rekening tempat DOKU mencairkan dana, **Akun Titipan Biaya Admin VA** dari akun kewajiban, dan **Akun Pendapatan Selisih Biaya Layanan**, lalu **Simpan**. Butuh hak DOKU (Ubah). Pembayaran VA yang lunas sesudahnya dijurnal ke akun baru. Pembayaran yang sudah lunas sebelum diganti tetap dikosongkan dari akun lamanya saat settlement, jadi tidak perlu dipindahkan sendiri. Bila akun yang dipilih dinonaktifkan, pilihan bayar online hilang dari portal sampai akunnya diganti.

Akun penampung (untuk DOKU maupun VA BSI) adalah **uang dalam perjalanan, bukan rekening**: uangnya sudah dibayar wali tetapi belum sampai di bank. Karena itu:
- Yang bisa dipilih hanya akun aset aktif di grup **Money In Transit** pada Chart of Account yang **tidak** terdaftar di **Kas & Rekening**. Akun yang tidak muncul biasanya berada di grup lain, sudah terdaftar di Kas & Rekening, nonaktif, atau sedang dipakai penyedia VA yang lain.
- Akunnya tidak bisa dipakai di Kas Masuk, Kas Keluar, atau Pindah Buku, dan tidak terhitung sebagai saldo kas. Uangnya baru masuk kas saat settlement dibukukan.
- Bila layar memperingatkan **Akun penampungnya masih sebuah rekening**, VA tetap jalan, tetapi segera ganti akunnya.

## Apakah pembayaran VA tetap tercatat bila notifikasi DOKU atau BSI tidak sampai?
kata kunci: notifikasi doku gagal, notifikasi bsi gagal, va sudah dibayar belum tercatat, pembayaran online belum masuk, periksa ulang va

Ya. Sistem menanyakan sendiri ke DOKU tiap 5 menit untuk VA yang masih menunggu, sampai dua jam sesudah batas bayarnya. VA BSI yang lewat batas bayar atau sudah dikabari Maja juga ditanyakan ulang tiap 5 menit. Wali juga bisa menekan **Saya sudah bayar — cek status** di halaman pembayarannya. Bila sesudah itu tetap belum tercatat, cocokkan dengan dashboard DOKU atau Maja memakai nomor VA dan tanggal bayarnya.

## Mengapa transfer wali bulan Desember 2026 tercatat 1 Januari 2027?
kata kunci: tanggal transfer berubah, transfer desember, tanggal transfer sebenarnya, transfer 2026, catatan tanggal

Pembukuan ERP dimulai 1 Januari 2027, jadi transfer dari portal yang tanggalnya lebih awal dicatat pada hari pertama pembukuan. Tanggal aslinya tertulis di catatan pembayaran, misalnya "Tanggal transfer sebenarnya 30/12/2026". Pakai tanggal asli itu saat mencocokkan dengan mutasi bank.

## Di mana pengaturan payment gateway DOKU dan siapa yang boleh mengubahnya?
kata kunci: pengaturan doku, pengaturan payment gateway, menu doku, hak doku, pg-doku, pengaturan va pindah, status doku, notification url doku, kunci doku

Semua pengaturan DOKU ada di **KEUANGAN › Pengaturan Payment Gateway › DOKU** (sebelumnya di Pengaturan Perusahaan). Isinya:
- **Status**: kunci DOKU terpasang atau belum (produksi/sandbox), akun siap, bayar online sedang nyala atau mati, batas bayar VA, bank VA yang ditawarkan, dan Notification URL yang dipasang per bank di Back Office DOKU.
- **Akun & batas bayar**: Akun penampung DOKU, Rekening pencairan, Akun Titipan Biaya Admin VA, Akun Pendapatan Selisih Biaya Layanan, dan Batas bayar VA.
- **Potongan DOKU per transaksi VA**: fee yang dipotong DOKU seketika, dijurnal saat VA lunas.
- **Biaya Virtual Account**: biaya layanan yang dipungut dari wali, dengan tanggal berlaku dan riwayatnya.

Butuh hak **DOKU** (grup KEUANGAN, sub Pengaturan Payment Gateway): Lihat untuk membuka, Ubah untuk menyimpan. Kunci rahasia DOKU tetap tersimpan di server dan tidak tampil di layar. Saklar menyalakan bayar online tetap di **SETTING AWAL › Setting Umum › Metode Pembayaran Portal**, dan pencairan dana dicatat di **KEUANGAN › Settlement MIT › Settlement DOKU**. VA BSI langsung punya menu dan hak sendiri di sub yang sama: lihat artikel "Bagaimana mengatur VA BSI (host-to-host)?".

## Bagaimana mengatur VA BSI (host-to-host)?
kata kunci: va bsi, virtual account bsi, host to host bsi, h2h bsi, maja, pg-bsi, pengaturan bsi, menyalakan va bsi, biaya va bsi, nomor va bsi, petunjuk bayar bsi, va tetap, va per keluarga, nomor va keluarga, transfer va ditolak, tagihan tidak ditemukan

VA BSI adalah Virtual Account langsung dari BSI lewat Maja, terpisah dari DOKU. Buka **KEUANGAN › Pengaturan Payment Gateway › BSI**:

1. Periksa kotak **Status**. Bila ada yang belum lengkap, layar menyebut apa saja yang masih kurang. Kunci Maja dipasang di server oleh pengelola sistem dan tidak tampil di layar.
2. **Akun & batas bayar**: pilih **Akun penampung VA BSI** (akun aset untuk uang yang sudah dibayar tetapi belum cair; bukan rekening, dan berbeda dari akun penampung DOKU) dan **Rekening pencairan (kas/bank)** tempat Maja mencairkan dana; rekening ini terisi otomatis di layar settlement. Isi **Batas bayar VA** (15 menit sampai 7 hari; kosong = 24 jam). Akun Titipan Biaya dan Akun Selisih boleh dikosongkan, artinya sama dengan DOKU.
3. **Nomor VA**: isi awalan dan panjang nomor, **Kode di depan nomor** (kode institusi BPI, 4 angka), dan **Petunjuk bayar untuk wali**.
4. Tekan **Simpan**.
5. **Biaya Virtual Account BSI**: biaya admin yang ditambahkan ke tagihan wali (0 = gratis), dengan tanggal **Berlaku mulai**. **Potongan Maja per transaksi**: yang dipotong Maja saat dana cair, dipakai sebagai pembanding pencairan. Keduanya bisa dijadwalkan, riwayatnya tampil di bawahnya, dan jadwal yang belum berlaku bisa dibatalkan.
6. Nyalakan **VA BSI** di **SETTING AWAL › Setting Umum › Metode Pembayaran Portal**. Bawaannya mati.

**Satu keluarga punya satu nomor VA yang tetap**, tampil di data walinya (**Ubah** pada Data Wali) dan di menu Dompet SANAD Wali. Nomor itu hanya bisa dibayar selama ada pembayaran yang dibuat wali di SANAD, dengan nominal yang terkunci; transfer tanpa pembayaran aktif atau dengan nominal berbeda ditolak bank. Satu nomor hanya memuat satu pembayaran aktif, jadi untuk mengubah nominal wali membatalkan dulu yang lama. Lunasnya selalu dipastikan ulang ke Maja sebelum dibukukan, lalu dijurnal: Debet Akun penampung VA BSI (nominal + biaya), Kredit akun tujuan (nominal), Kredit Titipan Biaya Admin VA (biaya). VA yang lewat batas bayar dibatalkan otomatis. Butuh hak **BSI** (grup KEUANGAN, sub Pengaturan Payment Gateway): Lihat untuk membuka, Ubah untuk menyimpan.

## Bagaimana mencatat settlement (pencairan) VA BSI ke rekening bank?
kata kunci: pencairan va bsi, settlement va bsi, settlement mit, settlement bsi, dana va bsi masuk, va bsi dalam proses, penampung va bsi, potongan va bsi, void pencairan, rekening koran bsi, impor rekening koran, account statement, rekonsiliasi va bsi, potongan maja

Maja mencairkan VA BSI otomatis setiap malam, satu baris per pembayaran, sudah dipotong biayanya.

1. Unduh rekening koran (**Account Statement**, .xlsx) dari BSI. Boleh beberapa hari sekaligus.
2. Buka **KEUANGAN › Settlement MIT › Settlement VA BSI**, pilih berkasnya di kotak **Impor rekening koran BSI**, tekan **Pratinjau**.
3. Periksa keterangannya. **Cocok** = siap dibukukan. **Sudah dibukukan** dan **Dilewati** tidak ikut. **Perlu diperiksa** = uangnya dari VA keluarga di ERP tetapi pembayarannya tidak ditemukan; cek di dashboard Maja. Pembayaran lunas yang belum masuk bank tampil di kotak kuning.
4. Pastikan **Rekening bank penerima** (terisi sesuai nomor rekening korannya; bila berbeda dari Rekening pencairan di pengaturan, layar memperingatkan), lalu tekan **Bukukan pencairan**. Terbit satu jurnal untuk setiap tanggal masuk bank, dengan satu baris bank per transaksi bernomor FT supaya mudah dicentang di Rekonsiliasi Bank.

Bila muncul **Sebagian uang ini mungkin sudah tercatat**, uangnya pernah diisi sebagai kas masuk belum teridentifikasi. Bila memang sama, void catatan itu dulu sebelum membukukan.

Rekening koran yang sama aman diunggah ulang, karena setiap nomor FT hanya bisa dibukukan sekali. Bila potongannya berbeda dari tarif di pengaturan, muncul peringatan **Potongan Maja berubah?**; yang dibukukan tetap uang yang benar-benar masuk.

**Tanpa rekening koran (manual):**
1. Kotak **Belum cair** berisi VA BSI lunas yang dananya belum dicatat masuk ke bank.
2. Centang transaksi yang dananya sudah cair, atau pakai **Pilih menurut tanggal bayar**. Layar menampilkan dana yang seharusnya masuk.
3. Isi **Dana masuk ke bank** sesuai mutasi bank, **Tanggal cair**, dan **Rekening bank penerima** (terisi dari Rekening pencairan di pengaturan). Bila dananya berbeda dari yang seharusnya, **Catatan** wajib diisi.
4. Tekan **Bukukan pencairan**.

Potongan dihitung sendiri: total VA yang dipilih dikurangi dana masuk. Terbit satu jurnal: Debet rekening bank (dana masuk), Debet Titipan Biaya Admin VA (biaya yang dipungut dari wali), Kredit Akun penampung VA BSI (total VA), dan selisih biaya dengan potongan ke Akun Pendapatan Selisih Biaya Layanan. Satu transaksi hanya bisa dicairkan sekali. Salah catat dibatalkan dengan **Void** di daftar bawah; jurnalnya dibalik dan transaksinya kembali ke Belum cair. Butuh hak Pindah Buku (Lihat untuk membuka, Buat untuk membukukan, Hapus untuk void).

## Bagaimana mengatur batas waktu bayar (kedaluwarsa) VA DOKU?
kata kunci: batas bayar va, kedaluwarsa va, expired va, va kadaluarsa, lama va berlaku, batas waktu pembayaran, 30 menit, payment due date

1. Buka **KEUANGAN › Pengaturan Payment Gateway › DOKU**, kotak **Akun & batas bayar**.
2. Isi **Batas bayar VA (menit)**, atau tekan pilihan cepat 30 menit, 1 jam, 3 jam, atau 24 jam. Rentangnya 15 menit sampai 7 hari (10.080 menit). Kosongkan untuk kembali ke pengaturan server (24 jam).
3. Tekan **Simpan**.

Batas ini dihitung sejak wali membuat pesanan dan dikirim ke DOKU bersama setiap pesanan, jadi isian "Batas Waktu" di Back Office DOKU tidak dipakai. Lewat dari batasnya, VA kedaluwarsa tanpa memotong dana dan wali membuat pembayaran baru. Perubahan hanya berlaku untuk VA yang terbit sesudahnya. Batas yang terlalu pendek menyulitkan wali yang membayar lewat ATM atau teller. Butuh hak DOKU (Ubah).
## Bagaimana mengatur Asisten Bantuan dan artikel panduannya?
kata kunci: asisten bantuan, artikel panduan, ai portal, bantuan wali, bantuan staf, riwayat pertanyaan, uji ai

Buka **SETTING AWAL › Setting Umum › Asisten Bantuan Portal**:

1. Nyalakan **Tampilkan menu Bantuan di portal wali** dan/atau **Tampilkan tombol bantuan untuk staf**.
2. Pilih **Penyedia AI** dan isi batas harian (**Batas / keluarga / hari**, **Batas / staf / hari**), lalu **Simpan**. Hitungannya mulai lagi dari nol setiap pukul 00.00 WIB.
3. Kelola artikel panduan untuk wali dan staf: tambah, ubah, nonaktifkan, atau hapus. Judul ditulis sebagai pertanyaan, isi berupa langkah bernomor, ditambah kata kunci.
4. Pakai **Uji** untuk mencoba pertanyaan, dan **Riwayat pertanyaan** untuk melihat pertanyaan yang belum punya artikel cocok.

Artikel wali yang kata kuncinya **diawali** kata `faq` (mis. "faq, kartu hilang, blokir kartu") ikut tampil di bagian **Pertanyaan yang sering diajukan** pada halaman Bantuan portal wali. Hapus kata itu untuk mengeluarkannya dari FAQ; artikelnya tetap ada di Semua panduan.

Artikel bawaan aplikasi diperbarui otomatis setiap ada pembaruan aplikasi. Artikel bawaan yang diubah lewat layar akan kembali ke isi bawaan pada pembaruan berikutnya; untuk catatan khusus pesantren, buat artikel baru dengan judul sendiri.

AI hanya menjawab dari artikel dan tidak melihat data. Jangan memuat tarif, nomor rekening, kata sandi, atau nama orang di artikel. Bila AI tidak bisa dipakai, penanya tetap mendapat hasil pencarian artikel. Butuh hak Asisten Bantuan Portal (Lihat; Buat/Ubah/Hapus untuk artikel; Ubah untuk pengaturan).

## Bagaimana menandai cucian "Siap Diambil" sebelum diserahkan ke santri?
kata kunci: siap diambil, cucian siap, majukan siap, meja penyerahan, tidak bisa serahkan, kantong selesai, tim penyerahan

1. Setelah cucian bersih sampai di meja penyerahan, buka **LAUNDRY › Papan Laundry**, kolom **Selesai**.
2. Centang kantongnya, lalu tekan **... kantong → Siap Diambil**.
3. Serahkan lewat **LAUNDRY › Serahkan Cucian (tap kartu)**.

Hanya kantong **Siap Diambil** yang bisa diserahkan; kantong yang masih Selesai tampil di layar Serahkan dengan keterangan "belum sampai di bagian penyerahan". Wali menerima kabar "siap diambil" saat kantong dimajukan ke Siap Diambil. Tombolnya hanya muncul bagi tim penyerahan. Butuh hak Laundry Ikhwan/Akhwat (Ubah) dan Laundry · Tahap Penyerahan (Lihat).

## Bagaimana memindahkan kantong laundry ke santri lain (salah pilih santri)?
kata kunci: pindah santri laundry, salah santri, salah nama laundry, kantong salah orang, pindahkan kantong, salah pilih santri

1. Buka kantongnya dari Papan Laundry atau **LAUNDRY › Riwayat Laundry**.
2. Tekan **Salah santri? Pindahkan ke santri lain**.
3. Ketik nama atau NIS di **Nama / NIS santri yang benar**, lalu tekan **Cari**.
4. Pilih santrinya, isi **Alasan pemindahan**, lalu tekan **Pindahkan**.

Hanya kantong yang masih berjalan (belum diserahkan atau dibatalkan). Santri tujuan harus aktif, di bagian laundry yang sama (ikhwan/akhwat), dan jenjangnya memakai laundry. Ditolak bila kelebihan bulan itu sudah ditagih, pada santri lama maupun baru. Berat, pakaian, dan riwayat status tetap; label perlu dicetak ulang karena status cetaknya kembali "belum". Pemindahan tercatat di riwayat ubah kantong. Butuh hak Laundry Ikhwan/Akhwat (Ubah).

## Bagaimana mencetak label laundry, satu per satu atau banyak sekaligus?
kata kunci: cetak label, label laundry, cetak massal, label belum dicetak, cetak ulang label, label kantong, printer label

- **Satu kantong:** tekan **Cetak label** sesudah **Simpan & terima**, atau **Cetak label kantong** di detail kantong.
- **Banyak kantong:** di **LAUNDRY › Papan Laundry**, tekan **Pilih untuk cetak label**, centang kartunya (atau **Pilih yang belum dicetak** / **Pilih semua**), lalu tekan **Cetak label (n)**. Paling banyak 50 label sekali cetak.

Sesudah dialog cetak ditutup, jawab **Ya, sudah** atau **Belum**; hanya "Ya" yang dicatat sebagai sudah dicetak. Tiap kartu dan detail kantong menunjukkan **Label belum dicetak**, **Label perlu dicetak ulang (sesudah diperiksa)**, atau **Label ✓ n×**. Cetak ulang sesudah pemeriksaan agar daftar cucian ikut tercetak. Butuh hak Laundry Ikhwan/Akhwat (Lihat).

## Bagaimana mencetak label laundry langsung ke printer USB?
kata kunci: printer usb, cetak langsung, printer thermal, otg, tablet printer, sambungkan printer, label usb

1. Buka halaman label, lalu buka **Pengaturan printer USB**.
2. Tekan **Sambungkan printer USB** dan pilih printernya.
3. Atur **Lebar** (512 titik untuk printer 80 mm umum, 384 titik untuk 58 mm), **Cara**, dan **Potong kertas** bila perlu.
4. Tekan **Cetak langsung (USB)**; untuk banyak kantong tombolnya **Cetak n label langsung (USB)**.

Centang **Pakai printer USB di tablet ini**: bila printer terputus, muncul **Sambungkan ulang & cetak (USB)**, bukan dialog cetak biasa. Tombol USB hanya tampil di Chrome atau aplikasi ERP terpasang yang mendukung. Setelan tersimpan per perangkat. Butuh hak Laundry Ikhwan/Akhwat (Lihat).

## Bagaimana mengatur jenjang yang memakai fasilitas laundry?
kata kunci: laundry per jenjang, jenjang tanpa laundry, santri tidak muncul laundry, matikan laundry jenjang, centang jenjang laundry

Buka **LAUNDRY › Pengaturan Laundry (tarif & kuota)**. Di **Matriks kuota per bulan (kg)**, centang jenjang yang memakai laundry, lalu tekan **Simpan pengaturan**.

Santri dari jenjang yang tidak dicentang tidak muncul dan ditolak di **Terima Cucian** dengan pesan "... di jenjang ..., yang tidak memakai fasilitas laundry", dan tidak bisa menjadi tujuan pemindahan kantong. Kantong yang sudah berjalan tetap bisa diproses dan diserahkan. Butuh hak Laundry — Jenis Pakaian & Pengaturan (Ubah).

## Bagaimana mencari kantong laundry yang datanya pernah diubah?
kata kunci: laundry diubah, riwayat ubah laundry, berat diubah, dipindah santri, timbang ulang beda, audit laundry, saringan diubah

Buka **LAUNDRY › Riwayat Laundry**, pilih saringan **Diubah** (**Semua yang diubah**, **Berat diubah**, **Jenis / jumlah pakaian diubah**, **Dipindah ke santri lain**, **Catatan diubah**, atau **Berat beda saat pemeriksaan**), lalu tekan **Tampilkan**. Baris yang pernah diubah diberi tanda "diubah: ..."; rincian dan alasannya ada di detail kantong. Butuh hak Laundry Ikhwan/Akhwat (Lihat).

## Bagaimana menyaring daftar Kartu Santri dan mengirim kartu ke ISE?
kata kunci: saring kartu santri, belum berkartu, pin belum, urut kartu, kirim ke ise, kartu ise gagal, kirim ulang ise

Buka **DATA SISWA/SANTRI › Kartu Santri (RFID)**, tab **Santri aktif**. Dropdown langsung menyaring: jenjang dan kelas (termasuk **Belum ada kelas**); **Sudah berkartu** / **Belum berkartu** / **Sedang ditangguhkan**; **PIN terpasang** / **PIN belum**; **ISE: gagal dikirim** / **ISE: menunggu**; serta urutan nama, NIS, atau jenjang & kelas. **Hapus saringan** mengembalikan semua.

Saat kartu dipasang, diganti, atau dibuka blokirnya, nomornya diantrekan ke ISE bila kiriman menyala (keadaannya tertulis "Kirim kartu ke ISE: ..."). Bila gagal, tekan **Kirim ke ISE** / **Kirim ulang ke ISE** pada baris santri; tombol itu hanya muncul untuk santri berkartu yang masuk cakupan kiriman. Butuh hak Kartu Santri (Lihat; Ubah untuk mengirim ke ISE).

## Bagaimana menangguhkan kartu santri sementara (misalnya karena spam tap)?
kata kunci: tangguhkan kartu, penangguhan kartu, hukuman kartu, spam tap, kartu ditangguhkan, cabut penangguhan, blokir sementara

1. Di **DATA SISWA/SANTRI › Kartu Santri (RFID)**, tab **Santri aktif**, tekan **Tangguhkan** pada baris santri.
2. Pilih lamanya (4 jam, 24 jam, 3 hari, 7 hari, atau **Atur sendiri…**), isi **Alasan…**, lalu tekan **Tangguhkan**.
3. Tab **Penangguhan** berisi yang **Sedang berlaku** dan riwayatnya, dengan tombol **Ubah lama** dan **Cabut** (keduanya dengan alasan).

Di **Pengaturan penangguhan**, centang pemakaian yang ditolak (bawaan: kasir Wafi Mart, kantin/toko mitra, penarikan tunai kegiatan) dan **Lama bawaan**, lalu **Simpan pengaturan**. Pemakaian yang tidak dicentang tetap dilayani dengan keterangan kuning. Penangguhan melekat pada santri (ganti kartu tidak menghapusnya) dan berakhir otomatis; laporan spam dari ISE juga masuk ke sini. Wali melihat keterangan penangguhan di portal. Butuh hak Kartu Santri (Ubah).

## Bagaimana menyaring verifikasi data wali menurut tanggal selesai, dibuka, atau dikirim?
kata kunci: filter tanggal verifikasi, saring tanggal, tanggal selesai verifikasi, tanggal dibuka, tanggal dikirim, verifikasi hari ini, siapa yang selesai minggu ini, rentang tanggal

1. Buka **DATA SISWA/SANTRI › Wali / Keluarga**, tekan **Verifikasi Data Wali**.
2. Di baris saringan di atas tabel, pilih jenis tanggalnya: **Tanggal selesai**, **Tanggal pertama dibuka**, **Tanggal terakhir dibuka**, **Tanggal dikirim**, **Tanggal link dibuat**, **Tanggal mulai berlaku**, atau **Tanggal terakhir berlaku**.
3. Isi **dari** dan **s.d.**, lalu tekan **Terapkan**. Boleh diisi salah satu saja; untuk satu hari, isi keduanya dengan tanggal yang sama.

Saringan ini bisa digabung dengan jenjang, kelas, pencarian, dan tombol status. Contoh: status **Sudah dibuka** dengan **Tanggal terakhir dibuka** sampai minggu lalu menampilkan keluarga yang membuka link tetapi belum menyelesaikannya. Angka di tombol status mengikuti tanggal yang dipilih, sedangkan persen selesai tetap dihitung dari seluruh keluarga. **Tanggal dikirim** dicatat saat tombol **Kirim WA** pertama kali ditekan, jadi link yang dibagikan lewat **Salin pesan** atau kartu QR tidak punya tanggal kirim. Keluarga yang sedang verifikasi ulang tetap ditemukan lewat tanggal selesai sebelumnya. **Hapus tanggal** melepas saringan. Butuh hak Wali / Keluarga Santri (Lihat).

## Bagaimana memantau verifikasi data wali per jenjang atau per kelas?
kata kunci: verifikasi per kelas, verifikasi per jenjang, saring jenjang, rekap kelas verifikasi, saring kelas, kelas tertinggal, persen selesai verifikasi

Buka **DATA SISWA/SANTRI › Wali / Keluarga**, tekan **Verifikasi Data Wali**.
- **Saring jenjang**: pilih jenjang di dropdown pertama (**Semua jenjang**). Hanya keluarga dengan anak di jenjang itu yang muncul, termasuk calon santri yang belum punya kelas. Daftar kelas, rekap per kelas, dan angka di tombol status ikut jenjang itu; kakak/adik di jenjang lain tidak ikut direkap. Mengganti jenjang mengosongkan saringan kelas.
- **Saring kelas**: pilih kelas di dropdown. Hanya keluarga dengan anak di kelas itu yang muncul, dan angka di tiap tombol status ikut kelas itu.
- **Rekap per kelas** tertutup secara bawaan; ketuk untuk membuka. Isinya per kelas: Santri, Selesai, Dibuka belum selesai, Belum dibuka, dan % selesai (dihitung per santri), dengan kelas paling tertinggal di atas. Tekan nama kelas untuk menyaring.

Nama kelas tampil di samping tiap santri. **semua kelas** melepas saringan. Butuh hak Wali / Keluarga Santri (Lihat).

## Kenapa calon tidak bisa ditandai Siap di Aktifkan dengan pesan "Berkas ... belum lengkap"?
kata kunci: berkas belum lengkap, tidak bisa aktivasi, siap aktivasi ditolak, berkas belum diterima, ktp wali, aktivasi gagal

Tombol **Siap di Aktifkan** dan aktivasinya (termasuk aktivasi otomatis dan massal) ditahan sampai semua berkas wajib **diterima** staf; sekadar diunggah wali belum cukup. Pesannya menyebut berkas yang kurang beserta keadaannya: belum diunggah, belum diperiksa, atau perlu diganti.

Buka **📎 Berkas Santri** di detail calon, lalu tekan **Terima** atau **Terima (fisik)**. Berkas mana yang wajib diatur di **PPSB › Setting Awal › Berkas Pendaftaran** (berbeda untuk santri baru dan pindahan). Bila saklar hard copy surat pernyataan dinyalakan, pesan "Hard copy surat pernyataan … belum diterima" juga menahan; centang **Hard copy diterima** di halaman Berkas. **KTP Wali** hanya wajib bila keluarga punya wali tersendiri (kontak utamanya Wali atau nama wali diisi). Pemeriksaan diulang saat aktivasi menyala, jadi berkas yang diminta ganti di antara keduanya akan menahan aktivasi lagi. Butuh hak Berkas Santri (Buat) untuk menerima berkas.

## Bagaimana mengisi Kalender Libur?
kata kunci: kalender libur, hari libur, libur semester, libur nasional, kepulangan, absensi libur, tambah libur

1. Buka **KEPENDIDIKAN › Absensi dan Perizinan › Kalender Libur**.
2. Isi **Nama libur**, **Mulai**, **Selesai**, **Jenjang** (kosong = **Semua jenjang**), dan **Berlaku untuk**: **Sekolah saja** (santri tetap di asrama, mis. libur nasional), atau **Asrama saja** / **Sekolah & asrama** (santri pulang; absen asrama juga libur).
3. Isi **Keterangan** bila perlu, lalu tekan **Tambah**.

Sabtu dan Ahad sudah otomatis libur sekolah. Di menu Absensi portal wali, tanggal libur tampil sebagai "Hari Libur" beserta namanya. Daftar per tahun bisa digeser dengan tombol tahun; **Ubah** dan **Hapus** ada per baris. Butuh hak Kalender Libur (Buat/Ubah/Hapus).

## Apa itu "Akun uji portal" pada data wali?
kata kunci: akun uji, akun uji portal, jadikan akun uji, portal demo, mode terbatas, wali uji coba, versi demo

Tanda ini hanya berpengaruh selama masa uji coba. Mulai 1 Januari 2027 mode terbatas dimatikan dan semua keluarga bisa memakai semua fungsi.

Selama masa uji coba, portal wali berjalan dalam mode terbatas: semua menu bisa dibuka, tetapi wali biasa hanya bisa memperbarui data keluarga/santri, mengunggah berkas, mengatur akun, mendaftarkan santri baru, dan membayar tagihan PPSB calon santri. Tindakan lain (bayar tagihan santri aktif, dompet, kartu, perizinan, dan sebagainya) ditolak dengan pesan versi demo.

Keluarga bertanda akun uji bisa memakai semua fungsi. Buka **DATA SISWA/SANTRI › Wali / Keluarga**, tekan **Ubah** pada keluarganya, lalu di kotak **Akun uji portal** tekan **Jadikan akun uji** (atau **Lepas tanda akun uji**). Keluarga ini berlabel "AKUN UJI" di daftar. Hanya admin, dengan hak Wali / Keluarga Santri (Ubah).

## Santri datang ke klinik tanpa kartu, bagaimana mencatatnya?
kata kunci: klinik tanpa kartu, kartu tertinggal klinik, cari santri klinik, alasan tanpa kartu, catat manual klinik

1. Di **KLINIK › Catat Kunjungan (tap kartu)**, ketik nama atau NIS di kotak **Tidak bawa kartu? Cari nama / NIS**, lalu tekan **Cari**.
2. Pilih santrinya; pastikan orangnya benar (tanya nama dan kamar).
3. Isi **Tanpa kartu — alasan** (wajib), lengkapi kunjungan seperti biasa, lalu tekan **Simpan kunjungan**.

Kunjungan ditandai "tanpa kartu" di **Klinik Hari Ini** dan di detail kunjungan; keterangan ini tidak tampil di portal wali. Untuk tindak lanjut **Observasi di UKS**, portal wali menampilkan lama observasi sampai kunjungan ditandai selesai. Pencarian hanya menampilkan santri klinik yang menjadi hak Anda. Butuh hak Klinik Ikhwan/Akhwat (Buat) sesuai santrinya.
