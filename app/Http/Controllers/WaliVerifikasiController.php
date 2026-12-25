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

        // Saringan TANGGAL (25 Des 2026): satu jenis tanggal + rentang, inklusif di kedua ujung. Hanya mempersempit
        // daftar & angka di tombol status; persen selesai & tombol Akhiri tetap memakai $hitung yang utuh.
        $jenisTanggal = (string) $request->query('tanggal', '');
        $jenisTanggal = isset(self::JENIS_TANGGAL[$jenisTanggal]) ? $jenisTanggal : 'selesai';
        $dari = self::tanggal($request->query('dari'));
        $sampai = self::tanggal($request->query('sampai'));
        if ($dari !== null && $sampai !== null && $dari > $sampai) {
            [$dari, $sampai] = [$sampai, $dari];
        }
        $barisTanggal = ($dari === null && $sampai === null) ? $barisKelas
            : $barisKelas->filter(function ($b) use ($jenisTanggal, $dari, $sampai) {
                $t = self::tanggalBaris($b, $jenisTanggal)?->format('Y-m-d');

                return $t !== null && ($dari === null || $t >= $dari) && ($sampai === null || $t <= $sampai);
            })->values();

        $status = (string) $request->query('status', '');
        $q = mb_strtolower(trim((string) $request->query('q', '')));
        $tersaring = $barisTanggal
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
            'jenisTanggal' => $jenisTanggal, 'dari' => $dari, 'sampai' => $sampai,
            'hitungTanggal' => $barisTanggal->countBy('status'), 'totalTanggal' => $barisTanggal->count(),
        ]);
    }

    /** Pilihan saringan tanggal di layar. */
    public const JENIS_TANGGAL = [
        'selesai' => 'Tanggal selesai', 'dibuka_pertama' => 'Tanggal pertama dibuka', 'dibuka_terakhir' => 'Tanggal terakhir dibuka',
        'dikirim' => 'Tanggal dikirim', 'dibuat' => 'Tanggal link dibuat', 'mulai' => 'Tanggal mulai berlaku', 'berakhir' => 'Tanggal terakhir berlaku',
    ];

    /**
     * Tanggal satu baris menurut jenisnya; null = peristiwanya belum terjadi (atau belum ada link).
     * "Selesai" memakai riwayat bila keluarga sedang verifikasi ulang — sama dengan "pernah selesai" di layar.
     *
     * @param  array{link:?VerifikasiWali, pernah_selesai:?Carbon}  $b
     */
    public static function tanggalBaris(array $b, string $jenis): ?\Carbon\CarbonInterface
    {
        $v = $b['link'];

        return match ($jenis) {
            'selesai' => $v?->selesai_pada ?? $b['pernah_selesai'],
            'dibuka_pertama' => $v?->dibuka_pertama,
            'dibuka_terakhir' => $v?->dibuka_terakhir,
            'dikirim' => $v?->dikirim_pada,
            'dibuat' => $v?->created_at,
            'mulai' => $v?->berlaku_mulai,
            // berlaku_sampai = batas eksklusif; hari terakhir link bisa dibuka adalah sehari sebelumnya.
            'berakhir' => $v?->berlaku_sampai->copy()->subDay(),
        };
    }

    /** Isian tanggal dari alamat; yang tak sah diabaikan, bukan galat. */
    private static function tanggal(mixed $nilai): ?string
    {
        return is_string($nilai) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $nilai, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])
            ? $nilai : null;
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

    /**
     * Kartu QR link verifikasi (21 Des 2026, permintaan user): satu keluarga (`id`) atau massal mengikuti saringan
     * jenjang/kelas layar ini. Hanya link yang masih bisa dipakai (belum selesai, belum kedaluwarsa, tak dicabut).
     * QR = kunci mode verifikasi keluarga itu, jadi tiap cetak tercatat di Log Aktivitas.
     */
    public function qr(Request $request, ?int $id = null): View|RedirectResponse
    {
        if (! LinkVerifikasi::aktif()) {
            return back()->with('error', self::MATI);
        }
        $q = VerifikasiWali::whereNull('dicabut_pada')->whereNull('selesai_pada')->where('berlaku_sampai', '>', now())
            ->with(['wali' => fn ($w) => $w->where('status', 'aktif')->with(['santri' => fn ($s) => $s->whereNotIn('status', Tahap::STATUS_FINAL)
                ->orderBy('nama')->select('id', 'id_wali', 'nama', 'kode_jenjang', 'id_kelas'), 'santri.kelas:id,nama'])]);
        if ($id !== null) {
            $q->whereKey($id);
        }
        $jenjang = (string) $request->query('jenjang', '');
        $kelas = (string) $request->query('kelas', '');
        $link = $q->get()->filter(fn (VerifikasiWali $v) => $v->wali !== null)
            ->filter(fn (VerifikasiWali $v) => $jenjang === '' || $v->wali->santri->contains('kode_jenjang', $jenjang))
            ->filter(fn (VerifikasiWali $v) => $kelas === '' || $v->wali->santri->contains(fn ($s) => $kelas === self::TANPA_KELAS
                ? $s->id_kelas === null : (string) $s->id_kelas === $kelas))
            ->sortBy(fn (VerifikasiWali $v) => [$v->wali->santri->first()?->kelas?->nama ?? 'zzz', $v->wali->nama])->values();
        if ($link->isEmpty()) {
            return back()->with('error', $id !== null ? 'Link ini sudah selesai, kedaluwarsa, atau dicabut — QR tidak dibuat.'
                : 'Tidak ada link verifikasi yang masih berlaku untuk saringan ini. Buat link-nya dulu.');
        }

        // Satu keluarga: bawaannya QR besar di layar (22 Des 2026, permintaan user); kartu cetak lewat ?cetak=1.
        $layar = $id !== null && ! $request->boolean('cetak');

        \App\Support\Audit\Jejak::catat('cetak_qr_verifikasi_wali', [
            'modul' => 'wali', 'id_pengguna' => Auth::id(),
            'ref_jenis' => $id !== null ? 'VerifikasiWali' : null, 'ref_id' => $id,
            'detail' => $id !== null ? ($layar ? 'Tampilkan' : 'Cetak').' QR verifikasi keluarga '.$link->first()->wali->nama.'.'
                : 'Cetak '.$link->count().' kartu QR verifikasi'.($jenjang !== '' ? " (jenjang {$jenjang})" : '').($kelas !== '' ? " (kelas {$kelas})" : '').'.',
        ]);

        return view($layar ? 'wali.verifikasi-qr-layar' : 'wali.verifikasi-qr', [
            'id' => $id,
            'kartu' => $link->map(fn (VerifikasiWali $v) => [
                'wali' => $v->wali, 'url' => $url = LinkVerifikasi::url($v), 'qr' => \App\Services\Modules\BeritaAcaraClearance::qrPng($url, $layar ? 12 : 6),
                'sampai' => $v->berlaku_sampai->copy()->subDay(),
            ]),
            'lembaga' => \Illuminate\Support\Facades\DB::table('company_settings')->value('nama_perusahaan') ?: 'Al Wafi International Islamic Boarding School',
        ]);
    }

    public function cabut(int $id): RedirectResponse
    {
        $v = VerifikasiWali::with('wali')->whereNull('dicabut_pada')->findOrFail($id);
        $this->link->cabut($v);

        return back()->with('status', "Link verifikasi keluarga {$v->wali->nama} dicabut — link lama tak bisa dibuka lagi.");
    }
}
