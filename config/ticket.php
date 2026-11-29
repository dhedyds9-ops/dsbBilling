<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Standard Ticket Categories (Kategori Standar Gangguan ISP)
    |--------------------------------------------------------------------------
    | Sesuai standar operasional NOC dsBilling Enterprise.
    */
    'categories' => [
        'internet_down' => [
            'label' => 'Internet Down',
            'description' => 'Layanan internet mati total, tidak dapat browsing',
            'severity' => 'high',
            'default_sla_hours' => 4,
            'is_critical' => false,
        ],
        'los' => [
            'label' => 'LOS (Lampu Merah)',
            'description' => 'Indikator LOS merah berkedip pada modem ONT / loss signal optik',
            'severity' => 'high',
            'default_sla_hours' => 4,
            'is_critical' => false,
        ],
        'onu_offline' => [
            'label' => 'ONU Offline',
            'description' => 'Perangkat ONT/ONU mati daya atau tidak terbaca di OLT/GenieACS',
            'severity' => 'medium',
            'default_sla_hours' => 6,
            'is_critical' => false,
        ],
        'pppoe_auth' => [
            'label' => 'PPPoE Authentication',
            'description' => 'Kegagalan autentikasi sesi dial PPPoE pada MikroTik/RADIUS',
            'severity' => 'medium',
            'default_sla_hours' => 3,
            'is_critical' => false,
        ],
        'slow_internet' => [
            'label' => 'Slow Internet',
            'description' => 'Kecepatan akses lambat, latency tinggi, atau paket FUP tercapai',
            'severity' => 'medium',
            'default_sla_hours' => 8,
            'is_critical' => false,
        ],
        'wifi' => [
            'label' => 'Wi-Fi Issue',
            'description' => 'Kendala sinyal Wi-Fi lemah, lupa password, atau interferensi channel',
            'severity' => 'low',
            'default_sla_hours' => 12,
            'is_critical' => false,
        ],
        'dropcore' => [
            'label' => 'Kabel Dropcore',
            'description' => 'Kabel optik dropcore putus, tertekuk, atau terjepit di rute pelanggan',
            'severity' => 'high',
            'default_sla_hours' => 4,
            'is_critical' => false,
        ],
        'odp' => [
            'label' => 'ODP (Optical Distribution Point)',
            'description' => 'Kendala pada box ODP tiang, port splitter kotor, atau kapasitas penuh',
            'severity' => 'high',
            'default_sla_hours' => 6,
            'is_critical' => false,
        ],
        'odc' => [
            'label' => 'ODC (Optical Distribution Cabinet)',
            'description' => 'Kendala splitter ODC, kabel feeder bermasalah',
            'severity' => 'critical',
            'default_sla_hours' => 3,
            'is_critical' => true,
        ],
        'olt' => [
            'label' => 'OLT (Optical Line Terminal)',
            'description' => 'Port PON OLT offline, modul SFP bermasalah, atau power down',
            'severity' => 'critical',
            'default_sla_hours' => 2,
            'is_critical' => true,
        ],
        'backbone' => [
            'label' => 'Backbone Fiber',
            'description' => 'Kabel transmisi fiber optik utama putus akibat proyek jalan/bencana',
            'severity' => 'critical',
            'default_sla_hours' => 2,
            'is_critical' => true,
        ],
        'mass_outage' => [
            'label' => 'Gangguan Massal',
            'description' => 'Gangguan berdampak luas pada banyak pelanggan dalam satu segmen',
            'severity' => 'critical',
            'default_sla_hours' => 2,
            'is_critical' => true,
        ],
        'other' => [
            'label' => 'Lainnya',
            'description' => 'Permintaan non-kategori atau kendala umum lainnya',
            'severity' => 'low',
            'default_sla_hours' => 24,
            'is_critical' => false,
        ],

        // Legacy compatibility
        'billing' => [
            'label' => 'Billing & Pembayaran',
            'description' => 'Kendala tagihan, konfirmasi pembayaran, atau isolir',
            'severity' => 'low',
            'default_sla_hours' => 24,
            'is_critical' => false,
        ],
        'internet' => [
            'label' => 'Internet',
            'description' => 'Kategori umum gangguan internet (legacy)',
            'severity' => 'medium',
            'default_sla_hours' => 6,
            'is_critical' => false,
        ],
        'installation' => [
            'label' => 'Instalasi Pasang Baru',
            'description' => 'Order instalasi baru (legacy)',
            'severity' => 'medium',
            'default_sla_hours' => 24,
            'is_critical' => false,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Standard Root Causes (Penyebab Utama Gangguan)
    |--------------------------------------------------------------------------
    */
    'root_causes' => [
        'fiber_cut_dropcore' => 'Kabel dropcore putus (dahan pohon / kendaraan)',
        'fiber_bend_high_loss' => 'Kabel fiber bending / redaman optik redup',
        'connector_broken' => 'Fast connector retak / rusak / kotor',
        'adapter_power_failure' => 'Adaptor daya ONT mati / tegangan drop',
        'onu_hardware_damaged' => 'Unit ONT/ONU rusak fisik / tersambar petir',
        'odp_port_damaged' => 'Port splitter ODP rusak / kotor / loss tinggi',
        'odc_splitter_fault' => 'Splitter ODC bermasalah / kabel feeder putus',
        'backbone_fiber_severed' => 'Kabel fiber optik backbone putus galian jalan',
        'olt_pon_card_down' => 'Port PON OLT offline / modul SFP failure',
        'power_blackout_area' => 'Mati listrik PLN di area pelanggan/POP',
        'pppoe_credentials_error' => 'Kredensial username / password PPPoE salah',
        'fup_bandwidth_exhausted' => 'Batas kuota FUP pelanggan tercapai',
        'wifi_interference_channel' => 'Interferensi frekuensi channel Wi-Fi 2.4/5GHz',
        'router_config_corrupted' => 'Konfigurasi router pelanggan ter-reset default',
        'other_cause' => 'Penyebab lainnya',
    ],

    /*
    |--------------------------------------------------------------------------
    | Standard Resolution Codes (Kode Tindakan Penyelesaian)
    |--------------------------------------------------------------------------
    */
    'resolution_codes' => [
        'spliced_fiber' => 'Penyambungan core kabel fiber (Splicing Fusion)',
        'replaced_dropcore' => 'Penarikan dan penggantian kabel dropcore baru',
        'replaced_connector' => 'Pemasangan fast connector SC/UPC baru',
        'replaced_adapter' => 'Penggantian adaptor daya ONT 12V',
        'swapped_onu' => 'Penggantian unit modem ONT (Swap ONU)',
        'swapped_odp_port' => 'Pindah ke port splitter ODP lain yang normal',
        'cleaned_optical_port' => 'Pembersihan port & konektor optik dengan alkohol',
        'reconfigured_pppoe' => 'Perbaikan akun & password PPPoE di MikroTik/RADIUS',
        'rebooted_ont_remotely' => 'Reboot modem ONT jarak jauh via GenieACS TR-069',
        'adjusted_wifi_settings' => 'Optimalisasi channel, SSID, dan password Wi-Fi',
        'power_restored' => 'Daya listrik PLN kembali normal',
        'customer_education' => 'Edukasi dan panduan penggunaan perangkat pelanggan',
        'other_resolution' => 'Tindakan perbaikan lainnya',
    ],

    /*
    |--------------------------------------------------------------------------
    | SLA Priority Presets (Target Waktu Penanganan)
    |--------------------------------------------------------------------------
    */
    'priorities' => [
        'urgent' => [
            'label' => 'Urgent / Kritis',
            'target_hours' => 2,
            'color' => '#EF4444',
        ],
        'high' => [
            'label' => 'Tinggi (High)',
            'target_hours' => 4,
            'color' => '#F59E0B',
        ],
        'medium' => [
            'label' => 'Sedang (Medium)',
            'target_hours' => 8,
            'color' => '#3B82F6',
        ],
        'low' => [
            'label' => 'Rendah (Low)',
            'target_hours' => 24,
            'color' => '#10B981',
        ],
    ],
];
