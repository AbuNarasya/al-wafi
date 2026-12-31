<?php

namespace App\Http\Controllers;

use App\Models\CompanySettings;
use App\Support\Instans;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * KEPENDIDIKAN › Dompet & Tabungan › Pengaturan (18 Des 2026): setor tunai langsung ke Dompet Santri, batas belanja
 * kartu harian bawaan & saklar umum auto-debet (31 Des 2026). Nilainya di `company_settings`; dilihat pemegang hak `dompet`, diubah hanya hak `pengaturan-dompet`.
 */
class PengaturanDompetController extends Controller
{
    public function edit(): View
    {
        abort_unless(Instans::fitur('pengaturan_santri'), 404);

        return view('dompet.pengaturan', ['s' => CompanySettings::find(1)]);
    }

    public function simpan(Request $request): RedirectResponse
    {
        abort_unless(Instans::fitur('pengaturan_santri'), 404);
        $d = $request->validate([
            'topup_tunai_dompet_santri' => ['required', 'boolean'],
            'batas_jajan_harian' => ['required', 'numeric', 'min:0', 'max:10000000'],
            'auto_debet_aktif' => ['sometimes', 'boolean'],
        ]);
        // Baris pengaturan dibuat oleh Pengaturan Perusahaan (nama & periode buku wajib) — di sini hanya diubah.
        $s = CompanySettings::find(1);
        if (! $s) {
            return back()->withInput()->with('error', 'Lengkapi SETTING AWAL › Pengaturan Perusahaan lebih dulu.');
        }
        // Model mencatat jejak perubahan (MencatatJejak).
        $s->update(['topup_tunai_dompet_santri' => $request->boolean('topup_tunai_dompet_santri'), 'batas_jajan_harian' => $d['batas_jajan_harian']]
            + ($request->has('auto_debet_aktif') ? ['auto_debet_aktif' => $request->boolean('auto_debet_aktif')] : []));

        return redirect()->route('dompet.pengaturan')->with('status', 'Pengaturan dompet santri disimpan.');
    }
}
