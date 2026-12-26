<?php

namespace App\Http\Controllers\Hrd;

use App\Exceptions\AppException;
use App\Http\Controllers\Controller;
use App\Models\Bagian;
use App\Models\BusinessUnit;
use App\Models\Hrd\Jabatan;
use App\Models\Hrd\Lowongan;
use App\Models\Hrd\Pelamar;
use App\Models\User;
use App\Services\Hrd\Rekrutmen;
use App\Support\Akses;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Lowongan kerja & perbandingan pelamarnya (HRD tahap F) — hak `hrd-rekrutmen`; memutuskan: `hrd-setuju-lowongan`. */
class LowonganController extends Controller
{
    public function index(): View
    {
        return view('hrd.lowongan.index', [
            'rows' => Lowongan::with('bagian')->withCount(['pelamar', 'pelamar as baru_count' => fn ($q) => $q->where('tahap', 'lamaran'),
                'pelamar as diterima_count' => fn ($q) => $q->where('tahap', 'diterima')])
                ->orderByRaw("CASE status WHEN 'dibuka' THEN 0 WHEN 'diajukan' THEN 1 WHEN 'draf' THEN 2 ELSE 3 END")->orderByDesc('id')->get(),
            'adaPublik' => Lowongan::sedangMenerima()->exists(),
        ]);
    }

    public function create(): View
    {
        return view('hrd.lowongan.form', ['row' => new Lowongan(['kebutuhan' => 1, 'simpan_bulan' => 12, 'formulir_publik' => true])] + $this->opsi(null));
    }

    public function store(Request $request): RedirectResponse
    {
        [$data, $penilai] = $this->validasi($request, null);
        $l = Lowongan::create($data + ['token' => Rekrutmen::tokenBaru(), 'status' => 'draf']);
        $l->penilai()->sync($penilai);

        return redirect()->route('hrd.lowongan.show', $l->id)->with('status', 'Lowongan disimpan sebagai draf. Tekan Ajukan bila sudah lengkap.');
    }

    public function edit(int $id): View
    {
        $l = Lowongan::with('penilai')->findOrFail($id);
        abort_unless(in_array($l->status, ['draf', 'dibuka'], true), 404);

        return view('hrd.lowongan.form', ['row' => $l] + $this->opsi($l));
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $l = Lowongan::findOrFail($id);
        abort_unless(in_array($l->status, ['draf', 'dibuka'], true), 404);
        [$data, $penilai] = $this->validasi($request, $l);
        $l->update($data);
        $l->penilai()->sync($penilai);

        return redirect()->route('hrd.lowongan.show', $l->id)->with('status', 'Lowongan diperbarui.');
    }

    public function destroy(int $id): RedirectResponse
    {
        $l = Lowongan::findOrFail($id);
        if (! in_array($l->status, ['draf', 'ditutup'], true) || $l->pelamar()->exists()) {
            return back()->with('error', 'Hanya lowongan draf atau ditutup tanpa pelamar yang bisa dihapus.');
        }
        $l->delete();

        return redirect()->route('hrd.lowongan.index')->with('status', 'Lowongan dihapus.');
    }

    public function aksi(Request $request, int $id, string $aksi): RedirectResponse
    {
        $l = Lowongan::findOrFail($id);
        try {
            match ($aksi) {
                'ajukan' => Rekrutmen::ajukan($l, $request->user()),
                'tarik' => Rekrutmen::tarik($l),
                'tutup' => Rekrutmen::tutup($l),
                'buka-lagi' => Rekrutmen::bukaLagi($l),
            };
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', ['ajukan' => 'Lowongan diajukan, menunggu persetujuan.', 'tarik' => 'Pengajuan ditarik, lowongan kembali menjadi draf.',
            'tutup' => 'Lowongan ditutup.', 'buka-lagi' => 'Lowongan dibuka lagi.'][$aksi]);
    }

    /** Daftar pelamar satu lowongan, terurut nilai — sekaligus layar perbandingan. */
    public function show(Request $request, int $id): View
    {
        $l = Lowongan::with(['bagian', 'unitBisnis', 'jabatan', 'penilai', 'pengaju', 'pemutus'])->findOrFail($id);
        $tahap = isset(Pelamar::TAHAP[$request->query('tahap')]) ? $request->query('tahap') : null;
        $semua = $l->pelamar()->with('nilai')->orderBy('id')->get();
        $sama = fn (string $kolom) => $semua->filter(fn ($p) => filled($p->{$kolom}))->countBy(fn ($p) => mb_strtolower($p->{$kolom}));
        [$hp, $email] = [$sama('no_hp'), $sama('email')];

        return view('hrd.lowongan.show', [
            'l' => $l, 'tahap' => $tahap, 'jumlah' => $semua->countBy('tahap'),
            'rows' => $semua->when($tahap, fn ($c) => $c->where('tahap', $tahap))
                ->each(fn ($p) => $p->setAttribute('rerata', Rekrutmen::rerata($p->nilai))
                    ->setAttribute('ganda', ($hp[mb_strtolower($p->no_hp)] ?? 0) > 1 || ($email[mb_strtolower((string) $p->email)] ?? 0) > 1))
                ->sortByDesc(fn ($p) => $p->rerata['total'] ?? -1)->values(),
        ]);
    }

    /** Pindahkan beberapa pelamar sekaligus. */
    public function pindah(Request $request, int $id): RedirectResponse
    {
        $l = Lowongan::findOrFail($id);
        $d = $request->validate(['pelamar' => ['required', 'array'], 'pelamar.*' => ['integer'],
            'tahap' => ['required', Rule::in(array_keys(Pelamar::TAHAP))]], ['pelamar.required' => 'Centang dulu pelamarnya.']);
        $n = 0;
        $gagal = [];
        foreach ($l->pelamar()->whereIn('id', $d['pelamar'])->orderBy('id')->get() as $p) {
            try {
                $n += (int) Rekrutmen::pindah($p, $d['tahap'], null, $request->user());
            } catch (AppException $e) {
                $gagal[] = $e->getMessage();
            }
        }
        $r = back()->with('status', "{$n} pelamar dipindahkan ke tahap ".Pelamar::TAHAP[$d['tahap']].'.');

        return $gagal ? $r->with('error', implode(' ', $gagal)) : $r;
    }

    // ── Persetujuan ───────────────────────────────────────────────────

    public function persetujuan(): View
    {
        return view('hrd.lowongan.persetujuan', [
            'rows' => Lowongan::with(['bagian', 'unitBisnis', 'jabatan', 'pengaju'])->where('status', 'diajukan')->orderBy('diajukan_pada')->get(),
            'riwayat' => Lowongan::with(['bagian', 'pengaju', 'pemutus'])->whereNotNull('diputus_pada')->orderByDesc('diputus_pada')->limit(20)->get(),
        ]);
    }

    public function putuskan(Request $request, int $id): RedirectResponse
    {
        $d = $request->validate(['putusan' => ['required', 'in:setuju,tolak'], 'catatan' => ['nullable', 'required_if:putusan,tolak', 'string', 'max:1000']],
            ['catatan.required_if' => 'Tulis alasannya bila lowongan dikembalikan.']);
        try {
            Rekrutmen::putuskan(Lowongan::findOrFail($id), $d['putusan'] === 'setuju', $d['catatan'] ?? null, $request->user());
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', $d['putusan'] === 'setuju' ? 'Lowongan disetujui dan dibuka.' : 'Lowongan dikembalikan ke HRD.');
    }

    // ── Bagian dalam ──────────────────────────────────────────────────

    /** @return array{0:array<string,mixed>,1:list<int>} */
    private function validasi(Request $request, ?Lowongan $l): array
    {
        $terbuka = $l?->status === 'dibuka'; // yang sudah disetujui: posisi, jumlah & penempatannya terkunci
        $d = $request->validate(($terbuka ? [] : [
            'posisi' => ['required', 'string', 'max:255'],
            'id_jabatan' => ['nullable', 'integer', Rule::exists('hrd_jabatan', 'id')],
            'kode_bagian' => ['nullable', 'string', Rule::exists('bagian', 'kode_bagian')],
            'kode_unit' => ['nullable', 'string', Rule::exists('business_units', 'kode_unit')],
            'kebutuhan' => ['required', 'integer', 'min:1', 'max:999'],
            'simpan_bulan' => ['required', 'integer', 'min:1', 'max:36'],
        ]) + [
            'uraian' => ['nullable', 'string', 'max:5000'],
            'syarat' => ['nullable', 'string', 'max:5000'],
            // Tanggal lama boleh dibiarkan; tanggal BARU harus hari ini atau sesudahnya.
            'batas_lamaran' => ['required', 'date', ...($l?->batas_lamaran->format('Y-m-d') === $request->input('batas_lamaran') ? [] : ['after_or_equal:today'])],
            'formulir_publik' => ['nullable', 'boolean'],
            'penilai' => ['nullable', 'array'],
            'penilai.*' => ['integer', Rule::in(array_keys($this->calonPenilai($l)))],
        ], ['batas_lamaran.after_or_equal' => 'Batas lamaran tidak boleh sudah lewat.'],
            ['kebutuhan' => 'Jumlah dibutuhkan', 'simpan_bulan' => 'Lama data disimpan', 'batas_lamaran' => 'Batas lamaran']);
        $penilai = array_map('intval', $d['penilai'] ?? []);
        unset($d['penilai']);
        $d['formulir_publik'] = $request->boolean('formulir_publik');

        return [$d, $penilai];
    }

    /** @return array<int,string> */
    private function calonPenilai(?Lowongan $l): array
    {
        $kini = $l?->penilai()->pluck('users.id_pengguna')->all() ?? [];

        return User::where('status', 'aktif')->orderBy('nama')->get()
            ->filter(fn (User $u) => in_array($u->id_pengguna, $kini, true) || Akses::bolehUntuk($u, Rekrutmen::MODUL_NILAI, 'buat'))
            ->pluck('nama', 'id_pengguna')->all();
    }

    private function opsi(?Lowongan $l): array
    {
        return [
            'penilaiOptions' => $this->calonPenilai($l),
            'jabatanOptions' => ['' => '— tidak ditentukan —'] + Jabatan::where(fn ($q) => $q->where('aktif', true)->orWhere('id', $l?->id_jabatan))
                ->orderBy('jenis')->orderBy('urutan')->orderBy('nama')->get()->mapWithKeys(fn ($j) => [$j->id => $j->nama.' ('.Jabatan::JENIS[$j->jenis].')'])->all(),
            'bagianOptions' => ['' => '— tanpa bagian —'] + Bagian::orderBy('nama_bagian')->pluck('nama_bagian', 'kode_bagian')->all(),
            'unitOptions' => ['' => '— tanpa unit —'] + BusinessUnit::orderBy('nama_unit')->pluck('nama_unit', 'kode_unit')->all(),
        ];
    }
}
