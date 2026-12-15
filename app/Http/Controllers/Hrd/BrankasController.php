<?php

namespace App\Http\Controllers\Hrd;

use App\Http\Controllers\Controller;
use App\Models\Hrd\LogAkses;
use App\Models\Hrd\PemegangKunci;
use App\Services\Hrd\BrankasHrd;
use App\Support\Instans;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Layar Brankas Gaji HRD (Fase 1): menyiapkan brankas, mendaftar sebagai anggota, mengajukan izin
 * pemeliharaan (IT), membuka/mengunci, menyetujui/menolak/mencabut pemegang, ganti sandi, pemulihan
 * dengan kode cadangan, dan log akses. Semua aturan kriptografinya di App\Services\Hrd\BrankasHrd.
 */
class BrankasController extends Controller
{
    public function index(Request $request): View
    {
        $user = $this->pastikanBoleh($request);
        $anggota = BrankasHrd::anggotaTerbuka();
        // Tautan "buka brankas" dari layar lain membawa ?kembali=/jalur → kembali ke sana setelah dibuka.
        $kembali = (string) $request->query('kembali', '');
        if (str_starts_with($kembali, '/') && ! str_starts_with($kembali, '//') && ! str_contains($kembali, '\\')) {
            session(['hrd_tujuan' => $kembali]);
        }

        return view('hrd.brankas.index', [
            'ada' => BrankasHrd::ada(),
            'hakEksplisit' => BrankasHrd::hakEksplisit($user),
            'pegangan' => BrankasHrd::pegangan($user),
            'terbuka' => BrankasHrd::terbuka(),
            'pemegangSesi' => BrankasHrd::pemegangSesi(),
            'anggota' => $anggota,
            'daftarPemegang' => $anggota
                ? PemegangKunci::with(['pengguna', 'pemutus'])->orderByRaw("CASE status WHEN 'menunggu' THEN 0 WHEN 'aktif' THEN 1 ELSE 2 END")->latest('id')->limit(100)->get()
                : collect(),
            'log' => $anggota ? LogAkses::with('pengguna')->latest('id')->limit(100)->get() : collect(),
            'menitDiam' => BrankasHrd::MENIT_DIAM,
            'sandiMin' => BrankasHrd::SANDI_MIN,
            'jamMaks' => BrankasHrd::JAM_PEMELIHARAAN_MAKS,
        ]);
    }

    public function siapkan(Request $request): View|RedirectResponse
    {
        $user = $this->pastikanBoleh($request);
        abort_unless(BrankasHrd::hakEksplisit($user), 403, 'Hanya pengguna yang diberi hak Brankas & Data Gaji yang bisa menyiapkan brankas.');
        $data = $request->validate([
            'sandi' => ['required', 'string', 'confirmed'],
            'paham' => ['accepted'],
        ], ['paham.accepted' => 'Centang pernyataan bahwa Anda akan menyimpan kode cadangan.']);

        $kode = BrankasHrd::siapkan($user, $data['sandi']);

        // Kode cadangan ditampilkan LANGSUNG di jawaban ini, tak pernah lewat sesi / database.
        return view('hrd.brankas.kode-cadangan', ['kode' => $kode, 'oleh' => $user, 'pada' => now()]);
    }

    public function daftar(Request $request): RedirectResponse
    {
        $user = $this->pastikanBoleh($request);
        abort_unless(BrankasHrd::hakEksplisit($user), 403);
        $data = $request->validate(['sandi' => ['required', 'string', 'confirmed']]);
        BrankasHrd::daftar($user, $data['sandi']);

        return back()->with('status', 'Pendaftaran terkirim. Brankas bisa Anda buka setelah disetujui anggota HRD.');
    }

    public function ajukanPemeliharaan(Request $request): RedirectResponse
    {
        $user = $this->pastikanBoleh($request);
        abort_unless($user->is_admin, 403, 'Izin pemeliharaan hanya untuk administrator sistem.');
        $data = $request->validate([
            'alasan' => ['required', 'string', 'min:10', 'max:500'],
            'lama_jam' => ['required', 'integer', 'min:1', 'max:'.BrankasHrd::JAM_PEMELIHARAAN_MAKS],
            'sandi' => ['required', 'string', 'confirmed'],
        ]);
        BrankasHrd::ajukanPemeliharaan($user, $data['sandi'], $data['alasan'], (int) $data['lama_jam']);

        return back()->with('status', 'Permintaan izin pemeliharaan terkirim ke anggota HRD.');
    }

    public function buka(Request $request): RedirectResponse
    {
        $user = $this->pastikanBoleh($request);
        $data = $request->validate(['sandi' => ['required', 'string']]);
        BrankasHrd::buka($user, $data['sandi']);
        $tujuan = session()->pull('hrd_tujuan');

        return ($tujuan ? redirect()->to($tujuan) : redirect()->route('hrd.brankas.index'))
            ->with('status', 'Brankas gaji terbuka. Terkunci otomatis setelah '.BrankasHrd::MENIT_DIAM.' menit tidak dipakai.');
    }

    public function kunci(Request $request): RedirectResponse
    {
        $this->pastikanBoleh($request);
        BrankasHrd::kunci();

        return redirect()->route('hrd.brankas.index')->with('status', 'Brankas gaji dikunci.');
    }

    public function setujui(Request $request, int $id): RedirectResponse
    {
        $user = $this->pastikanBoleh($request);
        $p = BrankasHrd::setujui($id, $user);

        return back()->with('status', $p->jenis === 'pemeliharaan'
            ? 'Izin pemeliharaan disetujui sampai '.$p->berlaku_sampai->timezone('Asia/Jakarta')->format('d/m/Y H:i').'.'
            : 'Anggota disetujui.');
    }

    public function tolak(Request $request, int $id): RedirectResponse
    {
        $user = $this->pastikanBoleh($request);
        BrankasHrd::tolak($id, $user);

        return back()->with('status', 'Permintaan ditolak.');
    }

    public function cabut(Request $request, int $id): RedirectResponse
    {
        $user = $this->pastikanBoleh($request);
        BrankasHrd::cabut($id, $user);

        return redirect()->route('hrd.brankas.index')->with('status', 'Pegangan kunci dicabut.');
    }

    public function gantiSandi(Request $request): RedirectResponse
    {
        $user = $this->pastikanBoleh($request);
        $data = $request->validate([
            'sandi_lama' => ['required', 'string'],
            'sandi' => ['required', 'string', 'confirmed'],
        ]);
        BrankasHrd::gantiSandi($user, $data['sandi_lama'], $data['sandi']);

        return back()->with('status', 'Sandi brankas diganti.');
    }

    public function gantiKodeCadangan(Request $request): View
    {
        $user = $this->pastikanBoleh($request);
        $data = $request->validate(['sandi' => ['required', 'string'], 'paham' => ['accepted']],
            ['paham.accepted' => 'Centang pernyataan bahwa Anda akan menyimpan kode cadangan baru.']);
        $kode = BrankasHrd::gantiKodeCadangan($user, $data['sandi']);

        return view('hrd.brankas.kode-cadangan', ['kode' => $kode, 'oleh' => $user, 'pada' => now(),
            'catatan' => 'Kode cadangan lama sudah TIDAK berlaku. Musnahkan amplop lama.']);
    }

    public function rotasi(Request $request): View
    {
        $user = $this->pastikanBoleh($request);
        $data = $request->validate(['sandi' => ['required', 'string'], 'paham' => ['accepted']],
            ['paham.accepted' => 'Centang pernyataan bahwa Anda memahami akibat rotasi kunci.']);
        $hasil = BrankasHrd::rotasi($user, $data['sandi']);

        return view('hrd.brankas.kode-cadangan', ['kode' => $hasil['kode'], 'oleh' => $user, 'pada' => now(),
            'catatan' => "Kunci data sudah diganti ({$hasil['baris']} baris data dienkripsi ulang). Kode cadangan lama TIDAK berlaku — musnahkan amplop lama. Anggota lain perlu membuka brankas lagi dengan sandinya masing-masing."]);
    }

    public function formPulihkan(Request $request): View
    {
        $user = $this->pastikanBoleh($request);
        abort_unless(BrankasHrd::ada() && BrankasHrd::hakEksplisit($user), 403);

        return view('hrd.brankas.pulihkan', ['sandiMin' => BrankasHrd::SANDI_MIN]);
    }

    public function pulihkan(Request $request): RedirectResponse
    {
        $user = $this->pastikanBoleh($request);
        abort_unless(BrankasHrd::ada() && BrankasHrd::hakEksplisit($user), 403);
        $data = $request->validate([
            'kode_cadangan' => ['required', 'string'],
            'sandi' => ['required', 'string', 'confirmed'],
        ]);
        BrankasHrd::pulihkan($user, $data['kode_cadangan'], $data['sandi']);

        return redirect()->route('hrd.brankas.index')
            ->with('status', 'Brankas dipulihkan dengan kunci cadangan. Anda kini anggota aktif dengan sandi baru.');
    }

    /** Layar ini untuk pemegang hak `hrd-gaji` (calon/anggota), admin (izin pemeliharaan), dan pemegang yang masih hidup. */
    private function pastikanBoleh(Request $request): \App\Models\User
    {
        if (! Instans::modulHidup(BrankasHrd::MODUL)) {
            abort(404);
        }
        $user = $request->user();
        abort_unless($user && $user->status === 'aktif', 403);
        abort_unless($user->is_admin || BrankasHrd::hakEksplisit($user) || BrankasHrd::pegangan($user), 403);

        return $user;
    }
}
