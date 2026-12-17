<?php

namespace App\Services\Modules;

use App\Exceptions\AppException;
use App\Models\KunjunganKlinik;
use App\Models\Santri;
use App\Models\TagihanSantri;
use App\Services\Ledger\DocNumber;
use App\Services\PortalWali\KabarWali;
use App\Support\Teks;
use Illuminate\Support\Facades\DB;

/**
 * KLINIK (keputusan user 21 Okt 2026) — catatan kunjungan santri.
 *
 *  • Tindak lanjut "dirawat" membiarkan kunjungan TERBUKA sampai petugas menyelesaikannya; selain itu
 *    langsung selesai.
 *  • Wali dikabari SETIAP kunjungan (dan saat rawat selesai) — kategori push "kesehatan", bisa dimatikan wali.
 *  • Obat dari daftar Persediaan Obat mengurangi stok (PersediaanObatService, 17 Des 2026); obat lain/bawaan santri
 *    dicatat saja. Tindak lanjut "dirawat" tampil sebagai "Observasi di UKS".
 *  • Biaya: tagihan LAIN-LAIN lewat TagihanLainService (periode = nomor kunjungan → satu tagihan per kunjungan).
 */
class KlinikService
{
    /** @param list<array{id_obat?:int|string|null, nama:?string, dosis:?string, jumlah:?string}> $obat */
    public function catat(array $d, array $obat, int $idPengguna): KunjunganKlinik
    {
        $santri = Santri::find($d['id_santri']) ?? throw new AppException(404, 'Santri tidak ditemukan.');
        if ($santri->status !== 'aktif') {
            throw new AppException(422, "{$santri->nama} bukan santri aktif.");
        }
        if ($d['tindak_lanjut'] === 'dirujuk' && trim((string) ($d['rujukan_ke'] ?? '')) === '') {
            throw new AppException(422, 'Sebutkan rumah sakit / fasilitas rujukannya.');
        }

        $k = DB::transaction(function () use ($d, $obat, $idPengguna, $santri) {
            $datang = $d['datang_pada'] ?? now();
            $base = DocNumber::docBase('KLN', now());
            $dirawat = $d['tindak_lanjut'] === 'dirawat';
            $k = KunjunganKlinik::create([
                'nomor' => DocNumber::nextDocNumber($base, KunjunganKlinik::where('nomor', 'like', $base.'%')->orderByDesc('nomor')->value('nomor')),
                'id_santri' => $santri->id, 'datang_pada' => $datang, 'keluhan' => trim($d['keluhan']),
                'suhu' => $d['suhu'] ?? null, 'tensi' => $d['tensi'] ?? null, 'nadi' => $d['nadi'] ?? null, 'berat' => $d['berat'] ?? null,
                'pemeriksaan' => $d['pemeriksaan'] ?? null, 'tindakan' => $d['tindakan'] ?? null,
                'tindak_lanjut' => $d['tindak_lanjut'], 'rujukan_ke' => $d['rujukan_ke'] ?? null,
                'status' => $dirawat ? 'dirawat' : 'selesai', 'selesai_pada' => $dirawat ? null : now(),
                'dicatat_oleh' => $idPengguna,
                // Tanpa kartu (cara B, 15 Des 2026): ditandai + alasan, untuk jejak audit.
                'cara_identifikasi' => ($d['cara_identifikasi'] ?? 'kartu') === 'manual' ? 'manual' : 'kartu',
                'alasan_tanpa_kartu' => ($d['cara_identifikasi'] ?? 'kartu') === 'manual' ? trim((string) ($d['alasan_tanpa_kartu'] ?? '')) : null,
            ]);
            $persediaan = new PersediaanObatService;
            // Stok diambil dari klinik santri: putra → Klinik Ikhwan, putri → Klinik Akhwat.
            $klinik = \App\Support\BagianKlinik::dariJk($santri->jenis_kelamin);
            // Urutan baris mengikuti formulir: hasil validasi bisa menyusun ulang kunci (baris tanpa isian tertentu jadi
            // tersisip belakangan), jadi urutkan menurut indeksnya.
            ksort($obat);
            foreach ($obat as $o) {
                $idObat = (int) ($o['id_obat'] ?? 0);
                if ($idObat > 0) {
                    // Dari persediaan: jumlah wajib bilangan bulat, stok berkurang (ditolak bila tak cukup → seluruh kunjungan batal).
                    $jumlah = trim((string) ($o['jumlah'] ?? ''));
                    if (! ctype_digit($jumlah) || (int) $jumlah <= 0) {
                        throw new AppException(422, 'Jumlah obat dari persediaan harus angka bulat lebih dari nol.');
                    }
                    if ($klinik === null) {
                        throw new AppException(422, 'Jenis kelamin santri belum diisi, jadi stok klinik mana yang dipakai belum jelas.');
                    }
                    $m = $persediaan->keluarSantri($idObat, $klinik, (int) $jumlah, $k->id, $idPengguna);
                    $k->obat()->create(['id_obat' => $idObat, 'nama' => $m->obat->nama, 'dosis' => $o['dosis'] ?? null,
                        'jumlah' => $jumlah.' '.$m->obat->satuan]);
                } elseif (trim((string) ($o['nama'] ?? '')) !== '') {
                    // Obat lain / bawaan santri: dicatat saja, tidak menyentuh stok.
                    $k->obat()->create(['nama' => trim($o['nama']), 'dosis' => $o['dosis'] ?? null, 'jumlah' => $o['jumlah'] ?? null]);
                }
            }

            return $k;
        });

        $this->kabari($k, Teks::k(':nama ke klinik', ['nama' => $santri->nama]), $this->ringkasTeks($k));

        return $k;
    }

    public function selesaikan(KunjunganKlinik $k, ?string $catatan, int $idPengguna): void
    {
        if ($k->status !== 'dirawat') {
            throw new AppException(422, 'Kunjungan ini sudah selesai.');
        }
        $k->update(['status' => 'selesai', 'selesai_pada' => now(), 'catatan_selesai' => $catatan ?: null, 'diselesaikan_oleh' => $idPengguna]);
        $this->kabari($k, Teks::k(':nama selesai observasi di UKS', ['nama' => $k->santri->nama]), $catatan
            ? Teks::k('Sudah kembali ke asrama. Catatan: :catatan', ['catatan' => $catatan])
            : Teks::k('Sudah kembali ke asrama.'));
    }

    /** Tagihan lain-lain ke wali atas kunjungan ini (obat khusus, rujukan, dll). */
    public function terbitkanTagihan(KunjunganKlinik $k, string $kodeJenis, string|int|float $nominal, ?string $keterangan, int $idPengguna): TagihanSantri
    {
        if ($k->id_tagihan) {
            throw new AppException(422, 'Kunjungan ini sudah punya tagihan.');
        }
        (new TagihanLainService)->terbitkan([
            'kode_jenis' => $kodeJenis, 'nominal' => $nominal, 'id_santri' => [$k->id_santri],
            'tanggal' => now()->toDateString(), 'periode' => $k->nomor,
            'keterangan' => trim('Klinik '.$k->nomor.($keterangan ? " — {$keterangan}" : '')),
        ], $idPengguna);
        $t = TagihanSantri::where('id_santri', $k->id_santri)->where('kode_jenis', $kodeJenis)->where('periode', $k->nomor)->latest('id')->first()
            ?? throw new AppException(422, 'Tagihan tidak terbit — periksa jenis biayanya (harus Lain-lain & aktif).');
        $k->update(['id_tagihan' => $t->id]);

        return $t;
    }

    public function ringkas(KunjunganKlinik $k): string
    {
        return (string) $this->ringkasTeks($k);
    }

    /** Ringkasan kunjungan untuk kabar wali — diterjemahkan per penerima (portal tiga bahasa). */
    public function ringkasTeks(KunjunganKlinik $k): Teks
    {
        $vital = match (true) {
            $k->suhu && $k->tensi => Teks::k('suhu :suhu°C, tensi :tensi', ['suhu' => $k->suhu, 'tensi' => $k->tensi]),
            (bool) $k->suhu => Teks::k('suhu :suhu°C', ['suhu' => $k->suhu]),
            (bool) $k->tensi => Teks::k('tensi :tensi', ['tensi' => $k->tensi]),
            default => null,
        };
        $tindak = $k->rujukan_ke
            ? Teks::k(':tindak (:rujukan)', ['tindak' => Teks::k($k->labelTindakLanjut()), 'rujukan' => $k->rujukan_ke])
            : Teks::k($k->labelTindakLanjut());
        $isian = ['jam' => $k->datang_pada->timezone('Asia/Jakarta')->format('H:i'), 'keluhan' => $k->keluhan, 'tindak' => $tindak];

        return $vital
            ? Teks::k(':jam — :keluhan (:vital). Tindak lanjut: :tindak.', $isian + ['vital' => $vital])
            : Teks::k(':jam — :keluhan. Tindak lanjut: :tindak.', $isian);
    }

    private function kabari(KunjunganKlinik $k, string|Teks $judul, string|Teks $pesan): void
    {
        $k->loadMissing('santri.wali');
        KabarWali::keKeluarga($k->santri?->wali, ['judul' => $judul, 'pesan' => $pesan, 'jenis' => 'klinik',
            'ref_jenis' => 'KunjunganKlinik', 'ref_id' => (string) $k->id, 'id_santri' => $k->id_santri]);
    }
}
