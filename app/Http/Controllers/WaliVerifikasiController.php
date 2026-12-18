<?php

namespace App\Http\Controllers;

use App\Models\Jenjang;
use App\Models\VerifikasiWali;
use App\Models\Wali;
use App\Services\PortalWali\LinkVerifikasi;
use App\Services\Ppsb\Tahap;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * STAF — Verifikasi Data Wali: membuat link verifikasi per keluarga, mengirimnya
 * lewat WhatsApp (wa.me, tanpa layanan berbayar), dan memantau progresnya.
 * Aturan link di LinkVerifikasi. Hak akses mengikuti modul Wali / Keluarga.
 */
class WaliVerifikasiController extends Controller
{
    public function __construct(private readonly LinkVerifikasi $link) {}

    public function index(Request $request): View
    {
        $perlu = LinkVerifikasi::keluargaPerlu();
        $wali = Wali::whereIn('id', $perlu)->where('status', 'aktif')
            ->with(['santri' => fn ($q) => $q->whereNotIn('status', Tahap::STATUS_FINAL)->orderBy('nama')->select('id', 'id_wali', 'nama', 'nis', 'kode_jenjang', 'id_kelas'),
                'santri.kelas:id,nama,kode_jenjang,tingkat', 'santri.kelas.jenjang:kode,nama,urutan'])
            ->orderBy('nama')->get();
        $link = VerifikasiWali::whereNull('dicabut_pada')->whereIn('id_wali', $wali->pluck('id'))->get()->keyBy('id_wali');
        // Riwayat: verifikasi ulang mencabut link yang SELESAI — tanggal terakhir selesainya tetap ditampilkan.
        $pernahSelesai = VerifikasiWali::whereNotNull('selesai_pada')->whereIn('id_wali', $wali->pluck('id'))
            ->groupBy('id_wali')->selectRaw('id_wali, max(selesai_pada) AS terakhir')->pluck('terakhir', 'id_wali');

        $baris = $wali->map(fn (Wali $w) => [
            'wali' => $w, 'link' => $link[$w->id] ?? null,
            'status' => isset($link[$w->id]) ? $link[$w->id]->status() : 'tanpa_link',
            'wa' => LinkVerifikasi::nomorWa($w) !== null,
            'pernah_selesai' => isset($pernahSelesai[$w->id]) ? Carbon::parse($pernahSelesai[$w->id]) : null,
        ]);
        // Saringan & rekap per KELAS (8 Des 2026). Keluarga dengan anak di beberapa kelas ikut muncul di tiap kelas
        // anaknya; rekap dihitung PER SANTRI supaya cocok dengan jumlah murid yang dipegang wali kelas.
        // Saringan JENJANG (18 Des 2026) — dari jenjang santri, jadi calon santri tanpa kelas ikut tersaring.
        $daftarJenjang = Jenjang::whereIn('kode', $baris->flatMap(fn ($b) => $b['wali']->santri->pluck('kode_jenjang'))->filter()->unique())
            ->orderBy('urutan')->orderBy('kode')->pluck('nama', 'kode');
        $jenjang = (string) $request->query('jenjang', '');
        $jenjang = $daftarJenjang->has($jenjang) ? $jenjang : '';
        if ($jenjang !== '') {
            $baris = $baris->filter(fn ($b) => $b['wali']->santri->contains('kode_jenjang', $jenjang))->values();
        }
        $rekapKelas = self::rekapKelas($baris, $jenjang);
        $kelas = (string) $request->query('kelas', '');
        $kelas = $kelas === self::TANPA_KELAS || ctype_digit($kelas) ? $kelas : '';
        $barisKelas = $kelas === '' ? $baris : $baris->filter(fn ($b) => $b['wali']->santri->contains(
            fn ($s) => $kelas === self::TANPA_KELAS ? $s->id_kelas === null : (int) $s->id_kelas === (int) $kelas))->values();
        $hitung = $barisKelas->countBy('status');

        $status = (string) $request->query('status', '');
        $q = mb_strtolower(trim((string) $request->query('q', '')));
        $tersaring = $barisKelas
            ->when($status !== '', fn ($c) => $c->where('status', $status))
            // Dicari di nama keluarga, nama ayah, ibu, wali, nama santri, dan NIS (4 Nov 2026).
            ->when($q !== '', fn ($c) => $c->filter(fn ($b) => str_contains(mb_strtolower(implode(' ', [
                $b['wali']->nama, $b['wali']->nama_ayah, $b['wali']->nama_ibu, $b['wali']->nama_wali,
                $b['wali']->santri->pluck('nama')->implode(' '), $b['wali']->santri->pluck('nis')->implode(' '),
            ])), $q)))
            ->values();

        $halaman = LengthAwarePaginator::resolveCurrentPage();
        $per = 50;

        return view('wali.verifikasi', [
            'rows' => new LengthAwarePaginator($tersaring->forPage($halaman, $per)->values(), $tersaring->count(), $per, $halaman,
                ['path' => $request->url(), 'query' => $request->query()]),
            'total' => $barisKelas->count(), 'hitung' => $hitung, 'status' => $status, 'q' => $q,
            'kelas' => $kelas, 'rekapKelas' => $rekapKelas, 'jenjang' => $jenjang, 'daftarJenjang' => $daftarJenjang,
            'aktif' => LinkVerifikasi::aktif(),
            'saklar' => LinkVerifikasi::pengaturan(),
        ]);
    }

    /** Nilai saringan untuk santri yang belum ditempatkan di kelas (calon santri, atau belum diatur). */
    public const TANPA_KELAS = 'tanpa';

    /**
     * Rekap per kelas, per SANTRI: selesai / dibuka (belum selesai) / belum dibuka (sisanya — belum ada link,
     * dibuat, terkirim, belum mulai, kedaluwarsa). Urut dari persen selesai terendah.
     *
     * @return \Illuminate\Support\Collection<int, array{kunci:string, nama:string, jenjang:string, urut:array, santri:int, selesai:int, dibuka:int, belum:int, persen:int}>
     */
    private static function rekapKelas(\Illuminate\Support\Collection $baris, string $jenjang = ''): \Illuminate\Support\Collection
    {
        $rekap = [];
        foreach ($baris as $b) {
            foreach ($b['wali']->santri as $s) {
                // Saringan jenjang: kakak/adik di jenjang lain tak ikut direkap.
                if ($jenjang !== '' && $s->kode_jenjang !== $jenjang) {
                    continue;
                }
                $kunci = $s->id_kelas !== null ? (string) $s->id_kelas : self::TANPA_KELAS;
                $rekap[$kunci] ??= [
                    'kunci' => $kunci,
                    'nama' => $s->kelas?->nama ?? 'Belum ada kelas',
                    'jenjang' => $s->kelas?->jenjang?->nama ?? '',
                    'urut' => [$s->kelas ? 0 : 1, $s->kelas?->jenjang?->urutan ?? 0, $s->kelas?->kode_jenjang ?? '', $s->kelas?->tingkat ?? 0, $s->kelas?->nama ?? ''],
                    'santri' => 0, 'selesai' => 0, 'dibuka' => 0, 'belum' => 0,
                ];
                $rekap[$kunci]['santri']++;
                $rekap[$kunci][match ($b['status']) { 'selesai' => 'selesai', 'dibuka' => 'dibuka', default => 'belum' }]++;
            }
        }

        return collect($rekap)
            ->map(fn ($r) => $r + ['persen' => (int) round($r['selesai'] / max(1, $r['santri']) * 100)])
            ->sortBy([['persen', 'asc'], ['urut', 'asc']])->values();
    }

    private const MATI ='Verifikasi data sedang nonaktif. Aktifkan dulu lewat saklar di atas.';

    /** Saklar kampanye — pemegang hak ubah Wali (keputusan user 14 Okt 2026). */
    public function saklar(Request $request): RedirectResponse
    {
        $aktif = $request->boolean('aktif');
        $this->link->aturAktif($aktif, Auth::id());

        return back()->with('status', $aktif
            ? 'Verifikasi data diaktifkan. Link yang masih dalam masa berlaku bisa dibuka wali.'
            : 'Verifikasi data dinonaktifkan. Link tak bisa dibuka sampai diaktifkan lagi (link tidak dicabut).');
    }

    /**
     * Akhiri kampanye: cabut semua link yang belum selesai. Sengaja tetap bisa saat
     * saklar mati — justru saat itulah link yang tersebar perlu dipastikan mati.
     */
    public function akhiri(): RedirectResponse
    {
        $jumlah = $this->link->akhiriSemua();

        return back()->with('status', "{$jumlah} link yang belum selesai dicabut. Riwayat keluarga yang sudah selesai tetap tersimpan.");
    }

    public function buatMassal(Request $request): RedirectResponse
    {
        if (! LinkVerifikasi::aktif()) {
            return back()->with('error', self::MATI);
        }
        $data = $request->validate(['mulai' => ['required', 'date'], 'ulang' => ['nullable', 'boolean']], ['mulai.required' => 'Tanggal mulai wajib diisi.']);
        $jumlah = $this->link->buatMassal(Carbon::parse($data['mulai']), Auth::id(), $request->boolean('ulang'));

        return back()->with('status', $jumlah > 0
            ? "{$jumlah} link verifikasi dibuat, berlaku mulai ".Carbon::parse($data['mulai'])->locale('id')->translatedFormat('j F Y').' selama '.LinkVerifikasi::HARI.' hari.'
            : 'Semua keluarga sudah punya link yang berlaku.');
    }

    /** Buat (atau buat ulang) link satu keluarga — link lama dicabut. */
    public function buat(Request $request, int $idWali): RedirectResponse
    {
        if (! LinkVerifikasi::aktif()) {
            return back()->with('error', self::MATI);
        }
        $data = $request->validate(['mulai' => ['required', 'date']]);
        $wali = Wali::where('status', 'aktif')->findOrFail($idWali);
        $this->link->buat($wali->id, Carbon::parse($data['mulai']), Auth::id());

        return back()->with('status', "Link verifikasi untuk keluarga {$wali->nama} dibuat.");
    }

    /** Buka WhatsApp dengan pesan + link yang sudah terisi, sekaligus menandai "terkirim". */
    public function kirimWa(int $id): RedirectResponse
    {
        if (! LinkVerifikasi::aktif()) {
            return back()->with('error', self::MATI);
        }
        $v = VerifikasiWali::with('wali')->whereNull('dicabut_pada')->findOrFail($id);
        $nomor = LinkVerifikasi::nomorWa($v->wali);
        if ($nomor === null) {
            return back()->with('error', "Nomor HP kontak utama keluarga {$v->wali->nama} kosong atau tak sah. Betulkan dulu di data Wali.");
        }
        $this->link->tandaiDikirim($v);

        return redirect()->away('https://wa.me/'.$nomor.'?text='.rawurlencode(LinkVerifikasi::pesanWa($v)));
    }

    public function cabut(int $id): RedirectResponse
    {
        $v = VerifikasiWali::with('wali')->whereNull('dicabut_pada')->findOrFail($id);
        $this->link->cabut($v);

        return back()->with('status', "Link verifikasi keluarga {$v->wali->nama} dicabut — link lama tak bisa dibuka lagi.");
    }
}
