<?php

namespace App\Http\Controllers\Hrd;

use App\Exceptions\AppException;
use App\Http\Controllers\Controller;
use App\Models\Hrd\KirimanSlip;
use App\Models\Hrd\PaketGaji;
use App\Models\Karyawan;
use App\Services\Hrd\EmailSlip;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Slip gaji lewat email terverifikasi (HRD Fase 8b) — lihat App\Services\Hrd\EmailSlip. */
class SlipEmailController extends Controller
{
    // ── Publik (karyawan, tanpa akun) ────────────────────────────────────

    public function form(string $token): View
    {
        abort_unless(config('hrd.aktif'), 404);

        return view('hrd.slip-email.verifikasi', ['token' => $token, 'tautan' => EmailSlip::cariTautan($token),
            'selesai' => session('slip_email_selesai')]);
    }

    public function simpan(Request $request, string $token): RedirectResponse
    {
        abort_unless(config('hrd.aktif'), 404);
        $data = $request->validate(['sandi' => ['required', 'string', 'min:'.EmailSlip::SANDI_MIN, 'max:32', 'confirmed']], [
            'sandi.min' => 'Sandi minimal '.EmailSlip::SANDI_MIN.' karakter.',
            'sandi.confirmed' => 'Ulangan sandi tidak sama.',
        ]);
        try {
            $k = EmailSlip::verifikasi($token, $data['sandi']);
        } catch (AppException $e) {
            return back()->withErrors(['sandi' => $e->getMessage()]);
        }

        return redirect()->route('slip_email.verifikasi', $token)->with('slip_email_selesai', $k->nama);
    }

    // ── HRD (brankas) ────────────────────────────────────────────────────

    public function kirimVerifikasi(Request $request, string $kode): RedirectResponse
    {
        try {
            $ke = EmailSlip::kirimVerifikasi(Karyawan::findOrFail($kode), $request->user());
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'Email verifikasi gagal dikirim: '.$e->getMessage());
        }

        return back()->with('status', "Tautan verifikasi dikirim ke {$ke}. Berlaku ".EmailSlip::BERLAKU_HARI.' hari.');
    }

    public function index(int $id): View
    {
        $paket = PaketGaji::findOrFail($id);

        return view('hrd.slip-email.index', [
            'paket' => $paket,
            'daftar' => EmailSlip::daftar($paket),
            'riwayat' => KirimanSlip::with('pengirim')->whereIn('id_slip', $paket->slip()->pluck('id'))->orderByDesc('id')->limit(200)->get(),
        ]);
    }

    /** Satu langkah kirim (dipanggil berulang oleh layar sampai sisa = 0). */
    public function kirim(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['ulang' => ['boolean'], 'sudah' => ['array'], 'sudah.*' => ['integer']]);
        try {
            return response()->json(EmailSlip::kirimLangkah(PaketGaji::findOrFail($id), $request->user(),
                (bool) ($data['ulang'] ?? false), array_map('intval', $data['sudah'] ?? [])));
        } catch (AppException $e) {
            return response()->json(['pesan' => $e->getMessage()], 422);
        }
    }
}
