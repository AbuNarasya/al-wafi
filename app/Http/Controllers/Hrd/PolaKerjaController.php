<?php

namespace App\Http\Controllers\Hrd;

use App\Http\Controllers\Controller;
use App\Models\Hrd\HariLibur;
use App\Models\Hrd\PengaturanHrd;
use App\Models\Hrd\PolaKerja;
use App\Models\Hrd\RiwayatKaryawan;
use App\Models\Karyawan;
use App\Services\Hrd\Prorata;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Pola kerja, hari libur karyawan, dan dasar prorata (HRD Lanjutan tahap B). Tanpa angka gaji → hak `hrd-komponen-gaji`. */
class PolaKerjaController extends Controller
{
    public function index(Request $request): View
    {
        $tahun = (int) $request->query('tahun', now()->year);

        return view('hrd.pola-kerja.index', [
            'pola' => PolaKerja::orderByDesc('bawaan')->orderBy('nama')->get(),
            'ubah' => $request->query('ubah') ? PolaKerja::find((int) $request->query('ubah')) : null,
            'karyawan' => Karyawan::with('bagian')->where('status', 'aktif')->orderBy('nama')->get(),
            'dasar' => Prorata::dasarBawaan(),
            'tahun' => $tahun,
            'libur' => HariLibur::whereDate('mulai', '<=', "{$tahun}-12-31")->whereDate('selesai', '>=', "{$tahun}-01-01")->orderBy('mulai')->get(),
        ]);
    }

    public function simpanPola(Request $request, ?int $id = null): RedirectResponse
    {
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:100', Rule::unique('hrd_pola_kerja', 'nama')->ignore($id)],
            'hari' => ['required', 'array', 'min:1'],
            'hari.*' => ['integer', 'between:1,7'],
            'jam' => ['array'], 'jam.*' => ['array:masuk,pulang'], 'jam.*.*' => ['nullable', 'date_format:H:i'],
        ], ['jam.*.*.date_format' => 'Jam ditulis jam:menit, mis. 07:00.', 'hari.required' => 'Centang minimal satu hari kerja.', 'nama.unique' => 'Pola dengan nama ini sudah ada.']);
        $hari = collect($data['hari'])->map(fn ($h) => (int) $h)->unique()->sort()->values()->all();
        $jam = [];
        foreach ($hari as $h) {
            [$masuk, $pulang] = [$data['jam'][$h]['masuk'] ?? null, $data['jam'][$h]['pulang'] ?? null];
            if (! $masuk && ! $pulang) {
                continue;
            }
            if (! $masuk || ! $pulang || $masuk === $pulang) {
                return back()->withInput()->with('error', 'Jam '.PolaKerja::HARI[$h].': isi jam masuk dan jam pulang yang berbeda, atau kosongkan keduanya.');
            }
            $jam[$h] = [$masuk, $pulang];
        }
        DB::transaction(function () use ($request, $id, $data, $hari, $jam) {
            $p = $id ? PolaKerja::findOrFail($id) : new PolaKerja;
            $bawaan = $p->bawaan || $request->boolean('bawaan'); // selalu harus ada satu pola bawaan → tak bisa dilepas, hanya dipindah
            if ($bawaan) {
                PolaKerja::where('bawaan', true)->where('id', '!=', $id ?? 0)->update(['bawaan' => false]);
            }
            $p->fill(['nama' => $data['nama'], 'hari' => $hari, 'jam' => $jam ?: null, 'bawaan' => $bawaan])->save();
        });

        return redirect()->route('hrd.pola_kerja.index')->with('status', 'Pola kerja disimpan.');
    }

    public function hapusPola(int $id): RedirectResponse
    {
        $p = PolaKerja::findOrFail($id);
        if ($p->bawaan) {
            return back()->with('error', 'Pola bawaan tidak bisa dihapus. Jadikan pola lain sebagai bawaan dulu.');
        }
        if ($n = Karyawan::where('id_pola_kerja', $id)->count()) {
            return back()->with('error', "Pola \"{$p->nama}\" masih dipakai {$n} karyawan. Pindahkan dulu.");
        }
        $p->delete();

        return redirect()->route('hrd.pola_kerja.index')->with('status', 'Pola kerja dihapus.');
    }

    public function simpanKaryawan(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'karyawan' => ['required', 'array', 'min:1'],
            'karyawan.*' => ['string', Rule::exists('karyawan', 'kode')],
            'id_pola_kerja' => ['nullable', 'integer', Rule::exists('hrd_pola_kerja', 'id')],
        ], ['karyawan.required' => 'Centang karyawan yang polanya diubah.']);
        $nama = PolaKerja::pluck('nama', 'id');
        $n = DB::transaction(function () use ($data, $nama, $request) {
            $n = 0;
            foreach (Karyawan::whereIn('kode', $data['karyawan'])->get() as $k) {
                $baru = $data['id_pola_kerja'] ? (int) $data['id_pola_kerja'] : null;
                if ($k->id_pola_kerja === $baru) {
                    continue;
                }
                $lama = $k->id_pola_kerja;
                $k->forceFill(['id_pola_kerja' => $baru])->save();
                RiwayatKaryawan::create(['kode_karyawan' => $k->kode, 'id_pengguna' => $request->user()->id_pengguna, 'sumber' => 'pola_kerja',
                    'kolom' => 'pola_kerja', 'nilai_lama' => $nama[$lama] ?? 'bawaan', 'nilai_baru' => $nama[$baru] ?? 'bawaan', 'rahasia' => false, 'dibuat_pada' => now()]);
                $n++;
            }

            return $n;
        });

        return redirect()->route('hrd.pola_kerja.index')->with('status', "Pola kerja {$n} karyawan diperbarui.");
    }

    public function simpanDasar(Request $request): RedirectResponse
    {
        $data = $request->validate(['dasar' => ['required', Rule::in(['kerja', 'kalender'])]]);
        PengaturanHrd::updateOrCreate(['kunci' => Prorata::KUNCI], ['nilai' => $data['dasar'], 'diubah_oleh' => $request->user()->id_pengguna]);

        return redirect()->route('hrd.pola_kerja.index')->with('status', 'Dasar prorata disimpan. Berlaku untuk paket Draf saat dihitung ulang; slip yang sudah disetujui tidak berubah.');
    }

    public function simpanLibur(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:150'],
            'mulai' => ['required', 'date'],
            'selesai' => ['nullable', 'date', 'after_or_equal:mulai'],
        ], ['selesai.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.']);
        $data['selesai'] = $data['selesai'] ?? $data['mulai'];
        HariLibur::create($data);

        return redirect()->route('hrd.pola_kerja.index', ['tahun' => substr($data['mulai'], 0, 4)])->with('status', 'Hari libur ditambahkan.');
    }

    public function hapusLibur(int $id): RedirectResponse
    {
        $l = HariLibur::findOrFail($id);
        $l->delete();

        return redirect()->route('hrd.pola_kerja.index', ['tahun' => $l->mulai->year])->with('status', 'Hari libur dihapus.');
    }
}
