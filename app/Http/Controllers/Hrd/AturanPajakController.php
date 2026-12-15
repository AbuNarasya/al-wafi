<?php

namespace App\Http\Controllers\Hrd;

use App\Exceptions\AppException;
use App\Http\Controllers\Controller;
use App\Models\Hrd\AturanPph21;
use App\Services\Hrd\Pph21;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Aturan PPh 21 berlaku-mulai (HRD Fase 4). TERBUKA — peraturan publik, hak biasa `hrd-aturan-pajak`.
 * Mengubah aturan = membuat versi baru dengan tanggal berlaku; versi lama tetap dipakai untuk masa lalu.
 */
class AturanPajakController extends Controller
{
    public const TABEL = ['A' => 'TER bulanan kategori A', 'B' => 'TER bulanan kategori B', 'C' => 'TER bulanan kategori C', 'harian' => 'TER harian'];

    public function index(Request $request): View
    {
        $semua = AturanPph21::with('pengubah')->orderByDesc('berlaku_mulai')->get();
        $pilih = $request->filled('id') ? $semua->firstWhere('id', (int) $request->query('id')) : null;

        return view('hrd.aturan-pajak.index', [
            'semua' => $semua,
            'aturan' => $pilih ?? AturanPph21::pada(now()) ?? $semua->first(),
        ]);
    }

    public function create(Request $request): View
    {
        $dasar = AturanPph21::find((int) $request->query('dari')) ?? AturanPph21::orderByDesc('berlaku_mulai')->first();

        return view('hrd.aturan-pajak.form', ['dasar' => $dasar]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'berlaku_mulai' => ['required', 'date'],
            'ptkp_dasar' => ['required', 'regex:/^\d{1,12}$/'],
            'ptkp_kawin' => ['required', 'regex:/^\d{1,12}$/'],
            'ptkp_tanggungan' => ['required', 'regex:/^\d{1,12}$/'],
            'maks_tanggungan' => ['required', 'integer', 'min:0', 'max:10'],
            'biaya_jabatan_persen' => ['required', 'string', 'max:6'],
            'biaya_jabatan_maks_bulan' => ['required', 'regex:/^\d{1,12}$/'],
            'lapisan_pasal17' => ['required', 'string'],
            'ter' => ['required', 'array'],
            'ter.*' => ['required', 'string'],
            'dasar_hukum' => ['nullable', 'string', 'max:500'],
            'keterangan' => ['nullable', 'string', 'max:1000'],
        ]);

        $ter = [];
        foreach (array_keys(self::TABEL) as $kunci) {
            $ter[$kunci] = $this->tabel($data['ter'][$kunci] ?? '', "ter.{$kunci}", $kunci !== 'harian');
        }
        try {
            Pph21::seperseratus($data['biaya_jabatan_persen']);
        } catch (AppException $e) {
            throw ValidationException::withMessages(['biaya_jabatan_persen' => $e->getMessage()]);
        }

        $tanggal = Carbon::parse($data['berlaku_mulai'])->toDateString();
        $aturan = AturanPph21::firstOrNew(['berlaku_mulai' => $tanggal]);
        $baru = ! $aturan->exists;
        $aturan->fill([
            'ptkp_dasar' => (int) $data['ptkp_dasar'],
            'ptkp_kawin' => (int) $data['ptkp_kawin'],
            'ptkp_tanggungan' => (int) $data['ptkp_tanggungan'],
            'maks_tanggungan' => (int) $data['maks_tanggungan'],
            'biaya_jabatan_persen' => str_replace(',', '.', $data['biaya_jabatan_persen']),
            'biaya_jabatan_maks_bulan' => (int) $data['biaya_jabatan_maks_bulan'],
            'lapisan_pasal17' => $this->tabel($data['lapisan_pasal17'], 'lapisan_pasal17', true),
            'ter' => $ter,
            'dasar_hukum' => $data['dasar_hukum'] ?? null,
            'keterangan' => $data['keterangan'] ?? null,
            'diubah_oleh' => $request->user()->id_pengguna,
        ])->save();

        return redirect()->route('hrd.aturan_pajak.index', ['id' => $aturan->id])
            ->with('status', ($baru ? 'Aturan baru disimpan' : 'Aturan pada tanggal itu diperbarui').', berlaku mulai '.Carbon::parse($tanggal)->format('d/m/Y').'.');
    }

    /** Aturan tercantum sebagai teks yang bisa disalin ke textarea: satu baris "batas_atas tarif", batas "-" = tanpa batas. */
    public static function teks(array $tabel): string
    {
        return implode("\n", array_map(fn ($r) => ($r[0] === null ? '-' : $r[0]).' '.$r[1], $tabel));
    }

    /**
     * Baca textarea tabel bertingkat. Tiap baris: batas atas (angka rupiah, titik boleh; "-" = tanpa batas)
     * lalu tarif persen. Batas harus naik; tabel bertarif wajib berujung "-".
     *
     * @return list<array{0:?int,1:string}>
     */
    private function tabel(string $teks, string $kolom, bool $wajibBerujung): array
    {
        $hasil = [];
        $sebelum = -1;
        foreach (preg_split('/\R/', trim($teks)) as $i => $baris) {
            $baris = trim($baris);
            if ($baris === '') {
                continue;
            }
            $bagian = preg_split('/[\s;|]+/', str_replace('%', '', $baris));
            $salah = fn ($pesan) => throw ValidationException::withMessages([$kolom => 'Baris '.($i + 1)." (\"{$baris}\"): {$pesan}"]);
            if (count($bagian) !== 2) {
                $salah('tulis dua nilai — batas atas lalu tarif.');
            }
            [$batas, $tarif] = $bagian;
            if ($hasil !== [] && end($hasil)[0] === null) {
                $salah('ada baris sesudah baris tanpa batas.');
            }
            if ($batas === '-') {
                $batas = null;
            } else {
                $batas = preg_replace('/[.\s]/', '', $batas);
                if (! ctype_digit($batas)) {
                    $salah('batas atas harus angka rupiah atau "-".');
                }
                $batas = (int) $batas;
                if ($batas <= $sebelum) {
                    $salah('batas atas harus lebih besar dari baris sebelumnya.');
                }
                $sebelum = $batas;
            }
            try {
                Pph21::seperseratus($tarif);
            } catch (AppException $e) {
                $salah($e->getMessage());
            }
            $hasil[] = [$batas, str_replace(',', '.', $tarif)];
        }
        if ($hasil === []) {
            throw ValidationException::withMessages([$kolom => 'Tabel tidak boleh kosong.']);
        }
        if ($wajibBerujung && end($hasil)[0] !== null) {
            throw ValidationException::withMessages([$kolom => 'Baris terakhir harus "-" (tanpa batas atas).']);
        }

        return $hasil;
    }
}
