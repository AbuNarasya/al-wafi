<?php

namespace App\Http\Controllers\Hrd;

use App\Exceptions\AppException;
use App\Http\Controllers\Controller;
use App\Models\Hrd\Biodata;
use App\Models\Hrd\Dokumen;
use App\Models\Hrd\Jabatan;
use App\Models\Hrd\KaryawanKeluar;
use App\Models\Hrd\Keluarga;
use App\Models\Hrd\Kontrak;
use App\Models\Hrd\Pendidikan;
use App\Models\Karyawan;
use App\Models\PinjamanKaryawan;
use App\Models\Santri;
use App\Services\Hrd\ProfilKaryawan;
use App\Support\Audit\Jejak;
use App\Support\Unggahan;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Profil karyawan (HRD Lanjutan tahap A) — biodata, keluarga, pendidikan, jabatan, kontrak, dokumen, keluar.
 * Hak: `hrd-kepegawaian`, terpisah dari `karyawan` supaya petugas pinjaman tak ikut melihat data pribadi.
 */
class ProfilKaryawanController extends Controller
{
    public const TAB = ['biodata' => 'Biodata', 'keluarga' => 'Keluarga', 'pendidikan' => 'Pendidikan', 'jabatan' => 'Jabatan',
        'kontrak' => 'Kontrak', 'dokumen' => 'Dokumen', 'keluar' => 'Karyawan Keluar'];

    public function show(Request $request, string $kode): View
    {
        $k = Karyawan::with(['bagian', 'unitBisnis'])->findOrFail($kode);
        $tab = isset(self::TAB[$request->query('tab')]) ? $request->query('tab') : 'biodata';
        $data = ['k' => $k, 'tab' => $tab, 'ubah' => null, 'rows' => collect()];

        if (isset(ProfilKaryawan::BAGIAN[$tab])) {
            $data['rows'] = $this->daftar($tab, $k);
            // Dokumen tak punya layar ubah: hapus lalu unggah ulang.
            $data['ubah'] = $tab !== 'dokumen' && $request->query('ubah') ? $data['rows']->firstWhere('id', (int) $request->query('ubah')) : null;
        }

        return view('hrd.profil.show', $data + match ($tab) {
            'biodata' => ['biodata' => Biodata::find($k->kode) ?? new Biodata],
            // Santri yang sudah tertaut tetap ada di pilihan walau kini tak aktif, supaya simpan ulang tak melepasnya.
            'keluarga' => (function () use ($data) {
                $santri = Santri::where(fn ($q) => $q->whereIn('status', ['aktif', 'calon'])
                    ->orWhereIn('id', $data['rows']->pluck('id_santri')->filter()))->orderBy('nama')->get(['id', 'nama', 'nis']);

                return ['santriNama' => $santri->pluck('nama', 'id')->all(), 'santriOptions' => ['' => '— tidak bersekolah di sini —']
                    + $santri->mapWithKeys(fn ($s) => [$s->id => $s->nama.($s->nis ? " ({$s->nis})" : '')])->all()];
            })(),
            'jabatan' => ['jabatanOptions' => Jabatan::where(fn ($q) => $q->where('aktif', true)->orWhere('id', $data['ubah']?->id_jabatan))
                ->orderBy('jenis')->orderBy('urutan')->orderBy('nama')->get()
                ->mapWithKeys(fn ($j) => [$j->id => $j->nama.' ('.Jabatan::JENIS[$j->jenis].')'])->all()],
            'keluar' => ['keluar' => KaryawanKeluar::find($k->kode),
                'pinjaman' => PinjamanKaryawan::where('kode_karyawan', $k->kode)->where('status', 'aktif')->count(),
                'akunAktif' => $k->pengguna?->status === 'aktif' ? $k->pengguna->username : null,
                'jabatanBerlaku' => \App\Models\Hrd\JabatanKaryawan::with('jabatan')->where('kode_karyawan', $k->kode)
                    ->berlaku(($k->tanggal_keluar ?? today())->format('Y-m-d'))->get()],
            default => [],
        });
    }

    public function simpanBiodata(Request $request, string $kode): RedirectResponse
    {
        $k = Karyawan::findOrFail($kode);
        $data = $request->validate([
            'tempat_lahir' => ['nullable', 'string', 'max:100'],
            'tanggal_lahir' => ['nullable', 'date', 'before:today'],
            'alamat' => ['nullable', 'string', 'max:1000'],
            'no_hp' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\-\s]+$/'],
            'darurat_nama' => ['nullable', 'string', 'max:255'],
            'darurat_hubungan' => ['nullable', 'string', 'max:50'],
            'darurat_hp' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\-\s]+$/'],
        ], ['regex' => ':attribute hanya berisi angka.'], Biodata::KOLOM);
        ProfilKaryawan::simpanBiodata($k, $data, $request->user());

        return $this->kembali($kode, 'biodata', 'Biodata disimpan.');
    }

    public function store(Request $request, string $kode, string $bagian): RedirectResponse
    {
        return $this->simpan($request, Karyawan::findOrFail($kode), $bagian, null);
    }

    public function update(Request $request, string $kode, string $bagian, int $id): RedirectResponse
    {
        abort_if($bagian === 'dokumen', 404);

        return $this->simpan($request, Karyawan::findOrFail($kode), $bagian, $this->baris($bagian, $kode, $id));
    }

    public function destroy(Request $request, string $kode, string $bagian, int $id): RedirectResponse
    {
        ProfilKaryawan::hapusBaris($bagian, Karyawan::findOrFail($kode), $this->baris($bagian, $kode, $id), $request->user());

        return $this->kembali($kode, $bagian, ProfilKaryawan::BAGIAN[$bagian][1].' dihapus.');
    }

    public function berkas(int $id): StreamedResponse
    {
        $d = Dokumen::findOrFail($id);
        Jejak::catat('buka_dokumen_karyawan', ['modul' => 'hrd-kepegawaian', 'ref_jenis' => 'DokumenKaryawan', 'ref_id' => $d->id,
            'detail' => Dokumen::JENIS[$d->jenis].' karyawan '.$d->kode_karyawan]);

        return Unggahan::sajikan('local', $d->path, $d->nama_asli);
    }

    public function keluar(Request $request, string $kode): RedirectResponse
    {
        $k = Karyawan::findOrFail($kode);
        $data = $request->validate([
            'tanggal_keluar' => ['required', 'date', ...($k->tanggal_masuk ? ['after_or_equal:'.$k->tanggal_masuk->format('Y-m-d')] : [])],
            'alasan' => ['required', Rule::in(array_keys(KaryawanKeluar::ALASAN))],
            'catatan' => ['nullable', 'string', 'max:1000'],
            'periksa' => ['nullable', 'array'],
        ], ['tanggal_keluar.after_or_equal' => 'Tanggal keluar tidak boleh sebelum tanggal masuk.'], ['tanggal_keluar' => 'Tanggal keluar', 'alasan' => 'Alasan']);
        $data['tanggal_keluar'] = \Illuminate\Support\Carbon::parse($data['tanggal_keluar'])->format('Y-m-d');
        $data['catatan'] ??= null;
        $data['periksa'] = array_map(fn () => true, array_intersect_key($data['periksa'] ?? [], KaryawanKeluar::PERIKSA));
        ProfilKaryawan::keluar($k, $data, $request->user());

        return $this->kembali($kode, 'keluar', $data['tanggal_keluar'] <= today()->toDateString()
            ? 'Karyawan dicatat keluar dan dinonaktifkan. Gaji bulan terakhirnya tetap ikut diproses.'
            : 'Tanggal keluar dicatat. Karyawan tetap aktif sampai tanggal itu, lalu dinonaktifkan otomatis.');
    }

    public function batalKeluar(Request $request, string $kode): RedirectResponse
    {
        ProfilKaryawan::batalKeluar(Karyawan::findOrFail($kode), $request->user());

        return $this->kembali($kode, 'keluar', 'Catatan keluar dibatalkan, karyawan aktif kembali.');
    }

    // ── Bagian dalam ──────────────────────────────────────────────────

    private function simpan(Request $request, Karyawan $k, string $bagian, ?Model $baris): RedirectResponse
    {
        $data = $this->validasi($request, $bagian, $k, $baris);
        unset($data['berkas']);
        try {
            ProfilKaryawan::simpanBaris($bagian, $k, $baris, $data, $request->file('berkas'), $request->user());
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return $this->kembali($k->kode, $bagian, ProfilKaryawan::BAGIAN[$bagian][1].($baris ? ' diperbarui.' : ' ditambahkan.'));
    }

    /** @return array<string,mixed> */
    private function validasi(Request $request, string $bagian, Karyawan $k, ?Model $baris): array
    {
        $teks = ['nullable', 'string', 'max:1000'];
        $selesai = ['nullable', 'date', 'after_or_equal:mulai'];

        $data = $request->validate(match ($bagian) {
            'keluarga' => [
                'hubungan' => ['required', Rule::in(array_keys(Keluarga::HUBUNGAN))],
                'nama' => ['required', 'string', 'max:255'],
                'jenis_kelamin' => ['nullable', Rule::in(array_keys(Karyawan::JENIS_KELAMIN))],
                'tanggal_lahir' => ['nullable', 'date', 'before_or_equal:today'],
                'id_santri' => ['nullable', 'integer', 'prohibited_unless:hubungan,anak', Rule::exists('santri', 'id'),
                    Rule::unique('hrd_keluarga', 'id_santri')->where('kode_karyawan', $k->kode)->ignore($baris?->id)],
                'keterangan' => $teks,
            ],
            'pendidikan' => [
                'jenjang' => ['required', Rule::in(array_keys(Pendidikan::JENJANG))],
                'institusi' => ['required', 'string', 'max:255'],
                'jurusan' => ['nullable', 'string', 'max:255'],
                'tahun_lulus' => ['nullable', 'integer', 'min:1950', 'max:'.(now()->year + 1)],
                'diakui_mulai' => ['nullable', 'date'],
                'keterangan' => $teks,
            ],
            'jabatan' => [
                'id_jabatan' => ['required', 'integer', Rule::exists('hrd_jabatan', 'id')->where(fn ($q) => $q
                    ->where(fn ($w) => $w->where('aktif', true)->orWhere('id', $baris?->id_jabatan)))],
                'mulai' => ['required', 'date'],
                'selesai' => $selesai,
                'no_sk' => ['nullable', 'string', 'max:100'],
                'keterangan' => $teks,
            ],
            'kontrak' => [
                'nomor' => ['required', 'string', 'max:100'],
                'jenis' => ['required', Rule::in(array_keys(Kontrak::JENIS))],
                'mulai' => ['required', 'date'],
                'selesai' => ['required_unless:jenis,tetap', ...$selesai],
                'berkas' => Unggahan::aturan(wajib: false),
                'keterangan' => $teks,
            ],
            'dokumen' => [
                'jenis' => ['required', Rule::in(array_keys(Dokumen::JENIS))],
                'keterangan' => ['nullable', 'string', 'max:255'],
                'berkas' => Unggahan::aturan(),
            ],
        }, [
            'selesai.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',
            'selesai.required_unless' => 'Tanggal selesai wajib diisi, kecuali untuk pegawai tetap.',
            'id_santri.prohibited_unless' => 'Hanya anak yang bisa ditautkan ke santri.',
            'id_santri.unique' => 'Santri ini sudah tertaut ke anak lain milik karyawan ini.',
            'berkas.max' => 'Ukuran berkas maksimal '.Unggahan::maksLabel().'.',
        ], ['id_jabatan' => 'Jabatan', 'id_santri' => 'Santri', 'mulai' => 'Tanggal mulai', 'selesai' => 'Tanggal selesai', 'tahun_lulus' => 'Tahun lulus',
            'diakui_mulai' => 'Diakui mulai', 'nomor' => 'Nomor kontrak', 'institusi' => 'Nama sekolah / kampus', 'berkas' => 'Berkas']);

        return $data;
    }

    private function daftar(string $bagian, Karyawan $k)
    {
        [$kelas] = ProfilKaryawan::BAGIAN[$bagian];
        $q = $kelas::where('kode_karyawan', $k->kode);

        return (match ($bagian) {
            'keluarga' => $q->with('santri:id,nama,nis,status')->orderBy('hubungan')->orderBy('tanggal_lahir')->orderBy('id'),
            'pendidikan' => $q->orderByRaw('tahun_lulus DESC NULLS LAST')->orderByDesc('id'),
            'jabatan' => $q->with('jabatan')->orderByRaw('selesai DESC NULLS FIRST')->orderByDesc('mulai'),
            'kontrak' => $q->orderByDesc('mulai')->orderByDesc('id'),
            'dokumen' => $q->orderBy('jenis')->orderByDesc('id'),
        })->get();
    }

    /** Baris dicari DI DALAM milik karyawan itu, supaya id milik orang lain tak bisa diselipkan di alamat. */
    private function baris(string $bagian, string $kode, int $id): Model
    {
        return ProfilKaryawan::BAGIAN[$bagian][0]::where('kode_karyawan', $kode)->findOrFail($id);
    }

    private function kembali(string $kode, string $tab, string $pesan): RedirectResponse
    {
        return redirect()->route('hrd.profil.show', [$kode, 'tab' => $tab])->with('status', $pesan);
    }
}
