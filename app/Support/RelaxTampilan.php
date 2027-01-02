<?php

namespace App\Support;

use App\Models\PenarikanMitra;
use App\Models\RelaxKursi;
use App\Models\RelaxLayanan;
use App\Models\RelaxPerangkat;
use App\Models\RelaxSesi;
use App\Services\Modules\KasirRelaxService;

/** Bentuk JSON baku untuk FE Relax (folder `relax/`). */
final class RelaxTampilan
{
    /** @return array<string,mixed> */
    public static function sesi(RelaxSesi $s): array
    {
        $j = $s->penjualan;
        $sisa = 0;
        if ($s->sedangBerjalan()) {
            $sisa = max(0, $s->selesai_rencana->getTimestamp() - now()->getTimestamp());
        }
        $status = $j?->status;

        return [
            'id' => $s->id,
            'nomor' => $j?->nomor,
            'status' => $status,
            'nama_layanan' => $s->nama_layanan,
            'durasi_menit' => $s->durasi_menit,
            'id_kursi' => $s->id_kursi,
            'kursi' => $s->kursi?->nama,
            'harga' => Money::of($j?->total ?? 0),
            'nama_santri' => $j?->nama_santri,
            'sisa_saldo' => $j?->sisa_saldo !== null ? Money::of($j->sisa_saldo) : null,
            'waktu' => $j?->waktu?->toIso8601String(),
            'waktu_label' => $j?->waktu?->format('d/m/Y H:i'),
            'mulai' => $s->mulai?->toIso8601String(),
            'selesai_rencana' => $s->selesai_rencana?->toIso8601String(),
            'sisa_detik' => $sisa,
            'berjalan' => $s->sedangBerjalan(),
            'pesan' => $j?->pesan,
            'alasan_batal' => $j?->alasan_batal,
            'dibatalkan_pada' => $j?->dibatalkan_pada?->toIso8601String(),
        ];
    }

    /** @param iterable<RelaxSesi> $koleksi @return list<array<string,mixed>> */
    public static function sesiKoleksi(iterable $koleksi): array
    {
        $hasil = [];
        foreach ($koleksi as $s) {
            $hasil[] = self::sesi($s);
        }

        return $hasil;
    }

    /** @return array{id:int, nama:string, durasi_menit:int, harga:string, aktif:bool} */
    public static function layanan(RelaxLayanan $l): array
    {
        return ['id' => $l->id, 'nama' => $l->nama, 'durasi_menit' => $l->durasi_menit, 'harga' => Money::of($l->harga), 'aktif' => (bool) $l->aktif];
    }

    /** @return array{id:int, nama:string, aktif:bool} */
    public static function kursi(RelaxKursi $k): array
    {
        return ['id' => $k->id, 'nama' => $k->nama, 'aktif' => (bool) $k->aktif];
    }

    /** @return array{id:int, nama:string, terpasang:bool, terakhir_dipakai:?string, dibuat:?string} */
    public static function perangkat(RelaxPerangkat $p): array
    {
        return ['id' => $p->id, 'nama' => $p->nama, 'terpasang' => $p->terpasang(),
            'terakhir_dipakai' => $p->terakhir_dipakai?->toIso8601String(), 'dibuat' => $p->created_at?->toIso8601String()];
    }

    /** @return array{id:int, nomor:string, nominal:string, biaya_transfer:string, diterima:string, status:string, label:string, catatan:?string, bank_nama:?string, bank_rekening:?string, bank_atas_nama:?string, alasan_tolak:?string, tanggal_transfer:?string, dibuat:?string, ada_bukti:bool} */
    public static function penarikan(PenarikanMitra $p): array
    {
        return [
            'id' => $p->id, 'nomor' => $p->nomor, 'nominal' => Money::of($p->nominal),
            'biaya_transfer' => Money::of($p->biaya_transfer ?? 0), 'diterima' => Money::of($p->diterima()),
            'status' => $p->status, 'label' => PenarikanMitra::LABEL[$p->status] ?? $p->status,
            'catatan' => $p->catatan_mitra, 'bank_nama' => $p->bank_nama, 'bank_rekening' => $p->bank_rekening,
            'bank_atas_nama' => $p->bank_atas_nama, 'alasan_tolak' => $p->alasan_tolak,
            'tanggal_transfer' => $p->tanggal_transfer?->format('d/m/Y'), 'dibuat' => $p->created_at?->format('d/m/Y H:i'),
            'ada_bukti' => (bool) $p->bukti_path,
        ];
    }

    /** @param array{penjualan:string, ditarik:string, diajukan:string, tertahan:string, bisa_ditarik:string, saldo:string} $saldo */
    public static function saldo(array $saldo): array
    {
        return array_map(fn ($v) => Money::of($v), $saldo);
    }
}
