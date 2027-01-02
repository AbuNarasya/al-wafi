<?php

namespace App\Services\Modules;

use App\Exceptions\AppException;
use App\Models\BankAccount;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\KasBelumJelas;
use App\Models\MutasiDompet;
use App\Models\PembayaranSantri;
use App\Models\PengaturanVaBsi;
use App\Models\RekeningKoran;
use App\Models\RekeningKoranBaris;
use App\Models\SettlementGateway;
use App\Models\TransaksiGateway;
use App\Services\Ledger\Authorization;
use App\Services\PembayaranOnline\PencairanBsi;
use App\Services\PembayaranOnline\RekeningKoranBsi;
use App\Services\PembayaranOnline\SettlementGateway as SettlementDoku;
use App\Support\Audit\Jejak;
use App\Support\Import\KoranBsi;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * REKONSILIASI REKENING KORAN (rancangan disetujui user 2 Jan 2027).
 *
 * Rekening koran diunggah → tiap barisnya dicocokkan dengan ERP → staf memeriksa REKOMENDASI-nya, boleh mengubah, lalu
 * menekan Proses. Yang dibukukan dari sini hanya: settlement VA BSI, pindah buku, dan kas masuk belum teridentifikasi.
 * Uang keluar lain hanya ditampilkan. Pencairan DOKU dikunci: rinciannya cuma ada di laporan settlement DOKU.
 *
 * Pencocokan dihitung ULANG tiap layar dibuka dan sekali lagi saat diproses; yang tersimpan hanya keputusan yang sudah
 * diproses. Jurnal pasangannya di-void → barisnya terbuka lagi dengan sendirinya.
 */
class RekeningKoranService
{
    /** Selisih hari yang masih dianggap transaksi yang sama. */
    private const HARI = 4;

    /** PT Nusa Satu Inti Artha = perusahaan DOKU, begitulah namanya tertulis di rekening koran BSI. */
    private const POLA_DOKU = '/NUSA\s+SATU\s+INTI|\bDOKU\b/i';

    public const PERLAKUAN = [
        'cocok' => 'Sudah tercatat di ERP', 'va_bsi' => 'Settlement VA BSI', 'antrean' => 'Tunggu verifikasi bukti',
        'belum_jelas' => 'Belum teridentifikasi', 'pindah_buku' => 'Pindah Buku',
        'doku' => 'Pencairan DOKU', 'lewati' => 'Lewati', 'nanti' => 'Belum diproses',
    ];

    // ---- Unggah ----

    public function unggah(string $path, string $namaBerkas, int $idPengguna): RekeningKoran
    {
        $k = KoranBsi::baca($path);
        $rek = $k['rekening'] === '' ? null : BankAccount::where('status', 'aktif')->get()
            ->first(fn ($b) => preg_replace('/\D/', '', (string) $b->no_rekening) === $k['rekening']);
        if (! $rek) {
            throw new AppException(422, "Nomor rekening {$k['rekening']} belum ada di Rekening Bank ERP. Isi nomornya di KEUANGAN › Kas & Rekening Bank dulu.");
        }

        return DB::transaction(function () use ($k, $rek, $namaBerkas, $idPengguna) {
            $koran = RekeningKoran::updateOrCreate(
                ['kode_rekening' => $rek->kode_coa, 'dari' => $k['dari'], 'sampai' => $k['sampai']],
                ['no_rekening' => $k['rekening'], 'nama_pemilik' => $k['pemilik'] ?: null, 'saldo_awal' => $k['saldo_awal'], 'saldo_akhir' => $k['saldo_akhir'],
                    'nama_berkas' => mb_substr($namaBerkas, 0, 255), 'diunggah_oleh' => $idPengguna],
            );
            $kini = now();
            foreach (array_chunk($k['baris'], 500) as $bagian) {
                DB::table('rekening_koran_baris')->insertOrIgnore(array_map(fn ($b) => $b + ['id_koran' => $koran->id, 'kode_rekening' => $rek->kode_coa,
                    'created_at' => $kini, 'updated_at' => $kini], $bagian));
            }

            // Berkas lama yang diunduh tengah hari: saldo akhirnya dihitung ulang dari berkas yang lebih lengkap ini.
            if ($k['saldo_awal'] !== null) {
                foreach (RekeningKoran::where('kode_rekening', $rek->kode_coa)->where('id', '!=', $koran->id)->where('dari', '>=', $k['dari'])->where('sampai', '<=', $k['sampai'])->get() as $lama) {
                    $lama->update(['saldo_akhir' => collect($k['baris'])->filter(fn ($b) => substr($b['waktu'], 0, 10) <= $lama->sampai->toDateString())
                        ->reduce(fn ($s, $b) => $b['arah'] === 'masuk' ? Money::add($s, $b['jumlah']) : Money::sub($s, $b['jumlah']), $k['saldo_awal'])]);
                }
            }

            return $koran;
        });
    }

    // ---- Mencocokkan ----

    /**
     * Seluruh isi layar: tiap baris dengan rekomendasinya + perbandingan saldo.
     *
     * @return array{baris:Collection<int,array<string,mixed>>, ringkasan:array<string,mixed>, hanyaErp:Collection}
     */
    public function susun(RekeningKoran $koran): array
    {
        $rek = $koran->kode_rekening;
        $this->bukaYangDivoid($rek);
        $dari = $koran->dari->copy()->subDays(self::HARI)->toDateString();
        $sampai = $koran->sampai->copy()->addDays(self::HARI)->toDateString();
        // Tetangga tanggalnya ikut dicocokkan, supaya satu jurnal tak diakui dua rekening koran yang berurutan.
        $semua = RekeningKoranBaris::with('pemroses')->where('kode_rekening', $rek)->whereDate('waktu', '>=', $dari)->whereDate('waktu', '<=', $sampai)
            ->orderBy('waktu')->orderBy('id')->get();
        $tunggu = $semua->where('status', 'menunggu');
        $terpakai = $semua->where('status', 'selesai')->flatMap(fn ($b) => $b->entry_ids)->flip();
        $kandidat = $this->jurnal($rek, $dari, $sampai);

        $saran = $this->sarankanVa($tunggu, $rek);
        $biasa = $tunggu->reject(fn ($b) => isset($saran[$b->id]));
        $milik = $this->namaSendiri();
        $antrean = AntreanTransfer::daftar($rek)->map(fn ($a) => $a + ['jenis' => 'antrean', 'arah' => 'masuk', 'entry_ids' => [], 'sumber' => 'antrean']);
        $pasangan = $this->pasangkan($biasa, $kandidat->reject(fn ($k) => $k['sumber'] === PencairanBsi::SUMBER
            || collect($k['entry_ids'])->contains(fn ($e) => isset($terpakai[$e])))->concat($antrean->values()), $milik);
        foreach ($biasa as $b) {
            $saran[$b->id] = $this->sarankan($b, $pasangan[$b->id] ?? null, $milik, $rek);
        }

        $tampil = $semua->filter(fn ($b) => $b->tanggal() >= $koran->dari->toDateString() && $b->tanggal() <= $koran->sampai->toDateString())
            ->map(fn ($b) => ['b' => $b] + ($saran[$b->id] ?? $this->yangSelesai($b)))->values();

        return ['baris' => $tampil] + $this->bandingkan($koran, $tampil, $kandidat);
    }

    /** Jurnal ERP yang menggerakkan rekening ini, bentuknya sama dengan mutasi bank (transfer berkelompok digabung). */
    private function jurnal(string $rek, string $dari, string $sampai): Collection
    {
        $entri = JournalEntry::whereHas('lines', fn ($q) => $q->where('kode_coa', $rek))->where('status', 'aktif')->whereNull('reversal_of')
            ->whereBetween('tanggal', [$dari, $sampai])->whereNotIn('sumber_modul', ['SaldoAwal', 'TutupBuku'])->orderBy('id')->get();
        $gerak = JournalLine::where('kode_coa', $rek)->whereIn('entry_id', $entri->pluck('id'))->groupBy('entry_id')
            ->selectRaw('entry_id, SUM(debet - kredit) AS n')->pluck('n', 'entry_id');
        $idDari = fn (string $modul) => $entri->where('sumber_modul', $modul)->pluck('id_sumber')->filter(fn ($i) => ctype_digit((string) $i));
        $bayar = PembayaranSantri::with('santri.wali')->whereIn('id', $idDari('PembayaranSantri'))->get()->keyBy('id');
        $dompet = MutasiDompet::whereIn('id', $idDari('MutasiDompet'))->get();
        $namaDompet = AntreanTransfer::namaDompet($dompet);

        return $entri->groupBy(function ($e) use ($bayar) {
            $kel = $e->sumber_modul === 'PembayaranSantri' ? $bayar->get((int) $e->id_sumber)?->kelompok_bayar : null;

            return $kel ? "K{$kel}" : "E{$e->id}";
        })->map(function ($g) use ($gerak, $bayar, $namaDompet) {
            $jumlah = $g->reduce(fn ($s, $e) => Money::add($s, $gerak[$e->id] ?? 0), '0');
            $nama = $g->map(fn ($e) => $e->keterangan.' '.match ($e->sumber_modul) {
                'PembayaranSantri' => $bayar->get((int) $e->id_sumber)?->santri?->nama.' '.AntreanTransfer::namaWali($bayar->get((int) $e->id_sumber)?->santri?->wali),
                'MutasiDompet' => $namaDompet[(int) $e->id_sumber][1] ?? '',
                default => '',
            })->implode(' ');

            return ['jenis' => 'jurnal', 'arah' => Money::isNegative($jumlah) ? 'keluar' : 'masuk', 'jumlah' => Money::isNegative($jumlah) ? Money::sub('0', $jumlah) : $jumlah,
                'tanggal' => (string) Carbon::parse($g[0]->tanggal)->toDateString(), 'sumber' => $g[0]->sumber_modul, 'entry_ids' => $g->pluck('id')->all(),
                'nomor' => $g[0]->referensi.($g->count() > 1 ? ' +'.($g->count() - 1) : ''), 'label' => (string) $g[0]->keterangan, 'nama' => $nama, 'url' => null];
        })->reject(fn ($k) => Money::isZero($k['jumlah']))->values();
    }

    /**
     * Pasangkan satu-satu: arah & jumlah sama, tanggal berdekatan; nama yang cocok didahulukan, lalu yang sudah berjurnal,
     * lalu tanggal terdekat.
     *
     * @return array<int,array<string,mixed>> id baris → kandidat + `yakin`
     */
    private function pasangkan(Collection $baris, Collection $kandidat, array $milik): array
    {
        $kandidat = $kandidat->values();
        $menurutJumlah = $kandidat->keys()->groupBy(fn ($i) => $kandidat[$i]['arah'].'|'.$kandidat[$i]['jumlah']);
        $calon = [];
        $banyak = $baris->countBy(fn ($b) => $b->arah.'|'.$b->jumlah);
        foreach ($baris as $b) {
            $sendiri = $this->rekeningSendiri($b, $milik) !== null;
            $doku = $this->doku($b);
            foreach ($menurutJumlah->get($b->arah.'|'.$b->jumlah, []) as $i) {
                $k = $kandidat[$i];
                $hari = (int) abs($b->waktu->copy()->startOfDay()->diffInDays(Carbon::parse($k['tanggal'])));
                // Uang dari rekening sendiri hanya bisa pindah buku, dan uang DOKU hanya settlement DOKU.
                if ($hari > self::HARI || ($sendiri && $k['sumber'] !== 'PindahBuku') || ($doku && $k['sumber'] !== SettlementDoku::SUMBER)) {
                    continue;
                }
                $skor = $sendiri || $doku ? 9 : Pencocok::skor($b->keterangan, $k['nama']);
                $calon[] = ['baris' => $b->id, 'k' => $i, 'skor' => $skor, 'urut' => [-$skor, $k['jenis'] === 'jurnal' ? 0 : 1, $hari, $b->id, $i]];
            }
        }
        usort($calon, fn ($a, $b) => $a['urut'] <=> $b['urut']);
        $hasil = [];
        $dipakai = [];
        foreach ($calon as $c) {
            if (isset($hasil[$c['baris']]) || isset($dipakai[$c['k']])) {
                continue;
            }
            $dipakai[$c['k']] = true;
            $k = $kandidat[$c['k']];
            $kunci = $k['arah'].'|'.$k['jumlah'];
            // Tanpa nama yang cocok: pasti hanya bila bukan uang dari orang, dan tak ada baris / catatan lain sebesar itu.
            $yakin = $c['skor'] > 0 || (! in_array($k['sumber'], ['PembayaranSantri', 'MutasiDompet', 'Donasi', 'antrean'], true)
                && $banyak[$kunci] === 1 && count($menurutJumlah[$kunci]) === 1);
            $hasil[$c['baris']] = $k + ['yakin' => $yakin];
        }

        return $hasil;
    }

    /** Baris VA BSI ("BPI <kode institusi><nomor VA>") — dicocokkan mesin settlement yang sama dengan layar Settlement VA BSI. */
    private function sarankanVa(Collection $tunggu, string $rek): array
    {
        $va = $this->barisVa($tunggu);
        if ($va->isEmpty()) {
            return [];
        }
        $cek = RekeningKoranBsi::periksa($va->all());
        $entriFt = TransaksiGateway::whereIn('ft_bank', $va->pluck('ft'))->whereNotNull('id_settlement')->pluck('id_settlement', 'ft_bank');
        $batch = SettlementGateway::where('kanal', 'bsi')->where('status', 'aktif')->where('kode_rekening_tujuan', $rek)->get();
        $pasang = [];
        foreach ($cek as $r) {
            $keluarga = $r['keluarga'] ?? '';
            $pasang[$r['id_baris']] = match ($r['status']) {
                'cocok' => $this->saran('va_bsi', "Settlement VA BSI {$keluarga}: dibayar ".$this->rp($r['total']).', potongan '.$this->rp($r['potongan']).'.'
                    .($r['beda_potongan'] ? ' Potongannya berbeda dari tarif di pengaturan.' : ''), ['va_bsi', 'nanti', 'lewati'], ['ragu' => $r['beda_potongan']]),
                'sudah' => $this->saran('cocok', "Settlement VA BSI {$keluarga} sudah dibukukan.", ['cocok', 'nanti', 'lewati'], ['entry_ids' => array_values(array_filter([
                    ($batch->firstWhere('id', $entriFt[$r['ft']] ?? 0) ?? $batch->first(fn ($s) => $s->tanggal_cair->toDateString() === substr($r['waktu'], 0, 10)))?->journal_entry_id,
                ]))]),
                'periksa' => $this->saran('nanti', "VA milik keluarga {$keluarga}, tetapi pembayarannya tidak ditemukan di ERP. Cek dulu di dashboard Maja.",
                    ['nanti', 'belum_jelas', 'lewati'], ['ragu' => true]),
                default => $this->saran('nanti', 'Nomor VA-nya tidak dikenal ERP. Cek dulu di dashboard Maja.', ['nanti', 'belum_jelas', 'lewati'], ['ragu' => true]),
            };
        }

        return $pasang;
    }

    /** @return Collection<int,array{id_baris:int,waktu:string,ft:string,va:string,keterangan:string,jumlah:string}> */
    private function barisVa(Collection $baris): Collection
    {
        $kode = preg_quote((string) PengaturanVaBsi::kini()->awalan_tampil, '/');

        return $baris->filter(fn ($b) => $b->masuk())->map(fn ($b) => preg_match('/\bBPI\s+'.$kode.'(\d{6,})/', $b->keterangan, $m)
            ? ['id_baris' => $b->id, 'waktu' => $b->waktu->toDateTimeString(), 'ft' => $b->ft, 'va' => $m[1], 'keterangan' => $b->keterangan, 'jumlah' => Money::of($b->jumlah)]
            : null)->filter()->values();
    }

    private function sarankan(RekeningKoranBaris $b, ?array $k, array $milik, string $rek): array
    {
        $masuk = $b->masuk();
        $lain = $masuk ? ['belum_jelas', 'pindah_buku', 'doku', 'lewati'] : ['pindah_buku', 'lewati'];
        if ($k && $k['jenis'] === 'jurnal') {
            return $this->saran('cocok', ($k['yakin'] ? 'Sudah tercatat' : 'Mungkin sudah tercatat, namanya berbeda. Pastikan').": {$k['nomor']}, {$k['label']}",
                $this->doku($b) ? ['cocok'] : ['cocok', 'nanti', ...$lain], ['entry_ids' => $k['entry_ids'], 'ragu' => ! $k['yakin'], 'tanggal_erp' => $k['tanggal'], 'terkunci' => $this->doku($b)]);
        }
        if ($this->doku($b)) {
            return $this->saran('doku', 'Pencairan dari DOKU dilakukan melalui Settlement DOKU.'.$this->bedaDoku($b, $rek), ['doku'],
                ['terkunci' => true, 'url' => route('settlement_doku.index'), 'teks_url' => 'Buka Settlement DOKU']);
        }
        if ($b->perlakuan === 'doku') {
            return $this->saran('doku', 'Ditandai sebagai pencairan DOKU. Dicatat melalui Settlement DOKU.', ['doku', 'nanti', 'belum_jelas', 'pindah_buku', 'lewati'],
                ['url' => route('settlement_doku.index'), 'teks_url' => 'Buka Settlement DOKU']);
        }
        $lawan = $this->rekeningSendiri($b, $milik);
        if ($lawan !== null || preg_match('/\bPINDAH\s+BUKU\b/i', $b->keterangan)) {
            return $this->saran('pindah_buku', $masuk ? 'Uang dari rekening sendiri, perlu dicatat sebagai pindah buku.' : 'Uang ke rekening sendiri, perlu dicatat sebagai pindah buku.',
                ['pindah_buku', 'nanti', ...array_diff($lain, ['pindah_buku'])], ['lawan' => $this->lawanPasti($b, $lawan ?? [], $rek), 'ragu' => $lawan === null]);
        }
        if ($k) {
            return $this->saran('antrean', ($k['yakin'] ? 'Ada bukti yang menunggu verifikasi' : 'Ada bukti sebesar ini, tetapi namanya berbeda').": {$k['nomor']}, {$k['label']}",
                ['antrean', ...$lain], ['ragu' => ! $k['yakin'], 'url' => $k['url'], 'teks_url' => 'Periksa bukti']);
        }

        return $masuk
            ? $this->saran('belum_jelas', 'Belum ada di ERP dan tidak ada bukti yang cocok.', ['belum_jelas', 'nanti', 'pindah_buku', 'doku', 'lewati'])
            : $this->saran('nanti', 'Uang keluar yang belum tercatat. Catat di modulnya, misalnya Kas Keluar.', ['nanti', 'pindah_buku', 'lewati']);
    }

    private function saran(string $jenis, string $teks, array $pilihan, array $lain = []): array
    {
        return $lain + ['selesai' => false, 'jenis' => $jenis, 'teks' => $teks, 'pilihan' => array_values($pilihan), 'entry_ids' => [], 'ragu' => false,
            'terkunci' => false, 'lawan' => null, 'url' => null, 'teks_url' => null, 'tanggal_erp' => null];
    }

    private function yangSelesai(RekeningKoranBaris $b): array
    {
        $teks = match ($b->perlakuan) {
            'cocok' => 'Cocok dengan catatan ERP', 'va_bsi' => 'Settlement VA BSI dibukukan', 'belum_jelas' => 'Dicatat ke Kas Masuk Belum Teridentifikasi',
            'pindah_buku' => 'Pindah buku dicatat', default => 'Dilewati',
        };

        return ['selesai' => true] + $this->saran((string) $b->perlakuan, $teks.($b->catatan ? ": {$b->catatan}" : ''), [], ['entry_ids' => $b->entry_ids]);
    }

    private function doku(RekeningKoranBaris $b): bool
    {
        return $b->masuk() && preg_match(self::POLA_DOKU, $b->keterangan) === 1;
    }

    /** Settlement DOKU di sekitar tanggal itu yang jumlahnya lain → selisihnya disebut; penyebabnya ada di laporan per invoice. */
    private function bedaDoku(RekeningKoranBaris $b, string $rek): string
    {
        $s = SettlementGateway::where('kanal', 'doku')->where('status', 'aktif')->where('kode_rekening_tujuan', $rek)
            ->whereBetween('tanggal_cair', [$b->waktu->copy()->subDay()->toDateString(), $b->waktu->copy()->addDay()->toDateString()])->get()
            ->sortBy(fn ($s) => abs((float) $s->total_cair - (float) $b->jumlah))->first();

        return $s ? " Settlement {$s->batch_id} tercatat ".$this->rp($s->total_cair).', selisih '.$this->rp(Money::sub($b->jumlah, $s->total_cair)).'.' : '';
    }

    // ---- Rekening sendiri ----

    /** @return array<string,list<string>> nama pemilik (dinormalkan) → akun rekeningnya */
    private function namaSendiri(): array
    {
        $milik = [];
        $tambah = function (?string $nama, string $kode) use (&$milik) {
            $n = Pencocok::normal($nama);
            if (strlen($n) >= 6) {
                $milik[$n][$kode] = $kode;
            }
        };
        foreach (BankAccount::where('jenis_rekening', 'bank')->get() as $r) {
            // "BSI (7000000001) - Nama Pemilik" → bagian sesudah nomornya.
            $tambah($r->atas_nama ?: (preg_match('/\)\s*-\s*(.+)$/', $r->nama_rekening, $m) ? $m[1] : null), $r->kode_coa);
        }
        foreach (RekeningKoran::whereNotNull('nama_pemilik')->distinct()->get(['nama_pemilik', 'kode_rekening']) as $k) {
            $tambah($k->nama_pemilik, $k->kode_rekening);
            $tambah(preg_replace('/\(.*?\)/', '', $k->nama_pemilik), $k->kode_rekening);
        }

        return array_map('array_values', $milik);
    }

    /** @return list<string>|null akun yang mungkin jadi lawannya; null = bukan dari rekening sendiri */
    private function rekeningSendiri(RekeningKoranBaris $b, array $milik): ?array
    {
        $nama = $b->lawan();

        return $nama === null ? null : ($milik[Pencocok::normal($nama)] ?? $milik[Pencocok::normal(preg_replace('/\(.*?\)/', '', $nama))] ?? null);
    }

    /** Rekening lawan diisi hanya bila pasti: nomor FT yang sama di rekening koran lain, atau namanya cuma milik satu rekening. */
    private function lawanPasti(RekeningKoranBaris $b, array $calon, string $rek): ?string
    {
        $ft = RekeningKoranBaris::where('ft', $b->ft)->where('kode_rekening', '!=', $rek)->where('jumlah', $b->jumlah)->where('arah', '!=', $b->arah)->distinct()->pluck('kode_rekening');
        $calon = $ft->count() === 1 ? $ft->all() : array_values(array_diff($calon, [$rek]));

        return count($calon) === 1 ? $calon[0] : null;
    }

    // ---- Saldo ----

    private function bandingkan(RekeningKoran $koran, Collection $tampil, Collection $kandidat): array
    {
        [$dari, $sampai] = [$koran->dari->toDateString(), $koran->sampai->toDateString()];
        $erp = (string) JournalLine::where('kode_coa', $koran->kode_rekening)->whereHas('entry', fn ($q) => $q->where('tanggal', '<=', $sampai))
            ->selectRaw('COALESCE(SUM(debet - kredit), 0) AS s')->value('s');
        $tanda = fn ($r) => $r['b']->masuk() ? (string) $r['b']->jumlah : Money::sub('0', $r['b']->jumlah);
        $jumlah = fn (Collection $c) => $c->reduce(fn ($s, $r) => Money::add($s, $tanda($r)), '0');

        $tanggal = JournalEntry::whereIn('id', $tampil->flatMap(fn ($r) => $r['entry_ids'])->unique())->pluck('tanggal', 'id')->map(fn ($t) => Carbon::parse($t)->toDateString());
        $belum = $tampil->filter(fn ($r) => $r['entry_ids'] === []);
        // Sudah di ERP, tetapi jurnalnya tertanggal sesudah akhir rekening koran ini.
        $beda = $tampil->filter(fn ($r) => $r['entry_ids'] !== [] && collect($r['entry_ids'])->contains(fn ($e) => ($tanggal[$e] ?? '') > $sampai));
        $terpasang = $tampil->flatMap(fn ($r) => $r['entry_ids'])->flip();
        $hanyaErp = $kandidat->filter(fn ($k) => $k['tanggal'] >= $dari && $k['tanggal'] <= $sampai && ! collect($k['entry_ids'])->contains(fn ($e) => isset($terpasang[$e])))->values();
        $nErp = $hanyaErp->reduce(fn ($s, $k) => $k['arah'] === 'masuk' ? Money::add($s, $k['jumlah']) : Money::sub($s, $k['jumlah']), '0');

        $masuk = $jumlah($belum->filter(fn ($r) => $r['b']->masuk()));
        $keluar = $jumlah($belum->reject(fn ($r) => $r['b']->masuk()));
        $selisih = $koran->saldo_akhir === null ? null : Money::sub($koran->saldo_akhir, $erp);
        $jelas = Money::sub(Money::add(Money::add($masuk, $keluar), $jumlah($beda)), $nErp);

        return ['hanyaErp' => $hanyaErp, 'ringkasan' => [
            'bank' => $koran->saldo_akhir, 'erp' => Money::of($erp), 'selisih' => $selisih,
            'masuk' => $masuk, 'n_masuk' => $belum->filter(fn ($r) => $r['b']->masuk())->count(),
            'keluar' => $keluar, 'n_keluar' => $belum->reject(fn ($r) => $r['b']->masuk())->count(),
            'beda_tanggal' => $jumlah($beda), 'n_beda' => $beda->count(), 'erp_saja' => Money::sub('0', $nErp), 'n_erp' => $hanyaErp->count(),
            'sisa' => $selisih === null ? null : Money::sub($selisih, $jelas),
        ]];
    }

    // ---- Memproses ----

    /**
     * Jalankan pilihan staf. Tiap baris berdiri sendiri: satu yang gagal tak membatalkan yang lain.
     *
     * @param  array<int|string,array{saran?:string,pilih?:string,lawan?:?string,catatan?:?string}>  $pilihan  id baris → pilihannya
     * @return array{jumlah:array<string,int>, gagal:list<string>}
     */
    public function proses(RekeningKoran $koran, array $pilihan, int $idPengguna): array
    {
        $jumlah = [];
        $gagal = [];
        $va = [];
        $sebut = fn ($b) => $b->ft.' '.$this->rp($b->jumlah);
        foreach ($this->susun($koran)['baris'] as $r) {
            $b = $r['b'];
            $p = $pilihan[$b->id] ?? null;
            if ($r['selesai'] || ! is_array($p) || $r['terkunci'] && $r['jenis'] !== 'cocok') {
                continue;
            }
            $pilih = (string) ($p['pilih'] ?? '');
            // Keadaannya berubah sejak layar dibuka (mis. buktinya baru saja diverifikasi) → jangan membukukan keputusan lama.
            if (($p['saran'] ?? null) !== $r['jenis']) {
                if (! in_array($pilih, ['nanti', 'antrean'], true)) {
                    $gagal[] = $sebut($b).': keadaannya berubah sejak layar dibuka, periksa lagi.';
                }

                continue;
            }
            if (! in_array($pilih, $r['pilihan'], true)) {
                $gagal[] = $sebut($b).': pilihan itu tidak tersedia.';

                continue;
            }
            if ($pilih === 'va_bsi') {
                $va[] = $b->id;

                continue;
            }
            try {
                if ($this->prosesSatu($b, $pilih, $r, $p, $idPengguna)) {
                    $jumlah[$pilih] = ($jumlah[$pilih] ?? 0) + 1;
                }
            } catch (AppException $e) {
                $gagal[] = $sebut($b).': '.$e->getMessage();
            }
        }
        if ($va !== []) {
            try {
                $jumlah['va_bsi'] = $this->prosesVa($koran, $va, $idPengguna);
            } catch (AppException $e) {
                $gagal[] = 'Settlement VA BSI: '.$e->getMessage();
            }
        }
        if (array_filter($jumlah) !== []) {
            Jejak::catat('proses_rekening_koran', ['modul' => 'rekening-koran', 'ref_jenis' => 'RekeningKoran', 'ref_id' => $koran->id,
                'id_pengguna' => $idPengguna, 'detail' => $jumlah]);
        }

        return ['jumlah' => $jumlah, 'gagal' => $gagal];
    }

    private function prosesSatu(RekeningKoranBaris $baris, string $pilih, array $r, array $p, int $idPengguna): bool
    {
        return DB::transaction(function () use ($baris, $pilih, $r, $p, $idPengguna) {
            $b = $this->kunci($baris->id);
            $catatan = trim((string) ($p['catatan'] ?? ''));
            if (in_array($pilih, ['nanti', 'antrean', 'doku'], true)) {
                $b->update(['perlakuan' => $pilih === 'doku' ? 'doku' : null]);

                return false;
            }
            $entri = match ($pilih) {
                'cocok' => $r['entry_ids'],
                'belum_jelas' => [(new KasBelumJelasService)->catat(['kode_rekening' => $b->kode_rekening, 'tanggal' => $b->tanggal(), 'nominal' => $b->jumlah,
                    'pengirim' => $b->lawan(), 'keterangan' => $b->keterangan, 'ft_bank' => $b->ft], $idPengguna)->journal_entry_id],
                'pindah_buku' => [$this->pindahBuku($b, (string) ($p['lawan'] ?? ''), $idPengguna)],
                'lewati' => $catatan !== '' ? [] : throw new AppException(422, 'isi alasan melewatinya.'),
            };
            $b->update(['status' => 'selesai', 'perlakuan' => $pilih, 'catatan' => $pilih === 'lewati' ? mb_substr($catatan, 0, 255) : null, 'entry_ids' => $entri,
                'diproses_oleh' => $idPengguna, 'diproses_pada' => now()]);

            return true;
        });
    }

    private function pindahBuku(RekeningKoranBaris $b, string $lawan, int $idPengguna): int
    {
        if (! BankAccount::whereKey($lawan)->where('status', 'aktif')->exists() || $lawan === $b->kode_rekening) {
            throw new AppException(422, $b->masuk() ? 'pilih rekening asalnya.' : 'pilih rekening tujuannya.');
        }
        Authorization::authorizeByUser($idPengguna, $b->jumlah);
        [$asal, $tujuan] = $b->masuk() ? [$lawan, $b->kode_rekening] : [$b->kode_rekening, $lawan];

        return (int) (new BookTransferService)->create(['kode_rekening_asal' => $asal, 'kode_rekening_tujuan' => $tujuan, 'nominal' => $b->jumlah,
            'tanggal' => $b->tanggal(), 'keterangan' => "Pindah buku {$b->ft} (rekening koran)"], $idPengguna)['id'];
    }

    /** @param  list<int>  $ids */
    private function prosesVa(RekeningKoran $koran, array $ids, int $idPengguna): int
    {
        return DB::transaction(function () use ($koran, $ids, $idPengguna) {
            $baris = collect($ids)->map(fn ($id) => $this->kunci($id));
            $batch = collect(PencairanBsi::imporKoran($this->barisVa($baris)->all(), $koran->kode_rekening, $idPengguna, $koran->nama_berkas))->keyBy('id');
            $milik = TransaksiGateway::whereIn('id_settlement', $batch->keys())->whereNotNull('ft_bank')->pluck('id_settlement', 'ft_bank');
            $n = 0;
            foreach ($baris as $b) {
                if ($s = $batch->get($milik[$b->ft] ?? 0)) {
                    $b->update(['status' => 'selesai', 'perlakuan' => 'va_bsi', 'catatan' => $s->batch_id, 'entry_ids' => [$s->journal_entry_id],
                        'diproses_oleh' => $idPengguna, 'diproses_pada' => now()]);
                    $n++;
                }
            }

            return $n;
        });
    }

    /** Baris yang dilewati atau dicocokkan dibuka lagi. Yang melahirkan jurnal dibuka dengan mem-void jurnalnya di modulnya. */
    public function bukaLagi(RekeningKoranBaris $baris, int $idPengguna): void
    {
        DB::transaction(function () use ($baris, $idPengguna) {
            $b = RekeningKoranBaris::whereKey($baris->id)->lockForUpdate()->firstOrFail();
            if ($b->status !== 'selesai' || ! in_array($b->perlakuan, ['lewati', 'cocok'], true)) {
                throw new AppException(422, 'Baris ini sudah berjurnal. Void transaksinya di modulnya, lalu barisnya terbuka sendiri.');
            }
            Jejak::catat('buka_baris_rekening_koran', ['modul' => 'rekening-koran', 'ref_jenis' => 'RekeningKoranBaris', 'ref_id' => $b->id,
                'id_pengguna' => $idPengguna, 'detail' => ['ft' => $b->ft, 'dulu' => $b->perlakuan, 'catatan' => $b->catatan]]);
            $b->update(self::TERBUKA);
        });
    }

    private const TERBUKA = ['status' => 'menunggu', 'perlakuan' => null, 'catatan' => null, 'entry_ids' => [], 'diproses_oleh' => null, 'diproses_pada' => null];

    private function bukaYangDivoid(string $rek): void
    {
        $baris = RekeningKoranBaris::where('kode_rekening', $rek)->where('status', 'selesai')->whereRaw("entry_ids <> '[]'::jsonb")
            ->whereRaw("EXISTS (SELECT 1 FROM journal_entries e WHERE e.status = 'void' AND rekening_koran_baris.entry_ids @> to_jsonb(e.id))")->get();
        $baris->each(fn ($b) => $b->update(self::TERBUKA));
    }

    private function kunci(int $id): RekeningKoranBaris
    {
        $b = RekeningKoranBaris::whereKey($id)->lockForUpdate()->first();
        if (! $b || $b->status !== 'menunggu') {
            throw new AppException(422, 'sudah diproses orang lain.');
        }

        return $b;
    }

    private function rp(string|int|float|null $n): string
    {
        return 'Rp '.number_format((float) $n, 0, ',', '.');
    }
}
