<?php

namespace App\Services\Ppsb;

use App\Exceptions\AppException;
use App\Models\Santri;
use App\Models\TagihanSantri;
use App\Models\TahunAjaran;
use App\Services\Modules\KoreksiTagihanService;
use App\Services\Modules\TarifService;
use App\Support\Audit\Jejak;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Tarif INDENT per santri & per jenis biaya (21 Des 2026, tabel `tarif_khusus_santri`). Petugas PPSB memilih T.A
 * yang tarifnya dipakai untuk registrasi, uang pangkal, perlengkapan, dan SPP. Berlaku HANYA bila tagihannya untuk
 * T.A MASUK santri (SPP = tahun pertama saja); kenaikan jenjang & tahun berikutnya kembali ke tarif yang berlaku.
 */
class TarifIndent
{
    public const PERILAKU = ['registrasi' => 'Registrasi', 'uang_pangkal' => 'Uang Pangkal', 'perlengkapan' => 'Perlengkapan', 'spp' => 'SPP (tahun pertama)'];

    /** @return array<string,string> perilaku => T.A tarif */
    public static function untuk(int $idSantri): array
    {
        return DB::table('tarif_khusus_santri')->where('id_santri', $idSantri)->pluck('tahun_ajaran_tarif', 'perilaku')->all();
    }

    /** @param  list<int>  $ids  @return array<int,string>  id_santri => T.A tarif */
    public static function massal(array $ids, string $perilaku): array
    {
        return $ids === [] ? [] : DB::table('tarif_khusus_santri')->whereIn('id_santri', $ids)->where('perilaku', $perilaku)
            ->pluck('tahun_ajaran_tarif', 'id_santri')->map(fn ($v) => (string) $v)->all();
    }

    /**
     * T.A yang tarifnya dipakai untuk menagih $perilaku pada T.A $taTagihan. Tanpa pilihan khusus, atau tagihannya
     * bukan untuk T.A masuk santri = $taTagihan apa adanya.
     */
    public static function ta(Santri $santri, string $perilaku, ?string $taTagihan, ?string $khusus = null): ?string
    {
        if (! isset(self::PERILAKU[$perilaku]) || $taTagihan === null || $taTagihan !== (string) $santri->tahun_ajaran) {
            return $taTagihan;
        }
        $khusus ??= DB::table('tarif_khusus_santri')->where('id_santri', $santri->id)->where('perilaku', $perilaku)->value('tahun_ajaran_tarif');

        return $khusus ?: $taTagihan;
    }

    /**
     * Simpan pilihan petugas. `null`/'' = tarif normal. Tagihan REGISTRASI yang belum dibayar sepeser pun ikut
     * dihitung ulang lewat Koreksi Tagihan (registrasi terbit otomatis saat mendaftar, sebelum petugas sempat memilih).
     *
     * @param  array<string,?string>  $pilihan
     * @return list<string> catatan untuk petugas
     */
    public static function simpan(Santri $santri, array $pilihan, int $idPengguna): array
    {
        $lama = self::untuk($santri->id);
        $berubah = [];
        foreach (self::PERILAKU as $perilaku => $label) {
            if (! array_key_exists($perilaku, $pilihan)) {
                continue;
            }
            $ta = trim((string) $pilihan[$perilaku]) ?: null;
            if ($ta !== null) {
                if (! TahunAjaran::where('kode', $ta)->exists()) {
                    throw new AppException(422, "Tahun ajaran {$ta} tidak dikenal.");
                }
                if (strcmp($ta, (string) $santri->tahun_ajaran) >= 0) {
                    $ta = null; // sama dengan / sesudah T.A masuk = tarif normal
                }
            }
            if ($ta !== ($lama[$perilaku] ?? null)) {
                $berubah[$perilaku] = $ta;
            }
        }
        if ($berubah === []) {
            return [];
        }

        $catatan = [];
        DB::transaction(function () use ($santri, $berubah, $idPengguna, &$catatan) {
            foreach ($berubah as $perilaku => $ta) {
                if ($ta === null) {
                    DB::table('tarif_khusus_santri')->where('id_santri', $santri->id)->where('perilaku', $perilaku)->delete();
                } else {
                    DB::table('tarif_khusus_santri')->updateOrInsert(['id_santri' => $santri->id, 'perilaku' => $perilaku],
                        ['tahun_ajaran_tarif' => $ta, 'dicatat_oleh' => $idPengguna, 'updated_at' => now(), 'created_at' => now()]);
                }
            }
            Jejak::catat('ubah_tarif_indent', [
                'modul' => 'santri', 'ref_jenis' => 'Santri', 'ref_id' => $santri->id, 'id_pengguna' => $idPengguna,
                'detail' => $santri->nama.': '.collect($berubah)->map(fn ($ta, $p) => self::PERILAKU[$p].' → '.($ta ? 'tarif T.A '.$ta : 'tarif normal'))->implode('; '),
            ]);

            if (array_key_exists('registrasi', $berubah)) {
                $catatan[] = self::hitungUlangRegistrasi($santri, $idPengguna);
            }
        });

        foreach (['uang_pangkal', 'perlengkapan'] as $p) {
            if (array_key_exists($p, $berubah) && TagihanSantri::where('id_santri', $santri->id)->where('perilaku', $p)
                ->where('tahun_ajaran', $santri->tahun_ajaran)->whereNotIn('status', TagihanSantri::TIDAK_BERLAKU)->exists()) {
                $catatan[] = self::PERILAKU[$p].' sudah terbit — sesuaikan nominalnya dengan Koreksi Tagihan bila perlu.';
            }
        }

        return array_values(array_filter($catatan));
    }

    private static function hitungUlangRegistrasi(Santri $santri, int $idPengguna): ?string
    {
        $t = TagihanSantri::where('id_santri', $santri->id)->where('perilaku', 'registrasi')
            ->where('tahun_ajaran', $santri->tahun_ajaran)->whereNotIn('status', TagihanSantri::TIDAK_BERLAKU)->first();
        if (! $t) {
            return null;
        }
        $taTarif = self::ta($santri, 'registrasi', (string) $santri->tahun_ajaran);
        $tarif = (new TarifService)->cari('registrasi', $taTarif, $santri->kode_jenjang, $santri->jalur);
        // Dulu tarif Bebas / belum diisi berlalu diam-diam: petugas mengira registrasinya sudah ikut tarif indent
        // (audit PPSB 22 Des 2026). Tidak dikoreksi otomatis — menghapus tagihan adalah keputusan petugas.
        $rp = 'Rp '.number_format((float) $t->nominal, 0, ',', '.');
        if ($tarif['status'] === 'bebas') {
            return "Tarif registrasi T.A {$taTarif} untuk jenjang & jalur ini Bebas, tetapi tagihan registrasi {$rp} sudah terbit — tidak diubah otomatis. Pakai Koreksi Tagihan ke 0 bila memang dibebaskan.";
        }
        if ($tarif['status'] !== 'ada') {
            return "Tarif registrasi T.A {$taTarif} belum diisi di Setting Awal › Tarif, jadi tagihan registrasi {$rp} tidak diubah.";
        }
        if (Money::eq($tarif['nominal'], $t->nominal)) {
            return null;
        }
        if (! Money::eq((string) $t->sisa, (string) $t->nominal)) {
            return 'Tagihan registrasi sudah dibayar sebagian — nominalnya tidak diubah otomatis; pakai Koreksi Tagihan bila perlu.';
        }
        (new KoreksiTagihanService)->koreksi($t->id, $tarif['nominal'], 'Tarif indent: registrasi memakai tarif T.A '.$taTarif.'.', $idPengguna);

        return 'Tagihan registrasi disesuaikan ke tarif T.A '.$taTarif.' (Rp '.number_format((float) $tarif['nominal'], 0, ',', '.').').';
    }
}
