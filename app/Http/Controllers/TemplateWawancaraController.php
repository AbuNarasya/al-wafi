<?php

namespace App\Http\Controllers;

use App\Exceptions\AppException;
use App\Models\Jenjang;
use App\Models\TemplateWawancara;
use App\Services\Ppsb\Wawancara;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** PPSB › Setting Awal › Template Wawancara (hak `template-wawancara`). */
class TemplateWawancaraController extends Controller
{
    public function index(): View
    {
        return view('wawancara.template-index', [
            'daftar' => TemplateWawancara::with('jenjang')->withCount('sesi')->orderByDesc('aktif')->orderBy('nama')->get(),
            'wajib' => \App\Services\PortalWali\SaklarPendaftaran::wawancaraWajib(),
        ]);
    }

    /** Saklar "wawancara wajib sebelum Selesai Seleksi" (22 Des 2026). */
    public function saklarWajib(Request $request): RedirectResponse
    {
        $wajib = (bool) $request->validate(['wajib' => ['required', 'boolean']])['wajib'];
        \App\Services\PortalWali\SaklarPendaftaran::aturWawancaraWajib($wajib, (int) $request->user()->id_pengguna);

        return redirect()->route('template_wawancara.index')->with('status', $wajib
            ? 'Wawancara kini WAJIB: Selesai Seleksi menunggu minimal satu sesi wawancara selesai.'
            : 'Wawancara tidak lagi menghalangi Selesai Seleksi.');
    }

    public function create(Request $request): View
    {
        return $this->form(new TemplateWawancara(['jenis' => 'orang_tua', 'aktif' => true, 'penanda' => 'Pewawancara']), []);
    }

    public function edit(TemplateWawancara $template): View
    {
        return $this->form($template, Wawancara::struktur($template));
    }

    private function form(TemplateWawancara $tpl, array $struktur): View
    {
        return view('wawancara.template-form', [
            'tpl' => $tpl, 'struktur' => $struktur, 'terkunci' => $tpl->exists && $tpl->dipakai(),
            'jenjang' => Jenjang::orderBy('kode')->get(['kode', 'nama']),
            'jenjangDipilih' => $tpl->exists ? $tpl->jenjang()->pluck('kode')->all() : [],
        ]);
    }

    public function show(TemplateWawancara $template): View
    {
        $template->load(['bagian.pertanyaan', 'jenjang']);

        return view('wawancara.template-show', ['tpl' => $template, 'dipakai' => $template->sesi()->count()]);
    }

    public function store(Request $request, Wawancara $svc): RedirectResponse
    {
        return $this->simpan($request, $svc, null);
    }

    public function update(Request $request, TemplateWawancara $template, Wawancara $svc): RedirectResponse
    {
        return $this->simpan($request, $svc, $template);
    }

    private function simpan(Request $request, Wawancara $svc, ?TemplateWawancara $tpl): RedirectResponse
    {
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:150'],
            'jenis' => ['required', Rule::in(array_keys(TemplateWawancara::JENIS))],
            'judul_cetak' => ['nullable', 'string', 'max:200'],
            'penanda' => ['nullable', 'string', 'max:50'],
            'petunjuk' => ['nullable', 'string', 'max:3000'],
            'jenjang' => ['nullable', 'array'], 'jenjang.*' => ['string', 'exists:jenjang,kode'],
            'struktur' => ['required', 'json'],
        ]);
        $data['aktif'] = $request->boolean('aktif');
        $data['bagian'] = json_decode($data['struktur'], true) ?: [];
        try {
            $tpl = $svc->simpanTemplate($tpl, $data, (int) $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('template_wawancara.show', $tpl)->with('status', 'Template wawancara disimpan.');
    }

    public function duplikat(Request $request, TemplateWawancara $template, Wawancara $svc): RedirectResponse
    {
        $baru = $svc->duplikat($template, (int) $request->user()->id_pengguna);

        return redirect()->route('template_wawancara.edit', $baru)
            ->with('status', 'Salinan dibuat dalam keadaan NONAKTIF. Ubah isinya, lalu centang Aktif agar bisa dipakai.');
    }

    /**
     * Aktif/nonaktif boleh walau template sudah dipakai — isinya tetap terkunci, hanya tak lagi ditawarkan untuk sesi
     * baru. Dulu satu-satunya jalan adalah form ubah yang terkunci (audit PPSB 22 Des 2026).
     */
    public function aktif(Request $request, TemplateWawancara $template): RedirectResponse
    {
        $template->update(['aktif' => ! $template->aktif, 'diubah_oleh' => (int) $request->user()->id_pengguna]);
        \App\Support\Audit\Jejak::catat('ubah_template_wawancara', [
            'modul' => 'template-wawancara', 'ref_jenis' => 'TemplateWawancara', 'ref_id' => $template->id,
            'id_pengguna' => (int) $request->user()->id_pengguna,
            'detail' => "Template wawancara \"{$template->nama}\" ".($template->aktif ? 'diaktifkan' : 'dinonaktifkan').'.',
        ]);

        return back()->with('status', $template->aktif ? 'Template diaktifkan.' : 'Template dinonaktifkan — tak lagi ditawarkan untuk sesi baru.');
    }

    public function destroy(Request $request, TemplateWawancara $template, Wawancara $svc): RedirectResponse
    {
        try {
            $svc->hapusTemplate($template, (int) $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('template_wawancara.index')->with('status', 'Template dihapus.');
    }
}
