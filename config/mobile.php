<?php

return [
    'staff' => [
        'latest_version_code' => 10138,
        'latest_version_name' => '1.1.38',
        'minimum_supported_code' => 1,
        'apk_filename' => 'dsbilling-staff.apk',
        'download_url' => env('APP_URL', 'https://winets.mstore.id') . '/download-app/staff.apk',
        'release_notes' => "dsBilling Staff & Reseller v1.1.38:\n- Perbaikan Tugas Lapangan & Tiket Gangguan: Seluruh kategori tiket baru (Internet, LOS, Gangguan, Kabel, Billing, dll.) langsung tampil sinkron di tab Semua Tugas & Tiket Gangguan Android.\n- Perbaikan Summon TR-069 Live: Eksekusi task paralel lebih cepat, timeout client diperpanjang (45 detik), URL encoding aman (%20), serta pesan error/offline akurat.\n- Notifikasi Instalasi, Gangguan & Tiket: Dukungan alert In-App + FCM Push untuk instalasi PSB, tiket baru, dan alarm outage.",
    ],
    'customer' => [
        'latest_version_code' => 10113,
        'latest_version_name' => '1.1.13',
        'minimum_supported_code' => 1,
        'apk_filename' => 'dsbilling-customer.apk',
        'download_url' => env('APP_URL', 'https://winets.mstore.id') . '/download-app/customer.apk',
        'release_notes' => "dsBilling Customer v1.1.13:\n- Perbaikan OTA Auto-Update In-App: Unduhan langsung tervalidasi integritasnya, mendukung pemasangan otomatis setelah izin 'Sumber Tidak Dikenal' diaktifkan, dan dukungan APK Signature v1/v2/v3.\n- Keamanan Sesi & Enkripsi: Enkripsi token ketat tanpa fallback plaintext, logout otomatis saat ganti server atau token kedaluwarsa (401), dan pembatasan log sensitif di build produksi.\n- Perbaikan Kontrak API & Stabilitas: Kompatibilitas penuh pembuatan/daftar tiket aduan, logout terpadu, perbaikan bug Speedtest (tanpa nilai palsu), penonaktifan tombol Putus pada klien ONT PPPoE, serta pencegahan crash saat berpindah tab.",
    ],
];
