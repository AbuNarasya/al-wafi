<?php

namespace App\Http\Controllers;

use App\Exceptions\AppException;
use App\Models\PersetujuanTerm;
use App\Models\Santri;
use App\Models\TermTemplate;
use App\Services\Modules\SuratPernyataanService;
use App\Services\PortalWali\MasukWali;
use App\Services\PortalWali\SesiWali;
use App\Support\Unggahan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Unduh PDF surat pernyataan dari portal wali (4 Nov 2026).
 *
 * Boleh diunduh: versi yang sedang AKTIF (dibaca sebelum mendaftar), atau versi
 * yang pernah DISETUJUI keluarga ini (dilihat lagi di halaman anak). Versi lain → 404,
 * supaya draf yang belum diaktifkan petugas tak bocor.
 */
class PortalSuratPernyataanController extends Controller
{
    public function pdf(int $id): StreamedResponse
    {
        $surat = TermTemplate::find($id);
        abort_unless($surat && $surat->berkas_pdf, 404);

        $wali = SesiWali::wali();
        $boleh = $surat->status === 'aktif'
            || ($wali && PersetujuanTerm::where('id_term_template', $surat->id)->where('id_wali', $wali->id)->exists());
        abort_unless($boleh, 404);

        return Unggahan::sajikan('local', $surat->berkas_pdf, $surat->berkas_pdf_nama);
    }

    /**
     * Wali menyetujui ulang surat pernyataan jenis baru — bila jenjang / T.A calon diubah petugas sehingga
     * jenis suratnya berganti (SuratPernyataanService::perluSetujuUlang). Hanya anak keluarga sendiri.
     */
    public function setujuUlang(Request $request, int $id): RedirectResponse
    {
        $wali = SesiWali::wali();
        $santri = Santri::where('id_wali', $wali->id)->findOrFail($id);
        $data = $request->validate([
            'versi_surat' => ['required', 'integer'],
            'sidik_surat' => ['nullable', 'string', 'size:64'],
            'setuju' => ['accepted'],
        ], ['setuju.accepted' => __('Surat pernyataan wajib dibaca dan disetujui.')]);

        $peran = (string) SesiWali::peran($request);
        try {
            (new SuratPernyataanService)->setujuUlang($santri, [
                'versi' => (int) $data['versi_surat'], 'sidik' => $data['sidik_surat'] ?? null,
                'nama' => (string) ($wali->{"nama_{$peran}"} ?: $wali->nama), 'telepon' => $wali->{"telepon_{$peran}"},
                'email' => MasukWali::normalEmail((string) $wali->{"email_{$peran}"}), 'peran' => $peran,
                'ip' => $request->ip(), 'user_agent' => $request->userAgent(),
            ]);
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('portal.anak', $santri->id)->with('status', __('Surat pernyataan disetujui. Jangan lupa menyerahkan cetakan bermaterainya ke panitia PPSB.'));
    }
}
