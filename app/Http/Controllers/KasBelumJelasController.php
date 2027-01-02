<?php

namespace App\Http\Controllers;

use App\Exceptions\AppException;
use App\Models\BankAccount;
use App\Models\BusinessUnit;
use App\Models\CoaDetail;
use App\Models\DompetWali;
use App\Models\KasBelumJelas;
use App\Models\ProgramDonasi;
use App\Models\Santri;
use App\Models\Wali;
use App\Services\Modules\AntreanTransfer;
use App\Services\Modules\KasBelumJelasService;
use App\Services\Modules\Pencocok;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/** KEUANGAN › Transaksi › Kas Masuk Belum Teridentifikasi — lihat KasBelumJelasService. */
class KasBelumJelasController extends Controller
{
    public function __construct(private readonly KasBelumJelasService $service) {}

    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', 'terbuka');

        return view('kas-belum-jelas.index', [
            'rows' => KasBelumJelas::with(['rekening', 'mutasi' => fn ($m) => $m->where('status', 'aktif')])
                ->when($status === 'terbuka', fn ($w) => $w->terbuka())
                ->when($status === 'selesai', fn ($w) => $w->where('status', 'aktif')->where('sisa', 0))
                ->when($status === 'void', fn ($w) => $w->where('status', 'void'))
                ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('nomor', 'ilike', "%{$q}%")->orWhere('deskripsi', 'ilike', "%{$q}%")
                    ->orWhere('keterangan', 'ilike', "%{$q}%")->orWhere('no_referensi', 'ilike', "%{$q}%")))
                ->orderBy('tanggal', $status === 'terbuka' ? 'asc' : 'desc')->orderBy('id')->paginate(50)->withQueryString(),
            'q' => $q, 'status' => $status,
            'opsiStatus' => ['terbuka' => 'Belum selesai', 'selesai' => 'Selesai', 'void' => 'Void', 'semua' => 'Semua'],
            'jumlah' => KasBelumJelas::terbuka()->count(), 'sisa' => KasBelumJelas::terbuka()->sum('sisa'),
            'lama' => KasBelumJelas::terbuka()->where('tanggal', '<', now()->subDays(KasBelumJelas::HARI_LAMA)->toDateString())->count(),
            'akun' => $akun = KasBelumJelasService::akun(), 'namaAkun' => $akun ? CoaDetail::whereKey($akun)->value('nama_coa') : null, 'pilihanAkun' => KasBelumJelasService::pilihanAkun(), 'selisihBuku' => KasBelumJelasService::selisihBuku(),
            'opsiRekening' => $this->opsiRekening(),
        ]);
    }

    public function akun(Request $request): RedirectResponse
    {
        $d = $request->validate(['kode_coa' => ['required', 'string']]);

        return $this->jalankan(fn () => $this->service->simpanAkun($d['kode_coa'], $request->user()->id_pengguna), 'Akun penampung disimpan.');
    }

    public function simpan(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'kode_rekening' => ['required', 'string'], 'tanggal' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'waktu' => ['nullable', 'string', 'max:40'], 'no_referensi' => ['nullable', 'string', 'max:60'],
            'nominal' => ['required', 'numeric', 'gt:0'], 'deskripsi' => ['required', 'string', 'max:500'], 'keterangan' => ['nullable', 'string', 'max:500'],
        ], ['tanggal.before_or_equal' => 'Tanggal masuk tidak boleh di masa depan.',
            'deskripsi.required' => 'Isi deskripsi yang tertulis di rekening koran.']);

        // Kemungkinan uang yang sama: diingatkan sekali, staf yang memutuskan.
        if (! $request->boolean('tetap') && ($ingat = KasBelumJelasService::peringatan($d)) !== []) {
            return back()->withInput()->with('peringatan', $ingat);
        }

        return $this->jalankan(fn () => $this->service->catat($d, $request->user()->id_pengguna), 'Kas masuk dicatat. Mutasikan setelah pemiliknya jelas.');
    }

    public function show(Request $request, int $id): View
    {
        $kas = KasBelumJelas::with(['rekening', 'mutasi.pencatat', 'pencatat'])->findOrFail($id);
        $cari = trim((string) $request->query('cari', ''));
        $ket = "{$kas->deskripsi} {$kas->keterangan}";

        return view('kas-belum-jelas.show', [
            'kas' => $kas, 'cari' => $cari, 'keluarga' => $cari !== '' ? $this->cariKeluarga($cari) : collect(),
            // Bukti yang muat di sisa uangnya; yang nominal & namanya cocok di atas.
            'bukti' => $kas->status === 'aktif' ? AntreanTransfer::daftar($kas->kode_rekening)->filter(fn ($a) => Money::lte($a['jumlah'], $kas->sisa))
                ->map(fn ($a) => $a + ['sama' => Money::eq($a['jumlah'], $kas->sisa), 'skor' => Pencocok::skor($ket, $a['nama'])])
                ->filter(fn ($a) => $a['sama'] || $a['skor'] > 0)->sortByDesc(fn ($a) => $a['skor'] * 10 + ($a['sama'] ? 5 : 0))->take(10) : collect(),
            'program' => ProgramDonasi::orderBy('judul')->pluck('judul', 'id')->all(),
            'opsiAkun' => KasBelumJelasService::pilihanAkunTujuan(), 'opsiRekening' => $this->opsiRekening(),
            'opsiUnit' => BusinessUnit::orderBy('kode_unit')->pluck('nama_unit', 'kode_unit')->all(),
        ]);
    }

    public function mutasikan(Request $request, int $id): RedirectResponse
    {
        $d = $request->validate([
            'tujuan' => ['required', 'in:tagihan,dompet,donasi,akun,kembali,bukti'],
            'nominal' => ['required_unless:tujuan,bukti', 'nullable', 'numeric', 'gt:0'],
            'tanggal' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'catatan' => ['nullable', 'string', 'max:200'],
            'id_tagihan' => ['nullable', 'integer'], 'id_wali' => ['nullable', 'integer'], 'id_program' => ['nullable', 'integer'],
            'kode_coa' => ['nullable', 'string'], 'kode_unit' => ['nullable', 'string'], 'kode_rekening' => ['nullable', 'string'], 'bukti' => ['nullable', 'string', 'max:80'],
        ], ['tanggal.before_or_equal' => 'Tanggal mutasi tidak boleh di masa depan.']);
        try {
            $m = $this->service->mutasikan($id, $d, $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('kas_belum_jelas.show', $id)->with('status', 'Rp '.number_format((float) $m->nominal, 0, ',', '.')." dimutasikan ke {$m->uraian}.");
    }

    public function voidMutasi(Request $request, int $id, int $mutasi): RedirectResponse
    {
        $d = $request->validate(['alasan' => ['required', 'string', 'max:200']]);
        abort_unless(KasBelumJelas::findOrFail($id)->mutasi()->whereKey($mutasi)->exists(), 404);

        return $this->jalankan(fn () => $this->service->voidMutasi($mutasi, $d['alasan'], $request->user()->id_pengguna), 'Mutasi dibatalkan. Uangnya kembali ke daftar ini.');
    }

    public function void(Request $request, int $id): RedirectResponse
    {
        $d = $request->validate(['alasan' => ['required', 'string', 'max:200']]);

        return $this->jalankan(fn () => $this->service->void($id, $d['alasan'], $request->user()->id_pengguna), 'Kas masuk di-void dan jurnalnya dibalik.');
    }

    private function jalankan(\Closure $kerja, string $pesan): RedirectResponse
    {
        try {
            $kerja();
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('status', $pesan);
    }

    /** Keluarga yang nama orang tua / santrinya cocok, beserta tagihan terbuka & dompetnya. */
    private function cariKeluarga(string $cari): Collection
    {
        $cocok = fn ($q) => $q->where('nama', 'ilike', "%{$cari}%")->orWhere('nis', 'ilike', "%{$cari}%")->orWhere('no_pendaftaran', 'ilike', "%{$cari}%");
        $wali = Wali::where(fn ($w) => $w->where('nama', 'ilike', "%{$cari}%")->orWhere('nama_ayah', 'ilike', "%{$cari}%")->orWhere('nama_ibu', 'ilike', "%{$cari}%")
            ->orWhere('nama_wali', 'ilike', "%{$cari}%")->orWhereHas('santri', fn ($s) => $s->where($cocok)))
            ->with(['santri.tagihan' => fn ($t) => $t->whereIn('status', ['belum_bayar', 'sebagian'])->with('jenis')->orderBy('jatuh_tempo')->orderBy('id')])
            ->orderBy('nama')->limit(15)->get();
        $dompet = DompetWali::whereIn('id_wali', $wali->pluck('id'))->pluck('saldo', 'id_wali');

        return $wali->map(fn ($w) => ['wali' => $w, 'saldo' => $dompet[$w->id] ?? null])
            // Santri yang belum bertaut ke keluarga mana pun: tagihannya tetap bisa dibayar, dompetnya tidak ada.
            ->concat(Santri::whereNull('id_wali')->where($cocok)->with(['tagihan' => fn ($t) => $t->whereIn('status', ['belum_bayar', 'sebagian'])->with('jenis')])
                ->limit(10)->get()->map(fn ($s) => ['wali' => null, 'santri' => $s, 'saldo' => null]));
    }

    /** @return array<string,string> */
    private function opsiRekening(): array
    {
        return BankAccount::where('status', 'aktif')->orderBy('kode_coa')->pluck('nama_rekening', 'kode_coa')->all();
    }
}
