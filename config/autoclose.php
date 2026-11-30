<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Operational Mode
    |--------------------------------------------------------------------------
    | 'shadow': Evaluates rules, logs transparent results (PASS/FAIL/PENDING),
    |           stores audit logs without altering WorkOrder status automatically.
    | 'active': Evaluates rules and, if all pass with no pending/failed checks,
    |           automatically executes auto-close transition with DB transactions.
    */
    'mode' => env('FIELD_SERVICE_AUTO_CLOSE_MODE', 'shadow'),

    /*
    |--------------------------------------------------------------------------
    | Anti-Auto-Close Guards (Mandatory Human QC)
    |--------------------------------------------------------------------------
    | Any match in these categories, objects, or priorities strictly disqualifies
    | the work order from auto-close, regardless of technical measurements.
    */
    'never_auto_close' => [
        'mass_outage' => true,
        'categories' => [
            'mass_outage',
            'gangguan_massal',
            'backbone',
            'core',
            'olt',
            'olt_incident',
            'odc',
            'odc_splice',
            'infrastructure',
            'server',
            'security',
        ],
        'objects' => [
            'olt',
            'odc',
            'backbone',
            'network_infrastructure',
        ],
        'priorities' => [
            'emergency',
            'critical',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Optical Power RX Threshold Profiles (dBm)
    |--------------------------------------------------------------------------
    | Based on technology class, vendor SFP profiles, and network design specs.
    | Non-universal: automatically resolved per technology/vendor profile.
    */
    'optical_profiles' => [
        'default' => [
            'min_rx' => -27.00,
            'max_rx' => -8.00,
            'warning_min' => -25.00,
            'warning_max' => -10.00,
            'description' => 'Standard ITU-T G.984 GPON Class B+ (-8 s.d -27 dBm)',
        ],
        'gpon_class_b_plus' => [
            'min_rx' => -27.00,
            'max_rx' => -8.00,
            'warning_min' => -25.00,
            'warning_max' => -10.00,
            'description' => 'ITU-T G.984 GPON Class B+ (-8 s.d -27 dBm)',
        ],
        'gpon_class_c_plus' => [
            'min_rx' => -30.00,
            'max_rx' => -8.00,
            'warning_min' => -28.00,
            'warning_max' => -10.00,
            'description' => 'ITU-T G.984 GPON Class C+ High Sensitivity (-8 s.d -30 dBm)',
        ],
        'epon' => [
            'min_rx' => -24.00,
            'max_rx' => -3.00,
            'warning_min' => -22.00,
            'warning_max' => -5.00,
            'description' => 'IEEE 802.3ah 1000BASE-PX20 EPON (-3 s.d -24 dBm)',
        ],
        'epon_px20_plus' => [
            'min_rx' => -27.00,
            'max_rx' => -3.00,
            'warning_min' => -25.00,
            'warning_max' => -5.00,
            'description' => 'EPON PX20+ Enhanced (-3 s.d -27 dBm)',
        ],
        'xgs_pon' => [
            'min_rx' => -28.00,
            'max_rx' => -9.00,
            'warning_min' => -26.00,
            'warning_max' => -11.00,
            'description' => 'ITU-T G.9807.1 XGS-PON N1/N2 (-9 s.d -28 dBm)',
        ],
        'vendors' => [
            'huawei' => 'gpon_class_c_plus',
            'zte' => 'gpon_class_c_plus',
            'fiberhome' => 'gpon_class_b_plus',
            'hsgq' => 'epon_px20_plus',
            'vsol' => 'epon_px20_plus',
            'cdata' => 'epon_px20_plus',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Standard Requirements per Job Source Type
    |--------------------------------------------------------------------------
    */
    'requirements' => [
        'ticket' => [
            'require_check_in' => true,
            'require_root_cause' => true,
            'require_resolution' => true,
            'require_documentation' => true,
            'min_photos' => 1,
            'require_customer_confirmation' => true,
            'require_service_normal' => true,
            'require_material_reconciled' => true,
            'allow_critical' => false,
        ],
        'installation' => [
            'require_check_in' => true,
            'require_valid_customer' => true,
            'require_documentation' => true,
            'min_photos' => 2,
            'require_customer_signature' => true,
            'require_onu_serial' => true,
            'require_onu_online' => true,
            'require_optical_rx' => true,
            'require_pppoe_auth' => true,
            'require_material_recorded' => true,
            'allow_critical' => false,
        ],
        'maintenance' => [
            'require_check_in' => true,
            'require_checklist_complete' => true,
            'require_photos' => true,
            'min_photos' => 2,
            'require_measurements' => true,
            'require_inspection_pass' => true,
            'allow_critical' => false,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | External Integration Failure Handling
    |--------------------------------------------------------------------------
    | When GenieACS, MikroTik, or OLT fails to respond or times out, the check
    | MUST NOT be marked as PASSED. It is assigned the status below.
    */
    'on_integration_failure' => 'PENDING',
];
