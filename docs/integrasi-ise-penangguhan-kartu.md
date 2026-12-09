# Integrasi ISE → ERP Al Wafi: Penangguhan Kartu (hukuman spam tap)

Dokumen ini untuk **pengembang ISE**. Sejak kartu RFID santri dikelola ERP, hukuman *spam tap* tidak lagi
dijalankan dengan **mengubah nomor kartu**. ISE cukup **melapor** ke ERP; ERP yang menangguhkan kartu.

## 1. Ringkasan aturan

| | |
|---|---|
| Siapa mendeteksi spam | **ISE** (mesin absensi kartu & face recognition) |
| Aturan spam | **5 kali tap berturut-turut, jeda antar-tap paling lama 2 detik**. Jeda > 2 detik mengulang hitungan. |
| Yang dilakukan ISE | Kirim **satu laporan** per rangkaian spam ke ERP (§3) |
| Yang dilakukan ERP | Menangguhkan kartu santri selama **lama bawaan** (diatur pesantren di ERP, mis. 4 jam / 24 jam) |
| Yang ditolak selama penangguhan | Diatur pesantren di ERP (bawaan: **belanja Wafi Mart, jajan kantin, tarik tunai**). **Absensi tetap jalan.** |
| Berakhirnya | **Otomatis** saat waktunya habis — tak perlu kiriman apa pun dari ISE |

### Yang HARUS dihentikan di ISE

- **Jangan lagi mengubah `rfid_number`** (mis. membungkusnya dengan `696…969`) untuk menghukum santri.
  Nomor kartu harus selalu nomor asli. Nomor yang diubah membuat kartu santri tak dikenali **selamanya**
  setelah data kartu dipindah ke ERP.
- Mesin absen **tetap menerima** kartu santri yang sedang ditangguhkan (kebijakan pesantren saat ini:
  hukuman hanya untuk jajan).

## 2. Alamat & keamanan

| | |
|---|---|
| Produksi | `https://erp.al-wafi.sch.id/api/ise/v1/…` |
| Uji | `https://uji.erp.al-wafi.sch.id/api/ise/v1/…` |
| Autentikasi | Header `Authorization: Bearer <TOKEN>` — **token yang sama** dengan kiriman absensi asrama |
| Format | `Content-Type: application/json`, UTF-8 |

## 3. Laporan spam — `POST /api/ise/v1/kartu/tangguhkan`

```json
{
  "id": "spam-20261209-0759-812",
  "id_erp": 812,
  "nis": "2425010541",
  "waktu": "2026-12-09T07:59:40+07:00",
  "alasan": "5 tap dalam 7 detik di Terminal Masjid NI"
}
```

| Kolom | Wajib | Keterangan |
|---|---|---|
| `id` | **ya** | Nomor **unik** kejadian spam di ISE (≤ 100 karakter). Mengirim `id` yang sama lagi **aman** — tidak membuat penangguhan ganda. |
| `id_erp` | disarankan | ID santri di ERP (diutamakan). |
| `nis` | bila `id_erp` kosong | NIS santri, cadangan pencocokan. |
| `waktu` | tidak | Waktu tap terakhir, ISO-8601 dengan zona waktu. Ditampilkan sebagai alasan. |
| `alasan` | tidak | Keterangan tambahan (≤ 400 karakter), mis. nama terminal & jumlah tap. |

ISE **tidak mengirim lama hukuman** — ERP memakai lama bawaan yang diatur pesantren.

### Balasan

`201 Created` — penangguhan baru:

```json
{ "status": "ditangguhkan", "id_penangguhan": 15, "id_erp": 812, "nama": "AHMAD …",
  "mulai": "2026-12-09T08:00:02+07:00", "sampai": "2026-12-10T08:00:02+07:00" }
```

`200 OK` dengan `"status": "sudah_ditangguhkan"` — santri masih menjalani hukuman (atau `id` sama dikirim ulang).
Penangguhan yang berjalan **tidak diperpanjang**.

| Kode | Arti | Tindakan ISE |
|---|---|---|
| 201 / 200 | Diterima | — |
| 401 | Token salah | Periksa token |
| 404 | Santri tak ditemukan (`id_erp` / `nis`) — atau pintu belum diaktifkan | Periksa data santri |
| 409 | `id` sudah dipakai untuk santri lain | Pakai `id` unik |
| 422 | `id` kosong / format salah | Perbaiki isi |
| 429 / 5xx / gagal jaringan | Sementara | **Kirim ulang** dengan `id` yang sama (jeda 1 mnt, 5 mnt, 15 mnt, …) |

## 4. Daftar yang sedang ditangguhkan — `GET /api/ise/v1/kartu/penangguhan`

Untuk keperluan nanti, bila pesantren memutuskan **absensi ikut ditolak** selama penangguhan.

```json
{ "berlaku_untuk_absensi": false,
  "data": [ { "id_erp": 812, "nis": "2425010541", "nama": "AHMAD …",
              "mulai": "2026-12-09T08:00:02+07:00", "sampai": "2026-12-10T08:00:02+07:00" } ] }
```

Selama `berlaku_untuk_absensi` = `false`, mesin absen **tidak perlu** membaca daftar ini.

## 5. Contoh `curl` (uji)

```bash
curl -X POST https://uji.erp.al-wafi.sch.id/api/ise/v1/kartu/tangguhkan \
  -H "Authorization: Bearer <TOKEN-UJI>" -H "Content-Type: application/json" \
  -d '{"id":"uji-spam-1","nis":"UJI0001","alasan":"uji coba"}'
```

## 6. Di sisi ERP

- Petugas kasir/kantin melihat pesan *"Kartu … sedang DITANGGUHKAN sampai …"*.
- Staf bisa menangguhkan manual, **mengubah lama**, atau **mencabut** lebih awal (menu Kartu Santri → Penangguhan).
- Wali melihat keterangan penangguhan di portal (menu anak → Kartu belanja).
- Hukuman melekat pada **santri**: mengganti kartu tidak menghapus penangguhan.
