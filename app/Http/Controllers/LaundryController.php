<?php

namespace App\Http\Controllers;

use App\Exceptions\AppException;
use App\Models\JenisPakaianLaundry;
use App\Models\Karyawan;
use App\Models\Laundry;
use App\Models\Santri;
use App\Services\Modules\KartuSantriService;
use App\Services\Modules\LaundryService;
use App\Support\BagianLaundry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Layar petugas LAUNDRY (tahap 1, 26 Okt 2026) — lihat App\Services\Modules\LaundryService. */
class LaundryController extends Controller
{
    public function __construct(private readonly LaundryService $svc) {}

    /** /laundry → papan bagian pertama yang berhak dilihat petugas ini. */
    public function index(): RedirectResponse
    {
        return redirect()->route('laundry.papan', BagianLaundry::boleh('lihat')[0] ?? 'ikhwan');
    }

    /** Papan proses satu bagian (ikhwan / akhwat): Diterima · Diproses · Selesai, plus yang diserahkan hari ini. */
    public function papan(Request $request, string $bagian): View
    {
        abort_unless(in_array($bagian, BagianLaundry::boleh('lihat'), true), 403, 'Anda tidak punya hak atas papan laundry '.$bagian.'.');
        $jk = BagianLaundry::BAGIAN[$bagian]['jk'];
        $cari = trim((string) $request->query('cari', ''));
        $q = Laundry::with(['santri:id,nama,nis,kode_jenjang,id_kelas', 'santri.kelas:id,nama', 'karyawan:kode,nama,jenis_kelamin', 'item'])
            ->whereIn('status', Laundry::BERJALAN)
            ->bagianJk($jk)
            ->when($cari !== '', fn ($w) => $w->cariKantong($cari))
            ->orderBy('diterima_pada')->get();

        return view('laundry.index', [
            'cari' => $cari, 'bagian' => $bagian, 'labelBagian' => BagianLaundry::BAGIAN[$bagian]['label'],
            'kolom' => collect(Laundry::BERJALAN)->mapWithKeys(fn ($s) => [$s => $q->where('status', $s)->values()]),
            'diserahkanHariIni' => Laundry::where('status', 'diserahkan')->whereDate('diserahkan_pada', today())
                ->bagianJk($jk)->count(),
        ]);
    }

    /** Penerimaan — langkah 1: tap kartu (atau cari nama/NIS bila kartu tertinggal); langkah 2: formulir. */
    public function terima(Request $request): View
    {
        [$santri, $cara, $galat, $hasilCari] = $this->kenali($request, 'buat');

        return view('laundry.terima', [
            'santri' => $santri, 'cara' => $cara, 'galat' => $galat, 'hasilCari' => $hasilCari, 'uid' => $request->query('kartu'),
            'berjalan' => $santri ? Laundry::milik($santri)->whereIn('status', Laundry::BERJALAN)->orderBy('diterima_pada')->get() : collect(),
            // Kuota bulan ini (tahap 2) — perkiraan kelebihan dihitung ulang di layar saat berat diketik.
            'kuota' => $santri ? (new \App\Services\Modules\TagihanLaundryService)->ringkas($santri) : null,
            // Satu proses (1 Des 2026): terima + periksa + cetak label oleh petugas yang sama — hanya bagi pemegang
            // Tahap Pemeriksaan & hak Ubah bagian santri ini.
            'bolehLangsung' => $santri !== null && $this->bolehLangsungPeriksa($santri),
            'jenis' => $santri ? $this->jenisAktif() : collect(),
        ]);
    }

    private function bolehLangsungPeriksa(Santri|Karyawan $santri): bool
    {
        $bagian = BagianLaundry::dariJk($santri->jenis_kelamin);

        return $bagian !== null && \App\Support\TahapLaundry::boleh('pemeriksaan')
            && \App\Support\Akses::boleh(BagianLaundry::BAGIAN[$bagian]['modul'], 'ubah');
    }

    public function simpanTerima(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'berat' => ['required', 'numeric', 'gt:0', 'max:'.LaundryService::BERAT_MAKS],
            'catatan' => ['nullable', 'string', 'max:1000'],
            'item' => ['nullable', 'array', 'max:60'], 'item.*.id_jenis_pakaian' => ['nullable', 'integer'], 'item.*.jumlah' => ['nullable', 'integer', 'min:0', 'max:200'],
            'item.*.warna' => ['nullable', 'string', 'max:50'],
            'langsung' => ['nullable', 'boolean'],
        ]);
        [$santri, $cara, $galat] = $this->kenali($request, 'buat');
        if (! $santri) {
            return redirect()->route('laundry.terima')->with('error', $galat ?? 'Santri tidak dikenali — tap ulang kartunya.');
        }
        $langsung = $request->boolean('langsung');
        if ($langsung && ! $this->bolehLangsungPeriksa($santri)) {
            return back()->withInput()->with('error', \App\Support\TahapLaundry::pesanTolak('pemeriksaan'));
        }
        $id = $request->user()->id_pengguna;
        try {
            // Satu proses: terima lalu periksa dalam SATU transaksi — daftar pakaian kosong/salah membatalkan keduanya.
            // Berat penerimaan = berat final (seperti "Timbangan sesuai"); catatan ditandai tahap Penerimaan.
            $l = DB::transaction(function () use ($santri, $d, $cara, $id, $langsung) {
                $l = $this->svc->terima($santri, (string) $d['berat'], $langsung ? [] : ($d['item'] ?? []), $d['catatan'] ?? null, $cara, $id);

                return $langsung ? $this->svc->periksa($l, (string) $l->berat, $d['item'] ?? [], null, $id) : $l;
            });
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        if ($langsung) {
            // Langsung ke label (dialog cetak terbuka sendiri); tombol "Terima cucian berikutnya" di sana.
            return redirect()->to(route('laundry.label', $l->id).'?cetak=1&lanjut=1');
        }

        // Label kantong dicetak lewat tombol "Cetak label" (`cetak_label`) — tidak otomatis sejak 10 Nov 2026.
        return redirect()->route('laundry.terima')->with('status', "{$l->nomor} — cucian {$santri->nama} ({$l->berat} kg) diterima. Tulis nomor kantong atau cetak labelnya.")
            ->with('cetak_label', $l->id);
    }

    /** Papan, tim PROSES: Diperiksa → Diproses → Selesai. */
    public function majukan(Request $request): RedirectResponse
    {
        return $this->maju($request, ['diperiksa', 'diproses']);
    }

    /** Papan, tim PENYERAHAN (9 Des 2026): Selesai → Siap Diambil — pakaian bersih sudah di meja penyerahan (satu-satunya jalan ke Siap Diambil). */
    public function siapkan(Request $request): RedirectResponse
    {
        return $this->maju($request, ['selesai']);
    }

    /** @param  list<string>  $dariBoleh */
    private function maju(Request $request, array $dariBoleh): RedirectResponse
    {
        $d = $request->validate(['dari' => ['required', Rule::in($dariBoleh)], 'id' => ['required', 'array', 'min:1'], 'id.*' => ['integer']],
            ['id.required' => 'Pilih minimal satu kantong.']);
        // Kantong santri di luar bagian petugas ditolak seluruhnya — bukan dilewati diam-diam.
        $jk = BagianLaundry::jkBoleh('ubah');
        $asing = Laundry::whereIn('id', $d['id'])->count() - Laundry::whereIn('id', $d['id'])->bagianJk($jk)->count();
        if ($asing > 0) {
            return back()->with('error', "{$asing} kantong yang dipilih di luar bagian laundry Anda.");
        }
        try {
            $h = $this->svc->majukan($d['id'], $d['dari'], $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }
        $ke = Laundry::LABEL[Laundry::MAJU[$d['dari']]];

        return back()->with('status', "{$h['dimajukan']} kantong → {$ke}.".($h['dilewati'] ? " {$h['dilewati']} dilewati (statusnya sudah berubah)." : ''));
    }

    /** Penyerahan: tap kartu → kantong yang Selesai ditampilkan beserta daftar pakaiannya untuk dicocokkan. */
    public function serahkan(Request $request): View
    {
        [$santri, $cara, $galat, $hasilCari] = $this->kenali($request, 'ubah');

        return view('laundry.serahkan', ['santri' => $santri, 'cara' => $cara, 'galat' => $galat, 'hasilCari' => $hasilCari,
            'uid' => $request->query('kartu'), 'kantong' => $santri ? $this->svc->untukDiserahkan($santri) : collect(),
            // Paket 3: tertahan karena tunggakan kelebihan laundry; izin mendesak hanya bagi pemegang hak laundry-izin.
            'tertahan' => $santri instanceof Santri ? (new \App\Services\Modules\MonitorLaundryService)->tertahan($santri) : null,
            'bolehIzin' => \App\Support\Akses::boleh('laundry-izin', 'ubah')]);
    }

    public function simpanSerahkan(Request $request): RedirectResponse
    {
        $d = $request->validate(['id' => ['required', 'array', 'min:1'], 'id.*' => ['integer'], 'kembali' => ['nullable', 'array'],
            'kembali.*' => ['nullable', 'integer', 'min:0'], /* dikosongkan = 0 dikembalikan */ 'catatan_serah' => ['nullable', 'string', 'max:1000'], 'izin' => ['nullable', 'string', 'max:500']],
            ['id.required' => 'Pilih kantong yang diserahkan.']);
        abort_if(filled($d['izin'] ?? null) && ! \App\Support\Akses::boleh('laundry-izin', 'ubah'), 403, 'Izin mengambil cucian tertahan hanya untuk pemegang hak Laundry — Izin.');
        [$santri, $cara, $galat] = $this->kenali($request, 'ubah');
        if (! $santri) {
            return redirect()->route('laundry.serahkan')->with('error', $galat ?? 'Santri tidak dikenali — tap ulang kartunya.');
        }
        try {
            $n = $this->svc->serahkan($santri, array_map('intval', $d['id']), $d['kembali'] ?? [], $d['catatan_serah'] ?? null, $cara, $request->user()->id_pengguna, $d['izin'] ?? null);
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('laundry.serahkan')->with('status', "{$n} kantong diserahkan kepada {$santri->nama}.");
    }

    /** Kantong santri di luar bagian petugas: 403 (detail, koreksi, batal). */
    private function pastikanBagian(Laundry $laundry, string $aksi): void
    {
        try {
            BagianLaundry::pastikan($laundry->pemilik(), $aksi);
        } catch (AppException $e) {
            abort(403, $e->getMessage());
        }
    }

    public function show(Request $request, Laundry $laundry): View
    {
        $this->pastikanBagian($laundry, 'lihat');
        $laundry->load(['santri.kelas', 'santri.jenjang', 'item']);

        // Pindah ke santri lain (7 Des 2026): cari santri aktif SEBAGIAN dengan pemilik sekarang, jenjangnya memakai laundry.
        $cariPindah = trim((string) $request->query('cari_pindah', ''));
        $calonPindah = collect();
        if (mb_strlen($cariPindah) >= 3 && ! $laundry->milikKaryawan() && in_array($laundry->status, Laundry::BERJALAN, true)) {
            $tanpa = (new \App\Services\Modules\TagihanLaundryService)->jenjangTanpaLaundry();
            $calonPindah = Santri::with(['kelas:id,nama', 'jenjang:kode,nama'])->where('status', 'aktif')
                ->where('jenis_kelamin', $laundry->santri?->jenis_kelamin)->where('id', '!=', $laundry->id_santri)
                ->when($tanpa, fn ($q) => $q->where(fn ($w) => $w->whereNull('kode_jenjang')->orWhereNotIn('kode_jenjang', $tanpa)))
                ->where(fn ($w) => $w->where('nama', 'ilike', "%{$cariPindah}%")->orWhere('nis', 'ilike', "%{$cariPindah}%"))
                ->orderBy('nama')->limit(15)->get(['id', 'nama', 'nis', 'id_kelas', 'kode_jenjang']);
        }

        return view('laundry.show', ['l' => $laundry, 'jenis' => $this->jenisAktif($laundry),
            'cariPindah' => $cariPindah, 'calonPindah' => $calonPindah,
            'terkunci' => (new \App\Services\Modules\TagihanLaundryService)->terkunci($laundry->pemilik(), $laundry->diterima_pada->format('Y-m')),
            'petugas' => \App\Models\User::whereIn('id_pengguna', array_filter(array_map(fn ($s) => $laundry->{"{$s}_oleh"}, [...array_keys(Laundry::LANGKAH), 'dibatalkan'])))
                ->pluck('nama', 'id_pengguna'),
            // 1 Des 2026 (permintaan user): siapa menyerahkan/menerima antar-tim & siapa mengubah data, tampil di detail kantong.
            // Serah terima antar-tim dihapus 10 Des 2026 — dokumen lama tetap tampil sebagai catatan.
            'serahTerima' => \App\Models\SerahTerimaLaundryDetail::with(['serahTerima.pembuat', 'serahTerima.pemutus'])
                ->where('id_laundry', $laundry->id)->orderBy('id')->get()->filter(fn ($d) => $d->serahTerima),
            'riwayatUbah' => \App\Models\ActivityLog::with('user')->where('aksi', 'ubah_laundry')->where('ref_jenis', 'Laundry')
                ->where('ref_id', (string) $laundry->id)->orderBy('id')->get()]);
    }

    public function batal(Request $request, Laundry $laundry): RedirectResponse
    {
        $this->pastikanBagian($laundry, 'hapus');
        $d = $request->validate(['alasan' => ['required', 'string', 'max:500']]);
        try {
            $this->svc->batalkan($laundry, $d['alasan'], $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', "{$laundry->nomor} dibatalkan.");
    }

    /** Ubah data kantong (paket 1): berat, daftar pakaian, catatan — alasan wajib, tercatat di jejak audit. */
    public function ubah(Request $request, Laundry $laundry): RedirectResponse
    {
        $this->pastikanBagian($laundry, 'ubah');
        $d = $request->validate([
            'berat' => ['required', 'numeric', 'gt:0', 'max:'.LaundryService::BERAT_MAKS],
            'catatan' => ['nullable', 'string', 'max:1000'], 'alasan' => ['required', 'string', 'max:500'],
            'item' => ['nullable', 'array', 'max:60'], 'item.*.id_jenis_pakaian' => ['nullable', 'integer'], 'item.*.jumlah' => ['nullable', 'integer', 'min:0', 'max:200'],
            'item.*.warna' => ['nullable', 'string', 'max:50'],
        ], ['alasan.required' => 'Tulis alasan perubahan data.']);
        try {
            $this->svc->ubah($laundry, (string) $d['berat'], $d['item'] ?? [], $d['catatan'] ?? null, $d['alasan'], $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('status', "Data {$laundry->nomor} diubah.");
    }

    /** Salah pilih santri saat penerimaan (7 Des 2026): pindahkan kantong ke santri lain — alasan wajib, tercatat di jejak audit. */
    public function pindahSantri(Request $request, Laundry $laundry): RedirectResponse
    {
        $this->pastikanBagian($laundry, 'ubah');
        $d = $request->validate(['id_santri' => ['required', 'integer'], 'alasan' => ['required', 'string', 'max:500']],
            ['id_santri.required' => 'Pilih santri tujuan.', 'alasan.required' => 'Tulis alasan pemindahan.']);
        try {
            $this->svc->pindahSantri($laundry, (int) $d['id_santri'], $d['alasan'], $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('laundry.show', $laundry->id)
            ->with('status', "{$laundry->nomor} dipindahkan ke ".Santri::find((int) $d['id_santri'])?->nama.'.');
    }

    // ---- Meja pemeriksaan (paket 1, 3 Nov 2026) ----

    /**
     * Pindai label / ketik nomor kantong → formulir pemeriksaannya. Tanpa pemindai atau label tak tercetak (permintaan
     * user 3 Nov 2026): ketik nama / NIS santri — antrean disaring; satu kantong cocok langsung dibuka.
     */
    public function pemeriksaan(Request $request): View|RedirectResponse
    {
        $isian = trim((string) $request->query('nomor', ''));
        $jk = BagianLaundry::jkBoleh('ubah');
        if ($isian !== '' && ($l = Laundry::with(['santri', 'karyawan'])->where('nomor', strtoupper($isian))->first())) {
            if (! in_array($l->pemilik()?->jenis_kelamin, $jk, true)) {
                return redirect()->route('laundry.pemeriksaan')->with('error', "Kantong {$l->nomor} tidak ditemukan di bagian laundry Anda.");
            }

            return redirect()->route('laundry.periksa', $l->id);
        }
        $antrean = Laundry::with(['santri:id,nama,nis,id_kelas', 'santri.kelas:id,nama', 'karyawan:kode,nama,jenis_kelamin'])->where('status', 'diterima')
            ->bagianJk($jk)
            ->when($isian !== '', fn ($w) => $w->cariKantong($isian))
            ->orderBy('diterima_pada')->get();
        if ($isian !== '' && $antrean->isEmpty()) {
            return redirect()->route('laundry.pemeriksaan')->with('error', "Tidak ada kantong menunggu pemeriksaan yang cocok dengan \"{$isian}\".");
        }
        if ($isian !== '' && $antrean->count() === 1) {
            return redirect()->route('laundry.periksa', $antrean->first()->id);
        }

        return view('laundry.pemeriksaan', ['antrean' => $antrean, 'cari' => $isian]);
    }

    public function formPeriksa(Laundry $laundry): View|RedirectResponse
    {
        $this->pastikanBagian($laundry, 'ubah');
        if ($laundry->status !== 'diterima') {
            return redirect()->route('laundry.show', $laundry->id)->with('error', "{$laundry->nomor} sudah {$laundry->labelStatus()}.");
        }
        $laundry->load(['santri.kelas', 'santri.jenjang', 'item']);

        // Kuota bulan kantong DITERIMA, bukan bulan hari ini (audit 10 Nov 2026: kantong akhir bulan diperiksa awal bulan).
        return view('laundry.periksa', ['l' => $laundry, 'jenis' => $this->jenisAktif($laundry),
            'kuota' => (new \App\Services\Modules\TagihanLaundryService)->ringkas($laundry->pemilik(), $laundry->diterima_pada->format('Y-m'))]);
    }

    public function simpanPeriksa(Request $request, Laundry $laundry): RedirectResponse
    {
        $this->pastikanBagian($laundry, 'ubah');
        // Penimbangan kini di meja penerimaan (30 Nov 2026): centang "Timbangan sesuai" = berat penerimaan dipakai apa
        // adanya; tanpa centang, pemeriksa wajib mengisi berat timbang ulang seperti dulu.
        $d = $request->validate([
            'timbangan_sesuai' => ['nullable', 'boolean'],
            'berat' => ['exclude_if:timbangan_sesuai,1', 'required', 'numeric', 'gt:0', 'max:'.LaundryService::BERAT_MAKS], 'catatan' => ['nullable', 'string', 'max:1000'],
            'item' => ['required', 'array', 'max:60'], 'item.*.id_jenis_pakaian' => ['nullable', 'integer'], 'item.*.jumlah' => ['nullable', 'integer', 'min:0', 'max:200'],
            'item.*.warna' => ['nullable', 'string', 'max:50'],
        ], ['berat.required' => 'Isi berat timbang ulang, atau centang "Timbangan sesuai".']);
        $berat = $request->boolean('timbangan_sesuai') ? (string) $laundry->berat : (string) $d['berat'];
        try {
            $l = $this->svc->periksa($laundry, $berat, $d['item'], $d['catatan'] ?? null, $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('laundry.pemeriksaan')->with('status', "{$l->nomor} diperiksa — {$l->berat} kg, {$l->jumlahPotong()} potong. Lanjut ke kantong berikutnya.")
            // Tombol Cetak label (berisi daftar cucian untuk cek packing, 10 Nov 2026) — tidak dicetak otomatis.
            ->with('cetak_label', $l->id);
    }

    /** Label kantong (kertas termal 80 mm): nomor, nama, kelas, daftar cucian. `?cetak=1` langsung membuka dialog cetak. */
    public function label(Laundry $laundry): View
    {
        $this->pastikanBagian($laundry, 'lihat');

        return view('laundry.label', ['label' => $this->dataLabel(collect([$laundry])), 'massal' => false]);
    }

    /** Batas satu kali cetak massal — tablet menggambar tiap label & printer struk mengantre (2 Des 2026). */
    public const LABEL_MASSAL_MAKS = 50;

    /**
     * Cetak label MASSAL dari papan (2 Des 2026, permintaan user): kantong yang dicentang di mode "Pilih untuk cetak
     * label". Hanya mencetak — tak mengubah data. Urutan mengikuti pilihan; kantong di luar bagian petugas → 403.
     */
    public function labelMassal(Request $request): View
    {
        $ids = $request->validate(['id' => ['required', 'array', 'min:1', 'max:'.self::LABEL_MASSAL_MAKS], 'id.*' => ['integer']],
            ['id.max' => 'Paling banyak '.self::LABEL_MASSAL_MAKS.' label sekali cetak.', 'id.required' => 'Pilih kantong yang labelnya dicetak.'])['id'];
        $urut = array_flip(array_values(array_unique(array_map('intval', $ids))));
        $kantong = Laundry::whereIn('id', array_keys($urut))->get()->sortBy(fn ($l) => $urut[$l->id])->values();
        abort_if($kantong->isEmpty(), 404, 'Kantong tidak ditemukan.');
        foreach ($kantong as $l) {
            $this->pastikanBagian($l, 'lihat');
        }

        return view('laundry.label', ['label' => $this->dataLabel($kantong), 'massal' => true]);
    }

    /**
     * Catat label SUDAH DICETAK (2 Des 2026, keputusan user B): printer USB memanggilnya per label yang terkirim;
     * dialog cetak sesudah petugas menjawab "Ya, sudah tercetak". Cetak ulang = jumlah bertambah. JSON (dipanggil fetch).
     */
    public function tandaiLabelDicetak(Request $request): \Illuminate\Http\JsonResponse
    {
        // Galat validasi dijawab JSON 422 sendiri — aplikasi ini hanya otomatis menjawab JSON untuk api/* (bootstrap/app.php).
        try {
            $d = $request->validate(['id' => ['required', 'array', 'min:1', 'max:'.self::LABEL_MASSAL_MAKS], 'id.*' => ['integer']]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => $e->errors()], 422);
        }
        $kantong = Laundry::with(['santri:id,nama,jenis_kelamin', 'karyawan:kode,nama,jenis_kelamin'])->whereIn('id', array_unique(array_map('intval', $d['id'])))->get();
        foreach ($kantong as $l) {
            $this->pastikanBagian($l, 'lihat');
        }
        Laundry::whereIn('id', $kantong->pluck('id'))->update([
            'label_dicetak_pada' => now(), 'label_dicetak_oleh' => $request->user()->id_pengguna,
            'label_dicetak_kali' => DB::raw('label_dicetak_kali + 1'),
        ]);

        return response()->json(['ditandai' => $kantong->count()]);
    }

    /**
     * Isi tiap label: model + nama penerima/pemeriksa (dicetak di label, 1 Des 2026) + bagian + isi versi gambar
     * (cetak langsung USB) yang SAMA dengan tampilan HTML-nya.
     *
     * @param  \Illuminate\Support\Collection<int,Laundry>  $kantong
     * @return list<array{l:Laundry, penerima:?string, pemeriksa:?string, akhwat:bool, isi:array<string,mixed>}>
     */
    private function dataLabel(\Illuminate\Support\Collection $kantong): array
    {
        $kantong = (new \Illuminate\Database\Eloquent\Collection($kantong->values()->all()))->load(['santri.kelas', 'santri.jenjang', 'karyawan:kode,nama,jenis_kelamin', 'item']);
        $nama = \App\Models\User::whereIn('id_pengguna', $kantong->flatMap(fn ($l) => [$l->diterima_oleh, $l->diperiksa_oleh])->filter()->unique())
            ->pluck('nama', 'id_pengguna');
        $kg = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',');

        return $kantong->map(function (Laundry $l) use ($nama, $kg) {
            $s = $l->pemilik();
            $akhwat = BagianLaundry::dariJk($s?->jenis_kelamin) === 'akhwat';
            $penerima = $nama[$l->diterima_oleh] ?? null;
            $pemeriksa = $nama[$l->diperiksa_oleh] ?? null;

            return ['l' => $l, 'penerima' => $penerima, 'pemeriksa' => $pemeriksa, 'akhwat' => $akhwat, 'isi' => [
                'id' => $l->id,
                'bagian' => 'LAUNDRY '.($akhwat ? 'AKHWAT' : 'IKHWAN'),
                'nomor' => $l->nomor,
                'nama' => (string) $s?->nama,
                'sub' => Laundry::sebutPemilik($s),
                'diterima' => 'Diterima '.$l->diterima_pada?->timezone('Asia/Jakarta')->format('d/m/Y H:i').' · '.$kg($l->berat_terima ?? $l->berat).' kg',
                'judul' => 'DAFTAR CUCIAN'.($l->diperiksa_pada ? ' · '.$kg($l->berat).' kg' : ''),
                'item' => $l->item->map(fn ($it) => ['n' => (int) $it->jumlah, 'nama' => $it->nama_pakaian.(filled($it->warna) ? ' · '.$it->warna : '')])->values()->all(),
                'potong' => $l->jumlahPotong(),
                'kosong' => $l->item->isEmpty() ? 'Daftar cucian diisi di meja Pemeriksaan — cetak ulang label sesudahnya untuk cek packing.' : '',
                'petugas' => ($penerima || $pemeriksa) ? 'Terima: '.($penerima ?? '—').' · Periksa: '.($pemeriksa ?? '—') : '',
                'catatan' => (string) $l->catatan,
            ]];
        })->all();
    }

    /** @return \Illuminate\Support\Collection<int,JenisPakaianLaundry> */
    private function jenisAktif(?Laundry $l = null)
    {
        // Jenis yang sudah dipakai kantong ini ikut walau kini nonaktif (audit 10 Nov 2026): dulu barisnya tampil
        // kosong sehingga kantong lama tak bisa diubah tanpa menghapus daftar pakaiannya.
        $dipakai = $l ? $l->item->pluck('id_jenis_pakaian')->filter()->all() : [];

        return JenisPakaianLaundry::where(fn ($q) => $q->where('aktif', true)->orWhereIn('id', $dipakai ?: [0]))
            ->orderBy('nama')->get(['id', 'nama']);
    }

    public function riwayat(Request $request): View
    {
        // Tanggal ngawur di alamat → kembali ke bawaan, bukan halaman galat (audit 10 Nov 2026).
        $tgl = function (string $kunci, string $bawaan) use ($request) {
            try {
                return Carbon::createFromFormat('!Y-m-d', (string) $request->query($kunci, $bawaan)) ?: Carbon::parse($bawaan);
            } catch (\Throwable) {
                return Carbon::parse($bawaan);
            }
        };
        $dari = $tgl('dari', now()->startOfMonth()->toDateString())->startOfDay();
        $sampai = $tgl('sampai', now()->toDateString())->endOfDay();
        $status = $request->query('status');
        $cari = trim((string) $request->query('cari', ''));
        // Hanya bagian yang berhak dilihat; ?bagian= menyempitkan lagi bila petugas memegang keduanya.
        $bagianBoleh = BagianLaundry::boleh('lihat');
        $bagian = in_array($request->query('bagian'), $bagianBoleh, true) ? $request->query('bagian') : null;
        $jk = $bagian ? [BagianLaundry::BAGIAN[$bagian]['jk']] : BagianLaundry::jkBoleh('lihat');
        $q = Laundry::with(['santri:id,nama,nis', 'karyawan:kode,nama,jenis_kelamin', 'item'])->whereBetween('diterima_pada', [$dari, $sampai])
            ->bagianJk($jk)
            ->when(isset(Laundry::LABEL[$status]), fn ($w) => $w->where('status', $status))
            ->when($request->boolean('kurang'), fn ($w) => $w->where('ada_kurang', true))
            ->when($cari !== '', fn ($w) => $w->cariKantong($cari));
        // Saringan "Diubah" (9 Des 2026, permintaan user): kantong yang datanya diedit sesudah diterima — dari jejak audit
        // `ubah_laundry` (LaundryService::ubah / pindahSantri), atau timbang ulang pemeriksaan yang beda dari penerimaan.
        $diubah = array_key_exists((string) $request->query('diubah'), self::SARING_DIUBAH) ? (string) $request->query('diubah') : '';
        $q->when($diubah === 'timbang_ulang', fn ($w) => $w->whereNotNull('diperiksa_pada')->whereColumn('berat', '!=', 'berat_terima'))
            ->when($diubah !== '' && $diubah !== 'timbang_ulang', fn ($w) => $w->whereExists(fn ($e) => $e->selectRaw('1')->from('activity_log as a')
                ->where('a.aksi', 'ubah_laundry')->where('a.ref_jenis', 'Laundry')->whereRaw('a.ref_id = laundry.id::text')
                // Kunci JSON `"berat":{` dst. — tanda kutip di dalam nilai selalu ter-escape, jadi pola ini hanya mengenai kunci.
                ->when($diubah !== 'semua', fn ($x) => $x->where('a.detail', 'like', '%"'.$diubah.'":{%'))));
        $rows = $q->orderByDesc('diterima_pada')->paginate(50)->withQueryString();
        // Penanda per baris: bagian apa saja yang pernah diubah.
        $jejak = \App\Models\ActivityLog::where('aksi', 'ubah_laundry')->where('ref_jenis', 'Laundry')
            ->whereIn('ref_id', $rows->pluck('id')->map(fn ($i) => (string) $i))->get(['ref_id', 'detail'])
            ->groupBy('ref_id')->map(fn ($g) => $g->flatMap(fn ($a) => array_keys(array_intersect_key((array) json_decode((string) $a->detail, true), self::SARING_DIUBAH)))->unique()->values()->all());

        return view('laundry.riwayat', ['dari' => $dari, 'sampai' => $sampai, 'status' => $status, 'cari' => $cari,
            'bagian' => $bagian, 'bagianBoleh' => $bagianBoleh, 'diubah' => $diubah, 'jejakUbah' => $jejak,
            'ringkas' => ['kantong' => (clone $q)->count(), 'berat' => (float) (clone $q)->sum('berat')],
            'rows' => $rows]);
    }

    /** Pilihan saringan "Diubah" di Riwayat Laundry; kunci = kunci detail jejak `ubah_laundry` (kecuali semua & timbang_ulang). */
    public const SARING_DIUBAH = ['semua' => 'Semua yang diubah', 'berat' => 'Berat diubah', 'pakaian' => 'Jenis / jumlah pakaian diubah',
        'santri' => 'Dipindah ke santri lain', 'catatan' => 'Catatan diubah', 'timbang_ulang' => 'Berat beda saat pemeriksaan'];

    // ---- Master jenis pakaian ----

    public function jenisPakaian(): View
    {
        return view('laundry.jenis-pakaian', ['rows' => JenisPakaianLaundry::orderByDesc('aktif')->orderBy('nama')->get(),
            'pemakaian' => \App\Models\LaundryItem::selectRaw('id_jenis_pakaian, count(*) n')->groupBy('id_jenis_pakaian')->pluck('n', 'id_jenis_pakaian')]);
    }

    public function simpanJenis(Request $request): RedirectResponse
    {
        $d = $request->validate(['nama' => ['required', 'string', 'max:100', 'unique:jenis_pakaian_laundry,nama']],
            ['nama.unique' => 'Jenis pakaian itu sudah ada.']);
        JenisPakaianLaundry::create(['nama' => trim($d['nama']), 'aktif' => true]);

        return back()->with('status', 'Jenis pakaian ditambahkan.');
    }

    public function ubahJenis(Request $request, int $id): RedirectResponse
    {
        $j = JenisPakaianLaundry::findOrFail($id);
        $d = $request->validate(['nama' => ['required', 'string', 'max:100', Rule::unique('jenis_pakaian_laundry', 'nama')->ignore($j->id)], 'aktif' => ['nullable', 'boolean']],
            ['nama.unique' => 'Jenis pakaian itu sudah ada.']);
        $j->update(['nama' => trim($d['nama']), 'aktif' => $request->boolean('aktif')]);

        return back()->with('status', 'Jenis pakaian diperbarui.');
    }

    /**
     * Santri dikenali dari KARTU yang ditap (`kartu`), atau — bila kartu tertinggal — dari pilihan hasil pencarian
     * (`santri`, dicatat sebagai cara "manual" supaya bisa diaudit). `cari` = daftar santri aktif yang cocok.
     *
     * Hanya santri BAGIAN petugas (ikhwan / akhwat, untuk $aksi) yang dikenali — kartu santri bagian lain ditolak
     * dengan pesan, dan tak muncul di hasil pencarian.
     *
     * KARYAWAN peserta laundry (HRD tahap C) dikenali lewat pencarian nama (`karyawan` = kode); kelompok yang sama berlaku.
     *
     * @return array{0:Santri|Karyawan|null, 1:?string, 2:?string, 3:\Illuminate\Support\Collection}
     */
    private function kenali(Request $request, string $aksi): array
    {
        $hasil = collect();
        // Jenjang yang centang laundry-nya dilepas (5 Des 2026) hanya dihalangi saat MENERIMA cucian baru — kantong
        // lama santrinya tetap bisa diserahkan.
        $tanpaLaundry = $aksi === 'buat' ? (new \App\Services\Modules\TagihanLaundryService)->jenjangTanpaLaundry() : [];
        $bagian = function (Santri $s) use ($aksi, $tanpaLaundry): ?string {
            try {
                // Penangguhan kartu (9 Des 2026) — hanya bila "Laundry" dicentang; melekat pada santri, jadi cara manual pun ikut.
                \App\Services\Modules\PenangguhanKartuService::pastikanBoleh($s->id, 'laundry');
            } catch (AppException $e) {
                return $e->getMessage();
            }
            if ($s->kode_jenjang && in_array($s->kode_jenjang, $tanpaLaundry, true)) {
                $jenjang = \App\Models\Jenjang::find($s->kode_jenjang)?->nama ?? $s->kode_jenjang;

                return "{$s->nama} di jenjang {$jenjang}, yang tidak memakai fasilitas laundry.";
            }
            try {
                BagianLaundry::pastikan($s, $aksi);

                return null;
            } catch (AppException $e) {
                return $e->getMessage();
            }
        };
        $uid = trim((string) $request->input('kartu', ''));
        if ($uid !== '') {
            $kartu = (new KartuSantriService)->cariAktif($uid);
            if (! $kartu) {
                return [null, null, 'Kartu tidak dikenal atau diblokir. Kartu tertinggal? Cari santri dengan nama / NIS di bawah.', $hasil];
            }
            if ($kartu->santri?->status !== 'aktif') {
                return [null, null, "{$kartu->santri?->nama} bukan santri aktif.", $hasil];
            }
            if ($tolak = $bagian($kartu->santri)) {
                return [null, null, $tolak, $hasil];
            }

            return [$kartu->santri->load(['kelas:id,nama', 'jenjang:kode,nama']), 'kartu', null, $hasil];
        }
        if (config('hrd.aktif') && filled($kode = $request->input('karyawan'))) {
            // Kantong lama tetap bisa diambil walau kepesertaannya sudah dihentikan.
            $k = Karyawan::where('kode', (string) $kode)->when($aksi === 'buat', fn ($q) => $q->where('status', 'aktif'))
                ->whereIn('kode', \App\Models\Hrd\PesertaLaundry::query()->when($aksi === 'buat', fn ($q) => $q->where('aktif', true))->select('kode_karyawan'))->first();
            if (! $k) {
                return [null, null, 'Karyawan ini tidak terdaftar sebagai peserta laundry.', $hasil];
            }
            try {
                BagianLaundry::pastikan($k, $aksi);
            } catch (AppException $e) {
                return [null, null, $e->getMessage(), $hasil];
            }

            return [$k, 'manual', null, $hasil];
        }
        if ($id = (int) $request->input('santri', 0)) {
            $s = Santri::with(['kelas:id,nama', 'jenjang:kode,nama'])->where('status', 'aktif')->find($id);
            if ($s && ($tolak = $bagian($s))) {
                return [null, null, $tolak, $hasil];
            }

            return [$s, $s ? 'manual' : null, $s ? null : 'Santri tidak ditemukan atau bukan santri aktif.', $hasil];
        }
        $cari = trim((string) $request->query('cari', ''));
        if (mb_strlen($cari) >= 3) {
            $hasil = Santri::with('kelas:id,nama')->where('status', 'aktif')->whereIn('jenis_kelamin', BagianLaundry::jkBoleh($aksi))
                ->when($tanpaLaundry, fn ($q) => $q->where(fn ($w) => $w->whereNull('kode_jenjang')->orWhereNotIn('kode_jenjang', $tanpaLaundry)))
                ->where(fn ($w) => $w->where('nama', 'ilike', "%{$cari}%")->orWhere('nis', 'ilike', "%{$cari}%"))
                ->orderBy('nama')->limit(15)->get(['id', 'nama', 'nis', 'id_kelas']);
            if (config('hrd.aktif')) {
                $hasil = $hasil->concat(Karyawan::whereIn('jenis_kelamin', BagianLaundry::jkBoleh($aksi))->where('nama', 'ilike', "%{$cari}%")
                    ->when($aksi === 'buat', fn ($q) => $q->where('status', 'aktif'))
                    ->whereIn('kode', \App\Models\Hrd\PesertaLaundry::query()->when($aksi === 'buat', fn ($q) => $q->where('aktif', true))->select('kode_karyawan'))
                    ->orderBy('nama')->limit(15)->get(['kode', 'nama']));
            }
        }

        return [null, null, null, $hasil];
    }
}
