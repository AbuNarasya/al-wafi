<?php

namespace App\Http\Controllers\Hrd;

use App\Exceptions\AppException;
use App\Http\Controllers\Controller;
use App\Models\Bagian;
use App\Models\BusinessUnit;
use App\Models\Hrd\Jabatan;
use App\Models\Hrd\Kontrak;
use App\Models\Hrd\Lowongan;
use App\Models\Hrd\Pelamar;
use App\Models\Hrd\PelamarBerkas;
use App\Models\Hrd\Penawaran;
use App\Models\Hrd\Pendidikan;
use App\Models\Karyawan;
use App\Services\Hrd\BrankasHrd;
use App\Services\Hrd\Rekrutmen;
use App\Support\Audit\Jejak;
use App\Support\Unggahan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Pelamar kerja dari sisi HRD (tahap F) — hak `hrd-rekrutmen`; angka gaji penawaran hanya saat brankas terbuka. */
class PelamarController extends Controller
{
    public const LABEL = ['nama' => 'Nama lengkap', 'jenis_kelamin' => 'Jenis kelamin', 'tempat_lahir' => 'Tempat lahir', 'tanggal_lahir' => 'Tanggal lahir',
        'alamat' => 'Alamat', 'no_hp' => 'Nomor HP / WhatsApp', 'email' => 'Email', 'jenjang' => 'Pendidikan terakhir', 'institusi' => 'Nama sekolah / kampus',
        'jurusan' => 'Jurusan', 'tahun_lulus' => 'Tahun lulus', 'pengalaman' => 'Pengalaman kerja'];

    public function create(int $lowongan): View
    {
        $l = Lowongan::findOrFail($lowongan);
        abort_unless($l->status === 'dibuka', 404);

        return view('hrd.pelamar.form', ['l' => $l, 'row' => new Pelamar]);
    }

    public function store(Request $request, int $lowongan): RedirectResponse
    {
        $l = Lowongan::findOrFail($lowongan);
        $data = $request->validate(self::aturan(false) + self::aturanBerkas(false), self::PESAN, self::LABEL);
        try {
            $p = Rekrutmen::daftarkan($l, self::isian($data), (array) $request->file('berkas', []), $request->user());
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('hrd.pelamar.show', $p->id)->with('status', 'Pelamar ditambahkan.');
    }

    public function show(int $id): View
    {
        $p = Pelamar::with(['lowongan.bagian', 'berkas', 'nilai.penilai', 'riwayat.pengguna', 'penawaran', 'karyawan'])->findOrFail($id);
        $terbuka = BrankasHrd::terbuka();

        return view('hrd.pelamar.show', [
            'p' => $p, 'rerata' => Rekrutmen::rerata($p->nilai), 'terbuka' => $terbuka,
            // Angkanya dibuka HANYA saat brankas terbuka; selain itu kolomnya tak pernah disentuh.
            'gaji' => $terbuka && $p->penawaran ? $p->penawaran->only(['gaji_pokok', 'tunjangan', 'catatan_gaji']) : [],
        ] + ($p->tahap === 'diterima' && ! $p->kode_karyawan ? [
            'jabatanOptions' => ['' => '— isi nanti —'] + Jabatan::where('aktif', true)->orderBy('jenis')->orderBy('urutan')->orderBy('nama')->get()
                ->mapWithKeys(fn ($j) => [$j->id => $j->nama.' ('.Jabatan::JENIS[$j->jenis].')'])->all(),
            'bagianOptions' => ['' => '— tanpa bagian —'] + Bagian::orderBy('nama_bagian')->pluck('nama_bagian', 'kode_bagian')->all(),
            'unitOptions' => ['' => '— tanpa unit —'] + BusinessUnit::orderBy('nama_unit')->pluck('nama_unit', 'kode_unit')->all(),
        ] : []));
    }

    public function edit(int $id): View
    {
        $p = $this->terbukaUbah($id);

        return view('hrd.pelamar.form', ['l' => $p->lowongan, 'row' => $p]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $p = $this->terbukaUbah($id);
        $p->update(self::isian($request->validate(self::aturan(false), self::PESAN, self::LABEL)));

        return redirect()->route('hrd.pelamar.show', $id)->with('status', 'Data pelamar diperbarui.');
    }

    public function destroy(int $id): RedirectResponse
    {
        $p = Pelamar::findOrFail($id);

        return $this->coba(function () use ($p) {
            Rekrutmen::hapus($p);
            Jejak::catat('hapus_pelamar', ['modul' => Rekrutmen::MODUL, 'ref_jenis' => 'Pelamar', 'ref_id' => $p->id, 'detail' => 'Pelamar '.$p->nomor]);

            return redirect()->route('hrd.lowongan.show', $p->id_lowongan)->with('status', 'Data dan berkas pelamar dihapus permanen.');
        });
    }

    public function tahap(Request $request, int $id): RedirectResponse
    {
        $d = $request->validate(['tahap' => ['required', Rule::in(array_keys(Pelamar::TAHAP))], 'catatan' => ['nullable', 'string', 'max:1000']]);

        return $this->coba(fn () => Rekrutmen::pindah(Pelamar::findOrFail($id), $d['tahap'], $d['catatan'] ?? null, $request->user())
            ? back()->with('status', 'Tahap diubah menjadi '.Pelamar::TAHAP[$d['tahap']].'.')
            : back()->with('error', 'Pelamar sudah pada tahap itu.'));
    }

    public function penawaran(Request $request, int $id): RedirectResponse
    {
        $d = $request->validate(['mulai_kerja' => ['nullable', 'date'], 'berlaku_sampai' => ['nullable', 'date'],
            'jawaban' => ['required', Rule::in(array_keys(Penawaran::JAWABAN))]]);

        return $this->coba(function () use ($d, $id, $request) {
            Rekrutmen::tawarkan(Pelamar::findOrFail($id), $d + ['mulai_kerja' => null, 'berlaku_sampai' => null], $request->user());

            return back()->with('status', 'Penawaran disimpan.');
        });
    }

    public function gaji(Request $request, int $id): RedirectResponse
    {
        $d = $request->validate(['gaji_pokok' => ['nullable', 'numeric', 'min:0', 'max:9999999999'], 'tunjangan' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'catatan_gaji' => ['nullable', 'string', 'max:1000']], [], ['gaji_pokok' => 'Gaji pokok', 'tunjangan' => 'Tunjangan', 'catatan_gaji' => 'Rincian']);

        return $this->coba(function () use ($d, $id) {
            Rekrutmen::tawarkanGaji(Pelamar::findOrFail($id), $d + ['gaji_pokok' => null, 'tunjangan' => null, 'catatan_gaji' => null]);

            return back()->with('status', 'Gaji yang ditawarkan disimpan terenkripsi.');
        });
    }

    public function jadikanKaryawan(Request $request, int $id): RedirectResponse
    {
        $d = $request->validate([
            'kode' => ['required', 'string', 'max:50', Rule::unique('karyawan', 'kode')],
            'status_kepegawaian' => ['required', Rule::in(array_keys(Karyawan::STATUS_KEPEGAWAIAN))],
            'tanggal_masuk' => ['required', 'date'],
            'kode_bagian' => ['nullable', 'string', Rule::exists('bagian', 'kode_bagian')],
            'kode_unit' => ['nullable', 'string', Rule::exists('business_units', 'kode_unit')],
            'id_jabatan' => ['nullable', 'integer', Rule::exists('hrd_jabatan', 'id')->where('aktif', true)],
            'kontrak_nomor' => ['nullable', 'string', 'max:100'],
            'kontrak_jenis' => ['nullable', 'required_with:kontrak_nomor', Rule::in(array_keys(Kontrak::JENIS))],
            'kontrak_selesai' => ['nullable', 'date', 'after_or_equal:tanggal_masuk',
                Rule::requiredIf(fn () => filled($request->input('kontrak_nomor')) && $request->input('kontrak_jenis') !== 'tetap')],
        ], ['kode.unique' => 'Kode karyawan ini sudah dipakai.', 'kontrak_jenis.required_with' => 'Pilih jenis kontraknya.',
            'kontrak_selesai.required' => 'Tanggal selesai kontrak wajib diisi, kecuali untuk pegawai tetap.',
            'kontrak_selesai.after_or_equal' => 'Kontrak tidak boleh selesai sebelum tanggal masuk.'],
            ['kode' => 'Kode karyawan', 'tanggal_masuk' => 'Tanggal masuk', 'status_kepegawaian' => 'Status kepegawaian']);
        $d += array_fill_keys(['kode_bagian', 'kode_unit', 'id_jabatan', 'kontrak_nomor', 'kontrak_jenis', 'kontrak_selesai'], null);
        $d['tanggal_masuk'] = Carbon::parse($d['tanggal_masuk'])->format('Y-m-d');

        return $this->coba(function () use ($d, $id, $request) {
            $k = Rekrutmen::jadikanKaryawan(Pelamar::findOrFail($id), $d, $request->user());

            return back()->with('status', "{$k->nama} sudah menjadi karyawan. Gajinya diisi di HRD › Payroll › Gaji Karyawan.");
        });
    }

    // ── Berkas ────────────────────────────────────────────────────────

    public function unggah(Request $request, int $id): RedirectResponse
    {
        $p = $this->terbukaUbah($id);
        $request->validate(['jenis' => ['required', Rule::in(array_keys(PelamarBerkas::JENIS))], 'berkas' => Unggahan::aturan()], self::PESAN);

        return $this->coba(function () use ($p, $request) {
            Rekrutmen::simpanBerkas($p, $request->input('jenis'), $request->file('berkas'));

            return back()->with('status', 'Berkas ditambahkan.');
        });
    }

    public function berkas(int $id, int $berkas): StreamedResponse
    {
        return self::sajikan(PelamarBerkas::where('id_pelamar', $id)->findOrFail($berkas), Rekrutmen::MODUL);
    }

    public function hapusBerkas(int $id, int $berkas): RedirectResponse
    {
        Rekrutmen::hapusBerkas(PelamarBerkas::where('id_pelamar', $id)->findOrFail($berkas));

        return back()->with('status', 'Berkas dihapus.');
    }

    // ── Dipakai bersama formulir publik & layar penilai ───────────────

    public const PESAN = ['no_hp.regex' => 'Nomor HP hanya berisi angka.', 'berkas.*.max' => 'Ukuran tiap berkas maksimal '.Unggahan::MAKS_KB.' KB.',
        'berkas.max' => 'Ukuran berkas maksimal '.Unggahan::MAKS_KB.' KB.', 'berkas.*.mimes' => 'Berkas harus PDF atau gambar (JPG, PNG, WEBP).',
        'berkas.cv.required' => 'CV wajib dilampirkan.', 'setuju.accepted' => 'Centang persetujuan penggunaan data untuk mengirim lamaran.',
        'tanggal_lahir.before' => 'Periksa lagi tanggal lahirnya.'];

    /** @return array<string,list<mixed>> aturan isian; $publik = kolom yang dibutuhkan seleksi wajib diisi */
    public static function aturan(bool $publik): array
    {
        $w = $publik ? 'required' : 'nullable';

        return [
            'nama' => ['required', 'string', 'max:255'],
            'jenis_kelamin' => ['required', Rule::in(array_keys(Karyawan::JENIS_KELAMIN))],
            'tempat_lahir' => ['nullable', 'string', 'max:100'],
            'tanggal_lahir' => [$w, 'date', 'after:1930-01-01', 'before:'.today()->subYears(15)->toDateString()],
            'alamat' => [$w, 'string', 'max:1000'],
            'no_hp' => ['required', 'string', 'min:8', 'max:30', 'regex:/^[0-9+\-\s]+$/'],
            'email' => [$w, 'email', 'max:255'],
            'jenjang' => [$w, Rule::in(array_keys(Pendidikan::JENJANG))],
            'institusi' => [$w, 'string', 'max:255'],
            'jurusan' => ['nullable', 'string', 'max:255'],
            'tahun_lulus' => ['nullable', 'integer', 'min:1950', 'max:'.(now()->year + 1)],
            'pengalaman' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /** @return array<string,list<mixed>> */
    public static function aturanBerkas(bool $cvWajib): array
    {
        $r = ['berkas' => ['nullable', 'array:'.implode(',', array_keys(PelamarBerkas::JENIS))]];
        foreach (array_keys(PelamarBerkas::JENIS) as $j) {
            $r["berkas.{$j}"] = Unggahan::aturan(wajib: $cvWajib && $j === 'cv');
        }

        return $r;
    }

    /** @return array<string,mixed> hanya kolom pelamar, email dirapikan */
    public static function isian(array $data): array
    {
        $d = array_intersect_key($data, self::LABEL);
        $d['email'] = filled($d['email'] ?? null) ? mb_strtolower(trim($d['email'])) : null;

        return $d;
    }

    public static function sajikan(PelamarBerkas $b, string $modul): StreamedResponse
    {
        Jejak::catat('buka_berkas_pelamar', ['modul' => $modul, 'ref_jenis' => 'Pelamar', 'ref_id' => $b->id_pelamar, 'detail' => PelamarBerkas::JENIS[$b->jenis]]);

        return Unggahan::sajikan('local', $b->path, $b->nama_asli);
    }

    private function terbukaUbah(int $id): Pelamar
    {
        $p = Pelamar::with('lowongan')->findOrFail($id);
        abort_if($p->kode_karyawan !== null, 404);

        return $p;
    }

    private function coba(callable $kerja): RedirectResponse
    {
        try {
            return $kerja();
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }
}
