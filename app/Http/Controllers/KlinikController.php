<?php

namespace App\Http\Controllers;

use App\Exceptions\AppException;
use App\Models\JenisBiaya;
use App\Models\KunjunganKlinik;
use App\Models\Santri;
use App\Services\Modules\KartuSantriService;
use App\Services\Modules\KlinikService;
use App\Services\Modules\PersediaanObatService;
use App\Support\BagianKlinik;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Layar petugas KLINIK (21 Okt 2026): hari ini, catat kunjungan, detail, riwayat santri, rekap, dashboard.
 * Dipecah IKHWAN / AKHWAT (17 Des 2026): setiap layar hanya memuat santri klinik yang menjadi hak petugas (BagianKlinik).
 */
class KlinikController extends Controller
{
    public function __construct(private readonly KlinikService $svc) {}

    public function index(Request $request): View
    {
        $tgl = $request->query('tanggal') ? Carbon::parse($request->query('tanggal')) : today();

        $klinik = BagianKlinik::boleh('lihat');

        return view('klinik.index', [
            'tanggal' => $tgl,
            'dirawat' => self::saring(KunjunganKlinik::with('santri:id,nama,nis,jenis_kelamin'))->where('status', 'dirawat')->orderBy('datang_pada')->get(),
            'obatMenipis' => PersediaanObatService::menipis($klinik),
            'obatKedaluwarsa' => PersediaanObatService::segeraKedaluwarsa($klinik)->count(),
            'kunjungan' => self::saring(KunjunganKlinik::with(['santri:id,nama,nis,kode_jenjang,id_kelas,jenis_kelamin', 'santri.kelas:id,nama']))
                ->whereDate('datang_pada', $tgl->toDateString())->orderByDesc('datang_pada')->get(),
        ]);
    }

    /**
     * Langkah 1: santri TAP KARTU RFID (keputusan user 21 Okt 2026). Santri yang TIDAK membawa kartu boleh dicari lewat
     * nama/NIS (keputusan user 15 Des 2026, "cara B") — kunjungannya ditandai "tanpa kartu" dan alasannya wajib diisi.
     * Langkah 2: formulir untuk santri itu.
     */
    public function create(Request $request): View
    {
        $uid = trim((string) $request->query('kartu', ''));
        $cari = trim((string) $request->query('cari', ''));
        $idManual = (int) $request->query('santri', 0);
        $santri = null;
        $galat = null;
        $hasilCari = null;
        if ($uid === '' && $idManual > 0) {
            $s = Santri::find($idManual);
            if (! $s || $s->status !== 'aktif') {
                $galat = 'Santri tidak ditemukan atau bukan santri aktif.';
            } else {
                try {
                    BagianKlinik::pastikan($s, 'buat');
                    \App\Services\Modules\PenangguhanKartuService::pastikanBoleh($s->id, 'klinik');
                    $santri = $s->load(['kelas:id,nama', 'jenjang:kode,nama']);
                } catch (AppException $e) {
                    $galat = $e->getMessage();
                }
            }
        } elseif ($uid === '' && $cari !== '') {
            if (mb_strlen($cari) < 3) {
                $galat = 'Ketik minimal 3 huruf nama atau angka NIS.';
            } else {
                $hasilCari = Santri::with(['kelas:id,nama', 'jenjang:kode,nama'])->where('status', 'aktif')->whereIn('jenis_kelamin', BagianKlinik::jkBoleh('buat'))
                    ->where(fn ($q) => $q->where('nama', 'ilike', '%'.addcslashes($cari, '%_\\').'%')->orWhere('nis', 'like', addcslashes($cari, '%_\\').'%'))
                    ->orderBy('nama')->limit(20)->get(['id', 'nama', 'nis', 'kode_jenjang', 'id_kelas']);
            }
        }
        if ($uid !== '') {
            $kartu = (new KartuSantriService)->cariAktif($uid);
            if (! $kartu) {
                $galat = 'Kartu tidak dikenal atau diblokir. Santri yang belum punya kartu aktif dipasangkan kartu dulu di menu Kartu Santri (RFID).';
            } elseif ($kartu->santri?->status !== 'aktif') {
                $galat = "{$kartu->santri?->nama} bukan santri aktif.";
            } else {
                try {
                    BagianKlinik::pastikan($kartu->santri, 'buat');
                    \App\Services\Modules\PenangguhanKartuService::pastikanBoleh($kartu->id_santri, 'klinik');
                    $santri = $kartu->santri->load(['kelas:id,nama', 'jenjang:kode,nama']);
                } catch (AppException $e) {
                    $galat = $e->getMessage();
                }
            }
        }

        return view('klinik.create', ['santri' => $santri, 'galat' => $galat, 'cari' => $cari, 'hasilCari' => $hasilCari,
            'manual' => $santri !== null && $uid === '',
            // Stok klinik santri ini (putra → Klinik Ikhwan, putri → Klinik Akhwat).
            'klinik' => $santri ? BagianKlinik::dariJk($santri->jenis_kelamin) : null,
            'daftarObat' => $santri ? PersediaanObatService::stokKlinik((string) BagianKlinik::dariJk($santri->jenis_kelamin)) : collect(),
            'uid' => $santri && $uid !== '' ? KartuSantriService::bersihkanUid($uid) : null,
            'riwayat' => $santri ? KunjunganKlinik::where('id_santri', $santri->id)->orderByDesc('datang_pada')->limit(5)->get() : collect()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'kartu' => ['required_without:id_santri', 'nullable', 'string', 'max:80'],
            'id_santri' => ['required_without:kartu', 'nullable', 'integer'],
            'alasan_tanpa_kartu' => ['required_without:kartu', 'nullable', 'string', 'max:255'],
            'keluhan' => ['required', 'string', 'max:2000'],
            'suhu' => ['nullable', 'numeric', 'between:30,45'], 'tensi' => ['nullable', 'string', 'max:15'],
            'nadi' => ['nullable', 'integer', 'between:20,250'], 'berat' => ['nullable', 'numeric', 'between:5,250'],
            'pemeriksaan' => ['nullable', 'string', 'max:3000'], 'tindakan' => ['nullable', 'string', 'max:3000'],
            'tindak_lanjut' => ['required', Rule::in(array_keys(KunjunganKlinik::TINDAK_LANJUT))], 'rujukan_ke' => ['nullable', 'string', 'max:255'],
            'obat' => ['nullable', 'array', 'max:20'], 'obat.*.nama' => ['nullable', 'string', 'max:255'],
            'obat.*.id_obat' => ['nullable', 'integer', Rule::exists('obat_klinik', 'id')->where('aktif', true)],
            'obat.*.dosis' => ['nullable', 'string', 'max:255'], 'obat.*.jumlah' => ['nullable', 'string', 'max:50'],
        ]);
        // Santri ditentukan dari KARTU yang ditap bila ada (kartu menang atas id kiriman formulir). Tanpa kartu = pilihan
        // petugas dari pencarian nama, ditandai 'manual' + alasan (cara B, 15 Des 2026).
        if (filled($d['kartu'] ?? null)) {
            $kartu = (new KartuSantriService)->cariAktif($d['kartu']);
            if (! $kartu) {
                return redirect()->route('klinik.create')->with('error', 'Kartu tidak dikenal atau diblokir — tap ulang kartu santri.');
            }
            $d['id_santri'] = $kartu->id_santri;
            $d['cara_identifikasi'] = 'kartu';
            $d['alasan_tanpa_kartu'] = null;
        } else {
            if (trim((string) ($d['alasan_tanpa_kartu'] ?? '')) === '') {
                return back()->withInput()->with('error', 'Alasan tanpa kartu wajib diisi.');
            }
            $d['id_santri'] = (int) $d['id_santri'];
            $d['cara_identifikasi'] = 'manual';
        }
        try {
            BagianKlinik::pastikan(Santri::find($d['id_santri']), 'buat');
            \App\Services\Modules\PenangguhanKartuService::pastikanBoleh($d['id_santri'], 'klinik');
            $k = $this->svc->catat($d, $d['obat'] ?? [], $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('klinik.show', $k->id)->with('status', "Kunjungan {$k->nomor} dicatat. Wali sudah dikabari.");
    }

    public function show(KunjunganKlinik $kunjungan): View
    {
        $this->pastikan($kunjungan, 'lihat');

        return view('klinik.show', [
            'k' => $kunjungan->load(['santri.kelas', 'santri.jenjang', 'obat', 'tagihan', 'pencatat']),
            'jenisBiaya' => JenisBiaya::where('status', 'aktif')->orderBy('nama')->get()
                ->filter(fn ($j) => \App\Models\TipeBiaya::perilakuDari($j->tipe) === 'lain' && ! $j->berulang)->pluck('nama', 'kode'),
        ]);
    }

    public function selesai(Request $request, KunjunganKlinik $kunjungan): RedirectResponse
    {
        $d = $request->validate(['catatan' => ['nullable', 'string', 'max:2000']]);
        $this->pastikan($kunjungan, 'ubah');
        try {
            $this->svc->selesaikan($kunjungan, $d['catatan'] ?? null, $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Observasi di UKS selesai. Wali sudah dikabari.');
    }

    public function tagihan(Request $request, KunjunganKlinik $kunjungan): RedirectResponse
    {
        abort_unless(\App\Support\Akses::boleh('tagihan-lain', 'buat'), 403, 'Menerbitkan tagihan butuh hak buat di Tagihan Lain-lain.');
        $this->pastikan($kunjungan, 'buat');
        $d = $request->validate(['kode_jenis' => ['required', 'string'], 'nominal' => ['required', 'numeric', 'min:1'], 'keterangan' => ['nullable', 'string', 'max:255']]);
        try {
            $t = $this->svc->terbitkanTagihan($kunjungan, $d['kode_jenis'], $d['nominal'], $d['keterangan'] ?? null, $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Tagihan Rp '.number_format((float) $t->nominal, 0, ',', '.').' terbit ke wali.');
    }

    public function riwayat(int $id): View
    {
        $s = Santri::with(['kelas:id,nama', 'jenjang:kode,nama'])->findOrFail($id);
        try {
            BagianKlinik::pastikan($s, 'lihat');
        } catch (AppException $e) {
            abort($e->status === 403 ? 403 : 422, $e->getMessage());
        }

        return view('klinik.riwayat', ['santri' => $s,
            'kunjungan' => KunjunganKlinik::with('obat')->where('id_santri', $s->id)->orderByDesc('datang_pada')->paginate(30)]);
    }

    public function rekap(Request $request): View
    {
        $dari = Carbon::parse($request->query('dari', now()->startOfMonth()->toDateString()))->startOfDay();
        $sampai = Carbon::parse($request->query('sampai', now()->toDateString()))->endOfDay();
        // Saringan (22 Des 2026, permintaan user): petugas (= yang mencatat/menangani kunjungan), santri, tindak lanjut.
        $petugas = $request->integer('petugas') ?: null;
        $idSantri = $request->integer('santri') ?: null;
        $tl = array_key_exists((string) $request->query('tindak_lanjut'), KunjunganKlinik::TINDAK_LANJUT) ? (string) $request->query('tindak_lanjut') : null;

        $periode = fn () => self::saring(KunjunganKlinik::query())->whereBetween('datang_pada', [$dari, $sampai]);
        // Tanpa saringan petugas: dasar kartu "Penanganan per petugas", supaya petugas bisa dibandingkan.
        $tanpaPetugas = fn () => $periode()->when($idSantri, fn ($q) => $q->where('id_santri', $idSantri))->when($tl, fn ($q) => $q->where('tindak_lanjut', $tl));
        $dasar = fn () => $tanpaPetugas()->when($petugas, fn ($q) => $q->where('dicatat_oleh', $petugas));

        $rows = $dasar()->get(['keluhan', 'tindak_lanjut', 'id_santri']);
        $namaPengguna = \App\Models\User::whereIn('id_pengguna', $periode()->whereNotNull('dicatat_oleh')->distinct()->pluck('dicatat_oleh'))
            ->orderBy('nama')->pluck('nama', 'id_pengguna');

        return view('klinik.rekap', [
            'dari' => $dari, 'sampai' => $sampai, 'jumlah' => $rows->count(), 'santri' => $rows->pluck('id_santri')->unique()->count(),
            'tindakLanjut' => $rows->countBy('tindak_lanjut'),
            // Keluhan terbanyak: kata kunci pertama keluhan (huruf kecil) — cukup untuk melihat pola (demam, batuk, …).
            'keluhan' => $rows->map(fn ($r) => mb_strtolower(strtok(trim($r->keluhan), " ,.;")) ?: '-')->countBy()->sortDesc()->take(10),
            'perPetugas' => $tanpaPetugas()->selectRaw('dicatat_oleh, count(*) as n')->groupBy('dicatat_oleh')->orderByDesc('n')->get()
                ->map(fn ($r) => ['id' => $r->dicatat_oleh, 'nama' => $namaPengguna[$r->dicatat_oleh] ?? 'Tanpa nama petugas', 'n' => (int) $r->n]),
            'opsiPetugas' => $namaPengguna,
            'opsiSantri' => \App\Models\Santri::whereIn('id', $periode()->distinct()->pluck('id_santri'))->orderBy('nama')->get(['id', 'nama', 'nis']),
            'saring' => ['petugas' => $petugas, 'santri' => $idSantri, 'tindak_lanjut' => $tl],
            'daftar' => $dasar()->with(['santri:id,nama,nis,id_kelas', 'santri.kelas:id,nama', 'pencatat:id_pengguna,nama'])
                ->orderByDesc('datang_pada')->paginate(50)->withQueryString(),
        ]);
    }

    /**
     * Dashboard Klinik (17 Des 2026) — satu tab per klinik yang menjadi hak petugas: hari ini, tren 30 hari, keluhan &
     * tindak lanjut bulan ini, santri yang sering berkunjung, dan ringkasan stok obat.
     */
    public function dashboard(Request $request): View
    {
        $boleh = BagianKlinik::boleh('lihat');
        $bagian = in_array($request->query('klinik'), $boleh, true) ? $request->query('klinik') : ($boleh[0] ?? 'ikhwan');
        $jk = BagianKlinik::BAGIAN[$bagian]['jk'];
        $q = fn () => KunjunganKlinik::whereHas('santri', fn ($s) => $s->where('jenis_kelamin', $jk));
        $awalBulan = now()->startOfMonth();
        $hari = today();

        $hariIni = $q()->where('datang_pada', '>=', $hari)->get(['tindak_lanjut']);
        $tren = $q()->where('datang_pada', '>=', $hari->copy()->subDays(29))->get(['datang_pada'])
            ->countBy(fn ($k) => $k->datang_pada->timezone('Asia/Jakarta')->toDateString());
        $hari30 = collect(range(29, 0))->map(fn ($n) => $hari->copy()->subDays($n)->toDateString())
            ->mapWithKeys(fn ($t) => [$t => (int) ($tren[$t] ?? 0)]);
        $bulanIni = $q()->where('datang_pada', '>=', $awalBulan)->get(['keluhan', 'tindak_lanjut']);
        $sering = $q()->where('datang_pada', '>=', $hari->copy()->subDays(29))
            ->selectRaw('id_santri, count(*) as jumlah')->groupBy('id_santri')->havingRaw('count(*) >= 2')
            ->orderByDesc('jumlah')->limit(10)->get();
        $namaSantri = Santri::whereIn('id', $sering->pluck('id_santri'))->pluck('nama', 'id');
        $keluar = \App\Models\MutasiObatKlinik::with('obat:id,nama,satuan')->where('klinik', $bagian)
            ->whereIn('jenis', ['keluar_santri', 'keluar_karyawan'])->where('tanggal', '>=', $awalBulan->toDateString())->get();

        return view('klinik.dashboard', [
            'bagian' => $bagian, 'boleh' => $boleh,
            'ringkas' => ['kunjungan' => $hariIni->count(), 'observasi' => $q()->where('status', 'dirawat')->count(),
                'dirujuk' => $hariIni->where('tindak_lanjut', 'dirujuk')->count(), 'dijemput' => $hariIni->where('tindak_lanjut', 'dijemput')->count(),
                'bulan' => $bulanIni->count()],
            'tren' => $hari30,
            'keluhan' => $bulanIni->map(fn ($r) => mb_strtolower(strtok(trim($r->keluhan), ' ,.;')) ?: '-')->countBy()->sortDesc()->take(8),
            'tindakLanjut' => $bulanIni->countBy('tindak_lanjut')->sortDesc(),
            'sering' => $sering->map(fn ($r) => ['id' => $r->id_santri, 'nama' => $namaSantri[$r->id_santri] ?? '-', 'jumlah' => (int) $r->jumlah]),
            'menipis' => PersediaanObatService::menipis([$bagian]),
            'kedaluwarsa' => PersediaanObatService::segeraKedaluwarsa([$bagian]),
            'obatTerbanyak' => $keluar->groupBy('id_obat')->map(fn ($m) => ['nama' => $m->first()->obat?->nama, 'satuan' => $m->first()->obat?->satuan,
                'jumlah' => -$m->sum('jumlah')])->sortByDesc('jumlah')->take(8)->values(),
            'karyawan' => $keluar->where('jenis', 'keluar_karyawan')->groupBy('nama_karyawan')
                ->map(fn ($m, $nama) => ['nama' => $nama, 'kali' => $m->count(), 'jumlah' => -$m->sum('jumlah')])->sortByDesc('kali')->values(),
        ]);
    }

    /** Batasi kueri kunjungan ke santri klinik yang boleh dilihat petugas. */
    private static function saring(\Illuminate\Database\Eloquent\Builder $q): \Illuminate\Database\Eloquent\Builder
    {
        $jk = BagianKlinik::jkBoleh('lihat');

        return $q->whereHas('santri', fn ($s) => $s->whereIn('jenis_kelamin', $jk));
    }

    private function pastikan(KunjunganKlinik $k, string $aksi): void
    {
        try {
            BagianKlinik::pastikan($k->santri, $aksi);
        } catch (AppException $e) {
            abort($e->status === 403 ? 403 : 422, $e->getMessage());
        }
    }
}
