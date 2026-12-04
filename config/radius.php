<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Shared RADIUS Secret (NAS secret)
    |--------------------------------------------------------------------------
    | Secret bersama antara dsBilling dan FreeRADIUS / NAS (MikroTik).
    | WAJIB diisi pada lingkungan produksi (RADIUS_SECRET).
    | Tidak ada default: nilai kosong harus memicu kegagalan keras, bukan
    | diam-diam memakai secret publik yang sama untuk semua router.
    */
    'secret' => env('RADIUS_SECRET'),
];
