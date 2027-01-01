<?php

namespace App\Services\Modules;

use App\Exceptions\AppException;
use App\Models\JenisBiaya;
use App\Models\Laundry;
use App\Models\Santri;
use App\Models\TagihanLaundry;
use App\Models\TagihanSantri;
use App\Support\Audit\Jejak;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * LAUNDRY tahap 2 — kuota bulanan & tagihan kelebihan (keputusan user 26 Okt 2026).
 *
 *  • Pemakaian = jumlah berat kantong yang DITERIMA dalam bulan kalender itu (kecuali dibatalkan). Kuota tak punya
 *    saldo yang di-reset: tiap bulan dihitung dari awal, jadi sisa memang tak terbawa dan tak ada tombol reset.
 *  • Kuota = MATRIKS jenjang × ikhwan/akhwat (3 Nov 2026); sel kosong = kuota bawaan bagian itu.
 *  • Kuota KHUSUS per santri (18 Des 2026, tabel `kuota_laundry_santri`) menggantikan sel matriks: tanpa batas
 *    (tak pernah ditagih kelebihan) atau kuota sendiri. Semua pembaca kuota per santri lewat kuotaSantri().
 *  • Tanggal 1: draf disusun untuk bulan lalu. Keuangan meninjau (kecualikan / susun ulang). Pada `hari_terbit`
 *    draf terbit otomatis lewat TagihanLainService — jurnal, portal, VA & auto-debet ikut seperti tagihan lain.
 *  • Bulan yang sudah ada tagihannya TERKUNCI: kantong di bulan itu tak bisa dikoreksi beratnya / dibatalkan.
 */
class TagihanLaundryService
{
    /** @return object{tarif_per_kg:?string, kuota_ikhwan_kg:string, kuota_akhwat_kg:string, kode_jenis_bawaan:?string, hari_terbit:int, terbit_otomatis:bool, diubah_oleh:?int} */
    public function pengaturan(): object
    {
        return DB::table('pengaturan_laundry')->where('id', 1)->first()
            ?? (object) ['tarif_per_kg' => null, 'kuota_ikhwan_kg' => '20', 'kuota_akhwat_kg' => '20', 'kode_jenis_bawaan' => null, 'hari_terbit' => 5, 'terbit_otomatis' => true, 'diubah_oleh' => null, 'tahan_setelah_periode' => 0];
    }

    /** @return Collection<string,object> kode_jenjang → {kuota_ikhwan_kg, kuota_akhwat_kg, kode_jenis} */
    public function pengaturanJenjang(): Collection
    {
        return DB::table('pengaturan_laundry_jenjang')->get()->keyBy('kode_jenjang');
    }

    /** Kode jenjang yang centang laundry-nya dilepas di Pengaturan Laundry (5 Des 2026) — santrinya tak dilayani. */
    public function jenjangTanpaLaundry(): array
    {
        return DB::table('pengaturan_laundry_jenjang')->where('aktif', false)->pluck('kode_jenjang')->all();
    }

    /**
     * Kuota satu sel matriks: (jenjang, jenis kelamin santri). Sel kosong → kuota bawaan bagian itu. Jenis kelamin
     * kosong dianggap ikhwan (santri seperti itu tak bisa menyetor laundry juga — lihat LaundryService::awalanNomor).
     */
    public function kuota(?string $kodeJenjang, ?string $jenisKelamin = null): string
    {
        $kolom = 'kuota_'.(\App\Support\BagianLaundry::dariJk($jenisKelamin) ?? 'ikhwan').'_kg';
        $j = $kodeJenjang ? $this->pengaturanJenjang()->get($kodeJenjang) : null;

        return Money::of($j?->{$kolom} ?? $this->pengaturan()->{$kolom});
    }

    /** @var Collection<int,object>|null */
    private ?Collection $khusus = null;

    /** @return Collection<int,object> id_santri → {tanpa_batas, kuota_kg, alasan} */
    public function khusus(): Collection
    {
        return $this->khusus ??= DB::table('kuota_laundry_santri')->get()->keyBy('id_santri');
    }

    /** Kuota satu santri: kuota khusus bila ada, selain itu sel matriks. NULL = tanpa batas. */
    public function kuotaSantri(int $idSantri, ?string $kodeJenjang, ?string $jenisKelamin = null): ?string
    {
        $k = $this->khusus()->get($idSantri);
        if ($k) {
            return $k->tanpa_batas ? null : Money::of($k->kuota_kg);
        }

        return $this->kuota($kodeJenjang, $jenisKelamin);
    }

    /** Pasang / ubah kuota khusus. `$kuotaKg` null = tanpa batas. */
    public function aturKhusus(int $idSantri, ?string $kuotaKg, string $alasan, int $idPengguna): void
    {
        $lama = DB::table('kuota_laundry_santri')->where('id_santri', $idSantri)->first();
        DB::table('kuota_laundry_santri')->updateOrInsert(['id_santri' => $idSantri], [
            'tanpa_batas' => $kuotaKg === null, 'kuota_kg' => $kuotaKg !== null ? Money::of($kuotaKg) : null,
            'alasan' => $alasan, 'diubah_oleh' => $idPengguna, 'updated_at' => now(), 'created_at' => $lama->created_at ?? now(),
        ]);
        $this->khusus = null;
        Jejak::catat('kuota_laundry_khusus', ['modul' => 'laundry-master', 'ref_jenis' => 'Santri', 'ref_id' => $idSantri,
            'id_pengguna' => $idPengguna, 'detail' => ($kuotaKg === null ? 'tanpa batas' : $kuotaKg.' kg').' — '.$alasan
                .($lama ? ' (sebelumnya '.($lama->tanpa_batas ? 'tanpa batas' : $lama->kuota_kg.' kg').')' : '')]);
    }

    public function cabutKhusus(int $idSantri, int $idPengguna): void
    {
        $lama = DB::table('kuota_laundry_santri')->where('id_santri', $idSantri)->first();
        if (! $lama) {
            return;
        }
        DB::table('kuota_laundry_santri')->where('id_santri', $idSantri)->delete();
        $this->khusus = null;
        Jejak::catat('cabut_kuota_laundry_khusus', ['modul' => 'laundry-master', 'ref_jenis' => 'Santri', 'ref_id' => $idSantri,
            'id_pengguna' => $idPengguna, 'detail' => ($lama->tanpa_batas ? 'tanpa batas' : $lama->kuota_kg.' kg').' — '.$lama->alasan]);
    }

    public function jenisUntuk(?string $kodeJenjang): ?string
    {
        $j = $kodeJenjang ? $this->pengaturanJenjang()->get($kodeJenjang) : null;

        return $j?->kode_jenis ?: $this->pengaturan()->kode_jenis_bawaan;
    }

    /** Kode jenis biaya yang dipakai menagih laundry: bawaan + yang diatur per jenjang. */
    public function jenisLaundry(): array
    {
        return $this->pengaturanJenjang()->pluck('kode_jenis')->push($this->pengaturan()->kode_jenis_bawaan)->filter()->unique()->values()->all();
    }

    /**
     * SELURUH tagihan laundry santri (31 Des 2026): yang terbit dari kelebihan kuota di ERP + tunggakan PINDAHAN
     * (saldo awal, tanpa baris `tagihan_laundry`). Yang pindahan hanya ditampilkan & dijumlahkan — tidak ikut menahan
     * pengambilan cucian (keputusan user), jadi MonitorLaundryService::tertahan() sengaja tidak membaca dari sini.
     */
    public function dasarTagihanSantri(): \Illuminate\Database\Query\Builder
    {
        return DB::table('tagihan_santri as ts')->join('santri as s', 's.id', '=', 'ts.id_santri')
            ->whereNotIn('ts.status', ['batal', 'dihapus'])
            ->where(fn ($q) => $q->whereExists(fn ($e) => $e->selectRaw('1')->from('tagihan_laundry as t')->whereColumn('t.id_tagihan', 'ts.id')->where('t.status', 'terbit'))
                ->orWhere(fn ($w) => $w->where('ts.saldo_awal', true)->whereIn('ts.kode_jenis', $this->jenisLaundry())));
    }

    /**
     * Tab "Lunas / Belum lunas" di Kuota & Tagihan. `$f['status']`: belum | lunas | kosong = semua (yang belum lunas di atas).
     *
     * @param  array{status?:?string, bagian?:?string, jenjang?:?string, q?:?string}  $f
     */
    public function tunggakan(array $f = []): Collection
    {
        $q = trim((string) ($f['q'] ?? ''));
        $bagian = \App\Support\BagianLaundry::BAGIAN[$f['bagian'] ?? ''] ?? null;

        return $this->dasarTagihanSantri()->leftJoin('kelas as k', 'k.id', '=', 's.id_kelas')
            ->when(($f['status'] ?? '') === 'lunas', fn ($w) => $w->where('ts.status', 'lunas'))
            ->when(($f['status'] ?? '') === 'belum', fn ($w) => $w->where('ts.status', '!=', 'lunas'))
            ->when($bagian, fn ($w) => $w->where('s.jenis_kelamin', $bagian['jk']))
            ->when($f['jenjang'] ?? null, fn ($w, $v) => $w->where('s.kode_jenjang', $v))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('s.nama', 'ilike', "%{$q}%")->orWhere('s.nis', 'ilike', "%{$q}%")))
            ->orderByRaw("(ts.status = 'lunas')")->orderBy('s.nama')->orderBy('ts.id')
            ->get(['ts.id', 'ts.id_santri', 'ts.nominal', 'ts.sisa', 'ts.status', 'ts.jatuh_tempo', 'ts.keterangan', 'ts.saldo_awal', 's.nama', 's.nis', 'k.nama as kelas']);
    }

    /** @return array{0:Carbon,1:Carbon} awal & akhir bulan `YYYY-MM` (zona aplikasi) */
    public static function batas(string $periode): array
    {
        $awal = Carbon::createFromFormat('Y-m-d H:i:s', "{$periode}-01 00:00:00");

        return [$awal, $awal->copy()->endOfMonth()];
    }

    /**
     * `$hanyaDiperiksa` (3 Nov 2026): berat penerimaan hanya formalitas — berat FINAL = timbang ulang di pemeriksaan.
     * Portal wali & kabar kuota hanya menghitung kantong yang sudah diperiksa; layar petugas & penagihan menghitung semua.
     */
    public function terpakai(int $idSantri, string $periode, bool $hanyaDiperiksa = false): string
    {
        [$awal, $akhir] = self::batas($periode);

        return Money::of(Laundry::where('id_santri', $idSantri)->where('status', '!=', 'dibatalkan')
            ->when($hanyaDiperiksa, fn ($q) => $q->where('status', '!=', 'diterima'))
            ->whereBetween('diterima_pada', [$awal, $akhir])->sum('berat'));
    }

    /**
     * Ringkasan kuota satu santri (layar penerimaan & portal wali). `$tambahan` = berat yang sedang ditimbang.
     *
     * `tanpa_batas` = kuota khusus tanpa batas: kuota & sisa NULL, lebih selalu 0, tak ada perkiraan tagihan.
     *
     * @return array{periode:string, kuota:?string, terpakai:string, sisa:?string, lebih:string, tarif:?string, perkiraan:?string, tanpa_batas:bool, khusus:bool}
     */
    public function ringkas(Santri $santri, ?string $periode = null, string|float $tambahan = 0, bool $hanyaDiperiksa = false): array
    {
        $periode ??= now()->format('Y-m');
        $kuota = $this->kuotaSantri($santri->id, $santri->kode_jenjang, $santri->jenis_kelamin);
        $terpakai = Money::add($this->terpakai($santri->id, $periode, $hanyaDiperiksa), Money::of($tambahan));
        $tarif = $this->pengaturan()->tarif_per_kg;
        $khusus = $this->khusus()->has($santri->id);
        if ($kuota === null) {
            return ['periode' => $periode, 'kuota' => null, 'terpakai' => $terpakai, 'sisa' => null, 'lebih' => '0.00',
                'tarif' => $tarif !== null ? Money::of($tarif) : null, 'perkiraan' => null, 'tanpa_batas' => true, 'khusus' => true];
        }
        $lebih = Money::gt($terpakai, $kuota) ? Money::sub($terpakai, $kuota) : '0.00';

        return ['periode' => $periode, 'kuota' => $kuota, 'terpakai' => $terpakai, 'tanpa_batas' => false, 'khusus' => $khusus,
            'sisa' => Money::gt($kuota, $terpakai) ? Money::sub($kuota, $terpakai) : '0.00', 'lebih' => $lebih,
            'tarif' => $tarif !== null ? Money::of($tarif) : null,
            'perkiraan' => $tarif !== null ? self::nominal($lebih, $tarif) : null];
    }

    /** kg × tarif, dibulatkan ke rupiah penuh. */
    public static function nominal(string $kg, string $tarif): string
    {
        return Money::of(bcadd(bcmul(Money::of($kg), Money::of($tarif), 4), '0.5', 0));
    }

    /** Bulan yang sudah punya tagihan terbit untuk santri ini → kantongnya terkunci. */
    public function terkunci(int $idSantri, string $periode): bool
    {
        return TagihanLaundry::where('id_santri', $idSantri)->where('periode', $periode)->where('status', 'terbit')->exists();
    }

    /**
     * Susun (ulang) draf bulan `$periode`: santri yang pemakaiannya melebihi kuota. Baris `terbit` & `dikecualikan`
     * tak disentuh; draf yang kini tak lagi berlebih dihapus.
     *
     * @return array{draf:int, dihapus:int}
     */
    public function susunDraf(string $periode): array
    {
        $this->assertPeriodeLewat($periode);
        $tarif = $this->pengaturan()->tarif_per_kg ?? throw new AppException(422, 'Tarif kelebihan per kg belum diatur — isi dulu di Pengaturan Laundry.');
        [$awal, $akhir] = self::batas($periode);

        return DB::transaction(function () use ($periode, $tarif, $awal, $akhir) {
            DB::statement('SELECT pg_advisory_xact_lock(?)', [crc32("tagihan-laundry:{$periode}")]);
            $pakai = Laundry::where('status', '!=', 'dibatalkan')->whereBetween('diterima_pada', [$awal, $akhir])
                ->selectRaw('id_santri, sum(berat) as kg')->groupBy('id_santri')->pluck('kg', 'id_santri');
            $santri = Santri::whereIn('id', $pakai->keys())->get(['id', 'kode_jenjang', 'jenis_kelamin'])->keyBy('id');
            $tetap = TagihanLaundry::where('periode', $periode)->whereIn('status', ['terbit', 'dikecualikan'])->pluck('id_santri')->flip();

            $draf = 0;
            $masihLebih = [];
            foreach ($pakai as $id => $kg) {
                if (isset($tetap[$id]) || ! isset($santri[$id])) {
                    continue;
                }
                $jenjang = $santri[$id]->kode_jenjang;
                $kuota = $this->kuotaSantri((int) $id, $jenjang, $santri[$id]->jenis_kelamin);
                $kg = Money::of($kg);
                // Tanpa batas (kuota khusus) tak pernah masuk draf.
                if ($kuota === null || ! Money::gt($kg, $kuota)) {
                    continue;
                }
                $lebih = Money::sub($kg, $kuota);
                TagihanLaundry::updateOrCreate(['periode' => $periode, 'id_santri' => $id], [
                    'kode_jenjang' => $jenjang, 'kg_total' => $kg, 'kuota_kg' => $kuota, 'kg_lebih' => $lebih,
                    'tarif_per_kg' => Money::of($tarif), 'nominal' => self::nominal($lebih, $tarif),
                    'kode_jenis' => $this->jenisUntuk($jenjang), 'status' => 'draf',
                ]);
                $masihLebih[] = $id;
                $draf++;
            }
            $dihapus = TagihanLaundry::where('periode', $periode)->where('status', 'draf')->whereNotIn('id_santri', $masihLebih)->delete();

            return ['draf' => $draf, 'dihapus' => $dihapus];
        });
    }

    public function kecualikan(TagihanLaundry $t, string $alasan, int $idPengguna): void
    {
        if ($t->status !== 'draf') {
            throw new AppException(422, 'Hanya draf yang bisa dikecualikan.');
        }
        if (trim($alasan) === '') {
            throw new AppException(422, 'Tulis alasan pengecualian.');
        }
        $t->update(['status' => 'dikecualikan', 'alasan_kecuali' => trim($alasan), 'dikecualikan_oleh' => $idPengguna]);
        Jejak::catat('kecualikan_tagihan_laundry', ['modul' => 'laundry-tagihan', 'ref_jenis' => 'TagihanLaundry', 'ref_id' => $t->id,
            'id_pengguna' => $idPengguna, 'detail' => ['periode' => $t->periode, 'id_santri' => $t->id_santri, 'nominal' => $t->nominal, 'alasan' => $alasan]]);
    }

    /** Pengecualian ditarik → kembali jadi draf (dihitung ulang saat susun berikutnya). */
    public function batalKecuali(TagihanLaundry $t): void
    {
        if ($t->status !== 'dikecualikan') {
            throw new AppException(422, 'Baris ini tidak sedang dikecualikan.');
        }
        $t->update(['status' => 'draf', 'alasan_kecuali' => null, 'dikecualikan_oleh' => null]);
    }

    /**
     * Terbitkan seluruh draf `$periode`: draf disusun ulang dulu (angka terbaru), lalu dikelompokkan per jenis biaya
     * dan diterbitkan lewat TagihanLainService. Draf tanpa jenis biaya → seluruh penerbitan ditolak dengan pesan.
     *
     * @return array{terbit:int, total:string}
     */
    public function terbitkan(string $periode, int $idPengguna): array
    {
        // Satu kunci untuk seluruh penerbitan (audit 10 Nov 2026): jadwal 01.15 & tombol Terbitkan yang bersamaan
        // dulu bisa membaca draf yang sama lalu menerbitkan tagihan + jurnal ganda. Kunci sama dengan susunDraf
        // (advisory lock dalam satu sesi bersifat reentrant).
        return DB::transaction(function () use ($periode, $idPengguna) {
            DB::statement('SELECT pg_advisory_xact_lock(?)', [crc32("tagihan-laundry:{$periode}")]);

            return $this->terbitkanTerkunci($periode, $idPengguna);
        });
    }

    /** @return array{terbit:int, total:string, ditunda:int} */
    private function terbitkanTerkunci(string $periode, int $idPengguna): array
    {
        $this->susunDraf($periode);
        $draf = TagihanLaundry::with('santri:id,nama,status')->where('periode', $periode)->where('status', 'draf')->get();
        // Santri yang masih punya kantong BELUM DIPERIKSA di bulan itu DITUNDA (audit 10 Nov 2026): beratnya baru
        // berat penerimaan (formalitas), dan sesudah terbit kantongnya terkunci sehingga tak bisa diperiksa dengan
        // berat ulang. Drafnya tetap; jadwal harian menerbitkannya begitu semua kantongnya diperiksa.
        [$awal, $akhir] = self::batas($periode);
        $belumPeriksa = Laundry::where('status', 'diterima')->whereBetween('diterima_pada', [$awal, $akhir])
            ->whereIn('id_santri', $draf->pluck('id_santri'))->distinct()->pluck('id_santri')->flip();
        $ditunda = $draf->filter(fn ($t) => isset($belumPeriksa[$t->id_santri]))->count();
        $draf = $draf->reject(fn ($t) => isset($belumPeriksa[$t->id_santri]));
        if ($draf->isEmpty()) {
            return ['terbit' => 0, 'total' => '0.00', 'ditunda' => $ditunda];
        }
        if ($tanpa = $draf->whereNull('kode_jenis')->first()) {
            throw new AppException(422, 'Jenis biaya penagihan laundry belum diatur (mis. untuk jenjang santri '.$tanpa->santri?->nama.') — atur di Pengaturan Laundry.');
        }
        $bulan = Carbon::createFromFormat('Y-m-d', "{$periode}-01")->locale('id')->translatedFormat('F Y');
        $terbit = 0;
        $total = '0';

        DB::transaction(function () use ($draf, $periode, $bulan, $idPengguna, &$terbit, &$total) {
            foreach ($draf->groupBy('kode_jenis') as $kode => $baris) {
                $aktif = $baris->filter(fn ($t) => $t->santri?->status === 'aktif');
                if ($aktif->isEmpty()) {
                    continue;
                }
                $jenis = JenisBiaya::find($kode) ?? throw new AppException(422, "Jenis biaya {$kode} tidak ditemukan.");
                (new TagihanLainService)->terbitkanSnapshot($jenis, $aktif->mapWithKeys(fn ($t) => [$t->id_santri => Money::of($t->nominal)])->all(), [
                    'tanggal' => now()->toDateString(), 'periode' => $periode, 'jatuh_tempo' => now()->addDays(14)->toDateString(),
                    'keterangan' => "Kelebihan kuota laundry {$bulan}",
                ], $idPengguna);
                $idTagihan = TagihanSantri::where('kode_jenis', $kode)->where('periode', $periode)
                    ->whereIn('id_santri', $aktif->pluck('id_santri'))->pluck('id', 'id_santri');
                foreach ($aktif as $t) {
                    $t->update(['status' => 'terbit', 'id_tagihan' => $idTagihan[$t->id_santri] ?? null, 'terbit_pada' => now(), 'terbit_oleh' => $idPengguna]);
                    $terbit++;
                    $total = Money::add($total, $t->nominal);
                }
            }
        });

        return ['terbit' => $terbit, 'total' => Money::of($total), 'ditunda' => $ditunda];
    }

    /**
     * Jadwal harian (lihat routes/console.php): tanggal 1 menyusun draf bulan lalu; sejak `hari_terbit` — bila
     * terbit otomatis menyala — draf bulan lalu yang tersisa diterbitkan. Aman diulang.
     *
     * @return array{periode:string, disusun:?array, diterbitkan:?array, pesan:?string}
     */
    public function jalankanJadwal(?Carbon $hari = null): array
    {
        $hari ??= now();
        $periode = $hari->copy()->subMonthNoOverflow()->format('Y-m');
        $p = $this->pengaturan();
        $hasil = ['periode' => $periode, 'disusun' => null, 'diterbitkan' => null, 'pesan' => null];
        if ($p->tarif_per_kg === null) {
            $hasil['pesan'] = 'Tarif kelebihan per kg belum diatur.';

            return $hasil;
        }
        $hasil['disusun'] = $this->susunDraf($periode);
        if ($p->terbit_otomatis && $hari->day >= (int) $p->hari_terbit) {
            if (! $p->diubah_oleh) {
                $hasil['pesan'] = 'Terbit otomatis butuh pelaku jurnal — simpan ulang Pengaturan Laundry oleh staf keuangan.';

                return $hasil;
            }
            $hasil['diterbitkan'] = $this->terbitkan($periode, (int) $p->diubah_oleh);
        }

        return $hasil;
    }

    private function assertPeriodeLewat(string $periode): void
    {
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $periode)) {
            throw new AppException(422, 'Periode tidak sah.');
        }
        if ($periode >= now()->format('Y-m')) {
            throw new AppException(422, 'Tagihan laundry hanya untuk bulan yang sudah lewat — bulan berjalan masih bisa bertambah.');
        }
    }
}
