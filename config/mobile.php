<?php

return [
    'staff' => [
        'latest_version_code' => 10137,
        'latest_version_name' => '1.1.37',
        'minimum_supported_code' => 1,
        'apk_filename' => 'dsbilling-staff.apk',
        'download_url' => env('APP_URL', 'https://winets.mstore.id') . '/download-app/staff.apk',
        'release_notes' => "dsBilling Staff & Reseller v1.1.37:\n- Pisah Tab Perangkat GenieACS & ONU OLT: Tab khusus GenieACS (TR-069) dan ONU OLT di Dashboard dan menu Perangkat dengan indikator sumber data & sinkronisasi 100% sama dengan Web.\n- Perbaikan OTA Auto-Update In-App: Validasi integritas file APK otomatis, lanjut pemasangan otomatis setelah izin 'Sumber Tidak Dikenal' diaktifkan (Android 8–15), dukungan APK Signature v1/v2/v3, dan MIME type installer standar.\n- Paritas Data Web & Mobile: Status ONU/ACS, redaman optik RX/TX, dan deteksi merek/model sesuai CanonicalOnuDataService.",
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
