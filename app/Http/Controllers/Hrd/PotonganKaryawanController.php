<?php

namespace App\Http\Controllers\Hrd;

use App\Exceptions\AppException;
use App\Http\Controllers\Controller;
use App\Models\Hrd\CaraPotong;
use App\Models\Hrd\PengaturanHrd;
use App\Models\Hrd\PotonganKaryawan;
use App\Models\Hrd\PotonganTercatat;
use App\Models\Karyawan;
use App\Services\Hrd\BrankasHrd;
use App\Services\Hrd\PotonganAnak;
use App\Services\Hrd\PotonganTerhubung;
use App\Support\Unggahan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Semua potongan gaji berjalan, rencana potong gaji tagihan anak karyawan, & batas potongan — di balik brankas.hrd. */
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
            'berjalan' => $berjalan = collect(PotonganTerhubung::sumber(null)),
            'nama' => Karyawan::whereIn('kode', $berjalan->pluck('kode_karyawan'))->pluck('nama', 'kode'),
            'bulanBerikut' => PotonganTerhubung::bulanBerikut()->format('Y-m'),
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
        ], ['mulai.regex' => 'Bulan mulai harus berbentuk tahun-bulan.'], ['jumlah_bulan' => 'Berapa kali potong gaji', 'total' => 'Jumlah yang dipotong', 'kode_karyawan' => 'Karyawan']);

        return $this->jalankan(fn () => PotonganAnak::buat(['id_tagihan' => (int) $d['id_tagihan'], 'total' => (int) $d['total'], 'jumlah_bulan' => (int) $d['jumlah_bulan'],
            'catatan' => $d['catatan'] ?? null] + $d, $request->file('berkas'), $request->user()), 'Rencana potong gaji disimpan. Berlaku saat slip dihitung ulang.');
    }

    public function hentikan(Request $request, int $id): RedirectResponse
    {
        $d = $request->validate(['alasan' => ['required', 'string', 'max:500']]);

        return $this->jalankan(fn () => PotonganAnak::hentikan(PotonganKaryawan::findOrFail($id), $d['alasan'], $request->user()), 'Rencana potong gaji dihentikan. Sisa tagihannya dibayar wali seperti biasa.');
    }

    /** Daycare / kelebihan laundry: bawaannya dipotong sekaligus; di sini dibagi beberapa kali. */
    public function aturLayanan(Request $request, string $jenis, int $id): RedirectResponse
    {
        $d = $request->validate(['kali' => ['required', 'integer', 'between:1,24'], 'mulai' => ['required', 'regex:/^20\d{2}-(0[1-9]|1[0-2])$/']],
            ['mulai.regex' => 'Bulan mulai harus berbentuk tahun-bulan.'], ['kali' => 'Berapa kali potong gaji', 'mulai' => 'Mulai gaji bulan']);
        abort_unless(collect(PotonganTerhubung::sumber(null))->contains('kunci', "{$jenis}-{$id}"), 404);
        CaraPotong::updateOrCreate(['jenis' => $jenis, 'id_sumber' => $id], ['kali' => $d['kali'], 'mulai' => $d['mulai'].'-01', 'diubah_oleh' => $request->user()->id_pengguna]);

        return redirect()->route('hrd.potongan.index')->with('status', 'Cara potongnya disimpan. Berlaku saat slip dihitung ulang.');
    }

    public function simpanBatas(Request $request): RedirectResponse
    {
        $d = $request->validate(['batas' => ['required', 'integer', 'between:0,100']], [], ['batas' => 'Batas potongan']);
        PengaturanHrd::updateOrCreate(['kunci' => PotonganTerhubung::KUNCI_BATAS], ['nilai' => (string) $d['batas'], 'diubah_oleh' => $request->user()->id_pengguna]);
        BrankasHrd::catatPengaturan("Batas potongan gaji: {$d['batas']}%");

        return redirect()->route('hrd.potongan.index')->with('status', 'Batas potongan disimpan.');
    }

    /** Surat persetujuan yang baru diserahkan setelah rencananya disimpan. */
    public function unggahPersetujuan(Request $request, int $id): RedirectResponse
    {
        $request->validate(['persetujuan' => Unggahan::aturan()], [], ['persetujuan' => 'Persetujuan karyawan']);

        return $this->jalankan(fn () => PotonganAnak::unggahPersetujuan($id, $request->file('persetujuan'), $request->user()), 'Persetujuan karyawan diunggah.');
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
