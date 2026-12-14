<?php

namespace App\Services\Hrd;

use RuntimeException;

/** Data gaji diminta padahal brankas HRD pada sesi ini belum dibuka (atau sudah terkunci lagi). */
class BrankasTerkunci extends RuntimeException
{
    public function __construct(string $pesan = 'Brankas gaji HRD terkunci — buka dulu dengan sandi brankas.')
    {
        parent::__construct($pesan);
    }
}
