<?php

namespace App\Http\Controllers;

use App\Exceptions\AppException;
use App\Models\TermTemplate;
use App\Services\Modules\SuratPernyataanService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Surat Pernyataan Wali (PPSB → Setting Awal). Controller tipis → SuratPernyataanService. */
class SuratPernyataanController extends Controller
{
    public function __construct(private readonly SuratPernyataanService $service) {}

    /** Satu tab per jenis surat (SDTQ, SMP/SMA, SDTQ indent, SMP/SMA indent — 22 Des 2026). */
    public function index(Request $request): View
    {
        $jenis = $this->jenis($request->query('jenis'));

        return view('surat-pernyataan.index', ['rows' => $this->service->list($jenis), 'jenis' => $jenis,
            'aktifSemua' => SuratPernyataanService::aktifSemua(),
            'cetakWajib' => \App\Services\PortalWali\SaklarPendaftaran::pernyataanCetakWajib()]);
    }

    /** Jenis dari alamat; tanpa pilihan → jenis pertama yang sudah punya versi aktif (atau SDTQ). */
    private function jenis(mixed $jenis): string
    {
        if (is_string($jenis) && isset(SuratPernyataanService::JENIS[$jenis])) {
            return $jenis;
        }

        return array_key_first(array_filter(SuratPernyataanService::aktifSemua())) ?? array_key_first(SuratPernyataanService::JENIS);
    }

    /** Saklar "hard copy bermaterai wajib sebelum Siap Aktivasi" (21 Des 2026). */
    public function saklarCetak(\Illuminate\Http\Request $request): \Illuminate\Http\RedirectResponse
    {
        $wajib = (bool) $request->validate(['wajib' => ['required', 'boolean']])['wajib'];
        \App\Services\PortalWali\SaklarPendaftaran::aturPernyataanCetak($wajib, (int) $request->user()->id_pengguna);

        return redirect()->route('surat_pernyataan.index')->with('status', $wajib
            ? 'Hard copy surat pernyataan kini WAJIB diterima sebelum calon bisa Siap Aktivasi.'
            : 'Hard copy surat pernyataan tidak lagi menghalangi Siap Aktivasi.');
    }

    public function create(Request $request): View
    {
        // Versi baru berangkat dari teks yang sedang aktif di jenis yang sama — yang biasanya terjadi
        // adalah merevisi beberapa butir, bukan menulis ulang dari nol.
        $jenis = $this->jenis($request->query('jenis'));
        $aktif = SuratPernyataanService::aktif($jenis);

        return view('surat-pernyataan.form', ['row' => new TermTemplate([
            'jenis' => $jenis,
            'judul' => $aktif?->judul ?? 'Surat Pernyataan Wali Santri '.SuratPernyataanService::JENIS[$jenis],
            'isi' => $aktif?->isi,
            'berlaku_mulai' => now()->toDateString(),
        ]), 'baru' => true]);
    }

    public function store(Request $request): RedirectResponse
    {
        $jenis = $request->validate(['jenis' => ['required', \Illuminate\Validation\Rule::in(array_keys(SuratPernyataanService::JENIS))]])['jenis'];
        try {
            $surat = $this->service->create($this->validated($request) + ['jenis' => $jenis], (int) $request->user()->id_pengguna, $request->file('berkas_pdf'));
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('surat_pernyataan.index', ['jenis' => $surat->jenis])->with('status', 'Surat pernyataan '
            .SuratPernyataanService::JENIS[$surat->jenis]." versi {$surat->versi} disimpan"
            .($surat->status === 'aktif' ? ' dan aktif.' : '. Tekan "Jadikan Aktif" bila sudah siap dipakai.'));
    }

    public function edit(int $id): View|RedirectResponse
    {
        $row = TermTemplate::withCount('persetujuan')->findOrFail($id);
        if (SuratPernyataanService::dipakai($row) > 0) {
            return redirect()->route('surat_pernyataan.index', ['jenis' => $row->jenis])
                ->with('error', "Versi {$row->versi} sudah disetujui wali dan terkunci. Buat versi baru untuk mengubah isinya.");
        }

        return view('surat-pernyataan.form', ['row' => $row, 'baru' => false]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        try {
            $surat = $this->service->update($id, $this->validated($request), $request->file('berkas_pdf'), $request->boolean('hapus_pdf'));
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('surat_pernyataan.index', ['jenis' => $surat->jenis])->with('status', "Surat pernyataan versi {$surat->versi} diperbarui.");
    }

    public function aktifkan(int $id): RedirectResponse
    {
        try {
            $surat = $this->service->aktifkan($id);
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('surat_pernyataan.index', ['jenis' => $surat->jenis])
            ->with('status', 'Versi '.$surat->versi.' kini aktif untuk '.SuratPernyataanService::JENIS[$surat->jenis].' — inilah yang tampil kepada wali calon jenis ini.');
    }

    public function destroy(int $id): RedirectResponse
    {
        $jenis = TermTemplate::whereKey($id)->value('jenis');
        try {
            $this->service->remove($id);
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('surat_pernyataan.index', ['jenis' => $jenis])->with('status', 'Surat pernyataan dihapus.');
    }

    /** PDF surat versi ini — untuk petugas (unduhan wali lewat PortalSuratPernyataanController). */
    public function pdf(int $id): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $surat = TermTemplate::findOrFail($id);
        abort_unless($surat->berkas_pdf, 404);

        return \App\Support\Unggahan::sajikan('local', $surat->berkas_pdf, $surat->berkas_pdf_nama);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'judul' => ['required', 'string', 'max:255'],
            'isi' => ['required', 'string', 'max:50000'],
            'berlaku_mulai' => ['required', 'date'],
            // Opsional, PDF saja, ≤ 2 MB (lebih longgar dari batas unggahan umum).
            'berkas_pdf' => ['nullable', 'file', 'mimes:pdf', 'max:'.SuratPernyataanService::MAKS_PDF_KB],
        ], [
            'berkas_pdf.mimes' => 'Berkas surat pernyataan harus PDF.',
            'berkas_pdf.max' => 'Berkas PDF maksimal 2 MB.',
        ]);
    }
}
