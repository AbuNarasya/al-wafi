<?php

namespace App\Http\Controllers\Hrd;

use App\Http\Controllers\Controller;
use App\Models\Hrd\PaketGaji;
use App\Models\Hrd\SlipGaji;
use App\Services\Hrd\BrankasHrd;
use App\Services\Hrd\LaporanGaji;
use App\Support\Export\Exporter;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Slip & laporan gaji (HRD Fase 8) — di balik brankas.hrd. Setiap cetak/unduh dicatat di log akses brankas
 * (kejadian `unduh`): begitu keluar dari aplikasi, data gaji tak lagi terkendali.
 */
class LaporanGajiController extends Controller
{
    // ── Slip ─────────────────────────────────────────────────────────────

    /** Satu slip (?slip) atau semua slip paket; ?pdf=1 → berkas PDF, selain itu halaman cetak. */
    public function cetakSlip(Request $request, int $id): Response
    {
        $paket = PaketGaji::findOrFail($id);
        $q = SlipGaji::where('id_paket', $paket->id)->with(['karyawan.unitBisnis', 'bagian', 'paket']);
        if ($request->filled('slip')) {
            $q->whereKey((int) $request->query('slip'));
        }
        $slip = $q->get()->sortBy(fn ($s) => $s->karyawan?->nama)->values();
        abort_if($slip->isEmpty(), 404);

        $pdf = $request->boolean('pdf');
        $siapa = $slip->count() === 1 ? $slip->first()->karyawan?->nama : $slip->count().' karyawan';
        BrankasHrd::catatUnduh(($pdf ? 'PDF' : 'Cetak').' slip gaji '.$paket->namaPeriode().' — '.$siapa);

        $html = view('hrd.penggajian.slip-cetak', [
            'slip' => $slip->map(fn ($s) => LaporanGaji::dataSlip($s))->all(),
            'lembaga' => LaporanGaji::lembaga(),
            'pdf' => $pdf,
        ])->render();
        if (! $pdf) {
            return response($html);
        }

        $opsi = new Options;
        $opsi->set('isRemoteEnabled', false);
        $opsi->set('defaultFont', 'DejaVu Sans');
        $dompdf = new Dompdf($opsi);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A5', 'portrait');
        $dompdf->render();
        $nama = 'Slip-Gaji-'.$paket->periode->format('Y-m').($slip->count() === 1 ? '-'.$slip->first()->kode_karyawan : '').'.pdf';

        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$nama.'"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    // ── Laporan ──────────────────────────────────────────────────────────

    public function rekap(Request $request): Response
    {
        $paket = $this->paket($request);
        $data = $paket ? LaporanGaji::rekapGaji($paket) : ['baris' => [], 'ringkas' => []];

        return $this->tampil($request, 'rekap', 'Rekap Gaji'.($paket ? ' '.$paket->namaPeriode() : ''), $data, [
            'paketList' => PaketGaji::orderByDesc('periode')->get(), 'paket' => $paket,
            'judulRingkas' => 'Per unit & bagian',
        ]);
    }

    public function pph21(Request $request): Response
    {
        $tahun = (int) $request->query('tahun', now()->year);
        $semua = $request->boolean('semua');

        return $this->tampil($request, 'pph21', "Rekap PPh 21 {$tahun}", LaporanGaji::rekapPph21($tahun, $semua), [
            'tahun' => $tahun, 'semua' => $semua, 'judulRingkas' => 'Setahun per karyawan',
        ]);
    }

    public function bpjs(Request $request): Response
    {
        $paket = $this->paket($request);
        $data = $paket ? LaporanGaji::rekapBpjs($paket) : ['baris' => [], 'ringkas' => []];

        return $this->tampil($request, 'bpjs', 'Rekap BPJS'.($paket ? ' '.$paket->namaPeriode() : ''), $data, [
            'paketList' => PaketGaji::orderByDesc('periode')->get(), 'paket' => $paket,
            'judulRingkas' => 'Per program',
        ]);
    }

    private function paket(Request $request): ?PaketGaji
    {
        return $request->filled('paket')
            ? PaketGaji::find((int) $request->query('paket'))
            : (PaketGaji::whereIn('status', LaporanGaji::FINAL)->orderByDesc('periode')->first() ?? PaketGaji::orderByDesc('periode')->first());
    }

    /** Layar tabel, atau unduhan bila ?format= (bagian=ringkas untuk tabel ringkasan). */
    private function tampil(Request $request, string $jenis, string $judul, array $data, array $lain): Response
    {
        if ($request->filled('format')) {
            $ringkas = $request->query('bagian') === 'ringkas';
            $baris = $ringkas ? $data['ringkas'] : $data['baris'];
            if ($request->query(Exporter::PARAM_KOLOM) !== Exporter::MINTA_DAFTAR) {
                BrankasHrd::catatUnduh('Unduh '.strtoupper((string) $request->query('format')).' '.$judul.($ringkas ? ' (ringkasan)' : ''));
            }

            $res = Exporter::download((string) $request->query('format'), 'Laporan-Gaji-'.$jenis, $judul, $baris);
            $res->headers->set('Cache-Control', 'no-store, private');

            return $res;
        }

        return response()->view('hrd.laporan-gaji.index', $lain + [
            'jenis' => $jenis, 'judul' => $judul, 'baris' => $data['baris'], 'ringkas' => $data['ringkas'],
        ]);
    }
}
