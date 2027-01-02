<?php

namespace Tests\Concerns;

use App\Models\RekeningKoran;
use App\Services\Modules\RekeningKoranService;
use Illuminate\Http\UploadedFile;

/** Account Statement BSI tiruan (rekening 7000000001, 22–23 Des 2026) & jalan pintas mengunggah/memproses. Butuh $this->admin. */
trait UnggahRekeningKoran
{
    /** @param list<array{0:string,1:string,2:string,3:int|float,4:string}> $baris  [waktu, FT, deskripsi, nominal, DB|CR] */
    private function koran(array $baris, string $judulFt = 'FT Number', string $rekening = '7000000001', string $pemilik = 'PESANTREN UJI', float $awal = 0, ?float $akhir = null): UploadedFile
    {
        $akhir ??= $awal + array_sum(array_map(fn ($b) => $b[4] === 'CR' ? $b[3] : -$b[3], $baris));
        $data = [["{$pemilik} / IDR"], ['Account', "'{$rekening}"], ['Date Period', '22 Dec 2026 - 23 Dec 2026'],
            ['Opening Balance', 'IDR '.number_format($awal, 2)], ['Closing Balance', 'IDR '.number_format($akhir, 2)],
            ['Date', $judulFt, 'Description', 'Currency', 'Amount', 'DB', 'CR', 'Balance']];
        foreach ($baris as [$w, $ft, $k, $n, $dk]) {
            $data[] = [$w, $ft, $k, 'IDR', number_format($n, 2), $dk === 'DB' ? 'DB' : '', $dk === 'CR' ? 'CR' : '', '1.00'];
        }
        $xml = '';
        foreach ($data as $r => $sel) {
            $xml .= '<row r="'.($r + 1).'">';
            foreach ($sel as $c => $v) {
                $xml .= $v === '' ? '' : '<c r="'.chr(65 + $c).($r + 1).'" t="inlineStr"><is><t>'.htmlspecialchars($v).'</t></is></c>';
            }
            $xml .= '</row>';
        }
        $path = tempnam(sys_get_temp_dir(), 'krn').'.xlsx';
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::CREATE);
        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'.$xml.'</sheetData></worksheet>');
        $zip->close();

        return new UploadedFile($path, 'Account Statement.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function unggahKoran(array $baris, mixed ...$lain): RekeningKoran
    {
        $this->actingAs($this->admin)->post(route('rekening_koran.unggah'), ['berkas' => $this->koran($baris, ...$lain)])
            ->assertSessionMissing('error')->assertSessionHasNoErrors();

        return RekeningKoran::latest('updated_at')->latest('id')->first();
    }

    /** @return list<string> rekomendasi tiap baris, menurut waktu */
    private function saran(RekeningKoran $k): array
    {
        return (new RekeningKoranService)->susun($k->fresh())['baris']->pluck('jenis')->all();
    }

    /**
     * Tekan Proses dengan rekomendasinya apa adanya, kecuali yang diganti.
     *
     * @param  array<string,array<string,mixed>>  $ganti  nomor FT → isian yang diubah
     */
    private function prosesKoran(RekeningKoran $k, array $ganti = [])
    {
        $pilihan = [];
        foreach ((new RekeningKoranService)->susun($k->fresh())['baris']->where('selesai', false) as $x) {
            $pilihan[$x['b']->id] = ($ganti[$x['b']->ft] ?? []) + ['saran' => $x['jenis'], 'pilih' => $x['jenis'], 'lawan' => $x['lawan'], 'catatan' => ''];
        }

        return $this->actingAs($this->admin)->post(route('rekening_koran.proses', $k->id), ['pilihan' => json_encode($pilihan)]);
    }
}
