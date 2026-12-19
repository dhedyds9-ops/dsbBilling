<?php

namespace App\Livewire\Isp\Router;

use App\Livewire\AdminComponent;
use App\Models\ISP\Router as RouterModel;
use App\Models\ISP\Pop;
use App\Models\ISP\Vendor;
use App\Services\ISP\RouterService;
use App\Services\Provisioning\RouterProvisioningScriptGenerator;
use Illuminate\Support\Facades\Auth;

class Edit extends AdminComponent
{
    public $routerId;
    public $router;
    public $pop_id;
    public $vendor_id;
    public $code;
    public $name;
    public $description;
    public $model;
    public $serial_number;
    public $ip_address;
    public $api_port = 8728;
    public $winbox_port = 8291;
    public $use_ssl = false;
    public $timeout;
    public $username;
    public $password;
    public $radius_secret;
    public $routeros_version;
    public $status;
    public $hotspot_dns_name;

    // Accordion Toggle
    public $showAdvanced = false;

    // Quick Script Generator Modal
    public $showScriptModal = false;
    public $scriptTab = 'radius'; // 'radius' or 'isolir'
    public $connectionMode = 'public'; // 'public' or 'vpn'
    public $vpnProtocol = 'openvpn'; // 'openvpn' or 'pptp'
    public $vpnAssignedIp = '10.200.0.6';
    public $scriptVersion = 'v7';
    public $uplinkInterface = 'ether1';
    public $customRadiusIp = '';
    public $generatedScript = '';
    public $isolirScript = '';

    public function toggleAdvanced()
    {
        $this->showAdvanced = !$this->showAdvanced;
    }

    public function generateCode()
    {
        $clean = preg_replace('/[^a-zA-Z0-9]/', '', strtoupper($this->name ?: 'RTR'));
        $prefix = substr($clean, 0, 4) ?: 'RTR';
        $this->code = 'RTR-' . $prefix . '-' . rand(100, 999);
    }

    public function openScriptModal()
    {
        if (empty($this->customRadiusIp)) {
            $this->customRadiusIp = request()->getHost() === 'localhost' ? '127.0.0.1' : request()->getHost();
        }

        if (str_starts_with((string) $this->ip_address, '10.200.') || !empty($this->router->vpn_ip)) {
            $this->connectionMode = 'vpn';
            $this->vpnAssignedIp = (string) ($this->router->vpn_ip ?: $this->ip_address);
        } else {
            $this->connectionMode = 'public';
        }

        if (!empty($this->routeros_version) && in_array($this->routeros_version, ['v6', 'v7'])) {
            $this->scriptVersion = $this->routeros_version;
        }

        $this->buildScript();
        $this->showScriptModal = true;
    }

    public function closeScriptModal()
    {
        $this->showScriptModal = false;
    }

    public function updatedConnectionMode()
    {
        $this->buildScript();
    }

    public function updatedVpnProtocol()
    {
        $this->buildScript();
    }

    public function updatedVpnAssignedIp()
    {
        $this->buildScript();
    }

    public function updatedScriptVersion()
    {
        $this->buildScript();
    }

    public function updatedUplinkInterface()
    {
        $this->buildScript();
    }

    public function updatedCustomRadiusIp()
    {
        $this->buildScript();
    }

    public function regenerateCredentials()
    {
        $creds = RouterProvisioningScriptGenerator::generateApiCredentials($this->name ?: $this->router);
        $this->username = $creds['username'];
        $this->password = $creds['password'];
        $this->radius_secret = RouterProvisioningScriptGenerator::resolveRadiusSecret();
        $this->router->username = $this->username;
        $this->router->password = $this->password;
        $this->router->radius_secret = $this->radius_secret;

        if ($this->showScriptModal) {
            $this->buildScript();
        }
        session()->flash('info', "Kredensial API baru ({$this->username}) telah dibuat di form. Simpan perubahan dan terapkan skrip ke MikroTik.");
    }

    public function buildScript()
    {
        $tempRouter = clone $this->router;
        $tempRouter->name = $this->name ?: $this->router->name;
        $tempRouter->username = $this->username ?: RouterProvisioningScriptGenerator::generateApiCredentials($tempRouter)['username'];
        $tempRouter->password = $this->password ?: $this->router->password;
        $tempRouter->radius_secret = $this->radius_secret ?: RouterProvisioningScriptGenerator::resolveRadiusSecret();
        $tempRouter->ip_address = $this->ip_address ?: $this->router->ip_address;

        $generator = app(RouterProvisioningScriptGenerator::class);
        $options = [
            'connection_mode' => $this->connectionMode,
            'version' => $this->scriptVersion,
            'vpn_protocol' => $this->connectionMode === 'vpn' ? $this->vpnProtocol : null,
            'vpn_ip' => $this->connectionMode === 'vpn' ? (trim((string) $this->vpnAssignedIp) ?: null) : null,
            'host' => trim((string) $this->customRadiusIp) ?: null,
        ];
        $uplink = trim((string) $this->uplinkInterface) ?: 'ether1';
        $this->generatedScript = $generator->generateScript($tempRouter, $uplink, $options);
        $this->isolirScript = $this->generatedScript;
    }

    public function mount($id = null)
    {
        parent::mount();
        $this->activeModule = 'isp';
        $this->activePage = 'routers';
        $this->routerId = $id;
        
        $this->router = \App\Models\ISP\Router::findOrFail($id);

        $this->pop_id = $this->router->pop_id;
        $this->vendor_id = $this->router->vendor_id;
        $this->code = $this->router->code;
        $this->name = $this->router->name;
        $this->description = $this->router->description;
        $this->model = $this->router->model;
        $this->serial_number = $this->router->serial_number;
        $this->ip_address = $this->router->ip_address;
        $this->api_port = $this->router->api_port;
        $this->winbox_port = $this->router->winbox_port ?? 8291;
        $this->use_ssl = $this->router->use_ssl;
        $this->timeout = $this->router->timeout;
        $this->username = $this->router->username;
        $this->password = $this->router->password;
        $this->radius_secret = $this->router->radius_secret;
        $this->routeros_version = $this->router->routeros_version;
        $this->status = $this->router->status;
        $this->hotspot_dns_name = $this->router->hotspot_dns_name;

        $this->breadcrumbs = [
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'MikroTik', 'url' => route('isp.routers.index')],
            ['label' => 'Router', 'url' => route('isp.routers.index')],
            ['label' => $this->router->name, 'url' => route('isp.routers.show', $this->routerId)],
            ['label' => 'Edit'],
        ];
    }

    public function save()
    {
        $this->validate([
            'code' => 'required|unique:routers,code,' . $this->router->id,
            'name' => 'required|string|max:255',
            'status' => 'required|in:active,inactive',
            'hotspot_dns_name' => 'nullable|string|max:150',
        ]);

        $service = app(RouterService::class);
        $service->update($this->router, [
            'pop_id' => $this->pop_id,
            'vendor_id' => $this->vendor_id,
            'code' => $this->code,
            'name' => $this->name,
            'description' => $this->description,
            'model' => $this->model,
            'serial_number' => $this->serial_number,
            'ip_address' => $this->ip_address,
            'api_port' => $this->api_port,
            'winbox_port' => (int) ($this->winbox_port ?: 8291),
            'use_ssl' => $this->use_ssl,
            'timeout' => $this->timeout,
            'username' => $this->username,
            'password' => $this->password,
            'radius_secret' => $this->radius_secret,
            'routeros_version' => $this->routeros_version,
            'status' => $this->status,
            'hotspot_dns_name' => trim((string) $this->hotspot_dns_name) ?: null,
        ], Auth::user());

        $dnsName = trim((string) $this->hotspot_dns_name) ?: null;
        if ($dnsName !== null) {
            \App\Models\ISP\NasDevice::where(function ($q) {
                if (!empty($this->ip_address)) {
                    $q->orWhere('ip_address', $this->ip_address);
                }
                if (!empty($this->code)) {
                    $q->orWhere('code', $this->code);
                }
                if (!empty($this->name)) {
                    $q->orWhere('name', $this->name);
                }
            })->update(['hotspot_dns_name' => $dnsName]);
        }

        session()->flash('success', 'Router berhasil diperbarui!');
        return redirect()->route('isp.routers.show', $this->routerId);
    }

    public $testConnectionStatus = null;
    public $testConnectionMessage = null;
    public $connectedDevice = null;

    public function testConnection()
    {
        $this->validate([
            'ip_address' => 'required',
            'username' => 'required',
            'password' => 'required',
            'api_port' => 'required|numeric',
        ]);

        $this->testConnectionStatus = null;
        $this->testConnectionMessage = null;
        $this->connectedDevice = null;

        try {
            $tempRouter = new \App\Models\ISP\Router();
            $tempRouter->ip_address = $this->ip_address;
            $tempRouter->username = $this->username;
            $tempRouter->password = $this->password;
            $tempRouter->api_port = (int) $this->api_port;
            $tempRouter->use_ssl = (bool) $this->use_ssl;
            $tempRouter->timeout = 5;

            // 1. Socket Ping Check
            $fp = @fsockopen($this->ip_address, (int) $this->api_port, $errno, $errstr, 3);
            if (!$fp) {
                $this->testConnectionStatus = 'error';
                $this->testConnectionMessage = "Gagal menjangkau host pada port {$this->api_port}. Pastikan IP benar, router aktif, dan port API tidak terblokir firewall.";
                return;
            }
            fclose($fp);

            $service = app(\App\Integration\MikroTik\Services\RouterOSService::class);
            $driver = $service->getDriver($tempRouter);
            
            if ($driver->connect()) {
                $identity = '';
                $version = '';
                $boardName = '';

                try {
                    $sysInfo = $driver->getSystemInfo();
                    if (!empty($sysInfo['identity']) && $sysInfo['identity'] !== 'unknown') {
                        $identity = $sysInfo['identity'];
                    }
                    if (!empty($sysInfo['version']) && $sysInfo['version'] !== 'unknown') {
                        $version = $sysInfo['version'];
                    }
                    if (!empty($sysInfo['board_name']) && $sysInfo['board_name'] !== '-') {
                        $boardName = $sysInfo['board_name'];
                    }
                } catch (\Throwable $e) {}

                // Fallback manual query jika belum lengkap
                if (empty($identity)) {
                    try {
                        $ident = $driver->query('/system/identity/print');
                        if (isset($ident[0]['name'])) {
                            $identity = $ident[0]['name'];
                        } elseif (isset($ident['name'])) {
                            $identity = $ident['name'];
                        }
                    } catch (\Throwable $e) {}
                }

                if (empty($version) || empty($boardName)) {
                    try {
                        $sysRes = $driver->query('/system/resource/print');
                        $row = $sysRes[0] ?? (is_array($sysRes) ? $sysRes : []);
                        if (!empty($row)) {
                            $version = $version ?: ($row['version'] ?? '');
                            $boardName = $boardName ?: ($row['board-name'] ?? ($row['platform'] ?? ''));
                        }
                    } catch (\Throwable $e) {}
                }

                $driver->disconnect();

                // Auto-detect ROS version
                if (!empty($version)) {
                    if (str_starts_with($version, '7.')) {
                        $this->routeros_version = 'v7';
                    } elseif (str_starts_with($version, '6.')) {
                        $this->routeros_version = 'v6';
                    }
                }

                $this->testConnectionStatus = 'success';
                $details = array_filter([$identity, $boardName, $version ? "v{$version}" : null]);
                $this->testConnectionMessage = 'Berhasil terhubung ke Router! ' . ($details ? '(' . implode(' - ', $details) . ')' : '');
                $this->connectedDevice = [
                    'identity' => $identity,
                    'board' => $boardName,
                    'version' => $version,
                ];
            } else {
                $this->testConnectionStatus = 'error';
                $this->testConnectionMessage = "Port {$this->api_port} terbuka, tetapi autentikasi API ditolak. Pastikan Username dan Password benar, serta service API diaktifkan.";
            }
        } catch (\Throwable $e) {
            $this->testConnectionStatus = 'error';
            $this->testConnectionMessage = 'Koneksi gagal: ' . $e->getMessage();
        }
    }

    public function render()
    {
        $pops = Pop::active()->get();
        $vendors = Vendor::active()->get();
        return view('livewire.isp.router.edit', compact('pops', 'vendors'));
    }
}

