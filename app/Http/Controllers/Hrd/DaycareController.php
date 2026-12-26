<?php

namespace App\Http\Controllers\Hrd;

use App\Exceptions\AppException;
use App\Http\Controllers\Controller;
use App\Models\Hrd\Daycare;
use App\Models\Hrd\DaycareBulan;
use App\Models\Hrd\PaketGaji;
use App\Models\Karyawan;
use App\Services\Hrd\DaycareService;
use App\Services\Hrd\PotonganTerhubung;
use App\Support\Audit\Jejak;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Layar petugas daycare (HRD Lanjutan tahap C): isi per bulan, lalu kunci. Tanpa brankas, tanpa angka gaji. */
class DaycareController extends Controller
{
    public function index(Request $request): View
    {
        $periode = $this->periode((string) $request->query('bulan', now()->format('Y-m')));
        $rows = Daycare::with(['karyawan', 'pembuat'])->whereDate('periode', $periode->toDateString())->get()->sortBy(fn ($d) => [$d->karyawan?->nama, $d->nama_anak])->values();

        return view('hrd.daycare.index', [
            'bulan' => $periode->format('Y-m'), 'namaBulan' => PaketGaji::namaBulan($periode), 'rows' => $rows,
            'kunci' => $kunci = DaycareBulan::with('pengunci')->find($periode->toDateString()),
            'terpakai' => $kunci && PotonganTerhubung::terpakai('daycare', $rows->pluck('id')->all()),
            'karyawan' => Karyawan::where('status', 'aktif')->orderBy('nama')->pluck('nama', 'kode')->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'bulan' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'kode_karyawan' => ['required', Rule::exists('karyawan', 'kode')->where('status', 'aktif')],
            'nama_anak' => ['required', 'string', 'max:255'],
            'hari' => ['nullable', 'regex:/^\d{1,2}([.,]\d)?$/'],
            'nominal' => ['required', 'integer', 'min:1', 'max:999999999'],
            'catatan' => ['nullable', 'string', 'max:255'],
        ], ['hari.regex' => 'Jumlah hari diisi angka, mis. 20 atau 12,5.', 'nominal.min' => 'Nominal harus lebih dari 0.'],
            ['kode_karyawan' => 'Karyawan', 'nama_anak' => 'Nama anak']);
        $hari = filled($d['hari'] ?? null) ? str_replace(',', '.', $d['hari']) : null;
        if ($hari !== null && (float) $hari > 31) {
            return back()->withInput()->with('error', 'Jumlah hari paling banyak 31.');
        }

        return $this->jalankan($d['bulan'], fn ($p) => DaycareService::tambah($p, ['kode_karyawan' => $d['kode_karyawan'], 'nama_anak' => trim($d['nama_anak']),
            'hari' => $hari, 'nominal' => (int) $d['nominal'], 'catatan' => $d['catatan'] ?? null], $request->user()), 'Daycare '.trim($d['nama_anak']).' dicatat.');
    }

    public function destroy(int $id): RedirectResponse
    {
        $d = Daycare::findOrFail($id);

        return $this->jalankan($d->periode->format('Y-m'), fn () => DaycareService::hapus($d), "Daycare {$d->nama_anak} dihapus.");
    }

    public function kunci(Request $request): RedirectResponse
    {
        return $this->jalankan((string) $request->input('bulan'), function ($p) use ($request) {
            DaycareService::kunci($p, $request->user());
            Jejak::catat('kunci_daycare', ['modul' => 'hrd-daycare', 'ref_jenis' => 'DaycareBulan', 'ref_id' => $p->format('Y-m'), 'id_pengguna' => $request->user()->id_pengguna]);
        }, 'Bulan ini dikunci. Nominalnya masuk potongan gaji saat HRD menghitung slip.');
    }

    public function buka(Request $request): RedirectResponse
    {
        return $this->jalankan((string) $request->input('bulan'), function ($p) use ($request) {
            DaycareService::buka($p);
            Jejak::catat('buka_kunci_daycare', ['modul' => 'hrd-daycare', 'ref_jenis' => 'DaycareBulan', 'ref_id' => $p->format('Y-m'), 'id_pengguna' => $request->user()->id_pengguna]);
        }, 'Kunci dibuka. Kunci lagi sesudah selesai, supaya masuk potongan gaji.');
    }

    private function jalankan(string $bulan, callable $f, string $pesan): RedirectResponse
    {
        $p = $this->periode($bulan);
        try {
            $f($p);
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('hrd.daycare.index', ['bulan' => $p->format('Y-m')])->with('status', $pesan);
    }

    private function periode(string $bulan): Carbon
    {
        abort_unless(preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $bulan), 404);

        return Carbon::parse($bulan.'-01');
    }
}
