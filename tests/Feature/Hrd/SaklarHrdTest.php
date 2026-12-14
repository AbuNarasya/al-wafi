<?php

namespace Tests\Feature\Hrd;

use Tests\TestCase;

class SaklarHrdTest extends TestCase
{
    public function test_saklar_hrd_bawaan_mati(): void
    {
        $this->assertFalse(config('hrd.aktif'));
    }
}
