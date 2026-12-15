<?php

namespace App\Http\Controllers\Hrd;

use App\Exceptions\AppException;
use App\Http\Controllers\Controller;
use App\Models\Hrd\KomponenGaji;
use App\Models\Hrd\PaketGaji;
use App\Models\Hrd\Pph21Awal;
use App\Models\Hrd\SlipGaji;
use App\Services\Hrd\Penggajian;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Proses gaji bulanan (HRD Fase 6a) — paket per bulan & slip per karyawan. Di balik brankas.hrd.
 * Isian angka memakai nama `gaji[...]` (tak di-flash ke sesi).
 */
class PenggajianController extends Controller
{
    public function index(): View
    {
        return view('hrd.penggajian.index', [
            'paket' => PaketGaji::withCount('slip')->orderByDesc('periode')->get(),
            'usulan' => (PaketGaji::max('periode') ? \Illuminate\Support\Carbon::parse(PaketGaji::max('periode'))->addMonth() : now())->format('Y-m'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['periode' => ['required', 'date_format:Y-m']]);

        return $this->jalankan(function () use ($data, $request) {
            $paket = Penggajian::buatPaket($data['periode'], $request->user());

            return redirect()->route('hrd.penggajian.show', $paket->id)
                ->with('status', 'Paket gaji '.$paket->namaPeriode().' dibuat dengan '.$paket->slip()->count().' slip.');
        });
    }

    public function show(int $id): View
    {
        $paket = PaketGaji::findOrFail($id);
        $slip = $paket->slip()->with(['karyawan', 'bagian'])->get()->sortBy(fn ($s) => $s->karyawan?->nama)->values();

        return view('hrd.penggajian.show', ['paket' => $paket, 'slip' => $slip, 'total' => Penggajian::total($slip)]);
    }

    public function hitungUlang(int $id): RedirectResponse
    {
        $paket = PaketGaji::findOrFail($id);

        return $this->jalankan(function () use ($paket) {
            $baru = Penggajian::hitungUlang($paket);

            return back()->with('status', 'Semua slip dihitung ulang'.($baru ? "; {$baru} karyawan baru ditambahkan" : '').'.');
        });
    }

    public function ajukan(Request $request, int $id): RedirectResponse
    {
        $paket = PaketGaji::findOrFail($id);

        return $this->jalankan(function () use ($paket, $request) {
            \App\Services\Hrd\JurnalGaji::ajukan($paket, $request->user());

            return back()->with('status', 'Paket gaji '.$paket->namaPeriode().' diajukan ke keuangan. Slip terkunci sampai diputus.');
        });
    }

    public function destroy(int $id): RedirectResponse
    {
        $paket = PaketGaji::findOrFail($id);

        return $this->jalankan(function () use ($paket) {
            $nama = $paket->namaPeriode();
            Penggajian::hapusPaket($paket);

            return redirect()->route('hrd.penggajian.index')->with('status', "Paket gaji {$nama} dihapus.");
        });
    }

    public function slip(int $id, int $slip): View
    {
        $s = $this->ambilSlip($id, $slip);

        return view('hrd.penggajian.slip', [
            'paket' => $s->paket,
            's' => $s,
            'r' => $s->dataRincian(),
            'isian' => $s->dataIsian(),
            'tidakTetap' => KomponenGaji::where('sifat', 'tidak_tetap')->where('aktif', true)->orderBy('jenis')->orderBy('urutan')->get(),
        ]);
    }

    public function simpanSlip(Request $request, int $id, int $slip): RedirectResponse
    {
        $s = $this->ambilSlip($id, $slip);
        $data = $request->validate([
            'gaji' => ['array'],
            'gaji.tambahan' => ['array'],
            'gaji.tambahan.*' => ['nullable', 'regex:/^\d{1,12}$/'],
            'gaji.cicilan' => ['array'],
            'gaji.cicilan.*' => ['nullable', 'regex:/^\d{1,12}$/'],
        ], ['regex' => 'Nominal harus angka rupiah utuh.']);

        return $this->jalankan(function () use ($s, $data) {
            Penggajian::simpanIsian($s, $data['gaji']['tambahan'] ?? [], $data['gaji']['cicilan'] ?? []);

            return back()->with('status', 'Slip '.$s->karyawan->nama.' disimpan & dihitung ulang.');
        });
    }

    public function keluarkan(int $id, int $slip): RedirectResponse
    {
        $s = $this->ambilSlip($id, $slip);

        return $this->jalankan(function () use ($s, $id) {
            $nama = $s->karyawan->nama;
            Penggajian::keluarkanSlip($s);

            return redirect()->route('hrd.penggajian.show', $id)
                ->with('status', "{$nama} dikeluarkan dari paket. \"Hitung ulang\" akan memasukkannya kembali bila masih layak digaji.");
        });
    }

    // ── Saldo awal PPh 21 (penggajian di luar aplikasi pada tahun berjalan) ──

    public function saldoAwal(Request $request): View
    {
        $tahun = (int) $request->query('tahun', now()->year);

        return view('hrd.penggajian.saldo-awal', [
            'tahun' => $tahun,
            'karyawan' => \App\Models\Karyawan::where('status', 'aktif')->orderBy('nama')->get(),
            'awal' => Pph21Awal::where('tahun', $tahun)->get()->keyBy('kode_karyawan'),
        ]);
    }

    public function simpanSaldoAwal(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'tahun' => ['required', 'integer', 'min:2024', 'max:2100'],
            'bulan' => ['array'],
            'bulan.*' => ['nullable', 'integer', 'min:0', 'max:11'],
            'gaji' => ['array'],
            'gaji.*' => ['array'],
            'gaji.*.*' => ['nullable', 'regex:/^\d{1,12}$/'],
        ], ['regex' => 'Nominal harus angka rupiah utuh.']);

        $n = 0;
        foreach ($data['bulan'] ?? [] as $kode => $bulan) {
            $g = $data['gaji'][$kode] ?? [];
            $kosong = ! $bulan && ($g['bruto'] ?? '') === '' && ($g['pph'] ?? '') === '' && ($g['iuran'] ?? '') === '';
            $row = Pph21Awal::firstOrNew(['kode_karyawan' => $kode, 'tahun' => $data['tahun']]);
            if ($kosong) {
                if ($row->exists) {
                    $row->delete();
                    $n++;
                }

                continue;
            }
            $row->fill(['jumlah_bulan' => (int) $bulan, 'bruto' => (string) (int) ($g['bruto'] ?? 0), 'pph' => (string) (int) ($g['pph'] ?? 0),
                'iuran_pensiun' => (string) (int) ($g['iuran'] ?? 0), 'diubah_oleh' => $request->user()->id_pengguna])->save();
            $n++;
        }

        return redirect()->route('hrd.penggajian.saldo_awal', ['tahun' => $data['tahun']])
            ->with('status', "Saldo awal PPh 21 {$data['tahun']} disimpan ({$n} karyawan). Hitung ulang paket Desember / bulan keluar agar ikut terpakai.");
    }

    private function ambilSlip(int $id, int $slip): SlipGaji
    {
        return SlipGaji::with(['paket', 'karyawan', 'bagian'])->where('id_paket', $id)->findOrFail($slip);
    }

    private function jalankan(callable $f): RedirectResponse
    {
        try {
            return $f();
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }
}
