@extends('layouts.app')

@section('title', 'Pengaturan Perusahaan')

@section('content')
    <div class="mx-auto max-w-2xl">
        <form method="POST" action="{{ route('company_settings.update') }}"
              class="space-y-4 rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
            @csrf @method('PUT')

            <x-field name="nama_perusahaan" label="Nama Perusahaan" :value="$s->nama_perusahaan" required />

            <div class="grid gap-4 sm:grid-cols-2">
                <x-field name="jenis_perusahaan" label="Jenis Perusahaan" :value="$s->jenis_perusahaan ?? 'Yayasan'" required />
                <x-field name="mata_uang" label="Mata Uang" :value="$s->mata_uang ?? 'IDR'" required />
            </div>

            <x-field name="alamat" label="Alamat" :value="$s->alamat" textarea />

            <div class="grid gap-4 sm:grid-cols-2">
                <x-field name="telepon" label="Telepon" :value="$s->telepon" />
                <x-field name="email" label="Email" type="email" :value="$s->email" />
            </div>

            <x-field name="npwp" label="NPWP" :value="$s->npwp" />

            <div class="grid gap-4 sm:grid-cols-2">
                <x-field name="periode_awal_pembukuan" label="Periode Awal Pembukuan" type="date"
                         :value="optional($s->periode_awal_pembukuan)->format('Y-m-d')" required
                         hint="Dasar Laba/Rugi Tahun Berjalan di Neraca." />
                <x-field name="bulan_awal_anggaran" label="Bulan Awal Anggaran" :value="$s->bulan_awal_anggaran ?? 1"
                         :options="[1=>'Januari',2=>'Februari',3=>'Maret',4=>'April',5=>'Mei',6=>'Juni',7=>'Juli',8=>'Agustus',9=>'September',10=>'Oktober',11=>'November',12=>'Desember']" />
            </div>

            {{-- Isian dompet & jajan santri hanya di instans Al Wafi (config/instans.php `pengaturan_santri`). --}}
            @php $isianSantri = \App\Support\Instans::fitur('pengaturan_santri'); @endphp
            @if ($isianSantri)
            <label class="flex items-center gap-2 text-sm text-gray-700">
                <input type="hidden" name="topup_tunai_dompet_santri" value="0">
                <input type="checkbox" name="topup_tunai_dompet_santri" value="1"
                       @checked(old('topup_tunai_dompet_santri', $s->topup_tunai_dompet_santri ?? true))
                       class="rounded border-gray-300 text-brand focus:ring-brand">
                Izinkan setor tunai langsung ke Dompet Santri
            </label>
            @endif

            <div class="rounded-lg border border-gray-200 bg-gray-50 p-4">
                <x-field name="kode_unit_neraca" label="Unit Penampung Neraca"
                         :value="$s->kode_unit_neraca"
                         :options="['' => '— Tidak dipusatkan —'] + $opsiUnit" />
                <p class="mt-2 text-xs text-gray-500">
                    Seluruh baris <b>hutang</b> dan <b>kas/bank</b> dibukukan ke unit ini, modul mana pun asalnya.
                    Baris beban &amp; aset tetap mengikuti unit yang mengajukan, sehingga laba rugi per unit tidak berubah.
                    Neraca memang hanya dibaca di tingkat yayasan.
                    <br>
                    Dikosongkan = tiap baris mengikuti unit dokumennya, seperti sebelum pengaturan ini ada.
                </p>
            </div>

            <div class="rounded-lg border border-gray-200 bg-gray-50 p-4">
                <x-field name="kode_coa_grni" label="Akun Barang Diterima Belum Ditagih"
                         :value="$s->kode_coa_grni"
                         :options="['' => '— belum ditetapkan —'] + $opsiGrni" />
                <p class="mt-2 text-xs text-gray-500">
                    Dikredit saat <b>Penerimaan Barang</b> menambah stok, lalu didebet saat invoice vendor menagihnya.
                    Saldonya = nilai barang yang sudah di gudang tetapi tagihannya belum datang. Wajib diisi sebelum penerimaan pertama.
                </p>
            </div>

            @if ($opsiHutangWafiMart !== null)
                {{-- ERP Al Wafi (11 Nov 2026): dulu hanya dipasang migrasi, tak ada isiannya di layar mana pun. --}}
                <div class="rounded-lg border border-gray-200 bg-gray-50 p-4">
                    <x-field name="kode_coa_hutang_toko" label="Akun Hutang ke Wafi Mart (belanja kartu santri)"
                             :value="$s->kode_coa_hutang_toko"
                             :options="['' => '— belum ditetapkan —'] + $opsiHutangWafiMart" />
                    <p class="mt-2 text-xs text-gray-500">
                        Dikredit saat belanja kartu santri di Wafi Mart dijurnal (jurnal malam), lalu didebet saat dicairkan lewat
                        <b>Pencairan Belanja Kartu ke Wafi Mart</b>. Wajib diisi sebelum pencairan pertama.
                    </p>
                </div>
            @endif

            @if ($opsiPiutangAlWafi !== null)
                {{-- Wafi Mart (11 Nov 2026): dulu hanya dipasang migrasi, tak ada isiannya di layar mana pun. --}}
                <div class="rounded-lg border border-gray-200 bg-gray-50 p-4">
                    <x-field name="kode_coa_kartu_santri" label="Akun Piutang ke Al Wafi (belanja kartu santri)"
                             :value="$s->kode_coa_kartu_santri"
                             :options="['' => '— belum ditetapkan —'] + $opsiPiutangAlWafi" />
                    <p class="mt-2 text-xs text-gray-500">
                        Didebet saat shift kasir & penjualan kantin mitra memakai kartu santri, lalu dikredit saat pencairan dari Al Wafi
                        diterima (<b>Penerimaan dari Al Wafi</b>). Wajib diisi sebelum menerima pembayaran kartu.
                    </p>
                </div>
            @endif

            @if ($akunKasir !== null)
                {{-- Cara bayar kasir (3 Des 2026): kosong = tombolnya tak tampil di layar kasir. --}}
                <div class="space-y-3 rounded-lg border border-gray-200 bg-gray-50 p-4">
                    <div class="text-sm font-semibold text-gray-800">Akun cara bayar kasir</div>
                    <x-field name="kode_coa_qris" label="Akun Penampung QRIS" :value="$s->kode_coa_qris" :options="['' => '— belum ditetapkan (QRIS mati) —'] + $akunKasir['aset']" />
                    <x-field name="kode_coa_piutang_tempo" label="Akun Piutang Tempo (bila pelanggan tak punya akun piutang sendiri)" :value="$s->kode_coa_piutang_tempo"
                             :options="['' => '— belum ditetapkan —'] + $akunKasir['aset']" />
                    <x-field name="kode_coa_saldo_pelanggan" label="Akun Titipan Saldo Pelanggan (kartu saldo karyawan)" :value="$s->kode_coa_saldo_pelanggan"
                             :options="['' => '— belum ditetapkan (kartu saldo mati) —'] + $akunKasir['kewajiban']" />
                    <p class="text-xs text-gray-500">
                        QRIS didebet saat shift ditutup dan dikosongkan saat dana masuk rekening. Piutang tempo dilunasi lewat <b>Tagihan Tempo Pelanggan</b>.
                        Titipan saldo bertambah saat top-up tunai di kasir dan berkurang saat kartu dipakai belanja.
                    </p>
                </div>
            @endif

            @if ($akunDoku !== null)
                {{-- Akun pembayaran online DOKU (16 Des 2026): kosong = pengaturan server. --}}
                <div class="space-y-3 rounded-lg border border-gray-200 bg-gray-50 p-4">
                    <div class="text-sm font-semibold text-gray-800">Akun pembayaran online (VA DOKU)</div>
                    <x-field name="kode_coa_doku" label="Rekening DOKU (penampung uang VA)" :value="$s->kode_coa_doku"
                             :options="['' => '— ikut pengaturan server ('.$akunDoku['bawaanRekening'].') —'] + $akunDoku['rekening']" />
                    <x-field name="kode_coa_titipan_biaya_va" label="Akun Titipan Biaya Admin VA" :value="$s->kode_coa_titipan_biaya_va"
                             :options="['' => '— ikut pengaturan server ('.$akunDoku['bawaanBiaya'].') —'] + $akunDoku['kewajiban']" />
                    <x-field name="kode_coa_selisih_biaya_va" label="Akun Pendapatan Selisih Biaya Layanan" :value="$s->kode_coa_selisih_biaya_va"
                             :options="['' => '— belum dipilih —'] + $akunDoku['pendapatan']"
                             hint="Menampung selisih biaya VA yang dipungut dari wali dengan potongan aktual DOKU (mis. 5.000 − 4.440 = 560). Wajib dipilih sebelum mengisi Potongan aktual DOKU." />
                    <p class="text-xs text-gray-500">
                        Berlaku untuk pembayaran VA yang lunas <b>sesudah</b> disimpan; jurnal lama tetap di akun lamanya.
                        Saat mengganti rekening, pindahkan saldo akun lama dengan <b>Pindah Buku</b>.
                        Rekening yang dinonaktifkan membuat pilihan bayar online hilang dari portal sampai diganti.
                    </p>
                </div>
            @endif

            @if ($isianSantri)
            <div class="rounded-lg border border-gray-200 bg-gray-50 p-4">
                <label class="mb-1 block text-sm font-medium text-gray-700">Batas belanja kartu harian (bawaan)</label>
                <div class="max-w-xs"><x-input-rupiah name="batas_jajan_harian" :value="$s->batas_jajan_harian ?? 20000" /></div>
                <p class="mt-2 text-xs text-gray-500">
                    Untuk santri yang batasnya belum diatur wali. Belanja kartu sampai batas ini cukup tempel kartu;
                    di atasnya santri mengetik PIN belanja yang dipasang walinya.
                </p>
            </div>

            {{-- Hanya selama toko masih menumpang di ERP ini: sesudah Wafi Mart berdiri di instans sendiri
                 (WAFIMART_TERPISAH), grup menu WAFI MART disembunyikan dan isian ini tak dipakai lagi. --}}
            @unless (\App\Support\Instans::tokoTerpisah())
            <div class="rounded-lg border border-gray-200 bg-gray-50 p-4">
                <x-field name="kode_unit_wafimart" label="Unit Bisnis Wafi Mart"
                         :value="$s->kode_unit_wafimart"
                         :options="['' => '— belum ditetapkan —'] + $opsiUnit" />
                <p class="mt-2 text-xs text-gray-500">
                    Laporan keuangan di grup menu <b>WAFI MART</b> (Laba Rugi, Neraca Saldo, Arus Kas, Buku Besar) langsung
                    tersaring unit ini. Neraca Wafi Mart sendiri belum tersedia: kas &amp; hutang masih dipusatkan ke unit
                    penampung neraca — baru terpisah saat Wafi Mart berdiri di instans sendiri.
                </p>
            </div>
            @endunless
            @endif

            <x-field name="keterangan" label="Keterangan" :value="$s->keterangan" textarea />

            <div class="flex justify-end border-t border-gray-100 pt-4">
                <button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Simpan</button>
            </div>
        </form>

        {{-- Biaya Virtual Account DOKU (24 Okt 2026) — lihat App\Services\PembayaranOnline\TarifVa. --}}
        @if ($biayaVa)
            <div class="mt-6 rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
                <h2 class="text-base font-semibold text-gray-900">Biaya Virtual Account (DOKU)</h2>
                <p class="mt-1 text-sm text-gray-500">
                    Biaya layanan VA yang dipungut dari wali. Boleh lebih besar dari yang dipotong DOKU: isi <b>Potongan aktual DOKU</b>
                    di bawah, dan selisihnya dibukukan ke Akun Pendapatan Selisih Biaya Layanan. VA yang sudah terbit tidak berubah.
                </p>

                <div class="mt-4 rounded-lg bg-gray-50 px-4 py-3 text-sm">
                    Berlaku sekarang: <b>@rp($biayaVa['berlaku'])</b> per VA
                    @if ($biayaVa['riwayat']->isEmpty())
                        <span class="text-gray-500">— masih dari pengaturan server, belum pernah diubah di sini.</span>
                    @endif
                </div>

                @foreach ($biayaVa['terjadwal'] as $j)
                    <div class="mt-2 flex items-center justify-between gap-3 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900 ring-1 ring-amber-200">
                        <span>Terjadwal: <b>@rp($j->biaya)</b> mulai {{ \Illuminate\Support\Carbon::parse($j->berlaku_mulai)->translatedFormat('j F Y') }}</span>
                        <form method="POST" action="{{ route('company_settings.biaya_va.batal', $j->id) }}" data-confirm="Batalkan tarif terjadwal ini?">
                            @csrf @method('DELETE')
                            <button class="text-xs font-semibold text-amber-800 underline">Batalkan</button>
                        </form>
                    </div>
                @endforeach

                <form method="POST" action="{{ route('company_settings.biaya_va') }}" class="mt-4 grid gap-4 sm:grid-cols-2">
                    @csrf
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Biaya VA baru (termasuk PPN)</label>
                        <x-input-rupiah name="biaya_va" :value="old('biaya_va')" required placeholder="mis. 4440" />
                    </div>
                    <x-field name="berlaku_mulai" label="Berlaku mulai" type="date" :value="old('berlaku_mulai', now()->toDateString())" required />
                    <div class="sm:col-span-2">
                        <x-field name="catatan_va" label="Catatan (mis. dasar perubahan dari DOKU)" :value="old('catatan_va')" />
                    </div>
                    <div class="flex justify-end sm:col-span-2">
                        <button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Simpan biaya VA</button>
                    </div>
                </form>

                @if ($biayaVa['riwayat']->isNotEmpty())
                    <table class="mt-6 w-full text-sm">
                        <thead class="text-left text-xs uppercase tracking-wide text-gray-500">
                            <tr><th class="py-2">Berlaku mulai</th><th class="py-2 text-right">Biaya</th><th class="py-2">Dicatat</th><th class="py-2">Catatan</th></tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($biayaVa['riwayat'] as $r)
                                <tr>
                                    <td class="py-2">{{ \Illuminate\Support\Carbon::parse($r->berlaku_mulai)->translatedFormat('j M Y H:i') }}</td>
                                    <td class="py-2 text-right tabular-nums">@rp($r->biaya)</td>
                                    <td class="py-2 text-gray-600">{{ $r->nama_pencatat ?? '—' }}</td>
                                    <td class="py-2 text-gray-600">{{ $r->catatan ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>

            {{-- Potongan aktual DOKU (17 Des 2026) — lihat App\Services\PembayaranOnline\PotonganGateway. --}}
            <div class="mt-6 rounded-xl border border-gray-200 bg-white p-6 shadow-sm" id="potongan-va">
                <h2 class="text-base font-semibold text-gray-900">Potongan aktual DOKU</h2>
                <p class="mt-1 text-sm text-gray-500">
                    Yang benar-benar dipotong DOKU per transaksi VA (termasuk PPN), sesuai kontrak/laporan settlement. Rekening DOKU di
                    buku besar dikurangi sebesar ini, sehingga saldonya sama dengan dana yang ditransfer DOKU saat settlement.
                    Selisih dengan biaya yang dipungut dari wali masuk ke Akun Pendapatan Selisih Biaya Layanan.
                    Bila tarif berbeda per bank, isi baris khusus bank itu; bank lain memakai baris <b>Semua bank</b>.
                </p>

                <div class="mt-4 rounded-lg bg-gray-50 px-4 py-3 text-sm">
                    Semua bank, berlaku sekarang:
                    @if ($biayaVa['potonganSemua'] !== null)
                        <b>@rp($biayaVa['potonganSemua'])</b> per transaksi
                    @else
                        <span class="text-gray-500">belum diatur — potongan dianggap sama dengan biaya yang dipungut.</span>
                    @endif
                    @if ($biayaVa['akunSelisih'] === null)
                        <span class="mt-1 block text-amber-700">Akun Pendapatan Selisih Biaya Layanan belum dipilih di atas — potongan aktual belum bisa dipakai.</span>
                    @endif
                </div>

                <form method="POST" action="{{ route('company_settings.potongan_va') }}" class="mt-4 grid gap-4 sm:grid-cols-2">
                    @csrf
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Potongan per transaksi (termasuk PPN)</label>
                        <x-input-rupiah name="potongan" :value="old('potongan')" required placeholder="mis. 4440" />
                    </div>
                    <x-field name="bank" label="Berlaku untuk" :value="old('bank')" :options="['' => 'Semua bank'] + $biayaVa['bank']" />
                    <x-field name="berlaku_mulai_potongan" label="Berlaku mulai" type="date" :value="old('berlaku_mulai_potongan', now()->toDateString())" required />
                    <x-field name="catatan_potongan" label="Catatan (mis. dasar dari kontrak DOKU)" :value="old('catatan_potongan')" />
                    <div class="flex justify-end sm:col-span-2">
                        <button class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-dark">Simpan potongan</button>
                    </div>
                </form>

                @if ($biayaVa['potongan']->isNotEmpty())
                    <table class="mt-6 w-full text-sm">
                        <thead class="text-left text-xs uppercase tracking-wide text-gray-500">
                            <tr><th class="py-2">Berlaku mulai</th><th class="py-2">Bank</th><th class="py-2 text-right">Potongan</th><th class="py-2">Dicatat</th><th class="py-2">Catatan</th><th></th></tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($biayaVa['potongan'] as $r)
                                <tr>
                                    <td class="py-2">{{ \Illuminate\Support\Carbon::parse($r->berlaku_mulai)->translatedFormat('j M Y H:i') }}</td>
                                    <td class="py-2">{{ $r->bank ? ($biayaVa['bank'][$r->bank] ?? $r->bank) : 'Semua bank' }}</td>
                                    <td class="py-2 text-right tabular-nums">@rp($r->potongan)</td>
                                    <td class="py-2 text-gray-600">{{ $r->nama_pencatat ?? '—' }}</td>
                                    <td class="py-2 text-gray-600">{{ $r->catatan ?? '—' }}</td>
                                    <td class="py-2 text-right">
                                        @if (\Illuminate\Support\Carbon::parse($r->berlaku_mulai)->isFuture())
                                            <form method="POST" action="{{ route('company_settings.potongan_va.batal', $r->id) }}" data-confirm="Batalkan potongan terjadwal ini?">
                                                @csrf @method('DELETE')
                                                <button class="text-xs font-semibold text-amber-800 underline">Batalkan</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        @endif
    </div>
@endsection
