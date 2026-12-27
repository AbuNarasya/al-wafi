<?php

namespace App\Http\Controllers;

use App\Exceptions\AppException;
use App\Models\BankAccount;
use App\Models\CoaDetail;
use App\Models\Karyawan;
use App\Services\Hrd\PotonganTerhubung;
use App\Services\Modules\PinjamanKaryawanService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Pinjaman Karyawan. Controller tipis → PinjamanKaryawanService, yang memegang
 * seluruh aturan jurnalnya (termasuk perbedaan tunai vs potong gaji).
 */
class PinjamanKaryawanController extends Controller
{
    /** Yang dibedakan Hrd\PiutangKaryawanController: tampilan & aturannya sama, hanya isinya piutang jenis lain. */
    protected const LAIN = false;

    protected const RUTE = 'pinjaman_karyawan';

    protected const MODUL = 'pinjaman-karyawan';

    protected const JUDUL = 'Pinjaman Karyawan';

    public function __construct(protected readonly PinjamanKaryawanService $service) {}

    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $status = trim((string) $request->query('status', ''));

        return view('pinjaman-karyawan.index', [
            'rows' => $this->service->list($status ?: null, $q ?: null, static::LAIN)->paginate(25)->withQueryString(),
            'q' => $q,
            'filter' => ['status' => $status],
            'opsiStatus' => ['aktif' => 'Aktif', 'lunas' => 'Lunas', 'void' => 'Dibatalkan'],
        ] + $this->ciri());
    }

    public function create(): View
    {
        return view('pinjaman-karyawan.create', $this->opsi());
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kode_karyawan' => ['required', 'string'],
            'tanggal' => ['required', 'date'],
            'pokok' => ['required', 'numeric', 'gt:0'],
            'kode_coa_piutang' => ['required', 'string'],
            'kode_rekening' => ['nullable', 'string'],
            'posting_pencairan' => ['nullable', 'boolean'],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ]);

        return $this->simpan($request, $data);
    }

    protected function simpan(Request $request, array $data): RedirectResponse
    {
        $data += $this->caraDari($request);

        try {
            $rec = $this->service->create($data, $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route(static::RUTE.'.show', $rec->id)->with('status', static::JUDUL." {$rec->nomor} dicatat.");
    }

    public function show(int $id): View
    {
        $rec = $this->milik($id);

        return view('pinjaman-karyawan.show', [
            'rec' => $rec,
            'rekeningOptions' => $this->rekeningOptions(),
            'bebanOptions' => CoaDetail::where('kode_coa', 'like', '5%')->orderBy('kode_coa')
                ->get()->mapWithKeys(fn ($c) => [$c->kode_coa => "{$c->kode_coa} — {$c->nama_coa}"])->all(),
            'caraOptions' => PinjamanKaryawanService::CARA,
        ] + $this->ciri());
    }

    public function bayar(Request $request, int $id): RedirectResponse
    {
        $this->milik($id);
        $data = $request->validate([
            'tanggal' => ['required', 'date'],
            'nominal' => ['required', 'numeric', 'gt:0'],
            'cara' => ['required', 'string'],
            'kode_rekening' => ['nullable', 'string'],
            'kode_coa_lawan' => ['nullable', 'string'],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $this->service->bayar($id, $data, $request->user()->id_pengguna);
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route(static::RUTE.'.show', $id)->with('status', 'Pembayaran tercatat.');
    }

    public function aturCara(Request $request, int $id): RedirectResponse
    {
        $this->milik($id);
        $d = $this->caraDari($request);
        try {
            $this->service->aturCara($id, $d);
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route(static::RUTE.'.show', $id)->with('status', 'Cara bayar diperbarui.');
    }

    /** Dokumen milik layar ini. Pemegang hak pinjaman tak boleh membuka piutang lain lewat alamatnya, dan sebaliknya. */
    protected function milik(int $id): \App\Models\PinjamanKaryawan
    {
        try {
            $rec = $this->service->ambil($id);
        } catch (AppException $e) {
            abort($e->status, $e->getMessage());
        }
        abort_unless(($rec->id_jenis_piutang !== null) === static::LAIN, 404);

        return $rec;
    }

    /** @return array<string,mixed> yang dipakai bersama oleh view pinjaman-karyawan */
    protected function ciri(): array
    {
        return ['lain' => static::LAIN, 'rute' => static::RUTE, 'modul' => static::MODUL, 'judul' => static::JUDUL,
            'hrd' => (bool) config('hrd.aktif'), 'bulanBerikut' => PotonganTerhubung::bulanBerikut()->format('Y-m')];
    }

    /** @return array{cara_bayar:string,kali_potong:?string,mulai_potong:?string,termin:array} */
    protected function caraDari(Request $request): array
    {
        $d = $request->validate([
            'cara_bayar' => ['required', Rule::in(array_keys(PinjamanKaryawanService::CARA))],
            'kali_potong' => ['nullable', 'required_if:cara_bayar,potong_gaji', 'integer', 'between:1,'.PinjamanKaryawanService::MAKS_KALI],
            'mulai_potong' => ['nullable', 'required_if:cara_bayar,potong_gaji', 'regex:/^20\d{2}-(0[1-9]|1[0-2])$/'],
        ], ['kali_potong.required_if' => 'Isi berapa kali potong gaji.', 'mulai_potong.required_if' => 'Isi mulai dipotong dari gaji bulan apa.',
            'mulai_potong.regex' => 'Bulan mulai harus berbentuk tahun-bulan.'], ['kali_potong' => 'Berapa kali potong gaji', 'cara_bayar' => 'Cara bayar']);

        return $d + ['kali_potong' => null, 'mulai_potong' => null, 'termin' => $d['cara_bayar'] === 'tunai' ? $this->terminDari($request) : []];
    }

    /** @return list<array{nominal:string,jatuh_tempo:string,keterangan:?string}> */
    private function terminDari(Request $request): array
    {
        $hasil = [];
        foreach ((array) $request->input('termin', []) as $t) {
            if (trim((string) ($t['nominal'] ?? '')) === '' && trim((string) ($t['jatuh_tempo'] ?? '')) === '') {
                continue; // baris kosong di form diabaikan
            }
            $hasil[] = [
                'nominal' => (string) ($t['nominal'] ?? '0'),
                'jatuh_tempo' => (string) ($t['jatuh_tempo'] ?? ''),
                'keterangan' => $t['keterangan'] ?? null,
            ];
        }

        return $hasil;
    }

    /** @return array<string,mixed> */
    protected function opsi(): array
    {
        return [
            'karyawanOptions' => Karyawan::where('status', 'aktif')->orderBy('nama')
                ->get()->mapWithKeys(fn ($k) => [$k->kode => "{$k->kode} — {$k->nama}"])->all(),
            'piutangOptions' => CoaDetail::where('kode_coa', 'like', '1%')->orderBy('kode_coa')
                ->get()->mapWithKeys(fn ($c) => [$c->kode_coa => "{$c->kode_coa} — {$c->nama_coa}"])->all(),
            'rekeningOptions' => $this->rekeningOptions(),
        ] + $this->ciri();
    }

    /** @return array<string,string> */
    private function rekeningOptions(): array
    {
        return BankAccount::with('coa')->where('status', 'aktif')->orderBy('kode_coa')
            ->get()->mapWithKeys(fn ($r) => [$r->kode_coa => "{$r->kode_coa} — {$r->nama_rekening}"])->all();
    }
}
