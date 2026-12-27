<?php

namespace App\Http\Controllers\Hrd;

use App\Exceptions\AppException;
use App\Http\Controllers\Controller;
use App\Models\Hrd\KomponenGaji;
use App\Models\Hrd\PaketGaji;
use App\Models\Hrd\Pph21Awal;
use App\Models\Hrd\Rapel;
use App\Models\Hrd\SlipGaji;
use App\Services\Hrd\Penggajian;
use App\Services\Hrd\RapelGaji;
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

        return view('hrd.penggajian.show', ['paket' => $paket, 'slip' => $slip, 'total' => Penggajian::total($slip),
            'usulanRapel' => Rapel::where('id_paket', $paket->id)->where('status', 'usulan')->count()]);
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
            'bulanan' => KomponenGaji::where('cara_hitung', 'bulanan')->where('aktif', true)->orderBy('jenis')->orderBy('urutan')->get(),
            'persatuan' => KomponenGaji::where('cara_hitung', 'satuan')->where('aktif', true)->orderBy('jenis')->orderBy('urutan')->get(),
            'terhitung' => KomponenGaji::where('cara_hitung', '!=', 'bulanan')->where('aktif', true)->orderBy('jenis')->orderBy('urutan')->orderBy('kode')->get(),
            'hadir' => ($rk = \App\Services\Hrd\Absensi::untukSlip($s->kode_karyawan, $s->paket->periode)) ? \App\Services\Hrd\Absensi::hariHadir($rk) : null,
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
            'gaji.terhubung' => ['array'],
            'gaji.terhubung.*' => ['nullable', 'regex:/^\d{1,12}$/'],
            'gaji.timpa' => ['array'],
            'gaji.timpa.*' => ['nullable', 'regex:/^\d{1,12}$/'],
            'gaji.bpjs' => ['array'],
            'gaji.bpjs.*' => ['array:yayasan,pegawai'],
            'gaji.bpjs.*.*' => ['nullable', 'regex:/^\d{1,12}$/'],
            'gaji.satuan' => ['array'],
            'gaji.satuan.*' => ['nullable', 'regex:/^\d{1,5}([.,]\d{1,2})?$/'],
            'alasan_bpjs' => ['nullable', 'string', 'max:300'],
        ], ['gaji.satuan.*.regex' => 'Jumlah satuan diisi angka, paling banyak dua angka di belakang koma.', 'regex' => 'Nominal harus angka rupiah utuh.']);

        return $this->jalankan(function () use ($s, $data) {
            Penggajian::simpanIsian($s, $data['gaji']['tambahan'] ?? [], $data['gaji']['cicilan'] ?? [], $data['gaji']['satuan'] ?? [],
                $data['gaji']['timpa'] ?? [], ['alasan' => $data['alasan_bpjs'] ?? null, 'program' => $data['gaji']['bpjs'] ?? []],
                $data['gaji']['terhubung'] ?? []);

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

    // ── Isian massal, rapel, periksa (tahap B) ──

    public function isianMassal(Request $request, int $id): View
    {
        $paket = PaketGaji::findOrFail($id);
        $komponen = KomponenGaji::whereIn('cara_hitung', ['bulanan', 'satuan'])->where('aktif', true)->orderBy('jenis')->orderBy('urutan')->get();
        $c = $komponen->firstWhere('kode', $request->query('komponen')) ?? $komponen->first();

        return view('hrd.penggajian.isian-massal', ['paket' => $paket, 'komponen' => $komponen, 'c' => $c,
            'slip' => $paket->slip()->with(['karyawan', 'bagian'])->get()->sortBy(fn ($s) => $s->karyawan?->nama)->values()]);
    }

    public function simpanMassal(Request $request, int $id): RedirectResponse
    {
        $paket = PaketGaji::findOrFail($id);
        $c = KomponenGaji::findOrFail($request->input('komponen'));
        $satuan = $c->cara_hitung === 'satuan';
        $data = $request->validate([
            'gaji' => ['array'],
            'gaji.*' => ['nullable', $satuan ? 'regex:/^\d{1,5}([.,]\d{1,2})?$/' : 'regex:/^\d{1,12}$/'],
        ], ['regex' => $satuan ? 'Jumlah diisi angka, paling banyak dua angka di belakang koma.' : 'Nominal harus angka rupiah utuh.']);

        return $this->jalankan(function () use ($paket, $c, $data) {
            $n = Penggajian::isiMassal($paket, $c->kode, $data['gaji'] ?? []);

            return redirect()->route('hrd.penggajian.massal', [$paket->id, 'komponen' => $c->kode])
                ->with('status', $n ? "\"{$c->nama}\" disimpan untuk {$n} karyawan; slipnya dihitung ulang." : 'Tidak ada yang berubah.');
        });
    }

    public function rapel(int $id): View
    {
        $paket = PaketGaji::findOrFail($id);

        return view('hrd.penggajian.rapel', ['paket' => $paket,
            'rows' => Rapel::with(['karyawan', 'komponen', 'pemutus'])->where('id_paket', $id)->get()
                ->sortBy(fn ($r) => [$r->status !== 'usulan', $r->karyawan?->nama, $r->bulan->toDateString(), $r->kode_komponen])->values(),
            'karyawan' => $paket->slip()->with('karyawan')->get()->mapWithKeys(fn ($s) => [$s->kode_karyawan => $s->karyawan?->nama])->sort()->all(),
            'komponen' => KomponenGaji::where('jenis', 'pendapatan')->orderBy('urutan')->pluck('nama', 'kode')->all()]);
    }

    public function putuskanRapel(Request $request, int $id): RedirectResponse
    {
        $paket = PaketGaji::findOrFail($id);
        $data = $request->validate(['id' => ['required', 'array', 'min:1'], 'id.*' => ['integer'], 'status' => ['required', 'in:diterima,ditolak,usulan']],
            ['id.required' => 'Centang rapel yang diputus.']);

        return $this->jalankan(function () use ($paket, $data, $request) {
            $n = RapelGaji::putuskan($paket, array_map('intval', $data['id']), $data['status'], $request->user());

            return back()->with('status', "{$n} rapel: ".strtolower(Rapel::STATUS[$data['status']]).'.');
        });
    }

    public function tambahRapel(Request $request, int $id): RedirectResponse
    {
        $paket = PaketGaji::findOrFail($id);
        $data = $request->validate([
            'kode_karyawan' => ['required', 'string'], 'kode_komponen' => ['required', 'string'], 'bulan' => ['required', 'date_format:Y-m'],
            'arah' => ['required', 'in:kurang,lebih'], 'gaji.nominal' => ['required', 'regex:/^\d{1,12}$/'], 'alasan' => ['required', 'string', 'max:300'],
        ], ['gaji.nominal.*' => 'Isi nominal rapel dengan angka rupiah utuh.']);

        return $this->jalankan(function () use ($paket, $data, $request) {
            RapelGaji::tambahManual($paket, ['nominal' => $data['gaji']['nominal']] + $data, $request->user());

            return back()->with('status', 'Rapel ditambahkan ke slip.');
        });
    }

    public function hapusRapel(int $id, int $rapel): RedirectResponse
    {
        $r = Rapel::where('id_paket', $id)->where('jenis', 'manual')->findOrFail($rapel);

        return $this->jalankan(function () use ($r) {
            RapelGaji::hapusManual($r->paket, $r);

            return back()->with('status', 'Rapel manual dihapus.');
        });
    }

    /** Tinjauan sebelum diajukan: selisih dengan bulan lalu & daftar angka manual. */
    public function periksa(int $id): View
    {
        $paket = PaketGaji::findOrFail($id);
        $lalu = PaketGaji::whereDate('periode', $paket->periode->copy()->subMonth()->toDateString())->first();
        $kini = $paket->slip()->with('karyawan')->get()->keyBy('kode_karyawan');
        $dulu = $lalu ? $lalu->slip()->with('karyawan')->get()->keyBy('kode_karyawan') : collect();
        $baris = $kini->keys()->merge($dulu->keys())->unique()->map(function ($kode) use ($kini, $dulu) {
            $a = $dulu[$kode] ?? null;
            $b = $kini[$kode] ?? null;
            $per = function ($s) {
                $r = $s?->dataRincian() ?? [];

                return collect($r['komponen'] ?? [])->groupBy('nama')->map(fn ($g) => $g->sum(fn ($x) => $x['jenis'] === 'potongan' ? -$x['nominal'] : $x['nominal']))
                    ->merge(['Iuran BPJS pegawai' => -($r['bpjs']['potongan_gaji'] ?? 0), 'PPh 21' => -($r['pph']['pph'] ?? 0),
                        'Pinjaman & piutang karyawan' => -array_sum(array_column($r['cicilan'] ?? [], 'nominal'))])
                    ->merge(collect($r['terhubung'] ?? [])->groupBy('jenis')
                        ->mapWithKeys(fn ($g, $j) => [\App\Services\Hrd\PotonganTerhubung::JENIS[$j] => -$g->sum('nominal')]));
            };
            [$ka, $kb] = [$per($a), $per($b)];
            $beda = $ka->keys()->merge($kb->keys())->unique()->mapWithKeys(fn ($n) => [$n => ($kb[$n] ?? 0) - ($ka[$n] ?? 0)])->filter();

            return ['nama' => ($b ?? $a)->karyawan?->nama, 'slip' => $b, 'lalu' => $a?->dataRincian()['bersih'] ?? null, 'kini' => $b?->dataRincian()['bersih'] ?? null, 'beda' => $beda];
        })->sortBy('nama')->values();

        return view('hrd.penggajian.periksa', ['paket' => $paket, 'lalu' => $lalu, 'baris' => $baris, 'manual' => Penggajian::daftarManual($kini->values())]);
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
