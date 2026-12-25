<?php

namespace App\Http\Controllers;

use App\Exceptions\AppException;
use App\Models\MutasiObatKlinik;
use App\Models\ObatKlinik;
use App\Models\StokObatKlinik;
use App\Services\Modules\PersediaanObatService;
use App\Support\BagianKlinik;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * KLINIK › Persediaan Obat (17 Des 2026): daftar obat BERSAMA, stok PER KLINIK (tab Ikhwan/Akhwat).
 * Hak per klinik (BagianKlinik): lihat = stok & kartu stok, buat = stok masuk / keluar karyawan / penyesuaian / pindah,
 * ubah = daftar obat (bersama) & stok minimal klinik itu.
 */
class ObatKlinikController extends Controller
{
    public function __construct(private readonly PersediaanObatService $svc) {}

    public function index(Request $request): View
    {
        $bagian = $this->bagianDipilih($request);
        $jenis = $request->query('jenis');
        $stok = StokObatKlinik::where('klinik', $bagian)->get()->keyBy('id_obat');

        return view('klinik.obat.index', [
            'bagian' => $bagian, 'boleh' => BagianKlinik::boleh('lihat'),
            'obat' => ObatKlinik::orderByDesc('aktif')->orderBy('nama')->get(),
            'stok' => $stok,
            'menipis' => PersediaanObatService::menipis([$bagian]),
            'kedaluwarsa' => PersediaanObatService::segeraKedaluwarsa([$bagian]),
            'mutasi' => MutasiObatKlinik::with(['obat', 'pencatat', 'kunjungan.santri:id,nama'])->where('klinik', $bagian)
                ->when(array_key_exists((string) $jenis, MutasiObatKlinik::JENIS), fn ($q) => $q->where('jenis', $jenis))
                ->orderByDesc('id')->limit(100)->get(),
            'jenis' => $jenis,
            'namaKaryawan' => MutasiObatKlinik::where('jenis', 'keluar_karyawan')->whereNotNull('nama_karyawan')
                ->distinct()->orderBy('nama_karyawan')->pluck('nama_karyawan'),
            'bolehMutasi' => BagianKlinik::bolehBagian($bagian, 'buat'),
            'bolehUbah' => BagianKlinik::bolehBagian($bagian, 'ubah'),
            'tujuanPindah' => array_values(array_filter(BagianKlinik::boleh('buat'), fn ($b) => $b !== $bagian)),
        ]);
    }

    public function kartu(Request $request, ObatKlinik $obat): View
    {
        $bagian = $this->bagianDipilih($request);

        return view('klinik.obat.kartu', [
            'o' => $obat, 'bagian' => $bagian, 'boleh' => BagianKlinik::boleh('lihat'),
            'stok' => StokObatKlinik::where('id_obat', $obat->id)->where('klinik', $bagian)->first(),
            'mutasi' => $obat->mutasi()->where('klinik', $bagian)->with(['pencatat', 'kunjungan.santri:id,nama'])->orderByDesc('id')
                ->paginate(50)->withQueryString(),
            'bolehUbah' => BagianKlinik::bolehBagian($bagian, 'ubah'),
        ]);
    }

    public function simpan(Request $request): RedirectResponse
    {
        return $this->simpanObat($request, null);
    }

    public function ubah(Request $request, ObatKlinik $obat): RedirectResponse
    {
        return $this->simpanObat($request, $obat);
    }

    public function minimal(Request $request): RedirectResponse
    {
        $d = $request->validate(['id_obat' => ['required', 'integer', 'exists:obat_klinik,id'], 'klinik' => ['required', Rule::in(array_keys(BagianKlinik::BAGIAN))],
            'stok_minimal' => ['required', 'integer', 'min:0', 'max:100000']]);
        try {
            BagianKlinik::pastikanBagian($d['klinik'], 'ubah');
            $this->svc->aturMinimal((int) $d['id_obat'], $d['klinik'], (int) $d['stok_minimal']);
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Stok minimal '.BagianKlinik::label($d['klinik']).' disimpan.');
    }

    public function mutasi(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'klinik' => ['required', Rule::in(array_keys(BagianKlinik::BAGIAN))],
            'jenis' => ['required', Rule::in(['masuk', 'keluar_karyawan', 'penyesuaian', 'pindah'])],
            'id_obat' => ['required', 'integer', 'exists:obat_klinik,id'],
            'jumlah' => ['required', 'integer', 'min:1', 'max:100000'],
            'arah' => ['nullable', Rule::in(['tambah', 'kurang'])],
            'tanggal' => ['required', 'date', 'before_or_equal:today'],
            'kedaluwarsa' => ['nullable', 'date'],
            'nama_karyawan' => ['required_if:jenis,keluar_karyawan', 'nullable', 'string', 'max:150'],
            'keluhan' => ['nullable', 'string', 'max:255'],
            'klinik_tujuan' => ['required_if:jenis,pindah', 'nullable', Rule::in(array_keys(BagianKlinik::BAGIAN))],
            'keterangan' => ['required_if:jenis,penyesuaian', 'nullable', 'string', 'max:500'],
        ], ['nama_karyawan.required_if' => 'Nama karyawan wajib diisi.', 'keterangan.required_if' => 'Alasan penyesuaian wajib diisi.',
            'klinik_tujuan.required_if' => 'Pilih klinik tujuan.']);
        $id = $request->user()->id_pengguna;
        $k = $d['klinik'];
        try {
            BagianKlinik::pastikanBagian($k, 'buat');
            if ($d['jenis'] === 'pindah') {
                BagianKlinik::pastikanBagian((string) $d['klinik_tujuan'], 'buat');
            }
            $m = match ($d['jenis']) {
                'masuk' => $this->svc->masuk((int) $d['id_obat'], $k, (int) $d['jumlah'], $d['tanggal'], $d['kedaluwarsa'] ?? null, $d['keterangan'] ?? null, $id),
                'keluar_karyawan' => $this->svc->keluarKaryawan((int) $d['id_obat'], $k, (int) $d['jumlah'], $d['nama_karyawan'], $d['keluhan'] ?? null, $d['tanggal'], $id),
                'penyesuaian' => $this->svc->sesuaikan((int) $d['id_obat'], $k, ($d['arah'] ?? 'kurang') === 'tambah' ? (int) $d['jumlah'] : -(int) $d['jumlah'],
                    (string) $d['keterangan'], $d['tanggal'], $id),
                'pindah' => $this->svc->pindah((int) $d['id_obat'], $k, (string) $d['klinik_tujuan'], (int) $d['jumlah'], $d['keterangan'] ?? null, $d['tanggal'], $id)[0],
            };
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('status', MutasiObatKlinik::JENIS[$m->jenis]." {$m->obat->nama} dicatat. Stok ".BagianKlinik::label($k)
            ." sekarang {$m->saldo_sesudah} {$m->obat->satuan}.");
    }

    private function simpanObat(Request $request, ?ObatKlinik $obat): RedirectResponse
    {
        abort_unless(BagianKlinik::bolehSalahSatu('ubah'), 403);
        $d = $request->validate([
            'nama' => ['required', 'string', 'max:150'],
            'satuan' => ['required', 'string', 'max:30'],
            'keterangan' => ['nullable', 'string', 'max:500'],
            'aktif' => ['nullable', 'boolean'],
        ]);
        $d['aktif'] = $obat ? $request->boolean('aktif') : true;
        try {
            $o = $this->svc->simpanObat($d, $obat);
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('status', "Obat {$o->nama} disimpan.");
    }

    /** Tab klinik: yang diminta bila berhak, selain itu klinik pertama yang berhak. */
    private function bagianDipilih(Request $request): string
    {
        $boleh = BagianKlinik::boleh('lihat');
        abort_if($boleh === [], 403);

        return in_array($request->query('klinik'), $boleh, true) ? $request->query('klinik') : $boleh[0];
    }
}
