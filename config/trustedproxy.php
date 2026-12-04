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
    | Default: loopback + rentang jaringan privat (RFC1918). Rentang privat
    | diperlukan karena Nginx berjalan sebagai container terpisah
    | (docker-compose.production.yml → dsb_web) sehingga REMOTE_ADDR PHP-FPM
    | adalah IP bridge Docker (mis. 172.x.x.x), bukan loopback. Aman karena
    | port PHP-FPM tidak diekspos publik dan Nginx menimpa header
    | X-Forwarded-For dengan $remote_addr.
    |
    | Bila berada di belakang CDN/Load Balancer eksternal (mis. Cloudflare),
    | tambahkan rentang IP CDN tersebut pada TRUSTED_PROXIES, lalu jalankan
    | `php artisan config:cache`.
    |
    */

    'proxies' => env('TRUSTED_PROXIES', '127.0.0.1,::1,10.0.0.0/8,172.16.0.0/12,192.168.0.0/16'),

];
