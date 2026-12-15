<?php

namespace App\Http\Controllers\Hrd;

use App\Exceptions\AppException;
use App\Http\Controllers\Controller;
use App\Models\Hrd\KomponenGaji;
use App\Models\Karyawan;
use App\Services\Hrd\Bpjs;
use App\Services\Hrd\GajiService;
use App\Services\Hrd\Pph21;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Simulasi PPh 21 setahun per karyawan (HRD Fase 4) — di balik brankas.hrd karena memakai gaji.
 * Tidak menyimpan apa pun: alat cocok-hitung untuk HRD & keuangan sebelum penggajian (Fase 7).
 *
 * Penghasilan tetap tiap bulan = komponen PENDAPATAN ber-"kena PPh 21" yang berlaku pada akhir bulan.
 * BPJS (Fase 5) dihitung otomatis per bulan bila dicentang: premi Kesehatan/JKK/JKM yayasan menambah bruto,
 * iuran JHT/JP pegawai mengurangi neto. Sisanya (tidak tetap, premi/iuran lain, zakat) diisi manual.
 * Isian dikirim lewat POST di bawah nama `gaji[...]` (tak ikut di-flash ke sesi, tak tercatat di URL).
 */
class SimulasiPph21Controller extends Controller
{
    public function form(Request $request): View
    {
        return $this->tampil($request, null);
    }

    public function hitung(Request $request): View
    {
        $data = $request->validate([
            'karyawan' => ['required', 'string'],
            'tahun' => ['required', 'integer', 'min:2024', 'max:2100'],
            'status_ptkp' => ['required', Rule::in(array_keys(Pph21::KATEGORI))],
            'bulan_mulai' => ['required', 'integer', 'min:1', 'max:12'],
            'bulan_akhir' => ['required', 'integer', 'min:1', 'max:12', 'gte:bulan_mulai'],
            'masa_terakhir' => ['nullable', 'boolean'],
            'bpjs' => ['nullable', 'boolean'],
            'gaji' => ['array'],
            'gaji.premi' => ['nullable', 'regex:/^\d{1,12}$/'],
            'gaji.iuran' => ['nullable', 'regex:/^\d{1,12}$/'],
            'gaji.zakat' => ['nullable', 'regex:/^\d{1,12}$/'],
            'gaji.tambahan' => ['array'],
            'gaji.tambahan.*' => ['nullable', 'regex:/^\d{1,12}$/'],
        ], ['regex' => 'Nominal harus angka rupiah utuh.']);

        return $this->tampil($request, $data);
    }

    private function tampil(Request $request, ?array $data): View
    {
        $karyawan = Karyawan::where('status', 'aktif')->orderBy('nama')->get(['kode', 'nama', 'status_ptkp']);
        $k = Karyawan::find($data['karyawan'] ?? $request->query('karyawan'));
        $tahun = (int) ($data['tahun'] ?? $request->query('tahun', now()->year));
        $tetap = $k ? $this->brutoTetap($k->kode, $tahun) : [];

        $hasil = null;
        $galat = null;
        if ($data && $k) {
            $gaji = $data['gaji'] ?? [];
            $premi = (int) ($gaji['premi'] ?? 0);
            $denganBpjs = (bool) ($data['bpjs'] ?? false);
            $bruto = [];
            $bpjs = [];
            $iuranBpjs = 0;
            for ($b = (int) $data['bulan_mulai']; $b <= (int) $data['bulan_akhir']; $b++) {
                $premiBpjs = 0;
                if ($denganBpjs) {
                    $bpjs[$b] = Bpjs::untuk($k->kode, Carbon::create($tahun, $b)->endOfMonth());
                    $premiBpjs = $bpjs[$b]['premi_bruto'];
                    $iuranBpjs += $bpjs[$b]['pengurang_neto'];
                }
                $bruto[$b] = $tetap[$b] + $premiBpjs + $premi + (int) ($gaji['tambahan'][$b] ?? 0);
            }
            $n = count($bruto);
            try {
                $aturan = Pph21::aturan(Carbon::create($tahun, (int) $data['bulan_akhir'])->endOfMonth());
                $hasil = Pph21::setahun($bruto, $data['status_ptkp'], $aturan, (bool) ($data['masa_terakhir'] ?? false),
                    $iuranBpjs + $n * (int) ($gaji['iuran'] ?? 0), $n * (int) ($gaji['zakat'] ?? 0));
                $hasil['aturan'] = $aturan;
                $hasil['bpjs'] = $bpjs;
            } catch (AppException $e) {
                $galat = $e->getMessage();
            }
        } elseif ($data && ! $k) {
            throw ValidationException::withMessages(['karyawan' => 'Karyawan tidak ditemukan.']);
        }

        return view('hrd.pph21.simulasi', [
            'karyawan' => $karyawan,
            'k' => $k,
            'tahun' => $tahun,
            'tetap' => $tetap,
            'isian' => $data ?? [],
            'hasil' => $hasil,
            'galat' => $galat,
            'bulanNama' => self::BULAN,
        ]);
    }

    public const BULAN = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    /** @return array<int,int> bulan => jumlah pendapatan tetap ber-"kena PPh 21" yang berlaku pada akhir bulan */
    private function brutoTetap(string $kode, int $tahun): array
    {
        $kena = KomponenGaji::where('jenis', 'pendapatan')->where('kena_pph', true)->pluck('kode')->flip();
        $hasil = [];
        for ($b = 1; $b <= 12; $b++) {
            $berlaku = GajiService::berlaku($kode, Carbon::create($tahun, $b)->endOfMonth());
            $hasil[$b] = array_sum(array_map(fn ($v) => (int) $v['nominal'], array_intersect_key($berlaku, $kena->all())));
        }

        return $hasil;
    }
}
