<?php

namespace App\Services\Modules;

use App\Exceptions\AppException;
use App\Models\Santri;
use App\Models\Wali;

/**
 * Master Wali (satu wali = satu keluarga). `nama` & `telepon` adalah SALINAN
 * kontak utama (bukan isian tersendiri) — telepon = identitas login portal, unik.
 */
class WaliService
{
    /** Salin nama & telepon dari kontak utama terpilih. */
    private function salinKontakUtama(array $data): array
    {
        $peran = $data['kontak_utama'] ?? 'ayah';
        $nama = $data["nama_{$peran}"] ?? null;
        $telepon = $data["telepon_{$peran}"] ?? null;
        if (! $nama || ! $telepon) {
            throw new AppException(422, 'Kontak utama belum lengkap (nama & telepon wajib diisi).');
        }

        return ['nama' => $nama, 'telepon' => $telepon];
    }

    private function assertTeleponBelumDipakai(string $telepon, ?int $kecualiId): void
    {
        $bentrok = Wali::where('telepon', $telepon)->first();
        if ($bentrok && $bentrok->id !== $kecualiId) {
            throw new AppException(409, "Nomor {$telepon} sudah dipakai wali \"{$bentrok->nama}\". Bila ini keluarga yang sama (kakak-adik), pakai data wali itu — jangan buat wali baru.");
        }
    }

    public function list(?string $q = null)
    {
        return Wali::query()
            ->when($q, fn ($query) => $query->where(function ($w) use ($q) {
                foreach (['nama', 'telepon', 'nama_ayah', 'nama_ibu', 'nama_wali'] as $col) {
                    $w->orWhere($col, 'ilike', "%{$q}%");
                }
            }))
            // Daftar anak ditampilkan per keluarga & menaut ke detail santri (permintaan user 2 Nov 2026).
            ->with(['santri' => fn ($s) => $s->select(['id', 'id_wali', 'nama', 'nis', 'kode_jenjang', 'id_kelas', 'status'])
                ->with(['jenjang:kode,nama', 'kelas:id,nama'])->orderBy('nama')])
            ->withCount('santri')
            ->orderBy('nama')
            ->get();
    }

    /** Anak yang ikut di unduhan: alumni & santri keluar ikut (dompet lamanya bisa masih bersaldo), calon tidak. */
    private const STATUS_ANAK_UNDUHAN = ['aktif', 'alumni', 'keluar'];

    /**
     * Baris unduhan daftar wali (29 Des 2026) — satu baris per keluarga. Berbeda dari unduhan santri, ID-nya SENGAJA
     * ikut: berkas ini dipakai mencocokkan saldo dompet MyWafi dengan wali di ERP. Kontak keluarga sengaja tidak ikut.
     *
     * @return array<int,array<string,scalar|null>>
     */
    public function barisUnduhan(?string $q = null): array
    {
        return $this->list($q)
            ->map(fn (Wali $w) => [$w, $w->santri->whereIn('status', self::STATUS_ANAK_UNDUHAN)])
            ->filter(fn ($b) => $b[1]->isNotEmpty())->values()
            ->map(fn ($b, $i) => [
                'No' => $i + 1, 'ID Wali' => $b[0]->id, 'Nama Wali' => $b[0]->nama,
                'Anak' => $b[1]->pluck('nama')->implode(', '),
                'ID ERP Anak' => $b[1]->pluck('id')->implode(', '),
                'NIS Anak' => $b[1]->map(fn ($s) => $s->nis ?: '-')->implode(', '),
            ])->all();
    }

    public function get(int $id): Wali
    {
        $row = Wali::with(['santri' => fn ($q) => $q->orderBy('nama')])->find($id);
        if (! $row) {
            throw new AppException(404, 'Wali tidak ditemukan.');
        }

        return $row;
    }

    public function create(array $data): Wali
    {
        $salinan = $this->salinKontakUtama($data);
        $this->assertTeleponBelumDipakai($salinan['telepon'], null);

        return Wali::create(array_merge($data, $salinan));
    }

    public function update(int $id, array $data): Wali
    {
        $lama = Wali::find($id);
        if (! $lama) {
            throw new AppException(404, 'Wali tidak ditemukan.');
        }
        // Aturan kontak utama diuji atas hasil GABUNGAN (update parsial).
        $gabungan = array_merge($lama->toArray(), $data);
        $salinan = $this->salinKontakUtama($gabungan);
        $this->assertTeleponBelumDipakai($salinan['telepon'], $id);

        $lama->update(array_merge($data, $salinan));

        return $lama;
    }

    public function remove(int $id): void
    {
        $jumlah = Santri::where('id_wali', $id)->count();
        if ($jumlah > 0) {
            throw new AppException(422, "Wali ini masih menaungi {$jumlah} santri/calon santri. Hapus atau pindahkan santrinya lebih dulu, atau nonaktifkan walinya.");
        }
        Wali::destroy($id);
    }
}
