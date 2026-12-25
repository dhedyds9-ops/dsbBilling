<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\Adapters\Monitoring\GenieACSDriver;

class GenieAcsSetupDefault extends Command
{
    protected $signature = 'genieacs:setup-default {--with-remote-wan : Include remote WAN ACL rules in default provision (FiberHome/Huawei/ZTE)}';
    protected $description = 'Setup complete multi-vendor Virtual Parameters, Provisions, and Presets for dsBilling in GenieACS';

    public function handle(GenieACSDriver $driver): int
    {
        $this->info('Starting GenieACS Setup for dsBilling (Multi-Vendor + GACS-Multi)...');

        $failures = 0;

        $this->info('Pushing Virtual Parameters...');
        foreach ($this->virtualParameters() as $name => $script) {
            $this->line(" - Uploading VP: {$name}");
            if (!$driver->upsertVirtualParameter($name, $script)) {
                $this->error("   Failed to upload Virtual Parameter: {$name}");
                $failures++;
            }
        }

        $this->info('Pushing Provisions...');
        $withRemoteWan = (bool) $this->option('with-remote-wan');
        foreach ($this->provisions($withRemoteWan) as $name => $script) {
            $this->line(" - Uploading Provision: {$name}");
            if ($driver->upsertProvision($name, $script)) {
                $this->info("   Provision {$name} successfully uploaded.");
            } else {
                $this->error("   Failed to upload provision {$name}.");
                $failures++;
            }
        }

        $this->info('Pushing Presets to GenieACS...');
        foreach ($this->presets() as $name => $presetData) {
            $this->line(" - Uploading Preset: {$name}");
            if ($driver->upsertPreset($name, $presetData)) {
                $this->info("   Preset {$name} successfully deployed.");
            } else {
                $this->warn("   Failed to auto-create preset {$name} via API.");
                $failures++;
            }
        }

        $this->info('');
        $this->info('Setup Complete!');
        $this->line('================================================');
        $this->line('Deployed Virtual Parameters : ' . count($this->virtualParameters()));
        $this->line('Deployed Provisions         : ' . count($this->provisions($withRemoteWan)));
        $this->line('Deployed Presets            : ' . count($this->presets()));
        $this->line('================================================');

        return $failures === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Complete Virtual Parameters merged from dsBilling and geacs-multi (multi-vendor).
     *
     * @return array<string, string>
     */
    public function virtualParameters(): array
    {
        return [
            'RXPower' => <<<'JS'
// 1. Deteksi anomali penamaan terbalik ZTE F609/F660 (Rx terisi Tx, Tx terisi Rx)
let zteRx = declare("InternetGatewayDevice.WANDevice.*.WANPONInterfaceConfig.*.X_ZTE-COM_RxPower", {value: 1});
let zteTx = declare("InternetGatewayDevice.WANDevice.*.WANPONInterfaceConfig.*.X_ZTE-COM_TxPower", {value: 1});
let zRxVal = null;
let zTxVal = null;
for (let item of zteRx) {
    if (item.value && item.value[0] !== undefined && item.value[0] !== null && item.value[0] !== "") { zRxVal = item.value[0]; break; }
}
for (let item of zteTx) {
    if (item.value && item.value[0] !== undefined && item.value[0] !== null && item.value[0] !== "") { zTxVal = item.value[0]; break; }
}
if (zRxVal !== null && zTxVal !== null) {
    let rNum = parseFloat(zRxVal);
    let tNum = parseFloat(zTxVal);
    if (!isNaN(rNum) && !isNaN(tNum) && rNum > 0.0 && rNum <= 6.0 && tNum <= -6.0) {
        return {writable: false, value: [String(zTxVal), "xsd:string"]};
    }
}

// 2. Vendor dengan nilai raw uW (positif -> konversi ke dBm)
let rawUwPaths = [
    "InternetGatewayDevice.WANDevice.*.X_ZTE-COM_WANPONInterfaceConfig.RXPower",
    "InternetGatewayDevice.WANDevice.*.X_CMCC_EponInterfaceConfig.RXPower",
    "InternetGatewayDevice.WANDevice.*.X_CMCC_GponInterfaceConfig.RXPower",
    "InternetGatewayDevice.WANDevice.*.X_CT-COM_EponInterfaceConfig.RXPower",
    "InternetGatewayDevice.WANDevice.*.X_CT-COM_GponInterfaceConfig.RXPower",
    "InternetGatewayDevice.WANDevice.*.X_CU_WANEPONInterfaceConfig.OpticalTransceiver.RXPower",
    "InternetGatewayDevice.WANDevice.*.X_CU_WANGPONInterfaceConfig.OpticalTransceiver.RXPower"
];
for (let p of rawUwPaths) {
    let d = declare(p, {value: 1});
    for (let item of d) {
        if (item.value && item.value[0] !== undefined && item.value[0] !== null && item.value[0] !== "") {
            let num = parseFloat(item.value[0]);
            if (!isNaN(num)) {
                if (num < 0) {
                    return {writable: false, value: [String(item.value[0]), "xsd:string"]};
                }
                if (num > 0) {
                    let db = 30 + (Math.log10(num * Math.pow(10, -7)) * 10);
                    let rounded = Math.ceil(db * 100) / 100;
                    return {writable: false, value: [String(rounded), "xsd:string"]};
                }
            }
        }
    }
}

// 3. Direct dBm / standard paths (Huawei, FiberHome, ZTE, Nokia, TR-181)
let directPaths = [
    "InternetGatewayDevice.WANDevice.*.WANPONInterfaceConfig.*.X_HW_RxPower",
    "InternetGatewayDevice.WANDevice.*.X_GponInterafceConfig.RXPower",
    "InternetGatewayDevice.WANDevice.*.X_GponInterfaceConfig.RXPower",
    "InternetGatewayDevice.WANDevice.*.X_HW_PONInterfaceConfig.RXPower",
    "InternetGatewayDevice.WANDevice.*.WANPONInterfaceConfig.*.X_FH_RxPower",
    "InternetGatewayDevice.WANDevice.*.X_FH_GponInterfaceConfig.RXPower",
    "InternetGatewayDevice.WANDevice.*.WANPONInterfaceConfig.*.X_ZTE-COM_RxPower",
    "InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANIPConnection.*.X_HW_RxPower",
    "InternetGatewayDevice.WANDevice.*.WANEponInterfaceConfig.*.RxPower",
    "InternetGatewayDevice.X_ALU_OntOpticalParam.RXPower",
    "Device.Optical.1.Transceiver.RxPower",
    "Device.Optical.Interface.1.RxPower"
];
for (let p of directPaths) {
    let d = declare(p, {value: 1});
    for (let item of d) {
        if (item.value && item.value[0] !== undefined && item.value[0] !== null && item.value[0] !== "") {
            return {writable: false, value: [String(item.value[0]), "xsd:string"]};
        }
    }
}
return null;
JS,
            'TXPower' => <<<'JS'
// 1. Deteksi anomali penamaan terbalik ZTE F609/F660 (Rx terisi Tx, Tx terisi Rx)
let zteRx = declare("InternetGatewayDevice.WANDevice.*.WANPONInterfaceConfig.*.X_ZTE-COM_RxPower", {value: 1});
let zteTx = declare("InternetGatewayDevice.WANDevice.*.WANPONInterfaceConfig.*.X_ZTE-COM_TxPower", {value: 1});
let zRxVal = null;
let zTxVal = null;
for (let item of zteRx) {
    if (item.value && item.value[0] !== undefined && item.value[0] !== null && item.value[0] !== "") { zRxVal = item.value[0]; break; }
}
for (let item of zteTx) {
    if (item.value && item.value[0] !== undefined && item.value[0] !== null && item.value[0] !== "") { zTxVal = item.value[0]; break; }
}
if (zRxVal !== null && zTxVal !== null) {
    let rNum = parseFloat(zRxVal);
    let tNum = parseFloat(zTxVal);
    if (!isNaN(rNum) && !isNaN(tNum) && rNum > 0.0 && rNum <= 6.0 && tNum <= -6.0) {
        return {writable: false, value: [String(zRxVal), "xsd:string"]};
    }
}

// 2. Vendor dengan nilai raw uW (> 50 dianggap uW, <= 50 sudah dBm)
let rawUwPaths = [
    "InternetGatewayDevice.WANDevice.*.X_ZTE-COM_WANPONInterfaceConfig.TXPower",
    "InternetGatewayDevice.WANDevice.*.X_CMCC_EponInterfaceConfig.TXPower",
    "InternetGatewayDevice.WANDevice.*.X_CMCC_GponInterfaceConfig.TXPower",
    "InternetGatewayDevice.WANDevice.*.X_CT-COM_EponInterfaceConfig.TXPower",
    "InternetGatewayDevice.WANDevice.*.X_CT-COM_GponInterfaceConfig.TXPower",
    "InternetGatewayDevice.WANDevice.*.X_CU_WANEPONInterfaceConfig.OpticalTransceiver.TXPower",
    "InternetGatewayDevice.WANDevice.*.X_CU_WANGPONInterfaceConfig.OpticalTransceiver.TXPower"
];
for (let p of rawUwPaths) {
    let d = declare(p, {value: 1});
    for (let item of d) {
        if (item.value && item.value[0] !== undefined && item.value[0] !== null && item.value[0] !== "") {
            let num = parseFloat(item.value[0]);
            if (!isNaN(num)) {
                if (num > 50) {
                    let db = 30 + (Math.log10(num * Math.pow(10, -7)) * 10);
                    let rounded = Math.ceil(db * 100) / 100;
                    return {writable: false, value: [String(rounded), "xsd:string"]};
                }
                return {writable: false, value: [String(item.value[0]), "xsd:string"]};
            }
        }
    }
}

// 3. Direct dBm / standard paths
let directPaths = [
    "InternetGatewayDevice.WANDevice.*.WANPONInterfaceConfig.*.X_HW_TxPower",
    "InternetGatewayDevice.WANDevice.*.X_GponInterafceConfig.TXPower",
    "InternetGatewayDevice.WANDevice.*.X_GponInterfaceConfig.TXPower",
    "InternetGatewayDevice.WANDevice.*.X_HW_PONInterfaceConfig.TXPower",
    "InternetGatewayDevice.WANDevice.*.WANPONInterfaceConfig.*.X_FH_TxPower",
    "InternetGatewayDevice.WANDevice.*.X_FH_GponInterfaceConfig.TXPower",
    "InternetGatewayDevice.WANDevice.*.WANPONInterfaceConfig.*.X_ZTE-COM_TxPower",
    "InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANIPConnection.*.X_HW_TxPower",
    "InternetGatewayDevice.WANDevice.*.WANEponInterfaceConfig.*.TxPower",
    "InternetGatewayDevice.X_ALU_OntOpticalParam.TXPower",
    "Device.Optical.1.Transceiver.TxPower",
    "Device.Optical.Interface.1.TxPower"
];
for (let p of directPaths) {
    let d = declare(p, {value: 1});
    for (let item of d) {
        if (item.value && item.value[0] !== undefined && item.value[0] !== null && item.value[0] !== "") {
            return {writable: false, value: [String(item.value[0]), "xsd:string"]};
        }
    }
}
return null;
JS,
            'pppoeUsername' => <<<'JS'
if (typeof args !== "undefined" && args[1] && args[1].value && args[1].value[0] !== undefined) {
    let user = String(args[1].value[0]);
    declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANPPPConnection.*.Username", null, {value: user});
    declare("Device.PPP.Interface.*.Username", null, {value: user});
    return {writable: true, value: [user, "xsd:string"]};
}

let paths = [
    "InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.Username",
    "InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.2.Username",
    "InternetGatewayDevice.WANDevice.1.WANConnectionDevice.2.WANPPPConnection.1.Username",
    "InternetGatewayDevice.WANDevice.1.WANConnectionDevice.2.WANPPPConnection.2.Username",
    "InternetGatewayDevice.WANDevice.1.WANConnectionDevice.3.WANPPPConnection.1.Username",
    "InternetGatewayDevice.WANDevice.1.WANConnectionDevice.4.WANPPPConnection.1.Username",
    "InternetGatewayDevice.WANDevice.1.WANConnectionDevice.5.WANPPPConnection.1.Username",
    "InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANPPPConnection.*.Username",
    "Device.PPP.Interface.1.Username",
    "Device.PPP.Interface.2.Username",
    "Device.PPP.Interface.*.Username",
    "Device.IP.Interface.*.X_WANPPPConnection.Username"
];
for (let p of paths) {
    let d = declare(p, {value: 1});
    for (let item of d) {
        if (item.value && item.value[0] && String(item.value[0]).trim() !== "") {
            return {writable: true, value: [String(item.value[0]).trim(), "xsd:string"]};
        }
    }
}
return null;
JS,
            'pppoeUsername2' => <<<'JS'
let result = "";
if (typeof args !== "undefined" && args[1] && "value" in args[1] && args[1].value && args[1].value[0]) {
    result = String(args[1].value[0]).trim();
}
if (result === "") {
    let keys = [
        "InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.Username",
        "InternetGatewayDevice.WANDevice.*.WANConnectionDevice.1.WANPPPConnection.2.Username",
        "InternetGatewayDevice.WANDevice.1.WANConnectionDevice.2.WANPPPConnection.1.Username",
        "InternetGatewayDevice.WANDevice.1.WANConnectionDevice.2.WANPPPConnection.2.Username",
        "InternetGatewayDevice.WANDevice.1.WANConnectionDevice.3.WANPPPConnection.1.Username",
        "InternetGatewayDevice.WANDevice.1.WANConnectionDevice.3.WANPPPConnection.2.Username",
        "InternetGatewayDevice.WANDevice.1.WANConnectionDevice.4.WANPPPConnection.1.Username",
        "InternetGatewayDevice.WANDevice.1.WANConnectionDevice.4.WANPPPConnection.2.Username",
        "InternetGatewayDevice.WANDevice.1.WANConnectionDevice.5.WANPPPConnection.1.Username",
        "InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANPPPConnection.*.Username"
    ];
    for (let key of keys) {
        if (key.includes("WANPPPConnection.1.Username")) {
            let connTypeKey = key.replace("Username", "ConnectionType");
            let connType = declare(connTypeKey, {value: 1});
            if (connType && connType.size && connType.value && connType.value[0] === "PPPoE_Bridged") {
                continue;
            }
        }
        let d = declare(key, {value: 1});
        for (let item of d) {
            if (item.value && item.value[0] && String(item.value[0]).trim() !== "") {
                return {writable: false, value: [String(item.value[0]).trim(), "xsd:string"]};
            }
        }
    }
}
return {writable: false, value: [result, "xsd:string"]};
JS,
            'pppoePassword' => <<<'JS'
if (typeof args !== "undefined" && args[1] && args[1].value && args[1].value[0] !== undefined) {
    let pw = String(args[1].value[0]);
    declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANPPPConnection.*.Password", null, {value: pw});
    declare("Device.PPP.Interface.*.Password", null, {value: pw});
    return {writable: true, value: [pw, "xsd:string"]};
}

let paths = [
    "InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.Password",
    "InternetGatewayDevice.WANDevice.1.WANConnectionDevice.2.WANPPPConnection.1.Password",
    "InternetGatewayDevice.WANDevice.1.WANConnectionDevice.3.WANPPPConnection.1.Password",
    "InternetGatewayDevice.WANDevice.1.WANConnectionDevice.4.WANPPPConnection.1.Password",
    "InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANPPPConnection.*.Password",
    "Device.PPP.Interface.1.Password",
    "Device.PPP.Interface.2.Password",
    "Device.PPP.Interface.*.Password"
];
for (let p of paths) {
    let d = declare(p, {value: 1});
    for (let item of d) {
        if (item.value && item.value[0] && String(item.value[0]).trim() !== "") {
            return {writable: true, value: [String(item.value[0]).trim(), "xsd:string"]};
        }
    }
}
return null;
JS,
            'pppoeMac' => <<<'JS'
let paths = [
    "InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.MACAddress",
    "InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.2.MACAddress",
    "InternetGatewayDevice.WANDevice.1.WANConnectionDevice.2.WANPPPConnection.1.MACAddress",
    "InternetGatewayDevice.WANDevice.1.WANConnectionDevice.2.WANPPPConnection.2.MACAddress",
    "InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANPPPConnection.*.MACAddress",
    "Device.WANDevice.*.WANConnectionDevice.*.WANPPPConnection.*.MACAddress",
    "InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANIPConnection.*.MACAddress"
];
for (let p of paths) {
    let d = declare(p, {value: 1});
    for (let item of d) {
        if (item.value && item.value[0]) {
            return {writable: false, value: [String(item.value[0]), "xsd:string"]};
        }
    }
}
return null;
JS,
            'pppoeIP' => <<<'JS'
let keys = [
    "InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.ExternalIPAddress",
    "InternetGatewayDevice.WANDevice.*.WANConnectionDevice.1.WANPPPConnection.2.ExternalIPAddress",
    "InternetGatewayDevice.WANDevice.1.WANConnectionDevice.2.WANPPPConnection.1.ExternalIPAddress",
    "InternetGatewayDevice.WANDevice.1.WANConnectionDevice.2.WANPPPConnection.2.ExternalIPAddress",
    "InternetGatewayDevice.WANDevice.1.WANConnectionDevice.3.WANPPPConnection.1.ExternalIPAddress",
    "InternetGatewayDevice.WANDevice.1.WANConnectionDevice.4.WANPPPConnection.1.ExternalIPAddress",
    "InternetGatewayDevice.WANDevice.1.WANConnectionDevice.5.WANPPPConnection.1.ExternalIPAddress",
    "InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANPPPConnection.*.ExternalIPAddress",
    "Device.WANDevice.*.WANConnectionDevice.*.WANPPPConnection.*.ExternalIPAddress",
    "Device.PPP.Interface.*.ExternalIPAddress",
    "Device.IP.Interface.1.IPv4Address.1.IPAddress"
];
for (let key of keys) {
    if (key.includes("WANPPPConnection.1.ExternalIPAddress")) {
        let connTypeKey = key.replace("ExternalIPAddress", "ConnectionType");
        let connType = declare(connTypeKey, {value: 1});
        if (connType && connType.size && connType.value && connType.value[0] === "bridge") {
            continue;
        }
    }
    let d = declare(key, {value: 1});
    for (let item of d) {
        if (item.value && item.value[0] && item.value[0] !== "0.0.0.0") {
            return {writable: false, value: [String(item.value[0]), "xsd:string"]};
        }
    }
}
return null;
JS,
            'IPTR069' => <<<'JS'
// 1. Ambil dari ConnectionRequestURL
let cr = declare("InternetGatewayDevice.ManagementServer.ConnectionRequestURL", {value: 1});
if (!cr || !cr.value || !cr.value[0]) {
    cr = declare("Device.ManagementServer.ConnectionRequestURL", {value: 1});
}
if (cr && cr.value && cr.value[0]) {
    let match = String(cr.value[0]).match(/https?:\/\/([^\/:]+)/i);
    if (match && match[1] && match[1] !== "0.0.0.0") {
        return {writable: false, value: [match[1], "xsd:string"]};
    }
}

// 2. Ambil dari WANIPConnection (skip bridge)
let keys = [
    "InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANIPConnection.1.ExternalIPAddress",
    "InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANIPConnection.2.ExternalIPAddress",
    "InternetGatewayDevice.WANDevice.1.WANConnectionDevice.2.WANIPConnection.1.ExternalIPAddress",
    "InternetGatewayDevice.WANDevice.1.WANConnectionDevice.3.WANIPConnection.1.ExternalIPAddress",
    "InternetGatewayDevice.WANDevice.1.WANConnectionDevice.4.WANIPConnection.1.ExternalIPAddress",
    "InternetGatewayDevice.WANDevice.1.WANConnectionDevice.5.WANIPConnection.1.ExternalIPAddress",
    "InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANIPConnection.*.ExternalIPAddress",
    "Device.IP.Interface.*.IPv4Address.*.IPAddress"
];
for (let key of keys) {
    if (key.includes("ExternalIPAddress")) {
        let connTypeKey = key.replace("ExternalIPAddress", "ConnectionType");
        let connType = declare(connTypeKey, {value: 1});
        if (connType && connType.size && connType.value && connType.value[0] === "bridge") {
            continue;
        }
    }
    let d = declare(key, {value: 1});
    for (let item of d) {
        if (item.value && item.value[0] && item.value[0] !== "0.0.0.0") {
            return {writable: false, value: [String(item.value[0]), "xsd:string"]};
        }
    }
}

// 3. Fallback ke IP inform socket
let devIp = declare("DeviceID.IP", {value: 1});
if (devIp && devIp.value && devIp.value[0] && devIp.value[0] !== "0.0.0.0") {
    return {writable: false, value: [String(devIp.value[0]), "xsd:string"]};
}
return null;
JS,
            'PonMac' => <<<'JS'
let m = "";
let mfgDecl = declare("DeviceID.Manufacturer", {value: 1});
let mfg = (mfgDecl && mfgDecl.value && mfgDecl.value[0]) ? String(mfgDecl.value[0]) : "";

let mac1 = declare("InternetGatewayDevice.DeviceInfo.X_CU_SerialNumber", {value: 1});
let mac2 = declare("InternetGatewayDevice.LANDevice.1.LANHostConfigManagement.MACAddress", {value: 1});
let mac3 = declare("InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.MACAddress", {value: 1});

let pick = (decl) => {
    if (!decl || !decl.size) return "";
    for (let p of decl) {
        if (p.value && p.value[0]) return String(p.value[0]);
    }
    return "";
};

if (mfg === "ZIONCOM") {
    m = pick(mac3);
}
if (!m) m = pick(mac1);
if (!m) m = pick(mac2);
if (!m) m = pick(mac3);

return m ? {writable: false, value: [m, "xsd:string"]} : null;
JS,
            'WlanPassword' => <<<'JS'
if (typeof args !== "undefined" && args[1] && args[1].value && args[1].value[0] !== undefined) {
    let pw = String(args[1].value[0]);
    declare("InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.PreSharedKey.1.KeyPassphrase", null, {value: pw});
    declare("InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.KeyPassphrase", null, {value: pw});
    return {writable: true, value: [pw, "xsd:string"]};
}

let paths = [
    "InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.PreSharedKey.1.KeyPassphrase",
    "InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.KeyPassphrase",
    "Device.WiFi.AccessPoint.1.Security.KeyPassphrase"
];
for (let p of paths) {
    let d = declare(p, {value: 1});
    if (d && d.size && d.value && d.value[0] !== undefined && d.value[0] !== "") {
        return {writable: true, value: [String(d.value[0]), "xsd:string"]};
    }
}
return null;
JS,
            'superAdmin' => <<<'JS'
let writePaths = [
    "InternetGatewayDevice.DeviceInfo.X_FH_Account.X_FH_WebUserInfo.WebSuperUsername",
    "InternetGatewayDevice.UserInterface.X_HW_WebUserInfo.2.UserName",
    "InternetGatewayDevice.UserInterface.X_ZTE-COM_WebUserInfo.AdminName",
    "InternetGatewayDevice.X_ZTE-COM_UserInterface.X_ZTE-COM_WebUserInfo.AdminName",
    "InternetGatewayDevice.X_CU_Function.Web.AdminName",
    "InternetGatewayDevice.DeviceInfo.X_CMCC_TeleComAccount.Username",
    "InternetGatewayDevice.DeviceInfo.X_CT-COM_TeleComAccount.Username",
    "InternetGatewayDevice.UserInterface.X_CT-COM_TeleComAccount.Username",
    "InternetGatewayDevice.X_Authentication.WebAccount.Username",
    "InternetGatewayDevice.User.1.Username"
];
if (typeof args !== "undefined" && args[1] && args[1].value && args[1].value[0] !== undefined) {
    let user = String(args[1].value[0]);
    for (let p of writePaths) {
        declare(p, null, {value: user});
    }
    return {writable: true, value: [user, "xsd:string"]};
}

for (let p of writePaths) {
    let d = declare(p, {value: 1});
    if (d && d.value && d.value[0]) {
        let val = String(d.value[0]).trim();
        if (val !== "" && val !== "%0|F?H@f!berh03e") {
            return {writable: true, value: [val, "xsd:string"]};
        }
    }
}
return null;
JS,
            'superPassword' => <<<'JS'
let paths = [
    "InternetGatewayDevice.X_CU_Function.Web.AdminPassword",
    "InternetGatewayDevice.X_Authentication.WebAccount.Password",
    "InternetGatewayDevice.UserInterface.X_HW_WebUserInfo.2.Password",
    "InternetGatewayDevice.DeviceInfo.X_CT-COM_TeleComAccount.Password",
    "InternetGatewayDevice.DeviceInfo.X_CMCC_TeleComAccount.Password",
    "InternetGatewayDevice.DeviceInfo.X_FH_Account.X_FH_WebUserInfo.WebSuperPassword",
    "InternetGatewayDevice.User.1.Password",
    "InternetGatewayDevice.UserInterface.X_ZTE-COM_WebUserInfo.AdminPassword",
    "InternetGatewayDevice.X_ZTE-COM_UserInterface.X_ZTE-COM_WebUserInfo.AdminPassword",
    "InternetGatewayDevice.UserInterface.Password"
];
if (typeof args !== "undefined" && args[1] && args[1].value && args[1].value[0] !== undefined) {
    let pass = String(args[1].value[0]);
    for (let p of paths) {
        declare(p, null, {value: pass});
    }
    return {writable: true, value: [pass, "xsd:string"]};
}

for (let p of paths) {
    let d = declare(p, {value: 1});
    if (d && d.size && d.value && d.value[0]) {
        let val = String(d.value[0]).trim();
        if (val !== "") {
            return {writable: true, value: [val, "xsd:string"]};
        }
    }
}
return null;
JS,
            'userAdmin' => <<<'JS'
let paths = [
    "InternetGatewayDevice.X_CU_Function.Web.UserName",
    "InternetGatewayDevice.UserInterface.X_ZTE-COM_WebUserInfo.UserName",
    "InternetGatewayDevice.UserInterface.X_HW_WebUserInfo.1.UserName",
    "InternetGatewayDevice.DeviceInfo.X_FH_Account.X_FH_WebUserInfo.WebUsername",
    "InternetGatewayDevice.User.2.Username",
    "InternetGatewayDevice.X_ZTE-COM_UserInterface.X_ZTE-COM_WebUserInfo.UserName"
];
if (typeof args !== "undefined" && args[1] && args[1].value && args[1].value[0] !== undefined) {
    let user = String(args[1].value[0]);
    for (let p of paths) {
        declare(p, null, {value: user});
    }
    return {writable: true, value: [user, "xsd:string"]};
}

for (let p of paths) {
    let d = declare(p, {value: 1});
    if (d && d.size && d.value && d.value[0]) {
        let val = String(d.value[0]).trim();
        if (val !== "") {
            return {writable: true, value: [val, "xsd:string"]};
        }
    }
}
return null;
JS,
            'userPassword' => <<<'JS'
let paths = [
    "InternetGatewayDevice.X_CU_Function.Web.UserPassword",
    "InternetGatewayDevice.UserInterface.X_ZTE-COM_WebUserInfo.UserPassword",
    "InternetGatewayDevice.UserInterface.X_HW_WebUserInfo.1.Password",
    "InternetGatewayDevice.DeviceInfo.X_FH_Account.X_FH_WebUserInfo.WebPassword",
    "InternetGatewayDevice.User.2.Password",
    "InternetGatewayDevice.X_ZTE-COM_UserInterface.X_ZTE-COM_WebUserInfo.UserPassword"
];
if (typeof args !== "undefined" && args[1] && args[1].value && args[1].value[0] !== undefined) {
    let pass = String(args[1].value[0]);
    for (let p of paths) {
        declare(p, null, {value: pass});
    }
    return {writable: true, value: [pass, "xsd:string"]};
}

for (let p of paths) {
    let d = declare(p, {value: 1});
    if (d && d.size && d.value && d.value[0]) {
        let val = String(d.value[0]).trim();
        if (val !== "") {
            return {writable: true, value: [val, "xsd:string"]};
        }
    }
}
return null;
JS,
            'gponSN' => <<<'JS'
let paths = [
    "InternetGatewayDevice.DeviceInfo.X_HW_SerialNumber",
    "Device.DeviceInfo.X_HW_SerialNumber",
    "InternetGatewayDevice.DeviceInfo.X_HW_GponSN",
    "InternetGatewayDevice.WANDevice.*.WANPONInterfaceConfig.*.X_HW_SerialNumber",
    "InternetGatewayDevice.WANDevice.*.X_HW_PONInterfaceConfig.SerialNumber"
];
for (let p of paths) {
    let d = declare(p, {value: 1});
    for (let item of d) {
        if (item.value && item.value[0]) {
            return {writable: false, value: [String(item.value[0]), "xsd:string"]};
        }
    }
}
return null;
JS,
            'getSerialNumber' => <<<'JS'
let hexToText = (hex) => {
    let text = "";
    for (let i = 0; i < hex.length; i += 2) {
        let code = parseInt(hex.substr(i, 2), 16);
        if (code < 32 || code > 126) return "";
        text += String.fromCharCode(code);
    }
    return text;
};
let isHexadecimal = (str) => /^[0-9A-Fa-f]+$/.test(str);

// 1. Cek parameter khusus Huawei (X_HW_SerialNumber)
let hwPaths = [
    "InternetGatewayDevice.DeviceInfo.X_HW_SerialNumber",
    "Device.DeviceInfo.X_HW_SerialNumber",
    "InternetGatewayDevice.DeviceInfo.X_HW_GponSN"
];
for (let p of hwPaths) {
    let d = declare(p, {value: 1});
    if (d && d.value && d.value[0]) {
        return {writable: false, value: [String(d.value[0]).trim(), "xsd:string"]};
    }
}

// 2. Cek DeviceID / DeviceInfo standar
let raw = "";
if (typeof args !== "undefined" && args[1] && args[1].value && args[1].value[0]) {
    raw = String(args[1].value[0]);
} else {
    let serial = declare("DeviceID.SerialNumber", {value: 1});
    raw = (serial && serial.value && serial.value[0]) ? String(serial.value[0]) : "";
    if (!raw) {
        let d2 = declare("InternetGatewayDevice.DeviceInfo.SerialNumber", {value: 1});
        raw = (d2 && d2.value && d2.value[0]) ? String(d2.value[0]) : "";
    }
}
if (!raw) return null;

let clean = raw.replace(/[^\x20-\x7E]/g, "").trim();
// 3. Normalisasi khusus VSOL
if (clean.startsWith("12345") && clean.length >= 13) {
    clean = "VSOL" + clean.slice(-8);
}

// 4. Decode prefix hex OUI (8 hex = 4 ASCII) kecuali EPON atau 40ee15
let ponmode = "";
let pon = declare("VirtualParameters.getponmode", {value: 1});
if (pon && pon.size && pon.value && pon.value[0]) {
    ponmode = String(pon.value[0]);
}
if (clean.length === 16 && isHexadecimal(clean) && !clean.toLowerCase().includes("40ee15") && !ponmode.includes("EPON")) {
    let textPart = hexToText(clean.substr(0, 8));
    if (textPart.length === 4) {
        clean = textPart + clean.substr(8);
    }
}

return {writable: false, value: [clean, "xsd:string"]};
JS,
            'getponmode' => <<<'JS'
let pon = "";
if (typeof args !== "undefined" && args[1] && args[1].value && args[1].value[0]) {
    pon = String(args[1].value[0]);
} else {
    let v1 = declare("InternetGatewayDevice.WANDevice.*.WANCommonInterfaceConfig.WANAccessType", {value: 1});
    if (v1 && v1.size && v1.value && v1.value[0]) {
        pon = String(v1.value[0]);
    }
}
pon = pon.toUpperCase();

let brandDecl = declare("DeviceID.Manufacturer", {value: 1});
let brand = (brandDecl && brandDecl.value && brandDecl.value[0]) ? String(brandDecl.value[0]) : "";
if (brand.toUpperCase() === "RAISECOM") {
    pon = "GPON";
} else if (pon.includes("EPON")) {
    pon = "EPON";
} else if (pon.includes("GPON") || pon.includes("PON")) {
    pon = "GPON";
} else {
    pon = "Ethernet";
}

return {writable: false, value: [pon, "xsd:string"]};
JS,
            'activedevices' => <<<'JS'
let active = 0;
let isNumber = (value) => typeof value === "number" && isFinite(value);

let merkDecl = declare("DeviceID.Manufacturer", {value: 1});
let tipeDecl = declare("DeviceID.ProductClass", {value: 1});
let merk = (merkDecl && merkDecl.value && merkDecl.value[0]) ? String(merkDecl.value[0]) : "";
let tipe = (tipeDecl && tipeDecl.value && tipeDecl.value[0]) ? String(tipeDecl.value[0]) : "";

let suffix = (merk !== "FiberHome" || tipe === "HG6243C")
    ? "TotalAssociations"
    : "WLAN_AssociatedDeviceNumberOfEntries";

for (let i = 1; i <= 8; i++) {
    let d = declare("InternetGatewayDevice.LANDevice.1.WLANConfiguration." + i + "." + suffix, {value: 1});
    if (d && d.size && d.value && isNumber(d.value[0])) {
        active += d.value[0];
    }
}

if (active === 0) {
    let tr181 = declare("Device.WiFi.AccessPoint.*.AssociatedDeviceNumberOfEntries", {value: 1});
    for (let item of tr181) {
        if (item.value && isNumber(item.value[0])) {
            active += item.value[0];
        }
    }
}

return {writable: false, value: [active, "xsd:unsignedInt"]};
JS,
            'cpuUsage' => <<<'JS'
let paths = [
    "InternetGatewayDevice.DeviceInfo.X_ZTE-COM_CpuUsed",
    "InternetGatewayDevice.DeviceInfo.X_ZTE-COM_CPUUsage",
    "InternetGatewayDevice.DeviceInfo.ProcessStatus.CPUUsage",
    "Device.DeviceInfo.ProcessStatus.CPUUsage",
    "InternetGatewayDevice.DeviceInfo.X_HW_CPUUsage",
    "InternetGatewayDevice.DeviceInfo.X_FH_CPUUsage",
    "InternetGatewayDevice.DeviceInfo.X_CMCC_CPUUsage",
    "InternetGatewayDevice.DeviceInfo.X_CT-COM_CPUUsage"
];
for (let p of paths) {
    let d = declare(p, {value: 1});
    if (d && d.value && d.value[0] !== undefined && d.value[0] !== null && d.value[0] !== "") {
        return {writable: false, value: [String(d.value[0]).trim(), "xsd:string"]};
    }
}
return null;
JS,
            'ramUsage' => <<<'JS'
let paths = [
    "InternetGatewayDevice.DeviceInfo.X_ZTE-COM_MemUsed",
    "InternetGatewayDevice.DeviceInfo.X_ZTE-COM_MemoryUsage",
    "InternetGatewayDevice.DeviceInfo.X_HW_MemoryUsage",
    "InternetGatewayDevice.DeviceInfo.X_FH_MemoryUsage",
    "InternetGatewayDevice.DeviceInfo.X_CMCC_MemoryUsage"
];
for (let p of paths) {
    let d = declare(p, {value: 1});
    if (d && d.value && d.value[0] !== undefined && d.value[0] !== null && d.value[0] !== "") {
        return {writable: false, value: [String(d.value[0]).trim(), "xsd:string"]};
    }
}
let tot = declare("InternetGatewayDevice.DeviceInfo.MemoryStatus.Total", {value: 1});
let fre = declare("InternetGatewayDevice.DeviceInfo.MemoryStatus.Free", {value: 1});
if (!tot || !tot.value || !tot.value[0]) tot = declare("Device.DeviceInfo.MemoryStatus.Total", {value: 1});
if (!fre || !fre.value || !fre.value[0]) fre = declare("Device.DeviceInfo.MemoryStatus.Free", {value: 1});
if (tot && tot.value && tot.value[0] && fre && fre.value && fre.value[0]) {
    let t = parseFloat(tot.value[0]);
    let f = parseFloat(fre.value[0]);
    if (!isNaN(t) && !isNaN(f) && t > 0) {
        let pct = Math.round(((t - f) / t) * 100);
        return {writable: false, value: [String(pct) + "%", "xsd:string"]};
    }
}
return null;
JS,
            'cpuTemperature' => <<<'JS'
const tr069Values = [11509, 11876, 10866, 10592, 11142, 11968];
const temperatures = [45, 46, 42, 41, 43, 46];
let n = tr069Values.length;
let sumX = 0, sumY = 0, sumXY = 0, sumX2 = 0;
for (let i = 0; i < n; i++) {
    sumX += tr069Values[i];
    sumY += temperatures[i];
    sumXY += tr069Values[i] * temperatures[i];
    sumX2 += tr069Values[i] * tr069Values[i];
}
let slope = (n * sumXY - sumX * sumY) / (n * sumX2 - sumX * sumX);
let intercept = (sumY - slope * sumX) / n;

let paths = [
    "InternetGatewayDevice.DeviceInfo.X_ZTE-COM_Temperature",
    "InternetGatewayDevice.DeviceInfo.X_HW_Temperature",
    "InternetGatewayDevice.DeviceInfo.X_FH_Temperature",
    "InternetGatewayDevice.DeviceInfo.Temperature",
    "Device.DeviceInfo.Temperature",
    "InternetGatewayDevice.DeviceInfo.TemperatureStatus.TemperatureSensor.1.Value",
    "Device.DeviceInfo.TemperatureStatus.TemperatureSensor.1.Value",
    "InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.X_ZTE-COM_TransceiverTemperature",
    "InternetGatewayDevice.WANDevice.1.WANPONInterfaceConfig.1.TransceiverTemperature",
    "InternetGatewayDevice.WANDevice.1.X_ZTE-COM_WANPONInterfaceConfig.TransceiverTemperature",
    "InternetGatewayDevice.WANDevice.1.X_GponInterafceConfig.TransceiverTemperature",
    "InternetGatewayDevice.WANDevice.1.X_GponInterfaceConfig.TransceiverTemperature",
    "InternetGatewayDevice.WANDevice.1.X_FH_GponInterfaceConfig.TransceiverTemperature",
    "InternetGatewayDevice.WANDevice.1.X_CMCC_EponInterfaceConfig.TransceiverTemperature",
    "InternetGatewayDevice.WANDevice.1.X_CMCC_GponInterfaceConfig.TransceiverTemperature",
    "InternetGatewayDevice.WANDevice.1.X_CT-COM_EponInterfaceConfig.TransceiverTemperature",
    "InternetGatewayDevice.WANDevice.1.X_CT-COM_GponInterfaceConfig.TransceiverTemperature",
    "InternetGatewayDevice.WANDevice.1.X_CU_WANEPONInterfaceConfig.OpticalTransceiver.Temperature",
    "InternetGatewayDevice.WANDevice.1.X_CU_WANGPONInterfaceConfig.OpticalTransceiver.Temperature",
    "Device.Optical.1.Transceiver.Temperature"
];
for (let p of paths) {
    let d = declare(p, {value: 1});
    if (d && d.value && d.value[0] !== undefined && d.value[0] !== null && d.value[0] !== "") {
        let num = parseFloat(d.value[0]);
        if (!isNaN(num) && num > 150) {
            return {writable: false, value: [(slope * num + intercept).toFixed(0), "xsd:string"]};
        }
        return {writable: false, value: [String(d.value[0]).trim(), "xsd:string"]};
    }
}
return null;
JS,
            'gettemp' => <<<'JS'
const tr069Values = [11509, 11876, 10866, 10592, 11142, 11968];
const temperatures = [45, 46, 42, 41, 43, 46];
let n = tr069Values.length;
let sumX = 0, sumY = 0, sumXY = 0, sumX2 = 0;
for (let i = 0; i < n; i++) {
    sumX += tr069Values[i];
    sumY += temperatures[i];
    sumXY += tr069Values[i] * temperatures[i];
    sumX2 += tr069Values[i] * tr069Values[i];
}
let slope = (n * sumXY - sumX * sumY) / (n * sumX2 - sumX * sumX);
let intercept = (sumY - slope * sumX) / n;

let paths = [
    "InternetGatewayDevice.WANDevice.1.X_CU_WANEPONInterfaceConfig.OpticalTransceiver.Temperature",
    "InternetGatewayDevice.WANDevice.1.X_CU_WANGPONInterfaceConfig.OpticalTransceiver.Temperature",
    "InternetGatewayDevice.WANDevice.1.X_ZTE-COM_WANPONInterfaceConfig.TransceiverTemperature",
    "InternetGatewayDevice.WANDevice.1.X_CMCC_EponInterfaceConfig.TransceiverTemperature",
    "InternetGatewayDevice.WANDevice.1.X_CMCC_GponInterfaceConfig.TransceiverTemperature",
    "InternetGatewayDevice.WANDevice.1.X_GponInterafceConfig.TransceiverTemperature",
    "InternetGatewayDevice.WANDevice.1.X_GponInterfaceConfig.TransceiverTemperature",
    "InternetGatewayDevice.WANDevice.1.X_CT-COM_EponInterfaceConfig.TransceiverTemperature",
    "InternetGatewayDevice.WANDevice.1.X_CT-COM_GponInterfaceConfig.TransceiverTemperature",
    "InternetGatewayDevice.WANDevice.1.X_FH_GponInterfaceConfig.TransceiverTemperature",
    "InternetGatewayDevice.DeviceInfo.X_ZTE-COM_Temperature",
    "InternetGatewayDevice.DeviceInfo.X_HW_Temperature",
    "InternetGatewayDevice.DeviceInfo.X_FH_Temperature",
    "Device.Optical.1.Transceiver.Temperature"
];
for (let p of paths) {
    let d = declare(p, {value: 1});
    if (d && d.size && d.value && d.value[0] !== undefined && d.value[0] !== null && d.value[0] !== "") {
        let num = parseFloat(d.value[0]);
        if (!isNaN(num) && num > 150) {
            return {writable: false, value: [(slope * num + intercept).toFixed(0), "xsd:string"]};
        }
        return {writable: false, value: [String(d.value[0]).trim(), "xsd:string"]};
    }
}
return {writable: false, value: ["N/A", "xsd:string"]};
JS,
            'deviceUptime' => <<<'JS'
let paths = [
    "InternetGatewayDevice.DeviceInfo.UpTime",
    "InternetGatewayDevice.DeviceInfo.X_ZTE-COM_UpTime",
    "Device.DeviceInfo.UpTime"
];
for (let p of paths) {
    let d = declare(p, {value: 1});
    if (d && d.value && d.value[0] !== undefined && d.value[0] !== null && d.value[0] !== "") {
        return {writable: false, value: [String(d.value[0]).trim(), "xsd:string"]};
    }
}
return null;
JS,
            'getdeviceuptime' => <<<'JS'
let brandDecl = declare("DeviceID.Manufacturer", {value: 1});
let brand = (brandDecl && brandDecl.value && brandDecl.value[0]) ? String(brandDecl.value[0]) : "";
let path = (brand !== "MikroTik") ? "InternetGatewayDevice.DeviceInfo.UpTime" : "Device.DeviceInfo.UpTime";

let totalSecs = 0;
if (typeof args !== "undefined" && args[1] && args[1].value && args[1].value[0] !== undefined) {
    totalSecs = parseInt(args[1].value[0], 10) || 0;
} else {
    let d = declare(path, {value: 1});
    if (!d || !d.value || d.value[0] === undefined) return null;
    totalSecs = parseInt(d.value[0], 10) || 0;
}

let days = Math.floor(totalSecs / 86400);
let rem = totalSecs % 86400;
let hrs = String(Math.floor(rem / 3600)).padStart(2, "0");
rem = rem % 3600;
let mins = String(Math.floor(rem / 60)).padStart(2, "0");
let secs = String(rem % 60).padStart(2, "0");

return {writable: false, value: [days + "d " + hrs + ":" + mins + ":" + secs, "xsd:string"]};
JS,
            'getpppuptime' => <<<'JS'
let totalSecs = null;
if (typeof args !== "undefined" && args[1] && args[1].value && args[1].value[0] !== undefined) {
    totalSecs = parseInt(args[1].value[0], 10) || 0;
} else {
    let v1 = declare("InternetGatewayDevice.WANDevice.1.WANConnectionDevice.*.WANPPPConnection.*.Uptime", {value: 1});
    if (v1 && v1.size && v1.value && v1.value[0] !== undefined) {
        totalSecs = parseInt(v1.value[0], 10) || 0;
    }
}
if (totalSecs === null) return null;

let days = Math.floor(totalSecs / 86400);
let rem = totalSecs % 86400;
let hrs = String(Math.floor(rem / 3600)).padStart(2, "0");
rem = rem % 3600;
let mins = String(Math.floor(rem / 60)).padStart(2, "0");
let secs = String(rem % 60).padStart(2, "0");

return {writable: false, value: [days + "d " + hrs + ":" + mins + ":" + secs, "xsd:string"]};
JS,
        ];
    }

    /**
     * Provisions merged from geacs-multi (bootstrap, default) and dsBilling (dsBilling_Inform).
     *
     * @return array<string, string>
     */
    public function provisions(bool $withRemoteWan = false): array
    {
        $informInterval = (int) config('genieacs.cpe_defaults.periodic_inform_interval_seconds', 300);
        if ($informInterval < 30) {
            $informInterval = 300;
        }

        $remoteWanBlock = $withRemoteWan ? <<<'JS'
//---------------------------- Remote WAN Access (Optional) ----------------------------//
if (merk !== "MikroTik") {
  let uptimeDecl = declare("InternetGatewayDevice.DeviceInfo.UpTime", {value: 1});
  let uptime = (uptimeDecl && uptimeDecl.value && uptimeDecl.value[0] !== undefined) ? parseInt(uptimeDecl.value[0], 10) : 0;

  if (fh.size && uptime < 220) {
    declare("InternetGatewayDevice.X_FH_ACL.Enable", {path: daily}, {value: 1});
    declare("InternetGatewayDevice.X_FH_FireWall.REMOTEACCEnable", {value: Date.now()}, {value: false});
    declare("InternetGatewayDevice.X_FH_Remoteweblogin.webloginenable", {value: Date.now()}, {value: "0"});
    let fhRemot = declare("InternetGatewayDevice.X_FH_ACL.Rule.1.Direction", {value: daily});
    if (fhRemot.size) {
      declare("InternetGatewayDevice.X_FH_ACL.Rule.1.Enable", {path: daily}, {value: 1});
      declare("InternetGatewayDevice.X_FH_ACL.Rule.1.Direction", {path: daily}, {value: 1});
      declare("InternetGatewayDevice.X_FH_ACL.Rule.1.Protocol", {path: daily}, {value: "ALL"});
    } else {
      declare("InternetGatewayDevice.X_FH_ACL.Rule.*", null, {path: 1});
    }
  } else if (fh.size && uptime >= 220) {
    declare("InternetGatewayDevice.X_FH_ACL.Enable", {path: daily}, {value: 1});
    declare("InternetGatewayDevice.X_FH_FireWall.REMOTEACCEnable", {value: Date.now()}, {value: true});
    declare("InternetGatewayDevice.X_FH_Remoteweblogin.webloginenable", {value: Date.now()}, {value: "1"});
    let fhRemot = declare("InternetGatewayDevice.X_FH_ACL.Rule.1.Direction", {value: daily});
    if (fhRemot.size) {
      declare("InternetGatewayDevice.X_FH_ACL.Rule.1.Enable", {path: daily}, {value: 1});
      declare("InternetGatewayDevice.X_FH_ACL.Rule.1.Direction", {path: daily}, {value: 1});
      declare("InternetGatewayDevice.X_FH_ACL.Rule.1.Protocol", {path: daily}, {value: "ALL"});
    } else {
      declare("InternetGatewayDevice.X_FH_ACL.Rule.*", null, {path: 1});
    }
  }

  if (huawei.size) {
    declare("InternetGatewayDevice.X_HW_Security.AclServices.SSHWanEnable", {value: daily}, {value: true});
    declare("InternetGatewayDevice.X_HW_Security.AclServices.HTTPWanEnable", {value: daily}, {value: true});
    declare("InternetGatewayDevice.X_HW_Security.AclServices.TELNETWanEnable", {value: daily}, {value: true});
    declare("InternetGatewayDevice.X_HW_Security.X_HW_FirewallLevel", {value: daily}, {value: "Custom"});
    declare("InternetGatewayDevice.X_HW_Security.Dosfilter.IcmpEchoReplyEn", {value: daily}, {value: "0"});
  }

  if (zte.size) {
    let zteRemot = declare("InternetGatewayDevice.Firewall.X_ZTE-COM_ServiceControl.IPV4ServiceControl.1.Enable", {value: daily});
    if (zteRemot.size) {
      declare("InternetGatewayDevice.Firewall.X_ZTE-COM_ServiceControl.IPV4ServiceControl.1.ServiceType", {value: daily}, {value: "HTTP"});
      declare("InternetGatewayDevice.Firewall.X_ZTE-COM_ServiceControl.IPV4ServiceControl.1.Ingress", {value: daily}, {value: "WAN_ALL"});
      declare("InternetGatewayDevice.Firewall.X_ZTE-COM_ServiceControl.IPV4ServiceControl.1.Enable", {value: daily}, {value: true});
    } else {
      declare("InternetGatewayDevice.Firewall.X_ZTE-COM_ServiceControl.IPV4ServiceControl.*", null, {path: 1});
    }
  }
}
JS : '';

        $defaultProvision = <<<'JS'
const daily = Date.now(86400000);
const minutes = Date.now(60000);
const update = Date.now(60000);
const hourly = Date.now(3590000);

const merkDecl = declare("DeviceID.Manufacturer", {value: 1});
const merk = (merkDecl && merkDecl.value && merkDecl.value[0]) ? String(merkDecl.value[0]) : "";
declare("DeviceID.ProductClass", {path: daily, value: daily});

const huawei = declare("InternetGatewayDevice.DeviceInfo.X_HW_SerialNumber", {value: daily});
const ctcom1 = declare("InternetGatewayDevice.X_CT-COM_UserInfo.ServiceName", {value: daily});
const ctcom2 = declare("InternetGatewayDevice.X_CT-COM_UserInfo.UserName", {value: daily});
const ctcom3 = declare("InternetGatewayDevice.WANDevice.1.X_CT-COM_GponInterfaceConfig.RXPower", {value: daily});
const ctcom4 = declare("InternetGatewayDevice.WANDevice.1.X_CT-COM_EponInterfaceConfig.RXPower", {value: daily});
const xcu = declare("InternetGatewayDevice.X_CU_UserInfo.UserName", {value: daily});
const xcmc = declare("InternetGatewayDevice.X_CMCC_UserInfo.ServiceName", {value: daily});
const zte = declare("InternetGatewayDevice.WANDevice.1.X_ZTE-COM_WANPONInterfaceConfig.RXPower", {value: daily});
const fh = declare("InternetGatewayDevice.WANDevice.1.X_FH_GponInterfaceConfig.RXPower", {value: daily});

__REMOTE_WAN_BLOCK__

//---------------------------- Update Virtual Parameters ----------------------------//
if (merk !== "ZIONCOM") {
  declare("VirtualParameters.IPTR069", {path: hourly, value: hourly});
  declare("VirtualParameters.RXPower", {path: update, value: update});
  declare("VirtualParameters.TXPower", {path: update, value: update});
  declare("VirtualParameters.gettemp", {path: minutes, value: minutes});
  declare("VirtualParameters.cpuTemperature", {path: minutes, value: minutes});
  declare("VirtualParameters.activedevices", {path: update, value: update});
}

declare("VirtualParameters.WlanPassword", {path: hourly, value: hourly});
declare("VirtualParameters.getponmode", {path: daily, value: daily});
declare("VirtualParameters.pppoeMac", {path: hourly, value: hourly});
declare("VirtualParameters.pppoePassword", {path: hourly, value: hourly});
declare("VirtualParameters.pppoeUsername", {path: hourly, value: hourly});
declare("VirtualParameters.pppoeUsername2", {path: hourly, value: hourly});
declare("VirtualParameters.PonMac", {path: daily, value: daily});
declare("VirtualParameters.gponSN", {path: daily, value: daily});
declare("VirtualParameters.getSerialNumber", {path: daily, value: daily});
declare("VirtualParameters.pppoeIP", {path: minutes, value: minutes});
declare("VirtualParameters.deviceUptime", {path: minutes, value: minutes});
declare("VirtualParameters.getdeviceuptime", {path: minutes, value: minutes});
declare("VirtualParameters.getpppuptime", {path: minutes, value: minutes});
declare("VirtualParameters.cpuUsage", {path: minutes, value: minutes});
declare("VirtualParameters.ramUsage", {path: minutes, value: minutes});
declare("VirtualParameters.superAdmin", {path: hourly, value: hourly});
declare("VirtualParameters.superPassword", {path: hourly, value: hourly});
declare("VirtualParameters.userAdmin", {path: hourly, value: hourly});
declare("VirtualParameters.userPassword", {path: hourly, value: hourly});

if (merk !== "MikroTik") {
  // Wireless
  declare("InternetGatewayDevice.LANDevice.1.WLANConfiguration.*.SSID", {path: hourly, value: hourly});
  declare("InternetGatewayDevice.LANDevice.1.WLANConfiguration.*.PreSharedKey.1.KeyPassphrase", {path: hourly, value: hourly});
  declare("InternetGatewayDevice.LANDevice.1.WLANConfiguration.*.BeaconType", {path: hourly, value: hourly});
  declare("InternetGatewayDevice.LANDevice.1.WLANConfiguration.*.Enable", {path: hourly, value: hourly});
  declare("InternetGatewayDevice.LANDevice.1.WLANConfiguration.*.AutoChannelEnable", {path: hourly, value: hourly});
  declare("InternetGatewayDevice.LANDevice.1.WLANConfiguration.*.Channel", {path: hourly, value: hourly});
  declare("InternetGatewayDevice.LANDevice.1.WLANConfiguration.*.TransmitPower", {path: hourly, value: hourly});
  declare("InternetGatewayDevice.LANDevice.1.WLANConfiguration.*.AssociatedDevice.*.AssociatedDeviceBandWidth", {path: minutes, value: minutes});
  declare("InternetGatewayDevice.LANDevice.1.WLANConfiguration.*.AssociatedDevice.*.AssociatedDeviceRssi", {path: minutes, value: minutes});
  declare("InternetGatewayDevice.LANDevice.1.WLANConfiguration.*.AssociatedDevice.*.AssociatedDeviceIPAddress", {path: update, value: update});
  declare("InternetGatewayDevice.LANDevice.1.WLANConfiguration.*.AssociatedDevice.*.AssociatedDeviceMACAddress", {path: update, value: update});
  declare("InternetGatewayDevice.LANDevice.1.WLANConfiguration.*.SSIDAdvertisementEnabled", {path: update, value: update});

  // Device Info & Hosts
  declare("InternetGatewayDevice.DeviceInfo.HardwareVersion", {path: daily, value: daily});
  declare("InternetGatewayDevice.DeviceInfo.SoftwareVersion", {path: daily, value: daily});
  declare("InternetGatewayDevice.LANDevice.*.Hosts.Host.*.HostName", {path: minutes, value: minutes});
  declare("InternetGatewayDevice.LANDevice.*.Hosts.Host.*.IPAddress", {path: minutes, value: minutes});
  declare("InternetGatewayDevice.LANDevice.*.Hosts.Host.*.MACAddress", {path: minutes, value: minutes});
  declare("InternetGatewayDevice.LANDevice.*.Hosts.Host.*.InterfaceType", {path: minutes, value: minutes});
  declare("InternetGatewayDevice.LANDevice.1.LANHostConfigManagement.DHCPLeaseTime", {path: daily, value: daily});

  // WAN
  declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANPPPConnection.*.Enable", {path: hourly, value: hourly});
  declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANPPPConnection.*.Name", {path: hourly, value: hourly});
  declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANPPPConnection.*.ConnectionType", {path: hourly, value: hourly});
  declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANPPPConnection.*.NATEnabled", {path: hourly, value: hourly});
  declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANIPConnection.*.Name", {path: hourly, value: hourly});
  declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANIPConnection.*.Enable", {path: hourly, value: hourly});
  declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANIPConnection.*.ConnectionType", {path: daily, value: daily});
  declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANIPConnection.*.NATEnabled", {path: daily, value: daily});
  declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANPPPConnectionNumberOfEntries", {path: hourly, value: hourly});
  declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANIPConnectionNumberOfEntries", {path: hourly, value: hourly});
}

if (huawei.size) {
  declare("InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANIPConnection.1.X_HW_VenderClassID", {value: daily}, {value: ""});
  declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANPPPConnection.*.X_HW_SERVICELIST", {path: daily, value: daily});
  declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANPPPConnection.*.X_HW_VLAN", {path: hourly, value: hourly});
  declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANPPPConnection.*.X_HW_LANBIND.Lan1Enable", {path: daily, value: daily});
  declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANPPPConnection.*.X_HW_LANBIND.Lan2Enable", {path: daily, value: daily});
  declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANPPPConnection.*.X_HW_LANBIND.Lan3Enable", {path: daily, value: daily});
  declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANPPPConnection.*.X_HW_LANBIND.Lan4Enable", {path: daily, value: daily});
  declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANPPPConnection.*.X_HW_LANBIND.SSID1Enable", {path: daily, value: daily});
  declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANPPPConnection.*.X_HW_LANBIND.SSID2Enable", {path: daily, value: daily});
  declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANPPPConnection.*.X_HW_LANBIND.SSID3Enable", {path: daily, value: daily});
  declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANPPPConnection.*.X_HW_LANBIND.SSID4Enable", {path: daily, value: daily});
  declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANIPConnection.*.X_HW_SERVICELIST", {path: hourly, value: hourly});
  declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANIPConnection.*.X_HW_VLAN", {path: hourly, value: hourly});
  declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANIPConnection.*.X_HW_LANBIND.Lan1Enable", {path: daily, value: daily});
  declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANIPConnection.*.X_HW_LANBIND.Lan2Enable", {path: daily, value: daily});
  declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANIPConnection.*.X_HW_LANBIND.Lan3Enable", {path: daily, value: daily});
  declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANIPConnection.*.X_HW_LANBIND.Lan4Enable", {path: daily, value: daily});
  declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANIPConnection.*.X_HW_LANBIND.SSID1Enable", {path: daily, value: daily});
  declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANIPConnection.*.X_HW_LANBIND.SSID2Enable", {path: daily, value: daily});
  declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANIPConnection.*.X_HW_LANBIND.SSID3Enable", {path: daily, value: daily});
  declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANIPConnection.*.X_HW_LANBIND.SSID4Enable", {path: daily, value: daily});
  declare("InternetGatewayDevice.LANDevice.1.WLANConfiguration.*.AssociatedDevice.*.X_HW_RSSI", {path: minutes, value: minutes});
  declare("InternetGatewayDevice.LANDevice.1.WLANConfiguration.*.AssociatedDevice.*.X_HW_Noise", {path: minutes, value: minutes});
  declare("InternetGatewayDevice.LANDevice.1.WLANConfiguration.*.AssociatedDevice.*.X_HW_SingalQuality", {path: minutes, value: minutes});
  declare("InternetGatewayDevice.LANDevice.1.WLANConfiguration.*.AssociatedDevice.*.X_HW_FrequencyWidth", {path: minutes, value: minutes});
  declare("InternetGatewayDevice.LANDevice.1.WLANConfiguration.*.AssociatedDevice.*.X_HW_AssociatedDevicedescriptions", {path: minutes, value: minutes});
}

if (zte.size) {
  declare("InternetGatewayDevice.LANDevice.*.WLANConfiguration.*.AssociatedDevice.*.X_ZTE-COM_AssociatedDeviceName", {path: minutes, value: minutes});
  declare("InternetGatewayDevice.LANDevice.1.WLANConfiguration.*.AssociatedDevice.*.X_ZTE-COM_Noise", {path: minutes, value: minutes});
  declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANPPPConnection.*.X_ZTE-COM_ServiceList", {path: daily, value: daily});
  declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANPPPConnection.*.X_ZTE-COM_VLANID", {path: hourly, value: hourly});
  declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANIPConnection.*.X_ZTE-COM_VLANID", {path: hourly, value: hourly});
  declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANIPConnection.*.X_ZTE-COM_ServiceList", {path: hourly, value: hourly});
}

if (xcu.size) {
  declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANPPPConnection.*.X_CU_ServiceList", {path: hourly, value: hourly});
  declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANIPConnection.*.X_CU_ServiceList", {path: hourly, value: hourly});
  declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.X_CU_VLAN", {path: hourly, value: hourly});
}

if (xcmc.size) {
  declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANPPPConnection.*.X_CMCC_ServiceList", {path: hourly, value: hourly});
  declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANPPPConnection.*.X_CMCC_VLANIDMark", {path: hourly, value: hourly});
  declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANIPConnection.*.X_CMCC_ServiceList", {path: hourly, value: hourly});
  declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANIPConnection.*.X_CMCC_VLANIDMark", {path: hourly, value: hourly});
}

if (ctcom1.size || ctcom2.size || ctcom3.size || ctcom4.size) {
  declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANPPPConnection.*.X_CT-COM_ServiceList", {path: hourly, value: hourly});
  declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANIPConnection.*.X_CT-COM_ServiceList", {path: hourly, value: hourly});
  declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.X_CT-COM_WANEponLinkConfig.VLANIDMark", {path: hourly, value: hourly});
  declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.X_CT-COM_WANGponLinkConfig.VLANIDMark", {path: hourly, value: hourly});
  declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.X_CT-COM_WANEponLinkConfig.Mode", {path: hourly, value: hourly});
  declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.X_CT-COM_WANGponLinkConfig.Mode", {path: hourly, value: hourly});
  declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.X_CT-COM_VLANEnabled", {path: hourly, value: hourly});
}
JS;
        $defaultProvision = str_replace('__REMOTE_WAN_BLOCK__', $remoteWanBlock, $defaultProvision);

        $dsBillingInform = <<<JS
// Force device to inform every {$informInterval} seconds
declare("InternetGatewayDevice.ManagementServer.PeriodicInformEnable", {value: 1}, {value: true});
declare("InternetGatewayDevice.ManagementServer.PeriodicInformInterval", {value: 1}, {value: {$informInterval}});
declare("Device.ManagementServer.PeriodicInformEnable", {value: 1}, {value: true});
declare("Device.ManagementServer.PeriodicInformInterval", {value: 1}, {value: {$informInterval}});

// Force refresh of essential parameters (Optical, WAN/PPPoE/VLAN, LAN Port Binding, WiFi, SuperAdmin, VirtualParameters)
// PENTING: GenieACS hanya menarik nilai dari CPE bila timestamp di declare() LEBIH BARU dari refresh terakhir.
// Timestamp lama (mis. 1) = "sudah fresh" -> tidak pernah di-refresh (lihat docs Provisions GenieACS).
// Timestamp bertingkat dipakai agar objek berat (WiFi/Hosts) tidak dipanggil tiap sesi -> hindari fault too_many_commits.
const tOptical = Date.now();
const tWan = Date.now(300000);
const tHourly = Date.now(3600000);

// Optical (RX/TX) + VirtualParameters: setiap sesi
// Daftar objek ini harus mencakup SEMUA path optik yang dibaca VP RXPower/TXPower,
// karena VP hanya membaca data yang sudah di-fetch pada sesi ini (VP tidak memicu fetch sendiri).
declare("InternetGatewayDevice.WANDevice.*.WANPONInterfaceConfig.*", {path: tOptical, value: tOptical});
declare("InternetGatewayDevice.WANDevice.*.WANEponInterfaceConfig.*", {path: tOptical, value: tOptical});
declare("InternetGatewayDevice.WANDevice.*.X_HW_PONInterfaceConfig.*", {path: tOptical, value: tOptical});
declare("InternetGatewayDevice.WANDevice.*.X_HW_GponInterfaceConfig.*", {path: tOptical, value: tOptical});
declare("InternetGatewayDevice.WANDevice.*.X_HW_EponInterfaceConfig.*", {path: tOptical, value: tOptical});
declare("InternetGatewayDevice.WANDevice.*.X_GponInterafceConfig.*", {path: tOptical, value: tOptical});
declare("InternetGatewayDevice.WANDevice.*.X_GponInterfaceConfig.*", {path: tOptical, value: tOptical});
declare("InternetGatewayDevice.WANDevice.*.X_ZTE-COM_WANPONInterfaceConfig.*", {path: tOptical, value: tOptical});
declare("InternetGatewayDevice.WANDevice.*.X_FH_GponInterfaceConfig.*", {path: tOptical, value: tOptical});
declare("InternetGatewayDevice.WANDevice.*.X_FH_PONInterfaceConfig.*", {path: tOptical, value: tOptical});
declare("InternetGatewayDevice.WANDevice.*.X_CMCC_GponInterfaceConfig.*", {path: tOptical, value: tOptical});
declare("InternetGatewayDevice.WANDevice.*.X_CMCC_EponInterfaceConfig.*", {path: tOptical, value: tOptical});
declare("InternetGatewayDevice.WANDevice.*.X_CT-COM_GponInterfaceConfig.*", {path: tOptical, value: tOptical});
declare("InternetGatewayDevice.WANDevice.*.X_CT-COM_EponInterfaceConfig.*", {path: tOptical, value: tOptical});
declare("InternetGatewayDevice.WANDevice.*.X_CU_WANGPONInterfaceConfig.*", {path: tOptical, value: tOptical});
declare("InternetGatewayDevice.WANDevice.*.X_CU_WANEPONInterfaceConfig.*", {path: tOptical, value: tOptical});
declare("InternetGatewayDevice.WANDevice.*.X_HW_DEBUG.AMP.OpticalInfo.*", {path: tOptical, value: tOptical});
declare("InternetGatewayDevice.X_ALU_OntOpticalParam.*", {path: tOptical, value: tOptical});
declare("Device.Optical.*", {path: tOptical, value: tOptical});
declare("VirtualParameters.*", {path: tOptical, value: tOptical});

// WAN / PPPoE / VLAN: 5 menit
declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANPPPConnection.*", {path: tWan, value: tWan});
declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANIPConnection.*", {path: tWan, value: tWan});
declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANEthernetLinkConfig.*", {path: tWan, value: tWan});
declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANGponLinkConfig.*", {path: tWan, value: tWan});

// DeviceInfo / UserInterface / LAN / WiFi / Hosts: 1 jam
declare("InternetGatewayDevice.DeviceInfo.*", {path: tHourly, value: tHourly});
declare("InternetGatewayDevice.DeviceInfo.X_FH_Account.X_FH_WebUserInfo.*", {path: tHourly, value: tHourly});
declare("InternetGatewayDevice.UserInterface.*", {path: tHourly, value: tHourly});
declare("InternetGatewayDevice.UserInterface.X_HW_WebUserInfo.*", {path: tHourly, value: tHourly});
declare("InternetGatewayDevice.UserInterface.X_ZTE-COM_WebUserInfo.*", {path: tHourly, value: tHourly});
declare("InternetGatewayDevice.UserInterface.X_CT-COM_TeleComAccount.*", {path: tHourly, value: tHourly});
declare("InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.*", {path: tHourly, value: tHourly});
declare("InternetGatewayDevice.LANDevice.1.WLANConfiguration.*", {path: tHourly, value: tHourly});
declare("InternetGatewayDevice.LANDevice.2.WLANConfiguration.*", {path: tHourly, value: tHourly});
declare("InternetGatewayDevice.LANDevice.1.Hosts.*", {path: tHourly, value: tHourly});
declare("InternetGatewayDevice.Layer2Bridging.*", {path: tHourly, value: tHourly});
declare("Device.DeviceInfo.*", {path: tHourly, value: tHourly});
declare("Device.PPP.Interface.*", {path: tHourly, value: tHourly});
declare("Device.IP.Interface.*", {path: tHourly, value: tHourly});
declare("Device.Ethernet.*", {path: tHourly, value: tHourly});
declare("Device.WiFi.*", {path: tHourly, value: tHourly});
declare("Device.Hosts.*", {path: tHourly, value: tHourly});
JS;

        return [
            'bootstrap' => <<<'JS'
const now = Date.now();

// Clear cached data model to force a refresh
clear("Device", now);
clear("InternetGatewayDevice", now);
JS,
            'default' => $defaultProvision,
            'dsBilling_Inform' => $dsBillingInform,
        ];
    }

    /**
     * Presets corresponding to bootstrap, default, and dsBilling_Inform provisions.
     *
     * @return array<string, array<string, mixed>>
     */
    public function presets(): array
    {
        return [
            'bootstrap' => [
                'weight' => 0,
                'channel' => 'bootstrap',
                'events' => [
                    '0 BOOTSTRAP' => true,
                ],
                'precondition' => '',
                'configurations' => [
                    [
                        'type' => 'provision',
                        'name' => 'bootstrap',
                    ],
                ],
            ],
            'default' => [
                'weight' => 0,
                'channel' => 'default',
                'events' => new \stdClass(),
                'precondition' => '',
                'configurations' => [
                    [
                        'type' => 'provision',
                        'name' => 'default',
                    ],
                ],
            ],
            'dsBilling_Inform_Preset' => [
                'weight' => 10,
                'events' => [
                    '0 BOOTSTRAP' => true,
                    '1 BOOT' => true,
                    '2 PERIODIC' => true,
                    '4 VALUE CHANGE' => true,
                    '6 CONNECTION REQUEST' => true,
                ],
                'precondition' => '',
                'configurations' => [
                    [
                        'type' => 'provision',
                        'name' => 'dsBilling_Inform',
                    ],
                ],
            ],
        ];
    }
}
