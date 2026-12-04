<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies
    |--------------------------------------------------------------------------
    |
    | Daftar IP/CIDR proxy tepercaya (dipisah koma) yang diizinkan mengirim
    | header X-Forwarded-*. Mencegah spoofing X-Forwarded-For yang dapat
    | melewati rate limiting berbasis IP.
    |
    | Default: Nginx pada host yang sama (loopback). Bila berada di belakang
    | CDN/Load Balancer eksternal (mis. Cloudflare), isi TRUSTED_PROXIES
    | dengan rentang IP CDN tersebut, lalu jalankan `php artisan config:cache`.
    |
    */

    'proxies' => env('TRUSTED_PROXIES', '127.0.0.1,::1'),

];
