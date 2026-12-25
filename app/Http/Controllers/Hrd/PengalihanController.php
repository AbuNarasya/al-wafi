<?php

namespace App\Http\Controllers\Hrd;

use App\Exceptions\AppException;
use App\Http\Controllers\Controller;
use App\Models\Hrd\KomponenGaji;
use App\Models\Hrd\PaketGaji;
use App\Models\Hrd\Pengalihan;
use App\Models\Karyawan;
use App\Services\Hrd\PengalihanGaji;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Pengalihan tunjangan, mis. guru pengganti (HRD Lanjutan tahap B) — di balik brankas.hrd. */
class PengalihanController extends Controller
{
    public function index(Request $request): View
    {
        $bulan = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $request->query('bulan')) ? $request->query('bulan') : now()->format('Y-m');
        $periode = Carbon::parse($bulan.'-01');
        $paket = PaketGaji::whereDate('periode', $periode->toDateString())->first();

        return view('hrd.pengalihan.index', [
            'bulan' => $bulan,
            'namaBulan' => PaketGaji::namaBulan($periode),
            'paket' => $paket,
            'terkunci' => $paket && ! $paket->draf(),
            'rows' => Pengalihan::bulan($periode)->with(['komponen', 'asal', 'penerima', 'pembuat'])->orderBy('tanggal')->orderBy('id')->get(),
            'komponen' => KomponenGaji::where('jenis', 'pendapatan')->where('aktif', true)->orderByRaw("cara_hitung = 'satuan' DESC")->orderBy('urutan')->get(),
            'karyawan' => Karyawan::where('status', 'aktif')->orderBy('nama')->pluck('nama', 'kode')->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'tanggal' => ['required', 'date'],
            'kode_komponen' => ['required', 'string'],
            'dari' => ['required', Rule::exists('karyawan', 'kode')],
            'kepada' => ['required', Rule::exists('karyawan', 'kode')],
            'jumlah' => ['nullable', 'regex:/^\d{1,5}([.,]\d{1,2})?$/'],
            'gaji.nominal' => ['nullable', 'regex:/^\d{1,12}$/'],
            'alasan' => ['required', 'string', 'max:500'],
        ], ['jumlah.regex' => 'Jumlah diisi angka, paling banyak dua angka di belakang koma.']);
        $data += ['jumlah' => null];
        $data['nominal'] = $data['gaji']['nominal'] ?? null;
        try {
            PengalihanGaji::simpan($data, $request->user());
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('hrd.pengalihan.index', ['bulan' => substr($data['tanggal'], 0, 7)])->with('status', 'Pengalihan dicatat.');
    }

    public function destroy(int $id): RedirectResponse
    {
        $p = Pengalihan::findOrFail($id);
        try {
            PengalihanGaji::hapus($p);
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('hrd.pengalihan.index', ['bulan' => $p->tanggal->format('Y-m')])->with('status', 'Pengalihan dihapus.');
    }
}
