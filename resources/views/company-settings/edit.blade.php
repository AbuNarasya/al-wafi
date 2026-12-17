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

            @if (\App\Support\Instans::portalWali())
                <p class="rounded-lg border border-gray-200 bg-gray-50 p-4 text-xs text-gray-600">
                    Akun, biaya, dan batas bayar Virtual Account DOKU pindah ke <b>KEUANGAN › Pengaturan Payment Gateway › DOKU</b>.
                </p>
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

    </div>
@endsection
