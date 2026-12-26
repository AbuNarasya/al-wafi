<?php

namespace App\Http\Controllers\Hrd;

use App\Exceptions\AppException;
use App\Http\Controllers\Controller;
use App\Models\Hrd\Pelamar;
use App\Models\Hrd\PelamarBerkas;
use App\Models\Hrd\PelamarNilai;
use App\Services\Hrd\Rekrutmen;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Layar penilai (tahap F) — hak `hrd-nilai-pelamar`. Seluruhnya disaring lewat Pelamar::untukPenilai: hanya
 * lowongan yang ditugaskan & sedang dinilai. Kontak, alamat, nilai penilai lain, dan gaji tak dikirim ke layar ini.
 */
class PenilaianPelamarController extends Controller
{
    public function index(Request $request): View
    {
        $id = $request->user()->id_pengguna;

        return view('hrd.pelamar.penilaian', [
            'rows' => Pelamar::untukPenilai($id)->with(['lowongan', 'nilai' => fn ($q) => $q->where('id_pengguna', $id)])
                ->orderBy('id_lowongan')->orderBy('nama')->get()->groupBy('id_lowongan'),
        ]);
    }

    public function show(Request $request, int $id): View
    {
        $p = $this->pelamar($request, $id)->load(['lowongan', 'berkas', 'nilai' => fn ($q) => $q->where('id_pengguna', $request->user()->id_pengguna)]);

        return view('hrd.pelamar.nilai', ['p' => $p, 'kini' => $p->nilai->firstWhere('tahap', $p->tahap)]);
    }

    public function simpan(Request $request, int $id): RedirectResponse
    {
        $p = $this->pelamar($request, $id);
        $d = $request->validate(['tahap' => ['required', 'string'], 'nilai' => ['required', 'integer', 'min:0', 'max:100'],
            'saran' => ['required', Rule::in(array_keys(PelamarNilai::SARAN))], 'catatan' => ['nullable', 'string', 'max:2000']]);
        if ($d['tahap'] !== $p->tahap) {
            return back()->withInput()->with('error', 'Pelamar sudah berpindah ke tahap '.Pelamar::TAHAP[$p->tahap].'. Periksa lagi, lalu simpan.');
        }
        try {
            Rekrutmen::nilai($p, ['nilai' => $d['nilai'], 'saran' => $d['saran'], 'catatan' => $d['catatan'] ?? null], $request->user());
        } catch (AppException $e) {
            return redirect()->route('hrd.nilai_pelamar.index')->with('error', $e->getMessage());
        }

        return redirect()->route('hrd.nilai_pelamar.index')->with('status', "Penilaian {$p->nama} disimpan.");
    }

    public function berkas(Request $request, int $id, int $berkas): StreamedResponse
    {
        $p = $this->pelamar($request, $id);

        return PelamarController::sajikan(PelamarBerkas::where('id_pelamar', $p->id)->findOrFail($berkas), Rekrutmen::MODUL_NILAI);
    }

    private function pelamar(Request $request, int $id): Pelamar
    {
        return Pelamar::untukPenilai($request->user()->id_pengguna)->findOrFail($id);
    }
}
