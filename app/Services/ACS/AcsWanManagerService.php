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
    /**
     * Huawei X_HW_LANBIND is an OBJECT of per-port boolean children, not a comma-separated string
     * leaf. The authoritative child names come from GenieAcsSetupDefault (SSOT preset).
     */
    private const HUAWEI_LANBIND_CHILDREN = [
        'lan' => ['Lan1Enable', 'Lan2Enable', 'Lan3Enable', 'Lan4Enable'],
        'wlan' => ['SSID1Enable', 'SSID2Enable', 'SSID3Enable', 'SSID4Enable'],
    ];

    /** Bind leaves that may exist in the device tree without a reported value (incomplete Inform). */
    private const BIND_LEAF_NAMES = [
        'X_FH_LanInterface',
        'X_FH_LANInterface',
        'X_ZTE-COM_LanInterface',
        'X_CT-COM_LanInterface',
        'LanInterface',
        'LANInterface',
        'X_HW_LANBinding',
    ];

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

        if (!empty($params)) {
            $parsedVendor = strtolower(AcsTelemetryParser::detectVendor($params));
            if ($parsedVendor !== 'generic') {
                return $parsedVendor;
            }
        }

        // SSOT: klasifikasi vendor dipusatkan di VendorDetector (bukan heuristik lokal)
        // agar konsisten dengan VendorCapabilityCatalog & AcsTelemetryParser.
        $hints = VendorDetector::hintsFromIdentifier($cleanId);
        $hints['extra'] = array_values(array_filter(array_merge(
            $hints['extra'] ?? [],
            array_map(fn ($c) => strtoupper((string) $c), $candidates)
        )));
        if (!empty($device?->manufacturer)) {
            $hints['manufacturer'] = (string) $device->manufacturer;
        }
        if (empty($hints['product_class']) && !empty($device?->product_class)) {
            $hints['product_class'] = strtoupper((string) $device->product_class);
        }

        return VendorDetector::vendor($hints);
    }

    public function getParamNode(array $tree, string $path): ?array
    {
        if ($path === '') {
            return null;
        }
        $keys = explode('.', $path);
        $curr = $tree;
        foreach ($keys as $k) {
            if (!is_array($curr) || !array_key_exists($k, $curr)) {
                return null;
            }
            $curr = $curr[$k];
        }
        return is_array($curr) ? $curr : null;
    }

    public function getParamValue(array $tree, string $path): mixed
    {
        $node = $this->getParamNode($tree, $path);
        return $node['_value'] ?? null;
    }

    public function isPathWritable(array $tree, string $path): bool
    {
        $node = $this->getParamNode($tree, $path);
        if ($node === null) {
            return false;
        }
        return !array_key_exists('_writable', $node) || $node['_writable'] !== false;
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

    private function hasWanTree(array $tree): bool
    {
        return !empty($tree['InternetGatewayDevice']['WANDevice'])
            || !empty($tree['Device']['PPP'])
            || !empty($tree['Device']['IP']);
    }

    /**
     * Resolve indexes of the ZTE global port-binding table entries bound to a WAN interface.
     * Table: InternetGatewayDevice.X_ZTE-COM_PortBinding.{n} (WANInterface -> LANInterface).
     *
     * @return array<int|string>
     */
    private function resolveZteBindingTableIndexes(array $tree, string $fullPath): array
    {
        $table = $tree['InternetGatewayDevice']['X_ZTE-COM_PortBinding'] ?? null;
        if (!is_array($table)) {
            return [];
        }

        $fullPath = trim($fullPath, '.');
        $indexes = [];
        foreach ($table as $idx => $node) {
            if ($idx === '_object' || !is_array($node)) {
                continue;
            }
            $wanIf = trim((string) ($node['WANInterface']['_value'] ?? ''), '.');
            if ($wanIf === '') {
                continue;
            }
            if ($wanIf === $fullPath || str_contains($wanIf, $fullPath) || str_contains($fullPath, $wanIf)) {
                $indexes[] = $idx;
            }
        }

        return $indexes;
    }

    private function resolveTr181VlanPath(array $tree, string $fullPath): ?string
    {
        $node = $this->getParamNode($tree, $fullPath);
        if (!$node || empty($node['LowerLayers']['_value'])) {
            return null;
        }

        $queue = array_filter(array_map(
            fn ($s) => trim($s, " \t\n\r\0\x0B."),
            explode(',', (string) $node['LowerLayers']['_value'])
        ));
        $visited = [];
        $hops = 0;

        while (!empty($queue) && $hops < 8) {
            $hops++;
            $path = array_shift($queue);
            if (isset($visited[$path])) {
                continue;
            }
            $visited[$path] = true;

            if (str_starts_with($path, 'Device.Ethernet.VLANTermination.')) {
                return $path;
            }

            $curr = $this->getParamNode($tree, $path);
            if ($curr && !empty($curr['LowerLayers']['_value'])) {
                foreach (explode(',', (string) $curr['LowerLayers']['_value']) as $next) {
                    $next = trim($next, " \t\n\r\0\x0B.");
                    if ($next !== '' && !isset($visited[$next])) {
                        $queue[] = $next;
                    }
                }
            }
        }

        return null;
    }

    private function adaptValueToNodeType(array $node, mixed $value): array
    {
        $type = $node['_type'] ?? null;
        if (!is_string($type) || $type === '') {
            return [$value, null];
        }

        if ($type === 'xsd:boolean') {
            $boolVal = is_bool($value) ? $value : (bool) (is_numeric($value) ? (int) $value : filter_var($value, FILTER_VALIDATE_BOOLEAN));
            return [$boolVal, 'xsd:boolean'];
        }
        if ($type === 'xsd:unsignedInt' || $type === 'xsd:int') {
            $intVal = is_bool($value) ? ($value ? 1 : 0) : (int) $value;
            return [$intVal, $type];
        }
        if ($type === 'xsd:string') {
            return [(string) $value, 'xsd:string'];
        }

        return [$value, $type];
    }

    private function dispatchSetParameters(string $realDeviceId, array $parameters, array $xsdTypeOverrides = []): bool
    {
        $sinceEpoch = time() - 2;
        $ok = empty($xsdTypeOverrides)
            ? $this->driver->setParameterValues($realDeviceId, $parameters)
            : $this->driver->setParameterValues($realDeviceId, $parameters, $xsdTypeOverrides);

        if ($ok && !($this->driver instanceof \Mockery\MockInterface) && method_exists($this->driver, 'inspectRecentSetFault')) {
            $fault = $this->driver->inspectRecentSetFault($realDeviceId, $sinceEpoch);
            if ($fault !== null) {
                throw new Exception($fault);
            }
        }

        return $ok;
    }

    private function resolveVlanModeWriteValue(array $node, bool $enableVlan, ?int $currentVlan): mixed
    {
        $type = $node['_type'] ?? null;
        $cur = $node['_value'] ?? null;

        if ($type === 'xsd:string' || is_string($cur)) {
            $curStr = trim((string) $cur);
            $upper = strtoupper($curStr);
            if ($enableVlan) {
                if (in_array($upper, ['TAG', 'TAGGED', 'ENABLE'], true)) {
                    return $curStr;
                }
                if (str_contains($upper, 'UNTAG')) {
                    return str_contains($curStr, 'Untag') ? (str_contains($curStr, 'Untagged') ? 'Tagged' : 'Tag') : 'TAG';
                }
                return 'TAG';
            }

            if (in_array($upper, ['UNTAG', 'UNTAGGED', 'TRANSPARENT', 'NONE', 'DISABLE'], true)) {
                return $curStr;
            }
            if (str_contains($upper, 'TAG')) {
                return str_contains($curStr, 'Tag') ? (str_contains($curStr, 'Tagged') ? 'Untagged' : 'Untag') : 'UNTAG';
            }
            return 'UNTAG';
        }

        if ($enableVlan) {
            if ($currentVlan !== null && $currentVlan > 0 && is_numeric($cur) && (int) $cur > 0) {
                return (int) $cur;
            }
            return 2;
        }

        return is_numeric($cur) && (int) $cur === 0 ? 0 : 1;
    }

    private function hasDetailedWanLeaves(array $params, string $fullPath, string $parentPath): bool
    {
        $probePaths = [
            "{$fullPath}.VLANID",
            "{$fullPath}.VLANEnable",
            "{$fullPath}.X_FH_VLANID",
            "{$fullPath}.X_ZTE-COM_VLANID",
            "{$fullPath}.X_CT-COM_VLANID",
            "{$fullPath}.X_CT-COM_VLANIDMark",
            "{$fullPath}.X_HW_VLAN",
            "{$fullPath}.X_FH_ServiceList",
            "{$fullPath}.X_ZTE-COM_ServiceList",
            "{$fullPath}.X_CT-COM_ServiceList",
            "{$parentPath}.X_FH_WANGponLinkConfig.VLANIDMark",
            "{$parentPath}.WANEthernetLinkConfig.X_HW_VLAN",
            "{$parentPath}.WANEthernetLinkConfig.VLANIDMark",
            "{$parentPath}.X_CT-COM_WANGponLinkConfig.VLANIDMark",
        ];

        foreach ($probePaths as $path) {
            if ($this->pathExistsInTree($params, $path)) {
                return true;
            }
        }

        return false;
    }

    private function resolveExistingPppoePassword(string $realDeviceId): string
    {
        try {
            $deviceModel = ACSDevice::withoutGlobalScopes()
                ->with(['customerService.pppoeUser', 'onu.customerService.pppoeUser'])
                ->where('uuid', $realDeviceId)
                ->orWhere('serial_number', $realDeviceId)
                ->first();

            $cs = $deviceModel?->customerService ?? $deviceModel?->onu?->customerService;
            $pass = $cs?->pppoeUser?->cleartext_password
                ?? $cs?->pppoeUser?->password
                ?? $cs?->password
                ?? '';

            return is_string($pass) ? $pass : '';
        } catch (\Throwable) {
            return '';
        }
    }

    private function detectCurrentVlanFromTree(array $params, string $fullPath, string $parentPath): ?int
    {
        $isTr181 = str_starts_with($fullPath, 'Device.');
        if ($isTr181) {
            $vlanTermPath = $this->resolveTr181VlanPath($params, $fullPath);
            if ($vlanTermPath) {
                $val = $this->getParamValue($params, "{$vlanTermPath}.VLANID");
                if (is_numeric($val) && (int) $val > 0) {
                    return (int) $val;
                }
            }
        }

        $vlanPaths = [
            "{$fullPath}.VLANID",
            "{$fullPath}.VLANIDMark",
            "{$fullPath}.X_FH_VLANID",
            "{$fullPath}.X_ZTE-COM_VLANID",
            "{$fullPath}.X_ZTE-COM_VLANIDMark",
            "{$fullPath}.X_HW_VLAN",
            "{$fullPath}.X_CT-COM_VLANIDMark",
            "{$fullPath}.X_CT-COM_VLANID",
            "{$parentPath}.WANEthernetLinkConfig.X_HW_VLAN",
            "{$parentPath}.WANEthernetLinkConfig.VLANIDMark",
            "{$parentPath}.WANEthernetLinkConfig.VLANID",
            "{$parentPath}.WANEthernetLinkConfig.X_CT-COM_VLANIDMark",
            "{$parentPath}.X_FH_WANGponLinkConfig.VLANIDMark",
            "{$parentPath}.X_FH_WANGponLinkConfig.VLANID",
            "{$parentPath}.X_ZTE-COM_VLANID",
            "{$parentPath}.X_ZTE-COM_VLANIDMark",
            "{$parentPath}.X_CT-COM_WANGponLinkConfig.VLANIDMark",
            "{$parentPath}.X_CT-COM_WANGponLinkConfig.VLANID",
            "{$parentPath}.X_CT-COM_VLANIDMark",
            "{$parentPath}.X_CT-COM_VLANID",
            "{$parentPath}.VLANID",
        ];

        foreach ($vlanPaths as $vp) {
            $val = $this->getParamValue($params, $vp);
            if (is_numeric($val) && (int) $val > 0) {
                return (int) $val;
            }
        }

        $name = (string) ($this->getParamValue($params, "{$fullPath}.Name") ?? '');
        if (preg_match('/_VID_(\d+)/i', $name, $m)) {
            return (int) $m[1];
        }

        return null;
    }

    private function recreateWanViaProvision(
        string $realDeviceId,
        string $fullPath,
        string $parentPath,
        array $data,
        string $vendor,
        array $params = []
    ): bool {
        $isFiberHome = str_contains($vendor, 'fiberhome');
        $isZte = str_contains($vendor, 'zte');
        $isHuawei = str_contains($vendor, 'huawei');

        $zteWan = VendorCapabilityCatalog::wanParams('zte');
        $hwWan = VendorCapabilityCatalog::wanParams('huawei');
        $fhWan = VendorCapabilityCatalog::wanParams('fiberhome');

        $mode = $data['mode'] ?? 'pppoe_route';
        $vlanEnabled = (bool) ($data['vlan_enabled'] ?? true);
        $vlanId = $vlanEnabled ? (int) ($data['vlan_id'] ?? 200) : 0;
        $natEnabled = (bool) ($data['nat_enabled'] ?? true);
        $serviceVal = $data['service_list'] ?? ($isFiberHome ? 'TR069,INTERNET' : 'INTERNET');
        $bindString = $this->buildBindString($data);

        if ($mode === 'pppoe_route') {
            $connObj = 'WANPPPConnection';
            $connType = $isFiberHome ? 'PPPoE_Routed' : 'IP_Routed';
            $natStr = $natEnabled ? 'true' : 'false';
        } elseif ($mode === 'dhcp_route' || $mode === 'static_route') {
            $connObj = 'WANIPConnection';
            $connType = 'IP_Routed';
            $natStr = $natEnabled ? 'true' : 'false';
        } elseif ($mode === 'bridge_ppp') {
            $connObj = 'WANPPPConnection';
            $connType = 'PPPoE_Bridged';
            $natStr = 'false';
        } else {
            $connObj = 'WANIPConnection';
            $connType = 'IP_Bridged';
            $natStr = 'false';
        }

        $username = addslashes(trim((string) ($data['username'] ?? '')));
        $rawPassword = (string) ($data['password'] ?? '');
        if ($rawPassword === '' && $mode === 'pppoe_route') {
            $treePass = (string) ($this->getParamValue($params, "{$fullPath}.Password") ?? '');
            if ($treePass !== '' && !preg_match('/^\*+$/', $treePass)) {
                $rawPassword = $treePass;
            } else {
                $rawPassword = $this->resolveExistingPppoePassword($realDeviceId);
            }
        }
        $password = addslashes($rawPassword);
        $escapedBind = addslashes($bindString);
        $escapedService = addslashes($serviceVal);
        $vlanEnabledStr = ($vlanEnabled && $vlanId > 0) ? 'true' : 'false';
        $hasWanTree = $this->hasWanTree($params);
        $hwBindChildren = $this->huaweiBindChildrenToWrite($params, $fullPath, $bindString, $hasWanTree, $hwWan['port_bind_alias_param']);
        $hwBindJs = $this->renderHuaweiBindDeclares('pppPath', $hwBindChildren);
        $zteCanonicalBindLeaves = array_values(array_filter([$zteWan['port_bind_alias_param'] ?? '', $zteWan['port_bind_param'] ?? '']));
        $zteBindLeaves = $isZte
            ? $this->zteBindLeavesWritable(
                $params,
                $hasWanTree,
                array_merge($zteCanonicalBindLeaves, ['X_ZTE-COM_LANInterface', 'X_CT-COM_LanInterface', 'X_CT-COM_LANInterface']),
                $zteCanonicalBindLeaves
            )
            : [];
        $zteBindInlineJs = $this->renderZteInlineBindDeclares('pppPath', $zteBindLeaves, $escapedBind);
        $zteBindRowJs = $this->buildZteBindRowJs('pppPath', $escapedBind);
        $zteL2bJs = $isZte ? $this->buildLayer2BridgingProvisionBlock($params, $bindString) : '';
        [$zteVlanEnOnVal] = $this->zteVlanEnableSpec($params, $zteWan['vlan_enable_param'] ?? 'X_ZTE-COM_VLANEnable', true);
        [$zteVlanEnOffVal] = $this->zteVlanEnableSpec($params, $zteWan['vlan_enable_param'] ?? 'X_ZTE-COM_VLANEnable', false);
        $zteVlanEnOnJs = $this->renderJsLiteral($zteVlanEnOnVal, is_bool($zteVlanEnOnVal) ? 'xsd:boolean' : 'xsd:unsignedInt');
        $zteVlanEnOffJs = $this->renderJsLiteral($zteVlanEnOffVal, is_bool($zteVlanEnOffVal) ? 'xsd:boolean' : 'xsd:unsignedInt');
        $zteWriteParentVlan = $isZte && $this->zteConnectionDeviceHasWritableLeaf($params, $hasWanTree, $zteWan['vlan_param'] ?? 'X_ZTE-COM_VLANID');
        $zteParentVlanOnJs = $zteWriteParentVlan
            ? "declare(basePath + \".{$zteWan['vlan_param']}\", {value: now}, {value: {$vlanId}});"
            : '';
        $zteParentVlanOffJs = $zteWriteParentVlan
            ? "declare(basePath + \".{$zteWan['vlan_param']}\", {value: now}, {value: 0});"
            : '';
        $wdParts = explode('.', $parentPath);
        $wdIdx = end($wdParts) ?: '1';
        $wanName = "{$wdIdx}_" . strtoupper(explode(',', $serviceVal)[0] ?? 'INTERNET') . '_' . (str_contains($connType, 'Bridged') ? 'B' : 'R') . "_VID_{$vlanId}";
        $useCtComVlan = $this->pathExistsInTree($params, "{$fullPath}.X_CT-COM_VLANID")
            || $this->pathExistsInTree($params, "{$fullPath}.X_CT-COM_VLANIDMark")
            || $this->pathExistsInTree($params, "{$fullPath}.X_CT-COM_VLANMode")
            || $this->pathExistsInTree($params, "{$fullPath}.X_CT-COM_LanInterface")
            || $this->pathExistsInTree($params, "{$parentPath}.X_CT-COM_WANGponLinkConfig.VLANIDMark");
        $useCtComVlanJs = $useCtComVlan ? 'true' : 'false';
        $ctLeavesJs = [];
        if ($useCtComVlan) {
            if ($this->pathExistsInTree($params, "{$fullPath}.X_CT-COM_ServiceList")) {
                $ctLeavesJs[] = "declare(pppPath + \".X_CT-COM_ServiceList\", {value: now}, {value: \"{$escapedService}\"});";
            }
            if ($escapedBind !== '' && $this->pathExistsInTree($params, "{$fullPath}.X_CT-COM_LanInterface")) {
                $ctLeavesJs[] = "declare(pppPath + \".X_CT-COM_LanInterface\", {value: now}, {value: \"{$escapedBind}\"});";
            }
            $ctVlanTarget = ($vlanEnabled && $vlanId > 0) ? $vlanId : 0;
            foreach (["{$fullPath}.X_CT-COM_VLANIDMark", "{$fullPath}.X_CT-COM_VLANID"] as $ctPath) {
                if ($this->pathExistsInTree($params, $ctPath)) {
                    $leaf = str_replace($fullPath . '.', '', $ctPath);
                    $ctLeavesJs[] = "declare(pppPath + \".{$leaf}\", {value: now}, {value: {$ctVlanTarget}});";
                }
            }
            if ($this->pathExistsInTree($params, "{$parentPath}.X_CT-COM_WANGponLinkConfig.VLANIDMark")) {
                $ctLeavesJs[] = "declare(basePath + \".X_CT-COM_WANGponLinkConfig.VLANIDMark\", {value: now}, {value: {$ctVlanTarget}});";
            }
            if ($this->pathExistsInTree($params, "{$fullPath}.X_CT-COM_VLANMode")) {
                $modeNode = $this->getParamNode($params, "{$fullPath}.X_CT-COM_VLANMode") ?? [];
                $resolvedMode = $this->resolveVlanModeWriteValue($modeNode, ($vlanEnabled && $vlanId > 0), null);
                $modeJsVal = is_string($resolvedMode) ? ('"' . addslashes($resolvedMode) . '"') : (int) $resolvedMode;
                $ctLeavesJs[] = "declare(pppPath + \".X_CT-COM_VLANMode\", {value: now}, {value: {$modeJsVal}});";
            }
        }
        $ctScriptBlock = implode("\n        ", $ctLeavesJs);

        $credScript = '';
        if ($mode === 'pppoe_route' && $username !== '') {
            $credScript .= "declare(pppPath + \".Username\", {value: now}, {value: \"{$username}\"});\n";
            if ($password !== '') {
                $credScript .= "declare(pppPath + \".Password\", {value: now}, {value: \"{$password}\"});\n";
            }
        }

        $script = <<<JS
const now = Date.now();
declare("{$fullPath}.Enable", {value: now}, {value: false});
declare("{$fullPath}", null, {path: 0});

let basePath = "{$parentPath}";
let pppPath = basePath + ".{$connObj}.1";
declare(pppPath, {path: 1}, {path: 1});
declare(pppPath + ".Enable", {value: now}, {value: true});
declare(pppPath + ".ConnectionType", {value: now}, {value: "{$connType}"});
declare(pppPath + ".NATEnabled", {value: now}, {value: {$natStr}});
declare(pppPath + ".Name", {value: now}, {value: "{$wanName}"});

if ("{$vendor}".includes("fiberhome")) {
    declare(pppPath + ".{$fhWan['service_list_param']}", {value: now}, {value: "{$escapedService}"});
    if ("{$escapedBind}" !== "") declare(pppPath + ".{$fhWan['port_bind_param']}", {value: now}, {value: "{$escapedBind}"});
    if ({$vlanEnabledStr} && {$vlanId} > 0) {
        declare(pppPath + ".{$fhWan['vlan_enable_write_param']}", {value: now}, {value: true});
        declare(pppPath + ".{$fhWan['vlan_write_param']}", {value: now}, {value: {$vlanId}});
        declare(basePath + ".X_FH_WANGponLinkConfig.{$fhWan['vlan_param']}", {value: now}, {value: {$vlanId}});
        declare(basePath + ".X_FH_WANGponLinkConfig.Mode", {value: now}, {value: 1});
    } else {
        declare(pppPath + ".{$fhWan['vlan_enable_write_param']}", {value: now}, {value: false});
        declare(pppPath + ".{$fhWan['vlan_write_param']}", {value: now}, {value: 0});
        declare(basePath + ".X_FH_WANGponLinkConfig.{$fhWan['vlan_param']}", {value: now}, {value: 0});
    }
} else if ("{$vendor}".includes("huawei")) {
    declare(pppPath + ".{$hwWan['service_list_alias_param']}", {value: now}, {value: "{$escapedService}"});
    if ("{$escapedBind}" !== "") {
{$hwBindJs}
    }
    if ({$vlanEnabledStr} && {$vlanId} > 0) {
        declare(basePath + ".WANEthernetLinkConfig.{$hwWan['vlan_param']}", {value: now}, {value: {$vlanId}});
        declare(basePath + ".WANEthernetLinkConfig.Mode", {value: now}, {value: 2});
        declare(pppPath + ".{$hwWan['vlan_param']}", {value: now}, {value: {$vlanId}});
    } else {
        declare(basePath + ".WANEthernetLinkConfig.{$hwWan['vlan_param']}", {value: now}, {value: 0});
        declare(basePath + ".WANEthernetLinkConfig.Mode", {value: now}, {value: 1});
    }
} else if ("{$vendor}".includes("zte")) {
    let isCtVlan = {$useCtComVlanJs};
    if (isCtVlan) {
        {$ctScriptBlock}
    } else {
        declare(pppPath + ".{$zteWan['service_list_param']}", {value: now}, {value: "{$escapedService}"});
        if ({$vlanEnabledStr} && {$vlanId} > 0) {
            declare(pppPath + ".{$zteWan['vlan_param']}", {value: now}, {value: {$vlanId}});
            declare(pppPath + ".{$zteWan['vlan_enable_param']}", {value: now}, {value: {$zteVlanEnOnJs}});
            {$zteParentVlanOnJs}
        } else {
            declare(pppPath + ".{$zteWan['vlan_enable_param']}", {value: now}, {value: {$zteVlanEnOffJs}});
            declare(pppPath + ".{$zteWan['vlan_param']}", {value: now}, {value: 0});
            {$zteParentVlanOffJs}
        }
    }
    if ("{$escapedBind}" !== "") {
        {$zteBindInlineJs}
{$zteBindRowJs}
    }
{$zteL2bJs}
} else {
    if ({$vlanEnabledStr} && {$vlanId} > 0) {
        declare(pppPath + ".VLANEnable", {value: now}, {value: true});
        declare(pppPath + ".VLANID", {value: now}, {value: {$vlanId}});
    } else {
        declare(pppPath + ".VLANEnable", {value: now}, {value: false});
        declare(pppPath + ".VLANID", {value: now}, {value: 0});
    }
}

{$credScript}
JS;

        $cleanUuid = preg_replace('/[^a-zA-Z0-9_-]/', '_', $realDeviceId);
        $provName = 'temp_recreate_wan_' . $cleanUuid;
        $this->driver->upsertProvision($provName, $script);
        $dispatched = $this->driver->addProvisionTask($realDeviceId, $provName);

        try {
            $this->driver->summonDeviceResult($realDeviceId);
        } catch (\Throwable) {}

        return $dispatched;
    }

    /**
     * Persist ZTE TR-098 WAN edits through a GenieACS provision (declare) instead of the
     * all-or-nothing setParameterValues RPC. This mirrors the server-side recipe: each leaf is
     * declared idempotently (retried on every Inform, tolerant of individual rejections) and the
     * authoritative InternetGatewayDevice.X_ZTE-COM_PortBinding.{n} row is created when missing.
     *
     * @param array<string, mixed> $parameters Typed leaf writes already filtered for writability.
     * @param array<string, string> $xsdTypeOverrides Map of path => xsd type for literal rendering.
     */
    private function dispatchZteWanViaProvision(
        string $realDeviceId,
        string $fullPath,
        array $parameters,
        array $xsdTypeOverrides,
        string $bindString,
        array $params = []
    ): array {
        $script = $this->buildZteWanProvisionScript($parameters, $xsdTypeOverrides, $fullPath, $bindString, $params);
        $cleanUuid = preg_replace('/[^a-zA-Z0-9_-]/', '_', $realDeviceId);
        $provName = 'temp_update_wan_' . $cleanUuid;
        $this->driver->upsertProvision($provName, $script);
        $dispatched = $this->driver->addProvisionTask($realDeviceId, $provName);

        try {
            $this->driver->summonDeviceResult($realDeviceId);
        } catch (\Throwable) {}

        $err = $dispatched ? null : (method_exists($this->driver, 'getLastError') ? $this->driver->getLastError() : null);

        return [
            'success' => (bool) $dispatched,
            'message' => $dispatched
                ? 'Perubahan WAN dikirim via Provision GenieACS (tahan reject parsial).'
                : ('Gagal mengirim perubahan WAN ke GenieACS' . ($err ? ': ' . $err : '.')),
        ];
    }

    /**
     * Ensure a ZTE global port-binding row exists in InternetGatewayDevice.X_ZTE-COM_PortBinding.{n}
     * using real TR-069 AddObject + SetParameterValues RPCs.
     *
     * GenieACS 1.2+ provision scripts cannot create numbered instances with
     * `declare("...PortBinding.1", {path: 1}, {path: 1})`, which leaves the table at cocok=0 when
     * no row exists yet. Calling addObject directly on the collection obtains the real CPE instance
     * number so WANInterface and LANInterface are written deterministically.
     *
     * @param array<string, mixed> $params Pre-write device parameter tree.
     * @return array{attempted: bool, created_instance: int|string|null, error: ?string}
     */
    private function ensureZtePortBindingRow(
        string $realDeviceId,
        string $fullPath,
        string $bindString,
        array $params = []
    ): array {
        $outcome = ['attempted' => false, 'created_instance' => null, 'error' => null];
        if ($bindString === '') {
            return $outcome;
        }

        $table = $params['InternetGatewayDevice']['X_ZTE-COM_PortBinding'] ?? null;
        if (!is_array($table)) {
            return $outcome;
        }

        $tableReadOnly = array_key_exists('_writable', $table) && $table['_writable'] === false;
        $cleanFullPath = rtrim(trim($fullPath), '.');
        $matchedIndexes = $this->resolveZteBindingTableIndexes($params, $cleanFullPath);

        // Preserve trailing-dot convention if existing rows on this firmware use one.
        $useTrailingDot = false;
        foreach ($table as $k => $node) {
            if (!is_numeric($k) || !is_array($node)) {
                continue;
            }
            $existingWan = trim((string) ($node['WANInterface']['_value'] ?? ''));
            if ($existingWan !== '' && str_ends_with($existingWan, '.')) {
                $useTrailingDot = true;
                break;
            }
        }
        $wanIfValue = $useTrailingDot ? "{$cleanFullPath}." : $cleanFullPath;

        // 1. Existing row matches this WAN: update LANInterface directly.
        if (!empty($matchedIndexes)) {
            $idx = $matchedIndexes[0];
            $outcome['attempted'] = true;
            try {
                $this->dispatchSetParameters(
                    $realDeviceId,
                    ["InternetGatewayDevice.X_ZTE-COM_PortBinding.{$idx}.LANInterface" => $bindString],
                    ["InternetGatewayDevice.X_ZTE-COM_PortBinding.{$idx}.LANInterface" => 'xsd:string']
                );
                $outcome['created_instance'] = $idx;
            } catch (\Throwable $e) {
                $outcome['error'] = 'Update baris X_ZTE-COM_PortBinding.' . $idx . ' gagal: ' . $e->getMessage();
                Log::warning("AcsWanManagerService: {$outcome['error']} ({$realDeviceId})");
            }
            return $outcome;
        }

        // 2. No matching row: skip addObject only when table is explicitly read-only.
        if ($tableReadOnly) {
            $outcome['error'] = 'Tabel X_ZTE-COM_PortBinding bersifat read-only (_writable=false)';
            return $outcome;
        }

        $outcome['attempted'] = true;
        $targetIdx = null;
        try {
            $addRes = $this->driver->addObject($realDeviceId, 'InternetGatewayDevice.X_ZTE-COM_PortBinding');
            if (is_array($addRes)) {
                if (!empty($addRes['success'])) {
                    $data = is_array($addRes['data'] ?? null) ? $addRes['data'] : [];
                    $inst = $data['instance'] ?? $data['instanceNumber'] ?? null;
                    if (is_numeric($inst) && (int) $inst > 0) {
                        $targetIdx = (int) $inst;
                    }
                } else {
                    $err = trim((string) ($addRes['error'] ?? 'addObject ditolak ONU'));
                    $outcome['error'] = 'AddObject X_ZTE-COM_PortBinding gagal: ' . $err;
                    Log::warning("AcsWanManagerService: {$outcome['error']} ({$realDeviceId})");
                }
            }
        } catch (\Throwable $e) {
            $outcome['error'] = 'AddObject X_ZTE-COM_PortBinding exception: ' . $e->getMessage();
            Log::warning("AcsWanManagerService: {$outcome['error']} ({$realDeviceId})");
        }

        // If addObject returned 202 (no instance in response), refresh table and pick the new empty row.
        if ($targetIdx === null && $outcome['error'] === null) {
            try {
                if (method_exists($this->driver, 'waitForTasksCompletion')) {
                    $this->driver->waitForTasksCompletion($realDeviceId, 3000, 500);
                }
                $this->driver->refreshObject($realDeviceId, 'InternetGatewayDevice.X_ZTE-COM_PortBinding');
                $freshParams = $this->driver->getDeviceParameters($realDeviceId);
                $freshMatched = $this->resolveZteBindingTableIndexes($freshParams, $cleanFullPath);
                if (!empty($freshMatched)) {
                    $targetIdx = $freshMatched[0];
                } else {
                    $freshTable = $freshParams['InternetGatewayDevice']['X_ZTE-COM_PortBinding'] ?? [];
                    if (is_array($freshTable)) {
                        $existingNumeric = array_filter(array_keys($table), 'is_numeric');
                        foreach ($freshTable as $k => $node) {
                            if (!is_numeric($k) || !is_array($node)) {
                                continue;
                            }
                            $wVal = trim((string) ($node['WANInterface']['_value'] ?? ''));
                            if ($wVal === '' || !in_array($k, $existingNumeric, true)) {
                                $targetIdx = (int) $k;
                                break;
                            }
                        }
                    }
                }
            } catch (\Throwable) {
            }
        }

        if ($targetIdx === null) {
            if ($outcome['error'] === null) {
                $outcome['error'] = 'AddObject X_ZTE-COM_PortBinding diantrikan namun nomor instance belum tersedia dari ONU';
            }
            return $outcome;
        }

        $outcome['created_instance'] = $targetIdx;
        $wanKey = "InternetGatewayDevice.X_ZTE-COM_PortBinding.{$targetIdx}.WANInterface";
        $lanKey = "InternetGatewayDevice.X_ZTE-COM_PortBinding.{$targetIdx}.LANInterface";

        try {
            $this->dispatchSetParameters(
                $realDeviceId,
                [
                    $wanKey => $wanIfValue,
                    $lanKey => $bindString,
                ],
                [
                    $wanKey => 'xsd:string',
                    $lanKey => 'xsd:string',
                ]
            );
        } catch (\Throwable $e) {
            $outcome['error'] = "SetParameterValues X_ZTE-COM_PortBinding.{$targetIdx} gagal: " . $e->getMessage();
            Log::warning("AcsWanManagerService: {$outcome['error']} ({$realDeviceId})");
        }

        return $outcome;
    }

    /**
     * Build the GenieACS provision script that declares each writable WAN leaf and reconciles the
     * ZTE global port-binding table (auto-creating a row when the WAN has no binding entry yet).
     */
    private function buildZteWanProvisionScript(
        array $parameters,
        array $xsdTypeOverrides,
        string $fullPath,
        string $bindString,
        array $params = []
    ): string {
        $lines = [];
        foreach ($parameters as $path => $value) {
            // The global port binding table is reconciled separately below so a missing row can be created.
            if (str_contains($path, 'X_ZTE-COM_PortBinding.')) {
                continue;
            }
            $literal = $this->renderJsLiteral($value, $xsdTypeOverrides[$path] ?? null);
            $lines[] = 'declare(' . json_encode((string) $path) . ', {value: now}, {value: ' . $literal . '});';
        }

        $body = implode("\n", $lines);

        $l2bBlock = $this->buildLayer2BridgingProvisionBlock($params, $bindString);
        $bindBlock = '';
        $zteTableNode = $params['InternetGatewayDevice']['X_ZTE-COM_PortBinding'] ?? null;
        $zteTableReadOnly = is_array($zteTableNode) && array_key_exists('_writable', $zteTableNode) && $zteTableNode['_writable'] === false;
        $hasExistingZteRow = !empty($this->resolveZteBindingTableIndexes($params, $fullPath));

        if ($bindString !== '' && (!$zteTableReadOnly || $hasExistingZteRow)) {
            $escapedBind = addslashes($bindString);
            $escapedWanPath = addslashes($fullPath);
            $createRowJs = $zteTableReadOnly
                ? 'if (target === null) { /* X_ZTE-COM_PortBinding table is read-only */ }'
                : "if (target === null) {\n        target = \"InternetGatewayDevice.X_ZTE-COM_PortBinding.\" + (maxIdx + 1);\n    }\n    declare(target, {path: 1}, {path: 1});";
            $writeRowJs = $zteTableReadOnly
                ? "if (target !== null) {\n        declare(target + \".WANInterface\", {value: now}, {value: \"{$escapedWanPath}\"});\n        declare(target + \".LANInterface\", {value: now}, {value: \"{$escapedBind}\"});\n    }"
                : "declare(target + \".WANInterface\", {value: now}, {value: \"{$escapedWanPath}\"});\n    declare(target + \".LANInterface\", {value: now}, {value: \"{$escapedBind}\"});";

            $bindBlock = <<<JS


// Port binding is authoritative in InternetGatewayDevice.X_ZTE-COM_PortBinding.{n}
// (WANInterface -> LANInterface). Reuse the existing row for this WAN, or create a new one.
if ("{$escapedBind}" !== "") {
    let bindings = declare("InternetGatewayDevice.X_ZTE-COM_PortBinding.*", {path: 1});
    let target = null;
    let maxIdx = 0;
    for (let b of bindings) {
        let idx = parseInt(b.path.split(".").pop());
        if (!isNaN(idx) && idx > maxIdx) {
            maxIdx = idx;
        }
        let wanDecl = declare(b.path + ".WANInterface", {value: 1});
        let wanVal = (wanDecl && wanDecl.value !== undefined) ? String(wanDecl.value[0] || "").replace(/\.+$/, "") : "";
        if (target === null && wanVal === "{$escapedWanPath}".replace(/\.+$/, "")) {
            target = b.path;
        }
    }
    {$createRowJs}
    {$writeRowJs}
}
JS;
        }

        // Apply Layer2Bridging BEFORE X_ZTE-COM_PortBinding so models that realise binding via
        // Layer2Bridging (F6201B / newer ZTE) still apply membership even if the legacy table faults.
        return "const now = Date.now();\n{$body}{$l2bBlock}\n{$bindBlock}";
    }

    /**
     * Render Layer2Bridging PortEnable declarations for the ZTE bridge WAN (see
     * buildLayer2BridgingWrites()). Returns an empty string when the device does not expose the
     * standard TR-098 Layer2Bridging bridge tables.
     */
    private function buildLayer2BridgingProvisionBlock(array $params, string $bindString): string
    {
        $writes = $this->buildLayer2BridgingWrites($params, $bindString);
        if (empty($writes)) {
            return '';
        }

        $lines = [
            '',
            '',
            '// ZTE F6201B (V9.3.x) realises physical port binding via the standard TR-098',
            '// InternetGatewayDevice.Layer2Bridging model (web UI: DEV.BRIDGING.BR1.BRPORT{n}), not via',
            '// X_ZTE-COM_PortBinding. Toggle the bridge port membership that matches the selection.',
        ];
        foreach ($writes as $path => $enable) {
            $lines[] = 'declare(' . json_encode((string) $path) . ', {value: now}, {value: ' . ($enable ? 'true' : 'false') . '});';
        }

        return "\n" . implode("\n", $lines);
    }

    /**
     * Build explicit InternetGatewayDevice.Layer2Bridging.Bridge.{b}.Port.{p}.PortEnable writes for
     * a ZTE bridge WAN. ZTE F6201B firmware honours the standard TR-098 Layer2Bridging model while
     * ignoring the legacy X_ZTE-COM_PortBinding table. Only ports that already exist in the device
     * tree are touched, and the target bridge is picked conservatively (single bridge containing the
     * mapped ports, or the one that also carries the WAN uplink port).
     *
     * @param array<string, mixed> $params Full device parameter tree.
     * @return array<string, bool> Map of PortEnable path => enable flag.
     */
    private function buildLayer2BridgingWrites(array $params, string $bindString): array
    {
        $selection = $this->parseBindSelection($bindString);
        if (empty($selection['lan']) && empty($selection['wlan'])) {
            return [];
        }

        $candidates = $this->resolveLayer2BridgingCandidates($params);
        if (empty($candidates)) {
            return [];
        }

        $writes = [];
        foreach ($candidates as $entry) {
            foreach ($entry['ports'] as $path => $target) {
                if ($target === null) {
                    continue;
                }
                [$kind, $num] = $target;
                $writes["{$path}.PortEnable"] = in_array($num, $selection[$kind], true);
            }
        }

        return $writes;
    }

    /**
     * Pick the single TR-098 Layer2Bridging bridge that carries the physical port-binding ports and
     * return its Port entries (path => [kind, index]). Returns an empty array when the device does
     * not expose a usable bridge (no Layer2Bridging tree, ambiguous candidate, or several uplinks).
     *
     * @param array<string, mixed> $params Full device parameter tree.
     * @return array<int|string, array{ports: array<string, array{0: string, 1: int}|null>, uplink: bool, mapped: int}>
     */
    private function resolveLayer2BridgingCandidates(array $params): array
    {
        $bridges = $params['InternetGatewayDevice']['Layer2Bridging']['Bridge'] ?? null;
        if (!is_array($bridges)) {
            return [];
        }

        $found = [];
        foreach ($bridges as $bIdx => $bNode) {
            if (!is_numeric($bIdx) || !is_array($bNode)) {
                continue;
            }
            $ports = $bNode['Port'] ?? null;
            if (!is_array($ports)) {
                continue;
            }

            $entry = ['ports' => [], 'uplink' => false, 'mapped' => 0];
            foreach ($ports as $pIdx => $pNode) {
                if (!is_numeric($pIdx) || !is_array($pNode)) {
                    continue;
                }
                $nameRaw = $pNode['PortName']['_value'] ?? ($pNode['PortName'] ?? '');
                $target = $this->mapBridgePortName(is_string($nameRaw) ? $nameRaw : '');
                $entry['ports']["InternetGatewayDevice.Layer2Bridging.Bridge.{$bIdx}.Port.{$pIdx}"] = $target;
                if ($target === null) {
                    $entry['uplink'] = true;
                } else {
                    $entry['mapped']++;
                }
            }

            if (!empty($entry['ports'])) {
                $found[$bIdx] = $entry;
            }
        }

        $candidates = array_filter($found, fn ($b) => $b['mapped'] > 0);
        if (count($candidates) !== 1) {
            $withUplink = array_filter($candidates, fn ($b) => $b['uplink']);
            if (count($withUplink) !== 1) {
                return [];
            }
            $candidates = $withUplink;
        }

        return $candidates;
    }

    /**
     * Derive the currently applied LAN/WLAN selection from the TR-098 Layer2Bridging PortEnable
     * flags. ZTE F6201B realises physical port binding there instead of the inline leaf / global
     * table, so this is the authoritative read-back source when the inline source is empty.
     *
     * @param array<string, mixed> $params Full device parameter tree.
     * @return array{lan: int[], wlan: int[]}|null null when no usable Layer2Bridging tree exists.
     */
    private function readLayer2BridgingSelection(array $params): ?array
    {
        $candidates = $this->resolveLayer2BridgingCandidates($params);
        if (empty($candidates)) {
            return null;
        }

        $lan = [];
        $wlan = [];
        foreach ($candidates as $entry) {
            foreach ($entry['ports'] as $path => $target) {
                if ($target === null) {
                    continue;
                }
                $node = $this->getParamNode($params, "{$path}.PortEnable");
                $enabled = $node['_value'] ?? null;
                if ($enabled === null || !filter_var($enabled, FILTER_VALIDATE_BOOLEAN)) {
                    continue;
                }
                [$kind, $num] = $target;
                if ($kind === 'lan') {
                    $lan[] = $num;
                } else {
                    $wlan[] = $num;
                }
            }
        }

        return [
            'lan' => array_values(array_unique($lan)),
            'wlan' => array_values(array_unique($wlan)),
        ];
    }

    /**
     * Map a TR-098 Layer2Bridging port name to a logical LAN/WLAN target. Handles ZTE positional
     * BRPORT names (from the F6201B web UI: LAN1-4 => BRPORT2-5, SSID1-8 => BRPORT6-13) as well as
     * plain LAN{n} / ETH{n} / SSID{n} / WLAN{n} / WIFI{n} names.
     *
     * @return array{0: string, 1: int}|null [kind, index] or null for the WAN uplink / reserved ports.
     */
    private function mapBridgePortName(string $name): ?array
    {
        $norm = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $name) ?? '');
        if ($norm === '') {
            return null;
        }

        if (preg_match('/^(?:LAN|ETH)(\d+)$/', $norm, $m)) {
            return ['lan', (int) $m[1]];
        }
        if (preg_match('/^(?:SSID|WLAN|WIFI)(\d+)$/', $norm, $m)) {
            return ['wlan', (int) $m[1]];
        }
        if (preg_match('/^BRPORT(\d+)$/', $norm, $m)) {
            $key = (int) $m[1];
            if ($key >= 2 && $key <= 5) {
                return ['lan', $key - 1];
            }
            if ($key >= 6 && $key <= 13) {
                return ['wlan', $key - 5];
            }
            return null; // BRPORT1 (reserved) / BRPORT14 (WAN uplink)
        }

        return null;
    }

    /**
     * Parse a binding string (interface paths from buildBindString(), or short names from a custom
     * binding) into the selected LAN and Wi-Fi indexes.
     *
     * @return array{lan: int[], wlan: int[]}
     */
    private function parseBindSelection(string $bindString): array
    {
        $lan = [];
        $wlan = [];

        foreach (preg_split('/[,\s]+/', trim($bindString)) ?: [] as $token) {
            $token = trim($token);
            if ($token === '') {
                continue;
            }
            if (preg_match('/(?:LANEthernetInterfaceConfig|Ethernet\.Interface)\.(\d+)/i', $token, $m)) {
                $lan[] = (int) $m[1];
            } elseif (preg_match('/WLANConfiguration\.(\d+)/i', $token, $m)) {
                $wlan[] = (int) $m[1];
            } elseif (preg_match('/^LAN(\d+)Enable$/i', $token, $m)) {
                // Huawei X_HW_LANBIND child (Lan1Enable -> LAN1)
                $lan[] = (int) $m[1];
            } elseif (preg_match('/^(?:SSID|WLAN)(\d+)Enable$/i', $token, $m)) {
                // Huawei X_HW_LANBIND child (SSID1Enable -> SSID1)
                $wlan[] = (int) $m[1];
            } elseif (preg_match('/^LAN(\d+)$/i', $token, $m)) {
                $lan[] = (int) $m[1];
            } elseif (preg_match('/^(?:SSID|WLAN)(\d+)$/i', $token, $m)) {
                $wlan[] = (int) $m[1];
            }
        }

        return [
            'lan' => array_values(array_unique($lan)),
            'wlan' => array_values(array_unique($wlan)),
        ];
    }

    /**
     * Read the port binding back from the device and compare it with the requested selection.
     * GenieACS only acknowledges that a task was queued (HTTP 202), so a successful dispatch is not
     * proof the CPE applied the LAN/WLAN membership. The device tree is re-read and a stale cache is
     * distinguished from a genuine rejection via the Inform freshness gate.
     *
     * @return array{state: string, desired: array{lan: int[], wlan: int[]}, actual: array{lan: int[], wlan: int[]}, desired_label: string, actual_label: string}
     */
    private function verifyPortBindingApplied(
        string $realDeviceId,
        string $fullPath,
        string $bindString,
        string $vendor,
        int $sinceEpoch
    ): array {
        $desired = $this->parseBindSelection($bindString);
        $desiredLabel = $this->formatBindSelection($desired);

        // Flush pending GenieACS tasks so the read-back does not return the pre-write tree.
        try {
            if (method_exists($this->driver, 'waitForTasksCompletion')) {
                $this->driver->waitForTasksCompletion($realDeviceId, 3000, 500);
            }
        } catch (\Throwable) {
        }

        try {
            $params = $this->driver->getDeviceParameters($realDeviceId);
        } catch (\Throwable) {
            $params = [];
        }

        $stale = [
            'state' => 'stale',
            'desired' => $desired,
            'actual' => ['lan' => [], 'wlan' => []],
            'desired_label' => $desiredLabel,
            'actual_label' => '(belum dibaca)',
        ];

        if (empty($params)) {
            return $stale;
        }

        // Freshness gate: without an Inform after the write, the tree is still the pre-write state,
        // so any difference is inconclusive rather than a rejection.
        $lastInform = $params['_lastInform'] ?? null;
        if (empty($lastInform)) {
            return $stale;
        }
        try {
            if (\Illuminate\Support\Carbon::parse($lastInform)->getTimestamp() < ($sinceEpoch - 1)) {
                return $stale;
            }
        } catch (\Throwable) {
        }

        $actualBind = '';
        foreach (AcsTelemetryParser::parseWanTree($params, $vendor) as $wan) {
            if (($wan['fullPath'] ?? null) === $fullPath) {
                $actualBind = (string) ($wan['port_bind'] ?? '');
                break;
            }
        }

        $actual = $this->parseBindSelection($actualBind);

        // ZTE stores the authoritative physical port binding in the global
        // InternetGatewayDevice.X_ZTE-COM_PortBinding.{n} table, while the inline
        // X_ZTE-COM_LanInterface leaf is frequently read-only and stays empty even after a
        // successful table write. The parser prefers the inline leaf, so consult the table
        // explicitly — otherwise a successful write is reported as a rejection.
        if ($vendor === 'zte' && empty($actual['lan']) && empty($actual['wlan'])) {
            $tableSelection = $this->readZteBindingTableSelection($params, $fullPath);
            if ($tableSelection !== null) {
                $actual = $tableSelection;
            }
        }

        // A bind leaf may be present yet never reported by the ONU (incomplete Inform). The
        // difference is then inconclusive, so report pending rather than a rejection.
        if (empty($actual['lan']) && empty($actual['wlan']) && $this->bindingLeavesUnreported($params, $fullPath)) {
            return $stale;
        }

        // ZTE F6201B applies binding via the TR-098 Layer2Bridging model rather than the inline leaf
        // or the X_ZTE-COM_PortBinding table, so fall back to reading the bridge port membership.
        if (empty($actual['lan']) && empty($actual['wlan'])) {
            $l2b = $this->readLayer2BridgingSelection($params);
            if ($l2b !== null) {
                $actual = $l2b;
            }
        }

        // Newer ZTE firmware (e.g. F672Y) often keeps inline leaves read-only or absent and
        // applies binding asynchronously via X_ZTE-COM_PortBinding / Layer2Bridging. If neither
        // authoritative table is present in the fetched tree and no inline leaf is writable, the
        // difference is inconclusive (pending), not a confirmed ONU rejection.
        if ($vendor === 'zte' && empty($actual['lan']) && empty($actual['wlan']) && $this->zteBindingSourceUnavailable($params, $fullPath)) {
            return $stale;
        }

        sort($desired['lan']);
        sort($desired['wlan']);
        sort($actual['lan']);
        sort($actual['wlan']);

        $applied = $desired['lan'] === $actual['lan'] && $desired['wlan'] === $actual['wlan'];

        $diagParts = [];
        if ($vendor === 'zte') {
            $inlineNode = $this->getParamNode($params, "{$fullPath}.X_ZTE-COM_LanInterface");
            if (is_array($inlineNode)) {
                $diagParts[] = 'inline X_ZTE-COM_LanInterface=' . (($inlineNode['_writable'] ?? true) === false ? 'RO' : 'RW');
            }
            $zteTbl = $params['InternetGatewayDevice']['X_ZTE-COM_PortBinding'] ?? null;
            if (is_array($zteTbl)) {
                $matchedRows = count($this->resolveZteBindingTableIndexes($params, $fullPath));
                $tblPerm = array_key_exists('_writable', $zteTbl)
                    ? ($zteTbl['_writable'] ? 'RW' : 'RO')
                    : '?';
                $rowSamples = [];
                $totalRows = 0;
                foreach ($zteTbl as $rk => $rv) {
                    if (!is_numeric($rk) || !is_array($rv)) {
                        continue;
                    }
                    $totalRows++;
                    if (count($rowSamples) < 3) {
                        $wVal = trim((string) ($rv['WANInterface']['_value'] ?? '(kosong)'));
                        $rowSamples[] = "{$rk}={$wVal}";
                    }
                }
                $sampleStr = ($matchedRows === 0 && !empty($rowSamples))
                    ? ', isi: ' . implode('; ', $rowSamples)
                    : '';
                $diagParts[] = "tabel X_ZTE-COM_PortBinding ({$tblPerm}, total={$totalRows}, cocok={$matchedRows}{$sampleStr})";
            }
            $l2bCount = count($this->resolveLayer2BridgingCandidates($params));
            if ($l2bCount > 0) {
                $diagParts[] = "Layer2Bridging (bridge={$l2bCount})";
            }
        }
        $recentFault = null;
        if (!app()->runningUnitTests() && !($this->driver instanceof \Mockery\MockInterface) && method_exists($this->driver, 'inspectRecentSetFault')) {
            try {
                $recentFault = $this->driver->inspectRecentSetFault($realDeviceId, $sinceEpoch, 0);
            } catch (\Throwable) {
                $recentFault = null;
            }
        }

        return [
            'state' => $applied ? 'applied' : 'mismatch',
            'desired' => $desired,
            'actual' => $actual,
            'desired_label' => $desiredLabel,
            'actual_label' => $this->formatBindSelection($actual) !== '' ? $this->formatBindSelection($actual) : '(kosong)',
            'diagnostics' => implode(', ', $diagParts),
            'fault' => $recentFault,
        ];
    }

    /**
     * Read the physical port binding of a WAN from the authoritative ZTE global table
     * InternetGatewayDevice.X_ZTE-COM_PortBinding.{n} (WANInterface -> LANInterface).
     *
     * @param array<string, mixed> $params Full device parameter tree.
     * @return array{lan: int[], wlan: int[]}|null null when the table holds no usable row for this WAN.
     */
    private function readZteBindingTableSelection(array $params, string $fullPath): ?array
    {
        foreach ($this->resolveZteBindingTableIndexes($params, $fullPath) as $idx) {
            $lanIf = (string) ($this->getParamValue($params, "InternetGatewayDevice.X_ZTE-COM_PortBinding.{$idx}.LANInterface") ?? '');
            $selection = $this->parseBindSelection($lanIf);
            if (!empty($selection['lan']) || !empty($selection['wlan'])) {
                return $selection;
            }
        }

        return null;
    }

    /**
     * Format a parsed binding selection (LAN/SSID indexes) into a short human-readable label.
     *
     * @param array{lan: int[], wlan: int[]} $selection
     */
    private function formatBindSelection(array $selection): string
    {
        $parts = [];
        foreach ($selection['lan'] as $n) {
            $parts[] = "LAN{$n}";
        }
        foreach ($selection['wlan'] as $n) {
            $parts[] = "SSID{$n}";
        }

        return implode(', ', $parts);
    }

    /**
     * Map a bind string to the Huawei X_HW_LANBIND per-port boolean children.
     * The object's children are the SSOT from GenieAcsSetupDefault (Lan1..4Enable, SSID1..4Enable).
     *
     * @return array<string, bool> Map of child name => enable flag.
     */
    private function huaweiPortBindingMap(string $bindString): array
    {
        $selection = $this->parseBindSelection($bindString);
        $map = [];
        foreach (self::HUAWEI_LANBIND_CHILDREN['lan'] as $i => $child) {
            $map[$child] = in_array($i + 1, $selection['lan'], true);
        }
        foreach (self::HUAWEI_LANBIND_CHILDREN['wlan'] as $i => $child) {
            $map[$child] = in_array($i + 1, $selection['wlan'], true);
        }

        return $map;
    }

    /**
     * Render GenieACS declare() lines that write the Huawei X_HW_LANBIND booleans for a base path
     * expression (e.g. the JS variable `pppPath`).
     *
     * @param array<string, bool> $children Map of child name => enable flag (see huaweiBindChildrenToWrite()).
     */
    private function renderHuaweiBindDeclares(string $pathExpr, array $children): string
    {
        $lines = [];
        foreach ($children as $child => $on) {
            $lines[] = 'declare(' . $pathExpr . ' + ".X_HW_LANBIND.' . $child . '", {value: now}, {value: ' . ($on ? 'true' : 'false') . '});';
        }

        return implode("\n", $lines);
    }

    /**
     * Resolve Huawei service-list leaf name exposed on existing WAN connections (X_HW_SERVICELIST
     * vs X_HW_ServiceList). Falls back to the catalog alias when no connection can be probed.
     */
    private function huaweiServiceListLeaf(array $params, bool $hasWanTree, string $defaultLeaf): string
    {
        if (!$hasWanTree) {
            return $defaultLeaf;
        }

        $anyConn = false;
        foreach ($this->iterateWanConnections($params) as $conn) {
            $anyConn = true;
            foreach (['X_HW_SERVICELIST', 'X_HW_ServiceList'] as $candidate) {
                if (array_key_exists($candidate, $conn) && ($conn[$candidate]['_writable'] ?? true) !== false) {
                    return $candidate;
                }
            }
        }

        return $anyConn ? '' : $defaultLeaf;
    }

    /**
     * Resolve whether Huawei WANEthernetLinkConfig VLAN/Mode leaves and inline X_HW_VLAN are
     * exposed as writable on existing populated WANConnectionDevice/WAN connections.
     *
     * @return array{link_vlan: bool, link_mode: bool, conn_vlan: bool}
     */
    private function huaweiVlanLeafSupport(array $params, bool $hasWanTree, string $vlanLeaf): array
    {
        $default = ['link_vlan' => true, 'link_mode' => true, 'conn_vlan' => true];
        if (!$hasWanTree) {
            return $default;
        }

        $anyPopulatedCd = false;
        $linkVlan = false;
        $linkMode = false;
        $connVlan = false;

        foreach ($params['InternetGatewayDevice']['WANDevice'] ?? [] as $wdNode) {
            if (!is_array($wdNode)) {
                continue;
            }
            foreach ($wdNode['WANConnectionDevice'] ?? [] as $cdNode) {
                if (!is_array($cdNode)) {
                    continue;
                }
                $hasConn = (!empty($cdNode['WANPPPConnection']) && is_array($cdNode['WANPPPConnection']))
                    || (!empty($cdNode['WANIPConnection']) && is_array($cdNode['WANIPConnection']));
                if (!$hasConn) {
                    continue;
                }
                $anyPopulatedCd = true;
                $ethLink = $cdNode['WANEthernetLinkConfig'] ?? null;
                if (is_array($ethLink)) {
                    $lvNode = $ethLink[$vlanLeaf] ?? null;
                    if (is_array($lvNode) && ($lvNode['_writable'] ?? true) !== false) {
                        $linkVlan = true;
                    }
                    $lmNode = $ethLink['Mode'] ?? null;
                    if (is_array($lmNode) && ($lmNode['_writable'] ?? true) !== false && ($lmNode['_type'] ?? null) !== 'xsd:string') {
                        $linkMode = true;
                    }
                }
                foreach (['WANPPPConnection', 'WANIPConnection'] as $slot) {
                    foreach ($cdNode[$slot] ?? [] as $conn) {
                        $cvNode = is_array($conn) ? ($conn[$vlanLeaf] ?? null) : null;
                        if (is_array($cvNode) && ($cvNode['_writable'] ?? true) !== false) {
                            $connVlan = true;
                        }
                    }
                }
            }
        }

        if (!$anyPopulatedCd) {
            return $default;
        }

        return [
            'link_vlan' => $linkVlan,
            'link_mode' => $linkMode,
            'conn_vlan' => $connVlan,
        ];
    }

    /**
     * Detect CWMP faults where isolating binding writes from core WAN parameters prevents an
     * all-or-nothing rollback (common on Huawei cwmp.9002: Internal error).
     */
    private function isIsolatableCwmpFault(string $message): bool
    {
        return (bool) preg_match('/cwmp\.(9002|9003|9005|9006|9007|9008)|internal error|invalid parameter|non-writable/i', $message);
    }

    /**
     * Build Huawei X_HW_LANBIND boolean map including optional dual-band SSID5..8Enable children
     * when those nodes actually exist in the device tree.
     *
     * @return array<string, bool>
     */
    private function huaweiBindChildrenToWriteExtended(array $params, string $fullPath, string $bindString, bool $hasWanTree, string $bindBaseParam): array
    {
        $children = $this->huaweiBindChildrenToWrite($params, $fullPath, $bindString, $hasWanTree, $bindBaseParam);
        if (!$hasWanTree || !$this->pathExistsInTree($params, $fullPath)) {
            return $children;
        }

        $selection = $this->parseBindSelection($bindString);
        $base = "{$fullPath}.{$bindBaseParam}";
        foreach (['SSID5Enable' => 5, 'SSID6Enable' => 6, 'SSID7Enable' => 7, 'SSID8Enable' => 8] as $child => $idx) {
            if ($this->pathExistsInTree($params, "{$base}.{$child}")) {
                $children[$child] = in_array($idx, $selection['wlan'], true);
            }
        }

        return $children;
    }

    /**
     * Resolve the Huawei X_HW_LANBIND child writes for a WAN, filtered to the children the ONU
     * actually exposes. Writing an unknown child makes Huawei reject the whole SetParameterValues
     * batch with cwmp.9002, which also discards the VLAN / username edit in the same request.
     *
     * @return array<string, bool> Map of child name => enable flag.
     */
    private function huaweiBindChildrenToWrite(array $params, string $fullPath, string $bindString, bool $hasWanTree, string $bindBaseParam): array
    {
        $map = $this->huaweiPortBindingMap($bindString);

        // No tree fetched (e.g. unit mocks): preserve the legacy behaviour of writing every child.
        if (!$hasWanTree) {
            return $map;
        }

        if ($this->pathExistsInTree($params, $fullPath)) {
            // Existing connection: write only the children this WAN actually exposes.
            $base = "{$fullPath}.{$bindBaseParam}";

            return array_filter(
                $map,
                fn (bool $on, string $child): bool => $this->pathExistsInTree($params, "{$base}.{$child}"),
                ARRAY_FILTER_USE_BOTH
            );
        }

        // New connection: the object is created together with it, but only on firmware that exposes
        // the per-port booleans. Probe an existing WAN; otherwise skip so the write is not rejected.
        return $this->huaweiLanbindSupported($params, $bindBaseParam) ? $map : [];
    }

    /**
     * Whether the ONU exposes the Huawei X_HW_LANBIND per-port boolean model on any WAN connection.
     * A device that reports the object without children (or not at all) rejects those children with
     * cwmp.9002, so they must not be written.
     */
    private function huaweiLanbindSupported(array $params, string $bindBaseParam): bool
    {
        $children = array_merge(self::HUAWEI_LANBIND_CHILDREN['lan'], self::HUAWEI_LANBIND_CHILDREN['wlan']);

        foreach ($params['InternetGatewayDevice']['WANDevice'] ?? [] as $wanDevice) {
            if (!is_array($wanDevice)) {
                continue;
            }
            foreach ($wanDevice['WANConnectionDevice'] ?? [] as $connDevice) {
                if (!is_array($connDevice)) {
                    continue;
                }
                foreach (['WANPPPConnection', 'WANIPConnection'] as $connObj) {
                    foreach ($connDevice[$connObj] ?? [] as $conn) {
                        $bind = is_array($conn) ? ($conn[$bindBaseParam] ?? null) : null;
                        if (!is_array($bind)) {
                            continue;
                        }
                        foreach ($children as $child) {
                            if (array_key_exists('_value', $bind[$child] ?? [])) {
                                return true;
                            }
                        }
                    }
                }
            }
        }

        return false;
    }

    /**
     * Render the GenieACS JS that reconciles the authoritative ZTE port-binding table
     * InternetGatewayDevice.X_ZTE-COM_PortBinding.{n} (WANInterface -> LANInterface): reuse the row
     * of this WAN or create a new one. Returns an empty string when no binding was requested.
     *
     * @param string $wanPathExpr JS expression yielding the WAN connection path (e.g. `pppPath`).
     */
    private function buildZteBindRowJs(string $wanPathExpr, string $escapedBind): string
    {
        if ($escapedBind === '') {
            return '';
        }

        return <<<JS
    let zteBindings = declare("InternetGatewayDevice.X_ZTE-COM_PortBinding.*", {path: 1});
    let zteTarget = null;
    let zteMaxIdx = 0;
    for (let b of zteBindings) {
        let bIdx = parseInt(b.path.split(".").pop());
        if (!isNaN(bIdx) && bIdx > zteMaxIdx) zteMaxIdx = bIdx;
        let wanDecl = declare(b.path + ".WANInterface", {value: 1});
        let wanVal = (wanDecl && wanDecl.value !== undefined) ? String(wanDecl.value[0] || "").replace(/\.+$/, "") : "";
        if (zteTarget === null && wanVal === String({$wanPathExpr} || "").replace(/\.+$/, "")) zteTarget = b.path;
    }
    if (zteTarget === null) {
        zteTarget = "InternetGatewayDevice.X_ZTE-COM_PortBinding." + (zteMaxIdx + 1);
    }
    declare(zteTarget, {path: 1}, {path: 1});
    declare(zteTarget + ".WANInterface", {value: now}, {value: {$wanPathExpr}});
    declare(zteTarget + ".LANInterface", {value: now}, {value: "{$escapedBind}"});
JS;
    }

    /**
     * Iterate every WAN PPP/IP connection node in the device tree.
     *
     * @param array<string, mixed> $params Full device parameter tree.
     * @return \Generator<int, array<string, mixed>>
     */
    private function iterateWanConnections(array $params): \Generator
    {
        foreach ($params['InternetGatewayDevice']['WANDevice'] ?? [] as $wanDevice) {
            if (!is_array($wanDevice)) {
                continue;
            }
            foreach ($wanDevice['WANConnectionDevice'] ?? [] as $connDevice) {
                if (!is_array($connDevice)) {
                    continue;
                }
                foreach (['WANPPPConnection', 'WANIPConnection'] as $connObj) {
                    foreach ($connDevice[$connObj] ?? [] as $conn) {
                        if (is_array($conn)) {
                            yield $conn;
                        }
                    }
                }
            }
        }
    }

    /**
     * Filter ZTE inline port-binding leaf names down to those the ONU exposes as writable on an
     * existing WAN connection. Newer ZTE firmware (F6201B, F672Y) reports X_ZTE-COM_LanInterface as
     * read-only or drops the legacy X_ZTE-COM_PortBind leaf, and setting an unsupported leaf faults the
     * whole batch, so the authoritative X_ZTE-COM_PortBinding row is never created and the port
     * binding silently fails (same trap the update path already avoids).
     *
     * When the tree carries no WAN connection to probe, $fallback (or $candidates when null) is
     * returned so legacy behaviour is preserved when no device tree evidence exists.
     *
     * @param array<string, mixed> $params Full device parameter tree.
     * @param array<int, string> $candidates Leaf names to probe on existing WAN connections.
     * @param array<int, string>|null $fallback Canonical leaves to return when no connection can be probed.
     * @return array<int, string> Leaf names safe to write.
     */
    private function zteBindLeavesWritable(array $params, bool $hasWanTree, array $candidates, ?array $fallback = null): array
    {
        $candidates = array_values(array_unique(array_filter($candidates, fn ($c) => is_string($c) && $c !== '')));
        $defaultLeaves = $fallback !== null
            ? array_values(array_unique(array_filter($fallback, fn ($c) => is_string($c) && $c !== '')))
            : $candidates;

        if (!$hasWanTree) {
            return $defaultLeaves;
        }

        $anyConn = false;
        $writable = [];
        foreach ($this->iterateWanConnections($params) as $conn) {
            $anyConn = true;
            foreach ($candidates as $leaf) {
                $node = $conn[$leaf] ?? null;
                if (is_array($node) && ($node['_writable'] ?? true) !== false) {
                    $writable[$leaf] = true;
                }
            }
        }

        if (!$anyConn) {
            return $defaultLeaves;
        }

        return array_values(array_intersect($candidates, array_keys($writable)));
    }

    /**
     * Render GenieACS declare() statements for a filtered list of writable ZTE inline binding leaves.
     *
     * @param array<int, string> $leaves
     */
    private function renderZteInlineBindDeclares(string $pathExpr, array $leaves, string $escapedBind): string
    {
        if ($escapedBind === '' || empty($leaves)) {
            return '';
        }

        $lines = [];
        foreach ($leaves as $leaf) {
            $lines[] = 'declare(' . $pathExpr . ' + ' . json_encode('.' . $leaf) . ', {value: now}, {value: "' . $escapedBind . '"});';
        }

        return implode("\n        ", $lines);
    }

    /**
     * Resolve the value and XSD type for ZTE VLANEnable (some firmware uses xsd:boolean, others xsd:unsignedInt).
     *
     * @return array{0: bool|int, 1: string}
     */
    private function zteVlanEnableSpec(array $params, string $leaf, bool $enable): array
    {
        foreach ($this->iterateWanConnections($params) as $conn) {
            $node = $conn[$leaf] ?? null;
            if (!is_array($node)) {
                continue;
            }
            $type = $node['_type'] ?? null;
            $val = $node['_value'] ?? null;
            if ($type === 'xsd:boolean' || is_bool($val)) {
                return [$enable, 'xsd:boolean'];
            }
            if ($type === 'xsd:unsignedInt' || $type === 'xsd:int') {
                return [$enable ? 1 : 0, $type];
            }
        }

        return [$enable ? 1 : 0, 'xsd:unsignedInt'];
    }

    /**
     * Determine whether any existing populated WANConnectionDevice exposes a writable parent-level
     * leaf (e.g. X_ZTE-COM_VLANID). Empty placeholder slots carry no schema evidence, so when none
     * of the connection devices hold a WANPPPConnection/WANIPConnection yet, allow the write.
     */
    private function zteConnectionDeviceHasWritableLeaf(array $params, bool $hasWanTree, string $leaf): bool
    {
        if (!$hasWanTree || $leaf === '') {
            return true;
        }

        $anyPopulatedCd = false;
        foreach ($params['InternetGatewayDevice']['WANDevice'] ?? [] as $wdNode) {
            if (!is_array($wdNode)) {
                continue;
            }
            foreach ($wdNode['WANConnectionDevice'] ?? [] as $cdNode) {
                if (!is_array($cdNode)) {
                    continue;
                }
                $hasConn = (!empty($cdNode['WANPPPConnection']) && is_array($cdNode['WANPPPConnection']))
                    || (!empty($cdNode['WANIPConnection']) && is_array($cdNode['WANIPConnection']));
                if (!$hasConn) {
                    continue;
                }
                $anyPopulatedCd = true;
                $node = $cdNode[$leaf] ?? null;
                if (is_array($node) && ($node['_writable'] ?? true) !== false) {
                    return true;
                }
            }
        }

        return !$anyPopulatedCd;
    }

    /**
     * Detect ZTE firmware variants that use China Telecom (X_CT-COM_*) leaves on existing WAN
     * connections instead of X_ZTE-COM_* (e.g. F663NV3A).
     */
    private function zteUsesCtComLeaves(array $params): bool
    {
        $hasCt = false;
        $hasZteVlan = false;
        foreach ($this->iterateWanConnections($params) as $conn) {
            if (isset($conn['X_ZTE-COM_VLANID']) || isset($conn['X_ZTE-COM_VLANEnable'])) {
                $hasZteVlan = true;
            }
            foreach (['X_CT-COM_VLANID', 'X_CT-COM_VLANIDMark', 'X_CT-COM_VLANMode', 'X_CT-COM_ServiceList', 'X_CT-COM_LanInterface'] as $ctLeaf) {
                if (array_key_exists($ctLeaf, $conn)) {
                    $hasCt = true;
                }
            }
        }

        return $hasCt && !$hasZteVlan;
    }

    /**
     * Determine whether a ZTE device tree lacks every authoritative binding source (no writable
     * inline bind leaf, no X_ZTE-COM_PortBinding table, and no usable Layer2Bridging tree).
     * When true, an empty read-back is inconclusive rather than proof of ONU rejection.
     */
    private function zteBindingSourceUnavailable(array $params, string $fullPath): bool
    {
        foreach (['X_ZTE-COM_LanInterface', 'X_ZTE-COM_LANInterface', 'X_CT-COM_LanInterface', 'X_CT-COM_LANInterface', 'X_ZTE-COM_PortBind', 'LanInterface', 'LANInterface'] as $leaf) {
            $node = $this->getParamNode($params, "{$fullPath}.{$leaf}");
            if (is_array($node) && ($node['_writable'] ?? true) !== false) {
                return false;
            }
        }

        if (isset($params['InternetGatewayDevice']['X_ZTE-COM_PortBinding']) && is_array($params['InternetGatewayDevice']['X_ZTE-COM_PortBinding'])) {
            return false;
        }

        if (!empty($this->resolveLayer2BridgingCandidates($params))) {
            return false;
        }

        return true;
    }

    /**
     * Explicitly refresh ZTE's out-of-band port-binding tables before read-after-write verification.
     * Without this, refreshing only WANConnectionDevice updates _lastInform while X_ZTE-COM_PortBinding
     * and Layer2Bridging stay empty/stale in GenieACS cache, causing false "TIDAK diterapkan" errors.
     */
    private function refreshZteBindingObjects(string $realDeviceId, array $params): void
    {
        $objects = ['InternetGatewayDevice.X_ZTE-COM_PortBinding'];
        if (isset($params['InternetGatewayDevice']['Layer2Bridging']) && is_array($params['InternetGatewayDevice']['Layer2Bridging'])) {
            $objects[] = 'InternetGatewayDevice.Layer2Bridging';
        }

        foreach ($objects as $obj) {
            try {
                $this->driver->refreshObject($realDeviceId, $obj);
            } catch (\Throwable $e) {
                Log::warning("AcsWanManagerService: refreshObject failed for {$realDeviceId} on {$obj}: " . $e->getMessage());
            }
        }
    }

    /**
     * Detect a device tree where a bind leaf is present (and writable) but the ONU never reported a
     * value for it. Such a tree is incomplete, so a read-back cannot confirm the binding and the
     * result must be treated as pending (not a rejection).
     */
    private function bindingLeavesUnreported(array $params, string $fullPath): bool
    {
        foreach (self::BIND_LEAF_NAMES as $leaf) {
            $node = $this->getParamNode($params, "{$fullPath}.{$leaf}");
            if (is_array($node) && !array_key_exists('_value', $node)) {
                return true;
            }
        }

        // Huawei: the object may be present with boolean children whose values were never reported.
        $hwBind = $this->getParamNode($params, "{$fullPath}.X_HW_LANBIND");
        if (is_array($hwBind)) {
            $reported = 0;
            foreach (self::HUAWEI_LANBIND_CHILDREN['lan'] as $child) {
                if (array_key_exists('_value', $hwBind[$child] ?? [])) {
                    $reported++;
                }
            }
            foreach (self::HUAWEI_LANBIND_CHILDREN['wlan'] as $child) {
                if (array_key_exists('_value', $hwBind[$child] ?? [])) {
                    $reported++;
                }
            }
            if ($reported === 0) {
                return true;
            }
        }

        // ZTE: a matching PortBinding row may exist without a reported LANInterface value yet.
        foreach ($this->resolveZteBindingTableIndexes($params, $fullPath) as $idx) {
            $lanNode = $this->getParamNode($params, "InternetGatewayDevice.X_ZTE-COM_PortBinding.{$idx}.LANInterface");
            if (is_array($lanNode) && !array_key_exists('_value', $lanNode)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Re-read the port binding after a WAN write and reconcile the reported result so a queued
     * (HTTP 202) dispatch is never reported as "applied" when the CPE kept the previous membership.
     * A device that has not informed since the write is reported as pending (not failed) because the
     * difference is inconclusive rather than a rejection.
     */
    private function applyPortBindingReadBack(
        array $result,
        string $realDeviceId,
        string $fullPath,
        string $bindString,
        string $vendor,
        int $sinceEpoch,
        ?string $rowCreationError = null
    ): array {
        if ($bindString === '' || empty($result['success'])) {
            return $result;
        }

        $verify = $this->verifyPortBindingApplied($realDeviceId, $fullPath, $bindString, $vendor, $sinceEpoch);

        if ($verify['state'] === 'applied') {
            return $result;
        }

        if ($verify['state'] === 'stale') {
            $result['status'] = AcsVerificationEngine::STATUS_PENDING_VERIFY;
            $result['message'] = trim((string) ($result['message'] ?? '')
                . ' Port binding (' . ($verify['desired_label'] ?: '(kosong)')
                . ') menunggu Inform terbaru dari ONU untuk diverifikasi.');

            return $result;
        }

        $diagSuffix = '';
        if (!empty($rowCreationError)) {
            $diagSuffix .= ' [Aksi Tabel: ' . $rowCreationError . ']';
        }
        if (!empty($verify['fault'])) {
            $diagSuffix .= ' [Fault: ' . $verify['fault'] . ']';
        }
        if (!empty($verify['diagnostics'])) {
            $diagSuffix .= ' [Sumber ONU: ' . $verify['diagnostics'] . ']';
        }

        $result['success'] = false;
        $result['status'] = AcsVerificationEngine::STATUS_FAILED;
        $result['message'] = 'Port binding TIDAK diterapkan oleh ONU. Diminta: '
            . ($verify['desired_label'] ?: '(kosong)')
            . ' — aktual pada ONU: ' . $verify['actual_label'] . '.'
            . $diagSuffix
            . ' Simpan ulang atau periksa profil binding perangkat.';

        return $result;
    }

    /**
     * Render a PHP scalar as a JavaScript literal for GenieACS provision scripts.
     */
    private function renderJsLiteral(mixed $value, ?string $xsdType): string
    {
        if ($xsdType === 'xsd:boolean' || is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        $json = json_encode((string) $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return $json === false ? '""' : $json;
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
        $isBridgeMode = in_array($mode, ['bridge_ppp', 'bridge_ip']);
        // Service List bridge berbeda per vendor (mengikuti resep provisioning produksi):
        // ZTE -> "OTHER", Huawei & FiberHome -> "INTERNET".
        $bridgeService = $isZte ? 'OTHER' : 'INTERNET';
        $defaultService = $isBridgeMode ? $bridgeService : ($isFiberHome ? 'TR069,INTERNET' : 'INTERNET');
        $serviceList = $data['service_list'] ?? $defaultService;
        if (empty($serviceList)) {
            $serviceList = $defaultService;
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

        // ZTE F6201B realises physical port binding via the standard TR-098 Layer2Bridging model,
        // not via the legacy X_ZTE-COM_PortBinding table (see buildLayer2BridgingWrites()).
        $l2bScript = '';
        if ($isZte && $bindString !== '') {
            foreach ($this->buildLayer2BridgingWrites($params, $bindString) as $l2bPath => $l2bEnable) {
                $l2bScript .= "\ndeclare(" . json_encode((string) $l2bPath) . ", {value: now}, {value: " . ($l2bEnable ? 'true' : 'false') . "});";
            }
        }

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

        // TR-098 ConnectionTrigger is only valid on WANPPPConnection (not WANIPConnection / IP_Bridged).
        // Sending it on Huawei WANIPConnection triggers cwmp.9002 (Internal error).
        if ($connObj === 'WANPPPConnection' && !$isBridgeMode) {
            $parameterValues[] = ["{$fullPath}.ConnectionTrigger", "AlwaysOn", "xsd:string"];
        }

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

        // ZTE adaptive parameter detection (e.g. F672Y / F6201B / F663NV3A)
        $hasWanTree = $this->hasWanTree($params);
        $zteUseCtCom = $isZte && $this->zteUsesCtComLeaves($params);
        [$zteVlanEnOnVal, $zteVlanEnType] = $this->zteVlanEnableSpec($params, $zteWan['vlan_enable_param'] ?? 'X_ZTE-COM_VLANEnable', true);
        [$zteVlanEnOffVal] = $this->zteVlanEnableSpec($params, $zteWan['vlan_enable_param'] ?? 'X_ZTE-COM_VLANEnable', false);
        $zteWriteParentVlan = $isZte && !$zteUseCtCom && $this->zteConnectionDeviceHasWritableLeaf($params, $hasWanTree, $zteWan['vlan_param'] ?? 'X_ZTE-COM_VLANID');

        // Huawei adaptive leaf detection (prevents cwmp.9002 on unexposed VLAN/Mode/ServiceList/LANBIND leaves)
        $hwVlanSupport = $isHuawei
            ? $this->huaweiVlanLeafSupport($params, $hasWanTree, $hwWan['vlan_param'] ?? 'X_HW_VLAN')
            : ['link_vlan' => true, 'link_mode' => true, 'conn_vlan' => true];
        $hwServiceLeaf = $isHuawei
            ? $this->huaweiServiceListLeaf($params, $hasWanTree, $hwWan['service_list_alias_param'] ?? 'X_HW_SERVICELIST')
            : '';

        $zteCanonicalBindLeaves = array_values(array_filter([$zteWan['port_bind_alias_param'] ?? '', $zteWan['port_bind_param'] ?? '']));
        $zteBindLeaves = $isZte
            ? $this->zteBindLeavesWritable(
                $params,
                $hasWanTree,
                array_merge($zteCanonicalBindLeaves, ['X_ZTE-COM_LANInterface', 'X_CT-COM_LanInterface', 'X_CT-COM_LANInterface']),
                $zteCanonicalBindLeaves
            )
            : [];

        if ($vlanEnabled && $vlanId > 0) {
            if ($isFiberHome) {
                $parameterValues[] = ["{$fullPath}.{$fhWan['vlan_enable_write_param']}", true, "xsd:boolean"];
                $parameterValues[] = ["{$fullPath}.{$fhWan['vlan_write_param']}", (int)$vlanId, "xsd:unsignedInt"];
                // FiberHome: VLAN utama diset di level WANConnectionDevice (X_FH_WANGponLinkConfig).
                $parameterValues[] = ["{$basePath}.X_FH_WANGponLinkConfig.{$fhWan['vlan_param']}", (int)$vlanId, "xsd:unsignedInt"];
                $parameterValues[] = ["{$basePath}.X_FH_WANGponLinkConfig.{$fhWan['vlan_write_param']}", (int)$vlanId, "xsd:unsignedInt"];
                $parameterValues[] = ["{$basePath}.X_FH_WANGponLinkConfig.Mode", 1, "xsd:unsignedInt"];
            } elseif ($isHuawei) {
                if ($hwVlanSupport['link_vlan']) {
                    $parameterValues[] = ["{$basePath}.WANEthernetLinkConfig.{$hwWan['vlan_param']}", (int)$vlanId, "xsd:unsignedInt"];
                }
                if ($hwVlanSupport['link_mode']) {
                    $parameterValues[] = ["{$basePath}.WANEthernetLinkConfig.Mode", 2, "xsd:unsignedInt"];
                }
                if ($hwVlanSupport['conn_vlan']) {
                    $parameterValues[] = ["{$fullPath}.{$hwWan['vlan_param']}", (int)$vlanId, "xsd:unsignedInt"];
                }
            } elseif ($isZte) {
                if ($zteUseCtCom) {
                    $parameterValues[] = ["{$fullPath}.X_CT-COM_VLANID", (int)$vlanId, "xsd:unsignedInt"];
                    $parameterValues[] = ["{$fullPath}.X_CT-COM_VLANMode", "TAG", "xsd:string"];
                } else {
                    $parameterValues[] = ["{$fullPath}.{$zteWan['vlan_param']}", (int)$vlanId, "xsd:unsignedInt"];
                    $parameterValues[] = ["{$fullPath}.{$zteWan['vlan_enable_param']}", $zteVlanEnOnVal, $zteVlanEnType];
                    if ($zteWriteParentVlan) {
                        $parameterValues[] = ["{$basePath}.{$zteWan['vlan_param']}", (int)$vlanId, "xsd:unsignedInt"];
                    }
                }
            } else {
                $parameterValues[] = ["{$fullPath}.VLANEnable", true, "xsd:boolean"];
                $parameterValues[] = ["{$fullPath}.VLANID", (int)$vlanId, "xsd:unsignedInt"];
            }
        } else {
            if ($isFiberHome) {
                $parameterValues[] = ["{$fullPath}.{$fhWan['vlan_enable_write_param']}", false, "xsd:boolean"];
                $parameterValues[] = ["{$fullPath}.{$fhWan['vlan_write_param']}", 0, "xsd:unsignedInt"];
                $parameterValues[] = ["{$basePath}.X_FH_WANGponLinkConfig.{$fhWan['vlan_param']}", 0, "xsd:unsignedInt"];
                $parameterValues[] = ["{$basePath}.X_FH_WANGponLinkConfig.{$fhWan['vlan_write_param']}", 0, "xsd:unsignedInt"];
                $parameterValues[] = ["{$basePath}.X_FH_WANGponLinkConfig.Mode", 0, "xsd:unsignedInt"];
            } elseif ($isHuawei) {
                if ($hwVlanSupport['link_vlan']) {
                    $parameterValues[] = ["{$basePath}.WANEthernetLinkConfig.{$hwWan['vlan_param']}", 0, "xsd:unsignedInt"];
                }
                if ($hwVlanSupport['link_mode']) {
                    $parameterValues[] = ["{$basePath}.WANEthernetLinkConfig.Mode", 1, "xsd:unsignedInt"];
                }
            } elseif ($isZte) {
                if ($zteUseCtCom) {
                    $parameterValues[] = ["{$fullPath}.X_CT-COM_VLANID", 0, "xsd:unsignedInt"];
                    $parameterValues[] = ["{$fullPath}.X_CT-COM_VLANMode", "UNTAG", "xsd:string"];
                } else {
                    $parameterValues[] = ["{$fullPath}.{$zteWan['vlan_enable_param']}", $zteVlanEnOffVal, $zteVlanEnType];
                    $parameterValues[] = ["{$fullPath}.{$zteWan['vlan_param']}", 0, "xsd:unsignedInt"];
                }
            }
        }

        if ($isFiberHome) {
            $parameterValues[] = ["{$fullPath}.{$fhWan['service_list_param']}", $serviceList, "xsd:string"];
        } elseif ($isHuawei && $hwServiceLeaf !== '') {
            $parameterValues[] = ["{$fullPath}.{$hwServiceLeaf}", $serviceList, "xsd:string"];
        } elseif ($isZte) {
            $parameterValues[] = ["{$fullPath}.{$zteWan['service_list_param']}", $serviceList, "xsd:string"];
        }

        // Huawei X_HW_LANBIND children are written only when the ONU exposes them (an unknown child
        // faults the whole batch with cwmp.9002). For a new connection they are created together with it.
        $hwBindChildren = $isHuawei
            ? $this->huaweiBindChildrenToWriteExtended($params, $fullPath, $bindString, $hasWanTree, $hwWan['port_bind_alias_param'])
            : [];

        if (!empty($bindString)) {
            if ($isFiberHome) {
                $parameterValues[] = ["{$fullPath}.{$fhWan['port_bind_param']}", $bindString, "xsd:string"];
            } elseif ($isHuawei) {
                foreach ($hwBindChildren as $child => $on) {
                    $parameterValues[] = ["{$fullPath}.{$hwWan['port_bind_alias_param']}.{$child}", $on, "xsd:boolean"];
                }
            } elseif ($isZte) {
                foreach ($zteBindLeaves as $leaf) {
                    $parameterValues[] = ["{$fullPath}.{$leaf}", $bindString, "xsd:string"];
                }
            }
        }

        $vlanEnabledStr = ($vlanEnabled && $vlanId > 0) ? 'true' : 'false';
        $hwBindJs = $this->renderHuaweiBindDeclares('pppPath', $hwBindChildren);
        $hwLinkVlanOnJs = $hwVlanSupport['link_vlan']
            ? "declare(basePath + \".WANEthernetLinkConfig.{$hwWan['vlan_param']}\", {value: now}, {value: {$vlanId}});"
            : '';
        $hwLinkModeOnJs = $hwVlanSupport['link_mode']
            ? 'declare(basePath + ".WANEthernetLinkConfig.Mode", {value: now}, {value: 2});'
            : '';
        $hwConnVlanOnJs = $hwVlanSupport['conn_vlan']
            ? "declare(pppPath + \".{$hwWan['vlan_param']}\", {value: now}, {value: {$vlanId}});"
            : '';
        $hwLinkVlanOffJs = $hwVlanSupport['link_vlan']
            ? "declare(basePath + \".WANEthernetLinkConfig.{$hwWan['vlan_param']}\", {value: now}, {value: 0});"
            : '';
        $hwLinkModeOffJs = $hwVlanSupport['link_mode']
            ? 'declare(basePath + ".WANEthernetLinkConfig.Mode", {value: now}, {value: 1});'
            : '';
        $hwServiceJs = $hwServiceLeaf !== ''
            ? "declare(pppPath + \".{$hwServiceLeaf}\", {value: now}, {value: \"{$serviceList}\"});"
            : '';
        $connTriggerJs = ($connObj === 'WANPPPConnection' && !$isBridgeMode)
            ? 'declare(pppPath + ".ConnectionTrigger", {value: now}, {value: "AlwaysOn"});'
            : '';
        $zteBindInlineJs = $this->renderZteInlineBindDeclares('pppPath', $zteBindLeaves, $escapedBind);
        $zteBindRowJs = $this->buildZteBindRowJs('pppPath', $escapedBind);
        $zteVlanEnOnJs = $this->renderJsLiteral($zteVlanEnOnVal, $zteVlanEnType);
        $zteVlanEnOffJs = $this->renderJsLiteral($zteVlanEnOffVal, $zteVlanEnType);
        $zteParentVlanOnJs = $zteWriteParentVlan
            ? "declare(basePath + \".{$zteWan['vlan_param']}\", {value: now}, {value: {$vlanId}});"
            : '';
        $zteParentVlanOffJs = $zteWriteParentVlan
            ? "declare(basePath + \".{$zteWan['vlan_param']}\", {value: now}, {value: 0});"
            : '';
        $zteUseCtComJs = $zteUseCtCom ? 'true' : 'false';

        $script = <<<JS
const now = Date.now();
// 1. Prefer the slot pre-created by addObject (avoids creating a duplicate WANConnectionDevice)
//    otherwise search for an existing empty slot or determine the next index.
let basePath = null;
let targetBase = "{$basePath}";
let targetFull = "{$fullPath}";
let preCreated = declare(targetFull, {path: 1});
for (let t of preCreated) {
    basePath = targetBase;
    break;
}

if (!basePath) {
    let wanConns = declare("InternetGatewayDevice.WANDevice.1.WANConnectionDevice.*", {path: 1});
    let maxIdx = 0;

    for (let p of wanConns) {
        let idx = parseInt(p.path.split(".").pop());
        if (!isNaN(idx) && idx > maxIdx) maxIdx = idx;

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
}

let pppPath = basePath + ".{$connObj}.1";
declare(pppPath, {path: 1}, {path: 1});

declare(pppPath + ".ConnectionType", {value: now}, {value: "{$connType}"});
declare(pppPath + ".NATEnabled", {value: now}, {value: {$natStr}});
declare(pppPath + ".Enable", {value: now}, {value: true});
declare(pppPath + ".Name", {value: now}, {value: "{$wanName}"});

{$connTriggerJs}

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
        // FiberHome: VLAN utama diset di level WANConnectionDevice (X_FH_WANGponLinkConfig).
        declare(basePath + ".X_FH_WANGponLinkConfig.{$fhWan['vlan_param']}", {value: now}, {value: {$vlanId}});
        declare(basePath + ".X_FH_WANGponLinkConfig.{$fhWan['vlan_write_param']}", {value: now}, {value: {$vlanId}});
        declare(basePath + ".X_FH_WANGponLinkConfig.Mode", {value: now}, {value: 1});
    } else if (isHuawei) {
        {$hwLinkVlanOnJs}
        {$hwLinkModeOnJs}
        {$hwConnVlanOnJs}
    } else if (isZte) {
        if ({$zteUseCtComJs}) {
            declare(pppPath + ".X_CT-COM_VLANID", {value: now}, {value: {$vlanId}});
            declare(pppPath + ".X_CT-COM_VLANMode", {value: now}, {value: "TAG"});
        } else {
            declare(pppPath + ".{$zteWan['vlan_param']}", {value: now}, {value: {$vlanId}});
            declare(pppPath + ".{$zteWan['vlan_enable_param']}", {value: now}, {value: {$zteVlanEnOnJs}});
            {$zteParentVlanOnJs}
        }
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
        declare(basePath + ".X_FH_WANGponLinkConfig.{$fhWan['vlan_param']}", {value: now}, {value: 0});
        declare(basePath + ".X_FH_WANGponLinkConfig.{$fhWan['vlan_write_param']}", {value: now}, {value: 0});
        declare(basePath + ".X_FH_WANGponLinkConfig.Mode", {value: now}, {value: 0});
    } else if (isHuawei) {
        {$hwLinkVlanOffJs}
        {$hwLinkModeOffJs}
    } else if (isZte) {
        if ({$zteUseCtComJs}) {
            declare(pppPath + ".X_CT-COM_VLANID", {value: now}, {value: 0});
            declare(pppPath + ".X_CT-COM_VLANMode", {value: now}, {value: "UNTAG"});
        } else {
            declare(pppPath + ".{$zteWan['vlan_enable_param']}", {value: now}, {value: {$zteVlanEnOffJs}});
            declare(pppPath + ".{$zteWan['vlan_param']}", {value: now}, {value: 0});
            {$zteParentVlanOffJs}
        }
    }
}

// Service List
if (isFiberHome) {
    declare(pppPath + ".{$fhWan['service_list_param']}", {value: now}, {value: "{$serviceList}"});
} else if (isHuawei) {
    {$hwServiceJs}
} else if (isZte) {
    if ({$zteUseCtComJs}) {
        declare(pppPath + ".X_CT-COM_ServiceList", {value: now}, {value: "{$serviceList}"});
    } else {
        declare(pppPath + ".{$zteWan['service_list_param']}", {value: now}, {value: "{$serviceList}"});
    }
}

// Port Binding
if ("{$escapedBind}" !== "") {
    if (isFiberHome) {
        declare(pppPath + ".{$fhWan['port_bind_param']}", {value: now}, {value: "{$escapedBind}"});
    } else if (isHuawei) {
{$hwBindJs}
    } else if (isZte) {
        {$zteBindInlineJs}
{$zteBindRowJs}
    }
{$l2bScript}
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

        $writeStartedAt = time();
        $addResult = $this->getVerificationEngine()->executeWithVerification(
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

        // Read-after-write check of the port binding (see applyPortBindingReadBack()). Skipped against
        // mocked drivers (unit tests) which expose no real device tree.
        if (!app()->runningUnitTests() && !($this->driver instanceof \Mockery\MockInterface)) {
            $zteRowOutcome = null;
            if ($isZte && $bindString !== '') {
                $zteRowOutcome = $this->ensureZtePortBindingRow($realDeviceId, $fullPath, $bindString, $params);
                $this->refreshZteBindingObjects($realDeviceId, $params);
            }
            $addResult = $this->applyPortBindingReadBack($addResult, $realDeviceId, $fullPath, $bindString, $vendor, $writeStartedAt, $zteRowOutcome['error'] ?? null);
        }

        return $addResult;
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
        // Service List default mengikuti resep provisioning produksi yang terverifikasi:
        // WAN bridge: ZTE -> "OTHER" (meneruskan trafik sebagai bridge), Huawei & FiberHome -> "INTERNET".
        // WAN route : FiberHome -> "TR069,INTERNET", lainnya -> "INTERNET".
        $isBridgeMode = in_array($mode, ['bridge_ppp', 'bridge_ip']);
        $bridgeService = $isZte ? 'OTHER' : 'INTERNET';
        $defaultSvc = $isBridgeMode ? $bridgeService : ($isFiberHome ? 'TR069,INTERNET' : 'INTERNET');
        $serviceVal = $data['service_list'] ?? $defaultSvc;
        if (empty($serviceVal)) {
            $serviceVal = $defaultSvc;
        }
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
declare(pppPath + ".ConnectionTrigger", {value: now}, {value: "AlwaysOn"});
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
        declare("{$parentPath}.X_FH_WANGponLinkConfig.{$fhWan['vlan_param']}", {value: now}, {value: {$vlanId}});
        declare("{$parentPath}.X_FH_WANGponLinkConfig.{$fhWan['vlan_write_param']}", {value: now}, {value: {$vlanId}});
        declare("{$parentPath}.X_FH_WANGponLinkConfig.Mode", {value: now}, {value: 1});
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
        declare("{$parentPath}.X_FH_WANGponLinkConfig.{$fhWan['vlan_param']}", {value: now}, {value: 0});
        declare("{$parentPath}.X_FH_WANGponLinkConfig.{$fhWan['vlan_write_param']}", {value: now}, {value: 0});
        declare("{$parentPath}.X_FH_WANGponLinkConfig.Mode", {value: now}, {value: 0});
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

        // CASE 2: Parameter set via setParameterValues (tree-aware + type-safe + read-only fallback)
        $isTr181 = str_starts_with($fullPath, 'Device.');
        $hasWanTree = $this->hasWanTree($params);
        if (!$isTr181 && $hasWanTree && !app()->runningUnitTests() && !($this->driver instanceof \Mockery\MockInterface)) {
            if (!$this->hasDetailedWanLeaves($params, $fullPath, $parentPath)) {
                try {
                    $this->driver->refreshObject($realDeviceId, $parentPath !== '' ? $parentPath : $fullPath);
                    if (method_exists($this->driver, 'waitForTasksCompletion')) {
                        $this->driver->waitForTasksCompletion($realDeviceId, 2000, 400);
                    }
                    $freshParams = $this->driver->getDeviceParameters($realDeviceId);
                    if (!empty($freshParams)) {
                        $params = $freshParams;
                    }
                } catch (\Throwable) {}
            }
        }
        $parameters = [];
        $xsdTypeOverrides = [];

        $currentService = (string) (
            $this->getParamValue($params, "{$fullPath}.X_FH_ServiceList")
            ?? $this->getParamValue($params, "{$fullPath}.X_ZTE-COM_ServiceList")
            ?? $this->getParamValue($params, "{$fullPath}.X_HW_ServiceList")
            ?? $this->getParamValue($params, "{$fullPath}.X_HW_SERVICELIST")
            ?? ''
        );
        $currentName = (string) ($this->getParamValue($params, "{$fullPath}.Name") ?? '');
        $isTr069 = str_contains(strtoupper($currentService . ' ' . $serviceVal), 'TR069')
            || str_contains(strtoupper($currentName), 'TR069');
        $currentVlan = $this->detectCurrentVlanFromTree($params, $fullPath, $parentPath);
        $vlanChanged = ($vlanEnabled && $vlanId > 0)
            ? ($currentVlan !== $vlanId)
            : ($currentVlan !== null && $currentVlan > 0);

        $addIfAllowed = function (string $path, mixed $val, bool $allowWhenMissing = false) use ($params, $hasWanTree, &$parameters, &$xsdTypeOverrides): bool {
            $node = $this->getParamNode($params, $path);
            if ($node !== null) {
                if (array_key_exists('_writable', $node) && $node['_writable'] === false) {
                    return false;
                }
                [$typedVal, $xsdType] = $this->adaptValueToNodeType($node, $val);
                $parameters[$path] = $typedVal;
                if ($xsdType !== null) {
                    $xsdTypeOverrides[$path] = $xsdType;
                }
                return true;
            }
            if (!$hasWanTree || $allowWhenMissing) {
                $parameters[$path] = $val;
                return true;
            }
            return false;
        };

        $addIfAllowed("{$fullPath}.Enable", true, true);

        if ($isPppoeMode) {
            $addIfAllowed("{$fullPath}.ConnectionType", $isFiberHome ? "PPPoE_Routed" : "IP_Routed", true);
        } elseif ($mode === 'bridge_ppp') {
            $addIfAllowed("{$fullPath}.ConnectionType", "PPPoE_Bridged", true);
        } elseif ($mode === 'bridge_ip') {
            $addIfAllowed("{$fullPath}.ConnectionType", "IP_Bridged", true);
        } elseif ($mode === 'dhcp_route' || $mode === 'static_route') {
            $addIfAllowed("{$fullPath}.ConnectionType", "IP_Routed", true);
        }

        if (!empty($data['username'])) {
            $addIfAllowed("{$fullPath}.Username", trim((string)$data['username']), true);
        }
        if (!empty($data['password'])) {
            $addIfAllowed("{$fullPath}.Password", (string)$data['password'], true);
        }

        $isBridge = in_array($mode, ['bridge_ppp', 'bridge_ip']);
        $isPppSlot = str_contains($fullPath, 'WANPPPConnection');
        $addIfAllowed("{$fullPath}.NATEnabled", $isBridge ? false : (bool)($data['nat_enabled'] ?? true), !$isBridge || !$hasWanTree);

        // TR-098 ConnectionTrigger only exists on WANPPPConnection (sending it on WANIPConnection /
        // IP_Bridged causes Huawei cwmp.9002: Internal error).
        if ($isPppSlot && !$isBridge) {
            $addIfAllowed("{$fullPath}.ConnectionTrigger", "AlwaysOn", true);
        } elseif ($isPppSlot && $this->pathExistsInTree($params, "{$fullPath}.ConnectionTrigger")) {
            $addIfAllowed("{$fullPath}.ConnectionTrigger", "AlwaysOn");
        }

        // Update Connection Name if writable and encodes _VID_<digits> so _VID_ fallback never stays stale
        if ($vlanEnabled && $vlanId > 0 && $currentName !== '' && preg_match('/_VID_\d+/i', $currentName)) {
            if ($this->isPathWritable($params, "{$fullPath}.Name")) {
                $updatedName = preg_replace('/_VID_\d+/i', "_VID_{$vlanId}", $currentName);
                if (is_string($updatedName) && $updatedName !== $currentName) {
                    $addIfAllowed("{$fullPath}.Name", $updatedName);
                }
            }
        }

        // Service List (only include paths present & writable when tree has service_list leaves)
        if (!empty($serviceVal)) {
            $svcCandidates = [];
            if ($isFiberHome) {
                $svcCandidates = [
                    "{$fullPath}.{$fhWan['service_list_param']}",
                    "{$fullPath}.X_FH_SERVICELIST",
                    "{$fullPath}.X_CT-COM_ServiceList",
                    "{$fullPath}.ServiceList",
                ];
            } elseif ($isZte) {
                $svcCandidates = [
                    "{$fullPath}.{$zteWan['service_list_param']}",
                    "{$fullPath}.X_CT-COM_ServiceList",
                    "{$fullPath}.X_CT-COM_SERVICELIST",
                    "{$fullPath}.ServiceList",
                ];
            } elseif ($isHuawei) {
                $svcCandidates = [
                    "{$fullPath}.{$hwWan['service_list_alias_param']}",
                    "{$fullPath}.{$hwWan['service_list_param']}",
                ];
            } else {
                $svcCandidates = [
                    "{$fullPath}.X_CT-COM_ServiceList",
                    "{$fullPath}.X_ZTE-COM_ServiceList",
                    "{$fullPath}.X_FH_ServiceList",
                    "{$fullPath}.ServiceList",
                ];
            }

            $svcAnyInTree = collect($svcCandidates)->contains(fn ($p) => $this->pathExistsInTree($params, $p));
            if ($svcAnyInTree) {
                foreach ($svcCandidates as $sp) {
                    $addIfAllowed($sp, $serviceVal);
                }
            } elseif (!empty($svcCandidates)) {
                $addIfAllowed($svcCandidates[0], $serviceVal, true);
            }
        }

        // Port Binding (only include paths present & writable; never write a leaf the ONU does not expose)
        if (!empty($bindString)) {
            if ($isHuawei) {
                // X_HW_LANBIND is an OBJECT of per-port booleans (Lan1..4Enable / SSID1..8Enable), not
                // a string leaf. Writing a comma-separated string to it is rejected by firmware, which
                // is why Huawei port binding always failed. Write the per-port booleans instead, but
                // only the children the ONU actually exposes: a SetParameterValues carrying an unknown
                // child makes Huawei reject the whole batch with cwmp.9002 (Internal error), which also
                // discards the VLAN / username edit in the same request.
                $hwBindBase = "{$fullPath}.{$hwWan['port_bind_alias_param']}";
                foreach ($this->huaweiBindChildrenToWriteExtended($params, $fullPath, $bindString, $hasWanTree, $hwWan['port_bind_alias_param']) as $child => $on) {
                    $addIfAllowed("{$hwBindBase}.{$child}", $on, !$hasWanTree);
                }

                // Legacy string leaf, still exposed as a plain string by some HG8* firmware.
                $hwLegacyLeaf = "{$fullPath}.{$hwWan['port_bind_param']}";
                if ($this->pathExistsInTree($params, $hwLegacyLeaf)) {
                    $addIfAllowed($hwLegacyLeaf, $bindString);
                }
            } else {
                $bindCandidates = [];
                if ($isFiberHome) {
                    $bindCandidates = [
                        "{$fullPath}.{$fhWan['port_bind_param']}",
                        "{$fullPath}.X_FH_LANInterface",
                        "{$fullPath}.X_CT-COM_LanInterface",
                        "{$fullPath}.LanInterface",
                    ];
                } elseif ($isZte) {
                    $bindCandidates = [
                        "{$fullPath}.{$zteWan['port_bind_alias_param']}",
                        "{$fullPath}.X_ZTE-COM_LANInterface",
                        "{$fullPath}.X_CT-COM_LanInterface",
                        "{$fullPath}.X_CT-COM_LANInterface",
                        "{$fullPath}.LanInterface",
                        "{$fullPath}.LANInterface",
                        "{$fullPath}.{$zteWan['port_bind_param']}",
                    ];
                } else {
                    $bindCandidates = [
                        "{$fullPath}.X_CT-COM_LanInterface",
                        "{$fullPath}.X_ZTE-COM_LanInterface",
                        "{$fullPath}.LanInterface",
                        "{$fullPath}.X_FH_LanInterface",
                    ];
                }

                // ZTE firmware stores the authoritative physical port binding in the global table
                // InternetGatewayDevice.X_ZTE-COM_PortBinding.{n} (WANInterface -> LANInterface).
                // The per-WAN inline leaf may be read-only or absent, so an existing row is updated
                // and a missing row is created by the ZTE provision / recreate script instead
                // (see buildZteWanProvisionScript()).
                $zteBindIndexes = $isZte ? $this->resolveZteBindingTableIndexes($params, $fullPath) : [];

                $bindAnyInTree = collect($bindCandidates)->contains(fn ($p) => $this->pathExistsInTree($params, $p));
                if ($bindAnyInTree) {
                    foreach ($bindCandidates as $bp) {
                        $addIfAllowed($bp, $bindString);
                    }
                } elseif (!$hasWanTree) {
                    // Preserve exact legacy fallback when no device parameter tree was fetched (e.g. unit mocks)
                    foreach ($bindCandidates as $bp) {
                        $addIfAllowed($bp, $bindString, true);
                    }
                } elseif (!$isZte && !empty($bindCandidates)) {
                    // ZTE is excluded: setting a missing inline leaf would fault the whole batch
                    // (nothing gets saved); its binding row is created by the provision path instead.
                    $addIfAllowed($bindCandidates[0], $bindString, true);
                }

                foreach ($zteBindIndexes as $bIdx) {
                    $addIfAllowed("InternetGatewayDevice.X_ZTE-COM_PortBinding.{$bIdx}.LANInterface", $bindString);
                }
            }
        }

        // VLAN Handling (check tree existence, _writable, and _type before adding)
        $vlanCandidatePairs = [];
        $fallbackVlanPairs = [];
        $tr181VlanPath = null;

        if ($isTr181) {
            $tr181VlanPath = $this->resolveTr181VlanPath($params, $fullPath);
            if ($tr181VlanPath) {
                $vlanCandidatePairs = ($vlanEnabled && $vlanId > 0)
                    ? [
                        "{$tr181VlanPath}.Enable" => true,
                        "{$tr181VlanPath}.VLANID" => $vlanId,
                    ]
                    : [
                        "{$tr181VlanPath}.Enable" => false,
                        "{$tr181VlanPath}.VLANID" => 0,
                    ];
                $fallbackVlanPairs = $vlanCandidatePairs;
            }
        } elseif ($vlanEnabled && $vlanId > 0) {
            if ($isHuawei) {
                $vlanCandidatePairs = [
                    "{$parentPath}.WANEthernetLinkConfig.{$hwWan['vlan_param']}" => $vlanId,
                    "{$parentPath}.WANEthernetLinkConfig.VLANIDMark" => $vlanId,
                    "{$parentPath}.WANEthernetLinkConfig.Mode" => 2,
                    "{$parentPath}.WANEthernetLinkConfig.X_HW_VLAN_ENABLE" => true,
                    "{$fullPath}.{$hwWan['vlan_param']}" => $vlanId,
                    "{$fullPath}.VLANID" => $vlanId,
                ];
                $fallbackVlanPairs = [
                    "{$parentPath}.WANEthernetLinkConfig.{$hwWan['vlan_param']}" => $vlanId,
                    "{$parentPath}.WANEthernetLinkConfig.Mode" => 2,
                    "{$fullPath}.{$hwWan['vlan_param']}" => $vlanId,
                ];
            } elseif ($isZte) {
                $vlanCandidatePairs = [
                    "{$fullPath}.{$zteWan['vlan_param']}" => $vlanId,
                    "{$fullPath}.{$zteWan['vlan_enable_param']}" => 1,
                    "{$fullPath}.X_ZTE-COM_VLANIDMark" => $vlanId,
                    "{$fullPath}.X_CT-COM_VLANIDMark" => $vlanId,
                    "{$fullPath}.X_CT-COM_VLANID" => $vlanId,
                    "{$fullPath}.X_CT-COM_VLANEnable" => true,
                    "{$fullPath}.VLANID" => $vlanId,
                    "{$fullPath}.VLANIDMark" => $vlanId,
                    "{$fullPath}.VLANEnable" => true,
                    "{$parentPath}.{$zteWan['vlan_param']}" => $vlanId,
                    "{$parentPath}.X_ZTE-COM_VLANIDMark" => $vlanId,
                    "{$parentPath}.X_CT-COM_VLANIDMark" => $vlanId,
                    "{$parentPath}.X_CT-COM_VLANID" => $vlanId,
                    "{$parentPath}.X_CT-COM_WANGponLinkConfig.VLANIDMark" => $vlanId,
                    "{$parentPath}.X_CT-COM_WANGponLinkConfig.VLANID" => $vlanId,
                    "{$parentPath}.WANEthernetLinkConfig.VLANIDMark" => $vlanId,
                    "{$parentPath}.WANEthernetLinkConfig.X_CT-COM_VLANIDMark" => $vlanId,
                    "{$parentPath}.VLANID" => $vlanId,
                ];
                $fallbackVlanPairs = [
                    "{$fullPath}.{$zteWan['vlan_param']}" => $vlanId,
                    "{$fullPath}.{$zteWan['vlan_enable_param']}" => 1,
                ];
            } elseif ($isFiberHome) {
                $vlanCandidatePairs = [
                    "{$fullPath}.{$fhWan['vlan_enable_write_param']}" => true,
                    "{$fullPath}.{$fhWan['vlan_write_param']}" => $vlanId,
                    "{$fullPath}.X_FH_VLANEnable" => true,
                    "{$fullPath}.X_FH_VLANID" => $vlanId,
                    "{$fullPath}.VLANIDMark" => $vlanId,
                    "{$parentPath}.X_FH_WANGponLinkConfig.{$fhWan['vlan_param']}" => $vlanId,
                    "{$parentPath}.X_FH_WANGponLinkConfig.{$fhWan['vlan_write_param']}" => $vlanId,
                    "{$parentPath}.X_FH_WANGponLinkConfig.Mode" => 1,
                    "{$parentPath}.WANEthernetLinkConfig.VLANIDMark" => $vlanId,
                    "{$parentPath}.WANEthernetLinkConfig.Mode" => 2,
                    "{$parentPath}.X_CT-COM_WANGponLinkConfig.VLANIDMark" => $vlanId,
                ];
                $fallbackVlanPairs = [
                    "{$fullPath}.{$fhWan['vlan_enable_write_param']}" => true,
                    "{$fullPath}.{$fhWan['vlan_write_param']}" => $vlanId,
                ];
            } else {
                $vlanCandidatePairs = [
                    "{$parentPath}.WANEthernetLinkConfig.{$hwWan['vlan_param']}" => $vlanId,
                    "{$parentPath}.WANEthernetLinkConfig.VLANIDMark" => $vlanId,
                    "{$parentPath}.WANEthernetLinkConfig.Mode" => 2,
                    "{$fullPath}.{$zteWan['vlan_param']}" => $vlanId,
                    "{$fullPath}.{$zteWan['vlan_enable_param']}" => 1,
                    "{$fullPath}.X_CT-COM_VLANIDMark" => $vlanId,
                    "{$fullPath}.X_CT-COM_VLANID" => $vlanId,
                    "{$fullPath}.X_CT-COM_VLANEnable" => true,
                    "{$parentPath}.X_CT-COM_WANGponLinkConfig.VLANIDMark" => $vlanId,
                    "{$parentPath}.X_FH_WANGponLinkConfig.{$fhWan['vlan_param']}" => $vlanId,
                    "{$parentPath}.X_FH_WANGponLinkConfig.{$fhWan['vlan_write_param']}" => $vlanId,
                    "{$fullPath}.VLANID" => $vlanId,
                    "{$fullPath}.VLANIDMark" => $vlanId,
                    "{$fullPath}.VLANEnable" => true,
                    "{$parentPath}.VLANID" => $vlanId,
                ];
                $fallbackVlanPairs = [
                    "{$fullPath}.VLANEnable" => true,
                    "{$fullPath}.VLANID" => $vlanId,
                ];
            }
        } else {
            if ($isHuawei) {
                $vlanCandidatePairs = [
                    "{$parentPath}.WANEthernetLinkConfig.{$hwWan['vlan_param']}" => 0,
                    "{$parentPath}.WANEthernetLinkConfig.VLANIDMark" => 0,
                    "{$parentPath}.WANEthernetLinkConfig.Mode" => 1,
                    "{$parentPath}.WANEthernetLinkConfig.X_HW_VLAN_ENABLE" => false,
                    "{$fullPath}.{$hwWan['vlan_param']}" => 0,
                    "{$fullPath}.VLANID" => 0,
                ];
                $fallbackVlanPairs = [
                    "{$parentPath}.WANEthernetLinkConfig.{$hwWan['vlan_param']}" => 0,
                    "{$parentPath}.WANEthernetLinkConfig.Mode" => 1,
                    "{$fullPath}.{$hwWan['vlan_param']}" => 0,
                ];
            } elseif ($isZte) {
                $vlanCandidatePairs = [
                    "{$fullPath}.{$zteWan['vlan_enable_param']}" => 0,
                    "{$fullPath}.{$zteWan['vlan_param']}" => 0,
                    "{$fullPath}.X_ZTE-COM_VLANIDMark" => 0,
                    "{$fullPath}.X_CT-COM_VLANEnable" => false,
                    "{$fullPath}.X_CT-COM_VLANIDMark" => 0,
                    "{$fullPath}.X_CT-COM_VLANID" => 0,
                    "{$parentPath}.{$zteWan['vlan_param']}" => 0,
                    "{$parentPath}.X_CT-COM_VLANIDMark" => 0,
                    "{$parentPath}.X_CT-COM_VLANID" => 0,
                    "{$parentPath}.X_CT-COM_WANGponLinkConfig.VLANIDMark" => 0,
                    "{$parentPath}.WANEthernetLinkConfig.VLANIDMark" => 0,
                    "{$fullPath}.VLANEnable" => false,
                    "{$fullPath}.VLANID" => 0,
                ];
                $fallbackVlanPairs = [
                    "{$fullPath}.{$zteWan['vlan_enable_param']}" => 0,
                    "{$fullPath}.{$zteWan['vlan_param']}" => 0,
                ];
            } elseif ($isFiberHome) {
                $vlanCandidatePairs = [
                    "{$fullPath}.{$fhWan['vlan_enable_write_param']}" => false,
                    "{$fullPath}.{$fhWan['vlan_write_param']}" => 0,
                    "{$fullPath}.X_FH_VLANEnable" => false,
                    "{$fullPath}.X_FH_VLANID" => 0,
                    "{$fullPath}.VLANIDMark" => 0,
                    "{$parentPath}.X_FH_WANGponLinkConfig.{$fhWan['vlan_param']}" => 0,
                    "{$parentPath}.X_FH_WANGponLinkConfig.{$fhWan['vlan_write_param']}" => 0,
                    "{$parentPath}.WANEthernetLinkConfig.VLANIDMark" => 0,
                ];
                $fallbackVlanPairs = [
                    "{$fullPath}.{$fhWan['vlan_enable_write_param']}" => false,
                    "{$fullPath}.{$fhWan['vlan_write_param']}" => 0,
                ];
            } else {
                $vlanCandidatePairs = [
                    "{$fullPath}.VLANEnable" => false,
                    "{$fullPath}.VLANID" => 0,
                    "{$fullPath}.X_CT-COM_VLANEnable" => false,
                    "{$fullPath}.X_CT-COM_VLANIDMark" => 0,
                    "{$fullPath}.X_CT-COM_VLANID" => 0,
                    "{$parentPath}.WANEthernetLinkConfig.{$hwWan['vlan_param']}" => 0,
                    "{$parentPath}.WANEthernetLinkConfig.Mode" => 1,
                    "{$parentPath}.X_FH_WANGponLinkConfig.{$fhWan['vlan_param']}" => 0,
                ];
                $fallbackVlanPairs = [
                    "{$fullPath}.VLANEnable" => false,
                    "{$fullPath}.VLANID" => 0,
                ];
            }
        }

        $existingVlanPaths = [];
        $writtenVlanPaths = [];
        foreach ($vlanCandidatePairs as $vp => $vVal) {
            $node = $this->getParamNode($params, $vp);
            if ($node === null) {
                continue;
            }
            $existingVlanPaths[] = $vp;
            // Skip numeric Mode writes if the firmware defines Mode as xsd:string enum
            if (str_ends_with($vp, '.Mode') && ($node['_type'] ?? null) === 'xsd:string') {
                continue;
            }
            if ($addIfAllowed($vp, $vVal)) {
                $writtenVlanPaths[] = $vp;
            }
        }

        if (!$isTr181) {
            foreach ([
                "{$fullPath}.X_CT-COM_VLANMode",
                "{$fullPath}.X_ZTE-COM_VLANMode",
                "{$fullPath}.VLANMode",
            ] as $vmp) {
                $vmNode = $this->getParamNode($params, $vmp);
                if ($vmNode !== null) {
                    $existingVlanPaths[] = $vmp;
                    $resolvedMode = $this->resolveVlanModeWriteValue($vmNode, ($vlanEnabled && $vlanId > 0), $currentVlan);
                    if ($addIfAllowed($vmp, $resolvedMode)) {
                        $writtenVlanPaths[] = $vmp;
                    }
                }
            }
        }

        $vlanLockedReadOnly = (!empty($existingVlanPaths) && empty($writtenVlanPaths));

        if (empty($existingVlanPaths)) {
            foreach ($fallbackVlanPairs as $vp => $vVal) {
                if ($addIfAllowed($vp, $vVal, true)) {
                    $writtenVlanPaths[] = $vp;
                }
            }
        }

        $expectedParams = [];
        if (!empty($data['username'])) {
            $expectedParams["{$fullPath}.Username"] = trim((string)$data['username']);
        }
        foreach ($writtenVlanPaths as $wvp) {
            if (!str_ends_with($wvp, '.Mode') && !str_contains(strtoupper($wvp), 'ENABLE') && !str_contains(strtoupper($wvp), 'VLANMODE')) {
                $expectedParams[$wvp] = ($vlanEnabled && $vlanId > 0) ? $vlanId : 0;
                break;
            }
        }

        $refreshPaths = $isTr181
            ? array_values(array_filter([$fullPath, $tr181VlanPath]))
            : ($parentPath !== '' ? $parentPath : $fullPath);
        $recreateIfLocked = (bool) ($data['recreate_if_locked'] ?? true);
        $forceRecreate = (bool) ($data['force_recreate'] ?? false);

        if (($vlanLockedReadOnly && $vlanChanged && $isTr069) || ($forceRecreate && $isTr069)) {
            return [
                'success' => false,
                'status' => 'failed',
                'message' => 'Firmware ONT mengunci parameter VLAN pada WAN TR-069 eksisting (read-only). Buat WAN baru terpisah jika ingin mengganti VLAN agar koneksi ACS tidak terputus.',
            ];
        }

        $shouldRecreateDirect = !$isTr069 && !$isTr181 && (($forceRecreate) || ($vlanLockedReadOnly && $vlanChanged && $recreateIfLocked));

        // ZTE firmware treats SetParameterValues as all-or-nothing: a single rejected leaf
        // (e.g. a read-only inline binding leaf or a stale port-binding row) rolls back the whole
        // batch, so VLAN / service-list / port binding silently fail to persist. Route ZTE TR-098
        // WAN edits through a GenieACS provision (declare) — idempotent, retried on every Inform,
        // and able to auto-create the authoritative X_ZTE-COM_PortBinding.{n} row — mirroring the
        // server-side recipe that is known to work on F6201B.
        $useZteProvision = $isZte && !$isTr181 && !$isTr069 && !$shouldRecreateDirect;

        $writeStartedAt = time();
        $bindingIsolatedError = null;
        $result = $this->getVerificationEngine()->executeWithVerification(
            deviceId: $realDeviceId,
            taskType: 'wan_update',
            expectedChanges: $expectedParams,
            writeCallback: function () use (
                $realDeviceId,
                $fullPath,
                $parentPath,
                $data,
                $vendor,
                $params,
                $parameters,
                $xsdTypeOverrides,
                $writtenVlanPaths,
                $shouldRecreateDirect,
                $useZteProvision,
                $bindString,
                $vlanChanged,
                $isTr069,
                $isTr181,
                $isHuawei,
                $recreateIfLocked,
                &$bindingIsolatedError
            ) {
                if ($shouldRecreateDirect) {
                    $recreated = $this->recreateWanViaProvision($realDeviceId, $fullPath, $parentPath, $data, $vendor, $params);
                    return [
                        'success' => $recreated,
                        'message' => $recreated
                            ? 'Task buat ulang slot WAN dengan VLAN baru berhasil dikirim via Provision GenieACS.'
                            : 'Gagal mengirim task buat ulang WAN ke GenieACS.',
                    ];
                }

                if ($useZteProvision) {
                    return $this->dispatchZteWanViaProvision($realDeviceId, $fullPath, $parameters, $xsdTypeOverrides, $bindString, $params);
                }

                try {
                    $success = $this->dispatchSetParameters($realDeviceId, $parameters, $xsdTypeOverrides);
                    return [
                        'success' => $success,
                        'message' => $success ? 'Perubahan WAN berhasil dikirim ke perangkat.' : 'Gagal mengirim konfigurasi ke GenieACS.',
                    ];
                } catch (\Throwable $e) {
                    // Stage 2a (Huawei cwmp.9002 isolation): some Huawei firmware rejects X_HW_LANBIND
                    // in the same SetParameterValues batch as VLAN/Mode/ConnectionType (or rejects a
                    // port already bound to another WAN) with cwmp.9002: Internal error. Split the
                    // batch so core WAN edits survive and binding is attempted separately.
                    if ($isHuawei && !$isTr181 && $this->isIsolatableCwmpFault($e->getMessage())) {
                        $coreParams = [];
                        $coreOverrides = [];
                        $bindParams = [];
                        $bindOverrides = [];
                        foreach ($parameters as $pKey => $pVal) {
                            if (str_contains($pKey, '.X_HW_LANBIND.') || str_ends_with($pKey, '.X_HW_LANBinding')) {
                                $bindParams[$pKey] = $pVal;
                                if (isset($xsdTypeOverrides[$pKey])) {
                                    $bindOverrides[$pKey] = $xsdTypeOverrides[$pKey];
                                }
                            } else {
                                $coreParams[$pKey] = $pVal;
                                if (isset($xsdTypeOverrides[$pKey])) {
                                    $coreOverrides[$pKey] = $xsdTypeOverrides[$pKey];
                                }
                            }
                        }

                        if (!empty($bindParams) && !empty($coreParams)) {
                            try {
                                $coreOk = $this->dispatchSetParameters($realDeviceId, $coreParams, $coreOverrides);
                                if ($coreOk) {
                                    try {
                                        $bindOk = $this->dispatchSetParameters($realDeviceId, $bindParams, $bindOverrides);
                                        if ($bindOk) {
                                            return [
                                                'success' => true,
                                                'message' => 'Perubahan WAN berhasil dikirim (port binding Huawei diterapkan terpisah).',
                                            ];
                                        }
                                    } catch (\Throwable $bindEx) {
                                        $bindingIsolatedError = $bindEx->getMessage();
                                        Log::warning("AcsWanManagerService: Huawei X_HW_LANBIND rejected for {$realDeviceId}: " . $bindingIsolatedError);
                                        return [
                                            'success' => true,
                                            'binding_isolated_error' => $bindingIsolatedError,
                                            'message' => 'Konfigurasi WAN utama berhasil dikirim, tetapi port binding Huawei ditolak firmware (' . $bindingIsolatedError . '). Pastikan port LAN/SSID tidak sedang terikat pada koneksi WAN lain.',
                                        ];
                                    }
                                }
                            } catch (\Throwable $coreEx) {
                                $e = $coreEx;
                            }
                        }
                    }

                    // Stage 2: Some ONTs reject VLAN change while WAN interface is enabled; disable briefly then retry
                    if (!empty($writtenVlanPaths) && !$isTr181) {
                        try {
                            $this->driver->setParameterValues($realDeviceId, ["{$fullPath}.Enable" => false]);
                            $retryOk = $this->dispatchSetParameters($realDeviceId, $parameters, $xsdTypeOverrides);
                            if ($retryOk) {
                                return [
                                    'success' => true,
                                    'message' => 'Perubahan WAN (termasuk VLAN) berhasil dikirim setelah menonaktifkan interface sementara.',
                                ];
                            }
                        } catch (\Throwable $retryEx) {
                            $e = $retryEx;
                        }
                    }

                    // Stage 3: Safe recreate via single atomic GenieACS Provision for locked non-TR069 WANs
                    if ($vlanChanged && !$isTr069 && !$isTr181 && $recreateIfLocked) {
                        $recreated = $this->recreateWanViaProvision($realDeviceId, $fullPath, $parentPath, $data, $vendor, $params);
                        if ($recreated) {
                            return [
                                'success' => true,
                                'message' => 'Firmware ONT menolak edit VLAN di tempat; sistem otomatis mengirim task buat ulang WAN dengan VLAN baru ke GenieACS.',
                            ];
                        }
                    }

                    throw $e;
                }
            },
            userId: $userId,
            refreshPath: $refreshPaths,
            autoVerifyImmediately: !$shouldRecreateDirect
        );

        if ($bindingIsolatedError !== null && !empty($result['success'])) {
            $result['status'] = AcsVerificationEngine::STATUS_PENDING_VERIFY;
            $result['binding_isolated_error'] = $bindingIsolatedError;
            $result['message'] = 'Konfigurasi WAN utama berhasil disimpan, tetapi port binding Huawei ditolak firmware ('
                . $bindingIsolatedError
                . '). Pastikan port LAN/SSID tidak sedang terikat pada koneksi WAN lain.';

            return $result;
        }

        // Read-after-write check of the port binding: GenieACS acknowledges a queued task (HTTP 202)
        // long before the CPE applies the LAN/WLAN membership, so the binding is re-read explicitly.
        // Skipped against mocked drivers (unit tests) which expose no real device tree.
        if (!app()->runningUnitTests() && !($this->driver instanceof \Mockery\MockInterface)) {
            $zteRowOutcome = null;
            if ($isZte && !$isTr181 && $bindString !== '') {
                $zteRowOutcome = $this->ensureZtePortBindingRow($realDeviceId, $fullPath, $bindString, $params);
                $this->refreshZteBindingObjects($realDeviceId, $params);
            }
            $result = $this->applyPortBindingReadBack($result, $realDeviceId, $fullPath, $bindString, $vendor, $writeStartedAt, $zteRowOutcome['error'] ?? null);
        }

        // Stage 4: If Connection Request returned HTTP 200 synchronously yet ONT silently ignored the VLAN edit
        if (
            !$shouldRecreateDirect
            && !$useZteProvision
            && ($result['status'] ?? null) === AcsVerificationEngine::STATUS_PENDING_VERIFY
            && !empty($result['mismatches'])
            && $vlanChanged
            && !$isTr069
            && !$isTr181
            && $recreateIfLocked
            && !app()->runningUnitTests()
            && !($this->driver instanceof \Mockery\MockInterface)
            && method_exists($this->driver, 'getLastSetTaskStatus')
            && $this->driver->getLastSetTaskStatus() === 200
        ) {
            $recreated = $this->recreateWanViaProvision($realDeviceId, $fullPath, $parentPath, $data, $vendor, $params);
            if ($recreated) {
                return [
                    'success' => true,
                    'status' => AcsVerificationEngine::STATUS_PENDING_VERIFY,
                    'task_id' => $result['task_id'] ?? null,
                    'message' => 'Firmware ONT tidak menerapkan ubah VLAN langsung pada WAN eksisting; sistem otomatis mengirim task buat ulang WAN dengan VLAN baru via Provision GenieACS.',
                ];
            }
        }

        return $result;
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
