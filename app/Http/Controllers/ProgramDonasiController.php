<?php

namespace App\Http\Controllers;

use App\Exceptions\AppException;
use App\Models\CoaDetail;
use App\Models\CompanySettings;
use App\Models\Donasi;
use App\Models\KabarPenggunaanDonasi;
use App\Models\ProgramDonasi;
use App\Services\Modules\ProgramDonasiService;
use App\Support\Audit\Jejak;
use App\Support\Unggahan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/**
 * LAIN-LAIN › Program Donasi (18 Des 2026). Donasi umum (satu, selalu terbuka) + program spesifik
 * (target, pencapaian & penggunaan dari buku besar, kabar penggunaan untuk wali). Hak `program-donasi`.
 */
class ProgramDonasiController extends Controller
{
    public function __construct(private readonly ProgramDonasiService $layanan = new ProgramDonasiService) {}

    public function index(): View
    {
        $program = ProgramDonasi::orderByRaw("CASE jenis WHEN 'umum' THEN 0 ELSE 1 END")
            ->orderByRaw("CASE status WHEN 'aktif' THEN 0 WHEN 'draf' THEN 1 ELSE 2 END")
            ->orderBy('urutan')->orderByDesc('id')->get();
        $umum = $program->firstWhere('jenis', 'umum');

        return view('program-donasi.index', [
            'program' => $program, 'angka' => ProgramDonasiService::angka($program),
            'totalUmum' => $umum ? Donasi::diterima()->where('id_program', $umum->id)->sum('nominal') : 0,
            'kembaran' => \App\Services\Modules\KasBelumJelasService::kembaran(),
            'menunggu' => Donasi::with(['wali', 'program', 'rekening'])->where('status', 'menunggu_verifikasi')->orderBy('tanggal')->orderBy('id')->get(),
            'jumlahDonasi' => Donasi::diterima()->selectRaw('id_program, COUNT(*) as n')->groupBy('id_program')->pluck('n', 'id_program'),
            's' => CompanySettings::find(1),
            'akunPendapatan' => $this->akun(CoaDetail::where('kode_coa', 'not like', '1%')->where('kode_coa', 'not like', '2%')->where('kode_coa', 'not like', '3%')),
            'akunKewajiban' => $this->akun(CoaDetail::where('kode_coa', 'like', '2%')),
        ]);
    }

    public function simpanAkun(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'kode_coa_donasi_umum' => ['nullable', 'string', 'exists:coa_detail,kode_coa'],
            'kode_coa_donasi_spesifik' => ['nullable', 'string', 'exists:coa_detail,kode_coa'],
        ]);
        $s = CompanySettings::find(1);
        if (! $s) {
            return back()->with('error', 'Lengkapi SETTING AWAL › Pengaturan Perusahaan lebih dulu.');
        }
        $s->update($d);
        Jejak::catat('atur_akun_donasi', ['modul' => 'program-donasi', 'detail' => $d]);

        return back()->with('status', 'Akun donasi disimpan.');
    }

    public function create(): View
    {
        return view('program-donasi.form', ['p' => new ProgramDonasi(['jenis' => 'spesifik', 'status' => 'draf'])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $this->validasi($request, null);
        $p = $this->layanan->simpan($d, null, (int) auth()->id());

        return redirect()->route('program_donasi.edit', $p->id)->with('status', 'Program donasi dibuat.');
    }

    public function edit(int $id): View
    {
        $p = ProgramDonasi::with('kabar')->findOrFail($id);

        return view('program-donasi.form', [
            'p' => $p, 'angka' => ProgramDonasiService::angka([$p])[$p->id] ?? null,
            'donasi' => Donasi::with('wali')->where('id_program', $p->id)->orderByDesc('id')->limit(100)->get(),
            'jumlahDonasi' => Donasi::diterima()->where('id_program', $p->id)->count(),
            'totalPortal' => Donasi::diterima()->where('id_program', $p->id)->sum('nominal'),
        ]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $p = ProgramDonasi::findOrFail($id);
        $d = $this->validasi($request, $p);
        $this->layanan->simpan($d, $p, (int) auth()->id());

        return back()->with('status', 'Program donasi disimpan.');
    }

    public function destroy(int $id): RedirectResponse
    {
        try {
            $this->layanan->hapus(ProgramDonasi::findOrFail($id), (int) auth()->id());
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('program_donasi.index')->with('status', 'Program donasi dihapus.');
    }

    public function simpanKabar(Request $request, int $id): RedirectResponse
    {
        $p = ProgramDonasi::findOrFail($id);
        abort_if($p->umum(), 404);
        $d = $request->validate([
            'tanggal' => ['required', 'date'], 'uraian' => ['required', 'string', 'max:255'],
            'nominal' => ['required', 'numeric', 'min:0'], 'foto' => Unggahan::aturan('jpg,jpeg,png,webp', false),
        ]);
        $k = $p->kabar()->create([
            'tanggal' => $d['tanggal'], 'uraian' => $d['uraian'], 'nominal' => $d['nominal'], 'dicatat_oleh' => auth()->id(),
            'foto_path' => $request->hasFile('foto') ? $request->file('foto')->store('donasi', 'local') : null,
        ]);
        Jejak::catat('kabar_penggunaan_donasi', ['modul' => 'program-donasi', 'ref_jenis' => 'ProgramDonasi', 'ref_id' => $p->id,
            'detail' => $k->uraian.' — '.$k->nominal]);

        return back()->with('status', 'Kabar penggunaan ditambahkan.');
    }

    public function hapusKabar(int $id, int $kabar): RedirectResponse
    {
        $k = KabarPenggunaanDonasi::where('id_program', $id)->findOrFail($kabar);
        if ($k->foto_path) {
            Storage::disk('local')->delete($k->foto_path);
        }
        $k->delete();
        Jejak::catat('hapus_kabar_penggunaan_donasi', ['modul' => 'program-donasi', 'ref_jenis' => 'ProgramDonasi', 'ref_id' => $id,
            'detail' => $k->uraian]);

        return back()->with('status', 'Kabar penggunaan dihapus.');
    }

    // ---- Donasi transfer: verifikasi keuangan ----

    public function verifikasiTransfer(Request $request, int $donasi): RedirectResponse
    {
        try {
            $d = $this->layanan->verifikasiTransfer($donasi, (int) $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', "Donasi {$d->nomor} diverifikasi & jurnal diposting.");
    }

    public function tolakTransfer(Request $request, int $donasi): RedirectResponse
    {
        $data = $request->validate(['alasan' => ['required', 'string', 'max:255']]);
        try {
            $d = $this->layanan->tolakTransfer($donasi, $data['alasan'], (int) $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', "Donasi {$d->nomor} ditolak.");
    }

    public function buktiTransfer(int $donasi)
    {
        $d = Donasi::findOrFail($donasi);
        abort_unless($d->bukti_path && Storage::disk('local')->exists($d->bukti_path), 404);

        return Unggahan::sajikan('local', $d->bukti_path, null);
    }

    public function gambar(int $id)
    {
        $p = ProgramDonasi::findOrFail($id);
        abort_unless($p->gambar_path && Storage::disk('local')->exists($p->gambar_path), 404);

        return Unggahan::sajikan('local', $p->gambar_path, null);
    }

    public function foto(int $id, int $kabar)
    {
        $k = KabarPenggunaanDonasi::where('id_program', $id)->findOrFail($kabar);
        abort_unless($k->foto_path && Storage::disk('local')->exists($k->foto_path), 404);

        return Unggahan::sajikan('local', $k->foto_path, null);
    }

    private function validasi(Request $request, ?ProgramDonasi $p): array
    {
        $umum = $p?->umum() ?? false;
        $d = $request->validate([
            'judul' => ['required', 'string', 'max:150'],
            'deskripsi' => ['nullable', 'string', 'max:5000'],
            'target' => $umum ? ['nullable'] : ['required', 'numeric', 'gt:0'],
            'tanggal_mulai' => ['nullable', 'date'],
            'tanggal_selesai' => ['nullable', 'date', 'after_or_equal:tanggal_mulai'],
            'status' => ['required', 'in:draf,aktif,selesai'],
            'urutan' => ['nullable', 'integer'],
            'gambar' => Unggahan::aturan('jpg,jpeg,png,webp', false),
        ], ['target.required' => 'Target donasi wajib diisi untuk program spesifik.']);
        $d['urutan'] = (int) ($d['urutan'] ?? 0);
        if ($request->hasFile('gambar')) {
            if ($p?->gambar_path) {
                Storage::disk('local')->delete($p->gambar_path);
            }
            $d['gambar_path'] = $request->file('gambar')->store('donasi', 'local');
        }
        unset($d['gambar']);

        return $d;
    }

    private function akun($q): array
    {
        return $q->where('status', 'aktif')->orderBy('kode_coa')->get()
            ->mapWithKeys(fn ($c) => [$c->kode_coa => "{$c->kode_coa} — {$c->nama_coa}"])->all();
    }
}
