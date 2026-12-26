<?php

namespace App\Http\Controllers\Hrd;

use App\Exceptions\AppException;
use App\Http\Controllers\Controller;
use App\Models\Hrd\AbsensiBulan;
use App\Models\Hrd\Izin;
use App\Models\Hrd\KoreksiAbsen;
use App\Models\Hrd\PaketGaji;
use App\Models\Karyawan;
use App\Services\Hrd\Absensi;
use App\Support\Audit\Jejak;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Rekap absensi bulanan, koreksi per hari, dan penguncian (HRD tahap E) — hak `hrd-absensi`, tanpa brankas. */
class AbsensiController extends Controller
{
    public function index(Request $request): View
    {
        $periode = $this->periode((string) $request->query('bulan', now()->subDays(10)->format('Y-m')));
        [$mulai, $selesai] = Absensi::rentang($periode);
        $rekap = Absensi::rekap($periode);
        \Illuminate\Database\Eloquent\Collection::make(array_column($rekap, 'karyawan'))->loadMissing('bagian');

        return view('hrd.absensi.index', [
            'bulan' => $periode->format('Y-m'), 'namaBulan' => PaketGaji::namaBulan($periode), 'mulai' => $mulai, 'selesai' => $selesai, 'rekap' => $rekap,
            'kunci' => $kunci = AbsensiBulan::with('pengunci')->find($periode->toDateString()),
            'terpakai' => $kunci && Absensi::terpakai($periode),
            'adaTap' => $kunci || array_sum(array_column($rekap, 'tap')) > 0,
            'izinMenunggu' => Izin::where('status', 'diajukan')->whereDate('mulai', '<=', $selesai->toDateString())->whereDate('selesai', '>=', $mulai->toDateString())->count(),
            'total' => fn (string $k) => array_sum(array_map(fn ($r) => $r['jumlah'][$k], $rekap)),
        ]);
    }

    public function show(Request $request, string $kode): View
    {
        $k = Karyawan::with('bagian')->findOrFail($kode);
        $periode = $this->periode((string) $request->query('bulan', now()->format('Y-m')));
        $kunci = Absensi::terkunci($periode);
        $r = $kunci ? (Absensi::rekap($periode)[$kode] ?? null) : Absensi::hitung($periode, collect([$k]))[$kode];

        return view('hrd.absensi.show', ['k' => $k, 'r' => $r, 'kunci' => $kunci, 'bulan' => $periode->format('Y-m'), 'namaBulan' => PaketGaji::namaBulan($periode),
            'sendiri' => $k->id_pengguna && $k->id_pengguna === $request->user()->id_pengguna]);
    }

    public function koreksi(Request $request, string $kode): RedirectResponse
    {
        $k = Karyawan::findOrFail($kode);
        $d = $request->validate([
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'status' => ['required', Rule::in(Absensi::STATUS_KOREKSI)],
            'masuk' => ['nullable', 'date_format:H:i'], 'pulang' => ['nullable', 'date_format:H:i'],
            'alasan' => ['required', 'string', 'max:500'],
        ], ['alasan.required' => 'Koreksi wajib disertai alasan.', 'date_format' => 'Jam ditulis jam:menit, mis. 07:15.']);

        return $this->jalankan(fn () => Absensi::koreksi($k, $d['tanggal'], $d, $request->user()), 'Absensi '.Carbon::parse($d['tanggal'])->format('d/m/Y').' dikoreksi.');
    }

    public function hapusKoreksi(Request $request, int $id): RedirectResponse
    {
        $x = KoreksiAbsen::findOrFail($id);

        return $this->jalankan(function () use ($x, $request) {
            Absensi::hapusKoreksi($x, $request->user());
            Jejak::catat('hapus_koreksi_absensi', ['modul' => 'hrd-absensi', 'ref_jenis' => 'KoreksiAbsensi', 'ref_id' => $x->kode_karyawan,
                'detail' => $x->tanggal->format('d/m/Y').': '.Absensi::STATUS[$x->status], 'id_pengguna' => $request->user()->id_pengguna]);
        }, 'Koreksi '.$x->tanggal->format('d/m/Y').' dihapus; kembali mengikuti mesin.');
    }

    public function kunci(Request $request): RedirectResponse
    {
        $p = $this->periode((string) $request->input('bulan'));

        return $this->jalankan(function () use ($p, $request) {
            Absensi::kunci($p, $request->user());
            $this->catat('kunci_absensi', $p, $request);
        }, 'Absensi '.PaketGaji::namaBulan($p).' dikunci. Hitung ulang paket gajinya supaya masuk ke slip.');
    }

    public function buka(Request $request): RedirectResponse
    {
        $p = $this->periode((string) $request->input('bulan'));

        return $this->jalankan(function () use ($p, $request) {
            Absensi::buka($p);
            $this->catat('buka_kunci_absensi', $p, $request);
        }, 'Kunci dibuka. Kunci lagi sesudah selesai, supaya paket gaji bisa diajukan.');
    }

    private function catat(string $aksi, Carbon $p, Request $request): void
    {
        Jejak::catat($aksi, ['modul' => 'hrd-absensi', 'ref_jenis' => 'AbsensiBulan', 'ref_id' => $p->format('Y-m'), 'id_pengguna' => $request->user()->id_pengguna]);
    }

    private function jalankan(callable $f, string $pesan): RedirectResponse
    {
        try {
            $f();
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('status', $pesan);
    }

    private function periode(string $bulan): Carbon
    {
        abort_unless(preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $bulan), 404);

        return Carbon::parse($bulan.'-01');
    }
}
