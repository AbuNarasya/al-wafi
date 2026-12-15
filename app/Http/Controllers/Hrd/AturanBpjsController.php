<?php

namespace App\Http\Controllers\Hrd;

use App\Exceptions\AppException;
use App\Http\Controllers\Controller;
use App\Models\Hrd\AturanBpjs;
use App\Services\Hrd\Bpjs;
use App\Services\Hrd\Pph21;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Tarif & batas upah BPJS per program, berlaku-mulai (HRD Fase 5). TERBUKA — satu hak dengan Aturan
 * Pajak (`hrd-aturan-pajak`). Mengubah = baris baru dengan tanggal berlaku; tanggal sama = ditimpa.
 */
class AturanBpjsController extends Controller
{
    public function index(): View
    {
        return view('hrd.aturan-bpjs.index', [
            'berlaku' => Bpjs::aturan(now()),
            'riwayat' => AturanBpjs::with('pengubah')->orderBy('program')->orderByDesc('berlaku_mulai')->get()->groupBy('program'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'program' => ['required', Rule::in(array_keys(AturanBpjs::PROGRAM))],
            'berlaku_mulai' => ['required', 'date'],
            'tarif_yayasan' => ['required', 'string', 'max:6'],
            'tarif_pegawai' => ['required', 'string', 'max:6'],
            'batas_upah' => ['nullable', 'regex:/^\d{1,12}$/'],
            'keterangan' => ['nullable', 'string', 'max:500'],
        ], ['batas_upah.regex' => 'Batas upah harus angka rupiah utuh.']);

        foreach (['tarif_yayasan', 'tarif_pegawai'] as $k) {
            try {
                Pph21::seperseratus($data[$k]);
            } catch (AppException $e) {
                throw ValidationException::withMessages([$k => $e->getMessage()]);
            }
        }

        $tanggal = Carbon::parse($data['berlaku_mulai'])->toDateString();
        $a = AturanBpjs::firstOrNew(['program' => $data['program'], 'berlaku_mulai' => $tanggal]);
        $baru = ! $a->exists;
        $a->fill([
            'tarif_yayasan' => str_replace(',', '.', $data['tarif_yayasan']),
            'tarif_pegawai' => str_replace(',', '.', $data['tarif_pegawai']),
            'batas_upah' => ($data['batas_upah'] ?? '') === '' ? null : (int) $data['batas_upah'],
            'keterangan' => $data['keterangan'] ?? null,
            'diubah_oleh' => $request->user()->id_pengguna,
        ])->save();

        return redirect()->route('hrd.aturan_bpjs.index')->with('status', AturanBpjs::PROGRAM[$data['program']]
            .($baru ? ': aturan baru disimpan' : ': aturan pada tanggal itu diperbarui').', berlaku mulai '.Carbon::parse($tanggal)->format('d/m/Y').'.');
    }
}
