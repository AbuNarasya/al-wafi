<?php

namespace App\Http\Controllers;

use App\Exceptions\AppException;
use App\Http\Requests\WaliRequest;
use App\Services\Modules\KesiapanPortalWaliService;
use App\Services\Modules\WaliService;
use App\Support\Export\Exporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Master Wali (satu wali = satu keluarga). Controller tipis → WaliService.
 * nama & telepon otomatis disalin dari kontak utama; telepon unik.
 */
class WaliController extends Controller
{
    public function __construct(private readonly WaliService $service) {}

    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));

        return view('wali.index', [
            'rows' => $this->service->list($q !== '' ? $q : null),
            'q' => $q,
        ]);
    }

    /** Unduh daftar wali beserta ID & anaknya; pencarian yang aktif ikut. */
    public function unduh(Request $request)
    {
        $q = trim((string) $request->query('q', ''));

        return Exporter::download((string) $request->query('format', 'xlsx'), 'wali_santri', 'Wali / Keluarga Santri',
            $this->service->barisUnduhan($q !== '' ? $q : null));
    }

    public function create(): View
    {
        return view('wali.form', ['wali' => new \App\Models\Wali(['kontak_utama' => 'ayah', 'status' => 'aktif']), 'baru' => true]);
    }

    public function store(WaliRequest $request): RedirectResponse
    {
        try {
            $wali = $this->service->create($request->validated());
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('wali.index')->with('status', "Wali {$wali->nama} berhasil ditambahkan.");
    }

    public function edit(int $id): View
    {
        return view('wali.form', ['wali' => $this->service->get($id), 'baru' => false]);
    }

    public function update(WaliRequest $request, int $id): RedirectResponse
    {
        try {
            $wali = $this->service->update($id, $request->validated());
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        // Dibuka dari layar Kesiapan Portal: kembali ke sana, supaya petugas yang
        // membereskan puluhan keluarga tak perlu mencari layarnya lagi tiap kali.
        $kembali = $request->input('dari') === 'kesiapan' ? 'wali.kesiapan_portal' : 'wali.index';

        return redirect()->route($kembali)->with('status', "Wali {$wali->nama} berhasil diperbarui.");
    }

    /**
     * Tandai / lepas AKUN UJI portal (12 Nov 2026): selama mode terbatas hanya keluarga bertanda ini yang bisa
     * memakai seluruh fungsi portal (bayar, dompet, perizinan, …). KHUSUS ADMIN — sama dengan membuka fitur uang.
     */
    public function akunUji(Request $request, int $id): RedirectResponse
    {
        abort_unless($request->user()?->is_admin, 403, 'Hanya administrator yang bisa menandai akun uji.');
        $wali = \App\Models\Wali::findOrFail($id);
        $wali->forceFill(['akun_uji' => $request->boolean('akun_uji')])->save();
        \App\Support\Audit\Jejak::catat('akun_uji_portal', ['modul' => 'wali', 'ref_jenis' => 'Wali', 'ref_id' => $wali->id,
            'detail' => ['nama' => $wali->nama, 'akun_uji' => $wali->akun_uji]]);

        return redirect()->route('wali.edit', $wali->id)->with('status', $wali->akun_uji
            ? "Keluarga {$wali->nama} kini AKUN UJI: bisa memakai seluruh fungsi portal selama masa uji coba."
            : "Tanda akun uji keluarga {$wali->nama} dilepas.");
    }

    public function kesiapanPortal(KesiapanPortalWaliService $kesiapan): View
    {
        return view('wali.kesiapan-portal', $kesiapan->ringkasan());
    }

    public function destroy(int $id): RedirectResponse
    {
        try {
            $this->service->remove($id);
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('wali.index')->with('status', 'Wali berhasil dihapus.');
    }
}
