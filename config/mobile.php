<?php

return [
    'staff' => [
        'latest_version_code' => 10139,
        'latest_version_name' => '1.1.39',
        'minimum_supported_code' => 1,
        'apk_filename' => 'dsbilling-staff.apk',
        'download_url' => env('APP_URL', 'https://winets.mstore.id') . '/download-app/staff.apk',
        'release_notes' => "dsBilling Staff & Reseller v1.1.39:\n- Tampilan Tab Perangkat (GenieACS & ONU OLT): Penghapusan baris filter duplikat di bawah kolom pencarian; kartu ringkasan atas (Total Modem, Online, Offline, Redaman) kini berfungsi langsung sebagai filter.\n- Perbaikan Summon Live & Detail Work Order: Penghapusan query kolom company_id yang menyebabkan gagal summon serta pembukaan detail SPK lintas cabang tanpa error.\n- Deduplikasi 1 Tiket = 1 SPK: Pembuatan tiket PSB menghasilkan tepat 1 Work Order instalasi beserta alamat lengkap pelanggan.",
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
