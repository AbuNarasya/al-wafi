<?php

namespace App\Http\Controllers;

use App\Exceptions\AppException;
use App\Models\Hrd\PesertaLaundry;
use App\Models\JenisBiaya;
use App\Models\Jenjang;
use App\Models\Karyawan;
use App\Models\Laundry;
use App\Models\Santri;
use App\Models\TagihanLaundry;
use App\Services\Modules\TagihanLaundryService;
use App\Support\Audit\Jejak;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** LAUNDRY tahap 2: Kuota & Tagihan (keuangan) dan Pengaturan Laundry (tarif & kuota) — lihat TagihanLaundryService. */
class LaundryTagihanController extends Controller
{
    public function __construct(private readonly TagihanLaundryService $svc) {}

    /**
     * Bulan lalu (atau yang dipilih): draf / terbit / dikecualikan. Bulan berjalan: PERKIRAAN (belum bisa ditagih).
     */
    public function index(Request $request): View
    {
        $periode = (string) $request->query('periode', now()->subMonthNoOverflow()->format('Y-m'));
        abort_unless(preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $periode), 404);
        $berjalan = $periode >= now()->format('Y-m');
        $p = $this->svc->pengaturan();

        $baris = $berjalan ? $this->perkiraan($periode) : TagihanLaundry::with(['santri:id,nama,nis,id_kelas,jenis_kelamin', 'santri.kelas:id,nama', 'karyawan:kode,nama,jenis_kelamin'])
            ->where('periode', $periode)->get()->sortBy(fn ($t) => $t->namaPemilik())->values();
        // Saringan ikhwan / akhwat (3 Nov 2026) — tampilan saja; penerbitan tetap seluruh draf bulan itu.
        $bagian = isset(\App\Support\BagianLaundry::BAGIAN[$request->query('bagian')]) ? $request->query('bagian') : null;
        if ($bagian) {
            $baris = $baris->filter(fn ($r) => $r->pemilik()?->jenis_kelamin === \App\Support\BagianLaundry::BAGIAN[$bagian]['jk'])->values();
        }

        return view('laundry.tagihan', [
            'periode' => $periode, 'berjalan' => $berjalan, 'baris' => $baris, 'pengaturan' => $p, 'bagian' => $bagian,
            'bulan' => Carbon::createFromFormat('Y-m-d', "{$periode}-01")->locale('id')->translatedFormat('F Y'),
            'tanggalTerbit' => Carbon::createFromFormat('Y-m-d', "{$periode}-01")->addMonthNoOverflow()->day(min(28, (int) $p->hari_terbit)),
            'ringkas' => ['kg' => (float) Laundry::where('status', '!=', 'dibatalkan')->whereBetween('diterima_pada', TagihanLaundryService::batas($periode))->sum('berat'),
                'santri' => Laundry::where('status', '!=', 'dibatalkan')->whereBetween('diterima_pada', TagihanLaundryService::batas($periode))->distinct('id_santri')->count('id_santri'),
                'karyawan' => Laundry::where('status', '!=', 'dibatalkan')->whereBetween('diterima_pada', TagihanLaundryService::batas($periode))->distinct('kode_karyawan')->count('kode_karyawan')],
        ]);
    }

    public function susun(Request $request): RedirectResponse
    {
        $periode = $request->validate(['periode' => ['required', 'regex:/^\d{4}-\d{2}$/']])['periode'];

        return $this->coba(fn () => $this->svc->susunDraf($periode), fn ($h) => 'Draf disusun ulang: '.($h['draf'] - $h['karyawan']).' santri'.($h['karyawan'] ? " dan {$h['karyawan']} karyawan" : '').' melebihi kuota.');
    }

    public function terbitkan(Request $request): RedirectResponse
    {
        $periode = $request->validate(['periode' => ['required', 'regex:/^\d{4}-\d{2}$/']])['periode'];

        return $this->coba(fn () => $this->svc->terbitkan($periode, $request->user()->id_pengguna),
            fn ($h) => ($h['terbit'] ? "{$h['terbit']} tagihan kelebihan laundry terbit — total Rp ".number_format((float) $h['total'], 0, ',', '.').'.' : (($h['karyawan'] ?? 0) ? '' : 'Tidak ada draf yang bisa diterbitkan.'))
                .(($h['karyawan'] ?? 0) ? " {$h['karyawan']} kelebihan karyawan diteruskan ke potongan gaji." : '')
                .(($h['ditunda'] ?? 0) ? " {$h['ditunda']} orang DITUNDA karena masih punya kantong bulan itu yang belum diperiksa — terbit otomatis sesudah diperiksa." : ''));
    }

    public function kecualikan(Request $request, TagihanLaundry $tagihan): RedirectResponse
    {
        $d = $request->validate(['alasan' => ['required', 'string', 'max:500']]);

        return $this->coba(fn () => $this->svc->kecualikan($tagihan, $d['alasan'], $request->user()->id_pengguna), fn () => 'Dikecualikan dari tagihan.');
    }

    public function batalKecuali(TagihanLaundry $tagihan): RedirectResponse
    {
        return $this->coba(fn () => $this->svc->batalKecuali($tagihan), fn () => 'Pengecualian ditarik — kembali jadi draf.');
    }

    // ---- Pengaturan (tarif & kuota) ----

    public function pengaturan(): View
    {
        return view('laundry.pengaturan', [
            'p' => $this->svc->pengaturan(), 'perJenjang' => $this->svc->pengaturanJenjang(),
            'jenjang' => Jenjang::orderBy('urutan')->get(['kode', 'nama']),
            // Kuota khusus per santri (18 Des 2026) + daftar santri aktif untuk pemilih bercari.
            'khusus' => DB::table('kuota_laundry_santri as k')->join('santri as s', 's.id', '=', 'k.id_santri')
                ->leftJoin('kelas as kl', 'kl.id', '=', 's.id_kelas')->leftJoin('users as u', 'u.id_pengguna', '=', 'k.diubah_oleh')
                ->orderBy('s.nama')->get(['k.*', 's.nama', 's.nis', 's.status as status_santri', 'kl.nama as kelas', 'u.nama as pengubah']),
            'opsiSantri' => \App\Models\Santri::where('santri.status', 'aktif')->leftJoin('kelas as kl', 'kl.id', '=', 'santri.id_kelas')
                ->orderBy('santri.nama')->get(['santri.id', 'santri.nama', 'santri.nis', 'kl.nama as kelas'])
                ->map(fn ($s) => ['id' => $s->id, 'label' => $s->nama.' · '.($s->kelas ?? $s->nis ?? '-')])->values(),
            // Peserta laundry karyawan (HRD tahap C) — hanya bila modul HRD menyala.
            'peserta' => config('hrd.aktif') ? PesertaLaundry::with(['karyawan:kode,nama,status', 'pengubah:id_pengguna,nama'])->get()->sortBy(fn ($p) => $p->karyawan?->nama)->values() : null,
            'opsiKaryawan' => config('hrd.aktif') ? Karyawan::where('status', 'aktif')->whereNotNull('jenis_kelamin')->orderBy('nama')->pluck('nama', 'kode')->all() : [],
            // Hanya jenis biaya perilaku Lain-lain yang aktif — jalur penerbitan tagihan lain-lain.
            'opsiJenis' => JenisBiaya::where('status', 'aktif')->orderBy('nama')->get()
                ->filter(fn ($j) => \App\Models\TipeBiaya::perilakuDari($j->tipe) === 'lain')->pluck('nama', 'kode'),
        ]);
    }

    public function simpanPengaturan(Request $request): RedirectResponse
    {
        $jenisSah = JenisBiaya::where('status', 'aktif')->get()->filter(fn ($j) => \App\Models\TipeBiaya::perilakuDari($j->tipe) === 'lain')->pluck('kode')->all();
        $d = $request->validate([
            'tarif_per_kg' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'kuota_ikhwan_kg' => ['required', 'numeric', 'min:0', 'max:999'], 'kuota_akhwat_kg' => ['required', 'numeric', 'min:0', 'max:999'],
            'kuota_karyawan_kg' => ['sometimes', 'required', 'numeric', 'min:0', 'max:999'], 'tarif_karyawan_per_kg' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'kode_jenis_bawaan' => ['nullable', Rule::in($jenisSah)],
            'hari_terbit' => ['required', 'integer', 'between:1,28'],
            'tahan_setelah_periode' => ['nullable', 'integer', 'between:0,24'],
            'terbit_otomatis' => ['nullable', 'boolean'],
            'jenjang' => ['nullable', 'array'], 'jenjang.*.kuota_ikhwan_kg' => ['nullable', 'numeric', 'min:0', 'max:999'],
            'jenjang.*.kuota_akhwat_kg' => ['nullable', 'numeric', 'min:0', 'max:999'],
            'jenjang.*.kode_jenis' => ['nullable', Rule::in($jenisSah)],
            'jenjang.*.aktif' => ['nullable', 'boolean'],
        ]);
        $lama = (array) $this->svc->pengaturan();
        DB::transaction(function () use ($d, $request) {
            DB::table('pengaturan_laundry')->updateOrInsert(['id' => 1], [
                'tarif_per_kg' => Money::of($d['tarif_per_kg']), 'kuota_ikhwan_kg' => Money::of($d['kuota_ikhwan_kg']), 'kuota_akhwat_kg' => Money::of($d['kuota_akhwat_kg']),
                'kode_jenis_bawaan' => $d['kode_jenis_bawaan'] ?? null, 'hari_terbit' => (int) $d['hari_terbit'],
                'terbit_otomatis' => $request->boolean('terbit_otomatis'), 'diubah_oleh' => $request->user()->id_pengguna, 'updated_at' => now(),
                'tahan_setelah_periode' => (int) ($d['tahan_setelah_periode'] ?? 0),
            ] + (isset($d['kuota_karyawan_kg']) ? ['kuota_karyawan_kg' => Money::of($d['kuota_karyawan_kg']),
                'tarif_karyawan_per_kg' => filled($d['tarif_karyawan_per_kg'] ?? null) ? Money::of($d['tarif_karyawan_per_kg']) : null] : []));
            $kodeJenjang = Jenjang::pluck('kode')->all();
            foreach (($d['jenjang'] ?? []) as $kode => $isi) {
                if (! in_array($kode, $kodeJenjang, true)) {
                    continue;
                }
                // Sel kosong = ikut kuota bawaan bagiannya; baris tanpa isian sama sekali dihapus.
                $sel = fn (string $k) => ($isi[$k] ?? '') === '' || $isi[$k] === null ? null : Money::of($isi[$k]);
                [$ikhwan, $akhwat] = [$sel('kuota_ikhwan_kg'), $sel('kuota_akhwat_kg')];
                $jenis = ($isi['kode_jenis'] ?? '') ?: null;
                // Tanpa kiriman 'aktif' (form lama) = tetap aktif; centang dilepas = jenjang tak memakai laundry.
                $aktif = ! array_key_exists('aktif', $isi) || (bool) $isi['aktif'];
                if ($ikhwan === null && $akhwat === null && $jenis === null && $aktif) {
                    DB::table('pengaturan_laundry_jenjang')->where('kode_jenjang', $kode)->delete();
                } else {
                    DB::table('pengaturan_laundry_jenjang')->updateOrInsert(['kode_jenjang' => $kode], ['kuota_ikhwan_kg' => $ikhwan, 'kuota_akhwat_kg' => $akhwat,
                        'kode_jenis' => $jenis, 'aktif' => $aktif, 'updated_at' => now(), 'created_at' => now()]);
                }
            }
        });
        Jejak::catat('ubah_pengaturan_laundry', ['modul' => 'laundry-master', 'id_pengguna' => $request->user()->id_pengguna,
            'detail' => ['lama' => array_intersect_key($lama, array_flip(['tarif_per_kg', 'kuota_ikhwan_kg', 'kuota_akhwat_kg', 'kode_jenis_bawaan', 'hari_terbit', 'terbit_otomatis', 'tahan_setelah_periode', 'kuota_karyawan_kg', 'tarif_karyawan_per_kg'])),
                'baru' => array_intersect_key($d, array_flip(['tarif_per_kg', 'kuota_ikhwan_kg', 'kuota_akhwat_kg', 'kode_jenis_bawaan', 'hari_terbit', 'tahan_setelah_periode', 'kuota_karyawan_kg', 'tarif_karyawan_per_kg'])) + ['terbit_otomatis' => $request->boolean('terbit_otomatis')]]]);

        return back()->with('status', 'Pengaturan laundry disimpan.');
    }

    /** Kuota khusus satu santri: tanpa batas, atau kuota sendiri (kg). Alasan wajib. */
    public function simpanKuotaKhusus(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'id_santri' => ['required', 'integer', Rule::exists('santri', 'id')->where('status', 'aktif')],
            'jenis' => ['required', Rule::in(['tanpa_batas', 'kuota'])],
            'kuota_kg' => ['nullable', 'required_if:jenis,kuota', 'numeric', 'min:0', 'max:999'],
            'alasan' => ['required', 'string', 'max:255'],
        ], ['id_santri.required' => 'Pilih santrinya dulu.', 'id_santri.exists' => 'Santri tidak ditemukan atau tidak aktif.',
            'kuota_kg.required_if' => 'Isi kuota (kg), atau pilih Tanpa batas.', 'alasan.required' => 'Alasan wajib diisi.']);
        $this->svc->aturKhusus((int) $d['id_santri'], $d['jenis'] === 'kuota' ? (string) $d['kuota_kg'] : null, trim($d['alasan']), $request->user()->id_pengguna);

        return back()->with('status', 'Kuota khusus disimpan.');
    }

    public function cabutKuotaKhusus(Request $request, int $santri): RedirectResponse
    {
        $this->svc->cabutKhusus($santri, $request->user()->id_pengguna);

        return back()->with('status', 'Kuota khusus dicabut — santri kembali memakai kuota jenjangnya.');
    }

    /** Daftarkan / ubah karyawan peserta laundry beserta kuota pribadinya (HRD tahap C). */
    public function simpanPeserta(Request $request): RedirectResponse
    {
        abort_unless(config('hrd.aktif'), 404);
        $d = $request->validate([
            'kode_karyawan' => ['required', Rule::exists('karyawan', 'kode')->where('status', 'aktif')],
            'kuota' => ['required', Rule::in(['bawaan', 'tanpa_batas', 'sendiri'])],
            'kuota_pribadi_kg' => ['nullable', 'required_if:kuota,sendiri', 'numeric', 'min:0', 'max:999'],
            'catatan' => ['nullable', 'string', 'max:255'],
        ], ['kode_karyawan.required' => 'Pilih karyawannya dulu.', 'kuota_pribadi_kg.required_if' => 'Isi kuota (kg).']);
        if (! Karyawan::whereKey($d['kode_karyawan'])->whereNotNull('jenis_kelamin')->exists()) {
            return back()->withInput()->with('error', 'Jenis kelamin karyawan ini belum diisi, jadi belum bisa ditentukan laundry ikhwan atau akhwat. Lengkapi di data karyawan.');
        }
        PesertaLaundry::updateOrCreate(['kode_karyawan' => $d['kode_karyawan']], ['aktif' => true, 'tanpa_batas' => $d['kuota'] === 'tanpa_batas',
            'kuota_kg' => $d['kuota'] === 'sendiri' ? Money::of($d['kuota_pribadi_kg']) : null, 'catatan' => $d['catatan'] ?? null, 'diubah_oleh' => $request->user()->id_pengguna]);
        Jejak::catat('peserta_laundry_karyawan', ['modul' => 'laundry-master', 'ref_jenis' => 'Karyawan', 'ref_id' => $d['kode_karyawan'],
            'id_pengguna' => $request->user()->id_pengguna, 'detail' => ['kuota' => $d['kuota'], 'kg' => $d['kuota_pribadi_kg'] ?? null]]);

        return back()->with('status', 'Peserta laundry karyawan disimpan.');
    }

    /** Hentikan kepesertaan: tak bisa menyetor lagi, cucian yang masih di laundry tetap bisa diambil. */
    public function hentikanPeserta(Request $request, string $kode): RedirectResponse
    {
        PesertaLaundry::findOrFail($kode)->update(['aktif' => false, 'diubah_oleh' => $request->user()->id_pengguna]);
        Jejak::catat('henti_laundry_karyawan', ['modul' => 'laundry-master', 'ref_jenis' => 'Karyawan', 'ref_id' => $kode, 'id_pengguna' => $request->user()->id_pengguna]);

        return back()->with('status', 'Kepesertaan laundry dihentikan.');
    }

    /** Nyalakan / matikan terbit otomatis tanpa membuka seluruh Pengaturan Laundry. */
    public function saklarOtomatis(Request $request): RedirectResponse
    {
        $nyala = $request->validate(['aktif' => ['required', 'boolean']])['aktif'];
        $nyala = filter_var($nyala, FILTER_VALIDATE_BOOLEAN);
        $lama = (bool) $this->svc->pengaturan()->terbit_otomatis;
        DB::table('pengaturan_laundry')->where('id', 1)->update([
            'terbit_otomatis' => $nyala, 'diubah_oleh' => $request->user()->id_pengguna, 'updated_at' => now(),
        ]);
        Jejak::catat('ubah_pengaturan_laundry', ['modul' => 'laundry-master', 'id_pengguna' => $request->user()->id_pengguna,
            'detail' => ['lama' => ['terbit_otomatis' => $lama], 'baru' => ['terbit_otomatis' => $nyala]]]);

        return back()->with('status', $nyala ? 'Terbit otomatis DINYALAKAN.' : 'Terbit otomatis DIMATIKAN — tagihan diterbitkan manual.');
    }

    /** Bulan berjalan: siapa yang sudah melewati / mendekati kuota — angka perkiraan, belum ditagih. */
    private function perkiraan(string $periode)
    {
        $pakai = Laundry::where('status', '!=', 'dibatalkan')->whereBetween('diterima_pada', TagihanLaundryService::batas($periode))
            ->selectRaw('id_santri, sum(berat) as kg')->groupBy('id_santri')->pluck('kg', 'id_santri');
        $pakai->forget('');
        $tarif = $this->svc->pengaturan()->tarif_per_kg;

        // Santri berkuota khusus tanpa batas tak pernah ditagih — tak ikut perkiraan.
        $santri = Santri::with('kelas:id,nama')->whereIn('id', $pakai->keys())->get(['id', 'nama', 'nis', 'kode_jenjang', 'id_kelas', 'jenis_kelamin'])
            ->filter(fn ($s) => $this->svc->kuotaSantri($s->id, $s->kode_jenjang, $s->jenis_kelamin) !== null)
            ->map(function ($s) use ($pakai, $tarif) {
                $kuota = $this->svc->kuotaSantri($s->id, $s->kode_jenjang, $s->jenis_kelamin);
                $kg = Money::of($pakai[$s->id]);
                $lebih = Money::gt($kg, $kuota) ? Money::sub($kg, $kuota) : '0.00';

                return (new TagihanLaundry(['id_santri' => $s->id, 'kg_total' => $kg, 'kuota_kg' => $kuota, 'kg_lebih' => $lebih,
                    'nominal' => $tarif !== null ? TagihanLaundryService::nominal($lebih, $tarif) : null, 'status' => 'perkiraan']))->setRelation('santri', $s);
            });
        $karyawan = Karyawan::whereIn('kode', Laundry::whereNotNull('kode_karyawan')->where('status', '!=', 'dibatalkan')
            ->whereBetween('diterima_pada', TagihanLaundryService::batas($periode))->select('kode_karyawan'))->get()
            ->map(function ($k) use ($periode) {
                $r = $this->svc->ringkas($k, $periode);

                return $r['kuota'] === null ? null : (new TagihanLaundry(['kode_karyawan' => $k->kode, 'kg_total' => $r['terpakai'], 'kuota_kg' => $r['kuota'],
                    'kg_lebih' => $r['lebih'], 'nominal' => $r['perkiraan'], 'status' => 'perkiraan']))->setRelation('karyawan', $k);
            })->filter();

        return $santri->concat($karyawan)->sortByDesc(fn ($r) => (float) $r->kg_total / max(0.01, (float) $r->kuota_kg))->values();
    }

    private function coba(\Closure $aksi, \Closure $pesan): RedirectResponse
    {
        try {
            $h = $aksi();
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', $pesan($h));
    }
}
