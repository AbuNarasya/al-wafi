# API ERP Al Wafi untuk ISE: Data Wali Santri (walsan)

Dokumen ini untuk **pengembang ISE**. Gunanya satu: mencocokkan **saldo dompet wali MyWafi** dengan wali di ERP
sebelum saldonya dipindah. API ini **hanya membaca**; tidak ada data yang bisa diubah.

## 1. Alamat & keamanan

| | |
|---|---|
| Produksi | `GET https://erp.al-wafi.sch.id/api/ise/v1/walsan` |
| Uji | `GET https://uji.erp.al-wafi.sch.id/api/ise/v1/walsan` |
| Autentikasi | Header `Authorization: Bearer <KUNCI-WALSAN>` — **berbeda** dari token absensi asrama |
| Batas | 60 permintaan per menit |

Kunci hanya diterima lewat header, tidak lewat alamat (`?api_key=`). Kunci uji dan produksi berbeda.

## 2. Parameter

| Parameter | Wajib | Bawaan | Keterangan |
|---|---|---|---|
| `page` | tidak | 1 | Halaman |
| `per_page` | tidak | 100 | Baris per halaman, paling banyak 1000 |

Ambil semua data: mulai dari `page=1`, naikkan sampai `meta.last_page`. Urutannya tetap menurut `id_wali`.

```bash
curl -H "Authorization: Bearer <KUNCI-WALSAN>" \
  "https://erp.al-wafi.sch.id/api/ise/v1/walsan?per_page=1000&page=1"
```

## 3. Balasan

```json
{
  "data": [
    {
      "id_wali": 215,
      "nama": "CONTOH WALI",
      "anak": [
        { "id_erp": 812, "nis": "2425010541", "nama": "CONTOH ANAK SATU" },
        { "id_erp": 977, "nis": null, "nama": "CONTOH ANAK DUA" }
      ]
    }
  ],
  "meta": { "current_page": 1, "per_page": 1000, "total": 1, "last_page": 1 }
}
```

| Kolom | Keterangan |
|---|---|
| `id_wali` | ID wali di ERP, tetap. **Satu ID = satu keluarga**, bukan satu orang. |
| `nama` | Nama **kontak utama** keluarga: bisa ayah, ibu, atau wali. |
| `anak[].id_erp` | ID santri di ERP, sama dengan `id_erp` yang sudah disimpan ISE. |
| `anak[].nis` | NIS yang berlaku sekarang; bisa kosong. NIS berganti saat naik jenjang. |
| `anak[].nama` | Nama santri. |

Yang dikirim: keluarga dengan anak berstatus aktif, alumni, atau keluar. Calon santri tidak ikut.

## 4. Cara mencocokkan

1. Cocokkan lewat **`anak[].id_erp`**, bukan nama wali. Nama di MyWafi bisa ayah, sedangkan di ERP ibu.
2. Bila ayah dan ibu punya dompet MyWafi sendiri-sendiri, keduanya menuju **`id_wali` yang sama**.
3. Dompet yang anaknya kosong, atau anak-anaknya menunjuk lebih dari satu `id_wali`, jangan ditebak: laporkan.

Hasil yang diharapkan ERP, satu baris per dompet: `id_wali`, nomor wallet, nama di MyWafi, `id_erp` anak, saldo,
dan waktu saldo diambil.

## 5. Kode balasan

| HTTP | Arti |
|---|---|
| 200 | Berhasil |
| 401 | Kunci tidak sah |
| 403 | Alamat IP pengirim tidak diizinkan |
| 404 | API belum diaktifkan |
| 422 | Parameter tidak sah |
| 429 | Terlalu banyak permintaan, tunggu satu menit |

## 6. Pemasangan kunci (pengelola ERP, di server)

```bash
bash /var/www/erp/deploy/kunci-walsan-ise.sh erp buat <IP-server-ISE>   # buat/ganti kunci, tampil SEKALI
bash /var/www/erp/deploy/kunci-walsan-ise.sh erp cabut                  # matikan API sesudah migrasi selesai
```

Serahkan kunci lewat jalur pribadi, bukan grup chat dan bukan di dalam dokumen. **Cabut kuncinya begitu migrasi saldo selesai.**
