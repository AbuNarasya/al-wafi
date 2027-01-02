<?php

namespace App\Http\Controllers\Api\Relax;

use App\Http\Controllers\Controller;
use App\Models\Mitra;
use App\Models\RelaxKursi;
use App\Models\RelaxLayanan;
use App\Models\RelaxSesi;
use App\Services\Modules\KasirRelaxService;
use App\Services\Modules\RelaxService;
use App\Support\RelaxTampilan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** API kiosk Relax: dipasangkan dengan kode dari akun mitra (header X-Kiosk-Token sesudahnya). */
class KioskController extends Controller
{
    public function __construct(private readonly KasirRelaxService $kasir, private readonly RelaxService $relax) {}

    private function mitra(Request $r): Mitra
    {
        return $r->attributes->get('relax_mitra');
    }

    /** Publik: perangkat kiosk menukar kode pasang dengan token perangkat. */
    public function pasang(Request $request): JsonResponse
    {
        $d = $request->validate(['kode' => ['required', 'string', 'max:12'], 'nama' => ['nullable', 'string', 'max:100']]);
        $h = $this->relax->pasangKiosk($d['kode'], $d['nama'] ?? null);

        return response()->json([
            'token' => $h['token'],
            'perangkat' => ['id' => $h['perangkat']->id, 'nama' => $h['perangkat']->nama],
            'mitra' => ['nama' => $h['mitra']->nama],
        ]);
    }

    public function info(Request $r): JsonResponse
    {
        $mitra = $this->mitra($r);
        $layanan = RelaxLayanan::where('id_mitra', $mitra->id)->where('aktif', true)->orderBy('nama')->get();
        $kursi = RelaxKursi::where('id_mitra', $mitra->id)->where('aktif', true)->orderBy('nama')->get();

        return response()->json([
            'mitra' => ['nama' => $mitra->nama, 'kode' => $mitra->kode],
            'perangkat' => ['nama' => $r->attributes->get('relax_perangkat')->nama],
            'layanan' => $layanan->map(fn ($l) => RelaxTampilan::layanan($l))->values(),
            'kursi' => $kursi->map(fn ($k) => RelaxTampilan::kursi($k))->values(),
            'sesi' => RelaxTampilan::sesiKoleksi($this->kasir->aktif($mitra)),
        ]);
    }

    public function kartu(Request $r): JsonResponse
    {
        $d = $r->validate(['uid' => ['required', 'string', 'max:100'], 'total' => ['required', 'numeric', 'min:0']]);

        return response()->json($this->kasir->cekKartu($this->mitra($r), $d['uid'], $d['total']));
    }

    public function sesi(Request $r): JsonResponse
    {
        return response()->json(['sesi' => RelaxTampilan::sesiKoleksi($this->kasir->aktif($this->mitra($r)))]);
    }

    public function mulai(Request $r): JsonResponse
    {
        $d = $r->validate([
            'id_layanan' => ['required', 'integer'], 'id_kursi' => ['required', 'integer'],
            'uid' => ['required', 'string', 'max:100'], 'pin' => ['nullable', 'string', 'max:12'], 'kunci' => ['nullable', 'string', 'max:64'],
        ]);
        $s = $this->kasir->mulai($this->mitra($r), (int) $r->attributes->get('relax_kasir'), (int) $d['id_layanan'], (int) $d['id_kursi'],
            $d['uid'], $d['pin'] ?? null, $d['kunci'] ?? null);

        return response()->json(['sesi' => RelaxTampilan::sesi($s)], 201);
    }

    public function cekSesi(Request $r, int $id): JsonResponse
    {
        $s = RelaxSesi::whereHas('penjualan', fn ($q) => $q->where('id_mitra', $this->mitra($r)->id))->findOrFail($id);

        return response()->json(['sesi' => RelaxTampilan::sesi($this->kasir->pastikan($s))]);
    }
}
