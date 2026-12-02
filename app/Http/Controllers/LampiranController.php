<?php

namespace App\Http\Controllers;

use App\Exceptions\AppException;
use App\Models\LampiranDokumen;
use App\Services\Modules\LampiranService;
use App\Support\Akses;
use App\Support\SumberLampiran;
use App\Support\Unggahan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * LAMPIRAN DOKUMEN — satu layar untuk semua sumber yang boleh dilampiri
 * (pengajuan pembayaran, uang muka operasional, penyelesaian uang muka).
 *
 * Hak aksesnya TIDAK bisa dipasang lewat middleware `hakakses:` seperti rute
 * lain: modul yang menggerbangi bergantung pada `{jenis}` di URL-nya. Karena itu
 * pemeriksaannya di sini, lewat Akses::boleh() dengan modul yang disebut
 * [[SumberLampiran]] — hak `lihat` untuk membuka & mengunduh, `buat` untuk
 * melampirkan, `hapus` untuk membuang. Tak ada modul hak akses baru: yang sudah
 * boleh membuat pengajuan otomatis boleh melampirkan berkasnya.
 */
class LampiranController extends Controller
{
    public function __construct(private readonly LampiranService $service) {}

    /** Daftar lampiran sebuah dokumen + form unggah. */
    public function index(Request $request, string $jenis, string $id): View
    {
        $dokumen = $this->dokumen($jenis, $id, 'lihat');
        $urlKembali = self::kembaliAman($request->query('kembali'), SumberLampiran::urlKembali($jenis, $id));
        $grup = SumberLampiran::sehalaman($jenis);

        return view('lampiran.index', [
            'idDokumen' => $id,
            'judul' => $grup['judul'],
            'nomor' => SumberLampiran::nomor($jenis, $dokumen),
            'status' => $dokumen->status,
            'terbuka' => SumberLampiran::terbuka($jenis, $dokumen),
            // Satu bagian per jenis dalam grupnya (2 Des 2026: kedua surat Kebijakan Khusus di satu halaman).
            'bagian' => array_map(fn ($j) => [
                'jenis' => $j, 'label' => SumberLampiran::label($j), 'rows' => $this->service->daftar($j, $id),
                'bolehUnggah' => Akses::boleh(SumberLampiran::modul($j), 'buat'),
                'bolehHapus' => Akses::boleh(SumberLampiran::modul($j), 'hapus'),
            ], $grup['jenis']),
            'urlKembali' => $urlKembali,
            // Dibawa formulir unggah/hapus supaya tombol Kembali tetap ke daftar yang tersaring.
            'kembali' => $urlKembali !== SumberLampiran::urlKembali($jenis, $id) ? $urlKembali : null,
            'maksLabel' => Unggahan::maksLabel(),
        ]);
    }

    public function store(Request $request, string $jenis, string $id): RedirectResponse
    {
        $this->dokumen($jenis, $id, 'buat');

        $request->validate([
            'berkas' => Unggahan::aturan(),
            'keterangan' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $this->service->unggah(
                $jenis, $id, $request->file('berkas'),
                $request->user()->id_pengguna, $request->input('keterangan'),
            );
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->to(self::kembaliKeHalaman($jenis, $id, $request->input('kembali')))
            ->with('status', SumberLampiran::label($jenis).' berhasil diunggah.');
    }

    public function destroy(Request $request, int $lampiran): RedirectResponse
    {
        $row = LampiranDokumen::findOrFail($lampiran);
        $this->pastikanBoleh($row->jenis_dokumen, 'hapus');

        try {
            $this->service->hapus($lampiran);
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->to(self::kembaliKeHalaman($row->jenis_dokumen, (string) $row->id_dokumen, $request->input('kembali')))
            ->with('status', 'Lampiran dihapus.');
    }

    /** Halaman lampiran sesudah unggah/hapus; halaman berisi beberapa bagian digulir ke bagian yang baru disentuh. */
    private static function kembaliKeHalaman(string $jenis, string $id, mixed $kembali): string
    {
        $url = route('lampiran.index', array_filter([$jenis, $id, 'kembali' => $kembali]));

        return count(SumberLampiran::sehalaman($jenis)['jenis']) > 1 ? $url.'#'.$jenis : $url;
    }

    /**
     * Alamat Kembali yang dibawa dari daftar asal (9 Nov 2026: saringan Kebijakan Khusus hilang sesudah unggah).
     * Hanya diterima bila menunjuk HALAMAN YANG SAMA dengan bawaannya — hanya query string-nya yang boleh beda —
     * supaya parameter ini tak bisa dipakai mengalihkan ke situs lain.
     */
    private static function kembaliAman(mixed $kembali, string $bawaan): string
    {
        if (! is_string($kembali) || $kembali === '') {
            return $bawaan;
        }
        $k = parse_url($kembali);
        $b = parse_url($bawaan);
        if ($k === false || ($k['path'] ?? '') !== ($b['path'] ?? '') || (isset($k['host']) && $k['host'] !== ($b['host'] ?? null))) {
            return $bawaan;
        }

        return isset($k['query']) ? strtok($bawaan, '?').'?'.$k['query'] : $bawaan;
    }

    /** Paksa unduh. */
    public function unduh(int $lampiran): StreamedResponse
    {
        $row = $this->berkasTerbaca($lampiran);

        return \Illuminate\Support\Facades\Storage::disk($row->disk ?: 'local')
            ->download($row->path, $row->nama_asli);
    }

    /**
     * Sajikan INLINE untuk pratinjau di dalam aplikasi (PDF.js & <img>).
     * Beda dari unduh() yang memaksa berkasnya turun ke komputer.
     */
    public function berkas(int $lampiran): StreamedResponse
    {
        $row = $this->berkasTerbaca($lampiran);

        return \App\Support\Unggahan::sajikan($row->disk ?: 'local', $row->path, $row->nama_asli);
    }

    /** Lampiran yang berkasnya benar-benar masih ada, sesudah hak aksesnya lolos. */
    private function berkasTerbaca(int $lampiran): LampiranDokumen
    {
        $row = LampiranDokumen::findOrFail($lampiran);
        $this->pastikanBoleh($row->jenis_dokumen, 'lihat');

        // Berkas bisa hilang tanpa barisnya ikut hilang — di server tanpa disk
        // permanen (Render paket gratis) itu terjadi tiap kali server restart.
        abort_unless(
            \Illuminate\Support\Facades\Storage::disk($row->disk ?: 'local')->exists($row->path),
            404,
            'Berkas lampiran ini sudah tidak ada di penyimpanan.',
        );

        return $row;
    }

    /** Dokumen induk yang ada & boleh disentuh pembacanya. */
    private function dokumen(string $jenis, string $id, string $aksi): \Illuminate\Database\Eloquent\Model
    {
        $this->pastikanBoleh($jenis, $aksi);

        $dokumen = SumberLampiran::dokumen($jenis, $id);
        abort_unless($dokumen !== null, 404, SumberLampiran::label($jenis).' tidak ditemukan.');

        return $dokumen;
    }

    private function pastikanBoleh(string $jenis, string $aksi): void
    {
        abort_unless(SumberLampiran::dikenal($jenis), 404, 'Jenis dokumen tidak dikenal.');
        abort_unless(Akses::boleh(SumberLampiran::modul($jenis), $aksi), 403);
    }
}
