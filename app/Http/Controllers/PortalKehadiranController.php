<?php

namespace App\Http\Controllers;

use App\Models\AbsensiAsrama;
use App\Models\Santri;
use App\Services\Modules\AbsensiAsramaService;
use App\Services\PortalWali\SesiWali;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/** Menu KEHADIRAN ASRAMA di portal wali (4 Nov 2026) — dari kiriman ISE; ringkasan 7/30 hari & riwayat per hari. */
class PortalKehadiranController extends Controller
{
    public function index(Request $request, AbsensiAsramaService $svc): View|\Illuminate\Http\RedirectResponse
    {
        // Saat menu dari API Histori ISE menyala, halaman lama (juga tujuan kabar "tidak hadir") pindah ke Absensi → Asrama.
        if (\App\Services\PortalWali\HistoriIse::aktifUntuk(SesiWali::wali())) {
            return redirect()->route('portal.absensi', array_filter(['tab' => 'asrama', 'anak' => $request->query('anak')]));
        }
        // Hanya anak di jenjang berasrama (bukan SDTQ) — keputusan user 17 Des 2026.
        $anak = \App\Services\PortalWali\AnakBerasrama::saring(Santri::where('id_wali', SesiWali::wali()->id)->where('status', 'aktif')
            ->orderBy('nama')->get(['id', 'nama', 'id_wali', 'status', 'kode_jenjang']), 'kehadiran');
        $pilih = $anak->firstWhere('id', (int) $request->query('anak')) ?? $anak->first();
        $tanggal = rescue(fn () => Carbon::createFromFormat('Y-m-d', (string) $request->query('tanggal'), 'Asia/Jakarta'), null, false)
            ?? now('Asia/Jakarta');
        // Kolom waktu tersimpan dalam WIB (config app.timezone) — jangan diubah ke UTC, absen malam jatuh ke hari berikutnya.
        $awal = $tanggal->copy()->startOfDay();
        $akhir = $tanggal->copy()->endOfDay();
        $hariIni = now('Asia/Jakarta');

        return view('portal.kehadiran', [
            'anak' => $anak, 'pilih' => $pilih, 'tanggal' => $tanggal,
            'harian' => $pilih ? AbsensiAsrama::where('id_santri', $pilih->id)->whereBetween('waktu', [$awal, $akhir])->orderBy('waktu')->get() : collect(),
            'izin' => $pilih ? AbsensiAsramaService::izinDalam($pilih->id, $awal, $akhir) : collect(),
            'ringkas7' => $pilih ? $svc->ringkasan($pilih, $hariIni->copy()->subDays(6)->startOfDay(), $hariIni->copy()->endOfDay()) : collect(),
            'ringkas30' => $pilih ? $svc->ringkasan($pilih, $hariIni->copy()->subDays(29)->startOfDay(), $hariIni->copy()->endOfDay()) : collect(),
        ]);
    }
}
