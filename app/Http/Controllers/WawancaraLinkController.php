<?php

namespace App\Http\Controllers;

use App\Exceptions\AppException;
use App\Models\SesiWawancara;
use App\Services\Ppsb\Wawancara;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Halaman pewawancara (TANPA login ERP) — dibuka dari QR di layar PPSB. Terikat ke HP pertama yang memindai
 * lewat cookie acak; HP lain ditolak. Di luar grup auth & di luar /wali.
 */
class WawancaraLinkController extends Controller
{
    /** Halaman ketik kode masuk 6 digit (laptop / perangkat tanpa kamera). */
    public function masuk(): Response
    {
        return $this->tanpaJejak(response()->view('wawancara.masuk'));
    }

    public function tukar(Request $request, Wawancara $svc): RedirectResponse
    {
        $kode = $svc->tukarKodeMasuk((string) $request->input('kode', ''));
        if ($kode === null) {
            return redirect()->route('wawancara_link.masuk')
                ->with('error', 'Kode salah, sudah kedaluwarsa, atau sudah dipakai. Minta petugas PPSB membuka layar QR lagi untuk kode baru.');
        }

        return redirect()->route('wawancara_link.form', $kode);
    }

    public function form(Request $request, string $kode, Wawancara $svc): Response
    {
        $sesi = $svc->kenali($kode);
        if ($alasan = Wawancara::alasanTertutup($sesi)) {
            return $this->tertutup($alasan);
        }
        try {
            $cookieBaru = $svc->ikatPerangkat($sesi, $request->cookie($this->namaCookie($sesi)));
        } catch (AppException $e) {
            return $this->tertutup($e->getMessage(), 403);
        }
        $sesi->load(['template.bagian.pertanyaan', 'jawaban', 'santri.jenjang']);
        $respon = response()->view('wawancara.link', ['sesi' => $sesi, 'kode' => $kode, 'jawaban' => $sesi->jawaban->keyBy('id_pertanyaan')]);
        if ($cookieBaru) {
            $respon->withCookie($this->cookie($sesi, $cookieBaru));
        }

        return $this->tanpaJejak($respon);
    }

    public function simpan(Request $request, string $kode, Wawancara $svc): RedirectResponse|Response
    {
        $sesi = $svc->kenali($kode);
        if ($alasan = Wawancara::alasanTertutup($sesi)) {
            return $this->tertutup($alasan);
        }
        try {
            // Bila sesi justru terikat lewat kiriman ini, cookie-nya wajib ikut dikirim — dulu dibuang, sehingga
            // perangkat itu sendiri tertolak pada kiriman berikutnya (audit PPSB 22 Des 2026).
            $cookieBaru = $svc->ikatPerangkat($sesi, $request->cookie($this->namaCookie($sesi)));
        } catch (AppException $e) {
            return $this->tertutup($e->getMessage(), 403);
        }
        if ($cookieBaru !== null) {
            \Illuminate\Support\Facades\Cookie::queue($this->cookie($sesi, $cookieBaru));
        }
        $data = $request->validate([
            'j' => ['nullable', 'array'], 'j.*' => ['array'],
            'j.*.jawaban' => ['nullable', 'string', 'max:2000'], 'j.*.tindak_lanjut' => ['nullable', 'string', 'max:2000'],
            'j.*.keterangan' => ['nullable', 'string', 'max:2000'],
            'rekomendasi' => ['nullable', 'string'], 'catatan_hasil' => ['nullable', 'string', 'max:5000'],
        ]);
        $isian = $data['j'] ?? [];
        try {
            if ($request->input('aksi') === 'selesai') {
                $svc->selesaikan($sesi, $isian, $data['rekomendasi'] ?? null, $data['catatan_hasil'] ?? null);

                return $this->tertutup('Terima kasih. Hasil wawancara '.$sesi->santri?->nama.' sudah tersimpan dan link ini kini terkunci.', 200, true);
            }
            $svc->simpanJawaban($sesi, $isian);
            $sesi->update(['rekomendasi' => array_key_exists((string) ($data['rekomendasi'] ?? ''), SesiWawancara::REKOMENDASI) ? $data['rekomendasi'] : $sesi->rekomendasi,
                'catatan_hasil' => trim((string) ($data['catatan_hasil'] ?? '')) ?: null]);
        } catch (AppException $e) {
            // selesaikan() menyimpan isian lebih dulu, jadi soal wajib yang terlewat tak menghilangkan jawaban lain.
            return redirect()->route('wawancara_link.form', $kode)->with('error', $e->getMessage());
        }

        return redirect()->route('wawancara_link.form', $kode)->with('status', 'Draf tersimpan '.now()->format('H:i').'.');
    }

    private function namaCookie(SesiWawancara $sesi): string
    {
        return 'wawancara_hp_'.$sesi->id;
    }

    private function cookie(SesiWawancara $sesi, string $nilai): Cookie
    {
        $menit = max(1, (int) now()->diffInMinutes($sesi->berlaku_sampai));

        return cookie($this->namaCookie($sesi), $nilai, $menit, null, null, null, true, false, 'lax');
    }

    private function tertutup(string $pesan, int $status = 200, bool $berhasil = false): Response
    {
        return $this->tanpaJejak(response()->view('wawancara.link-tertutup', ['pesan' => $pesan, 'berhasil' => $berhasil], $status === 200 && ! $berhasil ? 410 : $status));
    }

    private function tanpaJejak(Response $r): Response
    {
        return $r->header('X-Robots-Tag', 'noindex, nofollow')->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
    }
}
