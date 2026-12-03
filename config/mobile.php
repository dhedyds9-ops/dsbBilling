<?php

return [
    'staff' => [
        'latest_version_code' => 10140,
        'latest_version_name' => '1.1.40',
        'minimum_supported_code' => 1,
        'apk_filename' => 'dsbilling-staff.apk',
        'download_url' => env('APP_URL', 'https://winets.mstore.id') . '/download-app/staff.apk',
        'release_notes' => "dsBilling Staff & Reseller v1.1.40:\n- Multi-SSID Huawei & FiberHome: Perbaikan aktivasi dan konfigurasi SSID 2, 3, 4 serta 5G tanpa CWMP Fault 9005 atau bentrok indeks band.\n- Konsistensi Dark & Light Mode: Penyeragaman seluruh token warna ds_*, login_*, drawable, layout layar, dialog, adapter daftar, dan kontrol toggle tema.\n- Sinkronisasi Pengaturan Wi-Fi: Pengiriman SSID, keamanan, dan status aktif terpadu saat toggle maupun simpan dari Detail Perangkat dan Diagnostik.",
    ],
    'customer' => [
        'latest_version_code' => 10114,
        'latest_version_name' => '1.1.14',
        'minimum_supported_code' => 1,
        'apk_filename' => 'dsbilling-customer.apk',
        'download_url' => env('APP_URL', 'https://winets.mstore.id') . '/download-app/customer.apk',
        'release_notes' => "dsBilling Client v1.1.14:\n- Desain Baru Halaman Beranda: Header Royal Blue dengan ilustrasi rumah WiFi dan logo dinamis dari web ISP.\n- Kartu Status Koneksi Live: Menampilkan status Online/Offline beserta IP Address, Model ONT, dan Redaman Optik.\n- Kartu Tagihan, Uji Kecepatan (Arc Gauge), Menu 6 Layanan, dan Kanal Bantuan WhatsApp/Telepon Admin.",
    ],
];
