<?php

namespace App\Services\ACS;

/**
 * VendorCapabilityCatalog
 *
 * Single Source of Truth for Multi-Vendor TR-069 & TR-181 Parameter Mappings,
 * Hardware Capabilities, and Verification Rules across ZTE, Huawei, FiberHome, CDATA, and Generic ONUs.
 */
class VendorCapabilityCatalog
{
    public const STATUS_DRAFT = 'Draft';
    public const STATUS_DISCOVERED = 'Discovered';
    public const STATUS_VERIFIED_READ = 'Verified Read';
    public const STATUS_VERIFIED_WRITE = 'Verified Write';
    public const STATUS_UNSUPPORTED = 'Unsupported';
    public const STATUS_FAILED = 'Failed';

    public const STATUS_PHYSICALLY_VERIFIED = 'PHYSICALLY_VERIFIED';
    public const STATUS_NOT_PHYSICALLY_VERIFIED = 'NOT_PHYSICALLY_VERIFIED';

    /**
     * Pre-defined vendor profiles with tested firmware and known parameter paths.
     */
    protected static array $catalog = [
        'zte' => [
            'vendor_name' => 'ZTE',
            'oui' => ['00259E', '0019C6', '002293', 'ZTEG', '5A544547', '28C01B', 'ZICG'],
            'models' => [
                'F670L' => [
                    'product_class' => 'F670L',
                    'data_model' => 'TR-098',
                    'hardware_versions' => ['V9.0', 'V1.0', 'V2.0'],
                    'software_versions' => ['V9.0.10P1N1', 'V9.0.10P2N1', 'V1.1.10P1T1'],
                    'bands' => ['2.4GHz', '5GHz'],
                    'max_ssids_24' => 4,
                    'max_ssids_5' => 4,
                    'lan_ports' => 4,
                    'optical' => [
                        'rx_path' => 'InternetGatewayDevice.WANDevice.1.X_ZTE-COM_WANPONInterfaceConfig.RXPower',
                        'tx_path' => 'InternetGatewayDevice.WANDevice.1.X_ZTE-COM_WANPONInterfaceConfig.TXPower',
                        'temp_path' => 'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_ZTE-COM_TransceiverTemperature',
                        'voltage_path' => 'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_ZTE-COM_TransceiverVoltage',
                        'bias_path' => 'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_ZTE-COM_TransceiverBiasCurrent',
                        'swap_rx_tx' => true, // ZTE firmware inversion
                        'rx_unit' => '0.01 dBm / dBm',
                        'formula' => 'val > 0 && val <= 6.0 ? tx_swapped : (val >= 60 ? val / 100 : val)',
                    ],
                    'wifi' => [
                        'base_path_24' => 'InternetGatewayDevice.LANDevice.1.WLANConfiguration',
                        'instances_24' => [1, 2, 3, 4],
                        'base_path_5' => 'InternetGatewayDevice.LANDevice.1.WLANConfiguration',
                        'instances_5' => [5, 6, 7, 8],
                        'rf_band_param' => 'X_ZTE-COM_RFBand',
                        'channel_param' => 'Channel',
                    ],
                    'wan' => [
                        'vlan_param' => 'X_ZTE-COM_VLANID',
                        'vlan_enable_param' => 'X_ZTE-COM_VLANEnable',
                        'service_list_param' => 'X_ZTE-COM_ServiceList',
                        'port_bind_param' => 'X_ZTE-COM_PortBind',
                    ],
                    'status' => self::STATUS_VERIFIED_WRITE,
                    'physical_verification' => self::STATUS_PHYSICALLY_VERIFIED,
                ],
                'F609' => [
                    'product_class' => 'F609',
                    'data_model' => 'TR-098',
                    'hardware_versions' => ['V3.0', 'V4.0', 'V5.3', 'V9.0'],
                    'software_versions' => ['V5.3.0P1T2', 'V7.0.10P1N1', 'V9.0.10P1N1'],
                    'bands' => ['2.4GHz'],
                    'max_ssids_24' => 4,
                    'max_ssids_5' => 0,
                    'lan_ports' => 4,
                    'optical' => [
                        'rx_path' => 'InternetGatewayDevice.WANDevice.1.X_ZTE-COM_WANPONInterfaceConfig.RXPower',
                        'tx_path' => 'InternetGatewayDevice.WANDevice.1.X_ZTE-COM_WANPONInterfaceConfig.TXPower',
                        'temp_path' => 'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_ZTE-COM_TransceiverTemperature',
                        'voltage_path' => 'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_ZTE-COM_TransceiverVoltage',
                        'bias_path' => 'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_ZTE-COM_TransceiverBiasCurrent',
                        'swap_rx_tx' => true,
                        'rx_unit' => '0.01 dBm / dBm',
                        'formula' => 'val > 0 && val <= 6.0 ? tx_swapped : (val >= 60 ? val / 100 : val)',
                    ],
                    'wifi' => [
                        'base_path_24' => 'InternetGatewayDevice.LANDevice.1.WLANConfiguration',
                        'instances_24' => [1, 2, 3, 4],
                        'base_path_5' => null,
                        'instances_5' => [],
                        'rf_band_param' => 'X_ZTE-COM_RFBand',
                        'channel_param' => 'Channel',
                    ],
                    'wan' => [
                        'vlan_param' => 'X_ZTE-COM_VLANID',
                        'vlan_enable_param' => 'X_ZTE-COM_VLANEnable',
                        'service_list_param' => 'X_ZTE-COM_ServiceList',
                        'port_bind_param' => 'X_ZTE-COM_PortBind',
                    ],
                    'status' => self::STATUS_VERIFIED_WRITE,
                    'physical_verification' => self::STATUS_PHYSICALLY_VERIFIED,
                ],
                'F663NV3A' => [
                    'product_class' => 'F663NV3A',
                    'data_model' => 'TR-098',
                    'hardware_versions' => ['V3.0', 'V1.0', 'V2.0'],
                    'software_versions' => ['V3.0.10P1T1', 'V3.0.10P1N1'],
                    'bands' => ['2.4GHz'],
                    'max_ssids_24' => 4,
                    'max_ssids_5' => 0,
                    'lan_ports' => 4,
                    'optical' => [
                        'rx_path' => 'InternetGatewayDevice.WANDevice.1.X_ZTE-COM_WANPONInterfaceConfig.RXPower',
                        'tx_path' => 'InternetGatewayDevice.WANDevice.1.X_ZTE-COM_WANPONInterfaceConfig.TXPower',
                        'temp_path' => 'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_ZTE-COM_TransceiverTemperature',
                        'voltage_path' => 'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_ZTE-COM_TransceiverVoltage',
                        'bias_path' => 'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_ZTE-COM_TransceiverBiasCurrent',
                        'swap_rx_tx' => true,
                        'rx_unit' => '0.01 dBm / dBm',
                        'formula' => 'val > 0 && val <= 6.0 ? tx_swapped : (val >= 60 ? val / 100 : val)',
                    ],
                    'wifi' => [
                        'base_path_24' => 'InternetGatewayDevice.LANDevice.1.WLANConfiguration',
                        'instances_24' => [1, 2, 3, 4],
                        'base_path_5' => null,
                        'instances_5' => [],
                        'rf_band_param' => 'X_ZTE-COM_RFBand',
                        'channel_param' => 'Channel',
                    ],
                    'wan' => [
                        'vlan_param' => 'X_ZTE-COM_VLANID',
                        'vlan_enable_param' => 'X_ZTE-COM_VLANEnable',
                        'service_list_param' => 'X_ZTE-COM_ServiceList',
                        'port_bind_param' => 'X_ZTE-COM_PortBind',
                    ],
                    'status' => self::STATUS_VERIFIED_WRITE,
                    'physical_verification' => self::STATUS_PHYSICALLY_VERIFIED,
                ],
                'F660' => [
                    'product_class' => 'F660',
                    'data_model' => 'TR-098',
                    'bands' => ['2.4GHz'],
                    'max_ssids_24' => 4,
                    'max_ssids_5' => 0,
                    'lan_ports' => 4,
                    'optical' => [
                        'rx_path' => 'InternetGatewayDevice.WANDevice.1.X_ZTE-COM_WANPONInterfaceConfig.RXPower',
                        'tx_path' => 'InternetGatewayDevice.WANDevice.1.X_ZTE-COM_WANPONInterfaceConfig.TXPower',
                        'swap_rx_tx' => true,
                        'rx_unit' => '0.01 dBm / dBm',
                        'formula' => 'val > 0 && val <= 6.0 ? tx_swapped : (val >= 60 ? val / 100 : val)',
                    ],
                    'wifi' => [
                        'base_path_24' => 'InternetGatewayDevice.LANDevice.1.WLANConfiguration',
                        'instances_24' => [1, 2, 3, 4],
                        'base_path_5' => null,
                        'instances_5' => [],
                        'rf_band_param' => 'X_ZTE-COM_RFBand',
                        'channel_param' => 'Channel',
                    ],
                    'wan' => [
                        'vlan_param' => 'X_ZTE-COM_VLANID',
                        'vlan_enable_param' => 'X_ZTE-COM_VLANEnable',
                        'service_list_param' => 'X_ZTE-COM_ServiceList',
                        'port_bind_param' => 'X_ZTE-COM_PortBind',
                    ],
                    'status' => self::STATUS_DISCOVERED,
                    'physical_verification' => self::STATUS_NOT_PHYSICALLY_VERIFIED,
                ],
                'F477' => [
                    'product_class' => 'F477',
                    'data_model' => 'TR-098',
                    'bands' => ['2.4GHz'],
                    'max_ssids_24' => 4,
                    'max_ssids_5' => 0,
                    'lan_ports' => 4,
                    'optical' => [
                        'rx_path' => 'InternetGatewayDevice.WANDevice.1.X_ZTE-COM_WANPONInterfaceConfig.RXPower',
                        'tx_path' => 'InternetGatewayDevice.WANDevice.1.X_ZTE-COM_WANPONInterfaceConfig.TXPower',
                        'swap_rx_tx' => true,
                        'rx_unit' => '0.01 dBm / dBm',
                        'formula' => 'val > 0 && val <= 6.0 ? tx_swapped : (val >= 60 ? val / 100 : val)',
                    ],
                    'wifi' => [
                        'base_path_24' => 'InternetGatewayDevice.LANDevice.1.WLANConfiguration',
                        'instances_24' => [1, 2, 3, 4],
                        'base_path_5' => null,
                        'instances_5' => [],
                        'rf_band_param' => 'X_ZTE-COM_RFBand',
                        'channel_param' => 'Channel',
                    ],
                    'wan' => [
                        'vlan_param' => 'X_ZTE-COM_VLANID',
                        'vlan_enable_param' => 'X_ZTE-COM_VLANEnable',
                        'service_list_param' => 'X_ZTE-COM_ServiceList',
                        'port_bind_param' => 'X_ZTE-COM_PortBind',
                    ],
                    'status' => self::STATUS_DISCOVERED,
                    'physical_verification' => self::STATUS_NOT_PHYSICALLY_VERIFIED,
                ],
                'F461HP' => [
                    'product_class' => 'F461HP',
                    'data_model' => 'TR-098',
                    'bands' => ['2.4GHz'],
                    'max_ssids_24' => 4,
                    'max_ssids_5' => 0,
                    'lan_ports' => 4,
                    'optical' => [
                        'rx_path' => 'InternetGatewayDevice.WANDevice.1.X_ZTE-COM_WANPONInterfaceConfig.RXPower',
                        'tx_path' => 'InternetGatewayDevice.WANDevice.1.X_ZTE-COM_WANPONInterfaceConfig.TXPower',
                        'swap_rx_tx' => true,
                        'rx_unit' => '0.01 dBm / dBm',
                        'formula' => 'val > 0 && val <= 6.0 ? tx_swapped : (val >= 60 ? val / 100 : val)',
                    ],
                    'wifi' => [
                        'base_path_24' => 'InternetGatewayDevice.LANDevice.1.WLANConfiguration',
                        'instances_24' => [1, 2, 3, 4],
                        'base_path_5' => null,
                        'instances_5' => [],
                        'rf_band_param' => 'X_ZTE-COM_RFBand',
                        'channel_param' => 'Channel',
                    ],
                    'wan' => [
                        'vlan_param' => 'X_ZTE-COM_VLANID',
                        'vlan_enable_param' => 'X_ZTE-COM_VLANEnable',
                        'service_list_param' => 'X_ZTE-COM_ServiceList',
                        'port_bind_param' => 'X_ZTE-COM_PortBind',
                    ],
                    'status' => self::STATUS_DISCOVERED,
                    'physical_verification' => self::STATUS_NOT_PHYSICALLY_VERIFIED,
                ],
                'F6201B' => [
                    'product_class' => 'F6201B',
                    'data_model' => 'TR-098',
                    'hardware_versions' => ['V9.3'],
                    'software_versions' => ['V9.3.10P4N3'],
                    'bands' => ['2.4GHz', '5GHz'],
                    'max_ssids_24' => 4,
                    'max_ssids_5' => 4,
                    'lan_ports' => 4,
                    'optical' => [
                        'rx_path' => 'InternetGatewayDevice.WANDevice.1.X_ZTE-COM_WANPONInterfaceConfig.RXPower',
                        'tx_path' => 'InternetGatewayDevice.WANDevice.1.X_ZTE-COM_WANPONInterfaceConfig.TXPower',
                        'swap_rx_tx' => true,
                        'rx_unit' => '0.01 dBm / dBm',
                        'formula' => 'val > 0 && val <= 6.0 ? tx_swapped : (val >= 60 ? val / 100 : val)',
                    ],
                    'wifi' => [
                        'base_path_24' => 'InternetGatewayDevice.LANDevice.1.WLANConfiguration',
                        'instances_24' => [1, 2, 3, 4],
                        'base_path_5' => 'InternetGatewayDevice.LANDevice.1.WLANConfiguration',
                        'instances_5' => [5, 6, 7, 8],
                        'rf_band_param' => 'X_ZTE-COM_RFBand',
                        'channel_param' => 'Channel',
                    ],
                    // F6201B (V9.3.x) exposes the same WAN leaves as the ZTE vendor default.
                    // The inline X_ZTE-COM_LanInterface leaf is frequently read-only, so the
                    // authoritative physical binding lives in InternetGatewayDevice.X_ZTE-COM_PortBinding.{n}.
                    'wan' => [
                        'vlan_param' => 'X_ZTE-COM_VLANID',
                        'vlan_enable_param' => 'X_ZTE-COM_VLANEnable',
                        'vlan_id_path' => 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.X_ZTE-COM_VLANID',
                        'service_list_param' => 'X_ZTE-COM_ServiceList',
                        'port_bind_param' => 'X_ZTE-COM_PortBind',
                        'port_bind_alias_param' => 'X_ZTE-COM_LanInterface',
                    ],
                    'status' => self::STATUS_DISCOVERED,
                    'physical_verification' => self::STATUS_NOT_PHYSICALLY_VERIFIED,
                ],
                'F672Y' => [
                    'product_class' => 'F672Y',
                    'data_model' => 'TR-098',
                    'bands' => ['2.4GHz', '5GHz'],
                    'max_ssids_24' => 4,
                    'max_ssids_5' => 4,
                    'lan_ports' => 4,
                    'optical' => [
                        'rx_path' => 'InternetGatewayDevice.WANDevice.1.X_ZTE-COM_WANPONInterfaceConfig.RXPower',
                        'tx_path' => 'InternetGatewayDevice.WANDevice.1.X_ZTE-COM_WANPONInterfaceConfig.TXPower',
                        'swap_rx_tx' => true,
                        'rx_unit' => '0.01 dBm / dBm',
                        'formula' => 'val > 0 && val <= 6.0 ? tx_swapped : (val >= 60 ? val / 100 : val)',
                    ],
                    'wifi' => [
                        'base_path_24' => 'InternetGatewayDevice.LANDevice.1.WLANConfiguration',
                        'instances_24' => [1, 2, 3, 4],
                        'base_path_5' => 'InternetGatewayDevice.LANDevice.1.WLANConfiguration',
                        'instances_5' => [5, 6, 7, 8],
                        'rf_band_param' => 'X_ZTE-COM_RFBand',
                        'channel_param' => 'Channel',
                    ],
                    // Newer ZTE firmware (F672Y) often omits X_ZTE-COM_PortBind or marks
                    // X_ZTE-COM_LanInterface read-only, so writers must probe writable leaves and
                    // reconcile InternetGatewayDevice.X_ZTE-COM_PortBinding.{n} / Layer2Bridging.
                    'wan' => [
                        'vlan_param' => 'X_ZTE-COM_VLANID',
                        'vlan_enable_param' => 'X_ZTE-COM_VLANEnable',
                        'vlan_id_path' => 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.X_ZTE-COM_VLANID',
                        'service_list_param' => 'X_ZTE-COM_ServiceList',
                        'port_bind_param' => 'X_ZTE-COM_PortBind',
                        'port_bind_alias_param' => 'X_ZTE-COM_LanInterface',
                    ],
                    'status' => self::STATUS_DISCOVERED,
                    'physical_verification' => self::STATUS_NOT_PHYSICALLY_VERIFIED,
                ],
            ],
            'vendor_default' => [
                'product_class' => 'ZTE Generic ONT',
                'data_model' => 'TR-098',
                'bands' => ['2.4GHz'],
                'max_ssids_24' => 4,
                'max_ssids_5' => 0,
                'lan_ports' => 4,
                'optical' => [
                    'rx_path' => 'InternetGatewayDevice.WANDevice.1.X_ZTE-COM_WANPONInterfaceConfig.RXPower',
                    'tx_path' => 'InternetGatewayDevice.WANDevice.1.X_ZTE-COM_WANPONInterfaceConfig.TXPower',
                    'swap_rx_tx' => true,
                    'rx_unit' => '0.01 dBm / dBm',
                    'formula' => 'val > 0 && val <= 6.0 ? tx_swapped : (val >= 60 ? val / 100 : val)',
                ],
                'wan' => [
                    'vlan_param' => 'X_ZTE-COM_VLANID',
                    'vlan_enable_param' => 'X_ZTE-COM_VLANEnable',
                    'vlan_id_path' => 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.X_ZTE-COM_VLANID',
                    'service_list_param' => 'X_ZTE-COM_ServiceList',
                    'port_bind_param' => 'X_ZTE-COM_PortBind',
                    'port_bind_alias_param' => 'X_ZTE-COM_LanInterface',
                ],
                'wifi' => [
                    'base_path_24' => 'InternetGatewayDevice.LANDevice.1.WLANConfiguration',
                    'instances_24' => [1, 2, 3, 4],
                    'base_path_5' => null,
                    'instances_5' => [],
                    'rf_band_param' => 'X_ZTE-COM_RFBand',
                    'channel_param' => 'Channel',
                ],
                'account' => [
                    'superadmin_user_path' => 'InternetGatewayDevice.UserInterface.X_ZTE-COM_WebUserInfo.AdminName',
                    'superadmin_pass_path' => 'InternetGatewayDevice.UserInterface.X_ZTE-COM_WebUserInfo.AdminPassword',
                ],
                'status' => self::STATUS_DISCOVERED,
                'physical_verification' => self::STATUS_NOT_PHYSICALLY_VERIFIED,
            ],
        ],

        'huawei' => [
            'vendor_name' => 'Huawei',
            'oui' => ['00259E', '001E10', '000FB5', 'HWTC', '48575443'],
            'models' => [
                'HG8245H' => [
                    'product_class' => 'HG8245H',
                    'data_model' => 'TR-098',
                    'hardware_versions' => ['V3.0', 'V1.0', 'V5.0'],
                    'software_versions' => ['V3R017C10S115', 'V3R015C10S106'],
                    'bands' => ['2.4GHz'],
                    'max_ssids_24' => 4,
                    'max_ssids_5' => 0,
                    'lan_ports' => 4,
                    'optical' => [
                        'rx_path' => 'InternetGatewayDevice.WANDevice.1.X_GponInterfaceConfig.RXPower',
                        'tx_path' => 'InternetGatewayDevice.WANDevice.1.X_GponInterfaceConfig.TXPower',
                        'rx_candidate_paths' => [
                            'InternetGatewayDevice.WANDevice.1.X_GponInterfaceConfig.RXPower',
                            'InternetGatewayDevice.WANDevice.1.X_GponInterafceConfig.RXPower',
                            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.RxPower',
                            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_HW_RxPower',
                            'InternetGatewayDevice.WANDevice.1.X_HW_PONInterfaceConfig.RXPower',
                            'InternetGatewayDevice.WANDevice.1.X_HW_DEBUG.AMP.OpticalInfo.RxPower',
                        ],
                        'tx_candidate_paths' => [
                            'InternetGatewayDevice.WANDevice.1.X_GponInterfaceConfig.TXPower',
                            'InternetGatewayDevice.WANDevice.1.X_GponInterafceConfig.TXPower',
                            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.TxPower',
                            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_HW_TxPower',
                            'InternetGatewayDevice.WANDevice.1.X_HW_PONInterfaceConfig.TXPower',
                            'InternetGatewayDevice.WANDevice.1.X_HW_DEBUG.AMP.OpticalInfo.TxPower',
                        ],
                        'temp_path' => 'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_HW_TransceiverTemperature',
                        'voltage_path' => 'InternetGatewayDevice.WANDevice.1.X_HW_PONInterfaceConfig.Voltage',
                        'bias_path' => 'InternetGatewayDevice.WANDevice.1.X_HW_PONInterfaceConfig.BiasCurrent',
                        'swap_rx_tx' => false,
                        'rx_unit' => '0.01 dBm / dBm',
                        'formula' => 'val >= 60 ? val / 100 : val',
                    ],
                    'wifi' => [
                        'base_path_24' => 'InternetGatewayDevice.LANDevice.1.WLANConfiguration',
                        'instances_24' => [1, 2, 3, 4],
                        'base_path_5' => null,
                        'instances_5' => [],
                        'rf_band_param' => 'X_HW_RFBand',
                        'channel_param' => 'Channel',
                    ],
                    'wan' => [
                        'vlan_param' => 'X_HW_VLAN',
                        'vlan_enable_param' => null,
                        'service_list_param' => 'X_HW_ServiceList',
                        'port_bind_param' => 'X_HW_LANBinding',
                    ],
                    'status' => self::STATUS_VERIFIED_WRITE,
                    'physical_verification' => self::STATUS_PHYSICALLY_VERIFIED,
                ],
                'HG8245H5' => [
                    'product_class' => 'HG8245H5',
                    'data_model' => 'TR-098',
                    'hardware_versions' => ['V1.0', 'V2.0'],
                    'software_versions' => ['V5R019C00S105', 'V5R020C00S125'],
                    'bands' => ['2.4GHz'],
                    'max_ssids_24' => 4,
                    'max_ssids_5' => 0,
                    'lan_ports' => 4,
                    'optical' => [
                        'rx_path' => 'InternetGatewayDevice.WANDevice.1.X_GponInterfaceConfig.RXPower',
                        'tx_path' => 'InternetGatewayDevice.WANDevice.1.X_GponInterfaceConfig.TXPower',
                        'rx_candidate_paths' => [
                            'InternetGatewayDevice.WANDevice.1.X_GponInterfaceConfig.RXPower',
                            'InternetGatewayDevice.WANDevice.1.X_GponInterafceConfig.RXPower',
                            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.RxPower',
                            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_HW_RxPower',
                            'InternetGatewayDevice.WANDevice.1.X_HW_PONInterfaceConfig.RXPower',
                            'InternetGatewayDevice.WANDevice.1.X_HW_DEBUG.AMP.OpticalInfo.RxPower',
                        ],
                        'tx_candidate_paths' => [
                            'InternetGatewayDevice.WANDevice.1.X_GponInterfaceConfig.TXPower',
                            'InternetGatewayDevice.WANDevice.1.X_GponInterafceConfig.TXPower',
                            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.TxPower',
                            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_HW_TxPower',
                            'InternetGatewayDevice.WANDevice.1.X_HW_PONInterfaceConfig.TXPower',
                            'InternetGatewayDevice.WANDevice.1.X_HW_DEBUG.AMP.OpticalInfo.TxPower',
                        ],
                        'temp_path' => 'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_HW_TransceiverTemperature',
                        'voltage_path' => 'InternetGatewayDevice.WANDevice.1.X_HW_PONInterfaceConfig.Voltage',
                        'bias_path' => 'InternetGatewayDevice.WANDevice.1.X_HW_PONInterfaceConfig.BiasCurrent',
                        'swap_rx_tx' => false,
                        'rx_unit' => '0.01 dBm / dBm',
                        'formula' => 'val >= 60 ? val / 100 : val',
                    ],
                    'wifi' => [
                        'base_path_24' => 'InternetGatewayDevice.LANDevice.1.WLANConfiguration',
                        'instances_24' => [1, 2, 3, 4],
                        'base_path_5' => null,
                        'instances_5' => [],
                        'rf_band_param' => 'X_HW_RFBand',
                        'channel_param' => 'Channel',
                    ],
                    'wan' => [
                        'vlan_param' => 'X_HW_VLAN',
                        'vlan_enable_param' => null,
                        'service_list_param' => 'X_HW_ServiceList',
                        'port_bind_param' => 'X_HW_LANBinding',
                    ],
                    'status' => self::STATUS_VERIFIED_WRITE,
                    'physical_verification' => self::STATUS_PHYSICALLY_VERIFIED,
                ],
                'EG8141H5' => [
                    'product_class' => 'EG8141H5',
                    'data_model' => 'TR-098',
                    'hardware_versions' => ['V1.0', 'V2.0'],
                    'software_versions' => ['V5R019C00S105', 'V5R020C00S125'],
                    'bands' => ['2.4GHz'],
                    'max_ssids_24' => 4,
                    'max_ssids_5' => 0,
                    'lan_ports' => 4,
                    'optical' => [
                        'rx_path' => 'InternetGatewayDevice.WANDevice.1.X_GponInterfaceConfig.RXPower',
                        'tx_path' => 'InternetGatewayDevice.WANDevice.1.X_GponInterfaceConfig.TXPower',
                        'rx_candidate_paths' => [
                            'InternetGatewayDevice.WANDevice.1.X_GponInterfaceConfig.RXPower',
                            'InternetGatewayDevice.WANDevice.1.X_GponInterafceConfig.RXPower',
                            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.RxPower',
                            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_HW_RxPower',
                            'InternetGatewayDevice.WANDevice.1.X_HW_PONInterfaceConfig.RXPower',
                            'InternetGatewayDevice.WANDevice.1.X_HW_DEBUG.AMP.OpticalInfo.RxPower',
                        ],
                        'tx_candidate_paths' => [
                            'InternetGatewayDevice.WANDevice.1.X_GponInterfaceConfig.TXPower',
                            'InternetGatewayDevice.WANDevice.1.X_GponInterafceConfig.TXPower',
                            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.TxPower',
                            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_HW_TxPower',
                            'InternetGatewayDevice.WANDevice.1.X_HW_PONInterfaceConfig.TXPower',
                            'InternetGatewayDevice.WANDevice.1.X_HW_DEBUG.AMP.OpticalInfo.TxPower',
                        ],
                        'temp_path' => 'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_HW_TransceiverTemperature',
                        'voltage_path' => 'InternetGatewayDevice.WANDevice.1.X_HW_PONInterfaceConfig.Voltage',
                        'bias_path' => 'InternetGatewayDevice.WANDevice.1.X_HW_PONInterfaceConfig.BiasCurrent',
                        'swap_rx_tx' => false,
                        'rx_unit' => '0.01 dBm / dBm',
                        'formula' => 'val >= 60 ? val / 100 : val',
                    ],
                    'wifi' => [
                        'base_path_24' => 'InternetGatewayDevice.LANDevice.1.WLANConfiguration',
                        'instances_24' => [1, 2, 3, 4],
                        'base_path_5' => null,
                        'instances_5' => [],
                        'rf_band_param' => 'X_HW_RFBand',
                        'channel_param' => 'Channel',
                    ],
                    'wan' => [
                        'vlan_param' => 'X_HW_VLAN',
                        'vlan_enable_param' => null,
                        'service_list_param' => 'X_HW_ServiceList',
                        'port_bind_param' => 'X_HW_LANBinding',
                    ],
                    'status' => self::STATUS_VERIFIED_WRITE,
                    'physical_verification' => self::STATUS_PHYSICALLY_VERIFIED,
                ],
                'HG8546M' => [
                    'product_class' => 'HG8546M',
                    'data_model' => 'TR-098',
                    'hardware_versions' => ['V1.0', 'V2.0', 'V3.0'],
                    'software_versions' => ['V3R017C10S115', 'V3R015C10S106'],
                    'bands' => ['2.4GHz'],
                    'max_ssids_24' => 4,
                    'max_ssids_5' => 0,
                    'lan_ports' => 4,
                    'optical' => [
                        'rx_path' => 'InternetGatewayDevice.WANDevice.1.X_GponInterfaceConfig.RXPower',
                        'tx_path' => 'InternetGatewayDevice.WANDevice.1.X_GponInterfaceConfig.TXPower',
                        'rx_candidate_paths' => [
                            'InternetGatewayDevice.WANDevice.1.X_GponInterfaceConfig.RXPower',
                            'InternetGatewayDevice.WANDevice.1.X_GponInterafceConfig.RXPower',
                            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.RxPower',
                            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_HW_RxPower',
                            'InternetGatewayDevice.WANDevice.1.X_HW_PONInterfaceConfig.RXPower',
                            'InternetGatewayDevice.WANDevice.1.X_HW_DEBUG.AMP.OpticalInfo.RxPower',
                        ],
                        'tx_candidate_paths' => [
                            'InternetGatewayDevice.WANDevice.1.X_GponInterfaceConfig.TXPower',
                            'InternetGatewayDevice.WANDevice.1.X_GponInterafceConfig.TXPower',
                            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.TxPower',
                            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_HW_TxPower',
                            'InternetGatewayDevice.WANDevice.1.X_HW_PONInterfaceConfig.TXPower',
                            'InternetGatewayDevice.WANDevice.1.X_HW_DEBUG.AMP.OpticalInfo.TxPower',
                        ],
                        'temp_path' => 'InternetGatewayDevice.DeviceInfo.X_HW_Temperature',
                        'voltage_path' => 'InternetGatewayDevice.WANDevice.1.X_HW_PONInterfaceConfig.Voltage',
                        'bias_path' => 'InternetGatewayDevice.WANDevice.1.X_HW_PONInterfaceConfig.BiasCurrent',
                        'swap_rx_tx' => false,
                        'rx_unit' => '0.01 dBm / dBm',
                        'formula' => 'val >= 60 ? val / 100 : val',
                    ],
                    'wifi' => [
                        'base_path_24' => 'InternetGatewayDevice.LANDevice.1.WLANConfiguration',
                        'instances_24' => [1, 2, 3, 4],
                        'base_path_5' => null,
                        'instances_5' => [],
                        'rf_band_param' => 'X_HW_RFBand',
                        'channel_param' => 'Channel',
                    ],
                    'wan' => [
                        'vlan_param' => 'X_HW_VLAN',
                        'vlan_enable_param' => null,
                        'service_list_param' => 'X_HW_ServiceList',
                        'port_bind_param' => 'X_HW_LANBinding',
                    ],
                    'status' => self::STATUS_VERIFIED_WRITE,
                    'physical_verification' => self::STATUS_PHYSICALLY_VERIFIED,
                ],
                'HS8545M' => [
                    'product_class' => 'HS8545M',
                    'data_model' => 'TR-098',
                    'hardware_versions' => ['V1.0', 'V2.0'],
                    'software_versions' => ['V3R017C10S115'],
                    'bands' => ['2.4GHz'],
                    'max_ssids_24' => 4,
                    'max_ssids_5' => 0,
                    'lan_ports' => 4,
                    'optical' => [
                        'rx_path' => 'InternetGatewayDevice.WANDevice.1.X_GponInterfaceConfig.RXPower',
                        'tx_path' => 'InternetGatewayDevice.WANDevice.1.X_GponInterfaceConfig.TXPower',
                        'rx_candidate_paths' => [
                            'InternetGatewayDevice.WANDevice.1.X_GponInterfaceConfig.RXPower',
                            'InternetGatewayDevice.WANDevice.1.X_GponInterafceConfig.RXPower',
                            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.RxPower',
                            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_HW_RxPower',
                            'InternetGatewayDevice.WANDevice.1.X_HW_PONInterfaceConfig.RXPower',
                            'InternetGatewayDevice.WANDevice.1.X_HW_DEBUG.AMP.OpticalInfo.RxPower',
                        ],
                        'tx_candidate_paths' => [
                            'InternetGatewayDevice.WANDevice.1.X_GponInterfaceConfig.TXPower',
                            'InternetGatewayDevice.WANDevice.1.X_GponInterafceConfig.TXPower',
                            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.TxPower',
                            'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_HW_TxPower',
                            'InternetGatewayDevice.WANDevice.1.X_HW_PONInterfaceConfig.TXPower',
                            'InternetGatewayDevice.WANDevice.1.X_HW_DEBUG.AMP.OpticalInfo.TxPower',
                        ],
                        'temp_path' => 'InternetGatewayDevice.DeviceInfo.X_HW_Temperature',
                        'voltage_path' => 'InternetGatewayDevice.WANDevice.1.X_HW_PONInterfaceConfig.Voltage',
                        'bias_path' => 'InternetGatewayDevice.WANDevice.1.X_HW_PONInterfaceConfig.BiasCurrent',
                        'swap_rx_tx' => false,
                        'rx_unit' => '0.01 dBm / dBm',
                        'formula' => 'val >= 60 ? val / 100 : val',
                    ],
                    'wifi' => [
                        'base_path_24' => 'InternetGatewayDevice.LANDevice.1.WLANConfiguration',
                        'instances_24' => [1, 2, 3, 4],
                        'base_path_5' => null,
                        'instances_5' => [],
                        'rf_band_param' => 'X_HW_RFBand',
                        'channel_param' => 'Channel',
                    ],
                    'wan' => [
                        'vlan_param' => 'X_HW_VLAN',
                        'vlan_enable_param' => null,
                        'service_list_param' => 'X_HW_ServiceList',
                        'port_bind_param' => 'X_HW_LANBinding',
                    ],
                    'status' => self::STATUS_VERIFIED_WRITE,
                    'physical_verification' => self::STATUS_PHYSICALLY_VERIFIED,
                ],
                'EG8145V5' => [
                    'product_class' => 'EG8145V5',
                    'data_model' => 'TR-098',
                    'bands' => ['2.4GHz', '5GHz'],
                    'max_ssids_24' => 4,
                    'max_ssids_5' => 4,
                    'lan_ports' => 4,
                    'optical' => [
                        'rx_path' => 'InternetGatewayDevice.WANDevice.1.X_GponInterfaceConfig.RXPower',
                        'tx_path' => 'InternetGatewayDevice.WANDevice.1.X_GponInterfaceConfig.TXPower',
                        'swap_rx_tx' => false,
                        'rx_unit' => '0.01 dBm / dBm',
                        'formula' => 'val >= 60 ? val / 100 : val',
                    ],
                    'wifi' => [
                        'base_path_24' => 'InternetGatewayDevice.LANDevice.1.WLANConfiguration',
                        'instances_24' => [1, 2, 3, 4],
                        'base_path_5' => 'InternetGatewayDevice.LANDevice.1.WLANConfiguration',
                        'instances_5' => [5, 6, 7, 8],
                        'rf_band_param' => 'X_HW_RFBand',
                        'channel_param' => 'Channel',
                    ],
                    'wan' => [
                        'vlan_param' => 'X_HW_VLAN',
                        'vlan_enable_param' => null,
                        'service_list_param' => 'X_HW_ServiceList',
                        'port_bind_param' => 'X_HW_LANBinding',
                    ],
                    'status' => self::STATUS_DISCOVERED,
                    'physical_verification' => self::STATUS_NOT_PHYSICALLY_VERIFIED,
                ],
                'HG8145V5' => [
                    'product_class' => 'HG8145V5',
                    'data_model' => 'TR-098',
                    'bands' => ['2.4GHz', '5GHz'],
                    'max_ssids_24' => 4,
                    'max_ssids_5' => 4,
                    'lan_ports' => 4,
                    'optical' => [
                        'rx_path' => 'InternetGatewayDevice.WANDevice.1.X_GponInterfaceConfig.RXPower',
                        'tx_path' => 'InternetGatewayDevice.WANDevice.1.X_GponInterfaceConfig.TXPower',
                        'swap_rx_tx' => false,
                        'rx_unit' => '0.01 dBm / dBm',
                        'formula' => 'val >= 60 ? val / 100 : val',
                    ],
                    'wifi' => [
                        'base_path_24' => 'InternetGatewayDevice.LANDevice.1.WLANConfiguration',
                        'instances_24' => [1, 2, 3, 4],
                        'base_path_5' => 'InternetGatewayDevice.LANDevice.1.WLANConfiguration',
                        'instances_5' => [5, 6, 7, 8],
                        'rf_band_param' => 'X_HW_RFBand',
                        'channel_param' => 'Channel',
                    ],
                    'wan' => [
                        'vlan_param' => 'X_HW_VLAN',
                        'vlan_enable_param' => null,
                        'service_list_param' => 'X_HW_ServiceList',
                        'port_bind_param' => 'X_HW_LANBinding',
                    ],
                    'status' => self::STATUS_DISCOVERED,
                    'physical_verification' => self::STATUS_NOT_PHYSICALLY_VERIFIED,
                ],
                'EG8141A5' => [
                    'product_class' => 'EG8141A5',
                    'data_model' => 'TR-098',
                    'bands' => ['2.4GHz'],
                    'max_ssids_24' => 4,
                    'max_ssids_5' => 0,
                    'lan_ports' => 4,
                    'optical' => [
                        'rx_path' => 'InternetGatewayDevice.WANDevice.1.X_GponInterfaceConfig.RXPower',
                        'tx_path' => 'InternetGatewayDevice.WANDevice.1.X_GponInterfaceConfig.TXPower',
                        'swap_rx_tx' => false,
                        'rx_unit' => '0.01 dBm / dBm',
                        'formula' => 'val >= 60 ? val / 100 : val',
                    ],
                    'wifi' => [
                        'base_path_24' => 'InternetGatewayDevice.LANDevice.1.WLANConfiguration',
                        'instances_24' => [1, 2, 3, 4],
                        'base_path_5' => null,
                        'instances_5' => [],
                        'rf_band_param' => 'X_HW_RFBand',
                        'channel_param' => 'Channel',
                    ],
                    'wan' => [
                        'vlan_param' => 'X_HW_VLAN',
                        'vlan_enable_param' => null,
                        'service_list_param' => 'X_HW_ServiceList',
                        'port_bind_param' => 'X_HW_LANBinding',
                    ],
                    'status' => self::STATUS_DISCOVERED,
                    'physical_verification' => self::STATUS_NOT_PHYSICALLY_VERIFIED,
                ],
                'HS8546' => [
                    'product_class' => 'HS8546',
                    'data_model' => 'TR-098',
                    'bands' => ['2.4GHz'],
                    'max_ssids_24' => 4,
                    'max_ssids_5' => 0,
                    'lan_ports' => 4,
                    'optical' => [
                        'rx_path' => 'InternetGatewayDevice.WANDevice.1.X_GponInterfaceConfig.RXPower',
                        'tx_path' => 'InternetGatewayDevice.WANDevice.1.X_GponInterfaceConfig.TXPower',
                        'swap_rx_tx' => false,
                        'rx_unit' => '0.01 dBm / dBm',
                        'formula' => 'val >= 60 ? val / 100 : val',
                    ],
                    'wifi' => [
                        'base_path_24' => 'InternetGatewayDevice.LANDevice.1.WLANConfiguration',
                        'instances_24' => [1, 2, 3, 4],
                        'base_path_5' => null,
                        'instances_5' => [],
                        'rf_band_param' => 'X_HW_RFBand',
                        'channel_param' => 'Channel',
                    ],
                    'wan' => [
                        'vlan_param' => 'X_HW_VLAN',
                        'vlan_enable_param' => null,
                        'service_list_param' => 'X_HW_ServiceList',
                        'port_bind_param' => 'X_HW_LANBinding',
                    ],
                    'status' => self::STATUS_DISCOVERED,
                    'physical_verification' => self::STATUS_NOT_PHYSICALLY_VERIFIED,
                ],
            ],
            'vendor_default' => [
                'product_class' => 'Huawei Generic ONT',
                'data_model' => 'TR-098',
                'bands' => ['2.4GHz'],
                'max_ssids_24' => 4,
                'max_ssids_5' => 0,
                'lan_ports' => 4,
                'optical' => [
                    'rx_path' => 'InternetGatewayDevice.WANDevice.1.X_GponInterfaceConfig.RXPower',
                    'tx_path' => 'InternetGatewayDevice.WANDevice.1.X_GponInterfaceConfig.TXPower',
                    'swap_rx_tx' => false,
                    'rx_unit' => '0.01 dBm / dBm',
                    'formula' => 'val >= 60 ? val / 100 : val',
                ],
                'wan' => [
                    'vlan_param' => 'X_HW_VLAN',
                    'vlan_enable_param' => null,
                    'vlan_id_path' => 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANEthernetLinkConfig.X_HW_VLAN',
                    'service_list_param' => 'X_HW_ServiceList',
                    'service_list_alias_param' => 'X_HW_SERVICELIST',
                    'port_bind_param' => 'X_HW_LANBinding',
                    'port_bind_alias_param' => 'X_HW_LANBIND',
                ],
                'wifi' => [
                    'base_path_24' => 'InternetGatewayDevice.LANDevice.1.WLANConfiguration',
                    'instances_24' => [1, 2, 3, 4],
                    'base_path_5' => null,
                    'instances_5' => [],
                    'rf_band_param' => 'X_HW_RFBand',
                    'channel_param' => 'Channel',
                ],
                'account' => [
                    'superadmin_user_path' => 'InternetGatewayDevice.UserInterface.X_HW_WebUserInfo.2.UserName',
                    'superadmin_pass_path' => 'InternetGatewayDevice.UserInterface.X_HW_WebUserInfo.2.Password',
                ],
                'status' => self::STATUS_DISCOVERED,
                'physical_verification' => self::STATUS_NOT_PHYSICALLY_VERIFIED,
            ],
        ],

        'fiberhome' => [
            'vendor_name' => 'FiberHome',
            'oui' => ['46485454', 'FHTT', '000A17'],
            'models' => [
                'HG6145F' => [
                    'product_class' => 'HG6145F',
                    'data_model' => 'TR-098',
                    'hardware_versions' => ['W201', 'W200'],
                    'software_versions' => ['RP0105', 'RP0102'],
                    'bands' => ['2.4GHz', '5GHz'],
                    'max_ssids_24' => 4,
                    'max_ssids_5' => 4,
                    'lan_ports' => 4,
                    'optical' => [
                        'rx_path' => 'InternetGatewayDevice.WANDevice.1.X_FH_GponInterfaceConfig.RXPower',
                        'tx_path' => 'InternetGatewayDevice.WANDevice.1.X_FH_GponInterfaceConfig.TXPower',
                        'temp_path' => 'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_FH_TransceiverTemperature',
                        'voltage_path' => 'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_FH_TransceiverVoltage',
                        'bias_path' => 'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_FH_TransceiverBiasCurrent',
                        'swap_rx_tx' => false,
                        'rx_unit' => '0.01 dBm / dBm',
                        'formula' => 'val >= 60 ? val / 100 : val',
                    ],
                    'wifi' => [
                        'base_path_24' => 'InternetGatewayDevice.LANDevice.1.WLANConfiguration',
                        'instances_24' => [1, 2, 3, 4],
                        'base_path_5' => 'InternetGatewayDevice.LANDevice.1.WLANConfiguration',
                        'instances_5' => [5, 6, 7, 8],
                        'rf_band_param' => 'X_FH_Band',
                        'channel_param' => 'Channel',
                    ],
                    'wan' => [
                        'vlan_param' => 'VLANIDMark',
                        'vlan_enable_param' => null,
                        'service_list_param' => 'X_FH_ServiceList',
                        'port_bind_param' => 'X_FH_LanInterface',
                    ],
                    'status' => self::STATUS_VERIFIED_WRITE,
                    'physical_verification' => self::STATUS_PHYSICALLY_VERIFIED,
                ],
                'HG6045F3' => [
                    'product_class' => 'HG6045F3',
                    'data_model' => 'TR-098',
                    'hardware_versions' => ['V1.0', 'W101'],
                    'software_versions' => ['RP0102', 'RP0101'],
                    'bands' => ['2.4GHz'],
                    'max_ssids_24' => 4,
                    'max_ssids_5' => 0,
                    'lan_ports' => 1,
                    'optical' => [
                        'rx_path' => 'InternetGatewayDevice.WANDevice.1.X_FH_GponInterfaceConfig.RXPower',
                        'tx_path' => 'InternetGatewayDevice.WANDevice.1.X_FH_GponInterfaceConfig.TXPower',
                        'temp_path' => 'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_FH_TransceiverTemperature',
                        'voltage_path' => 'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_FH_TransceiverVoltage',
                        'bias_path' => 'InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_FH_TransceiverBiasCurrent',
                        'swap_rx_tx' => false,
                        'rx_unit' => '0.01 dBm / dBm',
                        'formula' => 'val >= 60 ? val / 100 : val',
                    ],
                    'wifi' => [
                        'base_path_24' => 'InternetGatewayDevice.LANDevice.1.WLANConfiguration',
                        'instances_24' => [1, 2, 3, 4],
                        'base_path_5' => null,
                        'instances_5' => [],
                        'rf_band_param' => 'X_FH_Band',
                        'channel_param' => 'Channel',
                    ],
                    'wan' => [
                        'vlan_param' => 'VLANIDMark',
                        'vlan_enable_param' => null,
                        'service_list_param' => 'X_FH_ServiceList',
                        'port_bind_param' => 'X_FH_LanInterface',
                    ],
                    'status' => self::STATUS_VERIFIED_WRITE,
                    'physical_verification' => self::STATUS_PHYSICALLY_VERIFIED,
                ],
                'HG6145D2' => [
                    'product_class' => 'HG6145D2',
                    'data_model' => 'TR-098',
                    'bands' => ['2.4GHz', '5GHz'],
                    'max_ssids_24' => 4,
                    'max_ssids_5' => 4,
                    'lan_ports' => 4,
                    'optical' => [
                        'rx_path' => 'InternetGatewayDevice.WANDevice.1.X_FH_GponInterfaceConfig.RXPower',
                        'tx_path' => 'InternetGatewayDevice.WANDevice.1.X_FH_GponInterfaceConfig.TXPower',
                        'swap_rx_tx' => false,
                        'rx_unit' => '0.01 dBm / dBm',
                        'formula' => 'val >= 60 ? val / 100 : val',
                    ],
                    'wifi' => [
                        'base_path_24' => 'InternetGatewayDevice.LANDevice.1.WLANConfiguration',
                        'instances_24' => [1, 2, 3, 4],
                        'base_path_5' => 'InternetGatewayDevice.LANDevice.1.WLANConfiguration',
                        'instances_5' => [5, 6, 7, 8],
                        'rf_band_param' => 'X_FH_Band',
                        'channel_param' => 'Channel',
                    ],
                    'wan' => [
                        'vlan_param' => 'VLANIDMark',
                        'vlan_enable_param' => null,
                        'service_list_param' => 'X_FH_ServiceList',
                        'port_bind_param' => 'X_FH_LanInterface',
                    ],
                    'status' => self::STATUS_DISCOVERED,
                    'physical_verification' => self::STATUS_NOT_PHYSICALLY_VERIFIED,
                ],
                'HG6821M' => [
                    'product_class' => 'HG6821M',
                    'data_model' => 'TR-098',
                    'bands' => ['2.4GHz'],
                    'max_ssids_24' => 4,
                    'max_ssids_5' => 0,
                    'lan_ports' => 4,
                    'optical' => [
                        'rx_path' => 'InternetGatewayDevice.WANDevice.1.X_FH_GponInterfaceConfig.RXPower',
                        'tx_path' => 'InternetGatewayDevice.WANDevice.1.X_FH_GponInterfaceConfig.TXPower',
                        'swap_rx_tx' => false,
                        'rx_unit' => '0.01 dBm / dBm',
                        'formula' => 'val >= 60 ? val / 100 : val',
                    ],
                    'wifi' => [
                        'base_path_24' => 'InternetGatewayDevice.LANDevice.1.WLANConfiguration',
                        'instances_24' => [1, 2, 3, 4],
                        'base_path_5' => null,
                        'instances_5' => [],
                        'rf_band_param' => 'X_FH_Band',
                        'channel_param' => 'Channel',
                    ],
                    'wan' => [
                        'vlan_param' => 'VLANIDMark',
                        'vlan_enable_param' => null,
                        'service_list_param' => 'X_FH_ServiceList',
                        'port_bind_param' => 'X_FH_LanInterface',
                    ],
                    'status' => self::STATUS_DISCOVERED,
                    'physical_verification' => self::STATUS_NOT_PHYSICALLY_VERIFIED,
                ],
                'AN5506-04-F' => [
                    'product_class' => 'AN5506-04-F',
                    'data_model' => 'TR-098',
                    'bands' => ['2.4GHz'],
                    'max_ssids_24' => 4,
                    'max_ssids_5' => 0,
                    'lan_ports' => 4,
                    'optical' => [
                        'rx_path' => 'InternetGatewayDevice.WANDevice.1.X_FH_GponInterfaceConfig.RXPower',
                        'tx_path' => 'InternetGatewayDevice.WANDevice.1.X_FH_GponInterfaceConfig.TXPower',
                        'swap_rx_tx' => false,
                        'rx_unit' => '0.01 dBm / dBm',
                        'formula' => 'val >= 60 ? val / 100 : val',
                    ],
                    'wifi' => [
                        'base_path_24' => 'InternetGatewayDevice.LANDevice.1.WLANConfiguration',
                        'instances_24' => [1, 2, 3, 4],
                        'base_path_5' => null,
                        'instances_5' => [],
                        'rf_band_param' => 'X_FH_Band',
                        'channel_param' => 'Channel',
                    ],
                    'wan' => [
                        'vlan_param' => 'VLANIDMark',
                        'vlan_enable_param' => null,
                        'service_list_param' => 'X_FH_ServiceList',
                        'port_bind_param' => 'X_FH_LanInterface',
                    ],
                    'status' => self::STATUS_DISCOVERED,
                    'physical_verification' => self::STATUS_NOT_PHYSICALLY_VERIFIED,
                ],
            ],
            'vendor_default' => [
                'product_class' => 'FiberHome Generic ONT',
                'data_model' => 'TR-098',
                'bands' => ['2.4GHz'],
                'max_ssids_24' => 4,
                'max_ssids_5' => 0,
                'lan_ports' => 4,
                'optical' => [
                    'rx_path' => 'InternetGatewayDevice.WANDevice.1.X_FH_GponInterfaceConfig.RXPower',
                    'tx_path' => 'InternetGatewayDevice.WANDevice.1.X_FH_GponInterfaceConfig.TXPower',
                    'swap_rx_tx' => false,
                    'rx_unit' => '0.01 dBm / dBm',
                    'formula' => 'val >= 60 ? val / 100 : val',
                ],
                'wan' => [
                    'vlan_param' => 'VLANIDMark',
                    'vlan_enable_param' => null,
                    'vlan_id_path' => 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.X_FH_WANGponLinkConfig.VLANIDMark',
                    'service_list_param' => 'X_FH_ServiceList',
                    'port_bind_param' => 'X_FH_LanInterface',
                    'vlan_write_param' => 'VLANID',
                    'vlan_enable_write_param' => 'VLANEnable',
                ],
                'wifi' => [
                    'base_path_24' => 'InternetGatewayDevice.LANDevice.1.WLANConfiguration',
                    'instances_24' => [1, 2, 3, 4],
                    'base_path_5' => null,
                    'instances_5' => [],
                    'rf_band_param' => 'X_FH_Band',
                    'channel_param' => 'Channel',
                ],
                'account' => [
                    'superadmin_user_path' => 'InternetGatewayDevice.DeviceInfo.X_FH_Account.X_FH_WebUserInfo.WebSuperUsername',
                    'superadmin_pass_path' => 'InternetGatewayDevice.DeviceInfo.X_FH_Account.X_FH_WebUserInfo.WebSuperPassword',
                ],
                'status' => self::STATUS_DISCOVERED,
                'physical_verification' => self::STATUS_NOT_PHYSICALLY_VERIFIED,
            ],
        ],

        'vsol' => [
            'vendor_name' => 'VSOL',
            'oui' => ['VSOL'],
            'models' => [],
            // Belum ada model terverifikasi; baseline konservatif berbasis TR-098 IGD.
            // Leaf WAN/optik vendor-spesifik sengaja tidak didefinisikan agar tidak
            // mewarisi leaf ZTE (lihat AcsParameterMapResolver::defaultPresets).
            'vendor_default' => [
                'product_class' => 'VSOL Generic ONT',
                'data_model' => 'TR-098',
                'bands' => ['2.4GHz'],
                'max_ssids_24' => 4,
                'max_ssids_5' => 0,
                'lan_ports' => 4,
                'wifi' => [
                    'base_path_24' => 'InternetGatewayDevice.LANDevice.1.WLANConfiguration',
                    'instances_24' => [1, 2, 3, 4],
                    'base_path_5' => null,
                    'instances_5' => [],
                ],
                'status' => self::STATUS_DISCOVERED,
                'physical_verification' => self::STATUS_NOT_PHYSICALLY_VERIFIED,
            ],
        ],

        'nokia' => [
            'vendor_name' => 'Nokia',
            'oui' => ['ALCL'],
            'models' => [],
            'vendor_default' => [
                'product_class' => 'Nokia Generic ONT',
                'data_model' => 'TR-098',
                'bands' => ['2.4GHz'],
                'max_ssids_24' => 4,
                'max_ssids_5' => 0,
                'lan_ports' => 4,
                'wifi' => [
                    'base_path_24' => 'InternetGatewayDevice.LANDevice.1.WLANConfiguration',
                    'instances_24' => [1, 2, 3, 4],
                    'base_path_5' => null,
                    'instances_5' => [],
                ],
                'status' => self::STATUS_DISCOVERED,
                'physical_verification' => self::STATUS_NOT_PHYSICALLY_VERIFIED,
            ],
        ],

        'generic_tr181' => [
            'vendor_name' => 'Generic TR-181',
            'oui' => [],
            'models' => [
                'TR181_DEFAULT' => [
                    'product_class' => 'Generic TR-181 Device',
                    'data_model' => 'TR-181',
                    'bands' => ['2.4GHz', '5GHz'],
                    'lan_ports' => 4,
                    'optical' => [
                        'rx_path' => 'Device.Optical.Interface.1.RxPower',
                        'tx_path' => 'Device.Optical.Interface.1.TxPower',
                        'temp_path' => 'Device.Optical.1.Transceiver.Temperature',
                        'voltage_path' => 'Device.Optical.1.Transceiver.Voltage',
                        'bias_path' => 'Device.Optical.1.Transceiver.BiasCurrent',
                        'swap_rx_tx' => false,
                        'rx_unit' => 'dBm',
                        'formula' => 'val',
                    ],
                    'wifi' => [
                        // TR-181: SSID berada pada Device.WiFi.SSID.{i}.SSID.
                        // base_path_* dipakai AcsParameterMapResolver::defaultPresets
                        // agar preset WiFi tidak memakai path IGD TR-098 yang salah.
                        'base_path_24' => 'Device.WiFi.SSID',
                        'base_path_5' => 'Device.WiFi.SSID',
                        'radio_path' => 'Device.WiFi.Radio',
                        'ssid_path' => 'Device.WiFi.SSID',
                        'ap_path' => 'Device.WiFi.AccessPoint',
                    ],
                    'wan' => [
                        'ppp_path' => 'Device.PPP.Interface',
                        'ip_path' => 'Device.IP.Interface',
                    ],
                    'status' => self::STATUS_DISCOVERED,
                    'physical_verification' => self::STATUS_NOT_PHYSICALLY_VERIFIED,
                ],
            ],
        ],
    ];

    /**
     * Resolve vendor profile from device identity.
     */
    public static function resolveProfile(?string $manufacturer, ?string $productClass, ?string $serialNumber): ?array
    {
        $pc = strtoupper(trim((string)$productClass));

        // SSOT: identifikasi vendor didelegasikan ke VendorDetector agar seluruh jalur
        // (WAN, WiFi, telemetri) memakai daftar prefix SN/OUI/model yang sama.
        $vendorKey = VendorDetector::vendor([
            'manufacturer' => $manufacturer,
            'product_class' => $productClass,
            'model' => $productClass,
            'serial_number' => $serialNumber,
            // Pada DeviceID TR-069, prefix SN sering identik dengan OUI vendor.
            'oui' => $serialNumber,
        ]);

        // Kunci katalog eksplisit (mis. 'generic_tr181') dihormati bila VendorDetector
        // tidak mengenali sinyal vendor apa pun, agar preset TR-181 tetap resolvable.
        if (!isset(self::$catalog[$vendorKey])) {
            $direct = strtolower(trim((string) $manufacturer));
            if ($direct !== '' && isset(self::$catalog[$direct])) {
                $vendorKey = $direct;
            }
        }

        if ($vendorKey === 'generic' || !isset(self::$catalog[$vendorKey])) {
            return null;
        }

        $models = self::$catalog[$vendorKey]['models'];
        foreach ($models as $modelKey => $profile) {
            if ($pc !== '' && (str_contains($pc, strtoupper($modelKey)) || str_contains(strtoupper($modelKey), $pc))) {
                return array_merge($profile, [
                    'vendor_key' => $vendorKey,
                    'matched_model' => $modelKey,
                    'matched' => true,
                ]);
            }
        }

        // No exact model match: return a conservative vendor baseline.
        // Never assume a specific model's capabilities (which previously leaked a dual-band / 4-port profile).
        $baseline = self::$catalog[$vendorKey]['vendor_default'] ?? null;

        // Vendor dengan satu model kanonik (mis. generic_tr181) memakai model tersebut
        // sebagai baseline ketika tidak ada vendor_default eksplisit.
        if ($baseline === null && count($models) === 1) {
            $baseline = reset($models);
        }

        if ($baseline) {
            return array_merge($baseline, [
                'vendor_key' => $vendorKey,
                'matched_model' => strtoupper($vendorKey) . '_GENERIC',
                'matched' => false,
            ]);
        }

        return null;
    }

    /**
     * Return entire catalog for documentation and auditing.
     */
    public static function getCatalog(): array
    {
        return self::$catalog;
    }

    /**
     * Check whether a device model is physically verified with live hardware lab testing.
     */
    public static function isPhysicallyVerified(?string $manufacturer, ?string $productClass, ?string $serialNumber): bool
    {
        $profile = self::resolveProfile($manufacturer, $productClass, $serialNumber);
        return ($profile['physical_verification'] ?? null) === self::STATUS_PHYSICALLY_VERIFIED;
    }

    /**
     * Get the verified physical LAN port count for a device (e.g. 1 for HG6045F3, 4 for F670L).
     */
    public static function getPhysicalLanPortCount(?string $manufacturer, ?string $productClass, ?string $serialNumber): int
    {
        $profile = self::resolveProfile($manufacturer, $productClass, $serialNumber);
        return (int)($profile['lan_ports'] ?? 4);
    }

    /**
     * Single Source of Truth for vendor WAN parameter leaf names used by provisioning writers.
     * Resolved at vendor level (no model dependency) so both add & update flows read the same names.
     */
    public static function wanParams(?string $vendor, ?string $model = null): array
    {
        $defaults = self::resolveProfile($vendor, null, null)['wan'] ?? [];

        // Per-model override: profil model menang atas vendor_default, key yang tidak
        // didefinisikan di model diisi dari vendor_default (fallback lengkap).
        if ($model !== null && trim($model) !== '') {
            $override = self::resolveProfile($vendor, $model, $model)['wan'] ?? [];
            $override = array_filter($override, static fn ($v) => $v !== null && $v !== '');

            return array_merge($defaults, $override);
        }

        return $defaults;
    }

    /**
     * Single Source of Truth for vendor WiFi structural parameters (WLAN base path,
     * instance indices, RF band / channel leaf names). Resolved at vendor level
     * (no model dependency) so WiFi engines read a consistent structure.
     */
    public static function wifiParams(?string $vendor): array
    {
        $profile = self::resolveProfile($vendor, null, null);
        return $profile['wifi'] ?? [];
    }

    /**
     * Single Source of Truth for vendor optical (PON) parameter paths (RX/TX power)
     * plus measurement metadata. Resolved at vendor level.
     */
    public static function opticalParams(?string $vendor): array
    {
        $profile = self::resolveProfile($vendor, null, null);
        return $profile['optical'] ?? [];
    }

    /**
     * Single Source of Truth for vendor superadmin / web UI account parameter paths.
     * Resolved at vendor level so account writers read a consistent structure.
     */
    public static function accountParams(?string $vendor): array
    {
        $profile = self::resolveProfile($vendor, null, null);
        return $profile['account'] ?? [];
    }
}
