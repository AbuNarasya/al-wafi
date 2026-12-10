<?php

namespace App\Services\Ise;

use App\Models\KartuSantri;
use App\Models\KirimanKartuIse;
use App\Models\Santri;
use App\Services\Modules\PenangguhanKartuService;
use Illuminate\Support\Facades\Http;

/**
 * KIRIM NOMOR KARTU ERP → ISE (10 Des 2026, keputusan user "Pilihan A"). ERP induk data kartu; absensi ISE tetap
 * memakai tap kartu, jadi nomor kartu yang dipasang/diganti/dibuka blokirnya di ERP didorong ke ISE lewat
 * POST /santri/wallet-number (kunci TULIS, dokumen ISE "API ERP Santri v1.0" 7 Des 2026).
 *
 *  • Sinkron KEADAAN per santri: yang dikirim selalu kartu AKTIF santri saat dikirim. Diantrekan saat kartu berubah,
 *    dikirim penjadwal tiap menit (`ise:kirim-kartu`) atau tombol "Kirim ulang" di Kartu Santri.
 *  • Saklar ISE_SINKRON: mati | uji (hanya santri bernama berawalan "UJI") | semua. ISE_SINKRON_COBA=true (bawaan)
 *    = dry_run: ISE hanya memeriksa, tak menulis — dimatikan user sesudah hasil pratinjau benar.
 *  • ISE menolak nomor kosong → kartu dicabut/diblokir TIDAK dikirim (status `dilewati`).
 *  • Santri yang sedang DITANGGUHKAN ditunda sampai penangguhannya berakhir: ISE menghukum dengan mengubah nomor kartu,
 *    kiriman ERP akan menimpa hukuman itu.
 *  • Identitas: id_erp (= santri.id) dulu, lalu nis. ISE membuang nol depan sendiri; ERP tetap menyimpan apa adanya.
 *  • Dipaksa lewat IPv4 (daftar izin IP ISE hanya IPv4 VPS — lihat HistoriIse).
 */
final class KirimKartuIse
{
    /** Gangguan sementara (jaringan, 429, 5xx) dicoba ulang sampai sekian kali, lalu `gagal`. */
    public const MAKS_PERCOBAAN = 12;

    public static function mode(): string
    {
        $m = (string) config('services.ise.sinkron');

        return in_array($m, ['uji', 'semua'], true) ? $m : 'mati';
    }

    public static function coba(): bool
    {
        return (bool) config('services.ise.sinkron_coba', true);
    }

    /** Santri ini masuk cakupan pengiriman? (mode uji: nama berawalan "UJI"). */
    public static function cakup(?Santri $santri): bool
    {
        return match (self::mode()) {
            'semua' => $santri !== null,
            'uji' => $santri !== null && str_starts_with(mb_strtoupper(trim((string) $santri->nama)), 'UJI'),
            default => false,
        };
    }

    /** Catat bahwa kartu santri berubah. null = di luar cakupan saklar (tak dicatat). */
    public function antrekan(int $idSantri, ?int $idPengguna = null): ?KirimanKartuIse
    {
        if (! self::cakup(Santri::find($idSantri))) {
            return null;
        }

        return KirimanKartuIse::updateOrCreate(['id_santri' => $idSantri], [
            'status' => 'menunggu', 'pesan' => null, 'kode_http' => null, 'percobaan' => 0,
            'diantrekan_pada' => now(), 'coba_lagi_pada' => null, 'diantrekan_oleh' => $idPengguna,
            'uid' => KartuSantri::where('id_santri', $idSantri)->where('status', 'aktif')->value('uid'),
        ]);
    }

    /** Penangguhan dicabut lebih awal → kiriman yang ditunda langsung boleh dikirim. */
    public static function lepasTunda(int $idSantri): void
    {
        KirimanKartuIse::where('id_santri', $idSantri)->where('status', 'menunggu')->update(['coba_lagi_pada' => null]);
    }

    /**
     * Kirim antrean yang sudah waktunya (penjadwal). Batas per putaran menjaga 60 permintaan/menit kunci tulis ISE.
     *
     * @return array{diproses:int, terkirim:int, gagal:int, menunggu:int, lewat:int, alasan:?string}
     */
    public function jalankan(int $batas = 30): array
    {
        $hasil = ['diproses' => 0, 'terkirim' => 0, 'gagal' => 0, 'menunggu' => 0, 'lewat' => 0, 'alasan' => null];
        if (self::mode() === 'mati') {
            $hasil['alasan'] = 'ISE_SINKRON mati';

            return $hasil;
        }
        if (! filled(config('services.ise.kunci_ubah'))) {
            $hasil['alasan'] = 'ISE_KUNCI_UBAH belum dipasang';

            return $hasil;
        }
        $antre = KirimanKartuIse::where('status', 'menunggu')
            ->where(fn ($w) => $w->whereNull('coba_lagi_pada')->orWhere('coba_lagi_pada', '<=', now()))
            ->orderBy('diantrekan_pada')->limit($batas)->get();
        foreach ($antre as $k) {
            $this->kirim($k);
            $hasil['diproses']++;
            $kunci = match ($k->status) { 'terkirim', 'pratinjau' => 'terkirim', 'gagal' => 'gagal', 'dilewati' => 'lewat', default => 'menunggu' };
            $hasil[$kunci]++;
        }

        return $hasil;
    }

    /** Kirim satu santri sekarang juga (tombol Kirim ulang). */
    public function kirimSekarang(int $idSantri, ?int $idPengguna): ?KirimanKartuIse
    {
        $k = $this->antrekan($idSantri, $idPengguna);
        if ($k === null) {
            return null;
        }
        if (! filled(config('services.ise.kunci_ubah'))) {
            $k->update(['pesan' => 'Kunci tulis ISE (ISE_KUNCI_UBAH) belum dipasang di server — akan dikirim begitu dipasang.']);

            return $k;
        }

        return $this->kirim($k);
    }

    public function kirim(KirimanKartuIse $k): KirimanKartuIse
    {
        $santri = Santri::find($k->id_santri);
        if (! self::cakup($santri)) {
            return $this->tandai($k, 'dilewati', 'Di luar cakupan saklar ISE_SINKRON ('.self::mode().').');
        }
        $uid = KartuSantri::where('id_santri', $santri->id)->where('status', 'aktif')->value('uid');
        if ($uid === null) {
            return $this->tandai($k, 'dilewati', 'Santri tak punya kartu aktif. ISE tak menerima nomor kosong — kartu lama tetap tercatat di ISE sampai diganti.', uid: null);
        }
        if ($p = PenangguhanKartuService::berlaku($santri->id)) {
            $k->update(['uid' => $uid, 'coba_lagi_pada' => $p->sampai,
                'pesan' => 'Ditunda: kartu sedang ditangguhkan sampai '.PenangguhanKartuService::waktu($p->sampai->timezone('Asia/Jakarta')).' (supaya hukuman di ISE tak tertimpa).']);

            return $k;
        }

        $muatan = array_filter(['id_erp' => $santri->id, 'nis' => $santri->nis, 'new_wallet_number' => $uid], fn ($v) => filled($v));
        $muatan['dry_run'] = self::coba();
        try {
            $jawab = Http::withHeaders(['X-Api-Key' => (string) config('services.ise.kunci_ubah')])
                ->acceptJson()->asJson()->timeout(15)->connectTimeout(5)
                ->withOptions(['curl' => [CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4]])
                ->post(rtrim((string) config('services.ise.url'), '/').'/santri/wallet-number', $muatan);
        } catch (\Throwable $e) {
            return $this->ulangNanti($k, $uid, null, 'ISE tak terjangkau: '.mb_substr($e->getMessage(), 0, 200));
        }

        $kode = $jawab->status();
        $isi = $jawab->json();
        $pesan = is_array($isi) ? trim((string) ($isi['message'] ?? '')) : '';
        if ($jawab->successful() && is_array($isi) && ($isi['success'] ?? false) === true) {
            if (self::coba()) {
                $esi = $isi['data']['esi'] ?? [];
                $ringkas = is_array($esi) ? 'nomor di ISE sekarang '.($esi['old'] ?? '—').', akan menjadi '.($esi['new'] ?? '—')
                    .(($isi['data']['unchanged'] ?? false) ? ' (sudah sama)' : '') : '';

                return $this->tandai($k, 'pratinjau', trim('Pratinjau (dry_run, tidak ditulis): '.$ringkas), $kode, $uid);
            }

            return $this->tandai($k, 'terkirim', $pesan !== '' ? $pesan : 'Diterima ISE.', $kode, $uid);
        }
        if ($kode === 429 || $kode >= 500) {
            return $this->ulangNanti($k, $uid, $kode, "ISE menjawab {$kode}".($pesan !== '' ? ": {$pesan}" : '').'.');
        }

        return $this->tandai($k, 'gagal', self::jelaskan($kode, $pesan), $kode, $uid);
    }

    /** Pesan untuk staf: arti kode ISE + pesan aslinya. */
    public static function jelaskan(int $kode, string $pesan): string
    {
        $arti = match ($kode) {
            401 => 'Kunci tulis ISE ditolak (401) — periksa ISE_KUNCI_UBAH.',
            403 => 'IP server ditolak ISE (403).',
            404 => 'Santri tidak ditemukan di ISE (id_erp/NIS tak dikenal).',
            409 => 'Nomor kartu sudah dipakai santri/akun lain di ISE, atau dompet lama santri tak ada di ISE. Bereskan di ISE, lalu Kirim ulang.',
            422 => 'ISE menolak data (identitas kosong atau nomor tidak valid).',
            default => "ISE menjawab {$kode}.",
        };

        return $pesan !== '' ? "{$arti} Pesan ISE: {$pesan}" : $arti;
    }

    private function ulangNanti(KirimanKartuIse $k, string $uid, ?int $kode, string $pesan): KirimanKartuIse
    {
        $ke = $k->percobaan + 1;
        if ($ke >= self::MAKS_PERCOBAAN) {
            $k->percobaan = $ke;

            return $this->tandai($k, 'gagal', "{$pesan} Sudah dicoba {$ke} kali.", $kode, $uid);
        }
        $k->update(['uid' => $uid, 'kode_http' => $kode, 'percobaan' => $ke, 'pesan' => "{$pesan} Dicoba ulang otomatis.",
            'coba_lagi_pada' => now()->addMinutes(min(5 * $ke, 60))]);

        return $k;
    }

    private function tandai(KirimanKartuIse $k, string $status, string $pesan, ?int $kode = null, ?string $uid = '-'): KirimanKartuIse
    {
        $k->update(array_merge(['status' => $status, 'pesan' => mb_substr($pesan, 0, 1000), 'kode_http' => $kode,
            'coba_lagi_pada' => null, 'percobaan' => $k->percobaan],
            in_array($status, ['terkirim', 'pratinjau'], true) ? ['dikirim_pada' => now()] : [],
            $uid !== '-' ? ['uid' => $uid] : []));

        return $k;
    }
}
