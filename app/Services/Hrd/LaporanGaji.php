<?php

namespace App\Services\Hrd;

use App\Models\CompanySettings;
use App\Models\Hrd\AturanBpjs;
use App\Models\Hrd\KaryawanRahasia;
use App\Models\Hrd\PaketGaji;
use App\Models\Hrd\SlipGaji;
use Illuminate\Support\Collection;

/**
 * SLIP & LAPORAN GAJI (HRD Fase 8) — semuanya membaca slip TERENKRIPSI → hanya di balik brankas.hrd.
 * Baris laporan berbentuk array asosiatif (judul kolom => nilai) supaya satu sumber dipakai layar & unduhan
 * (App\Support\Export\Exporter). Angka rupiah tetap int; layar yang memformat.
 */
final class LaporanGaji
{
    /** Status paket yang angkanya sudah final (disetujui keuangan). */
    public const FINAL = PaketGaji::FINAL;

    /** @return array<string,mixed> */
    public static function dataSlip(SlipGaji $s): array
    {
        $s->loadMissing(['paket', 'karyawan.unitBisnis', 'bagian']);
        $r = $s->dataRincian();
        $rahasia = KaryawanRahasia::find($s->kode_karyawan);
        $potongan = [];
        foreach ($r['komponen'] ?? [] as $c) {
            if ($c['jenis'] === 'potongan' && $c['nominal'] !== 0) {
                $potongan[] = [self::labelSlip($c), $c['nominal']];
            }
        }
        foreach ($r['bpjs']['program'] ?? [] as $p => $b) {
            if ($b['pegawai'] > 0) {
                $potongan[] = ['Iuran '.(AturanBpjs::PROGRAM[$p] ?? $p), $b['pegawai']];
            }
        }
        $pph = (int) ($r['pph']['pph'] ?? 0);
        if ($pph > 0) {
            $potongan[] = ['PPh 21', $pph];
        }
        foreach ($r['cicilan'] ?? [] as $c) {
            if ($c['nominal'] > 0) {
                $potongan[] = [PotonganTerhubung::label($c), $c['nominal']];
            }
        }
        foreach ($r['terhubung'] ?? [] as $t) {
            if ($t['nominal'] > 0) {
                $potongan[] = [PotonganTerhubung::label($t), $t['nominal']];
            }
        }
        $pendapatan = array_values(array_map(fn ($c) => [self::labelSlip($c), $c['nominal']],
            array_filter($r['komponen'] ?? [], fn ($c) => $c['jenis'] === 'pendapatan' && $c['nominal'] !== 0)));
        if ($pph < 0) {
            $pendapatan[] = ['Pengembalian PPh 21 lebih dipotong', -$pph];
        }
        $rek = $rahasia?->no_rekening;

        return [
            'periode' => $s->paket->namaPeriode(),
            'final' => in_array($s->paket->status, self::FINAL, true),
            'kode' => $s->kode_karyawan,
            'nama' => $s->karyawan?->nama,
            'jabatan' => $s->karyawan?->jabatan,
            'bagian' => $s->bagian?->nama_bagian,
            'unit' => $s->karyawan?->unitBisnis?->nama_unit,
            'ptkp' => $s->status_ptkp,
            'pendapatan' => $pendapatan,
            'potongan' => $potongan,
            'total_pendapatan' => array_sum(array_column($pendapatan, 1)),
            'total_potongan' => array_sum(array_column($potongan, 1)),
            'bersih' => (int) ($r['bersih'] ?? 0),
            'bpjs_yayasan' => (int) ($r['bpjs']['beban_yayasan'] ?? 0),
            'bayar' => BayarGaji::untukSlip($s),
            'rekening' => $rek ? trim(($rahasia->nama_bank ?? '').' ••••'.substr(preg_replace('/\D/', '', $rek), -4)) : null,
        ];
    }

    /** Label baris di slip karyawan. Tanda manual/otomatis urusan HRD, jadi tidak dicetak. */
    public static function labelSlip(array $c): string
    {
        $ket = $c['keterangan'] ?? null;
        if (! empty($c['prorata']) && $c['mode'] !== 'timpa') {
            $ket = trim(($ket ? $ket.', ' : '')."{$c['prorata']['aktif']}/{$c['prorata']['total']} hari ".$c['prorata']['dasar']);
        } elseif (($c['mode'] ?? '') === 'manual' || ($c['mode'] ?? '') === 'timpa') {
            $ket = ($c['cara'] ?? '') === 'satuan' && $c['mode'] === 'manual' ? $ket : null; // dasar otomatisnya tak berlaku
        }

        return ($c['label'] ?? $c['nama']).($ket ? " ({$ket})" : '');
    }

    /**
     * Berkas PDF slip (A5, satu slip per halaman). $sandi terisi → PDF dikunci sandi itu (pembuka) dan sandi
     * pemilik acak, sehingga hanya boleh dicetak/dibaca, tidak diubah.
     *
     * @param  list<array<string,mixed>>  $slip  hasil dataSlip()
     */
    public static function pdfSlip(array $slip, ?array $lembaga = null, ?string $sandi = null): string
    {
        $opsi = new \Dompdf\Options;
        $opsi->set('isRemoteEnabled', false);
        $opsi->set('defaultFont', 'DejaVu Sans');
        $pdf = new \Dompdf\Dompdf($opsi);
        $pdf->loadHtml(view('hrd.penggajian.slip-cetak', ['slip' => $slip, 'lembaga' => $lembaga ?? self::lembaga(), 'pdf' => true])->render(), 'UTF-8');
        $pdf->setPaper('A5', 'portrait');
        $pdf->render();
        if (filled($sandi)) {
            $pdf->getCanvas()->get_cpdf()->setEncryption($sandi, bin2hex(random_bytes(16)), ['print', 'copy']);
        }

        return $pdf->output();
    }

    /** @return array{nama:string,alamat:?string,logo:?string} */
    public static function lembaga(): array
    {
        $c = CompanySettings::find(1);
        $logo = public_path('ikon/ikon-any-192.png');

        return ['nama' => $c?->nama_perusahaan ?: config('app.name'), 'alamat' => $c?->alamat,
            'logo' => is_file($logo) ? 'data:image/png;base64,'.base64_encode(file_get_contents($logo)) : null];
    }

    /** @return Collection<int,SlipGaji> slip paket urut unit, bagian, nama */
    private static function slipPaket(PaketGaji $paket): Collection
    {
        return $paket->slip()->with(['karyawan.unitBisnis', 'bagian'])->get()
            ->sortBy(fn ($s) => [$s->karyawan?->unitBisnis?->nama_unit ?? '', $s->bagian?->nama_bagian ?? '', $s->karyawan?->nama ?? ''])->values();
    }

    /** @return array{baris:list<array<string,mixed>>,ringkas:list<array<string,mixed>>} */
    public static function rekapGaji(PaketGaji $paket): array
    {
        $baris = [];
        $ringkas = [];
        foreach (self::slipPaket($paket) as $s) {
            $r = $s->dataRincian();
            $b = [
                'Kode' => $s->kode_karyawan, 'Nama' => $s->karyawan?->nama, 'Unit' => $s->karyawan?->unitBisnis?->nama_unit ?? '',
                'Bagian' => $s->bagian?->nama_bagian ?? '', 'PTKP' => $s->status_ptkp ?? '',
                'Pendapatan' => (int) $r['pendapatan'], 'Potongan' => (int) $r['potongan'],
                'BPJS Pegawai' => (int) $r['bpjs']['potongan_gaji'], 'PPh 21' => (int) $r['pph']['pph'],
                'Cicilan' => array_sum(array_column($r['cicilan'] ?? [], 'nominal')),
                'Potongan Lain' => array_sum(array_column($r['terhubung'] ?? [], 'nominal')), 'Gaji Bersih' => (int) $r['bersih'],
                'BPJS Yayasan' => (int) $r['bpjs']['beban_yayasan'],
            ];
            $baris[] = $b;
            $k = $b['Unit'].'|'.$b['Bagian'];
            $ringkas[$k] ??= ['Unit' => $b['Unit'], 'Bagian' => $b['Bagian'], 'Karyawan' => 0, 'Pendapatan' => 0, 'Potongan' => 0,
                'BPJS Pegawai' => 0, 'PPh 21' => 0, 'Cicilan' => 0, 'Potongan Lain' => 0, 'Gaji Bersih' => 0, 'BPJS Yayasan' => 0];
            $ringkas[$k]['Karyawan']++;
            foreach (['Pendapatan', 'Potongan', 'BPJS Pegawai', 'PPh 21', 'Cicilan', 'Potongan Lain', 'Gaji Bersih', 'BPJS Yayasan'] as $kol) {
                $ringkas[$k][$kol] += $b[$kol];
            }
        }

        return ['baris' => $baris, 'ringkas' => array_values($ringkas)];
    }

    /** @return array{baris:list<array<string,mixed>>,ringkas:list<array<string,mixed>>} */
    public static function rekapPph21(int $tahun, bool $semua = false): array
    {
        $paket = PaketGaji::whereYear('periode', $tahun)->when(! $semua, fn ($q) => $q->whereIn('status', self::FINAL))
            ->orderBy('periode')->get();
        $npwp = [];
        $baris = [];
        $ringkas = [];
        foreach ($paket as $p) {
            foreach (self::slipPaket($p) as $s) {
                $r = $s->dataRincian();
                $npwp[$s->kode_karyawan] ??= (string) (KaryawanRahasia::find($s->kode_karyawan)?->npwp ?? '');
                $pph = $r['pph'] ?? [];
                $baris[] = [
                    'Masa' => $p->periode->format('m/Y'), 'Kode' => $s->kode_karyawan, 'Nama' => $s->karyawan?->nama,
                    'NPWP' => $npwp[$s->kode_karyawan], 'PTKP' => $s->status_ptkp ?? '',
                    'Bruto' => (int) ($pph['bruto'] ?? 0),
                    'Kategori' => isset($pph['akhir']) ? 'Masa terakhir' : ($pph['kategori'] ?? ''),
                    'Tarif' => isset($pph['tarif']) ? str_replace('.', ',', $pph['tarif']).'%' : '',
                    'PPh 21' => (int) ($pph['pph'] ?? 0),
                    'Status paket' => PaketGaji::STATUS[$p->status] ?? $p->status,
                ];
                $k = $s->kode_karyawan;
                $ringkas[$k] ??= ['Kode' => $k, 'Nama' => $s->karyawan?->nama, 'NPWP' => $npwp[$k], 'PTKP' => $s->status_ptkp ?? '',
                    'Jumlah masa' => 0, 'Bruto' => 0, 'PPh 21' => 0];
                $ringkas[$k]['Jumlah masa']++;
                $ringkas[$k]['Bruto'] += (int) ($pph['bruto'] ?? 0);
                $ringkas[$k]['PPh 21'] += (int) ($pph['pph'] ?? 0);
            }
        }
        usort($ringkas, fn ($a, $b) => strcmp((string) $a['Nama'], (string) $b['Nama']));

        return ['baris' => $baris, 'ringkas' => $ringkas];
    }

    /** @return array{baris:list<array<string,mixed>>,ringkas:list<array<string,mixed>>} */
    public static function rekapBpjs(PaketGaji $paket): array
    {
        $baris = [];
        $per = [];
        foreach (self::slipPaket($paket) as $s) {
            $r = $s->dataRincian()['bpjs'] ?? [];
            $b = ['Kode' => $s->kode_karyawan, 'Nama' => $s->karyawan?->nama, 'Dasar upah' => (int) ($r['dasar_upah'] ?? 0)];
            foreach (AturanBpjs::PROGRAM as $p => $nama) {
                $x = $r['program'][$p] ?? null;
                $singkat = strtoupper($p === 'kesehatan' ? 'Kes' : $p);
                $b[$singkat.' yayasan'] = (int) ($x['yayasan'] ?? 0);
                if (! in_array($p, ['jkk', 'jkm'], true)) {   // JKK & JKM sepenuhnya ditanggung yayasan
                    $b[$singkat.' pegawai'] = (int) ($x['pegawai'] ?? 0);
                }
                $per[$p] ??= ['Program' => $nama, 'Peserta' => 0, 'Yayasan' => 0, 'Pegawai' => 0, 'Jumlah' => 0];
                if ($x) {
                    $per[$p]['Peserta']++;
                    $per[$p]['Yayasan'] += $x['yayasan'];
                    $per[$p]['Pegawai'] += $x['pegawai'];
                    $per[$p]['Jumlah'] += $x['yayasan'] + $x['pegawai'];
                }
            }
            $b['Total pegawai'] = (int) ($r['potongan_gaji'] ?? 0);
            $b['Total yayasan'] = (int) ($r['beban_yayasan'] ?? 0);
            $baris[] = $b;
        }

        return ['baris' => $baris, 'ringkas' => array_values($per)];
    }
}
