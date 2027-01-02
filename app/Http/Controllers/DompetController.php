<?php

namespace App\Http\Controllers;

use App\Exceptions\AppException;
use App\Models\BankAccount;
use App\Models\MutasiDompet;
use App\Models\Wali;
use App\Services\Modules\AutoDebetService;
use App\Services\Modules\DompetService;
use App\Support\Referensi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Dompet & Tabungan Santri (wadi'ah/titipan). Tiga dompet: Wali, Santri,
 * Tabungan — semua LIABILITAS (akun titipan). Alur: top-up Dompet Wali →
 * verifikasi keuangan (D Kas/K Titipan) → distribusi ke Dompet/Tabungan Santri.
 * Controller tipis → DompetService.
 */
class DompetController extends Controller
{
    public function __construct(private readonly DompetService $service) {}

    /** Pilihan saringan status di Buku Mutasi Dompet. */
    private const STATUS_MUTASI = ['menunggu_verifikasi' => 'Menunggu verifikasi', 'terverifikasi' => 'Terverifikasi', 'ditolak' => 'Ditolak'];

    public function index(Request $request): View
    {
        $idWali = $request->integer('id_wali') ?: null;
        $wali = null;
        if ($idWali) {
            try {
                $wali = $this->service->ringkasanWali($idWali);
            } catch (AppException $e) {
                session()->flash('error', $e->getMessage());
            }
        }

        // Buku mutasi: milik keluarga yang dipilih, atau 100 terbaru seluruh keluarga. Yang menunggu verifikasi selalu
        // di atas — tabel ini satu-satunya tempat memverifikasinya, jadi tak boleh terdorong keluar batas 100 baris.
        $fStatus = (string) $request->string('status');
        $fStatus = isset(self::STATUS_MUTASI[$fStatus]) ? $fStatus : '';
        $mutasi = MutasiDompet::with(['pencatat', 'pemverifikasi'])->when($wali, fn ($q) => self::milikKeluarga($q, $wali))
            ->when($fStatus !== '', fn ($q) => $q->where('status', $fStatus))
            ->orderByRaw("CASE status WHEN 'menunggu_verifikasi' THEN 0 ELSE 1 END")->orderByDesc('id')->limit(100)->get();

        return view('dompet.index', [
            'wali' => $wali,
            'idWali' => $idWali,
            'waliOptions' => Wali::where('status', 'aktif')->orderBy('nama')->get()
                ->mapWithKeys(fn ($w) => [$w->id => "{$w->nama} ({$w->telepon})"])->all(),
            // "NIS - Nama - Jenjang - Tingkat" (lihat Referensi::santri) — memilih
            // santri yang salah di sini berarti uang masuk ke dompet anak lain.
            'santriOptions' => Referensi::santri(),
            'rekeningOptions' => ['' => '— pilih —'] + BankAccount::where('status', 'aktif')->orderBy('kode_coa')->get()
                ->mapWithKeys(fn ($r) => [$r->kode_coa => "{$r->nama_rekening} ({$r->kode_coa})"])->all(),
            'mutasi' => $mutasi,
            'kembaran' => \App\Services\Modules\KasBelumJelasService::kembaran(),
            'opsiStatus' => self::STATUS_MUTASI,
            'fStatus' => $fStatus,
            'pemilikMutasi' => self::namaPemilik($mutasi),
            'jumlahMenunggu' => MutasiDompet::where('status', 'menunggu_verifikasi')->count(),
            // Pengajuan tarik tabungan dari Portal Wali — diputus keuangan.
            'pengajuanTabungan' => \App\Models\PengajuanTarikTabungan::with(['santri:id,nama', 'wali', 'santri.tabungan'])
                ->where('status', 'menunggu')->orderBy('id')->get(),
        ]);
    }

    /** Dompet Wali itu + dompet & tabungan SEMUA anaknya, termasuk yang sudah tak aktif (riwayatnya tetap milik keluarga). */
    private static function milikKeluarga($q, Wali $wali): void
    {
        $anak = \App\Models\Santri::where('id_wali', $wali->id)->select('id');
        $q->where(fn ($w) => $w
            ->where(fn ($x) => $x->where('pemilik', 'wali')->whereIn('id_dompet', \App\Models\DompetWali::where('id_wali', $wali->id)->select('id')))
            ->orWhere(fn ($x) => $x->where('pemilik', 'santri')->whereIn('id_dompet', \App\Models\DompetSantri::whereIn('id_santri', $anak)->select('id')))
            ->orWhere(fn ($x) => $x->where('pemilik', 'tabungan')->whereIn('id_dompet', \App\Models\TabunganSantri::whereIn('id_santri', $anak)->select('id'))));
    }

    /**
     * Nama wali / santri pemilik dompet tiap baris mutasi.
     *
     * @return array<string,array<int,string>>  [pemilik => [id_dompet => nama]]
     */
    private static function namaPemilik(\Illuminate\Support\Collection $mutasi): array
    {
        $id = $mutasi->groupBy('pemilik')->map(fn ($b) => $b->pluck('id_dompet')->unique());

        return [
            'wali' => \App\Models\DompetWali::with('wali:id,nama')->findMany($id['wali'] ?? [])->mapWithKeys(fn ($d) => [$d->id => $d->wali?->nama])->all(),
            'santri' => \App\Models\DompetSantri::with('santri:id,nama')->findMany($id['santri'] ?? [])->mapWithKeys(fn ($d) => [$d->id => $d->santri?->nama])->all(),
            'tabungan' => \App\Models\TabunganSantri::with('santri:id,nama')->findMany($id['tabungan'] ?? [])->mapWithKeys(fn ($d) => [$d->id => $d->santri?->nama])->all(),
        ];
    }

    public function setujuiTabungan(Request $request, int $id): RedirectResponse
    {
        try {
            $p = (new \App\Services\Modules\PengajuanTabunganService)->setujui($id, $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', "Pengajuan {$p->nomor} disetujui — saldo pindah ke Dompet Wali dan jurnalnya terbit.");
    }

    public function tolakTabungan(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate(['alasan' => ['required', 'string', 'max:255']]);
        try {
            $p = (new \App\Services\Modules\PengajuanTabunganService)->tolak($id, $data['alasan'], $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', "Pengajuan {$p->nomor} ditolak. Wali menerima kabarnya di portal.");
    }

    /** Setor tunai langsung ke Dompet Santri (opsional; bisa dimatikan di Pengaturan Perusahaan). */
    public function topUpSantri(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'id_santri' => ['required', 'integer', 'exists:santri,id'],
            'nominal' => ['required', 'numeric', 'gt:0'],
            'kode_rekening' => ['required', 'string', 'exists:bank_accounts,kode_coa'],
            'tanggal' => ['required', 'date'],
            'keterangan' => ['nullable', 'string'],
        ]);

        try {
            $this->service->topUpSantri($data, $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Setoran Dompet Santri dicatat, menunggu verifikasi keuangan.');
    }

    /** Jalankan auto-debet: potong Dompet Wali untuk melunasi tagihan keluarga yang mengizinkan. */
    public function jalankanAutoDebet(Request $request): RedirectResponse
    {
        if (! AutoDebetService::nyala()) {
            return back()->with('error', 'Auto-debet sedang dimatikan. Nyalakan dulu di Pengaturan Dompet Santri.');
        }
        try {
            $h = (new AutoDebetService)->jalankan($request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        $pesan = ($h['tagihan'] ?? 0) === 0
            ? 'Tidak ada tagihan yang bisa dipotong — belum ada keluarga yang mengizinkan, atau saldonya kosong.'
            : "{$h['tagihan']} tagihan dari {$h['keluarga']} keluarga dipotong, total Rp ".number_format((float) ($h['total'] ?? 0), 0, ',', '.').'.';

        if ($gagal = $h['gagal'] ?? []) {
            $pesan .= ' '.count($gagal).' gagal dan dicoba lagi besok pagi: '.implode('; ', array_map(fn ($g) => $g['wali'].($g['tagihan'] ? " ({$g['tagihan']})" : '')." — {$g['sebab']}", array_slice($gagal, 0, 5))).'.';
        }

        return back()->with('status', $pesan);
    }

    /** Sajikan berkas bukti mutasi INLINE (bila ada). */
    public function bukti(MutasiDompet $mutasi)
    {
        abort_if(! $mutasi->bukti_path || ! Storage::exists($mutasi->bukti_path), 404);

        return response()->file(Storage::path($mutasi->bukti_path));
    }

    public function topUp(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'id_wali' => ['required', 'integer', 'exists:wali,id'],
            'nominal' => ['required', 'numeric', 'gt:0'],
            'kode_rekening' => ['required', 'string', 'exists:bank_accounts,kode_coa'],
            'tanggal' => ['required', 'date'],
            'keterangan' => ['nullable', 'string'],
        ]);

        try {
            $this->service->topUp($data, $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('dompet.index', ['id_wali' => $data['id_wali']])->with('status', 'Top-up dicatat, menunggu verifikasi keuangan.');
    }

    public function verifikasiTopUp(Request $request, string $id): RedirectResponse
    {
        try {
            $this->service->verifikasiTopUp((int) $id, $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        // Saldo yang baru masuk langsung dipakai melunasi tagihan yang tadi tak
        // terjangkau. Hasilnya disebut di layar — kalau tidak, petugas mengira
        // saldonya menganggur padahal SPP-nya sudah terpotong.
        $auto = $this->service->autoDebetTerakhir;
        $pesan = 'Top-up diverifikasi & jurnal diposting.';
        if (($auto['tagihan'] ?? 0) > 0) {
            $pesan .= " Saldo baru langsung melunasi {$auto['tagihan']} tagihan (Rp "
                .number_format((float) $auto['total'], 0, ',', '.').').';
        } elseif (! empty($auto['galat'])) {
            $pesan .= ' Pemotongan otomatis tertunda: '.$auto['galat'];
        }

        return back()->with('status', $pesan);
    }

    public function tolakTopUp(Request $request, string $id): RedirectResponse
    {
        $data = $request->validate(['alasan' => ['required', 'string', 'max:255']]);

        try {
            $this->service->tolakTopUp((int) $id, $data['alasan'], $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Top-up ditolak.');
    }

    public function pindah(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'dari' => ['required', Rule::in(['wali', 'santri'])],
            'ke' => ['required', Rule::in(['santri', 'tabungan', 'wali'])],
            'id_wali' => ['nullable', 'integer', 'exists:wali,id'],
            'id_santri' => ['nullable', 'integer', 'exists:santri,id'],
            'nominal' => ['required', 'numeric', 'gt:0'],
            'tanggal' => ['required', 'date'],
            'keterangan' => ['nullable', 'string'],
        ]);
        $data['id_wali'] = $data['id_wali'] ? (int) $data['id_wali'] : null;
        $data['id_santri'] = $data['id_santri'] ? (int) $data['id_santri'] : null;

        try {
            $this->service->pindah($data, $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('dompet.index', ['id_wali' => $data['id_wali']])->with('status', 'Pemindahan dana berhasil.');
    }

    /**
     * Penarikan / pengembalian saldo dompet — kebalikan top-up, berjurnal
     * seketika. Inilah satu-satunya jalan keluar saldo titipan; sebelum ada ini
     * saldo santri yang sudah lulus menggantung di neraca selamanya.
     */
    public function tarik(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'pemilik' => ['required', Rule::in(['wali', 'santri', 'tabungan'])],
            'id_dompet' => ['required', 'integer'],
            'nominal' => ['required', 'numeric', 'gt:0'],
            'tanggal' => ['required', 'date'],
            'kode_rekening' => ['required', 'string', 'exists:bank_accounts,kode_coa'],
            'penerima' => ['nullable', 'string', 'max:255'],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $mutasi = $this->service->tarik($data, $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status',
            "Penarikan {$mutasi->nomor} tercatat & berjurnal. Sisa saldo Rp "
            .number_format((float) $mutasi->saldo_setelah, 0, ',', '.').'.');
    }

    public function kunci(Request $request, string $idSantri): RedirectResponse
    {
        try {
            $this->service->setKunciTarik((int) $idSantri, $request->boolean('kunci'));
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Status kunci tarik diperbarui.');
    }
}
