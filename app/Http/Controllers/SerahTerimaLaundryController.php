<?php

namespace App\Http\Controllers;

use App\Exceptions\AppException;
use App\Models\Laundry;
use App\Models\SerahTerimaLaundry;
use App\Services\Modules\SerahTerimaLaundryService;
use App\Support\Akses;
use App\Support\BagianLaundry;
use App\Support\TahapLaundry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Serah terima kantong laundry antar-tim (30 Nov 2026) — aturan di SerahTerimaLaundryService. */
class SerahTerimaLaundryController extends Controller
{
    public function __construct(private SerahTerimaLaundryService $svc) {}

    public function index(Request $request): View
    {
        $bagian = BagianLaundry::boleh('lihat');
        $dasar = SerahTerimaLaundry::with(['pembuat:id_pengguna,nama', 'pemutus:id_pengguna,nama'])->withCount('detail')->whereIn('bagian', $bagian);

        return view('laundry.serah-terima.index', [
            'menunggu' => (clone $dasar)->where('status', 'menunggu')->orderBy('dibuat_pada')->get(),
            'riwayat' => (clone $dasar)->where('status', '!=', 'menunggu')->orderByDesc('dibuat_pada')->limit(50)->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate(['arah' => ['required', Rule::in(array_keys(SerahTerimaLaundry::ARAH))], 'id' => ['required', 'array', 'min:1', 'max:300'],
            'id.*' => ['integer'], 'catatan' => ['nullable', 'string', 'max:1000']], ['id.required' => 'Pilih minimal satu kantong.']);
        // Hak tahap (1 Des 2026): ke tim pemeriksaan diserahkan petugas Penerimaan, ke tim penyerahan oleh petugas Proses.
        $tahap = TahapLaundry::ARAH[$d['arah']]['penyerah'];
        if (! TahapLaundry::boleh($tahap)) {
            return back()->with('error', TahapLaundry::pesanTolak($tahap));
        }
        try {
            foreach (Laundry::with('santri')->whereIn('id', $d['id'])->get() as $l) {
                BagianLaundry::pastikan($l->santri, TahapLaundry::aksiBagian($tahap));
            }
            $st = $this->svc->buat($d['arah'], $d['id'], $d['catatan'] ?? null, $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('laundry.serah_terima.show', $st->id)
            ->with('status', "{$st->nomor}: {$st->detail()->count()} kantong diserahkan ke ".SerahTerimaLaundry::ARAH[$st->arah]['tujuan'].' — menunggu diterima.');
    }

    public function show(SerahTerimaLaundry $serahTerima): View
    {
        $this->pastikanBagian($serahTerima, 'lihat');
        $serahTerima->load(['detail.laundry.santri:id,nama,nis,id_kelas', 'detail.laundry.santri.kelas:id,nama', 'detail.laundry.item', 'pembuat:id_pengguna,nama', 'pemutus:id_pengguna,nama']);
        $user = request()->user();

        return view('laundry.serah-terima.show', [
            'st' => $serahTerima,
            'bisaTerima' => $serahTerima->status === 'menunggu' && $this->bolehTerima($serahTerima)
                && ($user->is_admin || (int) $serahTerima->dibuat_oleh !== $user->id_pengguna),
            'bisaBatal' => $serahTerima->status === 'menunggu' && ($user->is_admin || (int) $serahTerima->dibuat_oleh === $user->id_pengguna),
        ]);
    }

    public function terima(Request $request, SerahTerimaLaundry $serahTerima): RedirectResponse
    {
        $this->pastikanBagian($serahTerima, 'lihat');
        if (! $this->bolehTerima($serahTerima)) {
            $tahap = TahapLaundry::ARAH[$serahTerima->arah]['penerima'] ?? null;

            return back()->with('error', $tahap ? TahapLaundry::pesanTolak($tahap) : 'Serah terima jenis lama ini tidak bisa dikonfirmasi lagi.');
        }
        $d = $request->validate(['id' => ['nullable', 'array'], 'id.*' => ['integer'], 'catatan_terima' => ['nullable', 'string', 'max:1000']]);
        try {
            $h = $this->svc->putuskan($serahTerima, $d['id'] ?? [], $d['catatan_terima'] ?? null, $request->user()->id_pengguna, (bool) $request->user()->is_admin);
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('laundry.serah_terima.show', $serahTerima->id)
            ->with('status', "{$serahTerima->nomor} diterima: {$h['diterima']} kantong".($h['ditolak'] ? ", {$h['ditolak']} tidak diterima (tetap di penyerah)." : '.'));
    }

    public function batal(Request $request, SerahTerimaLaundry $serahTerima): RedirectResponse
    {
        // Hanya penyerahnya (dijaga service) — cukup hak lihat bagiannya; penyerah penerimaan hanya punya hak Buat.
        $this->pastikanBagian($serahTerima, 'lihat');
        try {
            $this->svc->batalkan($serahTerima, $request->user()->id_pengguna, (bool) $request->user()->is_admin);
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('laundry.serah_terima.index')->with('status', "{$serahTerima->nomor} dibatalkan — kantongnya bisa diserahkan lagi.");
    }

    /** Lembar serah terima di kertas termal 80 mm (area cetak 72 mm) untuk ditandatangani kedua pihak. */
    public function cetak(SerahTerimaLaundry $serahTerima): View
    {
        $this->pastikanBagian($serahTerima, 'lihat');
        $serahTerima->load(['detail.laundry.santri:id,nama,nis', 'detail.laundry.item', 'pembuat:id_pengguna,nama', 'pemutus:id_pengguna,nama']);

        return view('laundry.serah-terima.cetak', ['st' => $serahTerima]);
    }

    /** Mengonfirmasi = tahap tujuan arahnya (Pemeriksaan / Penyerahan) + hak Ubah bagiannya. */
    private function bolehTerima(SerahTerimaLaundry $st): bool
    {
        $tahap = TahapLaundry::ARAH[$st->arah]['penerima'] ?? null;

        return $tahap !== null && TahapLaundry::boleh($tahap)
            && Akses::boleh(BagianLaundry::BAGIAN[$st->bagian]['modul'], TahapLaundry::aksiBagian($tahap));
    }

    private function pastikanBagian(SerahTerimaLaundry $st, string $aksi): void
    {
        abort_unless(Akses::boleh(BagianLaundry::BAGIAN[$st->bagian]['modul'], $aksi), 403, 'Serah terima ini milik laundry '.$st->bagian.' — di luar hak Anda.');
    }
}
