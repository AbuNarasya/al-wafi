<?php

namespace App\Http\Controllers\Hrd;

use App\Exceptions\AppException;
use App\Http\Controllers\Controller;
use App\Models\Hrd\PengaturanHrd;
use App\Models\Hrd\PotonganKaryawan;
use App\Models\Hrd\PotonganTercatat;
use App\Services\Hrd\BrankasHrd;
use App\Services\Hrd\PotonganAnak;
use App\Services\Hrd\PotonganTerhubung;
use App\Support\Unggahan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Potongan gaji untuk daftar ulang anak karyawan & batas potongan (HRD Lanjutan tahap C) — di balik brankas.hrd. */
class PotonganKaryawanController extends Controller
{
    public function index(): View
    {
        $rows = PotonganKaryawan::with(['karyawan', 'tagihan.santri', 'tagihan.jenis', 'dokumen'])->orderByRaw("status = 'aktif' DESC")->orderByDesc('id')->get();

        return view('hrd.potongan.index', [
            'rows' => $rows,
            'terpotong' => PotonganTercatat::terpotong('daftar_ulang', $rows->pluck('id')),
            'belum' => PotonganAnak::belumDiatur(),
            'batas' => PotonganTerhubung::batas(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'id_tagihan' => ['required', 'integer'],
            'kode_karyawan' => ['required', Rule::exists('karyawan', 'kode')->where('status', 'aktif')],
            'total' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'jumlah_bulan' => ['required', 'integer', 'between:1,24'],
            'mulai' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'catatan' => ['nullable', 'string', 'max:500'],
            'berkas' => Unggahan::aturan(wajib: false),
        ], ['mulai.regex' => 'Bulan mulai harus berbentuk tahun-bulan.'], ['jumlah_bulan' => 'Jumlah bulan', 'total' => 'Jumlah yang dipotong', 'kode_karyawan' => 'Karyawan']);

        return $this->jalankan(fn () => PotonganAnak::buat(['id_tagihan' => (int) $d['id_tagihan'], 'total' => (int) $d['total'], 'jumlah_bulan' => (int) $d['jumlah_bulan'],
            'catatan' => $d['catatan'] ?? null] + $d, $request->file('berkas'), $request->user()), 'Rencana potong gaji disimpan. Berlaku saat slip dihitung ulang.');
    }

    public function hentikan(Request $request, int $id): RedirectResponse
    {
        $d = $request->validate(['alasan' => ['required', 'string', 'max:500']]);

        return $this->jalankan(fn () => PotonganAnak::hentikan(PotonganKaryawan::findOrFail($id), $d['alasan'], $request->user()), 'Rencana potong gaji dihentikan. Sisa tagihannya dibayar wali seperti biasa.');
    }

    public function simpanBatas(Request $request): RedirectResponse
    {
        $d = $request->validate(['batas' => ['required', 'integer', 'between:0,100']], [], ['batas' => 'Batas potongan']);
        PengaturanHrd::updateOrCreate(['kunci' => PotonganTerhubung::KUNCI_BATAS], ['nilai' => (string) $d['batas'], 'diubah_oleh' => $request->user()->id_pengguna]);
        BrankasHrd::catatPengaturan("Batas potongan gaji: {$d['batas']}%");

        return redirect()->route('hrd.potongan.index')->with('status', 'Batas potongan disimpan.');
    }

    /** Persetujuan karyawan. Dibuka lewat sini karena pemegang brankas belum tentu berhak atas profil karyawan. */
    public function berkas(int $id): StreamedResponse
    {
        $dok = PotonganKaryawan::with('dokumen')->findOrFail($id)->dokumen ?? abort(404);

        return Unggahan::sajikan('local', $dok->path, $dok->nama_asli);
    }

    private function jalankan(callable $f, string $pesan): RedirectResponse
    {
        try {
            $f();
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('hrd.potongan.index')->with('status', $pesan);
    }
}
