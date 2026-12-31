<?php

namespace Tests\Unit;

use App\Support\Money;
use PHPUnit\Framework\TestCase;

/** Nilai barang = kuantiti 4 desimal × harga, dihitung penuh baru dibulatkan (audit Wafi Mart 31 Des 2026). */
class MoneyKaliTest extends TestCase
{
    public function test_kuantiti_empat_desimal_tidak_dipotong(): void
    {
        $this->assertSame('2500.00', Money::kali('0.125', '20000'));
        $this->assertSame('100.00', Money::kali('0.005', '20000'));
        $this->assertSame('61999.95', Money::kali('123.9999', '500'));
        $this->assertSame('0.67', Money::kali('0.3333', '2'));
        $this->assertSame('-2500.00', Money::kali('-0.125', '20000'));
        $this->assertSame('12000.00', Money::kali(3, 4000));
        $this->assertSame('0.00', Money::kali(0, 4000));
    }
}
