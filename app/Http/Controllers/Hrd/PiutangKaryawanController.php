<?php

namespace App\Http\Controllers\Hrd;

use App\Exceptions\AppException;
use App\Http\Controllers\PinjamanKaryawanController;
use App\Models\BankAccount;
use App\Models\CoaDetail;
use App\Models\Hrd\JenisPiutang;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Piutang karyawan selain pinjaman (seragam, ganti rugi, …). Layar & aturannya milik Pinjaman Karyawan; yang ditambahkan
 * di sini hanya master jenisnya (diisi keuangan) dan pembatalan salah catat.
 */
class PiutangKaryawanController extends PinjamanKaryawanController
{
    protected const LAIN = true;

    protected const RUTE = 'hrd.piutang';

    protected const MODUL = 'hrd-piutang';

    protected const JUDUL = 'Piutang Karyawan Lain';

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'kode_karyawan' => ['required', 'string'],
            'id_jenis_piutang' => ['required', 'integer', Rule::exists('hrd_jenis_piutang', 'id')->where('aktif', true)],
            'tanggal' => ['required', 'date'],
            'pokok' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'posting_pencairan' => ['nullable', 'boolean'],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ], [], ['id_jenis_piutang' => 'Jenis piutang', 'pokok' => 'Jumlah', 'kode_karyawan' => 'Karyawan']);

        return $this->simpan($request, $d + ['kode_coa_piutang' => JenisPiutang::findOrFail($d['id_jenis_piutang'])->kode_coa_piutang]);
    }

    public function batalkan(Request $request, int $id): RedirectResponse
    {
        $d = $request->validate(['alasan' => ['required', 'string', 'max:255']]);
        try {
            $this->service->batalkanPiutang($id, $d['alasan'], $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('hrd.piutang.show', $id)->with('status', 'Piutang dibatalkan dan jurnalnya dibalik.');
    }

    // ── Jenis piutang (keuangan) ──────────────────────────────────────

    public function jenis(): View
    {
        $bank = BankAccount::pluck('kode_coa')->flip();
        $akun = CoaDetail::orderBy('kode_coa')->get()->reject(fn ($c) => isset($bank[$c->kode_coa]))->mapWithKeys(fn ($c) => [$c->kode_coa => "{$c->kode_coa} — {$c->nama_coa}"]);

        return view('hrd.piutang.jenis', ['rows' => JenisPiutang::with(['piutang', 'lawan'])->withCount('dokumen')->orderBy('nama')->get(),
            'akunPiutang' => $akun->filter(fn ($n, $k) => str_starts_with((string) $k, '1'))->all(), 'akunLawan' => $akun->all()]);
    }

    public function simpanJenis(Request $request, ?int $id = null): RedirectResponse
    {
        $j = $id ? JenisPiutang::findOrFail($id) : new JenisPiutang;
        $d = $request->validate([
            'nama' => ['required', 'string', 'max:60', Rule::unique('hrd_jenis_piutang', 'nama')->ignore($j->id)],
            'kode_coa_piutang' => ['required', Rule::exists('coa_detail', 'kode_coa'), 'starts_with:1', Rule::notIn(BankAccount::pluck('kode_coa')->all())],
            'kode_coa_lawan' => ['required', Rule::exists('coa_detail', 'kode_coa'), 'different:kode_coa_piutang', Rule::notIn(BankAccount::pluck('kode_coa')->all())],
            'aktif' => ['nullable', 'boolean'],
        ], ['kode_coa_piutang.starts_with' => 'Akun piutang harus akun aset (berawalan 1).',
            'not_in' => 'Jangan memakai akun kas atau rekening. Uang yang dipinjamkan dicatat di Pinjaman Karyawan.',
        ], ['nama' => 'Nama jenis', 'kode_coa_piutang' => 'Akun piutang', 'kode_coa_lawan' => 'Akun lawan']);
        $j->fill(['aktif' => $request->boolean('aktif'), 'diubah_oleh' => $request->user()->id_pengguna] + $d)->save();

        return redirect()->route('hrd.piutang.jenis')->with('status', "Jenis piutang {$j->nama} disimpan.");
    }

    protected function opsi(): array
    {
        return ['jenisOptions' => JenisPiutang::where('aktif', true)->orderBy('nama')->pluck('nama', 'id')->all()] + parent::opsi();
    }
}
