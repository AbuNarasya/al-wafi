<?php

namespace App\Http\Controllers\Hrd;

use App\Exceptions\AppException;
use App\Http\Controllers\Controller;
use App\Models\Hrd\ImporAbsen;
use App\Models\Hrd\MesinAbsen;
use App\Models\Hrd\NomorAbsen;
use App\Models\Karyawan;
use App\Services\Hrd\ImporAbsensi;
use App\Support\Audit\Jejak;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Impor berkas mesin absensi & nomor karyawan di tiap mesin (HRD tahap E) — hak `hrd-absensi`. */
class MesinAbsensiController extends Controller
{
    public function index(): View
    {
        return view('hrd.absensi.impor', [
            'mesin' => MesinAbsen::orderBy('nama')->get(),
            'riwayat' => ImporAbsen::with(['mesin', 'pembuat'])->orderByDesc('id')->limit(30)->get(),
            'tertahan' => ImporAbsensi::tertahan()['berkas'] ?? null,
        ]);
    }

    public function unggah(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'id_mesin' => ['nullable', 'required_without:mesin_baru', Rule::exists('hrd_mesin_absen', 'id')],
            'mesin_baru' => ['nullable', 'string', 'max:100', Rule::unique('hrd_mesin_absen', 'nama')],
            'berkas' => ['required', 'file', 'max:2048', 'extensions:csv,txt,dat,xls,xlsx'],
        ], ['id_mesin.required_without' => 'Pilih mesinnya, atau tulis nama mesin baru.', 'mesin_baru.unique' => 'Mesin dengan nama itu sudah ada; pilih dari daftar.',
            'berkas.max' => 'Berkas paling besar 2 MB. Ekspor per bulan supaya lebih kecil.', 'berkas.extensions' => 'Berkas harus CSV, TXT, DAT, atau XLSX.'], ['berkas' => 'Berkas']);

        return $this->jalankan(function () use ($d, $request) {
            $f = $request->file('berkas');
            ImporAbsensi::baca($f->getRealPath()); // berkas rusak ditolak sebelum mesin barunya terlanjur dibuat
            $m = filled($d['mesin_baru'] ?? null) ? MesinAbsen::create(['nama' => trim($d['mesin_baru'])]) : MesinAbsen::findOrFail($d['id_mesin']);
            ImporAbsensi::unggah($m, $f->getRealPath(), $f->getClientOriginalName());

            return redirect()->route('hrd.absensi.periksa');
        });
    }

    public function periksa(): View|RedirectResponse
    {
        $t = ImporAbsensi::tertahan();
        if (! $t) {
            return redirect()->route('hrd.absensi.impor')->with('error', 'Tidak ada berkas yang menunggu. Unggah dulu.');
        }
        $p = ImporAbsensi::periksa($t);
        $karyawan = $this->karyawan();
        $menurutNama = array_change_key_case(array_flip($karyawan), CASE_LOWER);

        return view('hrd.absensi.periksa', ['t' => $t, 'p' => $p, 'peta' => $t['mesin']->peta, 'karyawan' => $karyawan,
            'lebar' => max(array_map('count', array_slice($t['baris'], 0, 30))),
            'saran' => array_map(fn ($b) => $menurutNama[mb_strtolower((string) $b['nama'])] ?? '', $p['belum'])]);
    }

    public function simpanPeta(Request $request): RedirectResponse
    {
        $t = ImporAbsensi::tertahan() ?? abort(404);
        $d = $request->validate([
            'judul' => ['required', 'integer', 'between:0,30'],
            'nomor' => ['required', 'integer', 'between:0,59'], 'nama' => ['nullable', 'integer', 'between:0,59'],
            'tanggal' => ['required', 'integer', 'between:0,59'],
            'jam' => ['array', 'max:12'], 'jam.*' => ['integer', 'between:0,59'],
            'urutan' => ['required', Rule::in(array_keys(ImporAbsensi::URUTAN))],
        ]);
        $t['mesin']->update(['peta' => ['judul' => (int) $d['judul'], 'nomor' => (int) $d['nomor'], 'nama' => isset($d['nama']) ? (int) $d['nama'] : null, 'tanggal' => (int) $d['tanggal'],
            'jam' => collect($d['jam'] ?? [])->map(fn ($j) => (int) $j)->unique()->sort()->values()->all(), 'urutan' => $d['urutan']]]);

        return redirect()->route('hrd.absensi.periksa')->with('status', 'Susunan kolom disimpan dan dipakai lagi untuk mesin ini.');
    }

    public function simpanNomorBerkas(Request $request): RedirectResponse
    {
        $t = ImporAbsensi::tertahan() ?? abort(404);
        $d = $request->validate(['karyawan' => ['required', 'array'], 'karyawan.*' => ['nullable', 'string', 'max:50']]);
        $n = ImporAbsensi::simpanNomor($t['mesin'], $d['karyawan']);

        return redirect()->route('hrd.absensi.periksa')->with('status', "{$n} nomor disimpan.");
    }

    public function jalankanImpor(Request $request): RedirectResponse
    {
        return $this->jalankan(function () use ($request) {
            $i = ImporAbsensi::jalankan($request->user());

            return redirect()->route('hrd.absensi.index', ['bulan' => $i->sampai->format('Y-m')])
                ->with('status', number_format($i->jumlah, 0, ',', '.')." tap dari {$i->dari->format('d/m/Y')} s.d. {$i->sampai->format('d/m/Y')} diimpor.");
        });
    }

    public function buang(): RedirectResponse
    {
        ImporAbsensi::buang();

        return redirect()->route('hrd.absensi.impor')->with('status', 'Berkas dibatalkan.');
    }

    public function hapusImpor(Request $request, int $id): RedirectResponse
    {
        $i = ImporAbsen::findOrFail($id);

        return $this->jalankan(function () use ($i, $request) {
            ImporAbsensi::hapus($i);
            Jejak::catat('hapus_impor_absensi', ['modul' => 'hrd-absensi', 'ref_jenis' => 'ImporAbsensi', 'ref_id' => $i->id,
                'detail' => "{$i->nama_berkas}: {$i->jumlah} tap", 'id_pengguna' => $request->user()->id_pengguna]);

            return back()->with('status', "Impor {$i->nama_berkas} beserta tap-nya dihapus.");
        });
    }

    // ── Nomor mesin per karyawan ──

    public function nomor(Request $request): View
    {
        $mesin = MesinAbsen::orderBy('nama')->get();
        $m = $mesin->firstWhere('id', (int) $request->query('mesin')) ?? $mesin->first();

        return view('hrd.absensi.nomor', ['mesin' => $mesin, 'm' => $m,
            'karyawan' => Karyawan::with('bagian')->where('status', 'aktif')->orderBy('nama')->get(),
            'nomor' => $m ? NomorAbsen::where('id_mesin', $m->id)->whereNotNull('kode_karyawan')->orderBy('id')->get()->groupBy('kode_karyawan')->map(fn ($g) => $g->pluck('nomor')->implode(', ')) : collect(),
            'abaikan' => $m ? NomorAbsen::where('id_mesin', $m->id)->whereNull('kode_karyawan')->orderBy('nomor')->get() : collect()]);
    }

    public function simpanNomor(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'id_mesin' => ['nullable', Rule::exists('hrd_mesin_absen', 'id')],
            'tampil' => ['required', 'array'], 'tampil.*' => ['string', Rule::exists('karyawan', 'kode')],
            'nomor' => ['array'], 'nomor.*' => ['nullable', 'string', 'max:100'],
            'bebas' => ['array'], 'bebas.*' => ['string'],
        ]);

        return $this->jalankan(function () use ($d, $request) {
            DB::transaction(function () use ($d, $request) {
                $bebas = array_intersect($d['tampil'], $d['bebas'] ?? []);
                $berubah = Karyawan::whereIn('kode', $d['tampil'])->get()->filter(fn ($k) => $k->bebas_absen !== in_array($k->kode, $bebas, true));
                if ($berubah->contains('id_pengguna', $request->user()->id_pengguna)) {
                    throw new AppException(422, 'Kewajiban absen Anda sendiri harus diubah petugas lain.');
                }
                foreach ($berubah as $k) {
                    Jejak::catat('ubah_wajib_absen', ['modul' => 'hrd-absensi', 'ref_jenis' => 'Karyawan', 'ref_id' => $k->kode,
                        'detail' => $k->nama.($k->bebas_absen ? ': wajib absen' : ': tidak wajib absen'), 'id_pengguna' => $request->user()->id_pengguna]);
                }
                Karyawan::whereIn('kode', $bebas)->where('bebas_absen', false)->update(['bebas_absen' => true]);
                Karyawan::whereIn('kode', array_diff($d['tampil'], $bebas))->where('bebas_absen', true)->update(['bebas_absen' => false]);
                if (! ($d['id_mesin'] ?? null)) {
                    return;
                }
                $pemilik = [];
                foreach ($d['tampil'] as $kode) {
                    foreach (preg_split('/[\s,;]+/', (string) ($d['nomor'][$kode] ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $n) {
                        $n = ImporAbsensi::nomor($n);
                        if (isset($pemilik[$n]) && $pemilik[$n] !== $kode) {
                            throw new AppException(422, "Nomor {$n} dipakai dua karyawan.");
                        }
                        $pemilik[$n] = $kode;
                    }
                }
                NomorAbsen::where('id_mesin', $d['id_mesin'])->whereIn('kode_karyawan', $d['tampil'])->whereNotIn('nomor', array_map('strval', array_keys($pemilik)))->delete();
                foreach ($pemilik as $n => $kode) {
                    $x = NomorAbsen::firstOrNew(['id_mesin' => $d['id_mesin'], 'nomor' => (string) $n]);
                    if ($x->exists && $x->kode_karyawan && ! in_array($x->kode_karyawan, $d['tampil'], true)) {
                        throw new AppException(422, "Nomor {$n} sudah dipakai karyawan yang tidak aktif.");
                    }
                    $x->fill(['kode_karyawan' => $kode])->save();
                }
            });

            return back()->with('status', 'Nomor mesin disimpan. Tap yang sudah diimpor tidak ikut berpindah.');
        });
    }

    public function hapusAbaikan(int $id): RedirectResponse
    {
        NomorAbsen::whereNull('kode_karyawan')->findOrFail($id)->delete();

        return back()->with('status', 'Nomor itu akan ditanyakan lagi pada impor berikutnya.');
    }

    /** @return array<string,string> */
    private function karyawan(): array
    {
        return Karyawan::where('status', 'aktif')->orWhere('tanggal_keluar', '>=', now()->subMonths(2)->toDateString())->orderBy('nama')->pluck('nama', 'kode')->all();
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
