<?php

return [
    'staff' => [
        'latest_version_code' => 10144,
        'latest_version_name' => '1.1.44',
        'minimum_supported_code' => 1,
        'apk_filename' => 'dsbilling-staff.apk',
        'download_url' => env('APP_URL', 'https://winets.mstore.id') . '/download-app/staff.apk',
        'release_notes' => "dsBilling Staff & Reseller v1.1.44:\n- Sinkronisasi Status Voucher: Kartu Terpakai & Kedaluwarsa kini konsisten dengan daftar (voucher yang lewat masa aktif otomatis berstatus Kedaluwarsa).\n- Jatuh Tempo Voucher: Kolom menampilkan tanggal & jam, plus waktu login (aktivasi) dan waktu kedaluwarsa.\n- Masa Aktif Voucher mengikuti pengaturan paket (Service Profile) sehingga seragam dengan web dan RADIUS.",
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
