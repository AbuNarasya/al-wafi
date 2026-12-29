<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\AppException;
use App\Http\Controllers\Controller;
use App\Models\PenangguhanKartu;
use App\Models\Santri;
use App\Models\Wali;
use App\Services\Modules\AbsensiAsramaService;
use App\Services\Modules\PenangguhanKartuService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;

/** Penerima kiriman ISE — spesifikasi: docs/integrasi-ise-absensi.md. */
class IseController extends Controller
{
    public function absensiAsrama(Request $request, AbsensiAsramaService $svc): JsonResponse
    {
        $data = $request->input('data');
        if (! is_array($data) || $data === [] || ! array_is_list($data)) {
            return response()->json(['message' => '`data` wajib berupa daftar (array) catatan absen.'], 422);
        }
        if (count($data) > AbsensiAsramaService::MAKS_PER_KIRIMAN) {
            return response()->json(['message' => 'Paling banyak '.AbsensiAsramaService::MAKS_PER_KIRIMAN.' catatan per kiriman.'], 413);
        }

        return response()->json($svc->terima($data, $request->ip()));
    }

    /**
     * Laporan SPAM TAP dari ISE (9 Des 2026; aturan spam dijalankan ISE) → kartu santri ditangguhkan selama lama
     * bawaan ERP. `id` = nomor kejadian di ISE: kiriman ulang dengan `id` sama tak membuat penangguhan ganda.
     * Santri yang masih ditangguhkan TIDAK diperpanjang. Spesifikasi: docs/integrasi-ise-penangguhan-kartu.md.
     */
    public function tangguhkanKartu(Request $request, PenangguhanKartuService $svc): JsonResponse
    {
        $v = Validator::make($request->all(), [
            'id' => ['required', 'string', 'max:100'],
            'id_erp' => ['nullable', 'integer'],
            'nis' => ['nullable', 'string', 'max:50'],
            'alasan' => ['nullable', 'string', 'max:400'],
            'waktu' => ['nullable', 'date'],
        ]);
        if ($v->fails()) {
            return response()->json(['message' => $v->errors()->first()], 422);
        }
        $d = $v->validated();
        $santri = ! empty($d['id_erp']) ? Santri::find((int) $d['id_erp']) : null;
        $santri ??= ($nis = trim((string) ($d['nis'] ?? ''))) !== '' ? Santri::where('nis', $nis)->first() : null;
        if (! $santri) {
            return response()->json(['message' => 'Santri tidak ditemukan (id_erp / nis).'], 404);
        }
        $waktu = ! empty($d['waktu']) ? ' '.Carbon::parse($d['waktu'])->timezone(config('app.timezone'))->format('d/m H.i') : '';
        $alasan = 'Spam tap absensi (ISE)'.$waktu.(! empty($d['alasan']) ? ' — '.trim($d['alasan']) : '');
        try {
            [$p, $baru] = $svc->tangguhkan($santri, $alasan, 'ise', null, refIse: $d['id']);
        } catch (AppException $e) {
            return response()->json(['message' => $e->getMessage()], $e->status);
        }

        return response()->json([
            'status' => $baru ? 'ditangguhkan' : 'sudah_ditangguhkan',
            'id_penangguhan' => $p->id, 'id_erp' => $santri->id, 'nama' => $santri->nama,
            'mulai' => $p->mulai->toIso8601String(), 'sampai' => $p->sampai->toIso8601String(),
        ], $baru ? 201 : 200);
    }

    /** Santri yang pernah/masih bersekolah: saldo dompet lama bisa masih milik keluarga alumni atau santri keluar. */
    private const STATUS_WALSAN = ['aktif', 'alumni', 'keluar'];

    /**
     * Daftar wali santri untuk pencocokan saldo dompet wali MyWafi → ERP (keputusan user 29 Des 2026).
     * SENGAJA hanya id, nama wali, dan anaknya — jangan menambah HP, email, atau data lain tanpa keputusan user.
     * Satu wali = satu keluarga. Spesifikasi: docs/integrasi-ise-walsan.md.
     */
    public function walsan(Request $request): JsonResponse
    {
        $v = Validator::make($request->query(), [
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ]);
        if ($v->fails()) {
            return response()->json(['message' => $v->errors()->first()], 422);
        }
        $anak = fn ($q) => $q->whereIn('status', self::STATUS_WALSAN);
        $hal = Wali::query()->select('id', 'nama')->whereHas('santri', $anak)
            ->with(['santri' => fn ($q) => $anak($q)->select('id', 'id_wali', 'nis', 'nama')->orderBy('id')])
            ->orderBy('id')->paginate((int) ($v->validated()['per_page'] ?? 100));

        return response()->json([
            'data' => $hal->getCollection()->map(fn (Wali $w) => [
                'id_wali' => $w->id,
                'nama' => $w->nama,
                'anak' => $w->santri->map(fn (Santri $s) => ['id_erp' => $s->id, 'nis' => $s->nis, 'nama' => $s->nama])->values(),
            ])->values(),
            'meta' => ['current_page' => $hal->currentPage(), 'per_page' => $hal->perPage(),
                'total' => $hal->total(), 'last_page' => $hal->lastPage()],
        ]);
    }

    /** Daftar penangguhan yang sedang berlaku — untuk ISE bila kelak mesin absen ikut menolak kartu yang ditangguhkan. */
    public function penangguhanKartu(): JsonResponse
    {
        return response()->json([
            'berlaku_untuk_absensi' => PenangguhanKartuService::diblokir('absensi'),
            'data' => PenangguhanKartu::with('santri:id,nis,nama')->berlaku()->orderBy('sampai')->get()
                ->map(fn ($p) => ['id_erp' => $p->id_santri, 'nis' => $p->santri?->nis, 'nama' => $p->santri?->nama,
                    'mulai' => $p->mulai->toIso8601String(), 'sampai' => $p->sampai->toIso8601String()])->values(),
        ]);
    }
}
