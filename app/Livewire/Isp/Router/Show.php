<?php

namespace App\Livewire\Isp\Router;

use App\Livewire\Isp\BaseNetworkComponent;
use App\Livewire\Isp\Router\Concerns\HasProvisioningScriptModal;
use App\Models\ISP\Router;
use App\Services\ISP\MonitoringService;
use Illuminate\Support\Facades\App;

class Show extends BaseNetworkComponent
{
    use HasProvisioningScriptModal;
    public $routerId;
    public Router $router;
    #[\Livewire\Attributes\Url(as: 'tab')]
    public string $activeTab = 'overview';
    public $systemInfo = [];
    public $isOnline = false;
    public $interfaces = [];
    public $pppActive = [];
    public $hotspotActive = [];

    public $logs = [];
    public $queueStats = [];
    public $pppServers = [];
    public $pppProfiles = [];
    public $pppSecrets = [];
    public $vpnServers = [];
    public string $searchPpp = '';
    #[\Livewire\Attributes\Url(as: 'dhcp_mac')]
    public string $dhcpSearchMac = '';
    #[\Livewire\Attributes\Url(as: 'dhcp_ip')]
    public string $dhcpSearchIp = '';
    #[\Livewire\Attributes\Url(as: 'dhcp_server')]
    public string $dhcpFilterServer = '';
    #[\Livewire\Attributes\Url(as: 'dhcp_search')]
    public string $searchDhcp = '';
    public string $searchHotspot = '';
        public $dhcpServers = [];
    public $dhcpLeases = [];
    public $firewallFilters = [];
    public $firewallNat = [];
    public $routes = [];
    
    // Traffic Graph
    public string $selectedTrafficInterface = '';
    public $liveTx = 0;
    public $liveRx = 0;
    public $liveTrafficData = [];
    public $hotspotServers = [];
    public $hotspotProfiles = [];
    public $hotspotServerProfiles = [];
    public $walledGarden = [];

    // Terminal
    public string $terminalInput = '';
    public array $terminalOutput = [];
    public bool $isTerminalRunning = false;
    
    public $provisioningToken = null;
    public $provisioningExpires = null;
    public bool $showProvisioningModal = false;
    public string $modalTab = 'oneline';
    public string $provisioningRawScript = '';
    public string $provisioningOneLiner = '';

    // Network Profile (VLAN)
    public $networkProfiles = [];
    public array $routerVlans = [];
    public bool $showVlanModal = false;
    public $vlanProfileId = null;
    public string $vlanName = '';
    public string $vlanDescription = '';
    public string $vlanType = 'pppoe';
    public $vlanTag = '';
    public $vlanIpPoolId = null;

        public function updatedSelectedTrafficInterface()
    {
        $this->liveTrafficData = [];
        $this->liveTx = 0;
        $this->liveRx = 0;
        $this->updateTraffic();
    }

    public function updateTraffic()
    {
        if (!$this->selectedTrafficInterface || $this->activeTab !== 'traffic') return;
        
        $driver = app(\App\Services\Adapters\Monitoring\MikroTikDriver::class);
        \Illuminate\Support\Facades\Log::info('Updating traffic', ['interface' => $this->selectedTrafficInterface, 'router_pwd' => $this->router->password ? 'exists' : 'missing']);
        $stats = $driver->getTrafficStats($this->router, $this->selectedTrafficInterface);
        \Illuminate\Support\Facades\Log::info('Stats', $stats);
        
        $this->liveTx = $stats['tx-bits-per-second'] ?? 0;
        $this->liveRx = $stats['rx-bits-per-second'] ?? 0;
        
        $data = $this->liveTrafficData;
        $data[] = [
            'time' => now()->format('H:i:s'),
            'tx' => (int) $this->liveTx,
            'rx' => (int) $this->liveRx
        ];
        
        if (count($data) > 20) {
            array_shift($data);
        }
        $this->liveTrafficData = $data;
        
        $this->dispatch('trafficUpdated', 
            time: array_column($data, 'time'),
            tx: array_column($data, 'tx'),
            rx: array_column($data, 'rx')
        );
    }

    public function mount($id = null)
    {
        parent::mount();
        $this->routerId = $id;
        $this->router = Router::with(['pop', 'vendor'])->findOrFail($id);
        $this->activeModule = 'isp';
        $this->activePage = 'routers';
        $this->breadcrumbs = [
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'MikroTik', 'url' => route('isp.routers.index')],
            ['label' => 'Router', 'url' => route('isp.routers.index')],
            ['label' => $this->router->name],
        ];

        $this->loadData();
    }

    public function loadData()
    {
        if ($this->activeTab === 'vlan' || $this->activeTab === 'network-profiles') {
            $this->loadNetworkProfiles();
        }

        $driver = app(\App\Services\Adapters\Monitoring\MikroTikDriver::class);

        if ($this->activeTab === 'vlan' || $this->activeTab === 'network-profiles') {
            $this->loadNetworkProfiles();
        }

        if (!$driver) {
            $this->isOnline = false;
            return;
        }

        // Always load basic system info for the header (Live from Driver)
        $this->systemInfo = $driver->getSystemInfo($this->router);
        $this->isOnline = $driver->ping($this->router);

        if ($this->activeTab === 'overview') {
            // Extra overview
        } elseif ($this->activeTab === 'interfaces') {
            $this->interfaces = $driver->getInterfaceStats($this->router);
            $this->queueStats = $driver->getQueueStats($this->router);
        } elseif ($this->activeTab === 'ppp') {
            $this->pppActive = $driver->getPPPActive($this->router);
            $this->pppServers = $driver->getPppServers($this->router);
            $this->pppProfiles = $driver->getPppProfiles($this->router);
            $this->pppSecrets = $driver->getPppSecrets($this->router);
            $this->vpnServers = $driver->getVpnServers($this->router);
        } elseif ($this->activeTab === 'hotspot') {
            $this->hotspotActive = $driver->getHotspotActive($this->router);
            $this->hotspotServers = $driver->getHotspotServers($this->router);
            $this->hotspotProfiles = $driver->getHotspotProfiles($this->router);
            $this->hotspotServerProfiles = $driver->getHotspotServerProfiles($this->router);
            $this->walledGarden = $driver->getWalledGarden($this->router);
                } elseif ($this->activeTab === 'dhcp') {
            $this->dhcpServers = $driver->getDhcpServers($this->router);
            $this->dhcpLeases = $driver->getDhcpLeases($this->router);
        } elseif ($this->activeTab === 'firewall') {
            $this->firewallFilters = $driver->getFirewallFilters($this->router);
            $this->firewallNat = $driver->getFirewallNat($this->router);
        } elseif ($this->activeTab === 'routing') {
            $this->routes = $driver->getRoutes($this->router);
                } elseif ($this->activeTab === 'traffic') {
            $this->interfaces = $driver->getInterfaceStats($this->router);
            if (empty($this->selectedTrafficInterface) && count($this->interfaces) > 0) {
                $this->selectedTrafficInterface = $this->interfaces[0]['name'] ?? '';
                $this->updateTraffic();
            }
        } elseif ($this->activeTab === 'vlan' || $this->activeTab === 'network-profiles') {
            $this->routerVlans = $driver->getVlans($this->router);
        } elseif ($this->activeTab === 'logs') {
            $this->logs = $driver->getLogs($this->router, 100);
        }
    }

    public function refreshData()
    {
        $this->loadData();
    }

    public function syncHotspotDnsName()
    {
        try {
            $driver = app(\App\Services\Adapters\Monitoring\MikroTikDriver::class);
            $dnsName = $driver->getHotspotDnsName($this->router);

            if (empty($dnsName)) {
                session()->flash('error', 'Tidak ditemukan DNS Name pada /ip/hotspot/profile router ini.');
                $this->dispatch('toast', type: 'warning', message: 'DNS Name Hotspot kosong di MikroTik.');
                return;
            }

            $this->router->hotspot_dns_name = $dnsName;
            $this->router->save();

            \App\Models\ISP\NasDevice::where(function ($q) {
                if (!empty($this->router->ip_address)) {
                    $q->orWhere('ip_address', $this->router->ip_address);
                }
                if (!empty($this->router->code)) {
                    $q->orWhere('code', $this->router->code);
                }
                if (!empty($this->router->name)) {
                    $q->orWhere('name', $this->router->name);
                }
            })->update(['hotspot_dns_name' => $dnsName]);

            $this->hotspotServerProfiles = $driver->getHotspotServerProfiles($this->router);
            session()->flash('success', "DNS Name Hotspot berhasil disinkronkan: {$dnsName}");
            $this->dispatch('toast', type: 'success', message: "DNS Name tersimpan: {$dnsName}");
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Sync Hotspot DNS Name failed', ['router_id' => $this->router->id, 'err' => $e->getMessage()]);
            session()->flash('error', 'Gagal mengambil DNS Name dari MikroTik: ' . $e->getMessage());
            $this->dispatch('toast', type: 'error', message: 'Gagal sync DNS Name: ' . $e->getMessage());
        }
    }

    public function setActiveTab($tab)
    {
        $this->activeTab = $tab;
        $this->loadData(); // Load data specifically for this tab to save API calls
    }

    public function executeTerminalCommand()
    {
        if (empty(trim($this->terminalInput))) {
            return;
        }

        $this->isTerminalRunning = true;
        
        // Add command to output log
        $this->terminalOutput[] = [
            'type' => 'input',
            'text' => '> ' . $this->terminalInput
        ];

        try {
            $driver = app(\App\Services\Adapters\Monitoring\MikroTikDriver::class);
            $response = $driver->runTerminalCommand($this->router, $this->terminalInput);
            
            if (isset($response['error'])) {
                $this->terminalOutput[] = [
                    'type' => 'error',
                    'text' => $response['error']
                ];
            } else {
                $this->terminalOutput[] = [
                    'type' => 'output',
                    'text' => json_encode($response, JSON_PRETTY_PRINT)
                ];
            }
        } catch (\Exception $e) {
            $this->terminalOutput[] = [
                'type' => 'error',
                'text' => 'Exception: ' . $e->getMessage()
            ];
        }

        $this->terminalInput = '';
        $this->isTerminalRunning = false;
        
        // Dispatch browser event to scroll to bottom
        $this->dispatch('terminal-updated');
    }

    protected function resolveProvisioningRouter(): ?Router
    {
        return $this->router;
    }

    public function generateProvisioningToken()
    {
        $this->openModalWithOptions($this->router);
    }

    public function resetDhcpFilters(): void
    {
        $this->dhcpSearchMac = '';
        $this->dhcpSearchIp = '';
        $this->dhcpFilterServer = '';
        $this->searchDhcp = '';
    }

    public function disconnectPpp($username)
    {
        try {
            $service = app(\App\Integration\MikroTik\Services\RouterOSService::class);
            $driver = $service->getDriver($this->router);
            if ($driver->connect()) {
                if ($driver->disconnectPppoeUser($username)) {
                    session()->flash('success', "User PPP {$username} berhasil diputuskan.");
                } else {
                    session()->flash('error', "Gagal memutuskan user PPP {$username}.");
                }
                $driver->disconnect();
            }
        } catch (\Throwable $e) {
            session()->flash('error', 'Error: ' . $e->getMessage());
        }
        $this->loadData();
    }

    public function disconnectHotspot($username)
    {
        try {
            $service = app(\App\Integration\MikroTik\Services\RouterOSService::class);
            $driver = $service->getDriver($this->router);
            if ($driver->connect()) {
                if ($driver->disconnectHotspotUser($username)) {
                    session()->flash('success', "User Hotspot {$username} berhasil diputuskan.");
                } else {
                    session()->flash('error', "Gagal memutuskan user Hotspot {$username}.");
                }
                $driver->disconnect();
            }
        } catch (\Throwable $e) {
            session()->flash('error', 'Error: ' . $e->getMessage());
        }
        $this->loadData();
    }

    public function closeProvisioningModal()
    {
        $this->showProvisioningModal = false;
        $this->provisioningToken = null;
        $this->provisioningRawScript = '';
    }
    
    public function rebootRouter()
    {
        $driver = app(\App\Services\Adapters\Monitoring\MikroTikDriver::class);
        $success = $driver->rebootRouter($this->router);
        
        if ($success) {
            session()->flash('success', 'Perintah reboot telah dikirim ke router.');
        } else {
            session()->flash('error', 'Gagal mengirim perintah reboot.');
        }
        
        $this->loadData();
    }

    public function backupRouter()
    {
        $driver = app(\App\Services\Adapters\Monitoring\MikroTikDriver::class);
        $result = $driver->backupRouter($this->router);
        
        if ($result) {
            session()->flash('success', "Backup berhasil dibuat di router dengan nama: {$result['filename']}");
        } else {
            session()->flash('error', 'Gagal membuat backup di router.');
        }
    }

        public function loadNetworkProfiles()
    {
        $this->networkProfiles = \App\Models\Provisioning\NetworkProfile::with('ipPool')
            ->where('router_id', $this->routerId)
            ->latest()
            ->get();
    }

    public function syncVlansFromRouter()
    {
        $driver = app(\App\Services\Adapters\Monitoring\MikroTikDriver::class);
        $vlans = $driver->getVlans($this->router);
        $this->routerVlans = $vlans;

        if (empty($vlans)) {
            $this->loadNetworkProfiles();
            session()->flash('error', 'Tidak ditemukan interface VLAN di MikroTik (atau API MikroTik gagal dihubungi).');
            return;
        }

        $pppoeIfaces = array_filter(array_column($driver->getPppServers($this->router), 'interface'));
        $hotspotIfaces = array_filter(array_column($driver->getHotspotServers($this->router), 'interface'));

        $imported = 0;
        foreach ($vlans as $vlan) {
            if ($this->importVlanEntry($vlan, $pppoeIfaces, $hotspotIfaces)) {
                $imported++;
            }
        }

        $this->loadNetworkProfiles();
        session()->flash('success', "Berhasil membaca " . count($vlans) . " VLAN dari MikroTik ({$imported} profil baru ditambahkan).");
    }

    public function importSingleRouterVlan(int $index)
    {
        $vlan = $this->routerVlans[$index] ?? null;
        if (!$vlan) {
            return;
        }

        $driver = app(\App\Services\Adapters\Monitoring\MikroTikDriver::class);
        $pppoeIfaces = array_filter(array_column($driver->getPppServers($this->router), 'interface'));
        $hotspotIfaces = array_filter(array_column($driver->getHotspotServers($this->router), 'interface'));

        $created = $this->importVlanEntry($vlan, $pppoeIfaces, $hotspotIfaces);
        $this->loadNetworkProfiles();

        if ($created) {
            session()->flash('success', 'VLAN ' . ($vlan['vlan-id'] ?? '-') . ' (' . ($vlan['name'] ?? '') . ') berhasil diimpor ke Network Profile.');
        } else {
            session()->flash('info', 'VLAN ' . ($vlan['vlan-id'] ?? '-') . ' sudah terdaftar pada router ini.');
        }
    }

    protected function importVlanEntry(array $vlan, array $pppoeIfaces = [], array $hotspotIfaces = []): bool
    {
        $vlanId = (int) ($vlan['vlan-id'] ?? 0);
        if ($vlanId < 1 || $vlanId > 4094) {
            return false;
        }

        $ifName = trim((string) ($vlan['name'] ?? "vlan-{$vlanId}"));
        $exists = \App\Models\Provisioning\NetworkProfile::where('router_id', $this->routerId)
            ->where('vlan_id', $vlanId)
            ->exists();

        if ($exists) {
            return false;
        }

        $type = 'static';
        if (in_array($ifName, $pppoeIfaces, true) || str_contains(strtolower($ifName), 'pppoe')) {
            $type = 'pppoe';
        } elseif (in_array($ifName, $hotspotIfaces, true) || str_contains(strtolower($ifName), 'hotspot')) {
            $type = 'hotspot';
        }

        $profileName = $ifName;
        if (\App\Models\Provisioning\NetworkProfile::where('name', $profileName)->exists()) {
            $profileName = "{$ifName} (VLAN {$vlanId} - {$this->router->code})";
        }

        $parentIf = trim((string) ($vlan['interface'] ?? ''));
        $comment = trim((string) ($vlan['comment'] ?? ''));
        $descParts = array_filter([
            $parentIf !== '' ? "Interface MikroTik: {$parentIf}" : null,
            $comment !== '' ? $comment : null,
        ]);

        \App\Models\Provisioning\NetworkProfile::create([
            'name' => $profileName,
            'description' => implode(' | ', $descParts) ?: "Sinkronisasi VLAN {$vlanId} dari MikroTik",
            'type' => $type,
            'router_id' => $this->routerId,
            'vlan_id' => $vlanId,
            'created_by' => auth()->id(),
            'updated_by' => auth()->id(),
        ]);

        return true;
    }

    public function openCreateVlanModal()
    {
        $this->resetVlanForm();
        $this->showVlanModal = true;
    }

    public function openEditVlanModal($id)
    {
        $profile = \App\Models\Provisioning\NetworkProfile::where('router_id', $this->routerId)->findOrFail($id);
        $this->vlanProfileId = $profile->id;
        $this->vlanName = $profile->name;
        $this->vlanDescription = $profile->description ?? '';
        $this->vlanType = $profile->type;
        $this->vlanTag = $profile->vlan_id;
        $this->vlanIpPoolId = $profile->ip_pool_id;
        $this->showVlanModal = true;
    }

    public function closeVlanModal()
    {
        $this->showVlanModal = false;
        $this->resetVlanForm();
    }

    public function resetVlanForm()
    {
        $this->vlanProfileId = null;
        $this->vlanName = '';
        $this->vlanDescription = '';
        $this->vlanType = 'pppoe';
        $this->vlanTag = '';
        $this->vlanIpPoolId = null;
        $this->resetErrorBag();
    }

    public function saveVlanProfile()
    {
        $this->validate([
            'vlanName' => 'required|string|max:255|unique:network_profiles,name,' . ($this->vlanProfileId ?: 'NULL') . ',id',
            'vlanDescription' => 'nullable|string',
            'vlanType' => 'required|in:pppoe,hotspot,static',
            'vlanTag' => 'required|integer|min:1|max:4094',
            'vlanIpPoolId' => 'nullable|exists:ip_pools,id',
        ], [
            'vlanName.required' => 'Nama Profile VLAN wajib diisi.',
            'vlanName.unique' => 'Nama Profile VLAN sudah digunakan.',
            'vlanType.required' => 'Tipe Layanan wajib dipilih.',
            'vlanTag.required' => 'VLAN ID wajib diisi.',
            'vlanTag.integer' => 'VLAN ID harus berupa angka (1-4094).',
            'vlanTag.min' => 'VLAN ID minimal 1.',
            'vlanTag.max' => 'VLAN ID maksimal 4094.',
        ]);

        \App\Models\Provisioning\NetworkProfile::updateOrCreate(
            [
                'id' => $this->vlanProfileId,
            ],
            [
                'name' => $this->vlanName,
                'description' => $this->vlanDescription,
                'type' => $this->vlanType,
                'router_id' => $this->routerId,
                'vlan_id' => $this->vlanTag,
                'ip_pool_id' => $this->vlanIpPoolId ?: null,
                'created_by' => auth()->id(),
                'updated_by' => auth()->id(),
            ]
        );

        $this->closeVlanModal();
        $this->loadNetworkProfiles();
        session()->flash('success', 'Network Profile (VLAN) berhasil disimpan!');
    }

    public function deleteVlanProfile($id)
    {
        $profile = \App\Models\Provisioning\NetworkProfile::where('router_id', $this->routerId)->findOrFail($id);

        if ($profile->vlan_id && \App\Models\Customer\CustomerService::where('network_profile_id', $id)->exists()) {
            session()->flash('error', 'Profile VLAN ini sedang digunakan oleh pelanggan.');
            return;
        }

        $profile->delete();
        $this->loadNetworkProfiles();
        session()->flash('success', 'Network Profile (VLAN) berhasil dihapus.');
    }

    public function render()
    {
        $ipPools = \App\Models\ISP\IpPool::all();
        return view('livewire.isp.router.show', [
            'ipPools' => $ipPools,
        ])->layout('layouts.router-panel', ['activeTab' => $this->activeTab]);
    }
}







