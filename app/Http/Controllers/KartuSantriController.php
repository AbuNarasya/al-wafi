<?php

namespace App\Http\Controllers;

use App\Exceptions\AppException;
use App\Models\Jenjang;
use App\Models\KartuSantri;
use App\Models\KirimanKartuIse;
use App\Models\Kelas;
use App\Models\PenangguhanKartu;
use App\Models\PinSantri;
use App\Models\Santri;
use App\Services\Ise\KirimKartuIse;
use App\Services\Modules\KartuSantriService;
use App\Services\Modules\PenangguhanKartuService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Layar staf KARTU SANTRI — pasang kartu RFID (tempel kartu di pembaca USB), blokir,
 * buka blokir. Hak: kartu-santri lihat / buat (pasang) / ubah (blokir & buka).
 * Logika: [[KartuSantriService]].
 */
class KartuSantriController extends Controller
{
    public function __construct(private readonly KartuSantriService $kartu) {}

    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $tab = in_array($request->query('tab'), ['diblokir', 'penangguhan'], true) ? $request->query('tab') : 'santri';
        $hanyaBerlaku = $request->query('keadaan', 'berlaku') !== 'semua';
        $penangguhan = $tab === 'penangguhan'
            ? PenangguhanKartu::with(['santri:id,nama,nis', 'pencatat:id_pengguna,nama', 'pencabut:id_pengguna,nama'])
                ->when($hanyaBerlaku, fn ($w) => $w->berlaku())
                ->when($q !== '', fn ($w) => $w->whereHas('santri', fn ($s) => $s->where(fn ($x) => $x->where('nama', 'ilike', "%{$q}%")->orWhere('nis', 'ilike', "%{$q}%"))))
                ->orderByDesc('mulai')->paginate(30)->withQueryString()
            : null;

        // Saringan & urutan (9 Des 2026, permintaan user): jenjang, kelas, keadaan kartu, PIN; `tanpa_kartu=1` lama = kartu belum.
        $saring = [
            'jenjang' => (string) $request->query('jenjang', ''),
            'kelas' => (string) $request->query('kelas', ''),
            'kartu' => in_array($request->query('kartu'), ['ada', 'belum', 'ditangguhkan'], true) ? $request->query('kartu') : ($request->boolean('tanpa_kartu') ? 'belum' : ''),
            'pin' => in_array($request->query('pin'), ['ada', 'belum'], true) ? $request->query('pin') : '',
            'urut' => in_array($request->query('urut'), ['nis', 'kelas'], true) ? $request->query('urut') : 'nama',
            // Kiriman kartu ke ISE (10 Des 2026).
            'ise' => in_array($request->query('ise'), ['gagal', 'menunggu'], true) ? $request->query('ise') : '',
        ];
                $santri = Santri::with(['kartuAktif', 'dompet', 'jenjang:kode,nama', 'kelas:id,nama'])->where('santri.status', 'aktif')
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('santri.nama', 'ilike', "%{$q}%")->orWhere('santri.nis', 'ilike', "%{$q}%")))
            ->when($saring['jenjang'] !== '', fn ($w) => $w->where('santri.kode_jenjang', $saring['jenjang']))
            ->when($saring['kelas'] === 'tanpa', fn ($w) => $w->whereNull('santri.id_kelas'))
            ->when(ctype_digit($saring['kelas']), fn ($w) => $w->where('santri.id_kelas', (int) $saring['kelas']))
            ->when($saring['kartu'] === 'ada', fn ($w) => $w->whereHas('kartuAktif'))
            ->when($saring['kartu'] === 'belum', fn ($w) => $w->whereDoesntHave('kartuAktif'))
            ->when($saring['kartu'] === 'ditangguhkan', fn ($w) => $w->whereIn('santri.id', PenangguhanKartu::berlaku()->select('id_santri')))
            ->when($saring['pin'] === 'ada', fn ($w) => $w->whereIn('santri.id', PinSantri::select('id_santri')))
            ->when($saring['pin'] === 'belum', fn ($w) => $w->whereNotIn('santri.id', PinSantri::select('id_santri')))
            ->when($saring['ise'] !== '', fn ($w) => $w->whereIn('santri.id', KirimanKartuIse::where('status', $saring['ise'])->select('id_santri')))
            ->when($saring['urut'] === 'kelas', fn ($w) => $w->leftJoin('kelas', 'kelas.id', '=', 'santri.id_kelas')->select('santri.*')
                ->orderBy('santri.kode_jenjang')->orderByRaw('kelas.nama IS NULL')->orderBy('kelas.nama'))
            ->when($saring['urut'] === 'nis', fn ($w) => $w->orderBy('santri.nis'))
            ->orderBy('santri.nama')->paginate(30)->withQueryString();

        return view('kartu-santri.index', [
            'tab' => $tab,
            'q' => $q,
            'saring' => $saring,
            'pilihanJenjang' => Jenjang::orderBy('urutan')->pluck('nama', 'kode'),
            'pilihanKelas' => Kelas::where('status', 'aktif')->when($saring['jenjang'] !== '', fn ($w) => $w->where('kode_jenjang', $saring['jenjang']))
                ->with('jenjang:kode,nama')->orderBy('kode_jenjang')->orderBy('tingkat')->orderBy('nama')->get(['id', 'nama', 'kode_jenjang']),
            'santri' => $santri,
            'punyaPin' => PinSantri::whereIn('id_santri', $santri->pluck('id'))->pluck('id_santri')->flip(),
            'diblokir' => $tab === 'diblokir'
                ? KartuSantri::with('santri:id,nama,nis')->where('status', 'diblokir')->orderByDesc('diblokir_pada')->paginate(30)->withQueryString()
                : null,
            'batasBawaan' => KartuSantriService::batasBawaan(),
            'ringkas' => [
                'aktif' => Santri::where('status', 'aktif')->count(),
                'berkartu' => KartuSantri::where('status', 'aktif')->whereHas('santri', fn ($s) => $s->where('status', 'aktif'))->count(),
                'ditangguhkan' => PenangguhanKartu::berlaku()->distinct('id_santri')->count('id_santri'),
            ],
            // Penangguhan kartu (9 Des 2026): yang sedang berlaku per santri di halaman ini, daftar tab, pengaturan.
            'tangguh' => PenangguhanKartu::berlaku()->whereIn('id_santri', $santri->pluck('id'))->get()->keyBy('id_santri'),
            'penangguhan' => $penangguhan,
            'hanyaBerlaku' => $hanyaBerlaku,
            'kaliTangguh' => $penangguhan
                ? PenangguhanKartu::whereIn('id_santri', $penangguhan->pluck('id_santri'))->groupBy('id_santri')
                    ->selectRaw('id_santri, COUNT(*) AS n')->pluck('n', 'id_santri')
                : collect(),
            'aturTangguh' => PenangguhanKartuService::pengaturan(),
            'iseMode' => KirimKartuIse::mode(),
            'iseCoba' => KirimKartuIse::coba(),
            'kiriman' => KirimanKartuIse::whereIn('id_santri', $santri->pluck('id'))->get()->keyBy('id_santri'),
            'iseHitung' => KirimanKartuIse::whereIn('status', ['gagal', 'menunggu'])->groupBy('status')->selectRaw('status, COUNT(*) AS n')->pluck('n', 'status'),
        ]);
    }

    public function pasang(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'id_santri' => ['required', 'integer', 'exists:santri,id'],
            'uid' => ['required', 'string', 'max:80'],
        ]);

        try {
            $k = $this->kartu->pasang((int) $data['id_santri'], $data['uid'], $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Kartu terpasang untuk '.$k->santri->nama.'.');
    }

    public function blokir(Request $request, KartuSantri $kartu): RedirectResponse
    {
        $data = $request->validate(['alasan' => ['nullable', 'string', 'max:255']]);
        $this->kartu->blokir($kartu, $data['alasan'] ?? 'Kartu hilang', $request->user()->id_pengguna);

        return back()->with('status', 'Kartu '.$kartu->santri->nama.' diblokir.');
    }

    /** Hapus pendaftaran: tanpa riwayat → dihapus; punya riwayat → dilepas. UID-nya bebas dipasang ke santri lain. */
    public function hapus(Request $request, KartuSantri $kartu): RedirectResponse
    {
        $nama = $kartu->santri?->nama;
        $hasil = $this->kartu->hapusPendaftaran($kartu, $request->user()->id_pengguna);

        return back()->with('status', $hasil === 'dihapus'
            ? "Pendaftaran kartu {$nama} dihapus. Kartunya bisa dipasang ke santri lain."
            : "Kartu {$nama} dilepas (riwayat transaksinya tetap tercatat atas nama {$nama}). Kartunya bisa dipasang ke santri lain.");
    }

    /** Kirim (ulang) nomor kartu santri ke ISE sekarang juga (10 Des 2026). */
    public function kirimIse(Request $request, Santri $santri, KirimKartuIse $ise): RedirectResponse
    {
        $k = $ise->kirimSekarang($santri->id, $request->user()->id_pengguna);
        if ($k === null) {
            return back()->with('error', 'Pengiriman kartu ke ISE sedang mati atau santri ini di luar cakupannya (saklar ISE_SINKRON: '.KirimKartuIse::mode().').');
        }
        $label = KirimanKartuIse::STATUS[$k->status] ?? $k->status;

        return back()->with($k->status === 'gagal' ? 'error' : 'status', "{$santri->nama}: {$label}.".($k->pesan ? ' '.$k->pesan : ''));
    }

    public function buka(KartuSantri $kartu): RedirectResponse
    {
        try {
            $this->kartu->bukaBlokir($kartu);
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Blokir kartu '.$kartu->santri->nama.' dibuka.');
    }
}
