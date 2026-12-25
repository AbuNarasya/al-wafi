<?php

namespace App\Http\Controllers;

use App\Models\JalurPendaftaran;
use App\Services\Ppsb\AturanBerkas;
use App\Services\Ppsb\DokumenPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** PPSB › Setting Awal › Berkas Pendaftaran — berkas wajib/opsional untuk santri baru & pindahan. */
class BerkasPendaftaranController extends Controller
{
    public function index(): View
    {
        return view('berkas-pendaftaran.index', [
            'aturan' => DokumenPolicy::aturan(),
            'jenis' => DokumenPolicy::jenisDiatur(),
            'jalurPindahan' => JalurPendaftaran::where('pindahan', true)->orderBy('urutan')->pluck('nama')->all(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $pilihan = Rule::in(array_keys(DokumenPolicy::ATURAN));
        $data = $request->validate([
            'aturan' => ['required', 'array'],
            'aturan.baru' => ['required', 'array'], 'aturan.baru.*' => ['required', $pilihan],
            'aturan.pindahan' => ['required', 'array'], 'aturan.pindahan.*' => ['required', $pilihan],
        ]);
        $n = AturanBerkas::simpan($data['aturan'], (int) $request->user()->id_pengguna);

        return redirect()->route('berkas_pendaftaran.index')->with('status', $n === 0
            ? 'Tidak ada aturan yang berubah.' : "Aturan berkas disimpan ({$n} perubahan).");
    }
}
