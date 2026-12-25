<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PAYMENT GATEWAY PINDAH KE DOKU (16 Des 2026, keputusan user: ganti penuh, VA saja).
 *
 * Midtrans tak pernah aktif di produksi (kunci kosong, 0 pesanan), jadi tak ada data yang dipindahkan —
 * tabel & kolom cukup diberi nama netral supaya tak terikat satu penyedia:
 *  • transaksi_midtrans(_tagihan) → transaksi_gateway(_tagihan)
 *  • snap_token → token_bayar, snap_url → url_bayar, transaction_id → ref_penyedia,
 *    status_midtrans → status_penyedia; tambah `request_id` (Request-Id DOKU saat membuat pesanan —
 *    wajib untuk membatalkan VA lewat API DOKU).
 *  • saklar pengaturan_metode_bayar.midtrans → online (nilainya dibawa apa adanya).
 *  • nama Rekening "Midtrans" → "DOKU" (hanya bila masih bernama bawaan).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::rename('transaksi_midtrans', 'transaksi_gateway');
        Schema::rename('transaksi_midtrans_tagihan', 'transaksi_gateway_tagihan');

        Schema::table('transaksi_gateway', function ($t) {
            $t->renameColumn('snap_token', 'token_bayar');
            $t->renameColumn('snap_url', 'url_bayar');
            $t->renameColumn('transaction_id', 'ref_penyedia');
            $t->renameColumn('status_midtrans', 'status_penyedia');
        });
        Schema::table('transaksi_gateway', function ($t) {
            $t->string('url_bayar', 500)->nullable()->change();
            $t->string('request_id', 128)->nullable()->after('url_bayar');
        });

        Schema::table('pengaturan_metode_bayar', fn ($t) => $t->renameColumn('midtrans', 'online'));

        DB::table('bank_accounts')->where('nama_rekening', 'Rekening Midtrans')
            ->update(['nama_rekening' => 'Rekening DOKU', 'nama_bank' => 'DOKU']);
        DB::table('coa_detail')->where('nama_coa', 'Rekening Midtrans')->update(['nama_coa' => 'Rekening DOKU']);
    }

    public function down(): void
    {
        DB::table('coa_detail')->where('nama_coa', 'Rekening DOKU')->update(['nama_coa' => 'Rekening Midtrans']);
        DB::table('bank_accounts')->where('nama_rekening', 'Rekening DOKU')
            ->update(['nama_rekening' => 'Rekening Midtrans', 'nama_bank' => 'Midtrans']);

        Schema::table('pengaturan_metode_bayar', fn ($t) => $t->renameColumn('online', 'midtrans'));

        Schema::table('transaksi_gateway', function ($t) {
            $t->dropColumn('request_id');
        });
        Schema::table('transaksi_gateway', function ($t) {
            $t->renameColumn('token_bayar', 'snap_token');
            $t->renameColumn('url_bayar', 'snap_url');
            $t->renameColumn('ref_penyedia', 'transaction_id');
            $t->renameColumn('status_penyedia', 'status_midtrans');
        });
        Schema::rename('transaksi_gateway_tagihan', 'transaksi_midtrans_tagihan');
        Schema::rename('transaksi_gateway', 'transaksi_midtrans');
    }
};
