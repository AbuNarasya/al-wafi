<?php

namespace App\Http\Controllers\Hrd;

use App\Http\Controllers\Controller;
use App\Models\Hrd\GajiKaryawan;
use App\Models\Hrd\KomponenGaji;
use App\Models\Hrd\TemplatGaji;
use App\Models\Karyawan;
use App\Services\Hrd\GajiService;
use App\Services\Hrd\HitungKomponen;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Gaji tetap per karyawan, berlaku-mulai (HRD Fase 3). Seluruh layar di balik middleware brankas.hrd.
 */
class GajiKaryawanController extends Controller
{
    public function index(Request $request): View
    {
        $tanggal = $this->tanggal($request->query('per'));
        $semua = $request->boolean('semua');
        $karyawan = Karyawan::with('bagian')
            ->when(! $semua, fn ($q) => $q->where('status', 'aktif'))
            ->orderBy('nama')->get();
        $h = new HitungKomponen;

        return view('hrd.gaji.index', [
            'rows' => $karyawan->map(fn ($k) => [$k, ($n = $h->nominal($k, $tanggal)) ? GajiService::rekap(array_map('strval', $n), $h->komponen) : null]),
            'tanggal' => $tanggal,
            'semua' => $semua,
        ]);
    }

    public function show(Request $request, string $kode): View
    {
        $k = Karyawan::with(['bagian', 'unitBisnis'])->findOrFail($kode);
        $h = new HitungKomponen;
        $komponenSemua = $h->komponen;
        $hitungan = $h->nilai($k, now());
        $ketetapan = GajiService::ketetapan($k->kode, now());
        $berlaku = $hitungan['baris'];
        // Urut seperti di slip: pendapatan dulu, lalu urutan komponen.
        uksort($berlaku, fn ($a, $b) => [($komponenSemua[$a]->jenis ?? '') === 'potongan', $komponenSemua[$a]->urutan ?? 0, $a]
            <=> [($komponenSemua[$b]->jenis ?? '') === 'potongan', $komponenSemua[$b]->urutan ?? 0, $b]);

        $templatList = TemplatGaji::where('aktif', true)->orderBy('nama')->get();
        $templat = $request->filled('templat')
            ? TemplatGaji::with('rinci')->find((int) $request->query('templat'))
            : null;
        $saran = $k->golongan ? $templatList->firstWhere('golongan', $k->golongan) : null;

        // Isian form: nilai yang berlaku sekarang, ditimpa nilai templat bila dipilih (komponen yang tak ada
        // di templat tetap seperti sekarang — tak ikut terhenti diam-diam).
        $isian = array_merge(array_map(fn ($v) => $v['nominal'], $ketetapan), $templat ? array_intersect_key($templat->nominal(), $komponenSemua->where('cara_hitung', 'tetap')->all()) : []);
        $komponen = KomponenGaji::perOrangAktif();
        $otomatis = [];
        foreach ($komponen as $c) {
            $otomatis[$c->kode] = $c->cara_hitung === 'satuan' ? ($h->tarif(now())[$c->kode]['umum'] ?? null) : $h->nilaiOtomatis($k, $c, now());
        }
        $komponen = $komponen->concat($komponenSemua->only(array_keys($berlaku))->reject(fn ($c) => $komponen->contains('kode', $c->kode)));

        return view('hrd.gaji.show', [
            'k' => $k,
            'berlaku' => $berlaku,
            'ketetapan' => $ketetapan,
            'otomatis' => $otomatis,
            'catatan' => $hitungan['catatan'],
            'rekap' => GajiService::rekap(array_map(fn ($b) => (string) $b['nominal'], $berlaku), $komponenSemua),
            'komponen' => $komponen,
            'komponenSemua' => $komponenSemua,
            'isian' => $isian,
            'templatList' => $templatList,
            'templat' => $templat,
            'saran' => $saran,
            'riwayat' => GajiKaryawan::with(['komponen', 'pembuat'])->where('kode_karyawan', $k->kode)
                ->orderByDesc('berlaku_mulai')->orderBy('kode_komponen')->get()->groupBy(fn ($r) => $r->berlaku_mulai->toDateString()),
        ]);
    }

    public function tetapkan(Request $request, string $kode): RedirectResponse
    {
        $k = Karyawan::findOrFail($kode);
        $data = $request->validate([
            'berlaku_mulai' => ['required', 'date'],
            'keterangan' => ['nullable', 'string', 'max:500'],
            'gaji' => ['array'],
            'gaji.*' => ['nullable', 'regex:/^\d{1,12}$/'],
            'mode' => ['array'],
            'mode.*' => ['in:otomatis,manual'],
        ], ['gaji.*.regex' => 'Nominal harus angka rupiah utuh.']);

        $n = GajiService::tetapkan($k, $data['berlaku_mulai'], $data['gaji'] ?? [], $data['keterangan'] ?? null, $request->user(), $data['mode'] ?? []);

        return redirect()->route('hrd.gaji.show', $k->kode)->with('status', $n
            ? "{$n} komponen ditetapkan, berlaku mulai ".Carbon::parse($data['berlaku_mulai'])->format('d/m/Y').'.'
            : 'Tidak ada yang berubah dari gaji yang berlaku pada tanggal itu.');
    }

    private function tanggal(?string $v): Carbon
    {
        try {
            return $v ? Carbon::parse($v)->startOfDay() : now()->startOfDay();
        } catch (\Throwable) {
            return now()->startOfDay();
        }
    }
}
