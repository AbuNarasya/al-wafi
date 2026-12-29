<?php

namespace App\Http\Controllers;

use App\Exceptions\AppException;
use App\Models\Bagian;
use App\Models\BusinessUnit;
use App\Models\Hrd\KaryawanRahasia;
use App\Models\Karyawan;
use App\Models\User;
use App\Services\Hrd\BrankasHrd;
use App\Services\Hrd\BrankasTerkunci;
use App\Services\Hrd\DataKaryawan;
use App\Services\Hrd\ImporKaryawan;
use App\Services\Hrd\ProfilKaryawan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Master Karyawan. Sejak HRD Fase 2 (saklar HRD_AKTIF menyala) membawa data kepegawaian, NPWP &
 * rekening gaji (terenkripsi brankas, hanya tampil saat brankas terbuka), riwayat perubahan, dan impor
 * massal. Semua penyimpanan lewat App\Services\Hrd\DataKaryawan supaya riwayatnya tercatat.
 */
class KaryawanController extends Controller
{
    /** HRD aktif: hanya karyawan aktif (yang nonaktif berdaftar sendiri). HRD mati: seluruhnya seperti semula. */
    public function index(): View
    {
        $hrd = (bool) config('hrd.aktif');

        return view('karyawan.index', [
            'rows' => Karyawan::with(['bagian', 'unitBisnis'])->when($hrd, fn ($q) => $q->where('status', 'aktif'))->orderBy('nama')->get(),
            'hrd' => $hrd,
        ]);
    }

    public function nonaktif(): View
    {
        abort_unless(config('hrd.aktif'), 404);

        return view('karyawan.nonaktif', [
            'rows' => Karyawan::with(['bagian', 'catatanKeluar'])->where('status', '!=', 'aktif')
                ->orderByRaw('tanggal_keluar DESC NULLS LAST')->orderBy('nama')->get(),
        ]);
    }

    public function create(): View
    {
        return view('karyawan.form', ['row' => new Karyawan(['status' => 'aktif']), 'baru' => true] + $this->opsi(null));
    }

    public function store(Request $request): RedirectResponse
    {
        DataKaryawan::simpan(null, $this->validasi($request, true), $this->rahasia($request), $request->user());

        return redirect()->route('karyawan.index')->with('status', 'Karyawan ditambahkan.');
    }

    public function edit(string $kode): View
    {
        $row = Karyawan::findOrFail($kode);

        return view('karyawan.form', ['row' => $row, 'baru' => false] + $this->opsi($row));
    }

    public function update(Request $request, string $kode): RedirectResponse
    {
        $row = Karyawan::findOrFail($kode);
        DataKaryawan::simpan($row, $this->validasi($request, false), $this->rahasia($request), $request->user());

        return redirect()->route($row->refresh()->ruteDaftar())->with('status', 'Karyawan diperbarui.');
    }

    public function destroy(string $kode): RedirectResponse
    {
        $row = Karyawan::withCount('pinjaman')->findOrFail($kode);

        // Menghapus karyawan yang masih punya pinjaman akan memutus riwayat
        // hutangnya. Nonaktifkan saja — datanya tetap terbaca.
        if ($row->pinjaman_count > 0) {
            return back()->with('error', "Karyawan \"{$row->nama}\" masih punya {$row->pinjaman_count} pinjaman. Nonaktifkan saja, jangan dihapus.");
        }

        if (\App\Models\Laundry::where('kode_karyawan', $kode)->exists() || \App\Models\TagihanLaundry::where('kode_karyawan', $kode)->exists()
            || \App\Models\Hrd\PesertaLaundry::whereKey($kode)->exists() || \App\Models\Hrd\Daycare::where('kode_karyawan', $kode)->exists()
            || \App\Models\Hrd\PotonganKaryawan::where('kode_karyawan', $kode)->exists()) {
            return back()->with('error', "Karyawan \"{$row->nama}\" punya riwayat laundry, daycare, atau potongan gaji. Nonaktifkan saja, jangan dihapus.");
        }

        $berkas = ProfilKaryawan::berkasMilik($kode); // barisnya ikut terhapus oleh database, berkasnya tidak
        $row->delete();
        \Illuminate\Support\Facades\Storage::disk('local')->delete($berkas);

        return redirect()->route($row->ruteDaftar())->with('status', 'Karyawan dihapus.');
    }

    // ── Impor massal (HRD Fase 2) ───────────────────────────────────────

    public function formImpor(): View
    {
        abort_unless(config('hrd.aktif'), 404);
        try {
            $pratinjau = ImporKaryawan::pratinjauTertahan();
        } catch (BrankasTerkunci) {
            ImporKaryawan::buang();
            $pratinjau = null;
            session()->now('error', 'Brankas terkunci — berkas berisi data rahasia yang menunggu dibatalkan. Buka brankas, lalu unggah ulang.');
        }

        return view('karyawan.impor', [
            'kolom' => ImporKaryawan::kolom(),
            'pratinjau' => $pratinjau,
            'terbuka' => BrankasHrd::terbuka(),
        ]);
    }

    public function template(): Response
    {
        abort_unless(config('hrd.aktif'), 404);

        return response(ImporKaryawan::template(), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="template-impor-karyawan.csv"',
        ]);
    }

    public function unggah(Request $request): RedirectResponse
    {
        abort_unless(config('hrd.aktif'), 404);
        $request->validate(['berkas' => ['required', 'file', 'max:2048', 'mimes:csv,txt']],
            ['berkas.mimes' => 'Simpan berkas Excel sebagai CSV dulu (File → Save As → CSV).']);
        try {
            $hasil = ImporKaryawan::unggah($request->file('berkas')->getRealPath(), $request->file('berkas')->getClientOriginalName());
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }
        if (isset($hasil['galat'])) {
            return back()->with('error', $hasil['galat']);
        }

        return redirect()->route('karyawan.impor');
    }

    public function jalankanImpor(Request $request): RedirectResponse
    {
        abort_unless(config('hrd.aktif'), 404);
        try {
            $n = ImporKaryawan::jalankan($request->user());
        } catch (BrankasTerkunci) {
            ImporKaryawan::buang();

            return redirect()->route('karyawan.impor')->with('error', 'Brankas terkunci di tengah impor — tak ada yang tersimpan. Buka brankas, lalu unggah ulang.');
        } catch (AppException $e) {
            return redirect()->route('karyawan.impor')->with('error', $e->getMessage());
        }

        return redirect()->route('karyawan.index')->with('status', "Impor selesai: {$n['baru']} karyawan baru, {$n['ubah']} diperbarui.");
    }

    public function batalImpor(): RedirectResponse
    {
        ImporKaryawan::buang();

        return redirect()->route('karyawan.impor')->with('status', 'Berkas impor dibatalkan & dihapus.');
    }

    // ── Bagian dalam ────────────────────────────────────────────────────

    /** @return array<string,mixed> */
    private function opsi(?Karyawan $row): array
    {
        $hrd = (bool) config('hrd.aktif');
        $terbuka = $hrd && BrankasHrd::terbuka();

        return [
            'hrd' => $hrd,
            'terbuka' => $terbuka,
            'pemegang' => $hrd && ($u = request()->user()) ? BrankasHrd::pegangan($u) : null,
            // Nilai rahasia dibuka HANYA saat brankas terbuka; selain itu tak pernah disentuh.
            'nilaiRahasia' => $terbuka && $row ? ($row->rahasia?->only(array_keys(KaryawanRahasia::KOLOM)) ?? []) : [],
            'riwayat' => $hrd && $row ? $row->riwayat()->with('pengguna')->latest('id')->limit(50)->get() : collect(),
            'bagianOptions' => ['' => '— tanpa bagian —'] + Bagian::orderBy('kode_bagian')
                ->get()->mapWithKeys(fn ($b) => [$b->kode_bagian => "{$b->kode_bagian} — {$b->nama_bagian}"])->all(),
            'unitOptions' => ['' => '— tanpa unit —'] + BusinessUnit::orderBy('kode_unit')
                ->get()->mapWithKeys(fn ($u) => [$u->kode_unit => $u->nama_unit])->all(),
            'penggunaOptions' => ['' => '— tanpa akun login —'] + User::where('status', 'aktif')
                ->orderBy('nama')->get()->mapWithKeys(fn ($u) => [$u->id_pengguna => "{$u->nama} ({$u->username})"])->all(),
        ];
    }

    private function validasi(Request $request, bool $baru): array
    {
        return $request->validate([
            'kode' => $baru
                ? ['required', 'string', 'max:50', Rule::unique('karyawan', 'kode')]
                : ['prohibited'],
            'nama' => ['required', 'string', 'max:255'],
            'jabatan' => ['nullable', 'string', 'max:255'],
            'kode_bagian' => ['nullable', 'string', Rule::exists('bagian', 'kode_bagian')],
            'id_pengguna' => ['nullable', 'integer', Rule::exists('users', 'id_pengguna')],
            'status' => ['required', Rule::in(['aktif', 'nonaktif'])],
            'keterangan' => ['nullable', 'string'],
            // HRD Fase 2 — hanya ikut bila isiannya dikirim (form menampilkannya saat HRD menyala).
            'tanggal_masuk' => ['sometimes', 'nullable', 'date'],
            'tanggal_keluar' => ['sometimes', 'nullable', 'date', 'after_or_equal:tanggal_masuk'],
            'status_kepegawaian' => ['sometimes', 'nullable', Rule::in(array_keys(Karyawan::STATUS_KEPEGAWAIAN))],
            'golongan' => ['sometimes', 'nullable', 'string', 'max:50'],
            'kode_unit' => ['sometimes', 'nullable', 'string', Rule::exists('business_units', 'kode_unit')],
            'jenis_kelamin' => ['sometimes', 'nullable', Rule::in(array_keys(Karyawan::JENIS_KELAMIN))],
            'status_ptkp' => ['sometimes', 'nullable', Rule::in(Karyawan::STATUS_PTKP)],
            'no_bpjs_kesehatan' => ['sometimes', 'nullable', 'string', 'max:30'],
            'no_bpjs_ketenagakerjaan' => ['sometimes', 'nullable', 'string', 'max:30'],
        ], [], Karyawan::KOLOM_HRD);
    }

    /**
     * Isian rahasia (NPWP & rekening). Hanya dikirim form saat brankas terbuka; bila brankas keburu
     * terkunci, simpan ditolak (bukan diam-diam dilewati) supaya petugas tahu isiannya belum tersimpan.
     *
     * @return array<string,?string>|null
     */
    private function rahasia(Request $request): ?array
    {
        if (! config('hrd.aktif') || ! $request->has('rahasia')) {
            return null;
        }
        if (! BrankasHrd::terbuka()) {
            throw ValidationException::withMessages(['rahasia' => 'Brankas gaji terkunci (otomatis setelah '.BrankasHrd::MENIT_DIAM.' menit tidak dipakai) — NIK KTP, NPWP & rekening TIDAK tersimpan. Buka brankas lagi, lalu isi ulang.']);
        }
        $data = $request->validate([
            'rahasia' => ['array'],
            'rahasia.nik_ktp' => ['nullable', 'string', 'digits:16'],
            'rahasia.npwp' => ['nullable', 'string', 'max:30', 'regex:/^[0-9.\-\s]+$/'],
            'rahasia.nama_bank' => ['nullable', 'string', 'max:100'],
            'rahasia.no_rekening' => ['nullable', 'string', 'max:50', 'regex:/^[0-9\-\s]+$/'],
            'rahasia.atas_nama_rekening' => ['nullable', 'string', 'max:255'],
            'rahasia.email' => ['nullable', 'email', 'max:255'],
        ], [
            'rahasia.nik_ktp.digits' => 'NIK KTP harus 16 angka.',
            'rahasia.npwp.regex' => 'NPWP hanya berisi angka, titik, dan tanda hubung.',
            'rahasia.no_rekening.regex' => 'Nomor rekening hanya berisi angka dan tanda hubung.',
            'rahasia.email.email' => 'Alamat email tidak sah.',
        ]);
        if (filled($data['rahasia']['email'] ?? null)) {
            $data['rahasia']['email'] = mb_strtolower(trim($data['rahasia']['email']));
        }

        return array_intersect_key($data['rahasia'] ?? [], KaryawanRahasia::KOLOM);
    }
}
