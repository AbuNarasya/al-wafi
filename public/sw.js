/**
 * Pekerja layanan AL Wafi — LINGKUPNYA SENGAJA SEMPIT.
 *
 * Yang disimpan HANYA aset statis hasil build (`/build/…`, nama berkasnya sudah
 * mengandung hash sehingga isinya tak pernah berubah) dan satu halaman
 * "tidak ada koneksi".
 *
 * Halaman ber-SESI TIDAK PERNAH DISIMPAN, dan itu keputusan yang disengaja:
 * halaman tersimpan bisa menampilkan data milik pengguna yang login sebelumnya,
 * atau angka keuangan basi yang tampak mutakhir. Untuk aplikasi kas & tagihan,
 * salah satu dari keduanya lebih berbahaya daripada layar "tidak ada koneksi".
 *
 * Jadi tidak ada mode luring untuk data. Servernya memang menyala terus; yang
 * diberikan pekerja layanan ini cuma dua: aplikasi terbuka layar penuh dari
 * layar utama, dan aset yang tak perlu diunduh ulang tiap kali.
 *
 * Mematikannya: setel env PWA_AKTIF=false lalu deploy. Halaman akan mencabut
 * pendaftaran pekerja layanan ini sendiri saat dimuat (lihat app.js).
 */
// Naikkan nomornya setiap kali isi `/ikon/` diganti: `activate` membuang semua
// simpanan bernama lain, dan itu satu-satunya cara memaksa perangkat yang sudah
// terlanjur menyimpan lambang lama untuk mengambilnya lagi SEKETIKA.
//
// v3 — penangan `push` & `notificationclick` ditambahkan. Menaikkan nomornya di
// sini BUKAN soal cache: berkas ini sendiri baru benar-benar menggantikan yang
// lama setelah `activate`, dan tanpa itu perangkat yang sudah memasang v2 akan
// terus memakai pekerja layanan tanpa penangan push — mendaftar langganan pun
// berhasil, tetapi notifikasinya tak pernah muncul di mana pun.
//
// v4 — getaran pada notifikasi.
// v5 — kegagalan menyimpan halaman luring tak lagi membatalkan pemasangan.
// v6 — ikon diganti logo LENGKAP dengan tulisan "AL WAFI ERP" (permintaan user
//      15 Okt 2026): ikon-any-* untuk layar pembuka, ikon-* maskable dengan
//      lambang+tulisan di dalam lingkaran aman 80%.
// v7 — halaman luring tanpa nama aplikasi (dipakai instans Al Wafi & Wafi Mart),
//      lambangnya gambar latar sehingga tak tampil sebagai gambar rusak (20 Okt 2026).
//
// ⚠️ TIAP KENAIKAN NOMOR MEMAKSA SETIAP PERANGKAT MEMASANG ULANG pekerja
// layanannya, dan sampai itu terjadi ia masih menjalankan versi lama. Untuk dua
// perangkat ongkosnya tak terasa; untuk dua puluh, tiap kenaikan berarti dua
// puluh orang yang notifikasinya tertinggal sampai aplikasinya ditutup total.
// Jadi kumpulkan perubahan `sw.js` dan naikkan nomornya sekali, bukan sekali
// per perubahan kecil.
const VERSI = 'alwafi-v9';
const LURING = '/luring.html';
// Ikon notifikasi bawaan per instans (21 Des 2026): Wafi Mart memakai logonya sendiri.
const IKON_BAWAAN = self.location.hostname.includes('wafimart') ? '/ikon-wafimart/ikon-any-192.png' : '/ikon/ikon-192.png';

self.addEventListener('install', (e) => {
    // Menyimpan halaman luring BOLEH GAGAL tanpa membatalkan pemasangan.
    //
    // Versi sebelumnya merangkai keduanya: `c.add(LURING)` yang gagal — jaringan
    // putus sesaat, berkasnya sempat 404, apa pun — membuat SELURUH pemasangan
    // gagal, sehingga perangkat tetap memakai pekerja layanan LAMA. Pada v2 itu
    // cuma berarti tak ada halaman luring. Sejak v3 akibatnya jauh lebih besar:
    // penangan `push` ikut tak pernah terpasang, dan gejalanya menyesatkan —
    // langganan berhasil, pengiriman dilaporkan sukses, tetapi yang muncul di
    // ponsel adalah notifikasi cadangan Chrome "This site has been updated in
    // the background".
    //
    // Menyimpan halaman luring adalah kemewahan; memasang penangan push tidak.
    e.waitUntil(
        caches.open(VERSI)
            .then((c) => c.add(LURING))
            .catch(() => {})
            .then(() => self.skipWaiting()),
    );
});

self.addEventListener('activate', (e) => {
    e.waitUntil(
        caches.keys()
            .then((nama) => Promise.all(nama.filter((n) => n !== VERSI).map((n) => caches.delete(n))))
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (e) => {
    const req = e.request;

    // Hanya GET. POST (simpan, hapus, login) tak pernah disentuh — mencegatnya
    // berisiko menggandakan transaksi keuangan.
    if (req.method !== 'GET') return;

    const url = new URL(req.url);
    if (url.origin !== self.location.origin) return;

    // Aset build: isi tetap selamanya (nama berkas ber-hash) → ambil dari
    // simpanan lebih dulu, unduh sekali lalu simpan.
    if (url.pathname.startsWith('/build/')) {
        e.respondWith(
            caches.match(req).then((tersimpan) => tersimpan || fetch(req).then((res) => {
                if (res.ok) {
                    const salinan = res.clone();
                    caches.open(VERSI).then((c) => c.put(req, salinan));
                }

                return res;
            })),
        );

        return;
    }

    // IKON — sengaja TIDAK disamakan dengan aset build. Namanya tetap
    // (`/ikon/ikon-192.png`) walau gambarnya diganti, jadi menyimpannya
    // selamanya berarti lambang lama menempel di dialog "tambahkan ke layar
    // utama" sampai pemakainya mencopot aplikasinya sendiri.
    //
    // Sajikan yang tersimpan supaya tetap cepat dan tetap ada saat luring, TAPI
    // selalu unduh ulang di latar untuk pemakaian berikutnya.
    if (url.pathname.startsWith('/ikon/') || url.pathname.startsWith('/ikon-wafimart/')) {
        e.respondWith(
            caches.open(VERSI).then((c) => c.match(req).then((tersimpan) => {
                const segar = fetch(req).then((res) => {
                    if (res.ok) {
                        c.put(req, res.clone());
                    }

                    return res;
                }).catch(() => tersimpan);

                return tersimpan || segar;
            })),
        );

        return;
    }

    // Sisanya SELALU dari jaringan. Bila gagal dan yang diminta adalah sebuah
    // halaman, barulah layar "tidak ada koneksi" ditampilkan.
    if (req.mode === 'navigate') {
        e.respondWith(fetch(req).catch(() => caches.match(LURING)));
    }
});

/* ══════════════════════════════════════════════════════════════════════
   PUSH NOTIFICATION

   Hanya notifikasi berjenis TUGAS yang sampai ke sini — penyaringannya di
   server (PushService), bukan di berkas ini. Pekerja layanan tak tahu apa-apa
   soal aturan itu, dan memang tak perlu tahu.
   ══════════════════════════════════════════════════════════════════════ */

self.addEventListener('push', (e) => {
    // Muatan yang tak bisa dibaca TETAP dimunculkan sebagai notifikasi kosong,
    // bukan diabaikan: sebagian peramban MENCABUT izin push dari aplikasi yang
    // menerima pesan lalu tidak menampilkan apa pun.
    let d = { judul: 'Al Wafi ERP', pesan: 'Ada tugas baru menunggu.', tautan: '/', tag: 'alwafi' };
    try {
        if (e.data) d = Object.assign(d, e.data.json());
    } catch (_) { /* biarkan nilai bawaan */ }

    // ANGKA DI IKON APLIKASI (12 Nov 2026): muatan membawa `angka` = angka lonceng (staf) / kabar belum dibaca
    // (wali). Hanya peramban yang mendukung Badging API & aplikasi terpasang; selain itu diabaikan diam-diam.
    const angka = Number.isInteger(d.angka) ? d.angka : null;
    const lencana = angka === null || ! ('setAppBadge' in self.navigator)
        ? Promise.resolve()
        : (angka > 0 ? self.navigator.setAppBadge(angka) : self.navigator.clearAppBadge()).catch(() => {});

    e.waitUntil(Promise.all([lencana, self.registration.showNotification(d.judul, {
        body: d.pesan,
        // Ikon dari muatan bila ada — push wali membawa ikon SANAD Wali (10 Nov 2026); staf tetap ikon ERP.
        icon: d.ikon || IKON_BAWAAN,
        badge: d.ikon || IKON_BAWAAN,
        // Notifikasi untuk dokumen yang sama saling MENGGANTI, tidak menumpuk:
        // dokumen yang statusnya berubah tiga kali tak perlu jadi tiga baris.
        tag: d.tag,
        renotify: true,
        // BUNYI MAUPUN GETAR TIDAK DITENTUKAN DI SINI. Sejak Android 8, setelan
        // saluran notifikasi MENGALAHKAN permintaan aplikasi: saluran yang
        // disetel senyap mengabaikan `vibrate` ini begitu saja, dan aplikasi
        // tak punya cara menaikkannya — hanya pengguna, lewat Setelan.
        //
        // Jadi baris ini bukan jaminan, melainkan permintaan yang dihormati
        // hanya bila salurannya mengizinkan. Diabaikan diam-diam di iOS dan di
        // desktop; tak ada ruginya di sana.
        vibrate: [200, 100, 200],
        // Nilai bawaannya memang false. Disebut eksplisit supaya tak ada
        // peramban yang menebak lain.
        silent: false,
        data: { tautan: d.tautan },
    })]));
});

self.addEventListener('notificationclick', (e) => {
    e.notification.close();
    const tujuan = (e.notification.data && e.notification.data.tautan) || '/';

    // Kalau aplikasinya sudah terbuka di suatu tempat, JANGAN buka jendela baru
    // — arahkan yang sudah ada. Staf yang menekan lima notifikasi tak boleh
    // berakhir dengan lima tab aplikasi yang sama.
    e.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((daftar) => {
            for (const c of daftar) {
                if ('focus' in c) return c.navigate(tujuan).then(() => c.focus()).catch(() => c.focus());
            }

            return self.clients.openWindow(tujuan);
        }),
    );
});
