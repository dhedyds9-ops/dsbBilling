<?php

return [
    'staff' => [
        'latest_version_code' => 10141,
        'latest_version_name' => '1.1.41',
        'minimum_supported_code' => 1,
        'apk_filename' => 'dsbilling-staff.apk',
        'download_url' => env('APP_URL', 'https://winets.mstore.id') . '/download-app/staff.apk',
        'release_notes' => "dsBilling Staff & Reseller v1.1.41:\n- Struk Digital Gaya DANA: Tampilan bukti pembayaran lunas modern lengkap dengan info metode bayar, kasir, pelanggan, dan paket.\n- Kirim Struk via WhatsApp: Ekspor struk ke gambar PNG dan kirim langsung ke WhatsApp pelanggan setelah pembayaran tunai maupun dari daftar tagihan lunas.",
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
