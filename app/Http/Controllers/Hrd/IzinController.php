<?php

namespace App\Http\Controllers\Hrd;

use App\Exceptions\AppException;
use App\Http\Controllers\Controller;
use App\Models\Hrd\Izin;
use App\Models\Karyawan;
use App\Services\Hrd\IzinKaryawan;
use App\Support\Akses;
use App\Support\Unggahan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Izin, sakit, cuti karyawan (HRD tahap E): pengajuan (`hrd-izin`) dan keputusan atasan (`hrd-setuju-izin`). */
class IzinController extends Controller
{
    public function index(Request $request): View
    {
        $u = $request->user();
        $semua = IzinKaryawan::pengelola($u);
        $saya = Karyawan::where('id_pengguna', $u->id_pengguna)->first();
        $tahun = min(2100, max(2020, (int) $request->query('tahun', now()->year)));

        return view('hrd.izin.index', ['semua' => $semua, 'saya' => $saya, 'tahun' => $tahun,
            'karyawan' => $semua ? Karyawan::where('status', 'aktif')->orderBy('nama')->pluck('nama', 'kode')->all() : [],
            'rows' => Izin::with(['karyawan', 'pembuat', 'pemutus'])->when(! $semua, fn ($q) => $q->where('kode_karyawan', $saya?->kode))
                ->whereDate('mulai', '<=', "{$tahun}-12-31")->whereDate('selesai', '>=', "{$tahun}-01-01")->orderByDesc('mulai')->orderByDesc('id')->get(),
            'cuti' => $saya ? IzinKaryawan::cutiTerpakai($saya, $tahun) : null, 'jatah' => IzinKaryawan::jatahCuti()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $u = $request->user();
        $saya = Karyawan::where('id_pengguna', $u->id_pengguna)->value('kode');
        if (! IzinKaryawan::pengelola($u) || blank($request->input('kode_karyawan'))) {
            $request->merge(['kode_karyawan' => $saya]);
        }
        $d = $request->validate([
            'kode_karyawan' => ['required', Rule::exists('karyawan', 'kode')->where('status', 'aktif')],
            'jenis' => ['required', Rule::in(array_keys(Izin::JENIS))],
            'mulai' => ['required', 'date', 'after:2020-01-01', 'before:2100-01-01'], 'selesai' => ['nullable', 'date', 'after_or_equal:mulai', 'before:2100-01-01'],
            'keterangan' => ['nullable', 'string', 'max:500'], 'berkas' => Unggahan::aturan(wajib: false),
        ], ['kode_karyawan.required' => 'Akun Anda belum ditautkan ke data karyawan. Minta HRD mengisi Akun Login di data karyawan Anda.',
            'selesai.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.'], ['kode_karyawan' => 'Karyawan', 'berkas' => 'Berkas']);
        $d['mulai'] = \Illuminate\Support\Carbon::parse($d['mulai'])->toDateString();
        $d['selesai'] = isset($d['selesai']) ? \Illuminate\Support\Carbon::parse($d['selesai'])->toDateString() : $d['mulai'];
        if ($d['selesai'] > \Illuminate\Support\Carbon::parse($d['mulai'])->addMonths(6)->toDateString()) {
            return back()->withInput()->with('error', 'Satu pengajuan paling lama 6 bulan.');
        }

        return $this->jalankan(fn () => IzinKaryawan::ajukan($d, $request->file('berkas'), $u), 'Izin diajukan dan menunggu keputusan atasan.');
    }

    public function batal(Request $request, int $id): RedirectResponse
    {
        $i = Izin::with('karyawan')->findOrFail($id);
        $d = $request->validate(['alasan' => ['nullable', 'string', 'max:500']]);

        return $this->jalankan(fn () => IzinKaryawan::batalkan($i, $d['alasan'] ?? null, $request->user()), 'Izin dibatalkan.');
    }

    public function berkas(Request $request, int $id): StreamedResponse
    {
        $i = Izin::with('karyawan')->findOrFail($id);
        $u = $request->user();
        abort_unless($i->berkas && (IzinKaryawan::pengelola($u) || in_array($u->id_pengguna, [$i->karyawan->id_pengguna, $i->dibuat_oleh], true)
            || (Akses::boleh(IzinKaryawan::MODUL_SETUJU) && IzinKaryawan::cakupan($u)->whereKey($id)->exists())), 404);

        return Unggahan::sajikan('local', $i->berkas, $i->nama_berkas);
    }

    public function persetujuan(Request $request): View
    {
        $u = $request->user();
        $rows = IzinKaryawan::menunggu($u)->with(['karyawan.bagian', 'pembuat'])->orderBy('mulai')->get();

        return view('hrd.izin.persetujuan', ['rows' => $rows, 'jatah' => IzinKaryawan::jatahCuti(), 'tanpaBagian' => ! $u->kode_bagian && ! IzinKaryawan::pengelola($u),
            'cuti' => $rows->where('jenis', 'cuti')->mapWithKeys(fn ($i) => [$i->id => IzinKaryawan::cutiTerpakai($i->karyawan, $i->mulai->year)]),
            'riwayat' => IzinKaryawan::cakupan($u)->with(['karyawan', 'pemutus'])->whereNotNull('diputus_pada')->orderByDesc('diputus_pada')->limit(20)->get()]);
    }

    public function putuskan(Request $request, int $id): RedirectResponse
    {
        $i = Izin::with('karyawan')->findOrFail($id);
        $d = $request->validate(['putusan' => ['required', 'in:setuju,tolak'], 'catatan' => ['nullable', 'string', 'max:500']]);

        return $this->jalankan(fn () => IzinKaryawan::putuskan($i, $d['putusan'] === 'setuju', $d['catatan'] ?? null, $request->user()),
            $d['putusan'] === 'setuju' ? 'Izin disetujui.' : 'Izin ditolak.');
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
}
