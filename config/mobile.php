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
        'latest_version_code' => 10115,
        'latest_version_name' => '1.1.15',
        'minimum_supported_code' => 1,
        'apk_filename' => 'dsbilling-customer.apk',
        'download_url' => env('APP_URL', 'https://winets.mstore.id') . '/download-app/customer.apk',
        'release_notes' => "dsBilling Client v1.1.15:\n- Pilihan Payment Gateway & Channel Dinamis: Pilih gateway online aktif (Tripay, Midtrans, Xendit, Duitku, iPaymu) serta saluran bayar langsung di detail tagihan.\n- Dukungan Instruksi VA & QRIS: Tampilkan nomor Virtual Account, kode bayar retail, atau QRIS dengan tombol salin cepat.\n- Perbaikan alur pembayaran online & pesan status transaksi lebih akurat.",
    ],
];
