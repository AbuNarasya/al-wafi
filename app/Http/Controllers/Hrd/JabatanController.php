<?php

namespace App\Http\Controllers\Hrd;

use App\Http\Controllers\Controller;
use App\Models\Hrd\Jabatan;
use App\Models\Hrd\Kontrak;
use App\Models\Karyawan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Master jabatan & daftar kontrak karyawan (HRD Lanjutan tahap A) — hak `hrd-kepegawaian`. */
class JabatanController extends Controller
{
    public function index(Request $request): View
    {
        $hariIni = today()->toDateString();

        return view('hrd.jabatan.index', [
            'rows' => Jabatan::withCount(['pemangku', 'pemangku as berlaku_count' => fn ($q) => $q->berlaku($hariIni)
                ->whereHas('karyawan', fn ($k) => $k->where('status', 'aktif'))])
                ->orderBy('jenis')->orderBy('urutan')->orderBy('nama')->get(),
            'ubah' => $request->query('ubah') ? Jabatan::find((int) $request->query('ubah')) : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Jabatan::create($this->validasi($request, null));

        return redirect()->route('hrd.jabatan.index')->with('status', 'Jabatan ditambahkan.');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $row = Jabatan::findOrFail($id);
        $row->update($this->validasi($request, $row));

        return redirect()->route('hrd.jabatan.index')->with('status', 'Jabatan diperbarui.');
    }

    public function destroy(int $id): RedirectResponse
    {
        $row = Jabatan::findOrFail($id);
        if ($row->pemangku()->exists()) {
            return back()->with('error', "Jabatan \"{$row->nama}\" sudah pernah dipangku karyawan. Nonaktifkan saja.");
        }
        $row->delete();

        return redirect()->route('hrd.jabatan.index')->with('status', 'Jabatan dihapus.');
    }

    public function kontrak(): View
    {
        return view('hrd.kontrak.index', [
            'rows' => Kontrak::terkini()->with('karyawan.bagian')->orderByRaw('selesai ASC NULLS LAST')->get(),
            'perlu' => Kontrak::perluDitindak()->pluck('id')->flip(),
            'tanpaKontrak' => Karyawan::where('status', 'aktif')->whereNull('tanggal_keluar')->whereIn('status_kepegawaian', ['kontrak', 'percobaan'])
                ->whereNotIn('kode', Kontrak::select('kode_karyawan'))->orderBy('nama')->get(['kode', 'nama']),
        ]);
    }

    private function validasi(Request $request, ?Jabatan $row): array
    {
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:255', Rule::unique('hrd_jabatan', 'nama')->where('jenis', $request->input('jenis'))->ignore($row?->id)],
            'jenis' => ['required', Rule::in(array_keys(Jabatan::JENIS))],
            'urutan' => ['required', 'integer', 'min:0', 'max:9999'],
            'keterangan' => ['nullable', 'string', 'max:1000'],
        ], ['nama.unique' => 'Jabatan dengan nama dan jenis ini sudah ada.']);

        return $data + ['aktif' => $request->boolean('aktif')];
    }
}
