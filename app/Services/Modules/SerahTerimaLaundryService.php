<?php

namespace App\Services\Modules;

use App\Exceptions\AppException;
use App\Models\Laundry;
use App\Models\SerahTerimaLaundry;
use App\Models\SerahTerimaLaundryDetail;
use App\Services\Ledger\DocNumber;
use App\Support\BagianLaundry;
use Illuminate\Support\Facades\DB;

/**
 * SERAH TERIMA LAUNDRY antar-tim (keputusan user 30 Nov 2026) — DUA LANGKAH, dua orang:
 *
 *   buat      — penyerah memilih kantong di papan (Diterima → tim pemeriksaan, atau Selesai → tim penyerahan ke santri)
 *               → `menunggu`. Kantong itu terkunci dari serah terima lain sampai dokumennya diputus / dibatalkan.
 *   putuskan  — penerima (BUKAN penyerah; admin dikecualikan) mencentang kantong yang benar-benar ia terima.
 *               Arah ke_pemeriksaan: status kantong TIDAK berubah — hanya mencatat perpindahan tangan (koreksi user 30 Nov
 *               2026) dan tidak mengunci pemeriksaan. Arah ke_penyerahan (9 Des 2026): kantong Selesai yang dicentang menjadi
 *               `siap` (Siap Diambil) — hanya kantong itu yang bisa diserahkan ke santri, dan wali baru dikabari saat itu.
 *               Kantong tak dicentang tetap di penyerah dan boleh diserahkan ulang; catatan wajib bila ada.
 *   batalkan  — penyerah (atau admin) selama masih menunggu.
 */
class SerahTerimaLaundryService
{
    /** @param  list<int>  $ids */
    public function buat(string $arah, array $ids, ?string $catatan, int $idPengguna): SerahTerimaLaundry
    {
        $syarat = SerahTerimaLaundry::ARAH[$arah] ?? throw new AppException(422, 'Arah serah terima tidak dikenal.');
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === []) {
            throw new AppException(422, 'Pilih minimal satu kantong.');
        }

        return DB::transaction(function () use ($arah, $syarat, $ids, $catatan, $idPengguna) {
            $kantong = Laundry::with('santri:id,nama,jenis_kelamin')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            if ($kantong->count() !== count($ids)) {
                throw new AppException(422, 'Sebagian kantong tidak ditemukan.');
            }
            $salah = $kantong->where('status', '!=', $syarat['status']);
            if ($salah->isNotEmpty()) {
                throw new AppException(422, 'Hanya kantong berstatus '.Laundry::LABEL[$syarat['status']].' yang bisa diserahkan ke '.$syarat['tujuan']
                    .' — '.$salah->pluck('nomor')->join(', ').' statusnya sudah berubah.');
            }
            $bagian = $kantong->map(fn ($l) => BagianLaundry::dariJk($l->santri?->jenis_kelamin))->unique();
            if ($bagian->count() !== 1 || $bagian->first() === null) {
                throw new AppException(422, 'Satu serah terima hanya untuk satu bagian (ikhwan ATAU akhwat).');
            }
            $tertahan = $this->tertahan($ids);
            if ($tertahan !== []) {
                throw new AppException(422, 'Kantong '.implode(', ', array_map(fn ($id) => $kantong->firstWhere('id', $id)->nomor, array_keys($tertahan)))
                    .' masih menunggu di serah terima '.implode(', ', array_unique($tertahan)).'.');
            }
            if (($sudah = array_intersect($ids, $this->sudahDiterima($arah, $ids))) !== []) {
                throw new AppException(422, 'Kantong '.$kantong->whereIn('id', $sudah)->pluck('nomor')->join(', ').' sudah diterima '.$syarat['tujuan'].'.');
            }

            DB::statement('SELECT pg_advisory_xact_lock(?)', [crc32('laundry-serah-terima-nomor')]);
            $base = DocNumber::docBase('STL', now());
            $st = SerahTerimaLaundry::create([
                'nomor' => DocNumber::nextDocNumber($base, SerahTerimaLaundry::where('nomor', 'like', $base.'%')->orderByDesc('nomor')->value('nomor')),
                'bagian' => $bagian->first(), 'arah' => $arah, 'status' => 'menunggu', 'catatan' => trim((string) $catatan) ?: null,
                'dibuat_oleh' => $idPengguna, 'dibuat_pada' => now(),
            ]);
            foreach ($ids as $id) {
                $st->detail()->create(['id_laundry' => $id]);
            }

            return $st;
        });
    }

    /** @param  list<int>  $idsDiterima  id kantong yang dicentang penerima */
    public function putuskan(SerahTerimaLaundry $st, array $idsDiterima, ?string $catatan, int $idPengguna, bool $admin = false): array
    {
        $idsDiterima = array_map('intval', $idsDiterima);
        $catatan = trim((string) $catatan);

        return DB::transaction(function () use ($st, $idsDiterima, $catatan, $idPengguna, $admin) {
            $st = SerahTerimaLaundry::whereKey($st->id)->lockForUpdate()->firstOrFail();
            if ($st->status !== 'menunggu') {
                throw new AppException(422, "Serah terima {$st->nomor} sudah ".strtolower(SerahTerimaLaundry::STATUS[$st->status]).'.');
            }
            if (! $admin && (int) $st->dibuat_oleh === $idPengguna) {
                throw new AppException(422, 'Penerima harus orang lain — Anda yang menyerahkan kantong-kantong ini.');
            }
            $detail = $st->detail()->get();
            $kantong = Laundry::whereIn('id', $detail->pluck('id_laundry'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            // Kantong yang dibatalkan sejak diserahkan tak bisa diterima. Yang sudah maju (mis. sudah diperiksa sebelum
            // dikonfirmasi — tidak dikunci, keputusan user) tetap boleh diterima.
            $terima = $detail->filter(fn ($d) => in_array((int) $d->id_laundry, $idsDiterima, true)
                && ! in_array($kantong->get($d->id_laundry)?->status, [null, 'dibatalkan'], true));
            $tolak = $detail->count() - $terima->count();
            if ($tolak > 0 && $catatan === '') {
                throw new AppException(422, "{$tolak} kantong tidak dicentang — tulis catatan (mis. kantong tak ada / tertukar).");
            }

            SerahTerimaLaundryDetail::whereIn('id', $detail->pluck('id'))->update(['diterima' => false]);
            SerahTerimaLaundryDetail::whereIn('id', $terima->pluck('id'))->update(['diterima' => true]);
            $st->update(['status' => 'diterima', 'catatan_terima' => $catatan ?: null, 'diputus_oleh' => $idPengguna, 'diputus_pada' => now()]);
            if ($st->arah === 'ke_penyerahan') {
                (new LaundryService)->jadikanSiap($terima->pluck('id_laundry')->map(fn ($i) => (int) $i)->all(), $idPengguna);
            }

            return ['diterima' => $terima->count(), 'ditolak' => $tolak];
        });
    }

    public function batalkan(SerahTerimaLaundry $st, int $idPengguna, bool $admin = false): void
    {
        DB::transaction(function () use ($st, $idPengguna, $admin) {
            $st = SerahTerimaLaundry::whereKey($st->id)->lockForUpdate()->firstOrFail();
            if ($st->status !== 'menunggu') {
                throw new AppException(422, "Serah terima {$st->nomor} sudah diputus — tidak bisa dibatalkan.");
            }
            if (! $admin && (int) $st->dibuat_oleh !== $idPengguna) {
                throw new AppException(422, 'Hanya penyerahnya yang bisa membatalkan serah terima ini.');
            }
            $st->update(['status' => 'dibatalkan', 'diputus_oleh' => $idPengguna, 'diputus_pada' => now()]);
        });
    }

    /**
     * Kantong yang masih tertahan di serah terima `menunggu`.
     *
     * @param  list<int>|null  $ids  null = semua
     * @return array<int, string> id_laundry → nomor serah terima
     */
    public function tertahan(?array $ids = null): array
    {
        return SerahTerimaLaundryDetail::query()->join('laundry_serah_terima as st', 'st.id', '=', 'laundry_serah_terima_detail.id_serah_terima')
            ->where('st.status', 'menunggu')->when($ids !== null, fn ($q) => $q->whereIn('id_laundry', $ids))
            ->pluck('st.nomor', 'id_laundry')->all();
    }

    /**
     * Kantong yang sudah diterima tim tujuan arah itu (tim pemeriksaan / tim penyerahan).
     *
     * @param  list<int>  $ids
     * @return list<int>
     */
    public function sudahDiterima(string $arah, array $ids): array
    {
        return SerahTerimaLaundryDetail::query()->join('laundry_serah_terima as st', 'st.id', '=', 'laundry_serah_terima_detail.id_serah_terima')
            ->where('st.arah', $arah)->where('st.status', 'diterima')->where('diterima', true)
            ->whereIn('id_laundry', $ids)->pluck('id_laundry')->map(fn ($v) => (int) $v)->all();
    }
}
