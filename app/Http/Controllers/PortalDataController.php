<?php

namespace App\Http\Controllers;

use App\Exceptions\AppException;
use App\Models\Santri;
use App\Models\Wali;
use App\Services\PortalWali\IngatPerangkat;
use App\Services\PortalWali\MasukWali;
use App\Services\PortalWali\SesiWali;
use App\Services\PortalWali\UbahDataWali;
use App\Services\Ppsb\Tahap;
use App\Support\AturanPenanggungJawab;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * PORTAL WALI — menu "Data Wali & Santri": melihat seluruh data pribadi yang
 * tercatat, lalu membetulkannya sendiri. Aturannya di UbahDataWali; kewajiban
 * isian ditegakkan di sini, sama seperti controller portal lainnya.
 *
 * Setiap kueri berangkat dari keluarga yang sedang masuk — id santri di alamat
 * hanya memilih di antara anak keluarga itu (selain itu 404).
 */
class PortalDataController extends Controller
{
    /** Ganti email menunggu kode: [peran sasaran, email baru]. */
    private const EMAIL_BARU = 'portal.email_baru';

    private function ubah(Request $request): UbahDataWali
    {
        return new UbahDataWali(SesiWali::wali(), (string) SesiWali::peran($request),
            tanpaKabarStaf: SesiWali::modeVerifikasi($request) !== null);
    }

    private function anak(int $id): Santri
    {
        return Santri::with(['jenjang:kode,nama', 'jalurPendaftaran:kode,nama'])
            ->where('id_wali', SesiWali::wali()->id)->findOrFail($id);
    }

    // ---- Lihat ----

    public function index(Request $request): View
    {
        $wali = SesiWali::wali();
        $anak = Santri::with(['jenjang:kode,nama', 'jalurPendaftaran:kode,nama'])
            ->where('id_wali', $wali->id)->orderBy('nama')->get();

        return view('portal.data', [
            'tab' => $request->query('tab') === 'wali' ? 'wali' : 'santri',
            'anak' => $anak, 'wali' => $wali, 'peranSaya' => SesiWali::peran($request),
        ]);
    }

    // ---- Data santri ----

    public function formSantri(int $id): View|RedirectResponse
    {
        $santri = $this->anak($id);
        if (! UbahDataWali::bolehUbahSantri($santri)) {
            return redirect()->route('portal.data')->with('error', __('Data santri berstatus :status tidak bisa diubah lewat portal. Hubungi bagian kesantrian.',
                ['status' => \App\Support\BahasaPortal::statusSantri((string) $santri->status)]));
        }

        return view('portal.data-santri', ['santri' => $santri]);
    }

    public function simpanSantri(Request $request, int $id): RedirectResponse
    {
        $santri = $this->anak($id);
        // Status dulu, baru isian — santri berstatus akhir tak perlu ditegur soal isian wajib.
        if (! UbahDataWali::bolehUbahSantri($santri)) {
            return redirect()->route('portal.data')->with('error', __('Data santri berstatus :status tidak bisa diubah lewat portal. Hubungi bagian kesantrian.',
                ['status' => \App\Support\BahasaPortal::statusSantri((string) $santri->status)]));
        }
        $data = $request->validate(...self::aturanSantri());

        try {
            $perubahan = $this->ubah($request)->ubahSantri($santri, $data);
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('portal.data', ['tab' => 'santri'])->with('status', $perubahan === []
            ? __('Tidak ada data yang berubah.')
            : __('Data :nama tersimpan (:jumlah isian diubah). Bagian kesantrian sudah diberi tahu.', ['nama' => $santri->nama, 'jumlah' => count($perubahan)]));
    }

    // ---- Data keluarga ----

    public function formKeluarga(Request $request): View
    {
        return view('portal.data-keluarga', ['wali' => SesiWali::wali(), 'peranSaya' => SesiWali::peran($request)]);
    }

    public function simpanKeluarga(Request $request): RedirectResponse
    {
        $data = self::validasiKeluarga($request, SesiWali::wali());

        try {
            $perubahan = $this->ubah($request)->ubahKeluarga($data);
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('portal.data', ['tab' => 'wali'])->with('status', $perubahan === []
            ? __('Tidak ada data yang berubah.')
            : __('Data keluarga tersimpan (:jumlah isian diubah). Bagian kesantrian sudah diberi tahu.', ['jumlah' => count($perubahan)]));
    }

    /**
     * Aturan isian santri — dipakai juga oleh langkah ② verifikasi data. $awalan untuk
     * formulir banyak anak sekaligus ("santri.12.").
     *
     * Nama santri TIDAK diterima dari wali — hanya admin (UbahDataWali::KOLOM_SANTRI_TERKUNCI).
     *
     * @return array{0: array<string,mixed>, 1: array<string,string>, 2: array<string,string>}
     */
    public static function aturanSantri(string $awalan = ''): array
    {
        $aturan = [
            'jenis_kelamin' => ['required', Rule::in(array_keys(UbahDataWali::JENIS_KELAMIN))],
            // Tempat & tanggal lahir wajib (keputusan user 3 Nov 2026).
            'tempat_lahir' => ['required', 'string', 'max:255'],
            'tanggal_lahir' => ['required', 'date', 'before:today'],
            'nisn' => ['nullable', 'string', 'regex:/^[0-9]{1,20}$/'],
            'asal_sekolah' => ['nullable', 'string', 'max:255'],
            'alamat_sekolah_asal' => ['nullable', 'string', 'max:1000'],
            'kepala_sekolah_asal' => ['nullable', 'string', 'max:255'],
            'cp_kepala_sekolah_asal' => ['nullable', 'string', 'max:255'],
            'wali_kelas_asal' => ['nullable', 'string', 'max:255'],
            'cp_wali_kelas_asal' => ['nullable', 'string', 'max:255'],
        ];
        $label = array_map(fn (string $l) => __($l), UbahDataWali::KOLOM_SANTRI);

        return [
            collect($aturan)->mapWithKeys(fn ($a, $k) => [$awalan.$k => $a])->all(),
            [
                'required' => __(':Attribute wajib diisi.'),
                $awalan.'nisn.regex' => __('NISN hanya berisi angka.'),
                $awalan.'tanggal_lahir.before' => __('Tanggal lahir harus sebelum hari ini.'),
            ],
            collect($label)->mapWithKeys(fn ($l, $k) => [$awalan.$k => $l])->all(),
        ];
    }

    /**
     * Isian data keluarga yang sudah lolos aturan (tanpa email) — dipakai juga oleh
     * langkah ① verifikasi data.
     *
     * @param  array{0?: array<string,mixed>, 1?: array<string,string>, 2?: array<string,string>}  $tambahan
     *                                                                                                 [aturan, pesan, label] tambahan (email di langkah verifikasi)
     * @return array<string,mixed>
     */
    public static function validasiKeluarga(Request $request, Wali $wali, array $tambahan = [], bool $emailDiForm = false): array
    {
        // Penanggung jawab boleh diganti siapa pun yang masuk ke akun keluarga (keputusan user 23 Des 2026);
        // kewajiban isian mengikutinya (AturanPenanggungJawab).
        $pj = in_array($request->input('kontak_utama'), MasukWali::PERAN, true) ? (string) $request->input('kontak_utama') : (string) $wali->kontak_utama;
        $aturan = [
            // Tak dikirim (halaman lama yang masih terbuka) = penanggung jawab tetap.
            'kontak_utama' => ['nullable', Rule::in(MasukWali::PERAN)],
            'nik' => ['nullable', 'string', 'regex:/^[0-9]{16}$/'],
            'alamat' => ['nullable', 'string', 'max:1000'],
        ];
        $label = array_map(fn (string $l) => __($l), UbahDataWali::KOLOM_KELUARGA) + ['kontak_utama' => __('penanggung jawab')];
        foreach (MasukWali::PERAN as $p) {
            $aturan += [
                "nama_{$p}" => ['nullable', 'string', 'max:255'],
                "telepon_{$p}" => ['nullable', 'string', 'regex:/^[0-9+\-\s()]{8,20}$/'],
                "pekerjaan_{$p}" => ['nullable', 'string', 'max:255'],
                "pekerjaan_lain_{$p}" => ['nullable', "required_if:pekerjaan_{$p},".Wali::PEKERJAAN_LAIN, 'string', 'max:100'],
                "pendapatan_{$p}" => ['nullable', Rule::in(array_keys(Wali::PENDAPATAN))],
            ];
            // Label isian dalam bahasa wali — bukan lewat labelKeluarga(), yang juga dipakai untuk
            // jejak audit & kabar staf (harus tetap berbahasa Indonesia).
            foreach (['nama', 'telepon', 'pekerjaan', 'pendapatan'] as $j) {
                $label["{$j}_{$p}"] = mb_strtolower(__(':kolom :peran', [
                    'kolom' => __(UbahDataWali::KOLOM_PERAN[$j]), 'peran' => __(Wali::PERAN[$p] ?? $p),
                ]));
            }
        }
        [$aturanTambah, $pesanTambah, $labelTambah] = $tambahan + [[], [], []];
        $aturan = AturanPenanggungJawab::gabung($aturan + $aturanTambah, AturanPenanggungJawab::wajib($pj, '', false));
        // Formulir Data Wali tak memuat email (diganti lewat kode) — penanggung jawab baru harus sudah beremail.
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), $aturan, $pesanTambah + [
            'required' => __(':Attribute wajib diisi.'),
            'required_if' => __('Sebutkan pekerjaannya.'),
            'nik.regex' => __('NIK berisi 16 angka.'),
            'regex' => __(':Attribute tidak sah.'),
        ], $labelTambah + $label);
        $validator->after(function ($v) use ($emailDiForm, $wali, $pj) {
            if (! $emailDiForm && $pj !== $wali->kontak_utama && ! filled($wali->{"email_{$pj}"})) {
                $v->errors()->add('kontak_utama', __('Email :peran belum diisi. Isi dulu lewat tautan "isi email" pada Data :peran, lalu pilih :peran sebagai penanggung jawab.',
                    ['peran' => __(Wali::PERAN[$pj])]));
            }
        });
        $data = $validator->validate();

        if (blank($data['kontak_utama'] ?? null)) {
            unset($data['kontak_utama']);
        }

        // "Lainnya…" menyimpan apa yang diketik wali — sama dengan form pendaftaran.
        foreach (MasukWali::PERAN as $p) {
            if (($data["pekerjaan_{$p}"] ?? null) === Wali::PEKERJAAN_LAIN) {
                $data["pekerjaan_{$p}"] = $data["pekerjaan_lain_{$p}"] ?? null;
            }
            unset($data["pekerjaan_lain_{$p}"]);
        }

        return $data;
    }

    // ---- Ganti email (dibuktikan kode ke alamat BARU) ----

    public function formEmail(string $peran): View
    {
        abort_unless(in_array($peran, MasukWali::PERAN, true), 404);
        $wali = SesiWali::wali();

        return view('portal.data-email', [
            'peran' => $peran, 'label' => Wali::PERAN[$peran],
            'nama' => $wali->{"nama_{$peran}"}, 'emailLama' => $wali->{"email_{$peran}"},
        ]);
    }

    public function kirimKodeEmail(Request $request, string $peran, MasukWali $masuk): RedirectResponse
    {
        abort_unless(in_array($peran, MasukWali::PERAN, true), 404);
        $data = $request->validate(['email' => ['required', 'email', 'max:255']], [
            'required' => __('Email baru wajib diisi.'), 'email' => __('Alamat email tidak sah.'),
        ]);

        try {
            $email = $this->ubah($request)->periksaEmailBaru($peran, $data['email']);
            $kodeUji = $masuk->mintaKode($email, 'ganti_email', $request->ip());
        } catch (AppException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        $request->session()->put(self::EMAIL_BARU, [$peran, $email]);

        return redirect()->route('portal.data.email.kode')->with('kode_uji', $kodeUji);
    }

    public function formKodeEmail(Request $request): View|RedirectResponse
    {
        [$peran, $email] = $request->session()->get(self::EMAIL_BARU) + [null, null];
        if (! $email) {
            return redirect()->route('portal.data', ['tab' => 'wali']);
        }

        return view('portal.data-email-kode', [
            'peran' => $peran, 'label' => Wali::PERAN[$peran] ?? $peran,
            'tujuan' => $email, 'menit' => MasukWali::MENIT,
            'sisaJeda' => app(MasukWali::class)->sisaJeda($email, 'ganti_email'),
        ]);
    }

    public function kirimUlangKodeEmail(Request $request, MasukWali $masuk): RedirectResponse
    {
        [, $email] = $request->session()->get(self::EMAIL_BARU) + [null, null];
        if (! $email) {
            return redirect()->route('portal.data', ['tab' => 'wali']);
        }
        try {
            $kodeUji = $masuk->mintaKode($email, 'ganti_email', $request->ip());
        } catch (AppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('portal.data.email.kode')->with('kode_uji', $kodeUji)->with('status', __('Kode baru sudah dikirim. Kode sebelumnya tidak berlaku lagi.'));
    }

    public function konfirmasiEmail(Request $request, MasukWali $masuk, IngatPerangkat $perangkat): RedirectResponse
    {
        [$peran, $email] = $request->session()->get(self::EMAIL_BARU) + [null, null];
        if (! $email) {
            return redirect()->route('portal.data', ['tab' => 'wali']);
        }
        $data = $request->validate(['kode' => ['required', 'string', 'max:10']]);
        if (! $masuk->periksa($email, 'ganti_email', $data['kode'])) {
            return back()->with('error', __('Kode salah atau sudah kedaluwarsa. Periksa lagi, atau minta kode baru.'));
        }

        // Perangkat ini diingat? Penggantian email mencabut SEMUA perangkat keluarga
        // (Wali::booted) — yang sedang dipakai, oleh orang yang baru saja membuktikan
        // email barunya, diingat ulang supaya tak ikut terlempar keluar.
        $diingat = $perangkat->kenali($request) !== null;

        try {
            $this->ubah($request)->gantiEmail($peran, $email);
        } catch (AppException $e) {
            $request->session()->forget(self::EMAIL_BARU);

            return redirect()->route('portal.data', ['tab' => 'wali'])->with('error', $e->getMessage());
        }
        $request->session()->forget(self::EMAIL_BARU);
        // Mode verifikasi: kembali ke langkah ① (email di sana diketik langsung, jalur ini
        // hanya terbuka bila wali membuka menu Data lewat alamat).
        if (SesiWali::modeVerifikasi($request)) {
            return redirect()->route('portal.verifikasi.wali')->with('status', __('Email diganti dan terbukti aktif.'));
        }
        if ($diingat) {
            $perangkat->ingat(SesiWali::wali()->refresh(), (string) SesiWali::peran($request), $request);
        }

        return redirect()->route('portal.data', ['tab' => 'wali'])->with('status',
            __('Email :peran diganti menjadi :email. Perangkat lain harus masuk ulang dengan kode.', [
                'peran' => mb_strtolower(__(Wali::PERAN[$peran])), 'email' => $email,
            ]));
    }
}
