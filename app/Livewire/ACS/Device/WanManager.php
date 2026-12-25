<?php

namespace App\Livewire\ACS\Device;

use Livewire\Component;
use App\Models\ACS\ACSDevice;
use App\Services\ACS\VendorCapabilityCatalog;
use App\Services\ACS\VendorDetector;
use App\Services\Adapters\Monitoring\GenieACSDriver;

class WanManager extends Component
{
    public ACSDevice $device;
    public $showWanModal = false;
    public $wanConnections = [];
    public $zteBindings = [];
    public $isLoading = false;
    public $rawParams = [];
    public string $detectedVendor = 'generic';

    // Form Edit & Create State
    public $isEditing = false;
    public $isCreating = false;
    public $editFullPath = '';
    public $formName = '';

    // Modes:
    // 'pppoe_route' => PPPoE Dial-up Route (ZTE/Huawei: IP_Routed, FiberHome: PPPoE_Routed, Slot: WANPPPConnection)
    // 'dhcp_route'  => IPoE / DHCP Route (IP_Routed, Slot: WANIPConnection)
    // 'bridge_ppp'  => WAN Bridge on WAN PPP Slot (PPPoE_Bridged, Slot: WANPPPConnection)
    // 'bridge_ip'   => WAN Bridge on WAN IP Slot (IP_Bridged, Slot: WANIPConnection)
    public $formMode = 'pppoe_route';
    public $formType = 'PPPoE';
    public $formServiceList = 'INTERNET';
    public $customServiceList = '';
    public bool $formVlanEnabled = true;
    public $formVlan = '';
    public $formNat = true;
    public $formUsername = '';
    public $formPassword = '';

    // Port Binding:
    public $bindLan = [1, 2, 3, 4];
    public $bindWlan = [1, 5];
    public $useManualBinding = false;
    public $customBindString = '';
    public bool $isNocLayout = false;

    public function mount(ACSDevice $device)
    {
        $this->device = $device;
        $this->detectedVendor = $this->detectVendor();
        $this->isNocLayout = request()->routeIs('noc.*') || request()->is('noc/*');
    }

    /**
     * Guard otorisasi terpusat (defense-in-depth) untuk seluruh aksi konfigurasi WAN.
     * Meniru pola App\Livewire\ACS\Device\Show::authorizeDeviceAction.
     */
    private function authorizeDeviceAction(array $permissions, string $actionLabel): void
    {
        $user = auth()->user();
        if (!$user) {
            abort(403, 'Autentikasi diperlukan untuk melakukan aksi ini.');
        }
        if ($user->isSuperAdmin()) {
            return;
        }
        foreach ($permissions as $perm) {
            if ($user->hasPermission($perm)) {
                return;
            }
        }
        abort(403, "Anda tidak memiliki izin untuk {$actionLabel}.");
    }

    /**
     * Resolusi identifier perangkat untuk GenieACS (SSOT).
     * Beberapa device baru hanya memiliki serial_number tanpa uuid; tanpa fallback ini
     * seluruh aksi WAN gagal karena GenieACS dipanggil dengan id kosong.
     */
    private function targetId(): string
    {
        foreach ([$this->device->uuid, $this->device->serial_number] as $candidate) {
            if (is_string($candidate) && trim($candidate) !== '') {
                return trim($candidate);
            }
        }
        return '';
    }

    public function openModal()
    {
        $this->authorizeDeviceAction(
            ['onu.view', 'onu.configure.wan', 'noc.onu.manage'],
            'melihat konfigurasi WAN'
        );
        $this->showWanModal = true;
        $this->isLoading = true;
    }

    public function detectVendor(array $params = []): string
    {
        // SSOT: klasifikasi vendor dipusatkan di VendorDetector agar konsisten
        // dengan VendorCapabilityCatalog, AcsTelemetryParser, dan AcsWanManagerService.
        $hints = [
            'manufacturer' => (string) (
                $params['DeviceID']['Manufacturer']['_value']
                ?? $params['_deviceId']['_Manufacturer']
                ?? $params['InternetGatewayDevice']['DeviceInfo']['Manufacturer']['_value']
                ?? $params['Device']['DeviceInfo']['Manufacturer']['_value']
                ?? $this->device->manufacturer
                ?? ''
            ),
            'product_class' => (string) ($this->device->product_class ?? $this->device->model ?? ''),
            'serial_number' => (string) ($this->device->serial_number ?? $this->device->onu?->serial_number ?? ''),
            'extra' => array_values(array_filter([
                $this->device->vendor?->name ?? '',
                $this->device->manufacturer ?? '',
                $this->device->product_class ?? '',
                $this->device->model ?? '',
                $this->device->serial_number ?? '',
                $this->device->onu?->vendor?->name ?? '',
                $this->device->onu?->serial_number ?? '',
                $params['DeviceID']['Manufacturer']['_value'] ?? '',
                $params['_deviceId']['_Manufacturer'] ?? '',
                $params['InternetGatewayDevice']['DeviceInfo']['Manufacturer']['_value'] ?? '',
                $params['Device']['DeviceInfo']['Manufacturer']['_value'] ?? '',
            ])),
        ];

        return VendorDetector::vendor($hints);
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

    public function loadWans()
    {
        try {
            $targetId = $this->targetId();
            if ($targetId === '') {
                session()->flash('error', 'Perangkat ini belum memiliki UUID maupun Serial Number yang valid untuk diakses via GenieACS.');
                $this->wanConnections = [];
                $this->isLoading = false;
                return;
            }

            $driver = app(GenieACSDriver::class);
            $params = $driver->getDeviceParameters($targetId);
            $this->rawParams = $params;

            $this->detectedVendor = $this->detectVendor($params);

            // Pre-process ZTE Port Bindings
            $this->zteBindings = [];
            if (isset($params['InternetGatewayDevice']['X_ZTE-COM_PortBinding']) && is_array($params['InternetGatewayDevice']['X_ZTE-COM_PortBinding'])) {
                foreach ($params['InternetGatewayDevice']['X_ZTE-COM_PortBinding'] as $key => $bindingNode) {
                    if ($key === '_object' || !is_array($bindingNode)) continue;
                    $wanIf = trim((string) ($bindingNode['WANInterface']['_value'] ?? ''), '.');
                    $lanIf = (string) ($bindingNode['LANInterface']['_value'] ?? '');
                    if ($wanIf !== '' && $lanIf !== '') {
                        $this->zteBindings[$wanIf] = $lanIf;
                    }
                }
            }

            $cs = $this->device->customerService ?? $this->device->onu?->customerService;
            $desiredState = $cs ? [
                'username' => $cs->username ?? $cs->pppoeUser?->username,
                'vlan_id' => $cs->serviceProfile?->vlan_id,
            ] : null;

            $this->wanConnections = \App\Services\ACS\AcsTelemetryParser::parseWanTree($params, $this->detectedVendor, $desiredState);
        } catch (\Throwable $e) {
            session()->flash('error', 'Gagal memuat WAN: ' . $e->getMessage());
        }
        $this->isLoading = false;
    }

    private function parseWanConnections($params, $vendor)
    {
        // SSOT: vendor WAN leaf names come from VendorCapabilityCatalog.
        $hwWan = VendorCapabilityCatalog::wanParams('huawei');
        $fhWan = VendorCapabilityCatalog::wanParams('fiberhome');

        $wans = [];
        $wanDevices = $params['InternetGatewayDevice']['WANDevice'] ?? [];
        if (!is_array($wanDevices)) return $wans;

        foreach ($wanDevices as $wdIndex => $wdNode) {
            if (!is_numeric($wdIndex) || !is_array($wdNode)) continue;
            
            $connDevices = $wdNode['WANConnectionDevice'] ?? [];
            if (!is_array($connDevices)) continue;

            foreach ($connDevices as $cdIndex => $cdNode) {
                if (!is_numeric($cdIndex) || !is_array($cdNode)) continue;

                $parentVlan = $cdNode['X_FH_WANGponLinkConfig'][$fhWan['vlan_param']]['_value'] ??
                              $cdNode['X_FH_WANGponLinkConfig'][$fhWan['vlan_write_param']]['_value'] ??
                              $cdNode['WANEthernetLinkConfig'][$hwWan['vlan_param']]['_value'] ??
                              $cdNode['WANEthernetLinkConfig'][$fhWan['vlan_param']]['_value'] ??
                              $cdNode[$fhWan['vlan_write_param']]['_value'] ??
                              null;

                // Cek PPPoE
                $ppp = $cdNode['WANPPPConnection'] ?? [];
                if (is_array($ppp)) {
                    foreach ($ppp as $pIndex => $pNode) {
                        if (!is_numeric($pIndex) || !is_array($pNode)) continue;
                        $fullPath = "InternetGatewayDevice.WANDevice.$wdIndex.WANConnectionDevice.$cdIndex.WANPPPConnection.$pIndex";
                        $wans[] = $this->extractWanData($pNode, 'PPPoE', "$wdIndex.$cdIndex.$pIndex", $fullPath, $parentVlan);
                    }
                }

                // Cek IPoE/Static/Bridge
                $ip = $cdNode['WANIPConnection'] ?? [];
                if (is_array($ip)) {
                    foreach ($ip as $iIndex => $iNode) {
                        if (!is_numeric($iIndex) || !is_array($iNode)) continue;
                        $fullPath = "InternetGatewayDevice.WANDevice.$wdIndex.WANConnectionDevice.$cdIndex.WANIPConnection.$iIndex";
                        $wans[] = $this->extractWanData($iNode, 'IPoE', "$wdIndex.$cdIndex.$iIndex", $fullPath, $parentVlan);
                    }
                }
            }
        }
        return $wans;
    }

    private function extractWanData($node, $type, $pathIndex, $fullPath = '', $parentVlan = null)
    {
        // SSOT: vendor WAN leaf names come from VendorCapabilityCatalog.
        $zteWan = VendorCapabilityCatalog::wanParams('zte');
        $hwWan = VendorCapabilityCatalog::wanParams('huawei');
        $fhWan = VendorCapabilityCatalog::wanParams('fiberhome');

        $name = $node['Name']['_value'] ?? "WAN $pathIndex";
        $nat = $node['NATEnabled']['_value'] ?? false;
        $connectionType = $node['ConnectionType']['_value'] ?? null;
        
        $vlan = $node['VLANID']['_value'] ??
                $node['X_BROADCOM_COM_VLANID']['_value'] ?? 
                $node[$zteWan['vlan_param']]['_value'] ?? 
                $node[$hwWan['vlan_param']]['_value'] ?? 
                $parentVlan;
                
        $serviceList = $node[$fhWan['service_list_param']]['_value'] ?? 
                       $node[$zteWan['service_list_param']]['_value'] ?? 
                       $node[$hwWan['service_list_param']]['_value'] ?? 
                       $node[$hwWan['service_list_alias_param']]['_value'] ?? 
                       '-';
                       
        $portBind = '';
        if (isset($node[$fhWan['port_bind_param']]['_value'])) {
            $portBind = $node[$fhWan['port_bind_param']]['_value'];
        } elseif (isset($node[$zteWan['port_bind_alias_param']]['_value'])) {
            $portBind = $node[$zteWan['port_bind_alias_param']]['_value'];
        } elseif (isset($node['X_ZTE-COM_LANInterface']['_value'])) {
            $portBind = $node['X_ZTE-COM_LANInterface']['_value'];
        } elseif (isset($node[$zteWan['port_bind_param']]['_value'])) {
            $portBind = $node[$zteWan['port_bind_param']]['_value'];
        } elseif ($fullPath && isset($this->zteBindings[$fullPath])) {
            $portBind = $this->zteBindings[$fullPath];
        } elseif (isset($node[$hwWan['port_bind_param']]['_value'])) {
            $portBind = $node[$hwWan['port_bind_param']]['_value'];
        } elseif (isset($node[$hwWan['port_bind_alias_param']]) && is_array($node[$hwWan['port_bind_alias_param']])) {
            $binds = [];
            foreach ($node[$hwWan['port_bind_alias_param']] as $k => $v) {
                if ($k === '_object' || $k === '_writable' || $k === '_timestamp') continue;
                if (isset($v['_value']) && ($v['_value'] == 1 || strtolower($v['_value']) == 'true')) {
                    $binds[] = $k;
                }
            }
            $portBind = implode(', ', $binds);
        } elseif (isset($node[$hwWan['port_bind_alias_param']]['_value'])) {
            $portBind = $node[$hwWan['port_bind_alias_param']]['_value'];
        }
                
        $username = $node['Username']['_value'] ?? null;

        // Friendly label
        $modeLabel = $type;
        if ($connectionType === 'PPPoE_Bridged') {
            $modeLabel = 'Bridge (PPP)';
        } elseif ($connectionType === 'IP_Bridged') {
            $modeLabel = 'Bridge (IP)';
        } elseif ($connectionType === 'PPPoE_Routed') {
            $modeLabel = 'PPPoE Route';
        } elseif ($connectionType === 'IP_Routed') {
            $modeLabel = $type === 'PPPoE' ? 'PPPoE Route' : 'IP Route (DHCP)';
        }

        return [
            'id' => $pathIndex,
            'name' => $name,
            'type' => $type,
            'mode_label' => $modeLabel,
            'connection_type' => $connectionType,
            'nat' => $nat,
            'vlan' => $vlan,
            'username' => $username,
            'service_list' => $serviceList,
            'port_bind' => $portBind,
            'fullPath' => $fullPath,
        ];
    }

    public function generateBindString(): string
    {
        if ($this->useManualBinding && !empty(trim($this->customBindString))) {
            return trim($this->customBindString);
        }

        $paths = [];
        $lans = (array) $this->bindLan;
        sort($lans);
        foreach ($lans as $l) {
            if ($l) $paths[] = "InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.{$l}";
        }

        $wlans = (array) $this->bindWlan;
        sort($wlans);
        foreach ($wlans as $w) {
            if ($w) $paths[] = "InternetGatewayDevice.LANDevice.1.WLANConfiguration.{$w}";
        }

        return implode(',', $paths);
    }

    public function syncBindStringToInputs()
    {
        $this->customBindString = $this->generateBindString();
    }

    public function applyPresetFiberhome()
    {
        $this->bindLan = [1];
        $this->bindWlan = [1, 5];
        $this->useManualBinding = false;
        $this->formServiceList = 'TR069,INTERNET';
        $this->customBindString = "InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.1,InternetGatewayDevice.LANDevice.1.WLANConfiguration.1,InternetGatewayDevice.LANDevice.1.WLANConfiguration.5";
    }

    public function applyPresetAllPorts()
    {
        $this->bindLan = [1, 2, 3, 4];
        $this->bindWlan = [1, 5, 6];
        $this->useManualBinding = false;
        $this->customBindString = $this->generateBindString();
    }

    public function updatedFormMode($value)
    {
        $vendor = $this->detectedVendor;
        $isFiberHome = str_contains($vendor, 'fiberhome');

        if ($value === 'pppoe_route') {
            $this->formType = 'PPPoE';
            $this->formNat = true;
            $this->formServiceList = $isFiberHome ? 'TR069,INTERNET' : 'INTERNET';
        } elseif ($value === 'dhcp_route') {
            $this->formType = 'IP_Routed';
            $this->formNat = true;
            $this->formServiceList = 'INTERNET';
        } elseif ($value === 'bridge_ppp') {
            $this->formType = 'PPPoE_Bridged';
            $this->formNat = false;
            $this->formServiceList = $this->bridgeServiceList();
        } elseif ($value === 'bridge_ip') {
            $this->formType = 'IP_Bridged';
            $this->formNat = false;
            $this->formServiceList = $this->bridgeServiceList();
        }
    }

    /**
     * SSOT default Service List untuk WAN bridge, mengikuti resep provisioning
     * produksi yang sudah terverifikasi:
     *  - ZTE       -> "OTHER" (meneruskan trafik sebagai bridge)
     *  - Huawei    -> "INTERNET"
     *  - FiberHome -> "INTERNET"
     */
    private function bridgeServiceList(): string
    {
        return $this->detectedVendor === 'zte' ? 'OTHER' : 'INTERNET';
    }

    public function updatedFormVlanEnabled($value)
    {
        if (!$value) {
            $this->formVlan = '';
        } elseif (empty($this->formVlan)) {
            $this->formVlan = '200';
        }
    }

    public function render()
    {
        return view('livewire.acs.device.wan-manager');
    }

    public function editWan($fullPath)
    {
        $wan = collect($this->wanConnections)->firstWhere('fullPath', $fullPath);
        if (!$wan) {
            session()->flash('error', 'Koneksi WAN tidak ditemukan.');
            return;
        }

        $this->isEditing = true;
        $this->isCreating = false;
        $this->editFullPath = $fullPath;
        $this->formName = $wan['name'];
        $this->formType = $wan['type'];
        
        $hasVlan = $wan['vlan'] !== null && (int)$wan['vlan'] > 0;
        $this->formVlanEnabled = $hasVlan;
        $this->formVlan = $hasVlan ? (string)$wan['vlan'] : '200';
        
        $this->formNat = (bool) $wan['nat'];
        $this->formUsername = $wan['username'] ?? '';
        $this->formPassword = ''; // Password selalu kosong demi keamanan

        // Set formMode based on connection type
        $connTypeUpper = strtoupper($wan['connection_type'] ?? '');
        $nameUpper = strtoupper($wan['name'] ?? '');

        if ($connTypeUpper === 'PPPOE_BRIDGED' || (str_contains($nameUpper, 'BRIDGE') && str_contains($fullPath, 'WANPPPConnection') && empty($wan['username']))) {
            $this->formMode = 'bridge_ppp';
            $this->formType = 'PPPoE_Bridged';
        } elseif ($connTypeUpper === 'IP_BRIDGED' || str_contains($nameUpper, '_B_') || (str_contains($nameUpper, 'BRIDGE') && str_contains($fullPath, 'WANIPConnection'))) {
            $this->formMode = 'bridge_ip';
            $this->formType = 'IP_Bridged';
        } elseif ($wan['type'] === 'PPPoE' || str_contains($connTypeUpper, 'PPPOE_ROUTED') || !empty($wan['username'])) {
            $this->formMode = 'pppoe_route';
            $this->formType = 'PPPoE';
        } else {
            $this->formMode = 'dhcp_route';
            $this->formType = 'IP_Routed';
        }
        
        $svc = $wan['service_list'] ?? '';
        if (in_array($svc, ['INTERNET', 'TR069,INTERNET', 'OTHER', 'TR069'])) {
            $this->formServiceList = $svc;
            $this->customServiceList = '';
        } else {
            $this->formServiceList = 'CUSTOM';
            $this->customServiceList = $svc !== '-' ? $svc : '';
        }

        $this->customBindString = $wan['port_bind'] ?? '';
        $this->useManualBinding = false;

        // Parse port_bind string ke checkbox bindLan & bindWlan jika ada
        if (!empty($wan['port_bind'])) {
            $parsedLans = [];
            $parsedWlans = [];
            $tokens = explode(',', $wan['port_bind']);
            foreach ($tokens as $token) {
                $token = trim($token);
                if (preg_match('/LANEthernetInterfaceConfig\.(\d+)/i', $token, $m)) {
                    $parsedLans[] = (int) $m[1];
                } elseif (preg_match('/WLANConfiguration\.(\d+)/i', $token, $m)) {
                    $parsedWlans[] = (int) $m[1];
                } elseif (preg_match('/^LAN(\d+)/i', $token, $m)) {
                    $parsedLans[] = (int) $m[1];
                } elseif (preg_match('/^SSID(\d+)/i', $token, $m)) {
                    $parsedWlans[] = (int) $m[1];
                }
            }
            if (!empty($parsedLans)) {
                $this->bindLan = array_values(array_unique($parsedLans));
            }
            if (!empty($parsedWlans)) {
                $this->bindWlan = array_values(array_unique($parsedWlans));
            }
        }
    }

    public function cancelEdit()
    {
        $this->isEditing = false;
        $this->editFullPath = '';
    }

    public function createWan()
    {
        $this->isEditing = false;
        $this->isCreating = true;
        
        $vendor = $this->detectedVendor;
        $isFiberHome = str_contains($vendor, 'fiberhome');

        $this->formMode = 'pppoe_route';
        $this->formType = 'PPPoE';
        $this->formVlanEnabled = true;
        $this->formVlan = '200';
        $this->formUsername = '';
        $this->formPassword = '';
        $this->formNat = true;
        $this->formServiceList = $isFiberHome ? 'TR069,INTERNET' : 'INTERNET';
        $this->customServiceList = '';

        if ($isFiberHome) {
            $this->applyPresetFiberhome();
        } else {
            $this->bindLan = [1, 2, 3, 4];
            $this->bindWlan = [1, 5, 6];
            $this->useManualBinding = false;
            $this->customBindString = $this->generateBindString();
        }
    }

    private function buildHuaweiBindJs(string $pathExpr, string $bindString, array $hwWan): string
    {
        if (trim($bindString) === '') {
            return '';
        }

        $lan = [];
        $wlan = [];
        foreach (preg_split('/[,\s]+/', trim($bindString)) ?: [] as $token) {
            $token = trim($token);
            if ($token === '') continue;
            if (preg_match('/(?:LANEthernetInterfaceConfig|Ethernet\.Interface)\.(\d+)/i', $token, $m)) {
                $lan[] = (int) $m[1];
            } elseif (preg_match('/WLANConfiguration\.(\d+)/i', $token, $m)) {
                $wlan[] = (int) $m[1];
            } elseif (preg_match('/^LAN(\d+)(?:Enable)?$/i', $token, $m)) {
                $lan[] = (int) $m[1];
            } elseif (preg_match('/^(?:SSID|WLAN)(\d+)(?:Enable)?$/i', $token, $m)) {
                $wlan[] = (int) $m[1];
            }
        }

        $children = [];
        foreach ([1, 2, 3, 4] as $i) {
            $children["Lan{$i}Enable"] = in_array($i, $lan, true);
        }
        foreach ([1, 2, 3, 4] as $i) {
            $children["SSID{$i}Enable"] = in_array($i, $wlan, true);
        }

        $baseParam = $hwWan['port_bind_alias_param'] ?? 'X_HW_LANBIND';
        $anyConn = false;
        $exposed = [];
        foreach ($this->rawParams['InternetGatewayDevice']['WANDevice'] ?? [] as $wdNode) {
            if (!is_array($wdNode)) continue;
            foreach ($wdNode['WANConnectionDevice'] ?? [] as $cdNode) {
                if (!is_array($cdNode)) continue;
                foreach (['WANPPPConnection', 'WANIPConnection'] as $slot) {
                    foreach ($cdNode[$slot] ?? [] as $conn) {
                        if (!is_array($conn)) continue;
                        $anyConn = true;
                        $bindNode = $conn[$baseParam] ?? null;
                        if (!is_array($bindNode)) continue;
                        foreach (array_keys($children) as $child) {
                            if (array_key_exists('_value', $bindNode[$child] ?? [])) {
                                $exposed[$child] = true;
                            }
                        }
                        foreach ([5, 6, 7, 8] as $i) {
                            $child = "SSID{$i}Enable";
                            if (array_key_exists('_value', $bindNode[$child] ?? [])) {
                                $children[$child] = in_array($i, $wlan, true);
                                $exposed[$child] = true;
                            }
                        }
                    }
                }
            }
        }

        $toWrite = $anyConn
            ? array_filter($children, fn (bool $on, string $child) => isset($exposed[$child]), ARRAY_FILTER_USE_BOTH)
            : $children;

        $lines = [];
        foreach ($toWrite as $child => $on) {
            $lines[] = 'declare(' . $pathExpr . ' + ' . json_encode(".{$baseParam}.{$child}") . ', {value: now}, {value: ' . ($on ? 'true' : 'false') . '});';
        }

        return implode("\n        ", $lines);
    }

    private function buildZteInlineBindJs(string $pathExpr, string $escapedBind, array $zteWan): string
    {
        if ($escapedBind === '') {
            return '';
        }

        $canonical = array_values(array_filter([
            $zteWan['port_bind_alias_param'] ?? '',
            $zteWan['port_bind_param'] ?? '',
        ], fn ($c) => is_string($c) && $c !== ''));

        $candidates = array_values(array_unique(array_merge(
            $canonical,
            ['X_ZTE-COM_LANInterface', 'X_CT-COM_LanInterface', 'X_CT-COM_LANInterface']
        )));

        $anyConn = false;
        $writable = [];
        foreach ($this->rawParams['InternetGatewayDevice']['WANDevice'] ?? [] as $wdNode) {
            if (!is_array($wdNode)) continue;
            foreach ($wdNode['WANConnectionDevice'] ?? [] as $cdNode) {
                if (!is_array($cdNode)) continue;
                foreach (['WANPPPConnection', 'WANIPConnection'] as $slot) {
                    foreach ($cdNode[$slot] ?? [] as $conn) {
                        if (!is_array($conn)) continue;
                        $anyConn = true;
                        foreach ($candidates as $leaf) {
                            $node = $conn[$leaf] ?? null;
                            if (is_array($node) && ($node['_writable'] ?? true) !== false) {
                                $writable[$leaf] = true;
                            }
                        }
                    }
                }
            }
        }

        $leaves = $anyConn ? array_values(array_intersect($candidates, array_keys($writable))) : $canonical;
        $lines = [];
        foreach ($leaves as $leaf) {
            $lines[] = 'declare(' . $pathExpr . ' + ' . json_encode('.' . $leaf) . ', {value: now}, {value: "' . $escapedBind . '"});';
        }

        return implode("\n        ", $lines);
    }

    private function buildZtePortBindingRowJs(string $wanPathExpr, string $escapedBind): string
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

    private function resolveZteVlanEnableLiteral(string $leaf, bool $enable): string
    {
        foreach ($this->rawParams['InternetGatewayDevice']['WANDevice'] ?? [] as $wdNode) {
            if (!is_array($wdNode)) continue;
            foreach ($wdNode['WANConnectionDevice'] ?? [] as $cdNode) {
                if (!is_array($cdNode)) continue;
                foreach (['WANPPPConnection', 'WANIPConnection'] as $slot) {
                    foreach ($cdNode[$slot] ?? [] as $conn) {
                        $node = is_array($conn) ? ($conn[$leaf] ?? null) : null;
                        if (!is_array($node)) continue;
                        if (($node['_type'] ?? null) === 'xsd:boolean' || is_bool($node['_value'] ?? null)) {
                            return $enable ? 'true' : 'false';
                        }
                        return $enable ? '1' : '0';
                    }
                }
            }
        }

        return $enable ? '1' : '0';
    }

    private function zteParentVlanWritable(string $leaf): bool
    {
        $anyPopulatedCd = false;
        foreach ($this->rawParams['InternetGatewayDevice']['WANDevice'] ?? [] as $wdNode) {
            if (!is_array($wdNode)) continue;
            foreach ($wdNode['WANConnectionDevice'] ?? [] as $cdNode) {
                if (!is_array($cdNode)) continue;
                $hasConn = (!empty($cdNode['WANPPPConnection']) && is_array($cdNode['WANPPPConnection']))
                    || (!empty($cdNode['WANIPConnection']) && is_array($cdNode['WANIPConnection']));
                if (!$hasConn) continue;
                $anyPopulatedCd = true;
                $node = $cdNode[$leaf] ?? null;
                if (is_array($node) && ($node['_writable'] ?? true) !== false) {
                    return true;
                }
            }
        }

        return !$anyPopulatedCd;
    }

    public function cancelCreate()
    {
        $this->isCreating = false;
    }

    public function saveNewWan()
    {
        $this->authorizeDeviceAction(
            ['onu.configure.wan', 'noc.onu.manage'],
            'membuat koneksi WAN baru'
        );

        $this->validate([
            'formMode' => 'required|in:pppoe_route,dhcp_route,bridge_ppp,bridge_ip',
        ]);

        if ($this->formMode === 'pppoe_route') {
            $this->validate([
                'formUsername' => 'required|string',
            ]);
        }

        if ($this->formVlanEnabled) {
            $this->validate([
                'formVlan' => 'required|numeric|min:1|max:4094',
            ]);
        }

        try {
            $targetId = $this->targetId();
            $driver = new \App\Services\Adapters\Monitoring\GenieACSDriver();
            $vendor = $this->detectedVendor;
            $isFiberHome = str_contains($vendor, 'fiberhome');
            $isZte = str_contains($vendor, 'zte');
            $isHuawei = str_contains($vendor, 'huawei') || str_contains($vendor, 'ecomtech');

            // SSOT: vendor WAN leaf names come from VendorCapabilityCatalog.
            $zteWan = VendorCapabilityCatalog::wanParams('zte');
            $hwWan = VendorCapabilityCatalog::wanParams('huawei');
            $fhWan = VendorCapabilityCatalog::wanParams('fiberhome');

            $vlanId = $this->formVlanEnabled ? (int) $this->formVlan : 0;
            $vlanEnabled = $this->formVlanEnabled ? 'true' : 'false';
            $serviceList = $this->formServiceList === 'CUSTOM' ? $this->customServiceList : $this->formServiceList;
            if (empty($serviceList)) {
                $serviceList = $isFiberHome ? 'TR069,INTERNET' : 'INTERNET';
            }

            // Determine slot object and connection mode
            if ($this->formMode === 'pppoe_route') {
                $connObj = "WANPPPConnection";
                $connType = $isFiberHome ? "PPPoE_Routed" : "IP_Routed";
                $isPppoeRoute = true;
                $natEnabled = $this->formNat ? 'true' : 'false';
            } elseif ($this->formMode === 'dhcp_route') {
                $connObj = "WANIPConnection";
                $connType = "IP_Routed";
                $isPppoeRoute = false;
                $natEnabled = $this->formNat ? 'true' : 'false';
            } elseif ($this->formMode === 'bridge_ppp') {
                $connObj = "WANPPPConnection";
                $connType = "PPPoE_Bridged";
                $isPppoeRoute = false;
                $natEnabled = 'false';
            } elseif ($this->formMode === 'bridge_ip') {
                $connObj = "WANIPConnection";
                $connType = "IP_Bridged";
                $isPppoeRoute = false;
                $natEnabled = 'false';
            }

            $formMode = $this->formMode;
            $username = addslashes($this->formUsername);
            $password = addslashes($this->formPassword);
            $bindString = addslashes($this->generateBindString());

            // Compute writable ZTE inline binding leaves (newer ZTE firmware such as F672Y / F6201B
            // drops X_ZTE-COM_PortBind or marks X_ZTE-COM_LanInterface read-only).
            $zteBindInlineJs = $isZte ? $this->buildZteInlineBindJs('pppPath', $bindString, $zteWan) : '';
            $zteBindRowJs = $isZte && $bindString !== '' ? $this->buildZtePortBindingRowJs('pppPath', $bindString) : '';
            $hwBindJs = $isHuawei && $bindString !== '' ? $this->buildHuaweiBindJs('pppPath', $bindString, $hwWan) : '';
            $connTriggerJs = ($connObj === 'WANPPPConnection' && !in_array($this->formMode, ['bridge_ppp', 'bridge_ip'], true))
                ? 'declare(pppPath + ".ConnectionTrigger", {value: now}, {value: "AlwaysOn"});'
                : '';
            $zteVlanEnOnJs = $this->resolveZteVlanEnableLiteral($zteWan['vlan_enable_param'] ?? 'X_ZTE-COM_VLANEnable', true);
            $zteVlanEnOffJs = $this->resolveZteVlanEnableLiteral($zteWan['vlan_enable_param'] ?? 'X_ZTE-COM_VLANEnable', false);
            $zteParentVlanOnJs = $this->zteParentVlanWritable($zteWan['vlan_param'] ?? 'X_ZTE-COM_VLANID')
                ? "declare(basePath + \".{$zteWan['vlan_param']}\", {value: now}, {value: {$vlanId}});"
                : '';
            $zteParentVlanOffJs = $this->zteParentVlanWritable($zteWan['vlan_param'] ?? 'X_ZTE-COM_VLANID')
                ? "declare(basePath + \".{$zteWan['vlan_param']}\", {value: now}, {value: 0});"
                : '';

            $credScript = '';
            if ($this->formMode === 'pppoe_route') {
                $credScript = <<<CRED
declare(pppPath + ".Username", {value: now}, {value: "{$username}"});
declare(pppPath + ".Password", {value: now}, {value: "{$password}"});
CRED;
            }

            // Compute target slot in advance so the provision reuses the slot pre-created by addObject.
            $wanDevices = $this->rawParams['InternetGatewayDevice']['WANDevice'] ?? [];
            $maxIdx = 0;
            $emptySlotIdx = null;
            if (isset($wanDevices['1']['WANConnectionDevice']) && is_array($wanDevices['1']['WANConnectionDevice'])) {
                foreach ($wanDevices['1']['WANConnectionDevice'] as $cdIndex => $cdNode) {
                    if (!is_numeric($cdIndex) || !is_array($cdNode)) continue;
                    $idx = (int)$cdIndex;
                    if ($idx > $maxIdx) $maxIdx = $idx;
                    $hasPpp = !empty($cdNode['WANPPPConnection']) && is_array($cdNode['WANPPPConnection']);
                    $hasIp = !empty($cdNode['WANIPConnection']) && is_array($cdNode['WANIPConnection']);
                    if (!$hasPpp && !hasIp && $emptySlotIdx === null) {
                        $emptySlotIdx = $idx;
                    }
                }
            }
            $targetWdIdx = ($emptySlotIdx !== null) ? $emptySlotIdx : max(1, $maxIdx + 1);
            $targetBasePath = "InternetGatewayDevice.WANDevice.1.WANConnectionDevice.{$targetWdIdx}";
            $targetFullPath = "{$targetBasePath}.{$connObj}.1";

            $script = <<<JS
const now = Date.now();
// Prefer pre-created target slot from addObject; fallback to empty slot or next index.
let basePath = null;
let preCreated = declare("{$targetFullPath}", {path: 1});
for (let t of preCreated) {
    basePath = "{$targetBasePath}";
    break;
}

if (!basePath) {
    let wanConns = declare("InternetGatewayDevice.WANDevice.1.WANConnectionDevice.*", {path: 1});
    let maxIdx = 0;

    for (let p of wanConns) {
        let idx = parseInt(p.path.split(".").pop());
        if (!isNaN(idx) && idx > maxIdx) maxIdx = idx;
        
        // Check if slot is empty (no PPP and no IP connection)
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

    // If no empty slot is found, create a new one
    if (!basePath) {
        basePath = "InternetGatewayDevice.WANDevice.1.WANConnectionDevice." + (maxIdx + 1);
        declare(basePath, {path: 1}, {path: 1});
    }
}

// Add Connection Object (dideklarasikan lebih awal agar pppPath valid di semua blok di bawah)
let pppPath = basePath + ".{$connObj}.1";
declare(pppPath, {path: 1}, {path: 1});

declare(pppPath + ".ConnectionType", {value: now}, {value: "{$connType}"});
declare(pppPath + ".NATEnabled", {value: now}, {value: {$natEnabled}});
declare(pppPath + ".Enable", {value: now}, {value: true});
declare(pppPath + ".Name", {value: now}, {value: "dsBilling_{$connType}_{$vlanId}"});

{$connTriggerJs}

if ("{$connObj}" === "WANIPConnection" && "{$connType}" === "IP_Routed") {
    declare(pppPath + ".AddressingType", {value: now}, {value: "DHCP"});
}

// Vendor specific VLAN
if ({$vlanEnabled} && {$vlanId} > 0) {
    if ("{$vendor}".includes("fiberhome")) {
        declare(pppPath + ".{$fhWan['vlan_enable_write_param']}", {value: now}, {value: true});
        declare(pppPath + ".{$fhWan['vlan_write_param']}", {value: now}, {value: {$vlanId}});
        // FiberHome: VLAN utama diset di level WANConnectionDevice (X_FH_WANGponLinkConfig).
        declare(basePath + ".X_FH_WANGponLinkConfig.{$fhWan['vlan_param']}", {value: now}, {value: {$vlanId}});
        declare(basePath + ".X_FH_WANGponLinkConfig.{$fhWan['vlan_write_param']}", {value: now}, {value: {$vlanId}});
        declare(basePath + ".X_FH_WANGponLinkConfig.Mode", {value: now}, {value: 1});
    } else if ("{$vendor}".includes("huawei") || "{$vendor}".includes("ecomtech")) {
        declare(basePath + ".WANEthernetLinkConfig.{$hwWan['vlan_param']}", {value: now}, {value: {$vlanId}});
        declare(basePath + ".WANEthernetLinkConfig.Mode", {value: now}, {value: 2});
        declare(pppPath + ".{$hwWan['vlan_param']}", {value: now}, {value: {$vlanId}});
    } else if ("{$vendor}".includes("zte")) {
        declare(pppPath + ".{$zteWan['vlan_param']}", {value: now}, {value: {$vlanId}});
        declare(pppPath + ".{$zteWan['vlan_enable_param']}", {value: now}, {value: {$zteVlanEnOnJs}});
        {$zteParentVlanOnJs}
    } else {
        declare(pppPath + ".{$fhWan['vlan_enable_write_param']}", {value: now}, {value: true});
        declare(pppPath + ".{$fhWan['vlan_write_param']}", {value: now}, {value: {$vlanId}});
        declare(basePath + ".WANEthernetLinkConfig.{$hwWan['vlan_param']}", {value: now}, {value: {$vlanId}});
        declare(basePath + ".VLANID", {value: now}, {value: {$vlanId}});
    }
} else {
    if ("{$vendor}".includes("fiberhome")) {
        declare(pppPath + ".{$fhWan['vlan_enable_write_param']}", {value: now}, {value: false});
        declare(pppPath + ".{$fhWan['vlan_write_param']}", {value: now}, {value: 0});
        declare(basePath + ".X_FH_WANGponLinkConfig.{$fhWan['vlan_param']}", {value: now}, {value: 0});
        declare(basePath + ".X_FH_WANGponLinkConfig.{$fhWan['vlan_write_param']}", {value: now}, {value: 0});
        declare(basePath + ".X_FH_WANGponLinkConfig.Mode", {value: now}, {value: 0});
    } else if ("{$vendor}".includes("huawei") || "{$vendor}".includes("ecomtech")) {
        declare(basePath + ".WANEthernetLinkConfig.{$hwWan['vlan_param']}", {value: now}, {value: 0});
        declare(basePath + ".WANEthernetLinkConfig.Mode", {value: now}, {value: 1});
    } else if ("{$vendor}".includes("zte")) {
        declare(pppPath + ".{$zteWan['vlan_enable_param']}", {value: now}, {value: {$zteVlanEnOffJs}});
        declare(pppPath + ".{$zteWan['vlan_param']}", {value: now}, {value: 0});
        {$zteParentVlanOffJs}
    }
}

// Service List
if ("{$vendor}".includes("fiberhome")) {
    declare(pppPath + ".{$fhWan['service_list_param']}", {value: now}, {value: "{$serviceList}"});
} else if ("{$vendor}".includes("huawei") || "{$vendor}".includes("ecomtech")) {
    declare(pppPath + ".{$hwWan['service_list_alias_param']}", {value: now}, {value: "{$serviceList}"});
    if ({$vlanEnabled} && {$vlanId} > 0) {
        declare(pppPath + ".{$hwWan['vlan_param']}", {value: now}, {value: {$vlanId}});
    }
} else if ("{$vendor}".includes("zte")) {
    declare(pppPath + ".{$zteWan['service_list_param']}", {value: now}, {value: "{$serviceList}"});
    if ({$vlanEnabled} && {$vlanId} > 0) {
        declare(pppPath + ".{$zteWan['vlan_param']}", {value: now}, {value: {$vlanId}});
        declare(pppPath + ".{$zteWan['vlan_enable_param']}", {value: now}, {value: {$zteVlanEnOnJs}});
        {$zteParentVlanOnJs}
    }
}

// Port Binding
if ("{$bindString}" !== "") {
    if ("{$vendor}".includes("fiberhome")) {
        declare(pppPath + ".{$fhWan['port_bind_param']}", {value: now}, {value: "{$bindString}"});
    } else if ("{$vendor}".includes("huawei") || "{$vendor}".includes("ecomtech")) {
        {$hwBindJs}
    } else if ("{$vendor}".includes("zte")) {
        {$zteBindInlineJs}
        {$zteBindRowJs}
    }
}

// Credentials (only if PPPoE Route)
{$credScript}
JS;

            // Dispatch AddObject so that hardware table instances are created on the ONT
            try {
                if ($emptySlotIdx === null) {
                    $driver->addObject($targetId, 'InternetGatewayDevice.WANDevice.1.WANConnectionDevice');
                }
                $driver->addObject($targetId, "InternetGatewayDevice.WANDevice.1.WANConnectionDevice.{$targetWdIdx}.{$connObj}");
            } catch (\Throwable) {}

            $provName = "temp_add_wan_" . $targetId;
            $driver->upsertProvision($provName, $script);
            $driver->addProvisionTask($targetId, $provName);

            session()->flash('success', 'Perintah pembuatan WAN (' . $connType . ') berhasil dikirim ke antrean GenieACS. Modem sedang di-trigger via Connection Request.');
            $this->isCreating = false;
            $this->loadWans();
        } catch (\Throwable $e) {
            session()->flash('error', 'Gagal membuat WAN: ' . $e->getMessage());
        }
    }

    public function saveWan()
    {
        $this->authorizeDeviceAction(
            ['onu.configure.wan', 'noc.onu.manage'],
            'mengubah konfigurasi WAN'
        );

        if (!$this->editFullPath) return;

        $pathParts = explode('.', $this->editFullPath);
        array_pop($pathParts); array_pop($pathParts);
        $parentPath = implode('.', $pathParts);

        $vendor = $this->detectedVendor;
        $isFiberHome = str_contains($vendor, 'fiberhome');
        $isZte = str_contains($vendor, 'zte');
        $isHuawei = str_contains($vendor, 'huawei') || str_contains($vendor, 'ecomtech');

        // SSOT: vendor WAN leaf names come from VendorCapabilityCatalog.
        $zteWan = VendorCapabilityCatalog::wanParams('zte');
        $hwWan = VendorCapabilityCatalog::wanParams('huawei');
        $fhWan = VendorCapabilityCatalog::wanParams('fiberhome');

        $isPppoeMode = ($this->formMode === 'pppoe_route');
        $isSlotIp = str_contains($this->editFullPath, 'WANIPConnection');
        
        if ($this->formVlanEnabled) {
            $this->validate([
                'formVlan' => 'required|numeric|min:1|max:4094',
            ]);
        }

        $vlanId = $this->formVlanEnabled ? (int) $this->formVlan : 0;
        $serviceVal = $this->formServiceList === 'CUSTOM' ? $this->customServiceList : $this->formServiceList;
        if (empty($serviceVal)) {
            $serviceVal = $isFiberHome ? 'TR069,INTERNET' : 'INTERNET';
        }
        $bindString = $this->generateBindString();

        // CASE 1: Migrating a WANIPConnection (e.g. 1_INTERNET_B_VID_) into PPPoE Dial-up
        if ($isPppoeMode && $isSlotIp) {
            $this->validate([
                'formUsername' => 'required|string',
            ]);

            try {
                $targetId = $this->targetId();
                $driver = new GenieACSDriver();
                $connType = $isFiberHome ? "PPPoE_Routed" : "IP_Routed";
                $username = addslashes($this->formUsername);
                $password = addslashes($this->formPassword);
                $escapedBind = addslashes($bindString);
                $vlanEnabled = $this->formVlanEnabled ? 'true' : 'false';
                $zteMigBindInlineJs = $isZte ? $this->buildZteInlineBindJs('pppPath', $escapedBind, $zteWan) : '';
                $zteMigBindRowJs = $isZte && $escapedBind !== '' ? $this->buildZtePortBindingRowJs('pppPath', $escapedBind) : '';
                $hwMigBindJs = $isHuawei && $escapedBind !== '' ? $this->buildHuaweiBindJs('pppPath', $escapedBind, $hwWan) : '';
                $zteMigVlanEnOnJs = $this->resolveZteVlanEnableLiteral($zteWan['vlan_enable_param'] ?? 'X_ZTE-COM_VLANEnable', true);
                $zteMigVlanEnOffJs = $this->resolveZteVlanEnableLiteral($zteWan['vlan_enable_param'] ?? 'X_ZTE-COM_VLANEnable', false);

                // Cari apakah perangkat sudah memiliki instance WANPPPConnection yang sah (seperti pada WANConnectionDevice.1)
                $existingPpp = collect($this->wanConnections)->first(function ($w) {
                    return str_contains($w['fullPath'] ?? '', 'WANPPPConnection');
                });

                $targetPppPath = $existingPpp['fullPath'] ?? ($parentPath . '.WANPPPConnection.1');
                
                // Ekstraksi parent WANConnectionDevice dari target PPP
                $targetParts = explode('.', $targetPppPath);
                array_pop($targetParts); array_pop($targetParts);
                $targetParentPath = implode('.', $targetParts);

                $script = <<<JS
const now = Date.now();

// 1. Nonaktifkan koneksi IP lama agar tidak bentrok (jangan deleteObject agar firmware FiberHome/ZTE tidak fault)
declare("{$this->editFullPath}.Enable", {value: now}, {value: false});

// 2. Aktifkan dan konfigurasi slot WAN PPP
let pppPath = "{$targetPppPath}";
let targetParent = "{$targetParentPath}";

declare(pppPath, {path: 1}, {path: 1});
declare(pppPath + ".Enable", {value: now}, {value: true});
declare(pppPath + ".ConnectionType", {value: now}, {value: "{$connType}"});
declare(pppPath + ".NATEnabled", {value: now}, {value: true});
declare(pppPath + ".Name", {value: now}, {value: "1_INTERNET_R_VID_{$vlanId}"});
declare(pppPath + ".ConnectionTrigger", {value: now}, {value: "AlwaysOn"});
declare(pppPath + ".Username", {value: now}, {value: "{$username}"});
if ("{$password}" !== "") {
    declare(pppPath + ".Password", {value: now}, {value: "{$password}"});
}

// 3. VLAN Tagging
if ({$vlanEnabled} && {$vlanId} > 0) {
    if ("{$vendor}".includes("fiberhome")) {
        declare(pppPath + ".{$fhWan['vlan_enable_write_param']}", {value: now}, {value: true});
        declare(pppPath + ".{$fhWan['vlan_write_param']}", {value: now}, {value: {$vlanId}});
        // FiberHome: VLAN utama diset di level WANConnectionDevice (X_FH_WANGponLinkConfig).
        declare(targetParent + ".X_FH_WANGponLinkConfig.{$fhWan['vlan_param']}", {value: now}, {value: {$vlanId}});
        declare(targetParent + ".X_FH_WANGponLinkConfig.{$fhWan['vlan_write_param']}", {value: now}, {value: {$vlanId}});
        declare(targetParent + ".X_FH_WANGponLinkConfig.Mode", {value: now}, {value: 1});
    } else if ("{$vendor}".includes("huawei") || "{$vendor}".includes("ecomtech")) {
        declare(targetParent + ".WANEthernetLinkConfig.{$hwWan['vlan_param']}", {value: now}, {value: {$vlanId}});
        declare(targetParent + ".WANEthernetLinkConfig.Mode", {value: now}, {value: 2});
        declare(pppPath + ".{$hwWan['vlan_param']}", {value: now}, {value: {$vlanId}});
    } else if ("{$vendor}".includes("zte")) {
        declare(pppPath + ".{$zteWan['vlan_param']}", {value: now}, {value: {$vlanId}});
        declare(pppPath + ".{$zteWan['vlan_enable_param']}", {value: now}, {value: {$zteMigVlanEnOnJs}});
    } else {
        declare(pppPath + ".{$fhWan['vlan_enable_write_param']}", {value: now}, {value: true});
        declare(pppPath + ".{$fhWan['vlan_write_param']}", {value: now}, {value: {$vlanId}});
        declare(targetParent + ".WANEthernetLinkConfig.{$hwWan['vlan_param']}", {value: now}, {value: {$vlanId}});
        declare(targetParent + ".VLANID", {value: now}, {value: {$vlanId}});
    }
} else {
    if ("{$vendor}".includes("fiberhome")) {
        declare(pppPath + ".{$fhWan['vlan_enable_write_param']}", {value: now}, {value: false});
        declare(pppPath + ".{$fhWan['vlan_write_param']}", {value: now}, {value: 0});
        declare(targetParent + ".X_FH_WANGponLinkConfig.{$fhWan['vlan_param']}", {value: now}, {value: 0});
        declare(targetParent + ".X_FH_WANGponLinkConfig.{$fhWan['vlan_write_param']}", {value: now}, {value: 0});
        declare(targetParent + ".X_FH_WANGponLinkConfig.Mode", {value: now}, {value: 0});
    } else if ("{$vendor}".includes("huawei") || "{$vendor}".includes("ecomtech")) {
        declare(targetParent + ".WANEthernetLinkConfig.{$hwWan['vlan_param']}", {value: now}, {value: 0});
        declare(targetParent + ".WANEthernetLinkConfig.Mode", {value: now}, {value: 1});
    } else if ("{$vendor}".includes("zte")) {
        declare(pppPath + ".{$zteWan['vlan_enable_param']}", {value: now}, {value: {$zteMigVlanEnOffJs}});
        declare(pppPath + ".{$zteWan['vlan_param']}", {value: now}, {value: 0});
    }
}

// Service List
if ("{$vendor}".includes("fiberhome")) {
    declare(pppPath + ".{$fhWan['service_list_param']}", {value: now}, {value: "{$serviceVal}"});
} else if ("{$vendor}".includes("huawei") || "{$vendor}".includes("ecomtech")) {
    declare(pppPath + ".{$hwWan['service_list_alias_param']}", {value: now}, {value: "{$serviceVal}"});
} else if ("{$vendor}".includes("zte")) {
    declare(pppPath + ".{$zteWan['service_list_param']}", {value: now}, {value: "{$serviceVal}"});
}

// Port Binding
if ("{$escapedBind}" !== "") {
    if ("{$vendor}".includes("fiberhome")) {
        declare(pppPath + ".{$fhWan['port_bind_param']}", {value: now}, {value: "{$escapedBind}"});
    } else if ("{$vendor}".includes("huawei") || "{$vendor}".includes("ecomtech")) {
        {$hwMigBindJs}
    } else if ("{$vendor}".includes("zte")) {
        {$zteMigBindInlineJs}
        {$zteMigBindRowJs}
    }
}
JS;

                try {
                    $driver->addObject($targetId, "{$parentPath}.WANPPPConnection");
                } catch (\Throwable) {}

                $provName = "temp_migrate_wan_" . $targetId;
                $driver->upsertProvision($provName, $script);
                $driver->addProvisionTask($targetId, $provName);

                // Optimistically update
                foreach ($this->wanConnections as &$w) {
                    if ($w['fullPath'] === $this->editFullPath) {
                        $w['name'] = "1_INTERNET_R_VID_{$vlanId}";
                        $w['type'] = 'PPPoE';
                        $w['mode_label'] = 'PPPoE Route';
                        $w['connection_type'] = $connType;
                        $w['vlan'] = $vlanId > 0 ? $vlanId : null;
                        $w['nat'] = true;
                        $w['username'] = $this->formUsername;
                        $w['service_list'] = $serviceVal;
                        if (!empty($bindString)) $w['port_bind'] = $bindString;
                    }
                }
                unset($w);

                session()->flash('success', "Task migrasi WAN ke PPPoE (User: {$this->formUsername}, VLAN: " . ($vlanId > 0 ? $vlanId : 'Untagged') . ") berhasil dikirim ke antrean GenieACS. Jika konfigurasi belum berubah pada modem, klik tombol 'Reboot Modem' atau 'Summon' agar modem segera mengunduh profil baru.");
                $this->isEditing = false;
                return;
            } catch (\Throwable $e) {
                session()->flash('error', 'Gagal migrasi ke PPPoE: ' . $e->getMessage());
                return;
            }
        }

        // CASE 2: Standard parameter update delegated to SSOT AcsWanManagerService
        try {
            $wanService = app(\App\Services\ACS\AcsWanManagerService::class);
            $res = $wanService->updateWanConnection(
                $this->targetId(),
                $this->editFullPath,
                [
                    'mode' => $this->formMode,
                    'vlan_enabled' => $this->formVlanEnabled,
                    'vlan_id' => $vlanId,
                    'service_list' => $serviceVal,
                    'nat_enabled' => (bool) $this->formNat,
                    'username' => $this->formUsername,
                    'password' => $this->formPassword,
                    'custom_binding' => $bindString,
                ],
                auth()->id()
            );

            if (!empty($res['success'])) {
                foreach ($this->wanConnections as &$w) {
                    if ($w['fullPath'] === $this->editFullPath) {
                        $w['vlan'] = $this->formVlanEnabled && $vlanId > 0 ? $vlanId : null;
                        $w['nat'] = (bool) $this->formNat;
                        $w['service_list'] = $serviceVal;
                        if (!empty($bindString)) {
                            $w['port_bind'] = $bindString;
                        }
                        if (!empty($this->formUsername)) {
                            $w['username'] = $this->formUsername;
                        }
                    }
                }
                unset($w);

                session()->flash('success', $res['message'] ?? 'Perubahan WAN berhasil dikirim ke perangkat.');
                $this->isEditing = false;
                $this->loadWans();
            } else {
                session()->flash('error', $res['message'] ?? 'Gagal mengirim task pembaruan WAN ke GenieACS.');
            }
        } catch (\Throwable $e) {
            session()->flash('error', 'Error: ' . $e->getMessage());
        }
    }

    public function rebootDevice()
    {
        $this->authorizeDeviceAction(
            ['onu.reboot', 'noc.onu.manage'],
            'reboot perangkat ONU'
        );

        try {
            $driver = new GenieACSDriver();
            $success = $driver->rebootDevice($this->targetId());
            if ($success) {
                session()->flash('success', 'Perintah reboot berhasil dikirim. Modem akan segera memuat konfigurasi baru.');
            } else {
                session()->flash('error', 'Gagal mengirim perintah reboot ke modem.');
            }
        } catch (\Throwable $e) {
            session()->flash('error', 'Gagal reboot: ' . $e->getMessage());
        }
    }

    public function summonDevice()
    {
        $this->authorizeDeviceAction(
            ['onu.view', 'onu.diagnose', 'noc.onu.manage'],
            'menyinkronkan perangkat ONU'
        );

        try {
            $driver = new GenieACSDriver();
            $res = $driver->summonDeviceResult($this->targetId());
            if (!empty($res['connection_request_success'])) {
                $this->device->update(['status' => 'online', 'last_contact' => now()]);
                if ($this->device->onu_id) {
                    \App\Models\ISP\Onu::withoutGlobalScopes()
                        ->where('id', $this->device->onu_id)
                        ->update(['status' => 'active', 'last_seen_at' => now()]);
                }
                session()->flash('success', 'Trigger Connection Request berhasil diterima modem. Sinkronisasi data dimulai.');
            } elseif (!empty($res['is_online'])) {
                $this->device->update(['status' => 'online', 'last_contact' => now()]);
                if ($this->device->onu_id) {
                    \App\Models\ISP\Onu::withoutGlobalScopes()
                        ->where('id', $this->device->onu_id)
                        ->update(['status' => 'active', 'last_seen_at' => now()]);
                }
                $diff = $res['last_inform_diff'] ?? 'beberapa saat lalu';
                session()->flash('success', "📡 Modem terverifikasi ONLINE di server ACS (Inform terakhir: {$diff}). Tugas refresh telah diantrikan.");
            } else {
                $this->device->update(['status' => 'offline', 'last_contact' => now()->subHours(1)]);
                if ($this->device->onu_id) {
                    \App\Models\ISP\Onu::withoutGlobalScopes()
                        ->where('id', $this->device->onu_id)
                        ->update(['status' => 'inactive', 'last_seen_at' => now()->subHours(1)]);
                }
                session()->flash('error', '⚠️ Modem tidak merespons Connection Request dan tidak aktif di ACS (Offline / Kabel optik tercabut / Modem mati). Status diperbarui ke OFFLINE.');
            }
            $this->loadWans();
        } catch (\Throwable $e) {
            session()->flash('error', 'Gagal summon modem: ' . $e->getMessage());
        }
    }

    public function deleteWan($fullPath)
    {
        $this->authorizeDeviceAction(
            ['onu.configure.wan', 'noc.onu.manage'],
            'menghapus koneksi WAN'
        );

        $wan = collect($this->wanConnections)->firstWhere('fullPath', $fullPath);
        if (!$wan) {
            session()->flash('error', 'Koneksi WAN tidak ditemukan.');
            return;
        }

        $svcUpper = strtoupper($wan['service_list'] ?? '');
        $nameUpper = strtoupper($wan['name'] ?? '');
        $vlanVal = (int) ($wan['vlan'] ?? 0);

        if (str_contains($svcUpper, 'TR069') || str_contains($nameUpper, 'TR069') || $vlanVal === 99) {
            session()->flash('error', 'Koneksi TR-069 dilindungi dan tidak boleh dihapus agar modem tidak kehilangan akses ke GenieACS.');
            return;
        }

        $wanName = $wan['name'] ?? 'WAN';

        try {
            $driver = new GenieACSDriver();

            $script = <<<JS
const now = Date.now();
declare("{$fullPath}.Enable", {value: now}, {value: false});
declare("{$fullPath}", null, {path: 0});
JS;

            $cleanId = preg_replace('/[^a-zA-Z0-9_-]/', '_', $this->targetId());
            $provName = "temp_del_wan_" . $cleanId;
            $driver->upsertProvision($provName, $script);

            $dispatched = $driver->addProvisionTask($this->targetId(), $provName);
            if (!$dispatched) {
                $err = $driver->getLastError();
                session()->flash('error', 'Gagal mengirim perintah hapus koneksi WAN' . ($err ? ': ' . $err : '.'));
                return;
            }

            try {
                $driver->deleteObject($this->targetId(), $fullPath);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning("deleteWan: deleteObject gagal untuk {$fullPath}: " . $e->getMessage());
            }

            $this->wanConnections = collect($this->wanConnections)
                ->reject(fn($w) => $w['fullPath'] === $fullPath)
                ->values()
                ->all();

            session()->flash('success', "Perintah hapus koneksi WAN '{$wanName}' berhasil dikirim ke antrean GenieACS. Jika belum terhapus di modem, klik 'Reboot Modem' atau 'Summon'.");
        } catch (\Throwable $e) {
            session()->flash('error', 'Gagal menghapus koneksi WAN: ' . $e->getMessage());
        }
    }
}
