<?php

namespace Tests\Feature\Hrd;

use App\Models\Hrd\AturanPph21;
use App\Services\Hrd\Pph21;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * HRD Fase 4 — mesin hitung PPh 21. Angka patokan = contoh resmi Lampiran PMK 168/2023 (dibaca dari
 * JDIH BPK 15 Des 2026) dan tabel TER Lampiran PP 58/2023. Hasil harus sama persis sampai rupiahnya.
 */
class Pph21Test extends TestCase
{
    use RefreshDatabase;

    private function aturan(): AturanPph21
    {
        return Pph21::aturan(Carbon::parse('2024-06-01'));
    }

    public function test_contoh_tuan_a_pmk_168_setahun_penuh_k0(): void
    {
        // Gaji 10 jt + tunjangan 20 jt + JKK/JKM 80 rb; lembur Feb & Mei 5 jt; bonus Juli 20 jt; THR Des 60 jt.
        $bruto = array_fill(1, 12, 30080000);
        $bruto[2] = $bruto[5] = 35080000;
        $bruto[7] = 50080000;
        $bruto[12] = 90080000;

        $h = Pph21::setahun($bruto, 'K/0', $this->aturan(), true, 12 * 100000, 12 * 200000);

        $this->assertSame(['kategori' => 'A', 'tarif' => '13', 'pph' => 3910400], array_diff_key($h['bulanan'][1], ['bruto' => 0]));
        $this->assertSame(4911200, $h['bulanan'][2]['pph']);
        $this->assertSame('18', $h['bulanan'][7]['tarif']);
        $this->assertSame(9014400, $h['bulanan'][7]['pph']);
        $this->assertArrayNotHasKey(12, $h['bulanan']);

        $a = $h['akhir'];
        $this->assertSame(450960000, $a['bruto_setahun']);
        $this->assertSame(6000000, $a['biaya_jabatan']);
        $this->assertSame(441360000, $a['neto']);
        $this->assertSame(58500000, $a['ptkp']);
        $this->assertSame(382860000, $a['pkp']);
        $this->assertSame([3000000, 28500000, 33215000], array_column($a['lapisan'], 'pajak'));
        $this->assertSame(64715000, $a['pph_setahun']);
        $this->assertSame(50120000, $a['pph_sebelumnya']);
        $this->assertSame(14595000, $a['pph_akhir']);
    }

    public function test_contoh_tuan_b_pmk_168_mulai_september_lebih_dipotong(): void
    {
        $h = Pph21::setahun([9 => 15500000, 10 => 15500000, 11 => 15500000, 12 => 15500000], 'TK/0', $this->aturan(), true, 4 * 100000);

        $this->assertSame(['bruto' => 15500000, 'kategori' => 'A', 'tarif' => '7', 'pph' => 1085000], $h['bulanan'][9]);
        $a = $h['akhir'];
        $this->assertSame(62000000, $a['bruto_setahun']);
        $this->assertSame(2000000, $a['biaya_jabatan']);   // maks 4 × Rp500.000
        $this->assertSame(59600000, $a['neto']);
        $this->assertSame(5600000, $a['pkp']);
        $this->assertSame(280000, $a['pph_setahun']);
        $this->assertSame(3255000, $a['pph_sebelumnya']);
        $this->assertSame(-2975000, $a['pph_akhir']);       // lebih dipotong → dikembalikan
    }

    public function test_batas_ter_sampai_dengan_inklusif_dan_kategori(): void
    {
        $a = $this->aturan();
        $this->assertSame('0', Pph21::bulanan(5400000, 'TK/0', $a)['tarif']);
        $this->assertSame('0.25', Pph21::bulanan(5400001, 'TK/0', $a)['tarif']);
        $this->assertSame('0', Pph21::bulanan(6200000, 'K/1', $a)['tarif']);      // kategori B
        $this->assertSame('B', Pph21::bulanan(1, 'TK/3', $a)['kategori']);
        $this->assertSame('C', Pph21::bulanan(1, 'K/3', $a)['kategori']);
        $this->assertSame('0', Pph21::bulanan(6600000, 'K/3', $a)['tarif']);
        $this->assertSame('34', Pph21::bulanan(2000000000, 'K/3', $a)['tarif']);
        // Ujung tiap tabel: jumlah baris & tarif tertinggi
        $this->assertCount(44, $a->ter['A']);
        $this->assertCount(40, $a->ter['B']);
        $this->assertCount(41, $a->ter['C']);
        $this->assertSame(1250, Pph21::persenDari(500000, '0.25'));
    }

    public function test_ptkp_dan_pasal17_lapisan_atas(): void
    {
        $a = $this->aturan();
        $this->assertSame(54000000, Pph21::ptkp('TK/0', $a));
        $this->assertSame(72000000, Pph21::ptkp('K/3', $a));
        $p = Pph21::pasal17(6000000000, $a);
        // 3 jt + 28,5 jt + 62,5 jt + 1,35 M + 350 jt
        $this->assertSame(3000000 + 28500000 + 62500000 + 1350000000 + 350000000, $p['total']);
        $this->assertSame(0, Pph21::pasal17(0, $a)['total']);
    }

    public function test_aturan_baru_berlaku_mulai_menggantikan_yang_lama(): void
    {
        $lama = $this->aturan();
        AturanPph21::create(['berlaku_mulai' => '2027-01-01', 'ptkp_dasar' => 60000000] + collect($lama->toArray())
            ->except(['id', 'berlaku_mulai', 'ptkp_dasar', 'created_at', 'updated_at'])->all());

        $this->assertSame(54000000, Pph21::ptkp('TK/0', Pph21::aturan(Carbon::parse('2026-12-31'))));
        $this->assertSame(60000000, Pph21::ptkp('TK/0', Pph21::aturan(Carbon::parse('2027-01-01'))));
    }
}
