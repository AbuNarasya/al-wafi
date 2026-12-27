<?php

namespace App\Http\Controllers\Hrd;

use App\Exceptions\AppException;
use App\Http\Controllers\Controller;
use App\Models\Hrd\PenundaanPotongan;
use App\Models\Karyawan;
use App\Services\Hrd\PotonganTerhubung;
use App\Services\Hrd\TundaPotongan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Penundaan potong gaji: karyawan mengajukan untuk dirinya, HRD mengajukan untuk siapa pun dan memutus. */
class PenundaanPotonganController extends Controller
{
    public function index(Request $request): View
    {
        $u = $request->user();
        $semua = TundaPotongan::pengelola($u);
        $saya = Karyawan::where('id_pengguna', $u->id_pengguna)->where('status', 'aktif')->pluck('nama', 'kode');
        $sumber = PotonganTerhubung::sumber($semua ? null : $saya->keys()->all());
        $nama = $semua ? Karyawan::whereIn('kode', array_column($sumber, 'kode_karyawan'))->pluck('nama', 'kode') : $saya;
        $rows = PenundaanPotongan::with(['karyawan', 'pemutus'])->when(! $semua, fn ($q) => $q->whereIn('kode_karyawan', $saya->keys()))
            ->orderByRaw("status = 'diajukan' DESC")->orderByDesc('periode')->orderByDesc('id')->paginate(50);

        return view('hrd.penundaan.index', ['semua' => $semua, 'tertaut' => $saya->isNotEmpty(), 'rows' => $rows,
            'opsi' => collect($sumber)->sortBy(fn ($s) => $nama[$s['kode_karyawan']] ?? '')->mapWithKeys(fn ($s) => [$s['kunci'] => ($semua ? ($nama[$s['kode_karyawan']] ?? '').' — ' : '')
                .$s['nama'].', Rp '.number_format(min($s['sisa'], $s['angsuran']), 0, ',', '.').' per gajian'])->all(),
            'bulanBerikut' => PotonganTerhubung::bulanBerikut()->format('Y-m')]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate(['kunci' => ['required', 'string', 'max:40'], 'bulan' => ['required', 'regex:/^20\d{2}-(0[1-9]|1[0-2])$/'], 'alasan' => ['required', 'string', 'max:500']],
            ['bulan.regex' => 'Bulan gaji harus berbentuk tahun-bulan.'], ['kunci' => 'Potongan', 'bulan' => 'Gaji bulan', 'alasan' => 'Alasan']);

        return $this->jalankan(fn () => TundaPotongan::ajukan($d['kunci'], $d['bulan'], $d['alasan'], $request->user()), 'Penundaan diajukan dan menunggu keputusan HRD.');
    }

    public function batal(Request $request, int $id): RedirectResponse
    {
        return $this->jalankan(fn () => TundaPotongan::batalkan(PenundaanPotongan::with('karyawan')->findOrFail($id), $request->user()), 'Penundaan dibatalkan.');
    }

    public function putuskan(Request $request, int $id): RedirectResponse
    {
        $d = $request->validate(['putusan' => ['required', 'in:setuju,tolak'], 'catatan' => ['nullable', 'string', 'max:500']]);

        return $this->jalankan(fn () => TundaPotongan::putuskan(PenundaanPotongan::with('karyawan')->findOrFail($id), $d['putusan'] === 'setuju', $d['catatan'] ?? null, $request->user()),
            $d['putusan'] === 'setuju' ? 'Penundaan disetujui. Berlaku saat slipnya dihitung ulang.' : 'Penundaan ditolak.');
    }

    private function jalankan(callable $f, string $pesan): RedirectResponse
    {
        try {
            $f();
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('hrd.penundaan.index')->with('status', $pesan);
    }
}
