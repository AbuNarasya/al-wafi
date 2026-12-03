<?php

namespace App\Http\Controllers;

use App\Http\Requests\CustomerRequest;
use App\Models\CoaDetail;
use App\Models\Customer;
use App\Models\CustomerType;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));

        $customers = Customer::query()->with('jenis')
            ->when($q !== '', fn ($query) => $query->where(
                fn ($w) => $w->where('kode_customer', 'ilike', "%{$q}%")->orWhere('nama_customer', 'ilike', "%{$q}%"),
            ))
            ->orderBy('kode_customer')->get();

        return view('customers.index', compact('customers', 'q'));
    }

    public function create(): View
    {
        return view('customers.form', ['customer' => new Customer(['status' => 'aktif']), ...$this->opsi()]);
    }

    public function store(CustomerRequest $request): RedirectResponse
    {
        $data = $request->tersimpan();
        if ($galat = $this->kartuBentrokSantri($data['uid_kartu'] ?? null)) {
            return back()->withInput($request->except('pin'))->withErrors(['uid_kartu' => $galat]);
        }
        $c = Customer::create($data);
        $this->simpanPin($request, $c->kode_customer);

        return redirect()->route('customers.index')->with('status', 'Customer berhasil ditambahkan.');
    }

    /**
     * Kartu saldo pelanggan tak boleh memakai kartu yang terdaftar sebagai kartu SANTRI (3 Des 2026): kasir mengenali
     * kartu pelanggan lebih dulu, jadi kartu santri itu akan diam-diam memotong saldo orang lain. Di instans Wafi Mart
     * kartu santri ada di ERP Al Wafi → ditanyakan lewat penghubung.
     */
    private function kartuBentrokSantri(?string $uid): ?string
    {
        if (! $uid) {
            return null;
        }
        if (\App\Models\KartuSantri::where('uid', $uid)->where('status', '!=', 'dilepas')->exists()) {
            return 'Kartu ini terdaftar sebagai kartu santri — pakai kartu lain.';
        }
        if (\App\Services\Modules\KasirService::lewatPenghubung()) {
            try {
                app(\App\Services\Penghubung\KlienDompetToko::class)->cekKartu($uid, '0');

                return 'Kartu ini terdaftar sebagai kartu santri di ERP Al Wafi — pakai kartu lain.';
            } catch (\App\Exceptions\AppException $e) {
                if ($e->status === 404) {
                    return null;   // bukan kartu santri
                }

                return 'Belum bisa memastikan kartu ini bukan kartu santri (penghubung ERP Al Wafi tak menjawab) — coba lagi sebentar lagi.';
            }
        }

        return null;
    }

    private function simpanPin(CustomerRequest $request, string $kode): void
    {
        if (! $request->has('isian_kasir')) {
            return;
        }
        if ($request->boolean('hapus_pin')) {
            (new \App\Services\Modules\SaldoPelangganService)->aturPin($kode, null);
        } elseif ($request->filled('pin')) {
            (new \App\Services\Modules\SaldoPelangganService)->aturPin($kode, $request->input('pin'));
        }
    }

    public function edit(Customer $customer): View
    {
        return view('customers.form', ['customer' => $customer, ...$this->opsi()]);
    }

    public function update(CustomerRequest $request, Customer $customer): RedirectResponse
    {
        $data = $request->tersimpan();
        if (array_key_exists('uid_kartu', $data) && $data['uid_kartu'] !== $customer->uid_kartu
            && ($galat = $this->kartuBentrokSantri($data['uid_kartu']))) {
            return back()->withInput($request->except('pin'))->withErrors(['uid_kartu' => $galat]);
        }
        $customer->update($data);
        $this->simpanPin($request, $customer->kode_customer);

        return redirect()->route('customers.index')->with('status', 'Customer berhasil diperbarui.');
    }

    public function destroy(Customer $customer): RedirectResponse
    {
        try {
            $customer->delete();
        } catch (QueryException $e) {
            return redirect()->route('customers.index')->with('error', 'Customer tidak bisa dihapus karena masih dipakai transaksi.');
        }

        return redirect()->route('customers.index')->with('status', 'Customer berhasil dihapus.');
    }

    private function opsi(): array
    {
        $coa = ['' => '— Pakai default —'] + CoaDetail::where('status', 'aktif')->orderBy('kode_coa')->get()
            ->mapWithKeys(fn ($c) => [$c->kode_coa => "{$c->kode_coa} — {$c->nama_coa}"])->all();

        return [
            'jenisOptions' => CustomerType::where('status', 'aktif')->orderBy('kode_jenis_customer')->get()
                ->mapWithKeys(fn ($t) => [$t->kode_jenis_customer => "{$t->kode_jenis_customer} — {$t->nama}"])->all(),
            'coaOptions' => $coa,
        ];
    }
}
