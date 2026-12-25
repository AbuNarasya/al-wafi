<?php

namespace App\Http\Controllers;

use App\Exceptions\AppException;
use App\Http\Requests\JalurPendaftaranRequest;
use App\Models\JalurPendaftaran;
use App\Http\Controllers\Concerns\MengaturUrutanTampil;
use App\Services\Modules\JalurPendaftaranService;
use App\Services\PortalWali\SaklarPendaftaran;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Master Jalur Pendaftaran (reguler/tahfizh/beasiswa, dst.). Controller tipis →
 * JalurPendaftaranService. Nilai `kode` dipakai santri.jalur.
 */
class JalurPendaftaranController extends Controller
{
    use MengaturUrutanTampil;

    public function __construct(private readonly JalurPendaftaranService $service) {}

    protected function kelasUrutan(): string
    {
        return JalurPendaftaran::class;
    }

    public function index(): View
    {
        return view('jalur-pendaftaran.index', ['rows' => $this->service->list(), 'saklar' => SaklarPendaftaran::status()]);
    }

    /** Saklar "Pendaftaran baru lewat portal" — selama MATI tak ada akun keluarga / calon santri baru dari portal. */
    public function saklarPendaftaran(Request $request): RedirectResponse
    {
        $buka = $request->validate(['buka' => ['required', 'boolean']])['buka'];
        SaklarPendaftaran::atur((bool) $buka, (int) $request->user()->id_pengguna);

        return redirect()->route('jalur_pendaftaran.index')->with('status', $buka
            ? 'Pendaftaran baru lewat portal DIBUKA. Wali bisa membuat akun & mendaftarkan calon santri.'
            : 'Pendaftaran baru lewat portal DITUTUP. Portal tak bisa membuat akun baru maupun calon santri baru.');
    }

    public function create(): View
    {
        return view('jalur-pendaftaran.form', ['row' => new JalurPendaftaran(['status' => 'aktif']), 'baru' => true]);
    }

    public function store(JalurPendaftaranRequest $request): RedirectResponse
    {
        try {
            $this->service->create($request->validated());
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('jalur_pendaftaran.index')->with('status', 'Jalur pendaftaran berhasil ditambahkan.');
    }

    public function edit(string $kode): View
    {
        $row = JalurPendaftaran::findOrFail($kode);

        return view('jalur-pendaftaran.form', ['row' => $row, 'baru' => false]);
    }

    public function update(JalurPendaftaranRequest $request, string $kode): RedirectResponse
    {
        try {
            $this->service->update($kode, $request->validated());
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('jalur_pendaftaran.index')->with('status', 'Jalur pendaftaran berhasil diperbarui.');
    }

    public function destroy(string $kode): RedirectResponse
    {
        try {
            $this->service->remove($kode);
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('jalur_pendaftaran.index')->with('status', 'Jalur pendaftaran berhasil dihapus.');
    }
}
