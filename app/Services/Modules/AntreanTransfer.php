<?php

namespace App\Services\Modules;

use App\Models\Donasi;
use App\Models\DompetSantri;
use App\Models\DompetWali;
use App\Models\MutasiDompet;
use App\Models\PembayaranSantri;
use App\Models\Wali;
use App\Support\Money;
use Illuminate\Support\Collection;

/**
 * Bukti transfer yang menunggu verifikasi keuangan, dari ketiga pintunya: pembayaran tagihan, top-up dompet, donasi.
 * Transfer berkelompok (satu bukti, beberapa tagihan) dihitung SATU, sebesar uang yang benar-benar masuk bank.
 */
final class AntreanTransfer
{
    /** @return Collection<string,array{kunci:string,rekening:string,tanggal:string,jumlah:string,nomor:string,label:string,nama:string,url:string}> */
    public static function daftar(?string $rekening = null): Collection
    {
        $saring = fn ($q) => $q->where('status', 'menunggu_verifikasi')->when($rekening, fn ($w) => $w->where('kode_rekening', $rekening))->orderBy('id');
        $ppsb = ['registrasi', 'uang_pangkal', 'perlengkapan'];

        $bayar = $saring(PembayaranSantri::with(['santri.wali', 'tagihan.jenis']))->get()
            ->groupBy(fn ($p) => $p->kelompok_bayar ? "KelompokBayar:{$p->kelompok_bayar}" : "PembayaranSantri:{$p->id}")
            ->map(fn ($g, $kunci) => [
                'kunci' => $kunci, 'rekening' => $g[0]->kode_rekening, 'tanggal' => $g[0]->tanggal->toDateString(),
                'jumlah' => $g->reduce(fn ($s, $p) => Money::add($s, $p->nominal), '0'),
                'nomor' => $g[0]->nomor.($g->count() > 1 ? ' +'.($g->count() - 1) : ''),
                'label' => $g->map(fn ($p) => $p->tagihan?->jenis?->nama.' '.$p->santri?->nama)->unique()->implode(', '),
                'nama' => $g->map(fn ($p) => $p->santri?->nama.' '.self::namaWali($p->santri?->wali))->implode(' '),
                'url' => route((in_array($g[0]->tagihan?->perilaku, $ppsb, true) ? 'pembayaran_ppsb' : 'pembayaran_kesantrian').'.index', ['q' => $g[0]->nomor]),
            ]);

        $topup = $saring(MutasiDompet::where('jenis', 'topup'))->get();
        $nama = self::namaDompet($topup);
        $topup = $topup->mapWithKeys(fn ($m) => ["MutasiDompet:{$m->id}" => [
            'kunci' => "MutasiDompet:{$m->id}", 'rekening' => (string) $m->kode_rekening, 'tanggal' => $m->tanggal->toDateString(), 'jumlah' => Money::of($m->nominal),
            'nomor' => $m->nomor, 'label' => 'Top-up dompet '.($nama[$m->id][0] ?? ''), 'nama' => $nama[$m->id][1] ?? '',
            'url' => route('dompet.index', ['status' => 'menunggu_verifikasi']),
        ]]);

        $donasi = $saring(Donasi::with(['wali.santri', 'program']))->get()->mapWithKeys(fn ($d) => ["Donasi:{$d->id}" => [
            'kunci' => "Donasi:{$d->id}", 'rekening' => (string) $d->kode_rekening, 'tanggal' => $d->tanggal->toDateString(), 'jumlah' => Money::of($d->nominal),
            'nomor' => $d->nomor, 'label' => "Donasi {$d->program?->judul} dari {$d->namaDonatur()}", 'nama' => self::namaWali($d->wali),
            'url' => route('program_donasi.index'),
        ]]);

        return collect($bayar->all() + $topup->all() + $donasi->all());
    }

    /** Semua nama orang tua di satu keluarga — yang mentransfer belum tentu kontak utamanya. */
    public static function namaWali(?Wali $w): string
    {
        return $w ? implode(' ', array_unique(array_filter([$w->nama, $w->nama_ayah, $w->nama_ibu, $w->nama_wali ?? null]))) : '';
    }

    /**
     * Nama keluarga pemilik dompet tiap mutasi.
     *
     * @return array<int,array{0:string,1:string}> id mutasi → [nama pemilik, semua nama untuk pencocokan]
     */
    public static function namaDompet(Collection $mutasi): array
    {
        $wali = DompetWali::with('wali.santri')->whereIn('id', $mutasi->where('pemilik', 'wali')->pluck('id_dompet'))->get()->keyBy('id');
        $santri = DompetSantri::with('santri.wali')->whereIn('id', $mutasi->where('pemilik', 'santri')->pluck('id_dompet'))->get()->keyBy('id');

        return $mutasi->mapWithKeys(function ($m) use ($wali, $santri) {
            if ($m->pemilik === 'santri') {
                $s = $santri->get($m->id_dompet)?->santri;

                return [$m->id => [(string) $s?->nama, $s?->nama.' '.self::namaWali($s?->wali)]];
            }
            $w = $wali->get($m->id_dompet)?->wali;

            return [$m->id => [(string) $w?->nama, self::namaWali($w).' '.$w?->santri->pluck('nama')->implode(' ')]];
        })->all();
    }
}
