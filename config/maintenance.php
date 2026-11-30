<?php

declare(strict_types=1);

/**
 * SSOT: Standard Operating Procedure (SOP) Maintenance Configuration
 * Mendefinisikan tipe maintenance, objek pemeliharaan jaringan, checklist per objek, dan periode jadwal berkala.
 */
return [
    /*
    |--------------------------------------------------------------------------
    | Tipe Pemeliharaan Jaringan (Maintenance Types)
    |--------------------------------------------------------------------------
    */
    'types' => [
        'preventive' => [
            'name' => 'Preventive Maintenance',
            'label' => 'Preventif (Pencegahan Berkala)',
            'description' => 'Pemeriksaan rutin dan pembersihan perangkat untuk mencegah potensi downtime.',
            'default_sla_hours' => 24,
            'requires_before_after_photos' => true,
        ],
        'corrective' => [
            'name' => 'Corrective Maintenance',
            'label' => 'Korektif (Perbaikan / Relokasi)',
            'description' => 'Perbaikan atas kerusakan fisik kabel, ODP, atau penggantian modul yang bermasalah.',
            'default_sla_hours' => 8,
            'requires_before_after_photos' => true,
        ],
        'emergency' => [
            'name' => 'Emergency Maintenance',
            'label' => 'Darurat (Force Majeure)',
            'description' => 'Tindakan cepat penanganan kabel putus tertimpa pohon, tiang roboh, atau OLT down total.',
            'default_sla_hours' => 4,
            'requires_before_after_photos' => true,
        ],
        'scheduled' => [
            'name' => 'Scheduled Maintenance',
            'label' => 'Terjadwal (Maintenance Window)',
            'description' => 'Pekerjaan terencana seperti upgrade firmware, migrasi core, atau splicing backbone.',
            'default_sla_hours' => 12,
            'requires_before_after_photos' => true,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Objek Pemeliharaan Jaringan (Maintenance Objects)
    |--------------------------------------------------------------------------
    */
    'objects' => [
        'olt' => [
            'name' => 'OLT (Optical Line Terminal)',
            'category' => 'active_device',
            'description' => 'Perangkat OLT pusat penyedia layanan FTTH GPON/EPON.',
        ],
        'odc' => [
            'name' => 'ODC (Optical Distribution Cabinet)',
            'category' => 'passive_infrastructure',
            'description' => 'Kabinet distribusi kabel feeder ke distribution.',
        ],
        'odp' => [
            'name' => 'ODP (Optical Distribution Point)',
            'category' => 'passive_infrastructure',
            'description' => 'Kotak pembagi sinyal optik ke kabel dropcore pelanggan.',
        ],
        'splitter' => [
            'name' => 'Optical Splitter',
            'category' => 'passive_component',
            'description' => 'Komponen pemecah sinyal optik (1:2, 1:4, 1:8, 1:16).',
        ],
        'closure' => [
            'name' => 'Joint Closure FO',
            'category' => 'passive_infrastructure',
            'description' => 'Pelindung sambungan kabel fiber optic pada tiang atau tanam.',
        ],
        'cable_fo' => [
            'name' => 'Kabel FO (Feeder / Distribusi / Dropcore)',
            'category' => 'fiber_cable',
            'description' => 'Jalur kabel udara atau tanah beserta aksesoris penegang.',
        ],
        'onu' => [
            'name' => 'ONU / ONT Pelanggan',
            'category' => 'customer_premise',
            'description' => 'Modem terminal optik di sisi pelanggan.',
        ],
        'mikrotik' => [
            'name' => 'MikroTik / Core Router',
            'category' => 'active_device',
            'description' => 'Router gateway, PPPoE server, bandwidth limiter, dan BGP routing.',
        ],
        'network_infrastructure' => [
            'name' => 'Infrastruktur Jaringan (POP / Tower / Power)',
            'category' => 'site_infrastructure',
            'description' => 'Shelter POP, tiang tower, grounding, solar panel, dan Bank Battery / UPS.',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Standard Checklist per Objek Pemeliharaan
    |--------------------------------------------------------------------------
    */
    'checklists' => [
        'olt' => [
            ['code' => 'fan_cooling', 'label' => 'Kebersihan kipas pendingin & filter udara', 'mandatory' => true],
            ['code' => 'power_supply', 'label' => 'Pemeriksaan tegangan PSU ganda & redundansi AC/DC', 'mandatory' => true],
            ['code' => 'temperature', 'label' => 'Suhu chassis OLT normal (< 55°C)', 'mandatory' => true],
            ['code' => 'sfp_rx_tx', 'label' => 'Pemeriksaan optical power modul SFP PON & Uplink', 'mandatory' => true],
            ['code' => 'cpu_mem_usage', 'label' => 'Utilisasi CPU dan Memori control board (< 70%)', 'mandatory' => false],
            ['code' => 'patchcord_odf', 'label' => 'Kebersihan konektor patchcord & kerapihan ODF', 'mandatory' => true],
        ],
        'odc' => [
            ['code' => 'cabinet_lock', 'label' => 'Kondisi fisik pintu, engsel & sistem penguncian kabinet', 'mandatory' => true],
            ['code' => 'cleanliness', 'label' => 'Kebersihan ruang dalam (bebas debu, air, sarang serangga)', 'mandatory' => true],
            ['code' => 'feeder_management', 'label' => 'Manajemen kerapihan kabel feeder & distribution tray', 'mandatory' => true],
            ['code' => 'splitter_odc', 'label' => 'Pemeriksaan redaman input & output splitter kabinet', 'mandatory' => true],
            ['code' => 'labeling', 'label' => 'Kelengkapan dan kejelasan label port feeder/distribution', 'mandatory' => false],
            ['code' => 'grounding', 'label' => 'Kondisi koneksi grounding dan kawat tembaga', 'mandatory' => false],
        ],
        'odp' => [
            ['code' => 'box_physical', 'label' => 'Kondisi fisik box ODP (kancing pengunci & seal karet kedap air)', 'mandatory' => true],
            ['code' => 'pole_clamp', 'label' => 'Kondisi braket tiang / span clamp kencang dan tidak berkarat', 'mandatory' => true],
            ['code' => 'adapter_clean', 'label' => 'Kebersihan adapter SC/UPC atau SC/APC', 'mandatory' => true],
            ['code' => 'input_rx', 'label' => 'Pengukuran redaman optik input ODP (< -24 dBm)', 'mandatory' => true],
            ['code' => 'port_uniformity', 'label' => 'Keseragaman redaman pada seluruh port splitter aktif', 'mandatory' => true],
            ['code' => 'tray_bending', 'label' => 'Kerapihan pigtail pada tray (radius bending aman)', 'mandatory' => false],
            ['code' => 'port_labeling', 'label' => 'Pelabelan nomor port dan identitas ODP', 'mandatory' => false],
        ],
        'splitter' => [
            ['code' => 'body_integrity', 'label' => 'Kondisi fisik bodi splitter & kabel ribbon/tube tidak tertekuk', 'mandatory' => true],
            ['code' => 'insertion_loss', 'label' => 'Pengukuran insertion loss sesuai rasio splitter', 'mandatory' => true],
            ['code' => 'ferrule_clean', 'label' => 'Pemeriksaan & pembersihan ferrule konektor', 'mandatory' => true],
        ],
        'closure' => [
            ['code' => 'seal_integrity', 'label' => 'Kerapatan seal mekanis / heat-shrink bebas rembesan air', 'mandatory' => true],
            ['code' => 'suspension_clamp', 'label' => 'Kondisi klem gantung tiang / span kawat kokoh', 'mandatory' => true],
            ['code' => 'splice_sleeve', 'label' => 'Kerapihan tray & pelindung splice protection sleeve utuh', 'mandatory' => true],
            ['code' => 'splice_loss', 'label' => 'Pengukuran redaman hasil sambungan (< 0.1 dB/core)', 'mandatory' => true],
            ['code' => 'cable_tag', 'label' => 'Pemasangan name tag / marking kabel pada closure', 'mandatory' => false],
        ],
        'cable_fo' => [
            ['code' => 'visual_route', 'label' => 'Inspeksi visual kelurusan bentangan kabel rute tiang', 'mandatory' => true],
            ['code' => 'hardware_clamp', 'label' => 'Aksesoris penegang (dead-end, span clamp, suspension) terpasang baik', 'mandatory' => true],
            ['code' => 'clearance_safety', 'label' => 'Jarak aman dari dahan pohon / kabel tegangan tinggi PLN', 'mandatory' => true],
            ['code' => 'slack_cable', 'label' => 'Kerapihan gulungan kabel cadangan (slack) pada tiang', 'mandatory' => false],
            ['code' => 'otdr_measurement', 'label' => 'Pengukuran total redaman kabel (dB / km)', 'mandatory' => false],
        ],
        'onu' => [
            ['code' => 'casing_ventilation', 'label' => 'Kondisi casing ONU, ventilasi bersih dari debu tebal', 'mandatory' => true],
            ['code' => 'patchcord_condition', 'label' => 'Kondisi patchcord kuning SC/UPC tidak tertekuk tajam', 'mandatory' => true],
            ['code' => 'optical_power_rx', 'label' => 'Pengukuran optical RX power (-8.00 s.d. -27.00 dBm)', 'mandatory' => true],
            ['code' => 'lan_wifi_status', 'label' => 'Pemeriksaan status port LAN & pancaran sinyal WiFi', 'mandatory' => true],
            ['code' => 'power_adapter', 'label' => 'Pemeriksaan adaptor 12V stabil dan tidak panas berlebih', 'mandatory' => true],
        ],
        'mikrotik' => [
            ['code' => 'fan_temp', 'label' => 'Status kipas pendingin & suhu CPU RouterOS (< 60°C)', 'mandatory' => true],
            ['code' => 'cpu_disk_usage', 'label' => 'Utilisasi CPU normal & sisa ruang penyimpanan memadai', 'mandatory' => true],
            ['code' => 'interface_errors', 'label' => 'Pemeriksaan link flapping & CRC error pada interface ethernet/SFP', 'mandatory' => true],
            ['code' => 'routing_sessions', 'label' => 'Status sesi BGP, OSPF, dan gateway redundansi aktif', 'mandatory' => false],
            ['code' => 'config_backup', 'label' => 'Pencadangan konfigurasi (.backup dan .rsc) terbaru', 'mandatory' => true],
        ],
        'network_infrastructure' => [
            ['code' => 'grounding_resistance', 'label' => 'Pengukuran tahanan grounding tanah (< 5 Ohm)', 'mandatory' => true],
            ['code' => 'ups_battery_bank', 'label' => 'Pemeriksaan voltase baterai & simulasi backup UPS', 'mandatory' => true],
            ['code' => 'shelter_ac_climate', 'label' => 'Suhu ruangan shelter POP dingin & AC berfungsi normal', 'mandatory' => true],
            ['code' => 'tower_guy_wires', 'label' => 'Kekencangan tali spanner tiang & struktur tower bebas karat', 'mandatory' => true],
            ['code' => 'rack_management', 'label' => 'Kerapihan instalasi rak server, kabel power & kabel data', 'mandatory' => false],
            ['code' => 'cctv_physical_sec', 'label' => 'Pemeriksaan kamera CCTV & akses kunci pintu POP', 'mandatory' => false],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Periode Jadwal Berkala (Recurring Frequencies)
    |--------------------------------------------------------------------------
    */
    'recurrence_periods' => [
        'weekly' => ['label' => 'Mingguan (7 Hari)', 'days' => 7],
        'biweekly' => ['label' => 'Dua Mingguan (14 Hari)', 'days' => 14],
        'monthly' => ['label' => 'Bulanan (30 Hari)', 'days' => 30],
        'quarterly' => ['label' => 'Triwulan (90 Hari)', 'days' => 90],
        'semiannual' => ['label' => 'Semester (180 Hari)', 'days' => 180],
        'yearly' => ['label' => 'Tahunan (365 Hari)', 'days' => 365],
    ],

    /*
    |--------------------------------------------------------------------------
    | Hasil Inspeksi (Inspection Results)
    |--------------------------------------------------------------------------
    */
    'inspection_results' => [
        'pass' => ['label' => 'Lolos / Kondisi Prima (Pass)', 'badge_color' => 'emerald'],
        'warning' => ['label' => 'Peringatan / Perlu Pengawasan (Warning)', 'badge_color' => 'amber'],
        'fail' => ['label' => 'Gagal / Ditemukan Kerusakan Kritis (Fail)', 'badge_color' => 'rose'],
        'needs_action' => ['label' => 'Memerlukan Tindak Lanjut (Action Required)', 'badge_color' => 'blue'],
    ],
];
