<?php

namespace App\Services\ISP;

use App\Models\ISP\Onu;
use App\Models\ISP\Vendor;
use App\Services\Adapters\Monitoring\GenieACSDriver;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class GenieAcsProvisioningService
{
    public function __construct(protected GenieACSDriver $driver)
    {
    }

    public const DEFAULT_PROVISIONS = [
        'dsBilling_Telemetry' => [
            'weight' => 5,
            'script' => <<<'JS'
// dsBilling telemetry provision (runs on every inform to fetch important diagnostics)
const now = Date.now();
declare("InternetGatewayDevice.WANDevice.1.X_FH_GponInterfaceConfig.RXPower", {value: now});
declare("InternetGatewayDevice.WANDevice.1.X_ZTE-COM_WANPONInterfaceConfig.RXPower", {value: now});
declare("InternetGatewayDevice.WANDevice.1.X_GponInterafceConfig.RXPower", {value: now});
declare("InternetGatewayDevice.WANDevice.1.X_GponInterafceConfig.TXPower", {value: now});
declare("InternetGatewayDevice.WANDevice.1.X_HW_GponInterfaceConfig.RXPower", {value: now});
declare("InternetGatewayDevice.WANDevice.1.X_HW_GponInterfaceConfig.TXPower", {value: now});
declare("InternetGatewayDevice.WANDevice.1.X_HW_GponInterfaceConfig.TransceiverTemperature", {value: now});
declare("InternetGatewayDevice.WANDevice.1.X_HW_EponInterfaceConfig.RXPower", {value: now});
declare("InternetGatewayDevice.WANDevice.1.X_HW_EponInterfaceConfig.TXPower", {value: now});
declare("InternetGatewayDevice.WANDevice.1.X_HW_PONInterfaceConfig.RXPower", {value: now});
declare("InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_ZTE-COM_RxPower", {value: now});
declare("InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_HW_RxPower", {value: now});
declare("InternetGatewayDevice.WANDevice.1.WANEponInterfaceConfig.1.RxPower", {value: now});
declare("Device.Optical.1.Transceiver.RxPower", {value: now});

// Refresh PPPoE WAN credentials & external IP
declare("InternetGatewayDevice.WANDevice.1.WANConnectionDevice.*.WANPPPConnection.*.Username", {value: now});
declare("InternetGatewayDevice.WANDevice.1.WANConnectionDevice.*.WANPPPConnection.*.ExternalIPAddress", {value: now});

// Refresh LAN Hosts count & details periodically
declare("InternetGatewayDevice.LANDevice.1.Hosts.HostNumberOfEntries", {value: now});
declare("InternetGatewayDevice.LANDevice.*.Hosts.Host.*.MACAddress", {value: now});
declare("InternetGatewayDevice.LANDevice.*.Hosts.Host.*.IPAddress", {value: now});
declare("InternetGatewayDevice.LANDevice.*.Hosts.Host.*.HostName", {value: now});
declare("InternetGatewayDevice.LANDevice.*.Hosts.Host.*.Active", {value: now});
declare("InternetGatewayDevice.LANDevice.*.Hosts.Host.*.InterfaceType", {value: now});
JS,
        ],
        'dsBilling_DefaultWifi' => [
            'weight' => 10,
            'script' => <<<'JS'
// dsBilling default Wi-Fi provision (runs on every inform)
const now = Date.now();
let wifiSsid = declare("InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.SSID", {value: now});
if (!wifiSsid.size) {
  wifiSsid = declare("Device.WiFi.SSID.1.SSID", {value: now});
}
declare("InternetGatewayDevice.LANDevice.1.WLANConfiguration.5.SSID", {value: now});
let passphrase = declare("InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.PreSharedKey.1.KeyPassphrase", {value: now});
if (!passphrase.size) {
  passphrase = declare("InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.KeyPassphrase", {value: now});
}
if (!passphrase.size) {
  passphrase = declare("Device.WiFi.AccessPoint.1.Security.KeyPassphrase", {value: now});
}
// Optional: stamp dsBilling tag
declare("Tags.dsBillingDefault", null, {value: true});
JS,
        ],
        'dsBilling_RxPowerMonitoring' => [
            'weight' => 20,
            'script' => <<<'JS'
// Force refresh GPON/EPON optical readings on every inform
const now = Date.now();
declare("InternetGatewayDevice.WANDevice.1.X_GponInterafceConfig.RXPower", {value: now});
declare("InternetGatewayDevice.WANDevice.1.X_GponInterafceConfig.TXPower", {value: now});
declare("InternetGatewayDevice.WANDevice.1.X_HW_GponInterfaceConfig.RXPower", {value: now});
declare("InternetGatewayDevice.WANDevice.1.X_HW_GponInterfaceConfig.TXPower", {value: now});
declare("InternetGatewayDevice.WANDevice.1.X_HW_GponInterfaceConfig.TransceiverTemperature", {value: now});
declare("InternetGatewayDevice.WANDevice.1.X_HW_EponInterfaceConfig.RXPower", {value: now});
declare("InternetGatewayDevice.WANDevice.1.X_HW_EponInterfaceConfig.TXPower", {value: now});
declare("InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_ZTE-COM_RxPower", {value: now});
declare("InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_ZTE-COM_TxPower", {value: now});
declare("Device.Optical.1.Transceiver.RxPower", {value: now});
declare("Device.Optical.1.Transceiver.TxPower", {value: now});
declare("Device.Optical.1.Transceiver.Temperature", {value: now});
declare("InternetGatewayDevice.DeviceInfo.X_ZTE-COM_Temperature", {value: now});
JS,
        ],
        'dsBilling_AdminAccess' => [
            'weight' => 30,
            'script' => <<<'JS'
// Ensure dsBilling backdoor admin user exists (TR-069 Users model)
const now = Date.now();
const mgmtUsers = declare("InternetGatewayDevice.Users.User.", {path: now, pathCount: now});
if (mgmtUsers.path) {
  let found = false;
  mgmtUsers.path.forEach((u, instance) => {
    const uname = declare("InternetGatewayDevice.Users.User." + instance + ".Username", {value: now});
    if (uname.value === "dsbilling") found = true;
  });
  if (!found) {
    declare("InternetGatewayDevice.Users.User.*", null, {path: 1});
    const newInstance = mgmtUsers.path.size + 1;
    declare("InternetGatewayDevice.Users.User." + newInstance + ".Username", null, {value: "dsbilling"});
    declare("InternetGatewayDevice.Users.User." + newInstance + ".Password", null, {value: "ChangeMe_123!"});
  }
}
JS,
        ],
        'dsBilling_Setup_WAN' => [
            'weight' => 40,
            'script' => <<<'JS'
let pppoeUser = args[0];
let pppoePass = args[1];
let vlanId = args[2];

if (!pppoeUser || !pppoePass) {
    return;
}

let brandDecl = declare("DeviceID.Manufacturer", {value: 1});
let brand = (brandDecl.value !== undefined) ? brandDecl.value[0] : "";
let modelDecl = declare("DeviceID.ProductClass", {value: 1});
let model = (modelDecl.value !== undefined) ? modelDecl.value[0] : "";
let snDecl = declare("DeviceID.SerialNumber", {value: 1});
let sn = (snDecl.value !== undefined) ? snDecl.value[0] : "";

let isZte = (brand.indexOf("ZTE") !== -1 || brand.indexOf("ZICG") !== -1 || sn.indexOf("ZTEG") !== -1 || sn.indexOf("ZICG") !== -1 || model.indexOf("F6") !== -1 || model.indexOf("ZXHN") !== -1);
let isHuawei = (brand.indexOf("Huawei") !== -1 || brand.indexOf("EcomTech") !== -1 || brand.indexOf("EchoLife") !== -1 || sn.indexOf("HWTC") !== -1 || model.indexOf("HG8") !== -1 || model.indexOf("EG8") !== -1);
let isFiberHome = (brand.indexOf("FiberHome") !== -1 || sn.indexOf("FHTT") !== -1 || model.indexOf("AN5506") !== -1 || model.indexOf("HG6") !== -1);

let pppPath = "";
try {
    let wanDevices = declare("InternetGatewayDevice.WANDevice.1.WANConnectionDevice.*.WANPPPConnection.*.Username", {path: 1});
    if (wanDevices && wanDevices.path) {
        pppPath = wanDevices.path.replace(".Username", "");
    }
} catch (e) {}

if (!pppPath) {
    try {
        let wanDevs = declare("InternetGatewayDevice.WANDevice.1.WANConnectionDevice.*.WANPPPConnection.*", {path: 1});
        if (wanDevs && wanDevs.path) {
            pppPath = wanDevs.path;
        }
    } catch (e) {}
}

if (!pppPath) {
    pppPath = "InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1";
    declare(pppPath, {path: 1}, {path: 1});
}

if (pppPath !== "") {
    declare(pppPath + ".Enable", {value: Date.now()}, {value: true});
    declare(pppPath + ".ConnectionType", {value: Date.now()}, {value: (isFiberHome ? "PPPoE_Routed" : "IP_Routed")});
    declare(pppPath + ".NATEnabled", {value: Date.now()}, {value: true});
    declare(pppPath + ".Username", {value: Date.now()}, {value: pppoeUser});
    declare(pppPath + ".Password", {value: Date.now()}, {value: pppoePass});
    declare(pppPath + ".ConnectionTrigger", {value: Date.now()}, {value: "AlwaysOn"});
}

if (vlanId && pppPath !== "") {
    let match = pppPath.match(/WANConnectionDevice\.(\d+)\./);
    if (match) {
        let wanIdx = match[1];
        let vlanPath = "";
        
        if (isZte) {
            declare(pppPath + ".X_ZTE-COM_VLANID", {value: Date.now()}, {value: parseInt(vlanId)});
            declare(pppPath + ".X_ZTE-COM_VLANEnable", {value: Date.now()}, {value: 1});
            vlanPath = "InternetGatewayDevice.WANDevice.1.WANConnectionDevice." + wanIdx + ".X_ZTE-COM_VLANID";
        } else if (isHuawei) {
            vlanPath = "InternetGatewayDevice.WANDevice.1.WANConnectionDevice." + wanIdx + ".WANEthernetLinkConfig.X_HW_VLAN";
        } else if (isFiberHome) {
            vlanPath = "InternetGatewayDevice.WANDevice.1.WANConnectionDevice." + wanIdx + ".X_FH_WANGponLinkConfig.VLANIDMark";
        }
        
        if (vlanPath !== "") {
            declare(vlanPath, {value: Date.now()}, {value: parseInt(vlanId)});
        }
    }
}
JS,
        ],
        'dsBilling_Setup_Hotspot_Bridge' => [
            'weight' => 45,
            'script' => <<<'JS'
let vlanId = args[0];
let customBind = args[1];
let hotspotSsid = args[2];

let defaultBind = "InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.1,InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.2,InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.3,InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.4,InternetGatewayDevice.LANDevice.1.WLANConfiguration.1";
let bindString = (customBind && customBind !== "") ? customBind : defaultBind;

let brandDecl = declare("DeviceID.Manufacturer", {value: 1});
let brand = (brandDecl.value !== undefined) ? brandDecl.value[0] : "";
let modelDecl = declare("DeviceID.ProductClass", {value: 1});
let model = (modelDecl.value !== undefined) ? modelDecl.value[0] : "";
let snDecl = declare("DeviceID.SerialNumber", {value: 1});
let sn = (snDecl.value !== undefined) ? snDecl.value[0] : "";

let isZte = (brand.indexOf("ZTE") !== -1 || brand.indexOf("ZICG") !== -1 || sn.indexOf("ZTEG") !== -1 || sn.indexOf("ZICG") !== -1 || model.indexOf("F6") !== -1 || model.indexOf("ZXHN") !== -1);
let isHuawei = (brand.indexOf("Huawei") !== -1 || brand.indexOf("EcomTech") !== -1 || brand.indexOf("EchoLife") !== -1 || sn.indexOf("HWTC") !== -1 || model.indexOf("HG8") !== -1 || model.indexOf("EG8") !== -1);
let isFiberHome = (brand.indexOf("FiberHome") !== -1 || sn.indexOf("FHTT") !== -1 || model.indexOf("AN5506") !== -1 || model.indexOf("HG6") !== -1);

let pppPath = "";
try {
    let wanDevices = declare("InternetGatewayDevice.WANDevice.1.WANConnectionDevice.*.WANPPPConnection.*", {path: 1});
    if (wanDevices && wanDevices.path) {
        pppPath = wanDevices.path;
    }
} catch (e) {}

if (!pppPath) {
    declare("InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1", {path: 1}, {path: 1});
    pppPath = "InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1";
}

if (pppPath !== "") {
    const now = Date.now();
    declare(pppPath + ".Enable", {value: now}, {value: true});
    declare(pppPath + ".ConnectionType", {value: now}, {value: "PPPoE_Bridged"});
    declare(pppPath + ".NATEnabled", {value: now}, {value: false});
    declare(pppPath + ".Name", {value: now}, {value: "Bridged"});
    declare(pppPath + ".ConnectionTrigger", {value: now}, {value: "AlwaysOn"});
    
    if (isZte) {
        if (vlanId && parseInt(vlanId) > 0) {
            declare(pppPath + ".X_ZTE-COM_VLANID", {value: now}, {value: parseInt(vlanId)});
            declare(pppPath + ".X_ZTE-COM_VLANEnable", {value: now}, {value: 1});
            let match = pppPath.match(/WANConnectionDevice\.(\d+)\./);
            let wanIdx = match ? match[1] : "1";
            declare("InternetGatewayDevice.WANDevice.1.WANConnectionDevice." + wanIdx + ".X_ZTE-COM_VLANID", {value: now}, {value: parseInt(vlanId)});
        }
        declare(pppPath + ".X_ZTE-COM_ServiceList", {value: now}, {value: "OTHER"});
        declare(pppPath + ".X_ZTE-COM_LanInterface", {value: now}, {value: bindString});
        declare(pppPath + ".X_ZTE-COM_PortBind", {value: now}, {value: bindString});
    } else if (isHuawei) {
        let match = pppPath.match(/WANConnectionDevice\.(\d+)\./);
        let wanIdx = match ? match[1] : "1";
        if (vlanId && parseInt(vlanId) > 0) {
            declare("InternetGatewayDevice.WANDevice.1.WANConnectionDevice." + wanIdx + ".WANEthernetLinkConfig.X_HW_VLAN", {value: now}, {value: parseInt(vlanId)});
            declare("InternetGatewayDevice.WANDevice.1.WANConnectionDevice." + wanIdx + ".WANEthernetLinkConfig.Mode", {value: now}, {value: 2});
        }
        declare(pppPath + ".X_HW_SERVICELIST", {value: now}, {value: "INTERNET"});
        declare(pppPath + ".X_HW_LANBIND", {value: now}, {value: bindString});
        declare(pppPath + ".X_HW_LANBinding", {value: now}, {value: bindString});
    } else if (isFiberHome) {
        let match = pppPath.match(/WANConnectionDevice\.(\d+)\./);
        let wanIdx = match ? match[1] : "1";
        if (vlanId && parseInt(vlanId) > 0) {
            declare("InternetGatewayDevice.WANDevice.1.WANConnectionDevice." + wanIdx + ".X_FH_WANGponLinkConfig.VLANIDMark", {value: now}, {value: parseInt(vlanId)});
            declare("InternetGatewayDevice.WANDevice.1.WANConnectionDevice." + wanIdx + ".X_FH_WANGponLinkConfig.VLANID", {value: now}, {value: parseInt(vlanId)});
            declare("InternetGatewayDevice.WANDevice.1.WANConnectionDevice." + wanIdx + ".X_FH_WANGponLinkConfig.Mode", {value: now}, {value: 1});
        }
        declare(pppPath + ".X_FH_ServiceList", {value: now}, {value: "INTERNET"});
        declare(pppPath + ".X_FH_LanInterface", {value: now}, {value: bindString});
    }
    
    if (hotspotSsid && hotspotSsid !== "") {
        declare("InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.SSID", {value: now}, {value: hotspotSsid});
        declare("InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.BeaconType", {value: now}, {value: "None"});
        declare("InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.BasicEncryptionModes", {value: now}, {value: "None"});
        declare("InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.BasicAuthenticationMode", {value: now}, {value: "None"});
        declare("InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.Enable", {value: now}, {value: true});
    }
}
JS,
        ],
    ];

    public function publishDefaultProvisions(): array
    {
        $results = [];
        foreach (self::DEFAULT_PROVISIONS as $name => $config) {
            $results[$name] = $this->driver->upsertProvision($name, $config['script'], $config['weight'] ?? 0);
        }
        return $results;
    }

    public function syncDeviceFromBilling(Onu $onu): array
    {
        try {
            $deviceId = $onu->genieacs_device_id;
            $vendor = $onu->vendor?->name ?? 'default';
            $metadata = [
                'InternetGatewayDevice.ManagementServer.ParameterKey' => 'dsBilling-sync-' . now()->timestamp,
                'Tags.dsBillingSynced' => true,
                'Tags.dsBillingCustomerId' => $onu->customerService?->customer_id,
                'Tags.dsBillingServiceId' => $onu->customerService?->id,
                'Tags.dsBillingOnuId' => $onu->id,
            ];
            if ($onu->wifi_ssid) {
                $this->driver->updateWifiSsid($deviceId, $onu->wifi_ssid, $vendor);
            }
            if ($onu->wifi_password) {
                $this->driver->updateWifiPassword($deviceId, $onu->wifi_password, $vendor);
            }
            $added = $this->driver->addDevice($deviceId, $metadata);

            return [
                'success' => true,
                'device_id' => $deviceId,
                'device_present_in_genieacs' => $added,
                'ssid_updated' => (bool)$onu->wifi_ssid,
                'wifi_updated' => (bool)$onu->wifi_password,
            ];
        } catch (Exception $e) {
            Log::error('GenieACS syncDevice failed', ['onu_id' => $onu->id, 'msg' => $e->getMessage()]);
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function refreshAndSyncSignal(Onu $onu): array
    {
        try {
            $signal = $this->driver->getDeviceSignal($onu->genieacs_device_id);
            DB::transaction(function () use ($onu, $signal) {
                $onu->update([
                    'rx_power_dbm' => $signal['rx_power_dbm'] ?? $onu->rx_power_dbm,
                    'tx_power_dbm' => $signal['tx_power_dbm'] ?? $onu->tx_power_dbm,
                    'snr_db' => $signal['snr_db'] ?? $onu->snr_db,
                    'temperature' => $signal['temperature'] ?? $onu->temperature,
                    'firmware_version' => $signal['firmware_version'] ?? $onu->firmware_version,
                    'hardware_version' => $signal['hardware_version'] ?? $onu->hardware_version,
                    'last_seen_at' => !empty($signal['online']) ? now() : $onu->last_seen_at,
                    'status' => !empty($signal['online']) ? 'active' : 'inactive',
                ]);

                try {
                    \App\Models\ISP\OnuSignal::create([
                        'onu_id' => $onu->id,
                        'olt_id' => $onu->olt_id,
                        'pon_port' => $onu->pon_port,
                        'rx_power_dbm' => $signal['rx_power_dbm'] ?? null,
                        'tx_power_dbm' => $signal['tx_power_dbm'] ?? null,
                        'snr_db' => $signal['snr_db'] ?? null,
                        'temperature' => $signal['temperature'] ?? null,
                        'status' => !empty($signal['online']) ? 'online' : 'offline',
                        'measured_at' => now(),
                    ]);
                } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error("Swallowed exception caught: " . $e->getMessage());
        }
            });

            return [
                'success' => true,
                'onu_id' => $onu->id,
                'online' => $signal['online'] ?? false,
                'rx_power_dbm' => $signal['rx_power_dbm'] ?? null,
                'tx_power_dbm' => $signal['tx_power_dbm'] ?? null,
                'snr_db' => $signal['snr_db'] ?? null,
                'temperature' => $signal['temperature'] ?? null,
            ];
        } catch (Exception $e) {
            Log::error('GenieACS signal refresh failed', ['onu_id' => $onu->id, 'msg' => $e->getMessage()]);
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function updateSsidAndPassword(
        Onu $onu, 
        string $ssid, 
        ?string $password = null,
        int $wlanIndex = 1,
        string $securityMode = 'WPA_WPA2',
        ?bool $isHidden = null,
        ?bool $isEnabled = null
    ): array {
        try {
            $deviceId = null;
            try {
                $deviceId = \App\Models\ISP\DeviceCorrelation::where('onu_id', $onu->id)->value('genieacs_device_id');
            } catch (\Throwable) {}

            if (empty($deviceId)) {
                try {
                    $deviceId = \App\Models\ACS\ACSDevice::withoutGlobalScopes()
                        ->where('onu_id', $onu->id)
                        ->orWhere('serial_number', $onu->serial_number)
                        ->value('uuid');
                } catch (\Throwable) {}
            }

            if (empty($deviceId)) {
                $deviceId = $onu->customerService?->attributes['genieacs_device_id'] 
                    ?? $onu->attributes['genieacs_device_id'] 
                    ?? $onu->genieacs_device_id;
            }

            if (empty($deviceId)) {
                $deviceId = $onu->serial_number;
            }

            $vendor = $onu->vendor?->name ?? 'default';
            
            // Send SSID, Password, Security Mode, and Hidden SSID to GenieACS
            $genieacsSent = false;
            try {
                $genieacsSent = $this->driver->updateWifiSsidAndPassword(
                    $deviceId, 
                    $ssid, 
                    $password, 
                    $vendor, 
                    $wlanIndex, 
                    $securityMode, 
                    $isHidden, 
                    $isEnabled
                );
            } catch (Exception $e) {
                Log::warning("GenieACS task creation failed for ONU {$onu->id}, saving to DB: " . $e->getMessage());
            }

            DB::transaction(function () use ($onu, $ssid, $password, $wlanIndex) {
                if ($wlanIndex === 1) {
                    $onuData = ['wifi_ssid' => $ssid];
                    if ($password !== null) {
                        $onuData['wifi_password'] = $password;
                    }
                    $onu->update($onuData);
                    if ($cs = $onu->customerService) {
                        $attrs = $cs->attributes ?? [];
                        $attrs['wifi_ssid'] = $ssid;
                        if ($password !== null) {
                            $attrs['wifi_password'] = $password;
                        }
                        $cs->update(['attributes' => $attrs]);
                    }
                }
            });

            return [
                'success' => true,
                'genieacs_sent' => $genieacsSent,
                'message' => $genieacsSent 
                    ? "Berhasil memperbarui konfigurasi WiFi ({$ssid}) di perangkat dan sistem" 
                    : "Konfigurasi WiFi ({$ssid}) berhasil disimpan di sistem (perangkat akan disinkronkan saat terhubung)",
            ];
        } catch (Exception $e) {
            Log::error('WiFi update failed', ['onu_id' => $onu->id, 'msg' => $e->getMessage()]);
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function rebootOnu(Onu $onu): array
    {
        try {
            $ok = $this->driver->rebootDevice($onu->genieacs_device_id);
            Log::info('GenieACS ONU reboot triggered', ['onu_id' => $onu->id, 'success' => $ok]);
            return ['success' => $ok, 'reboot_sent' => $ok];
        } catch (Exception $e) {
            Log::error('Reboot ONU failed', ['onu_id' => $onu->id, 'msg' => $e->getMessage()]);
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function factoryResetOnu(Onu $onu): array
    {
        try {
            $ok = $this->driver->factoryResetDevice($onu->genieacs_device_id);
            return ['success' => $ok];
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Automatic ONT Provisioning via GenieACS NBI REST (P1-1A)
     * Configures WAN PPPoE and Wi-Fi asynchronously with tenant checks,
     * idempotency protection, offline handling, and sanitized logging.
     */
    public function provisionOnt(Onu $onu, array $options = []): array
    {
        // 1. Tenant & Authorization Check (Option A: Semua role internal staff & reseller dapat mengakses, kecuali customer)
        $currentUser = auth()->user();
        if ($currentUser) {
            if ($currentUser->hasRole('customer') || (method_exists($currentUser, 'isCustomer') && $currentUser->isCustomer())) {
                Log::warning("SECURITY_VIOLATION: Customer user {$currentUser->id} attempted ONT provisioning on ONU {$onu->id}.");
                throw new \Illuminate\Auth\Access\AuthorizationException("Pelanggan tidak memiliki izin untuk mengonfigurasi perangkat GenieACS.");
            }
        }

        // 2. Resolve Parameters
        $cs = $options['customer_service'] ?? $onu->customerService ?? \App\Models\Customer\CustomerService::withoutGlobalScopes()->where('onu_id', $onu->id)->first();
        $pppoeUser = $options['pppoe_user'] ?? ($cs ? \App\Models\ISP\PPPoEUser::withoutGlobalScopes()->where('customer_service_id', $cs->id)->first() : null);

        $pppoeUsername = trim((string)($options['pppoe_username'] ?? $pppoeUser?->username ?? $cs?->username ?? ''));
        $pppoePassword = (string)($options['pppoe_password'] ?? $pppoeUser?->password ?? $cs?->password ?? '');
        $vlanId = $options['vlan_id'] ?? $onu->olt?->vlan_id ?? null;

        $wifiSsid = trim((string)($options['wifi_ssid'] ?? $onu->wifi_ssid ?? ($cs?->attributes['wifi_ssid'] ?? '')));
        $wifiPassword = (string)($options['wifi_password'] ?? $onu->wifi_password ?? ($cs?->attributes['wifi_password'] ?? ''));

        // Smart defaults if Wi-Fi not specified
        if ($wifiSsid === '') {
            $compName = \App\Models\Setting::getValue('company.name', 'WINETS');
            $snSuffix = substr($onu->serial_number, -4);
            $wifiSsid = strtoupper("{$compName}-{$snSuffix}");
        }

        // 3. Idempotency Protection (prevent double-push within 60 seconds)
        $idempotencyKey = md5("{$onu->id}_{$onu->serial_number}_{$pppoeUsername}_{$wifiSsid}_" . (int)(time() / 60));
        $attrs = (array)($onu->attributes ?? []);
        if (
            ($attrs['idempotency_key'] ?? '') === $idempotencyKey 
            && in_array($onu->provision_status, ['success', 'processing'])
            && !($options['force_retry'] ?? false)
        ) {
            Log::info("Idempotent provisioning ignored for ONU {$onu->id}. Same parameters recently executed.", [
                'onu_id' => $onu->id,
                'status' => $onu->provision_status,
            ]);
            return [
                'status' => $onu->provision_status,
                'idempotent' => true,
                'message' => 'Provisioning identik baru saja dijalankan. Mencegah duplikasi task GenieACS.',
                'device_id' => $attrs['genieacs_device_id'] ?? $onu->serial_number,
            ];
        }

        // Update status to processing and set idempotency key
        $attrs['idempotency_key'] = $idempotencyKey;
        $attrs['last_provisioning_attempt'] = now()->toIso8601String();
        $onu->update([
            'provision_status' => 'processing',
            'attributes' => $attrs,
        ]);

        // 4. Resolve Device ID in GenieACS NBI
        $genieAcsService = app(GenieAcsService::class);
        $deviceId = $genieAcsService->resolveGenieAcsDeviceId($onu, $cs?->customer_id);
        if (empty($deviceId)) {
            $deviceId = $onu->serial_number;
        }

        // 5. Check Connection Status via GenieACS NBI REST
        $isOnline = false;
        try {
            $isOnline = $this->driver->isDeviceOnline($deviceId);
        } catch (\Throwable $e) {
            $sanitizedMsg = 'GenieACS NBI tidak dapat dihubungi: ' . preg_replace('/:[^@]+@/', ':***@', $e->getMessage());
            Log::error("[GenieACS Provisioning] NBI Connection Error for ONU {$onu->id}: {$sanitizedMsg}");

            $attrs['provisioning_error'] = $sanitizedMsg;
            $onu->update([
                'provision_status' => 'failed',
                'attributes' => $attrs,
            ]);

            return [
                'status' => 'failed',
                'error' => $sanitizedMsg,
                'device_id' => $deviceId,
            ];
        }

        // 6. Device Offline / Not yet informed Handling
        if (!$isOnline) {
            // Queue tasks into GenieACS without connection_request
            $taskQueued = false;
            try {
                if ($pppoeUsername !== '') {
                    $this->driver->provisionPppoe($deviceId, $pppoeUsername, $pppoePassword, $vlanId ? (string)$vlanId : null);
                    $taskQueued = true;
                }
                if ($wifiSsid !== '') {
                    $vendor = $onu->vendor?->name ?? 'default';
                    $this->driver->updateWifiSsidAndPassword($deviceId, $wifiSsid, $wifiPassword ?: null, $vendor);
                    $taskQueued = true;
                }
            } catch (\Throwable $e) {
                Log::warning("[GenieACS Provisioning] Queue offline task warning for ONU {$onu->id}: " . $e->getMessage());
            }

            $attrs['provisioning_error'] = 'Perangkat ONT sedang offline atau belum mengirim Inform pertama ke GenieACS.';
            $onu->update([
                'provision_status' => 'waiting_device',
                'attributes' => $attrs,
            ]);

            Log::info("[GenieACS Provisioning] ONT is waiting_device for ONU {$onu->id} (SN: {$onu->serial_number})", [
                'device_id' => $deviceId,
                'task_queued' => $taskQueued,
                'pppoe_user' => $pppoeUsername,
                'wifi_ssid' => $wifiSsid,
            ]);

            return [
                'status' => 'waiting_device',
                'message' => 'Perangkat ONT offline/belum terdeteksi Inform. Task konfigurasi telah diantrikan di GenieACS dan akan otomatis dieksekusi saat ONT online.',
                'device_id' => $deviceId,
            ];
        }

        // 7. Device Online -> Execute Real-Time NBI Provisioning
        try {
            $wanSuccess = true;
            if ($pppoeUsername !== '') {
                $wanSuccess = $this->driver->provisionPppoe($deviceId, $pppoeUsername, $pppoePassword, $vlanId ? (string)$vlanId : null);
            }

            $wifiSuccess = true;
            if ($wifiSsid !== '') {
                $vendor = $onu->vendor?->name ?? 'default';
                $wifiSuccess = $this->driver->updateWifiSsidAndPassword($deviceId, $wifiSsid, $wifiPassword ?: null, $vendor);
            }

            if ($wanSuccess && $wifiSuccess) {
                $attrs['completed_at'] = now()->toIso8601String();
                $attrs['genieacs_device_id'] = $deviceId;
                unset($attrs['provisioning_error']);

                $onu->update([
                    'provision_status' => 'success',
                    'provisioned_at' => now(),
                    'wifi_ssid' => $wifiSsid,
                    'wifi_password' => $wifiPassword ?: $onu->wifi_password,
                    'attributes' => $attrs,
                ]);

                // Sanitized Log: Do NOT log passwords!
                Log::info("[GenieACS Provisioning] SUCCESS for ONU {$onu->id} (SN: {$onu->serial_number})", [
                    'device_id' => $deviceId,
                    'pppoe_username' => $pppoeUsername,
                    'wifi_ssid' => $wifiSsid,
                    'vlan_id' => $vlanId,
                ]);

                return [
                    'status' => 'success',
                    'message' => 'Konfigurasi WAN PPPoE dan Wi-Fi berhasil dikirim dan diverifikasi pada ONT via GenieACS.',
                    'device_id' => $deviceId,
                ];
            } else {
                throw new Exception("Sebagian task NBI ditolak oleh GenieACS (WAN: " . ($wanSuccess ? 'OK' : 'FAIL') . ", Wi-Fi: " . ($wifiSuccess ? 'OK' : 'FAIL') . ")");
            }
        } catch (\Throwable $e) {
            $sanitizedErr = 'Gagal provisioning ONT via GenieACS: ' . preg_replace('/:[^@]+@/', ':***@', $e->getMessage());
            Log::error("[GenieACS Provisioning] Task Execution Failed for ONU {$onu->id}: {$sanitizedErr}");

            $attrs['provisioning_error'] = $sanitizedErr;
            $onu->update([
                'provision_status' => 'failed',
                'attributes' => $attrs,
            ]);

            return [
                'status' => 'failed',
                'error' => $sanitizedErr,
                'device_id' => $deviceId,
            ];
        }
    }

    public function provisionHotspotBridge(Onu $onu, array $options = []): array
    {
        $genieAcsService = app(GenieAcsService::class);
        $deviceId = $genieAcsService->resolveGenieAcsDeviceId($onu);
        if (empty($deviceId)) {
            $deviceId = $onu->serial_number;
        }

        $vlanId = $options['vlan_id'] ?? $onu->olt?->vlan_id ?? 300;
        $bindString = $options['bind_string'] ?? "InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.1,InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.2,InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.3,InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.4,InternetGatewayDevice.LANDevice.1.WLANConfiguration.1";
        $hotspotSsid = $options['wifi_ssid'] ?? $onu->wifi_ssid ?? \App\Models\Setting::getValue('company.name', 'WINETS.ID');

        try {
            // 1. Direct SetParameterValues attempt for immediate Bridge activation
            try {
                $bridgeParams = [
                    'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.Enable' => true,
                    'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.ConnectionType' => 'PPPoE_Bridged',
                    'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.NATEnabled' => false,
                    'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.Name' => 'Bridged',
                    'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.ConnectionTrigger' => 'AlwaysOn',
                ];
                if ($vlanId && (int)$vlanId > 0) {
                    $bridgeParams['InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.X_ZTE-COM_VLANID'] = (int)$vlanId;
                    $bridgeParams['InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.X_ZTE-COM_VLANEnable'] = 1;
                    $bridgeParams['InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANEthernetLinkConfig.X_HW_VLAN'] = (int)$vlanId;
                }
                if ($hotspotSsid) {
                    $bridgeParams['InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.SSID'] = $hotspotSsid;
                    $bridgeParams['InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.BeaconType'] = 'None';
                    $bridgeParams['InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.BasicEncryptionModes'] = 'None';
                    $bridgeParams['InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.Enable'] = true;
                }
                $this->driver->setParameterValues($deviceId, $bridgeParams);
            } catch (\Throwable $dbe) {
                Log::info("Direct Hotspot Bridge setParameterValues deferred: " . $dbe->getMessage());
            }

            // 2. Queue robust provision task for persistence
            $cleanId = preg_replace('/[^a-zA-Z0-9_-]/', '_', $deviceId);
            $provName = "temp_hotspot_" . $cleanId;
            $rawScript = self::DEFAULT_PROVISIONS['dsBilling_Setup_Hotspot_Bridge']['script'] ?? '';
            $script = str_replace(
                ['args[0]', 'args[1]', 'args[2]'],
                [json_encode((string)$vlanId), json_encode($bindString), json_encode($hotspotSsid)],
                $rawScript
            );
            $this->driver->upsertProvision($provName, $script);
            $this->driver->addProvisionTask($deviceId, $provName);

            Log::info("[GenieACS Provisioning] Queued Hotspot Bridge for ONU {$onu->id} (SN: {$onu->serial_number})", [
                'device_id' => $deviceId,
                'vlan_id' => $vlanId,
                'bind' => $bindString,
                'ssid' => $hotspotSsid,
            ]);

            return [
                'status' => 'success',
                'message' => 'Konfigurasi Hotspot Bridge (PPPoE_Bridged + LAN 1-4 + SSID 1) berhasil dikirim ke perangkat.',
                'device_id' => $deviceId,
            ];
        } catch (\Throwable $e) {
            Log::error("[GenieACS Provisioning] Gagal kirim Hotspot Bridge task untuk ONU {$onu->id}: " . $e->getMessage());
            return [
                'status' => 'failed',
                'error' => $e->getMessage(),
                'device_id' => $deviceId,
            ];
        }
    }
}
