<?php

namespace App\Services\PembayaranOnline;

use App\Exceptions\AppException;
use App\Exceptions\VaMasihAktif;
use App\Models\CoaDetail;
use App\Models\CompanySettings;
use App\Models\PengaturanVaBsi;
use App\Models\TagihanSantri;
use App\Models\TransaksiGateway;
use App\Models\Wali;
use App\Services\Modules\AutoDebetService;
use App\Services\Modules\DompetService;
use App\Services\Ledger\PostingService;
use App\Services\Modules\PembayaranSantriService;
use App\Services\PortalWali\KabarWali;
use App\Services\PortalWali\PembayaranPortal;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * PEMBAYARAN ONLINE PORTAL WALI LEWAT DOKU (DOKU Checkout, Virtual Account saja — keputusan user
 * 16 Des 2026; sebelumnya Midtrans, yang tak pernah aktif di produksi).
 *
 * Dua alur, sama dengan aturan portal yang sudah ada:
 *  • ISI DOMPET WALI — keluarga yang punya santri aktif.
 *  • BAYAR TAGIHAN — satu tagihan, atau beberapa sekaligus (keranjang).
 *
 * Tiga tahap:
 *  1. mulai*()   — pesanan `transaksi_gateway` + halaman bayar DOKU. Tak ada jurnal,
 *                  tak ada saldo; nominalnya cuma "dipesan".
 *  2. sinkron()  — status DITANYAKAN ULANG ke API Cek Status DOKU (bukan dipercaya dari
 *                  isi notifikasi). Dipanggil notifikasi, halaman pesanan, & batal.
 *  3. bukukan()  — saat SUCCESS: top-up / pembayaran lahir LANGSUNG terverifikasi beserta
 *                  jurnalnya (JurnalGateway). Pesanan yang sudah lunas tak pernah diproses
 *                  ulang, jadi notifikasi ganda aman.
 *
 * Biaya VA ditanggung wali: total = nominal + biaya; saldo/tagihan bertambah utuh sebesar nominal.
 */
class PembayaranOnline
{
    public const MIN_ISI_DOMPET = 10000;

    /** channel.id DOKU → kode bank singkat (TransaksiGateway::LABEL_BANK). */
    private const BANK = [
        'VIRTUAL_ACCOUNT_BCA' => 'bca', 'VIRTUAL_ACCOUNT_BANK_MANDIRI' => 'mandiri', 'VIRTUAL_ACCOUNT_BANK_SYARIAH_MANDIRI' => 'bsi',
        'VIRTUAL_ACCOUNT_BRI' => 'bri', 'VIRTUAL_ACCOUNT_BNI' => 'bni', 'VIRTUAL_ACCOUNT_BANK_PERMATA' => 'permata',
        'VIRTUAL_ACCOUNT_BANK_CIMB' => 'cimb', 'VIRTUAL_ACCOUNT_BANK_DANAMON' => 'danamon', 'VIRTUAL_ACCOUNT_BTN' => 'btn',
        'VIRTUAL_ACCOUNT_DOKU' => 'doku', 'VIRTUAL_ACCOUNT_BJB' => 'bjb', 'VIRTUAL_ACCOUNT_BSS' => 'bss', 'VIRTUAL_ACCOUNT_BNC' => 'bnc',
    ];

    /**
     * Pesanan yang DOKU belum kenal (wali tak pernah memilih bank) ditutup sendiri setelah batas bayarnya
     * lewat sejauh ini — supaya tak terus "memesan" sisa tagihan. Bila ternyata kemudian dibayar juga,
     * notifikasinya tetap dibukukan (lihat sinkron(bukaUlang)).
     */
    private const TUTUP_SESUDAH_MENIT = 60;

    /** Penyedia VA => saklarnya di MetodeBayar. Alur & pembukuannya satu; yang berbeda klien, akun, dan biayanya. */
    public const PENYEDIA = ['doku' => 'online', 'bsi' => 'bsi'];

    public function __construct(private readonly KlienDoku $klien = new KlienDoku, private readonly KlienMaja $maja = new KlienMaja) {}

    /** Batas bayar VA yang boleh dipilih di layar DOKU (menit): 15 menit sampai 7 hari. */
    public const MENIT_BATAS_MIN = 15;

    public const MENIT_BATAS_MAKS = 10080;

    /**
     * Batas bayar VA dalam menit — pilihan di KEUANGAN › Pengaturan Payment Gateway › DOKU; kosong = `.env`
     * DOKU_KEDALUWARSA_JAM (bawaan 24 jam). Dikirim ke DOKU (payment_due_date) dan dicatat sebagai kedaluwarsa_pada.
     */
    public static function menitKedaluwarsa(string $penyedia = 'doku'): int
    {
        if ($penyedia === 'bsi') {
            return (int) PengaturanVaBsi::kini()->menit_kedaluwarsa ?: 1440;
        }
        $menit = (int) CompanySettings::whereKey(1)->value('menit_kedaluwarsa_va');

        return $menit > 0 ? $menit : max(1, (int) config('services.doku.kedaluwarsa_jam')) * 60;
    }

    /** Biaya VA yang berlaku saat ini — diatur di layar DOKU (TarifVa); belum diatur = angka `.env`. */
    public static function biaya(string $penyedia = 'doku'): string
    {
        return $penyedia === 'bsi' ? Money::of(TarifVaBsi::berlaku(TarifVaBsi::BIAYA) ?? '0') : TarifVa::berlaku();
    }

    /** Kunci terpasang + akun penampung & akun biaya ada. Bila tidak, tombol bayar online tak ditampilkan. */
    public static function siap(string $penyedia = 'doku'): bool
    {
        if ($penyedia === 'bsi') {
            return self::kurangBsi() === [];
        }
        if (! KlienDoku::siap()) {
            return false;
        }

        return AkunTransit::sah(self::kodeRekening()) && CoaDetail::whereKey(self::akunBiaya())->exists();
    }

    /** @return list<string> yang masih harus dilengkapi sebelum VA BSI bisa dipakai — ditampilkan di layar BSI */
    public static function kurangBsi(): array
    {
        $p = PengaturanVaBsi::kini();

        return array_values(array_filter([
            KlienMaja::siap() ? null : 'Kunci Maja di server',
            AkunTransit::sah($p->kode_coa_penampung) ? null : 'Akun penampung VA BSI',
            $p->panjang_va ? null : 'Panjang nomor VA',
            TarifVaBsi::berlaku(TarifVaBsi::BIAYA) !== null ? null : 'Biaya layanan VA BSI (isi 0 bila gratis)',
            CoaDetail::whereKey(self::akunBiaya('bsi'))->exists() ? null : 'Akun Titipan Biaya Admin VA',
        ]));
    }

    /**
     * Akun penampung VA (uang dalam perjalanan, bukan rekening — lihat AkunTransit): pilihan di layar DOKU / BSI;
     * DOKU kosong = `.env` / bawaan.
     * Dibaca saat dipakai — mengganti akun di layar langsung berlaku untuk pembukuan berikutnya.
     */
    public static function kodeRekening(string $penyedia = 'doku'): string
    {
        if ($penyedia === 'bsi') {
            return (string) PengaturanVaBsi::kini()->kode_coa_penampung;
        }

        return (string) (CompanySettings::whereKey(1)->value('kode_coa_doku') ?: config('services.doku.kode_rekening'));
    }

    /**
     * Nama bank VA yang ditawarkan (ikut `DOKU_METODE_VA`, urutan sama) — untuk keterangan di portal, supaya
     * wali tak dijanjikan bank yang belum aktif di akun DOKU.
     *
     * @return list<string>
     */
    public static function namaBank(): array
    {
        return array_values(array_unique(array_filter(array_map(
            fn ($kanal) => TransaksiGateway::LABEL_BANK[self::BANK[$kanal] ?? ''] ?? null,
            (array) config('services.doku.metode_va'),
        ))));
    }

    /** Titipan biaya admin VA: pilihan di layar DOKU; kosong = `.env` / bawaan. */
    public static function akunBiaya(string $penyedia = 'doku'): string
    {
        if ($penyedia === 'bsi' && ($akun = PengaturanVaBsi::kini()->kode_coa_titipan_biaya)) {
            return (string) $akun;
        }

        return (string) (CompanySettings::whereKey(1)->value('kode_coa_titipan_biaya_va') ?: config('services.doku.akun_biaya'));
    }

    /** Akun Pendapatan Selisih Biaya Layanan; BSI kosong = sama dengan DOKU. */
    public static function akunSelisih(string $penyedia = 'doku'): ?string
    {
        return ($penyedia === 'bsi' ? PengaturanVaBsi::kini()->kode_coa_selisih : null) ?: SettlementGateway::akunSelisih();
    }

    /** Siap DAN dinyalakan admin (MetodeBayar) — yang menentukan tombol VA tampil untuk wali. Null = salah satu saja. */
    public static function tersedia(?string $penyedia = null): bool
    {
        if ($penyedia === null) {
            return self::tersedia('doku') || self::tersedia('bsi');
        }

        return self::siap($penyedia) && \App\Support\MetodeBayar::aktif(self::PENYEDIA[$penyedia]);
    }

    /**
     * Pilihan VA untuk wali, termurah lebih dulu (biaya sama → BSI dulu). Satu pilihan = tak perlu ditanyakan.
     *
     * @return list<array{kode:string,label:string,ket:string,biaya:int}>
     */
    public static function pilihan(): array
    {
        $bsi = self::tersedia('bsi');
        $daftar = [];
        if ($bsi) {
            $daftar[] = ['kode' => 'bsi', 'label' => __('VA BSI'), 'ket' => __('Bayar lewat Virtual Account :bank.', ['bank' => 'BSI']), 'biaya' => (int) self::biaya('bsi')];
        }
        if (self::tersedia('doku')) {
            // VA BSI langsung sudah ditawarkan → BSI lewat DOKU tak disebut lagi supaya wali tak bingung.
            $bank = $bsi ? array_values(array_diff(self::namaBank(), ['BSI'])) : self::namaBank();
            $daftar[] = ['kode' => 'doku', 'label' => $bsi ? __('VA bank lain') : __('Online (VA)'),
                'ket' => $bank === [] ? '' : __('Bayar lewat Virtual Account :bank.', ['bank' => implode(', ', $bank)]), 'biaya' => (int) self::biaya()];
        }
        usort($daftar, fn ($a, $b) => $a['biaya'] <=> $b['biaya']);

        return $daftar;
    }

    /** Penyedia untuk pesanan baru. Tak disebut (formulir lama) → pilihan pertama; tak ada yang nyala → doku (ditolak assertSiap). */
    private static function pilih(?string $penyedia): string
    {
        return isset(self::PENYEDIA[$penyedia ?? '']) ? $penyedia : (self::pilihan()[0]['kode'] ?? 'doku');
    }

    /** Sebutan di jurnal & keterangan. */
    public static function label(string $penyedia): string
    {
        return $penyedia === 'bsi' ? 'VA BSI' : 'VA DOKU';
    }

    // ---- 1. Pesanan ----

    /** @param  array{id:int,peran:string}  $pencatat */
    public function mulaiIsiDompet(Wali $wali, array $pencatat, string $nominal, ?string $penyedia = null): TransaksiGateway
    {
        $penyedia = self::pilih($penyedia);
        $this->assertSiap($penyedia, $wali);
        if (! PembayaranPortal::keluargaBerdompet($wali->id)) {
            throw new AppException(422, __('Dompet aktif setelah anak Anda berstatus santri aktif.'));
        }
        $nominal = $this->rupiahBulat($nominal);
        if (Money::lt($nominal, (string) self::MIN_ISI_DOMPET)) {
            throw new AppException(422, __('Isi saldo online minimal :nominal.', ['nominal' => 'Rp '.number_format(self::MIN_ISI_DOMPET, 0, ',', '.')]));
        }

        return $this->buatPesanan($wali, $pencatat, null, $nominal, 'Isi Dompet Wali', penyedia: $penyedia);
    }

    /**
     * Donasi lewat VA (18 Des 2026) — terbuka untuk semua wali, tak perlu anak aktif.
     *
     * @param  array{id:int,peran:string}  $pencatat
     */
    public function mulaiDonasi(Wali $wali, array $pencatat, \App\Models\ProgramDonasi $program, string $nominal, ?string $penyedia = null): TransaksiGateway
    {
        $penyedia = self::pilih($penyedia);
        $this->assertSiap($penyedia, $wali);
        $nominal = $this->rupiahBulat($nominal);
        (new \App\Services\Modules\ProgramDonasiService)->assertBisaDonasi($program, $nominal, self::MIN_ISI_DOMPET);
        \App\Services\Modules\ProgramDonasiService::tujuan($program);

        return $this->buatPesanan($wali, $pencatat, null, $nominal, 'Donasi: '.$program->judul, null, $program->id, $penyedia);
    }

    /** @param  array{id:int,peran:string}  $pencatat */
    public function mulaiBayarTagihan(Wali $wali, array $pencatat, TagihanSantri $tagihan, string $nominal, ?string $penyedia = null): TransaksiGateway
    {
        $penyedia = self::pilih($penyedia);
        $this->assertSiap($penyedia, $wali);
        $tagihan->loadMissing(['santri', 'jenis']);
        if (! $tagihan->santri || $tagihan->santri->id_wali !== $wali->id) {
            throw new AppException(404, __('Tagihan tidak ditemukan.'));
        }
        [$alur, $alasan] = PembayaranPortal::alur($tagihan);
        if (! PembayaranPortal::bisaTransfer($alur)) {
            throw new AppException(422, $alasan ?? __('Tagihan ini dibayar dari Dompet Wali, bukan lewat pembayaran online.'));
        }

        $nominal = $this->rupiahBulat($nominal);
        $periksa = function () use ($tagihan, $nominal) {
            $tagihan->refresh();
            $ruang = PembayaranPortal::ruang($tagihan);
            if (Money::isZero($ruang)) {
                throw new AppException(422, __('Tagihan ini').': '.__(PembayaranPortal::PESAN_RUANG_HABIS));
            }
            if (Money::lte($nominal, '0') || Money::gt($nominal, $ruang)) {
                throw new AppException(422, __('Nominal melebihi sisa tagihan yang belum tercatat (:nominal).', ['nominal' => 'Rp '.number_format((float) $ruang, 0, ',', '.')]));
            }
            PembayaranPortal::assertPenuh($tagihan, $nominal);
            PembayaranPortal::assertTermin($tagihan, $nominal);
            PembayaranPortal::assertUangPangkalDulu($tagihan);
        };

        // Satu tagihan, satu VA yang hidup: pesanan lama dibatalkan supaya wali tak membayar dua VA untuk tagihan
        // yang sama — TETAPI baru sesudah pesanan baru lolos pemeriksaan (audit PPSB 22 Des 2026). Dulu VA lama
        // dibatalkan lebih dulu, sehingga pesanan baru yang ditolak (mis. nominal melebihi termin) ikut
        // menghilangkan VA yang sah. Pemeriksaan dicoba dalam transaksi yang selalu digulung balik, seolah VA lama
        // sudah batal (ruangnya ikut dihitung).
        $lamaList = TransaksiGateway::where('id_tagihan', $tagihan->id)->where('status', 'menunggu')->get();
        if ($lamaList->isNotEmpty()) {
            DB::beginTransaction();
            try {
                TransaksiGateway::whereKey($lamaList->modelKeys())->update(['status' => 'batal']);
                $periksa();
            } finally {
                DB::rollBack();
            }
            foreach ($lamaList as $lama) {
                $this->batalkan($lama);
            }
        }
        $periksa();

        $nama = \App\Http\Controllers\PortalKeluargaController::namaTagihan($tagihan).' — '.$tagihan->santri->nama;

        return $this->buatPesanan($wali, $pencatat, $tagihan, $nominal, $nama, penyedia: $penyedia);
    }

    /**
     * SATU VA untuk beberapa tagihan (keranjang). Biaya VA dipungut sekali.
     *
     * @param  array{id:int,peran:string}  $pencatat
     * @param  array<int|string,int|string>  $isian  [id_tagihan => nominal]
     */
    public function mulaiBayarKelompok(Wali $wali, array $pencatat, array $isian, ?string $penyedia = null): TransaksiGateway
    {
        $penyedia = self::pilih($penyedia);
        $this->assertSiap($penyedia, $wali);
        $portal = PembayaranPortal::dari($wali, $pencatat['peran']);
        $k = $portal->keranjang($isian);
        if (! in_array('online', $k['cara'], true)) {
            throw new AppException(422, __('Tagihan-tagihan ini tidak bisa dibayar online. Tagihan santri aktif dibayar dari Dompet Wali.'));
        }

        // VA lama yang menyentuh salah satu tagihan ini dibatalkan dulu (satu tagihan, satu VA hidup).
        $ids = $k['tagihan']->pluck('id');
        $lama = TransaksiGateway::where('status', 'menunggu')->where(fn ($q) => $q->whereIn('id_tagihan', $ids)
            ->orWhereHas('rincian', fn ($r) => $r->whereIn('id_tagihan', $ids)))->get();
        foreach ($lama as $l) {
            $this->batalkan($l);
        }
        if ($lama->isNotEmpty()) {
            $k = $portal->keranjang($isian); // ruangnya berubah sesudah pembatalan
        }

        foreach ($k['nominal'] as $n) {
            $this->rupiahBulat($n);
        }
        $nama = $k['tagihan']->count().' tagihan — '.$k['tagihan']->pluck('santri.nama')->unique()->implode(', ');

        return $this->buatPesanan($wali, $pencatat, null, Money::of($k['total']), $nama, $k, penyedia: $penyedia);
    }

    /**
     * @param  array{id:int,peran:string}  $pencatat
     * @param  array{tagihan:\Illuminate\Support\Collection, nominal:array<int,string>}|null  $keranjang
     */
    private function buatPesanan(Wali $wali, array $pencatat, ?TagihanSantri $tagihan, string $nominal, string $nama, ?array $keranjang = null, ?int $idProgram = null, string $penyedia = 'doku'): TransaksiGateway
    {
        $biaya = self::biaya($penyedia);
        $menit = self::menitKedaluwarsa($penyedia);
        $t = DB::transaction(function () use ($wali, $pencatat, $tagihan, $nominal, $biaya, $menit, $keranjang, $idProgram, $penyedia) {
            if ($penyedia === 'bsi') {
                // Ayah & ibu menekan bayar bersamaan: yang kedua menunggu di sini, lalu melihat pesanan yang pertama.
                Wali::whereKey($wali->id)->lockForUpdate()->first();
                if ($aktif = TransaksiGateway::where('penyedia', 'bsi')->where('id_wali', $wali->id)->where('status', 'menunggu')->first()) {
                    throw new VaMasihAktif($aktif);
                }
            }
            $t = TransaksiGateway::create([
                'order_id' => 'AW-'.now()->format('ymdHis').'-'.Str::upper(Str::random(6)),
                'jenis' => $idProgram ? 'donasi' : ($keranjang ? 'bayar_kelompok' : ($tagihan ? 'bayar_tagihan' : 'isi_dompet')),
                'id_program_donasi' => $idProgram, 'penyedia' => $penyedia,
                'id_wali' => $wali->id, 'peran' => $pencatat['peran'],
                'id_tagihan' => $tagihan?->id, 'nominal' => $nominal, 'biaya' => $biaya, 'total' => Money::add($nominal, $biaya),
                'status' => 'menunggu', 'kedaluwarsa_pada' => now()->addMinutes($menit),
            ]);
            foreach ($keranjang['tagihan'] ?? [] as $kt) {
                $t->rincian()->create(['id_tagihan' => $kt->id, 'nominal' => $keranjang['nominal'][$kt->id]]);
            }
            if ($penyedia === 'bsi') {
                $t->update(['nomor_va' => KlienMaja::nomorVa($wali), 'bank' => 'bsi']);
            }

            return $t;
        });

        // Satu baris per tagihan di halaman DOKU (jumlahnya = order.amount).
        $item = $keranjang
            ? $keranjang['tagihan']->map(fn ($kt) => [
                'id' => 'T'.$kt->id, 'price' => (int) $keranjang['nominal'][$kt->id], 'quantity' => 1,
                'name' => mb_substr(\App\Http\Controllers\PortalKeluargaController::namaTagihan($kt).' — '.$kt->santri->nama, 0, 50),
            ])->values()->all()
            : [['id' => 'NOMINAL', 'price' => (int) $nominal, 'quantity' => 1, 'name' => mb_substr($nama, 0, 50)]];
        if (Money::gtZero($biaya)) {
            $item[] = ['id' => 'BIAYA-VA', 'price' => (int) $biaya, 'quantity' => 1, 'name' => 'Biaya layanan Virtual Account'];
        }

        $email = (string) $wali->{'email_'.$pencatat['peran']};
        if ($penyedia === 'bsi') {
            try {
                $t->update(['nomor_invoice' => $this->maja->daftar($t,
                    mb_substr((string) ($wali->{'nama_'.$pencatat['peran']} ?: $wali->nama), 0, 50),
                    // Email wajib menurut Maja; wali tanpa email memakai alamat pengirim pesantren.
                    $email ?: (string) config('mail.from.address'),
                    array_map(fn ($i) => ['description' => $i['name'], 'qty' => 1, 'unitPrice' => $i['price'], 'amount' => $i['price']], $item))]);
            } catch (AppException $e) {
                $t->update(['status' => 'gagal', 'catatan' => 'VA BSI gagal diterbitkan: '.$e->getMessage()]);
                throw $e;
            }

            return $t;
        }
        try {
            $bayar = $this->klien->buatCheckout([
                'order' => [
                    'amount' => (int) $t->total, 'invoice_number' => $t->order_id, 'currency' => 'IDR',
                    // Tombol "kembali ke merchant" DOKU → halaman pesanan, yang lalu menunggu konfirmasinya.
                    'callback_url' => route('portal.online.lihat', [$t->order_id, 'dari' => 'doku']),
                    'auto_redirect' => true, 'line_items' => $item,
                ],
                'payment' => [
                    'payment_due_date' => $menit,
                    'payment_method_types' => array_values((array) config('services.doku.metode_va')),
                ],
                'customer' => array_filter([
                    'id' => 'W'.$wali->id,
                    'name' => mb_substr((string) ($wali->{'nama_'.$pencatat['peran']} ?: $wali->nama), 0, 50),
                    'email' => $email ?: null,
                ]),
            ]);
        } catch (AppException $e) {
            $t->update(['status' => 'gagal', 'catatan' => 'Halaman bayar DOKU gagal dibuat: '.$e->getMessage()]);
            throw $e;
        }
        $t->update(['token_bayar' => $bayar['token'], 'url_bayar' => $bayar['url'], 'request_id' => $bayar['request_id']]);

        return $t;
    }

    // ---- 2. Status ----

    /**
     * Tanyakan status ke DOKU lalu terapkan. Tak dikenal → null.
     *
     * `$bukaUlang` (notifikasi DOKU): pesanan yang di sisi kita sudah batal/kedaluwarsa tetap dibukukan bila
     * DOKU menyatakan LUNAS — uangnya sudah diterima (pembatalan di DOKU bisa saja tak berlaku), dan
     * bukukan() menitipkan kelebihannya ke Dompet Wali, jadi tak ada yang dobel.
     */
    public function sinkron(string $id, bool $bukaUlang = false): ?TransaksiGateway
    {
        $t = TransaksiGateway::where('order_id', $id)->first();
        $bolehDiperiksa = $t && ($t->status === 'menunggu' || ($bukaUlang && in_array($t->status, ['batal', 'kedaluwarsa'], true)));
        if (! $bolehDiperiksa) {
            return $t;
        }

        $t = $this->terapkan($t, $this->tanya($t), $bukaUlang);

        // Maja hanya mengenal batas TANGGAL: lewat batas jam/menit, VA-nya kita batalkan (sekali lagi ditanya dulu).
        // Kecuali Maja baru saja mengabari pembayaran: tunggu sampai sehari, jangan membatalkan invoice yang dibayar.
        $baruDikabari = $t->notifikasi_pada?->gt(now()->subDay()) ?? false;

        return $t->penyedia === 'bsi' && $t->status === 'menunggu' && $t->kedaluwarsa_pada?->isPast() && ! $baruDikabari
            ? $this->batalkan($t, 'Lewat batas bayar.', 'kedaluwarsa') : $t;
    }

    /** Status menurut penyedianya, dalam bentuk yang sama (lihat KlienMaja::status). */
    private function tanya(TransaksiGateway $t): array
    {
        return $t->penyedia === 'bsi' ? $this->maja->status($t) : $this->klien->status($t->order_id);
    }

    /**
     * Pemeriksaan berkala VA BSI (jadwal tiap 5 menit): yang lewat batas bayar ditutup, yang sudah diberitahukan
     * Maja tetapi waktu itu belum terbaca lunas ditanyakan lagi sampai sehari. Gagal satu tak menghentikan yang lain.
     *
     * @return array{diperiksa:int,lunas:int,gagal:int}
     */
    public function periksaBsi(): array
    {
        $h = ['diperiksa' => 0, 'lunas' => 0, 'gagal' => 0];
        $daftar = TransaksiGateway::where('penyedia', 'bsi')->where(fn ($q) => $q
            ->where(fn ($m) => $m->where('status', 'menunggu')->where('kedaluwarsa_pada', '<', now()))
            ->orWhere(fn ($n) => $n->whereIn('status', ['menunggu', 'batal', 'kedaluwarsa'])->where('notifikasi_pada', '>', now()->subDay())))
            ->orderBy('updated_at')->limit(50)->pluck('order_id');
        foreach ($daftar as $id) {
            $h['diperiksa']++;
            try {
                $h['lunas'] += $this->sinkron($id, bukaUlang: true)?->status === 'lunas' ? 1 : 0;
            } catch (\Throwable $e) {
                $h['gagal']++;
                Log::warning('Pemeriksaan VA BSI gagal', ['order_id' => $id, 'pesan' => $e->getMessage()]);
            }
        }

        return $h;
    }

    /**
     * Pemeriksaan berkala VA DOKU (jadwal tiap 5 menit) — cadangan bila notifikasi DOKU tak pernah sampai & wali tak
     * membuka halaman pesanannya (audit SANAD 31 Des 2026). Yang sudah ditutup di sisi kita ikut ditanyakan sampai dua
     * jam sesudah batas bayar: pembatalan di DOKU bisa saja tak berlaku. DOKU tak terjangkau tiga kali → berhenti,
     * dicoba lagi pada putaran berikutnya.
     *
     * @return array{diperiksa:int,lunas:int,gagal:int}
     */
    public function periksaDoku(): array
    {
        $h = ['diperiksa' => 0, 'lunas' => 0, 'gagal' => 0];
        if (! KlienDoku::siap()) {
            return $h;
        }
        $daftar = TransaksiGateway::where('penyedia', 'doku')->where('created_at', '<', now()->subMinutes(5))
            // Yang menggantung lewat sehari dilepas, supaya antreannya tak dipenuhi pesanan lama yang tak pernah selesai.
            ->where(fn ($q) => $q->where(fn ($m) => $m->where('status', 'menunggu')
                ->where(fn ($b) => $b->whereNull('kedaluwarsa_pada')->orWhere('kedaluwarsa_pada', '>', now()->subDay())))
                ->orWhere(fn ($t) => $t->whereIn('status', ['batal', 'kedaluwarsa'])->where('kedaluwarsa_pada', '>', now()->subHours(2))))
            ->orderBy('kedaluwarsa_pada')->limit(100)->pluck('order_id');
        foreach ($daftar as $id) {
            $h['diperiksa']++;
            try {
                $h['lunas'] += $this->sinkron($id, bukaUlang: true)?->status === 'lunas' ? 1 : 0;
            } catch (\Throwable $e) {
                Log::warning('Pemeriksaan VA DOKU gagal', ['order_id' => $id, 'pesan' => $e->getMessage()]);
                if (++$h['gagal'] >= 3) {
                    break;
                }
            }
        }

        return $h;
    }

    /**
     * Tagihan YATIM di Maja (audit SANAD 31 Des 2026): sambungan putus sesudah Maja menerima pendaftaran, sehingga
     * pesanannya di sini `gagal` tanpa nomor invoice padahal tagihannya hidup dan bisa dibayar. Saat notifikasinya datang
     * dengan nomor invoice yang tak kita kenal, pesanan gagal keluarga itu dicocokkan — dan hanya dipasangkan bila Maja
     * sendiri (inquiry) membenarkan nomor invoice, nomor VA, DAN nominalnya. Isi notifikasi tak pernah dipercaya.
     *
     * @throws AppException Maja tak terjangkau — notifikasi dijawab gagal supaya dikirim ulang
     */
    public function pasangkanYatim(string $nomorInvoice, string $nomorVa): ?TransaksiGateway
    {
        $calon = TransaksiGateway::where('penyedia', 'bsi')->where('nomor_va', $nomorVa)->whereNull('nomor_invoice')
            ->where('status', 'gagal')->where('created_at', '>', now()->subDays(3))->latest('id')->limit(5)->get()->unique('total');
        foreach ($calon as $t) {
            $t->nomor_invoice = $nomorInvoice; // belum disimpan: hanya untuk bertanya
            $s = $this->maja->status($t);
            if (($s['order']['invoice_number'] ?? '') !== $t->order_id || ! Money::eq((string) $s['order']['amount'], $t->total)) {
                continue;
            }
            // `kedaluwarsa` + notifikasi_pada: dibukukan sinkron(bukaUlang), atau ditanyakan lagi oleh periksaBsi().
            $dapat = TransaksiGateway::whereKey($t->id)->where('status', 'gagal')->whereNull('nomor_invoice')->update([
                'nomor_invoice' => $nomorInvoice, 'status' => 'kedaluwarsa', 'notifikasi_pada' => now(),
                'catatan' => 'Sambungan ke Maja terputus saat VA dibuat; dipasangkan lewat notifikasi pembayaran.',
            ]);
            if ($dapat) {
                Log::warning('Tagihan yatim Maja dipasangkan', ['order_id' => $t->order_id, 'nomor' => $nomorInvoice]);
            }

            return $t->fresh();
        }

        return null;
    }

    /** Batalkan pesanan yang belum dibayar — kecuali ternyata sudah lunas di DOKU. */
    public function batalkan(TransaksiGateway $t, string $catatan = 'Dibatalkan wali / diganti pesanan baru.', string $menjadi = 'batal'): TransaksiGateway
    {
        if ($t->status !== 'menunggu') {
            return $t;
        }
        // Lebih dulu: barangkali sudah dibayar.
        $t = $this->terapkan($t, $this->tanya($t));
        // Lunas di penyedia tetapi nominalnya tak cocok (terapkan) → uangnya ADA; jangan dibatalkan, periksa manual.
        if ($t->status !== 'menunggu' || $t->status_penyedia === 'SUCCESS') {
            return $t;
        }
        if ($t->penyedia === 'bsi') {
            $this->maja->batalkan($t);
        } else {
            $this->klien->batalkan($t->order_id, $t->request_id, $catatan);
        }
        $jawaban = $this->tanya($t);
        $t = $this->terapkan($t, $jawaban);
        // VA BSI: nomornya dipakai lagi oleh pesanan berikutnya, jadi baru dilepas bila Maja benar-benar menutupnya.
        if ($t->penyedia === 'bsi' && $t->status === 'menunggu' && ($jawaban['transaction']['status'] ?? '') === 'PENDING') {
            throw new AppException(502, __('Virtual Account belum bisa dibatalkan. Coba lagi sebentar lagi.'));
        }
        if ($t->status === 'menunggu') {
            // Belum pernah memilih bank, atau DOKU belum menutupnya: pesanan ditutup di sisi kita.
            // Bila VA-nya ternyata tetap dibayar, notifikasi DOKU masih membukukannya (sinkron bukaUlang).
            $t->update(['status' => $menjadi, 'catatan' => $catatan]);
        }

        return $t;
    }

    /**
     * VA BASI (21 Okt 2026): tagihan dibayar lewat jalan lain (dicatat staf, dompet) selagi VA wali untuk
     * tagihan itu masih menunggu → VA-nya kini melebihi sisa (ruang portal minus) dan, bila tetap dibayar,
     * wali membayar dua kali. VA semacam itu dibatalkan — lewat batalkan(), yang lebih dulu bertanya ke
     * DOKU: yang ternyata sudah dibayar dibukukan (kelebihannya ke Dompet Wali), bukan dibatalkan.
     *
     * Dipanggil SESUDAH pembayaran staf tersimpan dan TAK PERNAH menggagalkannya: DOKU yang tak bisa
     * dihubungi hanya dicatat di log; VA-nya tetap tampil di portal dengan tombol "Ganti metode".
     */
    public function tutupVaBasi(int $idTagihan): void
    {
        $tagihan = TagihanSantri::find($idTagihan);
        if (! $tagihan || ! Money::isNegative(PembayaranPortal::ruangMentah($tagihan))) {
            return;
        }
        $basi = TransaksiGateway::where('status', 'menunggu')
            ->where(fn ($q) => $q->where('id_tagihan', $idTagihan)->orWhereHas('rincian', fn ($r) => $r->where('id_tagihan', $idTagihan)))
            ->get();
        foreach ($basi as $t) {
            try {
                $t = $this->batalkan($t, 'Dibatalkan otomatis: tagihannya sudah dibayar lewat cara lain.');
            } catch (\Throwable $e) {
                Log::warning('VA basi belum bisa dibatalkan', ['order_id' => $t->order_id, 'pesan' => $e->getMessage()]);

                continue;
            }
            if ($t->status === 'batal') {
                KabarWali::keKeluarga($t->wali, [
                    'judul' => \App\Support\Teks::k('Virtual Account dibatalkan'),
                    'pesan' => \App\Support\Teks::k('VA :nomor (:nominal) dibatalkan karena tagihannya sudah dibayar lewat cara lain. Mohon tidak membayar VA tersebut.', [
                        'nomor' => $t->order_id, 'nominal' => 'Rp '.number_format((float) $t->total, 0, ',', '.'),
                    ]),
                    'jenis' => 'va_dibatalkan', 'ref_jenis' => 'TransaksiGateway', 'ref_id' => (string) $t->id,
                    'id_santri' => $tagihan->id_santri,
                ]);
            }
        }
    }

    /** @param  array<string,mixed>  $s  jawaban API Cek Status DOKU (kosong = pesanan belum dikenal DOKU) */
    private function terapkan(TransaksiGateway $t, array $s, bool $bukaUlang = false): TransaksiGateway
    {
        if ($s === [] || ! isset($s['transaction']['status'])) {
            // Belum memilih bank. Lewat batas bayar (dengan kelonggaran) → ditutup di sisi kita.
            if ($t->status === 'menunggu' && $t->kedaluwarsa_pada?->lt(now()->subMinutes(self::TUTUP_SESUDAH_MENIT))) {
                $t->update(['status' => 'kedaluwarsa']);
            }

            return $t;
        }
        if ((string) ($s['order']['invoice_number'] ?? '') !== $t->order_id) {
            throw new AppException(502, __('Jawaban penyedia pembayaran tidak cocok dengan pesanan.'));
        }

        $status = strtoupper((string) $s['transaction']['status']);
        $hasil = DB::transaction(function () use ($t, $s, $status, $bukaUlang) {
            $t = TransaksiGateway::whereKey($t->id)->lockForUpdate()->first();
            $lunas = $status === 'SUCCESS';
            $terbuka = $t->status === 'menunggu' || ($bukaUlang && $lunas && in_array($t->status, ['batal', 'kedaluwarsa'], true));
            if (! $terbuka) {
                return [$t, false];
            }
            $t->fill($this->infoVa($s) + ['status_penyedia' => $status]);

            if ($lunas) {
                if (! Money::eq((string) ($s['order']['amount'] ?? '0'), $t->total)) {
                    // Nominal di DOKU berbeda dari pesanan — jangan dibukukan otomatis.
                    Log::error('Pembayaran online: nominal tak cocok', ['order_id' => $t->order_id, 'penyedia' => $t->penyedia, 'dibayar' => $s['order']['amount'] ?? null, 'pesanan' => $t->total]);
                    $t->fill(['catatan' => 'Nominal di '.self::label($t->penyedia).' tidak cocok dengan pesanan — periksa manual.'])->save();

                    return [$t, false];
                }
                $this->bukukan($t, $s);

                return [$t, true];
            }

            // FAILED/TIMEOUT/REDIRECT bukan status akhir menurut DOKU — pesanan tetap menunggu.
            $t->fill($status === 'EXPIRED' ? ['status' => 'kedaluwarsa'] : [])->save();

            return [$t, false];
        });

        [$t, $baruLunas] = $hasil;
        if ($baruLunas) {
            $this->sesudahLunas($t);
        }

        return $t;
    }

    /** @return array<string,mixed> */
    private function infoVa(array $s): array
    {
        $kanal = (string) ($s['channel']['id'] ?? '');
        $info = [
            'ref_penyedia' => $s['transaction']['original_request_id'] ?? null,
            'bank' => $kanal === 'BSI_MAJA' ? 'bsi' : (self::BANK[$kanal] ?? ($kanal !== '' ? Str::lower(Str::after($kanal, 'VIRTUAL_ACCOUNT_')) : null)),
            'nomor_va' => $s['virtual_account_info']['virtual_account_number'] ?? null,
        ];

        return array_filter($info, fn ($v) => $v !== null && $v !== '');
    }

    // ---- 3. Pembukuan ----

    /** Di dalam transaksi terapkan(), pesanan sudah dikunci. */
    private function bukukan(TransaksiGateway $t, array $s): void
    {
        $tanggal = isset($s['transaction']['date'])
            ? Carbon::parse($s['transaction']['date'])->setTimezone('Asia/Jakarta')->toDateString()
            : Carbon::now()->toDateString();
        $umum = [
            'tanggal' => $tanggal, 'kode_rekening' => self::kodeRekening($t->penyedia),
            'akun_biaya' => self::akunBiaya($t->penyedia),
            'akun_selisih' => self::akunSelisih($t->penyedia),
            'penyedia' => $t->penyedia,
            'pencatat' => ['id' => $t->id_wali, 'peran' => $t->peran],
        ];
        // Diingat per pembayaran: settlement mengosongkan akun INI walau setelannya kelak diganti.
        $t->kode_coa_penampung = $umum['kode_rekening'];
        $biaya = Money::of($t->biaya);
        // Potongan DOKU (21 Des 2026): dijurnal seketika bila tarifnya diisi & akun selisih dipilih — sekali per
        // transaksi, ikut jurnal pertama bersama biaya. Null = cara titipan (fee dibukukan saat settlement).
        // VA BSI selalu cara titipan: fee-nya dibukukan saat Pencairan VA BSI.
        $potongan = $t->penyedia === 'doku' && $umum['akun_selisih'] !== null ? TarifPotonganDoku::berlaku() : null;
        $va = self::label($t->penyedia);
        $t->potongan_lunas = $potongan;
        $kelompok = $t->jenis === 'bayar_kelompok';
        // [id_tagihan, nominal, baris rincian] — satu untuk bayar_tagihan, beberapa untuk bayar_kelompok.
        $daftar = match ($t->jenis) {
            'bayar_tagihan' => [[$t->id_tagihan, Money::of($t->nominal), null]],
            'bayar_kelompok' => $t->rincian()->get()->sortBy('id_tagihan')->map(fn ($r) => [$r->id_tagihan, Money::of($r->nominal), $r])->all(),
            default => [],
        };
        $keDompet = $t->jenis === 'isi_dompet' ? Money::of($t->nominal) : '0';
        $ref = $t->ref_penyedia;

        foreach ($daftar as [$idTagihan, $n, $rinci]) {
            $tagihan = TagihanSantri::whereKey($idTagihan)->lockForUpdate()->first();
            // Sisa bisa sudah berkurang sejak pesanan dibuat (mis. setoran lain diverifikasi).
            $porsi = $tagihan && $tagihan->berlaku() && $tagihan->status !== 'lunas'
                ? (Money::lt($tagihan->sisa, $n) ? Money::of($tagihan->sisa) : $n) : '0';
            if (Money::gtZero($porsi)) {
                $p = (new PembayaranSantriService)->bukukanGateway($tagihan, $umum + [
                    'nominal' => $porsi, 'biaya' => $biaya, 'potongan' => $potongan, 'metode' => 'va_'.($t->bank ?? 'doku'),
                    // external_id & provider_ref UNIK per pembayaran — satu VA kelompok = beberapa baris.
                    'external_id' => $kelompok ? "{$t->order_id}#{$idTagihan}" : $t->order_id,
                    'provider_ref' => $ref && $kelompok ? "{$ref}#{$idTagihan}" : $ref,
                    'kelompok_bayar' => $kelompok ? $t->order_id : null,
                ]);
                $t->id_pembayaran ??= $p->id;
                $rinci?->update(['id_pembayaran' => $p->id]);
                $biaya = '0'; // biaya VA (dan potongan DOKU) dipungut & dijurnal sekali saja
                $potongan = null;
            }
            $keDompet = Money::add($keDompet, Money::sub($n, $porsi));
        }

        // Donasi: K Infaq & Sedekah (umum) atau K Titipan Donasi Spesifik bertanda dana program.
        // Akunnya hilang sejak pesanan dibuat? Uangnya sudah diterima — dititipkan ke Dompet Wali, bukan ditolak.
        if ($t->jenis === 'donasi') {
            $program = \App\Models\ProgramDonasi::find($t->id_program_donasi);
            try {
                [$akun, $dana] = \App\Services\Modules\ProgramDonasiService::tujuan($program);
            } catch (AppException) {
                $akun = null;
            }
            if ($akun) {
                $ket = "Donasi online ({$va}): ".$program->judul.' — '.$t->order_id;
                [$entry] = PostingService::postJournals(JurnalGateway::susun([
                    'referensi' => $t->order_id, 'tanggal' => $tanggal, 'keterangan' => $ket,
                    'sumber_modul' => \App\Services\Modules\ProgramDonasiService::SUMBER, 'id_sumber' => (string) $t->id,
                ], $umum['kode_rekening'], $akun, Money::of($t->nominal), $biaya, $umum['akun_biaya'], $dana, $potongan, $umum['akun_selisih']));
                (new \App\Services\Modules\ProgramDonasiService)->catatDariVa($t, $tanggal, $entry->id);
                $biaya = '0';
                $potongan = null;
            } else {
                $keDompet = Money::of($t->nominal);
            }
        }

        // Isi dompet — atau KELEBIHAN bayar tagihan: uangnya sudah diterima, jadi
        // dititipkan ke Dompet Wali alih-alih ditolak.
        if (Money::gtZero($keDompet)) {
            $m = (new DompetService)->topUpGateway($umum + [
                'id_wali' => $t->id_wali, 'nominal' => $keDompet, 'biaya' => $biaya, 'potongan' => $potongan,
                // Biaya VA ikut ke sini hanya bila tak ada tagihan yang terbayar sama sekali.
                'keterangan' => match ($t->jenis) {
                    'isi_dompet' => "Isi dompet online ({$va})",
                    'donasi' => "Donasi online (akun donasi belum diatur, dititipkan) ({$va})",
                    default => "Kelebihan bayar online tagihan ({$va})",
                }
                    .' — '.$t->order_id,
            ]);
            $t->id_mutasi = $m->id;
        }

        $t->fill(['status' => 'lunas', 'dibayar_pada' => Carbon::now()])->save();
    }

    /** Di LUAR transaksi — kegagalannya tak membatalkan pembayaran yang sudah sah. */
    private function sesudahLunas(TransaksiGateway $t): void
    {
        try {
            $layanan = new PembayaranSantriService;
            if ($t->jenis === 'bayar_kelompok') {
                foreach ($t->rincian()->whereNotNull('id_pembayaran')->with('tagihan')->get() as $r) {
                    $layanan->sesudahBayarGateway($r->tagihan);
                }
            } elseif ($t->id_pembayaran) {
                $layanan->sesudahBayarGateway($t->tagihan()->first());
            }
            if ($t->id_mutasi) {
                (new AutoDebetService)->jalankan(null, $t->dibayar_pada?->toDateString(), [$t->id_wali],
                    ['id' => $t->id_wali, 'peran' => $t->peran]);
            }
            $sumber = $t->pembayaran()->first() ?? $t->mutasi()->first();
            if ($sumber) {
                KabarWali::kePencatat($sumber, [
                    'judul' => \App\Support\Teks::k('Pembayaran online diterima'),
                    'pesan' => \App\Support\Teks::k(':nominal sudah kami terima (:nomor).', [
                        'nominal' => 'Rp '.number_format((float) $t->nominal, 0, ',', '.'), 'nomor' => $t->order_id,
                    ]),
                    'jenis' => 'online_lunas', 'ref_jenis' => 'TransaksiGateway', 'ref_id' => (string) $t->id,
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('Langkah susulan pembayaran online gagal', ['order_id' => $t->order_id, 'pesan' => $e->getMessage()]);
        }
    }

    private function assertSiap(string $penyedia, Wali $wali): void
    {
        if (! self::siap($penyedia)) {
            throw new AppException(422, __('Pembayaran online belum tersedia. Silakan pakai transfer bank.'));
        }
        // Saklar admin (MetodeBayar) — hanya menahan pesanan BARU; VA yang sudah terbit tetap bisa dibayar/dibatalkan.
        \App\Support\MetodeBayar::pastikan(self::PENYEDIA[$penyedia]);
        if ($penyedia === 'bsi') {
            $this->pastikanVaBsiBebas($wali);
        }
    }

    /**
     * Nomor VA BSI tetap per keluarga, jadi hanya satu pesanan yang boleh menunggu dibayar (keputusan user 30 Des 2026).
     * Pesanan lama TIDAK dibatalkan diam-diam — wali sendiri yang membatalkan. Ditanyakan dulu ke Maja: yang ternyata
     * lunas atau sudah lewat batas bayar tak lagi menghalangi.
     */
    private function pastikanVaBsiBebas(Wali $wali): void
    {
        $lama = TransaksiGateway::where('penyedia', 'bsi')->where('id_wali', $wali->id)->where('status', 'menunggu')->first();
        if ($lama && ($lama = $this->sinkron($lama->order_id)) && $lama->status === 'menunggu') {
            throw new VaMasihAktif($lama);
        }
    }

    private function rupiahBulat(string $nominal): string
    {
        if (! preg_match('/^\d+(\.0+)?$/', trim($nominal))) {
            throw new AppException(422, __('Nominal harus berupa rupiah bulat.'));
        }

        return Money::of((int) $nominal);
    }
}
