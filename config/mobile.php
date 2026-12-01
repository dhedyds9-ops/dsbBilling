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
        'latest_version_code' => 10113,
        'latest_version_name' => '1.1.13',
        'minimum_supported_code' => 1,
        'apk_filename' => 'dsbilling-customer.apk',
        'download_url' => env('APP_URL', 'https://winets.mstore.id') . '/download-app/customer.apk',
        'release_notes' => "dsBilling Customer v1.1.13:\n- Perbaikan OTA Auto-Update In-App: Unduhan langsung tervalidasi integritasnya, mendukung pemasangan otomatis setelah izin 'Sumber Tidak Dikenal' diaktifkan, dan dukungan APK Signature v1/v2/v3.\n- Keamanan Sesi & Enkripsi: Enkripsi token ketat tanpa fallback plaintext, logout otomatis saat ganti server atau token kedaluwarsa (401), dan pembatasan log sensitif di build produksi.\n- Perbaikan Kontrak API & Stabilitas: Kompatibilitas penuh pembuatan/daftar tiket aduan, logout terpadu, perbaikan bug Speedtest (tanpa nilai palsu), penonaktifan tombol Putus pada klien ONT PPPoE, serta pencegahan crash saat berpindah tab.",
    ],
];
