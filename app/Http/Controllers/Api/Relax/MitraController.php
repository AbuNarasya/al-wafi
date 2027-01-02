<?php

namespace App\Http\Controllers\Api\Relax;

use App\Http\Controllers\Controller;
use App\Models\Mitra;
use App\Models\Notification;
use App\Models\PenarikanMitra;
use App\Models\RelaxKursi;
use App\Models\RelaxLayanan;
use App\Models\RelaxPerangkat;
use App\Models\RelaxSesi;
use App\Models\User;
use App\Services\Modules\KabarKantin;
use App\Services\Modules\KasirRelaxService;
use App\Services\Modules\RelaxService;
use App\Services\Modules\SaldoMitraService;
use App\Support\RelaxTampilan;
use App\Support\Unggahan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * API Relax untuk akun mitra penyedia jasa (login di layar Login / Kasir / Laporan / Saldo FE Relax).
 * Saldo, penarikan, & pembatalannya memakai jalur yang sama dengan mitra kantin ([[SaldoMitraService]]).
 */
class MitraController extends Controller
{
    public function __construct(
        private readonly KasirRelaxService $kasir,
        private readonly RelaxService $relax,
        private readonly SaldoMitraService $saldo,
    ) {}

    private function mitra(Request $r): Mitra
    {
        return $r->attributes->get('relax_mitra');
    }

    private function pengguna(Request $r): User
    {
        return $r->attributes->get('relax_user');
    }

    public function layanan(Request $r): JsonResponse
    {
        $rows = RelaxLayanan::where('id_mitra', $this->mitra($r)->id)->where('aktif', true)->orderBy('nama')->get();

        return response()->json(['layanan' => $rows->map(fn ($l) => RelaxTampilan::layanan($l))->values()]);
    }

    public function kursi(Request $r): JsonResponse
    {
        $rows = RelaxKursi::where('id_mitra', $this->mitra($r)->id)->where('aktif', true)->orderBy('nama')->get();

        return response()->json(['kursi' => $rows->map(fn ($k) => RelaxTampilan::kursi($k))->values()]);
    }

    // ---- Kelola layanan & harga oleh mitra sendiri (tab Layanan FE Relax) ----

    public function semuaLayanan(Request $r): JsonResponse
    {
        $rows = RelaxLayanan::where('id_mitra', $this->mitra($r)->id)->orderByDesc('aktif')->orderBy('nama')->get();

        return response()->json(['layanan' => $rows->map(fn ($l) => RelaxTampilan::layanan($l))->values()]);
    }

    /** @return array{nama:string, durasi_menit:int, harga:string, aktif:?bool} */
    private function dataLayanan(Request $r): array
    {
        $d = $r->validate([
            'nama' => ['required', 'string', 'max:100'],
            'durasi_menit' => ['required', 'integer', 'min:1', 'max:600'],
            'harga' => ['required', 'numeric', 'gt:0', 'max:100000000'],
            'aktif' => ['nullable', 'boolean'],
        ]);

        return [
            'nama' => $d['nama'], 'durasi_menit' => (int) $d['durasi_menit'], 'harga' => $d['harga'],
            'aktif' => $r->exists('aktif') && $d['aktif'] !== null ? (bool) $d['aktif'] : null,
        ];
    }

    public function tambahLayanan(Request $r): JsonResponse
    {
        $d = $this->dataLayanan($r);
        $l = $this->relax->simpanLayanan($this->mitra($r), [
            'nama' => $d['nama'], 'durasi_menit' => $d['durasi_menit'], 'harga' => $d['harga'], 'aktif' => $d['aktif'] ?? true,
        ]);

        return response()->json(['layanan' => RelaxTampilan::layanan($l)], 201);
    }

    public function ubahLayanan(Request $r, int $id): JsonResponse
    {
        $l = RelaxLayanan::where('id_mitra', $this->mitra($r)->id)->findOrFail($id);
        $d = $this->dataLayanan($r);
        $l = $this->relax->simpanLayanan($this->mitra($r), [
            'nama' => $d['nama'], 'durasi_menit' => $d['durasi_menit'], 'harga' => $d['harga'], 'aktif' => $d['aktif'] ?? $l->aktif,
        ], $l);

        return response()->json(['layanan' => RelaxTampilan::layanan($l)]);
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
        $s = $this->kasir->mulai($this->mitra($r), $this->pengguna($r)->id_pengguna, (int) $d['id_layanan'], (int) $d['id_kursi'],
            $d['uid'], $d['pin'] ?? null, $d['kunci'] ?? null);

        return response()->json(['sesi' => RelaxTampilan::sesi($s)], 201);
    }

    private function sesiMilik(Request $r, int $id): RelaxSesi
    {
        return RelaxSesi::whereHas('penjualan', fn ($q) => $q->where('id_mitra', $this->mitra($r)->id))->findOrFail($id);
    }

    public function cekSesi(Request $r, int $id): JsonResponse
    {
        return response()->json(['sesi' => RelaxTampilan::sesi($this->kasir->pastikan($this->sesiMilik($r, $id)))]);
    }

    public function hentikanSesi(Request $r, int $id): JsonResponse
    {
        $s = $this->kasir->hentikan($this->mitra($r), $id, $this->pengguna($r)->id_pengguna);

        return response()->json(['sesi' => RelaxTampilan::sesi($s)]);
    }

    public function batalSesi(Request $r, int $id): JsonResponse
    {
        $d = $r->validate(['alasan' => ['required', 'string', 'max:255']]);
        $s = $this->kasir->batal($this->mitra($r), $id, $d['alasan'], $this->pengguna($r)->id_pengguna);

        return response()->json(['sesi' => RelaxTampilan::sesi($s)]);
    }

    public function riwayat(Request $r): JsonResponse
    {
        $d = $r->validate(['dari' => ['nullable', 'date_format:Y-m-d'], 'sampai' => ['nullable', 'date_format:Y-m-d']]);
        $rows = $this->kasir->riwayat($this->mitra($r), $d['dari'] ?? null, $d['sampai'] ?? null);

        return response()->json(['sesi' => RelaxTampilan::sesiKoleksi($rows)]);
    }

    public function laporan(Request $r): JsonResponse
    {
        $d = $r->validate(['dari' => ['nullable', 'date_format:Y-m-d'], 'sampai' => ['nullable', 'date_format:Y-m-d']]);
        $dari = $d['dari'] ?? now()->startOfMonth()->toDateString();
        $sampai = $d['sampai'] ?? now()->toDateString();
        $lap = $this->kasir->laporan($this->mitra($r), $dari, $sampai);

        return response()->json([
            'dari' => $dari, 'sampai' => $sampai,
            'total' => $lap['total'], 'jumlah' => $lap['jumlah'], 'batal' => $lap['batal'], 'nilai_batal' => $lap['nilai_batal'],
            'per_hari' => $lap['per_hari'], 'per_layanan' => $lap['per_layanan'],
            'transaksi' => RelaxTampilan::sesiKoleksi($lap['transaksi']),
        ]);
    }

    public function saldo(Request $r): JsonResponse
    {
        $mitra = $this->mitra($r);
        $kabar = Notification::where('id_pengguna', $this->pengguna($r)->id_pengguna)
            ->where('jenis', KabarKantin::KABAR_PENARIKAN)->where('dibaca', false)->orderByDesc('id')->get();
        if ($kabar->isNotEmpty()) {
            Notification::whereIn('id', $kabar->pluck('id'))->update(['dibaca' => true]);
        }
        $rows = PenarikanMitra::where('id_mitra', $mitra->id)->orderByDesc('id')->limit(50)->get();

        return response()->json([
            'saldo' => RelaxTampilan::saldo($this->saldo->saldo($mitra->id)),
            'penarikan' => $rows->map(fn ($p) => RelaxTampilan::penarikan($p))->values(),
            'kabar' => $kabar->map(fn ($n) => ['judul' => $n->judul, 'pesan' => $n->pesan])->values(),
            'rekening' => ['bank_nama' => $mitra->bank_nama, 'bank_rekening' => $mitra->bank_rekening, 'bank_atas_nama' => $mitra->bank_atas_nama],
        ]);
    }

    public function ajukanTarik(Request $r): JsonResponse
    {
        $d = $r->validate(['nominal' => ['required', 'numeric', 'gt:0', 'max:100000000'], 'catatan' => ['nullable', 'string', 'max:255']]);
        $p = $this->saldo->ajukan($this->mitra($r), $d['nominal'], $d['catatan'] ?? null, $this->pengguna($r)->id_pengguna);

        return response()->json(['penarikan' => RelaxTampilan::penarikan($p)], 201);
    }

    public function batalTarik(Request $r, int $id): JsonResponse
    {
        $p = $this->saldo->batalkan($this->mitra($r), $id);

        return response()->json(['penarikan' => RelaxTampilan::penarikan($p)]);
    }

    public function buktiTarik(Request $r, int $id): StreamedResponse
    {
        $p = PenarikanMitra::where('id_mitra', $this->mitra($r)->id)->findOrFail($id);
        abort_unless($p->bukti_path && Storage::disk('local')->exists($p->bukti_path), 404);

        return Unggahan::sajikan('local', $p->bukti_path, $p->bukti_nama);
    }

    public function kodeKiosk(Request $r): JsonResponse
    {
        $d = $r->validate(['nama' => ['nullable', 'string', 'max:100']]);
        $h = $this->relax->buatKodeKiosk($this->mitra($r), $d['nama'] ?? null, $this->pengguna($r)->id_pengguna);

        return response()->json([
            'perangkat' => ['id' => $h['perangkat']->id, 'nama' => $h['perangkat']->nama],
            'kode' => $h['kode'], 'kedaluwarsa' => $h['kedaluwarsa']->toIso8601String(), 'menit' => RelaxService::MENIT_KODE_KIOSK,
        ], 201);
    }

    public function perangkat(Request $r): JsonResponse
    {
        $rows = RelaxPerangkat::where('id_mitra', $this->mitra($r)->id)->orderByDesc('id')->get();

        return response()->json(['perangkat' => $rows->map(fn ($p) => RelaxTampilan::perangkat($p))->values()]);
    }

    public function cabutPerangkat(Request $r, int $id): JsonResponse
    {
        $this->relax->cabutPerangkat($this->mitra($r), $id);

        return response()->json(['ok' => true]);
    }
}
