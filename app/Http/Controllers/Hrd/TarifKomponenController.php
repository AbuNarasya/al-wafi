<?php

namespace App\Http\Controllers\Hrd;

use App\Http\Controllers\Controller;
use App\Models\Hrd\KomponenGaji;
use App\Models\Hrd\TarifKomponen;
use App\Services\Hrd\GajiService;
use App\Services\Hrd\HitungKomponen;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Tabel tarif komponen gaji, berlaku-mulai (HRD Lanjutan tahap B). Nominal terenkripsi → di balik brankas.hrd. */
class TarifKomponenController extends Controller
{
    public function show(string $kode): View
    {
        $c = $this->komponen($kode);
        $berlaku = (new HitungKomponen)->tarif(now())[$c->kode] ?? [];
        $label = HitungKomponen::kunciTabel($c);
        if ($c->cara_hitung === 'masa_kerja') {
            $label = collect(array_keys($berlaku))->map(fn ($b) => (int) $b)->sort()->mapWithKeys(fn ($b) => [(string) $b => "Mulai {$b} tahun"])->all();
        }
        $riwayat = TarifKomponen::with('pembuat')->where('kode_komponen', $c->kode)->orderByDesc('berlaku_mulai')->orderBy('id')->get()
            ->groupBy(fn ($r) => $r->berlaku_mulai->toDateString());

        return view('hrd.komponen.tarif', ['c' => $c, 'berlaku' => $berlaku, 'label' => $label, 'riwayat' => $riwayat,
            'namaKunci' => fn (string $k) => $label[$k] ?? ($c->cara_hitung === 'masa_kerja' ? "Mulai {$k} tahun" : $k)]);
    }

    public function simpan(Request $request, string $kode): RedirectResponse
    {
        $c = $this->komponen($kode);
        $data = $request->validate([
            'berlaku_mulai' => ['required', 'date'],
            'gaji' => ['array'],
            'gaji.*' => ['nullable', 'regex:/^\d{1,12}$/'],
            'tahun_baru' => ['array'],
            'tahun_baru.*' => ['nullable', 'integer', 'min:0', 'max:60'],
            'gaji_baru' => ['array'],
            'gaji_baru.*' => ['nullable', 'regex:/^\d{1,12}$/'],
        ], ['regex' => 'Nominal harus angka rupiah utuh.', 'tahun_baru.*' => 'Batas masa kerja diisi angka tahun, 0 sampai 60.']);

        $nilai = $data['gaji'] ?? [];
        if ($c->cara_hitung === 'masa_kerja') {
            $nilai = array_filter($nilai, fn ($k) => ctype_digit((string) $k), ARRAY_FILTER_USE_KEY);
            foreach ($data['tahun_baru'] ?? [] as $i => $tahun) {
                if ($tahun !== null && ($data['gaji_baru'][$i] ?? null) !== null) {
                    $nilai[(string) (int) $tahun] = $data['gaji_baru'][$i];
                }
            }
        } else {
            $nilai = array_intersect_key($nilai, HitungKomponen::kunciTabel($c));
        }

        $tgl = Carbon::parse($data['berlaku_mulai']);
        $n = DB::transaction(function () use ($c, $nilai, $tgl, $request) {
            $berlaku = (new HitungKomponen)->tarif($tgl)[$c->kode] ?? [];
            $n = 0;
            foreach ($nilai as $kunci => $v) {
                $baru = GajiService::normal($v);
                $lama = isset($berlaku[$kunci]) ? (string) $berlaku[$kunci] : null;
                if ($baru === $lama) {
                    continue;
                }
                TarifKomponen::updateOrCreate(['kode_komponen' => $c->kode, 'kunci' => (string) $kunci, 'berlaku_mulai' => $tgl->toDateString()],
                    ['nominal' => $baru, 'dibuat_oleh' => $request->user()->id_pengguna]);
                $n++;
            }

            return $n;
        });

        return redirect()->route('hrd.komponen.tarif', $c->kode)->with('status', $n
            ? "{$n} baris tarif disimpan, berlaku mulai ".$tgl->format('d/m/Y').'. Paket gaji yang masih Draf perlu dihitung ulang.'
            : 'Tidak ada yang berubah dari tarif yang berlaku pada tanggal itu.');
    }

    private function komponen(string $kode): KomponenGaji
    {
        $c = KomponenGaji::findOrFail($kode);
        abort_unless($c->bertarif(), 404);

        return $c;
    }
}
