<?php

namespace App\Http\Controllers;

use App\Exceptions\AppException;
use App\Models\Karyawan;
use App\Models\SesiWawancara;
use App\Models\TemplateWawancara;
use App\Services\Modules\BeritaAcaraClearance;
use App\Services\Ppsb\Wawancara;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** PPSB › Proses Seleksi › Wawancara (hak `wawancara-ppsb`) — sesi, QR untuk HP pewawancara, hasil & cetak. */
class WawancaraController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->query('status', 'belum');
        $q = SesiWawancara::with(['santri.jenjang', 'template'])->latest('id');
        if (array_key_exists($status, SesiWawancara::STATUS)) {
            $q->where('status', $status);
        }
        if ($cari = trim((string) $request->query('cari'))) {
            $q->whereHas('santri', fn ($s) => $s->where('nama', 'ilike', "%{$cari}%"));
        }

        return view('wawancara.index', [
            'daftar' => $q->paginate(30)->withQueryString(), 'status' => $status, 'cari' => $cari,
            'calon' => Wawancara::calonDalamProses()->with('jenjang')->orderBy('nama')->get(['id', 'nama', 'kode_jenjang', 'status']),
            'template' => TemplateWawancara::with('jenjang')->where('aktif', true)->orderBy('nama')->get(),
            'karyawan' => Karyawan::where('status', 'aktif')->orderBy('nama')->get(['kode', 'nama']),
            'idSantri' => (int) $request->query('santri'),
        ]);
    }

    /**
     * Rekap hasil wawancara per calon (22 Des 2026, keputusan user): status & rekomendasi per jenis template, tanpa
     * jawaban (jawaban tetap dibuka per sesi). Setiap pembukaan tercatat — hasil wawancara rahasia.
     */
    public function rekap(Request $request): View
    {
        $daftarTa = \App\Models\TahunAjaran::orderByDesc('kode')->pluck('kode');
        $ta = (string) ($request->query('ta') ?: (\App\Models\TahunAjaran::where('default_pendaftaran', true)->value('kode') ?? $daftarTa->first()));
        $saring = [
            'jenjang' => (string) $request->query('jenjang'), 'gelombang' => (string) $request->query('gelombang'),
            'rekomendasi' => in_array($request->query('rekomendasi'), ['ya', 'tidak', 'belum'], true) ? (string) $request->query('rekomendasi') : '',
            'cari' => trim((string) $request->query('cari')),
        ];
        $selesaiTidak = fn ($q) => $q->where('status', 'selesai')->where('rekomendasi', 'tidak_direkomendasikan');

        $q = \App\Models\Santri::query()->where('tahun_ajaran', $ta)->whereNotIn('status', ['alumni', 'keluar'])
            ->when($saring['jenjang'], fn ($q, $v) => $q->where('kode_jenjang', $v))
            ->when($saring['gelombang'], fn ($q, $v) => $q->where('gelombang', $v))
            ->when($saring['cari'], fn ($q, $v) => $q->where('nama', 'ilike', "%{$v}%"))
            ->when($saring['rekomendasi'] === 'tidak', fn ($q) => $q->whereHas('sesiWawancara', $selesaiTidak))
            ->when($saring['rekomendasi'] === 'ya', fn ($q) => $q->whereHas('sesiWawancara', fn ($s) => $s->where('status', 'selesai'))
                ->whereDoesntHave('sesiWawancara', $selesaiTidak))
            ->when($saring['rekomendasi'] === 'belum', fn ($q) => $q->whereDoesntHave('sesiWawancara', fn ($s) => $s->where('status', 'selesai')))
            ->with(['jenjang:kode,nama', 'sesiWawancara' => fn ($s) => $s->where('status', '!=', 'dibatalkan')->with('template:id,jenis')->latest('id')])
            ->orderBy('nama');

        \App\Support\Audit\Jejak::catat('lihat_rekap_wawancara', [
            'modul' => 'wawancara-ppsb', 'id_pengguna' => (int) $request->user()->id_pengguna,
            'detail' => "Rekap hasil wawancara T.A {$ta} dibuka".(array_filter($saring) ? ' (saringan: '.json_encode(array_filter($saring), JSON_UNESCAPED_UNICODE).')' : '').'.',
        ]);

        return view('wawancara.rekap', [
            'ta' => $ta, 'daftarTa' => $daftarTa, 'saring' => $saring,
            'baris' => $q->paginate(50)->withQueryString(),
            'jenjang' => \App\Models\Jenjang::where('status', 'aktif')->orderBy('urutan')->get(['kode', 'nama']),
            'gelombang' => \App\Models\Gelombang::where('tahun_ajaran', $ta)->orderBy('kode')->pluck('nama', 'kode'),
        ]);
    }

    public function store(Request $request, Wawancara $svc): RedirectResponse
    {
        $data = $request->validate([
            'id_santri' => ['required', 'integer'], 'id_template' => ['required', 'integer'],
            'kode_karyawan' => ['nullable', 'string', 'exists:karyawan,kode'],
            'pewawancara_nama' => ['nullable', 'string', 'max:150'],
            'jadwal' => ['nullable', 'date'], 'tempat' => ['nullable', 'string', 'max:150'],
        ]);
        try {
            $sesi = $svc->buatSesi($data, (int) $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('wawancara.show', $sesi)->with('status', 'Sesi dibuat. Saat pewawancara datang ke PPSB, tekan "Tampilkan QR" dan minta ia memindainya dengan HP-nya.');
    }

    public function show(Request $request, SesiWawancara $sesi, Wawancara $svc): View
    {
        $sesi->load(['santri.jenjang', 'santri.wali', 'template.bagian.pertanyaan', 'jawaban']);
        $svc->catat($sesi, 'lihat_hasil_wawancara', "Sesi wawancara {$sesi->santri?->nama} dibuka di layar staf.", (int) $request->user()->id_pengguna);

        return view('wawancara.show', ['sesi' => $sesi, 'jawaban' => $sesi->jawaban->keyBy('id_pertanyaan')]);
    }

    /** QR hanya untuk dipindai di depan petugas — tak ada tombol salin/kirim link. */
    public function qr(Request $request, SesiWawancara $sesi, Wawancara $svc): View|RedirectResponse
    {
        try {
            $kode = $svc->kodeUntukQr($sesi->load('santri'), (int) $request->user()->id_pengguna);
        } catch (AppException $e) {
            return redirect()->route('wawancara.show', $sesi)->with('error', $e->getMessage());
        }
        $url = route('wawancara_link.form', $kode);

        $sesi->refresh()->load('santri');

        return view('wawancara.qr', ['sesi' => $sesi, 'qr' => BeritaAcaraClearance::qrPng($url, 7), 'kodeMasuk' => $svc->kodeMasukBaru($sesi)]);
    }

    public function ikatUlang(Request $request, SesiWawancara $sesi, Wawancara $svc): RedirectResponse
    {
        return $this->aksi(fn () => $svc->ikatUlang($sesi->load('santri'), (int) $request->user()->id_pengguna),
            redirect()->route('wawancara.qr', $sesi), 'HP lama dilepas. Minta pewawancara memindai QR baru ini dengan HP-nya.', $sesi);
    }

    public function batalkan(Request $request, SesiWawancara $sesi, Wawancara $svc): RedirectResponse
    {
        return $this->aksi(fn () => $svc->batalkan($sesi->load('santri'), (int) $request->user()->id_pengguna),
            redirect()->route('wawancara.show', $sesi), 'Sesi dibatalkan; link-nya mati.', $sesi);
    }

    public function bukaUlang(Request $request, SesiWawancara $sesi, Wawancara $svc): RedirectResponse
    {
        return $this->aksi(fn () => $svc->bukaUlang($sesi->load('santri'), (int) $request->user()->id_pengguna),
            redirect()->route('wawancara.qr', $sesi), 'Sesi dibuka ulang. Minta pewawancara memindai QR baru ini untuk memperbaiki isiannya.', $sesi);
    }

    private function aksi(callable $f, RedirectResponse $berhasil, string $pesan, SesiWawancara $sesi): RedirectResponse
    {
        try {
            $f();
        } catch (AppException $e) {
            return redirect()->route('wawancara.show', $sesi)->with('error', $e->getMessage());
        }

        return $berhasil->with('status', $pesan);
    }

    public function cetak(Request $request, SesiWawancara $sesi, Wawancara $svc): View
    {
        $sesi->load(['santri.jenjang', 'santri.wali', 'template.bagian.pertanyaan', 'jawaban']);
        $svc->catat($sesi, 'cetak_hasil_wawancara', "Hasil wawancara {$sesi->santri?->nama} dicetak.", (int) $request->user()->id_pengguna);

        return view('wawancara.cetak', ['sesi' => $sesi, 'jawaban' => $sesi->jawaban->keyBy('id_pertanyaan')]);
    }
}
