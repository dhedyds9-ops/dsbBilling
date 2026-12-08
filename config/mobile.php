<?php

return [
    'staff' => [
        'latest_version_code' => 10142,
        'latest_version_name' => '1.1.42',
        'minimum_supported_code' => 1,
        'apk_filename' => 'dsbilling-staff.apk',
        'download_url' => env('APP_URL', 'https://winets.mstore.id') . '/download-app/staff.apk',
        'release_notes' => "dsBilling Staff & Reseller v1.1.42:\n- Logo Struk Lebih Jelas: Menampilkan logo perusahaan berukuran besar tanpa teks nama company ganda.\n- Pesan WhatsApp Ringkas: Caption pengiriman struk WA disederhanakan menjadi 'Bukti pembayaran Lunas'.",
    ],
    'customer' => [
        'latest_version_code' => 10116,
        'latest_version_name' => '1.1.16',
        'minimum_supported_code' => 1,
        'apk_filename' => 'dsbilling-customer.apk',
        'download_url' => env('APP_URL', 'https://winets.mstore.id') . '/download-app/customer.apk',
        'release_notes' => "dsBilling Client v1.1.16:\n- Perbaikan Status Koneksi ONT/Internet: Akurat menampilkan Offline/Belum Terhubung saat modem/router belum aktif.\n- Perbaikan Pengaturan WiFi ONT: Status modem tidak lagi tampil online saat perangkat ONT tidak terhubung.\n- Tampilan Tagihan Beranda Lebih Rapi: Badge Belum Lunas dan tombol Bayar Sekarang lebih proporsional.\n- Perbaikan alur Payment Gateway & auto-refresh status lunas setelah kembali dari checkout.",
    ],
];
