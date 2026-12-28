<?php

namespace App\Http\Controllers;

use App\Models\CoaDetail;
use App\Models\Inventory;
use App\Models\KelompokAkunBarang;
use App\Models\MutasiPersediaan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Kelompok Akun Barang — hak `kelompok-akun-barang`, diisi keuangan. Mengubah akun kelompok langsung menular ke semua
 * barangnya; kecuali Akun Persediaan, yang ditolak begitu ada barangnya yang punya riwayat stok (nilai lamanya akan
 * tertinggal di akun lama, sama seperti aturan di formulir barang).
 */
class KelompokAkunBarangController extends Controller
{
    public function index(): View
    {
        return view('kelompok-akun-barang.index', [
            'rows' => KelompokAkunBarang::with('akunPersediaan', 'akunBeban', 'akunSelisih')->withCount('barang')
                ->orderByDesc('bawaan')->orderBy('nama')->get(),
        ]);
    }

    public function create(): View
    {
        return $this->form(new KelompokAkunBarang(['status' => 'aktif', 'bawaan' => ! KelompokAkunBarang::where('bawaan', true)->exists()]));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validasi($request);
        DB::transaction(function () use (&$data) {
            // Kelompok pertama selalu menjadi bawaan: tanpa itu barang baru tak punya pilihan awal.
            $data['bawaan'] = $data['bawaan'] || ! KelompokAkunBarang::where('bawaan', true)->exists();
            $this->lepasBawaanLain($data['bawaan']);
            KelompokAkunBarang::create([...$data, 'kode' => $this->nextKode()]);
        });

        return redirect()->route('kelompok_akun_barang.index')->with('status', "Kelompok {$data['nama']} ditambahkan.");
    }

    public function edit(string $kelompok): View
    {
        return $this->form(KelompokAkunBarang::withCount('barang')->findOrFail($kelompok));
    }

    public function update(Request $request, string $kelompok): RedirectResponse
    {
        $row = KelompokAkunBarang::findOrFail($kelompok);
        $data = $this->validasi($request, $row);
        if ($row->bawaan && ! $data['bawaan']) {
            throw ValidationException::withMessages(['bawaan' => 'Harus selalu ada satu kelompok bawaan. Jadikan kelompok lain sebagai bawaan, maka tanda di kelompok ini lepas sendiri.']);
        }

        DB::transaction(function () use ($row, $data) {
            if ($data['kode_coa'] !== $row->kode_coa) {
                // Barang titipan tak dihitung: akun persediaannya hutang konsinyasi, bukan dari kelompok.
                $bergerak = Inventory::where('kode_kelompok', $row->kode)->where('konsinyasi', false)
                    ->whereIn('kode_persediaan', MutasiPersediaan::select('kode_persediaan'))->count();
                if ($bergerak > 0) {
                    throw ValidationException::withMessages(['kode_coa' => "{$bergerak} barang di kelompok ini sudah punya riwayat stok — Akun Persediaan tak bisa diganti. Buat kelompok baru untuk barang berikutnya."]);
                }
            }
            $this->lepasBawaanLain($data['bawaan'], $row->kode);
            $row->update($data);
            $barang = fn () => Inventory::where('kode_kelompok', $row->kode);
            $barang()->update(['kode_coa_beban' => $row->kode_coa_beban, 'kode_coa_selisih' => $row->kode_coa_selisih]);
            $barang()->where('konsinyasi', false)->update(['kode_coa' => $row->kode_coa]);
        });

        return redirect()->route('kelompok_akun_barang.index')->with('status', "Kelompok {$row->nama} diperbarui, berikut akun semua barangnya.");
    }

    public function destroy(string $kelompok): RedirectResponse
    {
        $row = KelompokAkunBarang::withCount('barang')->findOrFail($kelompok);
        if ($row->bawaan) {
            return back()->with('error', "{$row->nama} adalah kelompok bawaan dan tidak bisa dihapus. Jadikan kelompok lain sebagai bawaan dulu.");
        }
        if ($row->barang_count > 0) {
            return back()->with('error', "{$row->nama} masih dipakai {$row->barang_count} barang. Pindahkan barangnya dulu, atau nonaktifkan kelompoknya.");
        }
        $row->delete();

        return redirect()->route('kelompok_akun_barang.index')->with('status', "Kelompok {$row->nama} dihapus.");
    }

    private function form(KelompokAkunBarang $row): View
    {
        $akun = fn (array $awalan, bool $kecuali = false) => ['' => '— pilih akun —'] + CoaDetail::where('status', 'aktif')
            ->where(function ($q) use ($awalan, $kecuali) {
                foreach ($awalan as $a) {
                    $kecuali ? $q->where('kode_coa', 'not like', $a.'%') : $q->orWhere('kode_coa', 'like', $a.'%');
                }
            })->orderBy('kode_coa')->get()->mapWithKeys(fn ($c) => [$c->kode_coa => "{$c->kode_coa} — {$c->nama_coa}"])->all();

        return view('kelompok-akun-barang.form', [
            'row' => $row,
            'asetOptions' => $akun(['1']),
            'labaRugiOptions' => $akun(['1', '2', '3'], true),
        ]);
    }

    private function validasi(Request $request, ?KelompokAkunBarang $row = null): array
    {
        $request->merge(['nama' => trim((string) $request->input('nama')), 'bawaan' => $request->boolean('bawaan')]);
        $akun = fn (string $aturan) => ['required', 'string', $aturan, Rule::exists('coa_detail', 'kode_coa')];
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:100'],
            'kode_coa' => $akun('starts_with:1'),
            'kode_coa_beban' => $akun('doesnt_start_with:1,2,3'),
            'kode_coa_selisih' => $akun('doesnt_start_with:1,2,3'),
            'bawaan' => ['boolean'],
            'status' => ['required', Rule::in(['aktif', 'nonaktif'])],
        ], [
            'kode_coa.starts_with' => 'Akun Persediaan harus akun aset (kelompok 1).',
            'kode_coa_beban.doesnt_start_with' => 'Akun Beban Pemakaian harus akun laba rugi, bukan akun neraca.',
            'kode_coa_selisih.doesnt_start_with' => 'Akun Selisih Persediaan harus akun laba rugi, bukan akun neraca.',
        ]);
        if (KelompokAkunBarang::whereRaw('LOWER(nama) = ?', [mb_strtolower($data['nama'])])->when($row, fn ($q) => $q->where('kode', '!=', $row->kode))->exists()) {
            throw ValidationException::withMessages(['nama' => 'Nama kelompok ini sudah ada.']);
        }
        if ($data['bawaan'] && $data['status'] !== 'aktif') {
            throw ValidationException::withMessages(['status' => 'Kelompok bawaan harus aktif.']);
        }

        return $data;
    }

    private function lepasBawaanLain(bool $bawaan, ?string $kecuali = null): void
    {
        if ($bawaan) {
            KelompokAkunBarang::where('bawaan', true)->when($kecuali, fn ($q) => $q->where('kode', '!=', $kecuali))->get()
                ->each(fn ($k) => $k->update(['bawaan' => false]));
        }
    }

    private function nextKode(): string
    {
        $n = (int) KelompokAkunBarang::where('kode', '~', '^KAB[0-9]+$')
            ->selectRaw('MAX(CAST(SUBSTRING(kode FROM 4) AS INTEGER)) AS n')->value('n');

        return 'KAB'.str_pad((string) ($n + 1), 3, '0', STR_PAD_LEFT);
    }
}