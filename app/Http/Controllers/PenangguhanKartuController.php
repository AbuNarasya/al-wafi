<?php

namespace App\Http\Controllers;

use App\Exceptions\AppException;
use App\Models\PenangguhanKartu;
use App\Models\Santri;
use App\Services\Modules\PenangguhanKartuService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Tindakan staf atas penangguhan kartu santri (hak kartu-santri ubah): tangguhkan, ubah lama, cabut, pengaturan.
 * Daftarnya tampil di tab "Penangguhan" layar Kartu Santri ([[KartuSantriController]]). Logika: [[PenangguhanKartuService]].
 */
class PenangguhanKartuController extends Controller
{
    public function __construct(private readonly PenangguhanKartuService $svc) {}

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'id_santri' => ['required', 'integer', 'exists:santri,id'],
            'alasan' => ['required', 'string', 'max:500'],
        ] + $this->aturanLama());
        $santri = Santri::findOrFail((int) $d['id_santri']);
        [$jam, $sampai] = $this->lama($d);
        try {
            [$p] = $this->svc->tangguhkan($santri, $d['alasan'], 'staf', $request->user()->id_pengguna, $jam, $sampai);
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('status', "Kartu {$santri->nama} ditangguhkan sampai ".PenangguhanKartuService::waktu($p->sampai).'.');
    }

    public function ubah(Request $request, PenangguhanKartu $penangguhan): RedirectResponse
    {
        $d = $request->validate(['alasan' => ['required', 'string', 'max:500']] + $this->aturanLama());
        [$jam, $sampai] = $this->lama($d);
        try {
            $this->svc->ubahSampai($penangguhan, $jam, $sampai, $d['alasan'], $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', "Penangguhan {$penangguhan->santri?->nama} kini berakhir ".PenangguhanKartuService::waktu($penangguhan->sampai).'.');
    }

    public function cabut(Request $request, PenangguhanKartu $penangguhan): RedirectResponse
    {
        $d = $request->validate(['alasan' => ['required', 'string', 'max:500']]);
        try {
            $this->svc->cabut($penangguhan, $d['alasan'], $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', "Penangguhan kartu {$penangguhan->santri?->nama} dicabut — kartunya bisa dipakai lagi.");
    }

    public function pengaturan(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'blokir' => ['nullable', 'array'], 'blokir.*' => ['string', 'in:'.implode(',', array_keys(PenangguhanKartuService::PEMAKAIAN))],
            'durasi_bawaan_jam' => ['required', 'integer', 'min:1', 'max:'.PenangguhanKartuService::MAKS_JAM],
        ]);
        try {
            $this->svc->simpanPengaturan($d['blokir'] ?? [], (int) $d['durasi_bawaan_jam'], $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Pengaturan penangguhan kartu disimpan.');
    }

    /** `jam` = pilihan cepat / jumlah jam; `jam=lain` → `sampai` (tanggal & jam berakhir) wajib. */
    private function aturanLama(): array
    {
        return [
            'jam' => ['required', 'string', 'regex:/^(lain|\d{1,4})$/'],
            'sampai' => ['nullable', 'required_if:jam,lain', 'date'],
        ];
    }

    /** @return array{0: ?int, 1: ?Carbon} [jam, sampai] */
    private function lama(array $d): array
    {
        return $d['jam'] === 'lain'
            ? [null, Carbon::parse($d['sampai'], config('app.timezone'))]
            : [(int) $d['jam'], null];
    }
}
