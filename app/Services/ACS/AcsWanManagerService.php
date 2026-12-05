<?php

namespace App\Services\ACS;

use App\Models\ACS\ACSDevice;
use App\Models\ACS\DeviceTask;
use App\Services\Adapters\Monitoring\GenieACSDriver;
use Exception;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class AcsWanManagerService
{
    public function __construct(
        protected GenieACSDriver $driver,
        protected ?AcsVerificationEngine $verificationEngine = null
    ) {}

    public function getVerificationEngine(): AcsVerificationEngine
    {
        return $this->verificationEngine ?? new AcsVerificationEngine($this->driver);
    }

    /**
     * Detect vendor string from device record or parameter tree.
     */
    public function detectVendor(string $deviceId, array $params = []): string
    {
        $cleanId = strtoupper(trim(urldecode($deviceId)));
        $cuParts = explode('-', $cleanId);
        $candidateSn = end($cuParts);

        $device = null;
        try {
            $device = ACSDevice::withoutGlobalScopes()
                ->with(['vendor', 'onu.vendor'])
                ->where(function ($q) use ($cleanId, $candidateSn) {
                    $q->where('uuid', $cleanId)
                      ->orWhere('serial_number', $cleanId)
                      ->orWhere('serial_number', $candidateSn)
                      ->orWhere('mac_address', $cleanId);
                })->first();
        } catch (\Throwable) {
            $device = null;
        }

        $candidates = [
            $cleanId,
            $candidateSn,
            $device?->vendor?->name ?? '',
            $device?->manufacturer ?? '',
            $device?->product_class ?? '',
            $device?->model ?? '',
            $device?->serial_number ?? '',
            $device?->onu?->vendor?->name ?? '',
            $device?->onu?->serial_number ?? '',
            $params['DeviceID']['Manufacturer']['_value'] ?? '',
            $params['_deviceId']['_Manufacturer'] ?? '',
            $params['InternetGatewayDevice']['DeviceInfo']['Manufacturer']['_value'] ?? '',
            $params['Device']['DeviceInfo']['Manufacturer']['_value'] ?? '',
        ];

        $combined = strtolower(implode(' ', array_filter($candidates)));

        if (!empty($params)) {
            $parsedVendor = strtolower(AcsTelemetryParser::detectVendor($params));
            if ($parsedVendor !== 'generic') {
                return $parsedVendor;
            }
        }

        if (str_contains($combined, 'huawei') || str_contains($combined, 'hwtc') || str_contains($combined, 'eg8') || str_contains($combined, 'hg8') || str_contains($combined, 'ws70')) {
            return 'huawei';
        }
        if (
            str_contains($combined, 'zte') || 
            str_contains($combined, 'zteg') || 
            str_contains($combined, 'zicg') || 
            str_contains($combined, 'zic') || 
            str_contains($combined, 'zxhn') || 
            str_contains($combined, 'f609') || 
            str_contains($combined, 'f670') || 
            str_contains($combined, 'f660') || 
            str_contains($combined, 'f663') || 
            str_contains($combined, 'f680') || 
            str_contains($combined, '28c01b')
        ) {
            return 'zte';
        }
        if (str_contains($combined, 'fiberhome') || str_contains($combined, 'fhtt') || str_contains($combined, 'an5506') || str_contains($combined, 'hg6')) {
            return 'fiberhome';
        }
        if (str_contains($combined, 'vsol') || str_contains($combined, 'v280')) {
            return 'vsol';
        }
        if (str_contains($combined, 'nokia') || str_contains($combined, 'alcatel') || str_contains($combined, 'alcl')) {
            return 'nokia';
        }

        return 'generic';
    }

    public function pathExistsInTree(array $tree, string $path): bool
    {
        $keys = explode('.', $path);
        $curr = $tree;
        foreach ($keys as $k) {
            if (!is_array($curr) || !array_key_exists($k, $curr)) {
                return false;
            }
            $curr = $curr[$k];
        }
        return true;
    }

    /**
     * Retrieve all configured WAN connections and port bindings on the ONT.
     */
    public function getWanConnections(string $deviceId): array
    {
        $realDeviceId = $this->driver->resolveDeviceId($deviceId);
        $params = $this->driver->getDeviceParameters($realDeviceId);
        $vendor = $this->detectVendor($realDeviceId, $params);

        // Fetch desired state if device is linked to customerService or pppoeUser
        $deviceModel = ACSDevice::withoutGlobalScopes()
            ->with(['customerService.pppoeUser', 'onu.customerService.pppoeUser'])
            ->where('uuid', $realDeviceId)
            ->orWhere('serial_number', $realDeviceId)
            ->first();

        $desiredState = null;
        if ($deviceModel) {
            $cs = $deviceModel->customerService ?? $deviceModel->onu?->customerService;
            if ($cs) {
                $desiredState = [
                    'username' => $cs->username ?? $cs->pppoeUser?->username,
                    'vlan_id' => $cs->serviceProfile?->vlan_id,
                ];
            }
        }

        $connections = AcsTelemetryParser::parseWanTree($params, $vendor, $desiredState);
        $portBindings = AcsPortBindingEngine::discover($params, $connections, $vendor);

        return [
            'vendor' => $vendor,
            'connections' => $connections,
            'port_bindings' => $portBindings,
            'raw_parameters' => $params,
        ];
    }

    /**
     * Create a new WAN Connection on the ONT.
     */
    public function addWanConnection(string $deviceId, array $data, ?int $userId = null): array
    {
        $realDeviceId = $this->driver->resolveDeviceId($deviceId);
        $params = $this->driver->getDeviceParameters($realDeviceId);
        $vendor = $this->detectVendor($realDeviceId, $params);

        $isFiberHome = str_contains($vendor, 'fiberhome');
        $isZte = str_contains($vendor, 'zte');
        $isHuawei = str_contains($vendor, 'huawei');

        // SSOT: vendor WAN leaf names come from VendorCapabilityCatalog (currently wired for ZTE, Huawei & FiberHome).
        $zteWan = VendorCapabilityCatalog::wanParams('zte');
        $hwWan = VendorCapabilityCatalog::wanParams('huawei');
        $fhWan = VendorCapabilityCatalog::wanParams('fiberhome');

        $mode = $data['mode'] ?? 'pppoe_route';
        $vlanEnabled = (bool)($data['vlan_enabled'] ?? true);
        $vlanId = $vlanEnabled ? (int)($data['vlan_id'] ?? 200) : 0;
        $natEnabled = (bool)($data['nat_enabled'] ?? true);
        $serviceList = $data['service_list'] ?? ($isFiberHome ? 'TR069,INTERNET' : 'INTERNET');
        if (empty($serviceList)) {
            $serviceList = $isFiberHome ? 'TR069,INTERNET' : 'INTERNET';
        }

        $username = addslashes((string)($data['username'] ?? ''));
        $password = addslashes((string)($data['password'] ?? ''));

        // Determine slot object and connection mode
        if ($mode === 'pppoe_route') {
            $connObj = "WANPPPConnection";
            $connType = $isFiberHome ? "PPPoE_Routed" : "IP_Routed";
            $natStr = $natEnabled ? 'true' : 'false';
        } elseif ($mode === 'dhcp_route') {
            $connObj = "WANIPConnection";
            $connType = "IP_Routed";
            $natStr = $natEnabled ? 'true' : 'false';
        } elseif ($mode === 'bridge_ppp') {
            $connObj = "WANPPPConnection";
            $connType = "PPPoE_Bridged";
            $natStr = 'false';
        } elseif ($mode === 'bridge_ip') {
            $connObj = "WANIPConnection";
            $connType = "IP_Bridged";
            $natStr = 'false';
        } else {
            $connObj = "WANIPConnection";
            $connType = "IP_Routed";
            $natStr = 'true';
        }

        // Port Binding string construction
        $bindString = $this->buildBindString($data);
        $escapedBind = addslashes($bindString);

        $credScript = '';
        if ($mode === 'pppoe_route') {
            $credScript = <<<CRED
declare(pppPath + ".Username", {value: now}, {value: "{$username}"});
declare(pppPath + ".Password", {value: now}, {value: "{$password}"});
CRED;
        }

        $staticScript = '';
        if ($mode === 'static_route' && !empty($data['ip_address'])) {
            $ip = addslashes($data['ip_address']);
            $mask = addslashes($data['subnet_mask'] ?? '255.255.255.0');
            $gw = addslashes($data['gateway'] ?? '');
            $dns = addslashes($data['dns'] ?? '8.8.8.8,1.1.1.1');
            $staticScript = <<<STATIC
declare(pppPath + ".AddressingType", {value: now}, {value: "Static"});
declare(pppPath + ".ExternalIPAddress", {value: now}, {value: "{$ip}"});
declare(pppPath + ".SubnetMask", {value: now}, {value: "{$mask}"});
if ("{$gw}" !== "") declare(pppPath + ".DefaultGateway", {value: now}, {value: "{$gw}"});
if ("{$dns}" !== "") declare(pppPath + ".DNSServers", {value: now}, {value: "{$dns}"});
STATIC;
        }

        // Find existing WANConnectionDevice slots in $params
        $wanDevices = $params['InternetGatewayDevice']['WANDevice'] ?? [];
        $maxIdx = 0;
        $emptySlotIdx = null;

        if (isset($wanDevices['1']['WANConnectionDevice']) && is_array($wanDevices['1']['WANConnectionDevice'])) {
            foreach ($wanDevices['1']['WANConnectionDevice'] as $cdIndex => $cdNode) {
                if (!is_numeric($cdIndex) || !is_array($cdNode)) continue;
                $idx = (int)$cdIndex;
                if ($idx > $maxIdx) {
                    $maxIdx = $idx;
                }
                $hasPpp = !empty($cdNode['WANPPPConnection']) && is_array($cdNode['WANPPPConnection']);
                $hasIp = !empty($cdNode['WANIPConnection']) && is_array($cdNode['WANIPConnection']);
                if (!$hasPpp && !$hasIp && $emptySlotIdx === null) {
                    $emptySlotIdx = $idx;
                }
            }
        }

        if ($maxIdx === 0 && !empty($params)) {
            $flat = \App\Services\ACS\AcsTelemetryParser::flatten($params);
            foreach ($flat as $fKey => $fVal) {
                if (preg_match('/InternetGatewayDevice\.WANDevice\.1\.WANConnectionDevice\.(\d+)/', $fKey, $m)) {
                    $idx = (int)$m[1];
                    if ($idx > $maxIdx) {
                        $maxIdx = $idx;
                    }
                }
            }
        }

        $needsNewWd = ($emptySlotIdx === null);
        $targetWdIdx = $needsNewWd ? max(1, $maxIdx + 1) : $emptySlotIdx;
        $basePath = "InternetGatewayDevice.WANDevice.1.WANConnectionDevice.{$targetWdIdx}";
        $fullPath = "{$basePath}.{$connObj}.1";

        // Pre-build setParameterValues payload
        $wanName = "{$targetWdIdx}_" . strtoupper(explode(',', $serviceList)[0] ?? 'INTERNET') . "_" . ($connType === 'PPPoE_Routed' ? 'R' : 'B') . "_VID_{$vlanId}";
        $parameterValues = [
            ["{$fullPath}.Enable", true, "xsd:boolean"],
            ["{$fullPath}.ConnectionType", $connType, "xsd:string"],
            ["{$fullPath}.NATEnabled", $natEnabled, "xsd:boolean"],
            ["{$fullPath}.Name", $wanName, "xsd:string"],
        ];

        if ($connObj === 'WANIPConnection' && $connType === 'IP_Routed' && $mode !== 'static_route') {
            $parameterValues[] = ["{$fullPath}.AddressingType", "DHCP", "xsd:string"];
        }

        if ($mode === 'pppoe_route') {
            $parameterValues[] = ["{$fullPath}.Username", (string)($data['username'] ?? ''), "xsd:string"];
            if (!empty($data['password'])) {
                $parameterValues[] = ["{$fullPath}.Password", (string)($data['password'] ?? ''), "xsd:string"];
            }
        }

        if ($mode === 'static_route' && !empty($data['ip_address'])) {
            $parameterValues[] = ["{$fullPath}.AddressingType", "Static", "xsd:string"];
            $parameterValues[] = ["{$fullPath}.ExternalIPAddress", (string)$data['ip_address'], "xsd:string"];
            $parameterValues[] = ["{$fullPath}.SubnetMask", (string)($data['subnet_mask'] ?? '255.255.255.0'), "xsd:string"];
            if (!empty($data['gateway'])) {
                $parameterValues[] = ["{$fullPath}.DefaultGateway", (string)$data['gateway'], "xsd:string"];
            }
            if (!empty($data['dns'])) {
                $parameterValues[] = ["{$fullPath}.DNSServers", (string)$data['dns'], "xsd:string"];
            }
        }

        if ($vlanEnabled && $vlanId > 0) {
            if ($isFiberHome) {
                $parameterValues[] = ["{$fullPath}.{$fhWan['vlan_enable_write_param']}", true, "xsd:boolean"];
                $parameterValues[] = ["{$fullPath}.{$fhWan['vlan_write_param']}", (int)$vlanId, "xsd:unsignedInt"];
            } elseif ($isHuawei) {
                $parameterValues[] = ["{$basePath}.WANEthernetLinkConfig.{$hwWan['vlan_param']}", (int)$vlanId, "xsd:unsignedInt"];
                $parameterValues[] = ["{$basePath}.WANEthernetLinkConfig.Mode", 2, "xsd:unsignedInt"];
                $parameterValues[] = ["{$fullPath}.{$hwWan['vlan_param']}", (int)$vlanId, "xsd:unsignedInt"];
            } elseif ($isZte) {
                $parameterValues[] = ["{$fullPath}.{$zteWan['vlan_param']}", (int)$vlanId, "xsd:unsignedInt"];
                $parameterValues[] = ["{$fullPath}.{$zteWan['vlan_enable_param']}", 1, "xsd:unsignedInt"];
                $parameterValues[] = ["{$basePath}.{$zteWan['vlan_param']}", (int)$vlanId, "xsd:unsignedInt"];
            } else {
                $parameterValues[] = ["{$fullPath}.VLANEnable", true, "xsd:boolean"];
                $parameterValues[] = ["{$fullPath}.VLANID", (int)$vlanId, "xsd:unsignedInt"];
            }
        } else {
            if ($isFiberHome) {
                $parameterValues[] = ["{$fullPath}.{$fhWan['vlan_enable_write_param']}", false, "xsd:boolean"];
                $parameterValues[] = ["{$fullPath}.{$fhWan['vlan_write_param']}", 0, "xsd:unsignedInt"];
            } elseif ($isHuawei) {
                $parameterValues[] = ["{$basePath}.WANEthernetLinkConfig.{$hwWan['vlan_param']}", 0, "xsd:unsignedInt"];
                $parameterValues[] = ["{$basePath}.WANEthernetLinkConfig.Mode", 1, "xsd:unsignedInt"];
            } elseif ($isZte) {
                $parameterValues[] = ["{$fullPath}.{$zteWan['vlan_enable_param']}", 0, "xsd:unsignedInt"];
                $parameterValues[] = ["{$fullPath}.{$zteWan['vlan_param']}", 0, "xsd:unsignedInt"];
            }
        }

        if ($isFiberHome) {
            $parameterValues[] = ["{$fullPath}.{$fhWan['service_list_param']}", $serviceList, "xsd:string"];
        } elseif ($isHuawei) {
            $parameterValues[] = ["{$fullPath}.{$hwWan['service_list_alias_param']}", $serviceList, "xsd:string"];
        } elseif ($isZte) {
            $parameterValues[] = ["{$fullPath}.{$zteWan['service_list_param']}", $serviceList, "xsd:string"];
        }

        if (!empty($bindString)) {
            if ($isFiberHome) {
                $parameterValues[] = ["{$fullPath}.{$fhWan['port_bind_param']}", $bindString, "xsd:string"];
            } elseif ($isHuawei) {
                $parameterValues[] = ["{$fullPath}.{$hwWan['port_bind_alias_param']}", $bindString, "xsd:string"];
                $parameterValues[] = ["{$fullPath}.{$hwWan['port_bind_param']}", $bindString, "xsd:string"];
            } elseif ($isZte) {
                $parameterValues[] = ["{$fullPath}.{$zteWan['port_bind_alias_param']}", $bindString, "xsd:string"];
                $parameterValues[] = ["{$fullPath}.{$zteWan['port_bind_param']}", $bindString, "xsd:string"];
            }
        }

        $vlanEnabledStr = ($vlanEnabled && $vlanId > 0) ? 'true' : 'false';

        $script = <<<JS
const now = Date.now();
// 1. Search existing empty slot or determine next index
let wanConns = declare("InternetGatewayDevice.WANDevice.1.WANConnectionDevice.*", {path: 1});
let basePath = null;
let maxIdx = 0;

for (let p of wanConns) {
    let idx = parseInt(p.path.split(".").pop());
    if (idx > maxIdx) maxIdx = idx;

    let ppps = declare(p.path + ".WANPPPConnection.*", {path: 1});
    let ips = declare(p.path + ".WANIPConnection.*", {path: 1});

    let hasPpp = false;
    let hasIp = false;
    for (let x of ppps) hasPpp = true;
    for (let x of ips) hasIp = true;

    if (!hasPpp && !hasIp && !basePath) {
        basePath = p.path;
    }
}

if (!basePath) {
    basePath = "InternetGatewayDevice.WANDevice.1.WANConnectionDevice." + (maxIdx + 1);
    declare(basePath, {path: 1}, {path: 1});
}

let pppPath = basePath + ".{$connObj}.1";
declare(pppPath, {path: 1}, {path: 1});

declare(pppPath + ".ConnectionType", {value: now}, {value: "{$connType}"});
declare(pppPath + ".NATEnabled", {value: now}, {value: {$natStr}});
declare(pppPath + ".Enable", {value: now}, {value: true});
declare(pppPath + ".Name", {value: now}, {value: "{$wanName}"});

if ("{$connObj}" === "WANIPConnection" && "{$connType}" === "IP_Routed" && "{$mode}" !== "static_route") {
    declare(pppPath + ".AddressingType", {value: now}, {value: "DHCP"});
}

// Vendor VLAN configuration
let brandDecl = declare("DeviceID.Manufacturer", {value: 1});
let brand = (brandDecl.value !== undefined) ? brandDecl.value[0] : "";
let modelDecl = declare("DeviceID.ProductClass", {value: 1});
let model = (modelDecl.value !== undefined) ? modelDecl.value[0] : "";
let snDecl = declare("DeviceID.SerialNumber", {value: 1});
let sn = (snDecl.value !== undefined) ? snDecl.value[0] : "";

let isZte = ("{$vendor}".includes("zte") || brand.indexOf("ZTE") !== -1 || brand.indexOf("ZICG") !== -1 || sn.indexOf("ZTEG") !== -1 || sn.indexOf("ZICG") !== -1 || model.indexOf("F6") !== -1 || model.indexOf("ZXHN") !== -1);
let isHuawei = ("{$vendor}".includes("huawei") || brand.indexOf("Huawei") !== -1 || brand.indexOf("EchoLife") !== -1 || brand.indexOf("EcomTech") !== -1 || sn.indexOf("HWTC") !== -1 || model.indexOf("HG8") !== -1 || model.indexOf("EG8") !== -1);
let isFiberHome = ("{$vendor}".includes("fiberhome") || brand.indexOf("FiberHome") !== -1 || sn.indexOf("FHTT") !== -1 || model.indexOf("AN5506") !== -1 || model.indexOf("HG6") !== -1);

if ({$vlanEnabledStr} && {$vlanId} > 0) {
    if (isFiberHome) {
        declare(pppPath + ".{$fhWan['vlan_enable_write_param']}", {value: now}, {value: true});
        declare(pppPath + ".{$fhWan['vlan_write_param']}", {value: now}, {value: {$vlanId}});
    } else if (isHuawei) {
        declare(basePath + ".WANEthernetLinkConfig.{$hwWan['vlan_param']}", {value: now}, {value: {$vlanId}});
        declare(basePath + ".WANEthernetLinkConfig.Mode", {value: now}, {value: 2});
        declare(pppPath + ".{$hwWan['vlan_param']}", {value: now}, {value: {$vlanId}});
    } else if (isZte) {
        declare(pppPath + ".{$zteWan['vlan_param']}", {value: now}, {value: {$vlanId}});
        declare(pppPath + ".{$zteWan['vlan_enable_param']}", {value: now}, {value: 1});
        declare(basePath + ".{$zteWan['vlan_param']}", {value: now}, {value: {$vlanId}});
    } else {
        declare(pppPath + ".VLANEnable", {value: now}, {value: true});
        declare(pppPath + ".VLANID", {value: now}, {value: {$vlanId}});
        declare(basePath + ".WANEthernetLinkConfig.{$hwWan['vlan_param']}", {value: now}, {value: {$vlanId}});
        declare(basePath + ".VLANID", {value: now}, {value: {$vlanId}});
    }
} else {
    if (isFiberHome) {
        declare(pppPath + ".{$fhWan['vlan_enable_write_param']}", {value: now}, {value: false});
        declare(pppPath + ".{$fhWan['vlan_write_param']}", {value: now}, {value: 0});
    } else if (isHuawei) {
        declare(basePath + ".WANEthernetLinkConfig.{$hwWan['vlan_param']}", {value: now}, {value: 0});
        declare(basePath + ".WANEthernetLinkConfig.Mode", {value: now}, {value: 1});
    } else if (isZte) {
        declare(pppPath + ".{$zteWan['vlan_enable_param']}", {value: now}, {value: 0});
        declare(pppPath + ".{$zteWan['vlan_param']}", {value: now}, {value: 0});
        declare(basePath + ".{$zteWan['vlan_param']}", {value: now}, {value: 0});
    }
}

// Service List
if (isFiberHome) {
    declare(pppPath + ".{$fhWan['service_list_param']}", {value: now}, {value: "{$serviceList}"});
} else if (isHuawei) {
    declare(pppPath + ".{$hwWan['service_list_alias_param']}", {value: now}, {value: "{$serviceList}"});
} else if (isZte) {
    declare(pppPath + ".{$zteWan['service_list_param']}", {value: now}, {value: "{$serviceList}"});
}

// Port Binding
if ("{$escapedBind}" !== "") {
    if ("{$vendor}".includes("fiberhome")) {
        declare(pppPath + ".{$fhWan['port_bind_param']}", {value: now}, {value: "{$escapedBind}"});
    } else if ("{$vendor}".includes("huawei")) {
        declare(pppPath + ".{$hwWan['port_bind_alias_param']}", {value: now}, {value: "{$escapedBind}"});
        declare(pppPath + ".{$hwWan['port_bind_param']}", {value: now}, {value: "{$escapedBind}"});
    } else if ("{$vendor}".includes("zte")) {
        declare(pppPath + ".{$zteWan['port_bind_alias_param']}", {value: now}, {value: "{$escapedBind}"});
        declare(pppPath + ".{$zteWan['port_bind_param']}", {value: now}, {value: "{$escapedBind}"});
        let bindings = declare("InternetGatewayDevice.X_ZTE-COM_PortBinding.*", {path: 1});
        let bindIdx = 1;
        for (let b of bindings) {
            let bIdx = parseInt(b.path.split(".").pop());
            if (bIdx >= bindIdx) bindIdx = bIdx + 1;
        }
        let bindPath = "InternetGatewayDevice.X_ZTE-COM_PortBinding." + bindIdx;
        declare(bindPath, {path: 1}, {path: 1});
        declare(bindPath + ".WANInterface", {value: now}, {value: pppPath});
        declare(bindPath + ".LANInterface", {value: now}, {value: "{$escapedBind}"});
    }
}

{$credScript}
{$staticScript}
JS;

        $cleanUuid = preg_replace('/[^a-zA-Z0-9_-]/', '_', $realDeviceId);
        $provName = "temp_add_wan_" . $cleanUuid;
        $this->driver->upsertProvision($provName, $script);

        $expected = [
            'username' => $username,
            'vlan_id' => $vlanId,
            "{$fullPath}.Enable" => true,
        ];
        if (!empty($username) && $mode === 'pppoe_route') {
            $expected["{$fullPath}.Username"] = (string)($data['username'] ?? '');
        }
        if ($vlanEnabled && $vlanId > 0) {
            if ($isFiberHome) {
                $expected["{$fullPath}.VLANID"] = (int)$vlanId;
            } elseif ($isHuawei) {
                $expected["{$fullPath}.{$hwWan['vlan_param']}"] = (int)$vlanId;
            } elseif ($isZte) {
                $expected["{$fullPath}.{$zteWan['vlan_param']}"] = (int)$vlanId;
            }
        }

        return $this->getVerificationEngine()->executeWithVerification(
            deviceId: $realDeviceId,
            taskType: 'wan_create',
            expectedChanges: $expected,
            writeCallback: function () use ($realDeviceId, $needsNewWd, $targetWdIdx, $connObj, $parameterValues, $provName) {
                // 1. Dispatch TR-069 AddObject if a new WANConnectionDevice container is required
                if ($needsNewWd) {
                    try {
                        $this->driver->addObject($realDeviceId, 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice');
                    } catch (\Throwable $e) {
                        \Log::warning("AcsWanManagerService: addObject WANConnectionDevice warning: " . $e->getMessage());
                    }
                }

                // 2. Dispatch TR-069 AddObject for connection object (WANPPPConnection or WANIPConnection)
                try {
                    $this->driver->addObject($realDeviceId, "InternetGatewayDevice.WANDevice.1.WANConnectionDevice.{$targetWdIdx}.{$connObj}");
                } catch (\Throwable $e) {
                    \Log::warning("AcsWanManagerService: addObject {$connObj} warning: " . $e->getMessage());
                }

                // 3. Dispatch setParameterValues for immediate hardware application
                try {
                    $this->driver->setParameterValues($realDeviceId, $parameterValues);
                } catch (\Throwable $e) {
                    \Log::warning("AcsWanManagerService: setParameterValues warning: " . $e->getMessage());
                }

                // 4. Dispatch provision task for declarative persistence
                $dispatched = $this->driver->addProvisionTask($realDeviceId, $provName);

                // 5. Trigger instant connection request
                try {
                    $this->driver->summonDeviceResult($realDeviceId);
                } catch (\Throwable) {}

                $err = $dispatched ? null : (method_exists($this->driver, 'getLastError') ? $this->driver->getLastError() : null);
                return [
                    'success' => $dispatched,
                    'message' => $dispatched
                        ? 'Task pembuatan WAN berhasil dikirim ke GenieACS.'
                        : ('Gagal mengirim task ke GenieACS' . ($err ? ': ' . $err : '.')),
                ];
            },
            userId: $userId,
            refreshPath: 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice',
            autoVerifyImmediately: false
        );
    }

    /**
     * Update an existing WAN Connection.
     */
    public function updateWanConnection(string $deviceId, string $fullPath, array $data, ?int $userId = null): array
    {
        $realDeviceId = $this->driver->resolveDeviceId($deviceId);
        $params = $this->driver->getDeviceParameters($realDeviceId);
        $vendor = $this->detectVendor($realDeviceId, $params);

        $isFiberHome = str_contains($vendor, 'fiberhome');
        $isZte = str_contains($vendor, 'zte');
        $isHuawei = str_contains($vendor, 'huawei');

        // SSOT: vendor WAN leaf names come from VendorCapabilityCatalog (currently wired for ZTE, Huawei & FiberHome).
        $zteWan = VendorCapabilityCatalog::wanParams('zte');
        $hwWan = VendorCapabilityCatalog::wanParams('huawei');
        $fhWan = VendorCapabilityCatalog::wanParams('fiberhome');

        $pathParts = explode('.', $fullPath);
        array_pop($pathParts);
        array_pop($pathParts);
        $parentPath = implode('.', $pathParts);

        $mode = $data['mode'] ?? 'pppoe_route';
        $vlanEnabled = (bool)($data['vlan_enabled'] ?? true);
        $vlanId = $vlanEnabled ? (int)($data['vlan_id'] ?? 200) : 0;
        $serviceVal = $data['service_list'] ?? ($isFiberHome ? 'TR069,INTERNET' : 'INTERNET');
        $bindString = $this->buildBindString($data);

        $isPppoeMode = ($mode === 'pppoe_route');
        $isSlotIp = str_contains($fullPath, 'WANIPConnection');

        // CASE 1: Migrating WANIPConnection slot to PPPoE Dial-up via safe provision
        if ($isPppoeMode && $isSlotIp) {
            $username = addslashes((string)($data['username'] ?? ''));
            $password = addslashes((string)($data['password'] ?? ''));
            $connType = $isFiberHome ? "PPPoE_Routed" : "IP_Routed";
            $escapedBind = addslashes($bindString);
            $vlanEnabledStr = ($vlanEnabled && $vlanId > 0) ? 'true' : 'false';

            $targetPppPath = $parentPath . '.WANPPPConnection.1';

            $script = <<<JS
const now = Date.now();
declare("{$fullPath}.Enable", {value: now}, {value: false});

let pppPath = "{$targetPppPath}";
declare(pppPath, {path: 1}, {path: 1});
declare(pppPath + ".Enable", {value: now}, {value: true});
declare(pppPath + ".ConnectionType", {value: now}, {value: "{$connType}"});
declare(pppPath + ".NATEnabled", {value: now}, {value: true});
declare(pppPath + ".Name", {value: now}, {value: "1_INTERNET_R_VID_{$vlanId}"});
declare(pppPath + ".Username", {value: now}, {value: "{$username}"});
if ("{$password}" !== "") {
    declare(pppPath + ".Password", {value: now}, {value: "{$password}"});
}

let brandDecl = declare("DeviceID.Manufacturer", {value: 1});
let brand = (brandDecl.value !== undefined) ? brandDecl.value[0] : "";
let modelDecl = declare("DeviceID.ProductClass", {value: 1});
let model = (modelDecl.value !== undefined) ? modelDecl.value[0] : "";
let snDecl = declare("DeviceID.SerialNumber", {value: 1});
let sn = (snDecl.value !== undefined) ? snDecl.value[0] : "";

let isZte = ("{$vendor}".includes("zte") || brand.indexOf("ZTE") !== -1 || brand.indexOf("ZICG") !== -1 || sn.indexOf("ZTEG") !== -1 || sn.indexOf("ZICG") !== -1 || model.indexOf("F6") !== -1 || model.indexOf("ZXHN") !== -1);
let isHuawei = ("{$vendor}".includes("huawei") || brand.indexOf("Huawei") !== -1 || brand.indexOf("EchoLife") !== -1 || brand.indexOf("EcomTech") !== -1 || sn.indexOf("HWTC") !== -1 || model.indexOf("HG8") !== -1 || model.indexOf("EG8") !== -1);
let isFiberHome = ("{$vendor}".includes("fiberhome") || brand.indexOf("FiberHome") !== -1 || sn.indexOf("FHTT") !== -1 || model.indexOf("AN5506") !== -1 || model.indexOf("HG6") !== -1);

if ({$vlanEnabledStr} && {$vlanId} > 0) {
    if (isFiberHome) {
        declare(pppPath + ".{$fhWan['vlan_enable_write_param']}", {value: now}, {value: true});
        declare(pppPath + ".{$fhWan['vlan_write_param']}", {value: now}, {value: {$vlanId}});
    } else if (isHuawei) {
        declare("{$parentPath}.WANEthernetLinkConfig.{$hwWan['vlan_param']}", {value: now}, {value: {$vlanId}});
        declare("{$parentPath}.WANEthernetLinkConfig.Mode", {value: now}, {value: 2});
        declare(pppPath + ".{$hwWan['vlan_param']}", {value: now}, {value: {$vlanId}});
    } else if (isZte) {
        declare(pppPath + ".{$zteWan['vlan_param']}", {value: now}, {value: {$vlanId}});
        declare(pppPath + ".{$zteWan['vlan_enable_param']}", {value: now}, {value: 1});
        declare("{$parentPath}.{$zteWan['vlan_param']}", {value: now}, {value: {$vlanId}});
    } else {
        declare(pppPath + ".VLANEnable", {value: now}, {value: true});
        declare(pppPath + ".VLANID", {value: now}, {value: {$vlanId}});
    }
} else {
    if (isFiberHome) {
        declare(pppPath + ".{$fhWan['vlan_enable_write_param']}", {value: now}, {value: false});
        declare(pppPath + ".{$fhWan['vlan_write_param']}", {value: now}, {value: 0});
    }
}
JS;

            $cleanUuid = preg_replace('/[^a-zA-Z0-9_-]/', '_', $realDeviceId);
            $provName = "temp_mig_wan_" . $cleanUuid;
            $this->driver->upsertProvision($provName, $script);

            return $this->getVerificationEngine()->executeWithVerification(
                deviceId: $realDeviceId,
                taskType: 'wan_migrate_pppoe',
                expectedChanges: [
                    'target_ppp' => $targetPppPath,
                    'username' => $username,
                    'vlan_id' => $vlanId,
                ],
                writeCallback: function () use ($realDeviceId, $provName, $parentPath) {
                    try {
                        $this->driver->addObject($realDeviceId, "{$parentPath}.WANPPPConnection");
                    } catch (\Throwable) {}

                    $dispatched = $this->driver->addProvisionTask($realDeviceId, $provName);

                    try {
                        $this->driver->summonDeviceResult($realDeviceId);
                    } catch (\Throwable) {}

                    $err = $dispatched ? null : (method_exists($this->driver, 'getLastError') ? $this->driver->getLastError() : null);
                    return [
                        'success' => $dispatched,
                        'message' => $dispatched
                            ? 'Task migrasi ke PPPoE berhasil dikirim ke antrean GenieACS.'
                            : ('Gagal mengirim migrasi ke GenieACS' . ($err ? ': ' . $err : '.')),
                    ];
                },
                userId: $userId,
                refreshPath: $parentPath,
                autoVerifyImmediately: false
            );
        }

        // CASE 2: Parameter set via setParameterValues
        $parameters = [];
        $parameters["{$fullPath}.Enable"] = true;

        if ($isPppoeMode) {
            $parameters["{$fullPath}.ConnectionType"] = $isFiberHome ? "PPPoE_Routed" : "IP_Routed";
        } elseif ($mode === 'bridge_ppp') {
            $parameters["{$fullPath}.ConnectionType"] = "PPPoE_Bridged";
        } elseif ($mode === 'bridge_ip') {
            $parameters["{$fullPath}.ConnectionType"] = "IP_Bridged";
        } elseif ($mode === 'dhcp_route' || $mode === 'static_route') {
            $parameters["{$fullPath}.ConnectionType"] = "IP_Routed";
        }

        if (!empty($data['username'])) {
            $parameters["{$fullPath}.Username"] = trim((string)$data['username']);
        }
        if (!empty($data['password'])) {
            $parameters["{$fullPath}.Password"] = (string)$data['password'];
        }

        $isBridge = in_array($mode, ['bridge_ppp', 'bridge_ip']);
        $parameters["{$fullPath}.NATEnabled"] = $isBridge ? false : (bool)($data['nat_enabled'] ?? true);

        if (!empty($serviceVal)) {
            if ($isFiberHome) {
                $parameters["{$fullPath}.{$fhWan['service_list_param']}"] = $serviceVal;
            } elseif ($isZte) {
                $parameters["{$fullPath}.{$zteWan['service_list_param']}"] = $serviceVal;
            } elseif ($isHuawei) {
                $parameters["{$fullPath}.{$hwWan['service_list_alias_param']}"] = $serviceVal;
            }
        }

        // Port Binding
        if (!empty($bindString)) {
            if ($isFiberHome) {
                $parameters["{$fullPath}.{$fhWan['port_bind_param']}"] = $bindString;
            } elseif ($isHuawei) {
                $parameters["{$fullPath}.{$hwWan['port_bind_alias_param']}"] = $bindString;
                $parameters["{$fullPath}.{$hwWan['port_bind_param']}"] = $bindString;
            } elseif ($isZte) {
                $parameters["{$fullPath}.{$zteWan['port_bind_alias_param']}"] = $bindString;
                $parameters["{$fullPath}.{$zteWan['port_bind_param']}"] = $bindString;
            }
        }

        // VLAN Handling
        if ($vlanEnabled && $vlanId > 0) {
            if ($isHuawei) {
                $parameters["{$parentPath}.WANEthernetLinkConfig.{$hwWan['vlan_param']}"] = $vlanId;
                $parameters["{$parentPath}.WANEthernetLinkConfig.Mode"] = 2;
                $parameters["{$fullPath}.{$hwWan['vlan_param']}"] = $vlanId;
            } elseif ($isZte) {
                $parameters["{$fullPath}.{$zteWan['vlan_param']}"] = $vlanId;
                $parameters["{$fullPath}.{$zteWan['vlan_enable_param']}"] = 1;
                if ($this->pathExistsInTree($params, "{$parentPath}.{$zteWan['vlan_param']}")) {
                    $parameters["{$parentPath}.{$zteWan['vlan_param']}"] = $vlanId;
                }
            } elseif ($isFiberHome) {
                $parameters["{$fullPath}.{$fhWan['vlan_enable_write_param']}"] = true;
                $parameters["{$fullPath}.{$fhWan['vlan_write_param']}"] = $vlanId;
                if ($this->pathExistsInTree($params, "{$parentPath}.X_FH_WANGponLinkConfig.{$fhWan['vlan_param']}")) {
                    $parameters["{$parentPath}.X_FH_WANGponLinkConfig.{$fhWan['vlan_param']}"] = $vlanId;
                    $parameters["{$parentPath}.X_FH_WANGponLinkConfig.{$fhWan['vlan_write_param']}"] = $vlanId;
                    $parameters["{$parentPath}.X_FH_WANGponLinkConfig.Mode"] = 1;
                }
            } else {
                if ($this->pathExistsInTree($params, "{$parentPath}.WANEthernetLinkConfig.{$hwWan['vlan_param']}")) {
                    $parameters["{$parentPath}.WANEthernetLinkConfig.{$hwWan['vlan_param']}"] = $vlanId;
                    $parameters["{$parentPath}.WANEthernetLinkConfig.Mode"] = 2;
                } elseif ($this->pathExistsInTree($params, "{$fullPath}.{$zteWan['vlan_param']}")) {
                    $parameters["{$fullPath}.{$zteWan['vlan_param']}"] = $vlanId;
                    $parameters["{$fullPath}.{$zteWan['vlan_enable_param']}"] = 1;
                } elseif ($this->pathExistsInTree($params, "{$parentPath}.X_FH_WANGponLinkConfig.{$fhWan['vlan_param']}")) {
                    $parameters["{$parentPath}.X_FH_WANGponLinkConfig.{$fhWan['vlan_param']}"] = $vlanId;
                } elseif ($this->pathExistsInTree($params, "{$fullPath}.VLANID")) {
                    $parameters["{$fullPath}.VLANID"] = $vlanId;
                } elseif ($this->pathExistsInTree($params, "{$parentPath}.VLANID")) {
                    $parameters["{$parentPath}.VLANID"] = $vlanId;
                }
            }
        } else {
            if ($isHuawei) {
                $parameters["{$parentPath}.WANEthernetLinkConfig.{$hwWan['vlan_param']}"] = 0;
                $parameters["{$parentPath}.WANEthernetLinkConfig.Mode"] = 1;
                $parameters["{$fullPath}.{$hwWan['vlan_param']}"] = 0;
            } elseif ($isZte) {
                $parameters["{$fullPath}.{$zteWan['vlan_enable_param']}"] = 0;
                $parameters["{$fullPath}.{$zteWan['vlan_param']}"] = 0;
                if ($this->pathExistsInTree($params, "{$parentPath}.{$zteWan['vlan_param']}")) {
                    $parameters["{$parentPath}.{$zteWan['vlan_param']}"] = 0;
                }
            } elseif ($isFiberHome) {
                $parameters["{$fullPath}.{$fhWan['vlan_enable_write_param']}"] = false;
                $parameters["{$fullPath}.{$fhWan['vlan_write_param']}"] = 0;
                if ($this->pathExistsInTree($params, "{$parentPath}.X_FH_WANGponLinkConfig.{$fhWan['vlan_param']}")) {
                    $parameters["{$parentPath}.X_FH_WANGponLinkConfig.{$fhWan['vlan_param']}"] = 0;
                    $parameters["{$parentPath}.X_FH_WANGponLinkConfig.{$fhWan['vlan_write_param']}"] = 0;
                }
            }
        }

        $expectedParams = [];
        if (!empty($data['username'])) {
            $expectedParams["{$fullPath}.Username"] = trim((string)$data['username']);
        }
        if ($vlanEnabled && $vlanId > 0) {
            if ($isHuawei) {
                $expectedParams["{$parentPath}.WANEthernetLinkConfig.{$hwWan['vlan_param']}"] = $vlanId;
            } elseif ($isZte) {
                $expectedParams["{$fullPath}.{$zteWan['vlan_param']}"] = $vlanId;
            } elseif ($isFiberHome) {
                $expectedParams["{$fullPath}.{$fhWan['vlan_write_param']}"] = $vlanId;
            }
        }

        return $this->getVerificationEngine()->executeWithVerification(
            deviceId: $realDeviceId,
            taskType: 'wan_update',
            expectedChanges: $expectedParams,
            writeCallback: function () use ($realDeviceId, $parameters) {
                $success = $this->driver->setParameterValues($realDeviceId, $parameters);
                return [
                    'success' => $success,
                    'message' => $success ? 'Perubahan WAN berhasil dikirim ke perangkat.' : 'Gagal mengirim konfigurasi ke GenieACS.',
                ];
            },
            userId: $userId,
            refreshPath: $fullPath,
            autoVerifyImmediately: true
        );
    }

    /**
     * Delete a WAN Connection.
     */
    public function deleteWanConnection(string $deviceId, string $fullPath, ?int $userId = null): array
    {
        $realDeviceId = $this->driver->resolveDeviceId($deviceId);

        return $this->getVerificationEngine()->executeWithVerification(
            deviceId: $realDeviceId,
            taskType: 'wan_delete',
            expectedChanges: [],
            writeCallback: function () use ($realDeviceId, $fullPath) {
                $cleanUuid = preg_replace('/[^a-zA-Z0-9_-]/', '_', $realDeviceId);
                $provName = "temp_del_wan_" . $cleanUuid;
                $script = <<<JS
const now = Date.now();
declare("{$fullPath}.Enable", {value: now}, {value: false});
declare("{$fullPath}", null, {path: 0});
JS;
                $this->driver->upsertProvision($provName, $script);
                $dispatched = $this->driver->addProvisionTask($realDeviceId, $provName);
                $err = $dispatched ? null : (method_exists($this->driver, 'getLastError') ? $this->driver->getLastError() : null);

                try {
                    $this->driver->deleteObject($realDeviceId, $fullPath);
                } catch (\Throwable) {}

                return [
                    'success' => $dispatched,
                    'message' => $dispatched
                        ? 'Perintah hapus WAN berhasil dikirim ke GenieACS.'
                        : ('Gagal mengirim perintah hapus ke GenieACS' . ($err ? ': ' . $err : '.')),
                ];
            },
            userId: $userId,
            refreshPath: 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice',
            autoVerifyImmediately: false
        );
    }

    /**
     * Build standard LAN and WLAN binding string.
     */
    public function buildBindString(array $data): string
    {
        if (!empty($data['custom_binding'])) {
            return trim($data['custom_binding']);
        }

        $paths = [];
        $lans = (array)($data['bind_lan'] ?? [1, 2, 3, 4]);
        sort($lans);
        foreach ($lans as $l) {
            if ($l) $paths[] = "InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.{$l}";
        }

        $wlans = (array)($data['bind_wlan'] ?? [1, 5]);
        sort($wlans);
        foreach ($wlans as $w) {
            if ($w) $paths[] = "InternetGatewayDevice.LANDevice.1.WLANConfiguration.{$w}";
        }

        return implode(',', $paths);
    }
}
