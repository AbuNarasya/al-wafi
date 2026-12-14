<?php

/**
 * Modul HRD — rencana di docs/rencana-modul-hrd.md.
 *
 * `aktif` = saklar seluruh grup menu HRD. Bawaan MATI: saat HRD dirilis ke produksi, kodenya
 * ikut masuk tanpa mengubah perilaku ERP sampai saklar ini dinyalakan (Fase 10).
 */
return [
    'aktif' => (bool) env('HRD_AKTIF', false),
];
