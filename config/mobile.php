<?php

return [
    'staff' => [
        'latest_version_code' => 10145,
        'latest_version_name' => '1.1.45',
        'minimum_supported_code' => 1,
        'apk_filename' => 'dsbilling-staff.apk',
        'download_url' => env('APP_URL', 'https://winets.mstore.id') . '/download-app/staff.apk',
        'release_notes' => "dsBilling Staff & Reseller v1.1.45:\n- Wizard PSB: keyboard tidak lagi menutupi kolom input (Alamat, dll) di seluruh halaman.\n- Popup Pilih Pelanggan: daftar tetap terlihat dan dapat digulir saat keyboard muncul.\n- Paket PPPoE & Hotspot kini tampil lengkap pada provisioning ONT (sebelumnya hanya paket Voucher).\n- Pemilihan ODP: menampilkan pesan jelas beserta tombol Muat Ulang saat data ODP kosong/gagal dimuat.\n- Label harga paket (Gratis vs berbayar) kini konsisten di semua layar.\n- Detail GenieACS lebih cepat: pemuatan telemetri dioptimalkan (mengurangi permintaan berulang ke modem).",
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
