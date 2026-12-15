<?php

namespace App\Livewire\Crm\Customer;

use App\Livewire\AdminComponent;
use App\Models\CRM\Customer;
use App\Models\ISP\RadiusAccounting;
use Livewire\WithPagination;

class Customer360 extends AdminComponent
{
    use WithPagination;

    protected $paginationTheme = 'tailwind';
    public $customerId;
    protected $customer;
    public string $activeTab = 'profile';
    
    // Edit Customer State
    public $showEditModal = false;
    public $edit_name, $edit_phone, $edit_email, $edit_address, $edit_latitude, $edit_longitude;
    public $edit_reseller_id = '', $edit_branch_id = '', $edit_notes = '', $edit_status = 'active';
    
    // Edit Service State
    public $showEditServiceModal = false;
    public $edit_service_id;
    public $edit_service_type = 'pppoe';
    public $edit_service_profile_id = '';
    public $edit_service_username = '';
    public $edit_service_password = '';
    public $edit_service_password_mode = 'custom';

    // ACS WiFi Modal state
    public $showWifiModal = false;
    public $acsDeviceIdForWifi = null;
    public $wlanTarget = '1';
    public $availableWlans = [];
    public $wifiSsid = '';
    public $wifiPassword = '';
    public $wifiSaving = false;
    public $wifiErrorMessage = null;
    public $cachedDeviceParams = null;

    protected function getCustomer()
    {
        if (!$this->customer) {
            $this->customer = \App\Models\CRM\Customer::with([
                'customerServices.service',
                'customerServices.serviceProfile',
                'customerServices.acsDevice',
                'customerServices.onu.odp.odc',
                'customerServices.onu.ponPort',
                'customerServices.onu.olt',
                'customerServices.pppoeUser',
                'customerServices.hotspotUser',
                'customerServices.subscription',
                'invoices',
                'payments',
                'contracts',
                'installations', 'tickets',
            ])->findOrFail($this->customerId);
        }
        return $this->customer;
    }

    protected $tabs = [
        'profile' => 'Profil & Lokasi',
        'finance' => 'Keuangan & Tagihan',
        'device'  => 'Perangkat & Jaringan',
        'support' => 'Support & Teknis',
        'history' => 'Riwayat & Log',
    ];

    public function mount($id = null)
    {
        parent::mount();
        $this->activeModule = 'crm';
        $this->activePage = 'customers';
        $this->customerId = $id;
        $this->customer = Customer::findOrFail($this->customerId);
    }

    public function setActiveTab($tab)
    {
        $this->activeTab = $tab;
    }

    public function openEditModal()
    {
        $this->edit_name       = $this->getCustomer()->name;
        $this->edit_phone      = $this->getCustomer()->phone;
        $this->edit_email      = $this->getCustomer()->email;
        $this->edit_address    = $this->getCustomer()->address;
        $this->edit_latitude   = $this->getCustomer()->latitude;
        $this->edit_longitude  = $this->getCustomer()->longitude;
        $this->edit_reseller_id = $this->getCustomer()->reseller_id ?? '';
        $this->edit_branch_id  = $this->getCustomer()->branch_id ?? '';
        $this->edit_notes      = $this->getCustomer()->notes ?? '';
        $this->edit_status     = $this->getCustomer()->status ?? 'active';
        $this->showEditModal   = true;
    }

    public function updateCustomer()
    {
        $this->validate([
            'edit_name'        => 'required|string|max:255',
            'edit_phone'       => 'nullable|string|max:50',
            'edit_email'       => 'nullable|email|max:255',
            'edit_address'     => 'nullable|string',
            'edit_latitude'    => 'nullable|string',
            'edit_longitude'   => 'nullable|string',
            'edit_reseller_id' => 'nullable|exists:users,id',
            'edit_branch_id'   => 'nullable|exists:branches,id',
        ]);

        $customer = $this->getCustomer();
        $oldResellerId = $customer->reseller_id;
        $newResellerId = $this->edit_reseller_id ?: null;

        $customer->update([
            'name'        => $this->edit_name,
            'phone'       => $this->edit_phone,
            'email'       => $this->edit_email,
            'address'     => $this->edit_address,
            'latitude'    => $this->edit_latitude,
            'longitude'   => $this->edit_longitude,
            'status'      => $this->edit_status,
            'reseller_id' => $newResellerId,
            'branch_id'   => $this->edit_branch_id   ?: null,
            'notes'       => $this->edit_notes,
            'updated_by'  => auth()->id(),
        ]);

        // Cascade reseller_id changes to all child services if changed
        if ($oldResellerId !== $newResellerId) {
            \Illuminate\Support\Facades\DB::transaction(function () use ($customer, $newResellerId) {
                // Get all services bypassing branch scope (since Admin is running this)
                $services = \App\Models\Customer\CustomerService::withoutGlobalScope('branch_isolation')
                    ->where('customer_id', $customer->id)
                    ->get();
                
                foreach ($services as $service) {
                    $service->update(['reseller_id' => $newResellerId]);
                    
                    // Update PPPoE User
                    $pppoe = \App\Models\ISP\PPPoEUser::withoutGlobalScope('branch_isolation')
                        ->where('customer_service_id', $service->id)
                        ->first();
                    if ($pppoe) {
                        $pppoe->update(['reseller_id' => $newResellerId]);
                    }

                    // Update Hotspot User
                    $hotspot = \App\Models\ISP\HotspotUser::withoutGlobalScope('branch_isolation')
                        ->where('customer_service_id', $service->id)
                        ->first();
                    if ($hotspot) {
                        $hotspot->update(['reseller_id' => $newResellerId]);
                    }
                }
            });
        }

        $this->showEditModal = false;
        $this->getCustomer()->refresh();
        session()->flash('success', 'Data pelanggan berhasil diperbarui!');
    }

            public function updatedEditServicePasswordMode($val) {
        if ($val === 'same') $this->edit_service_password = $this->edit_service_username;
    }
    public function updatedEditServiceUsername($val) {
        if ($this->edit_service_password_mode === 'same') $this->edit_service_password = $val;
    }

    public function openEditServiceModal($serviceId)
    {
        $cs = \App\Models\Customer\CustomerService::with(['pppoeUser', 'hotspotUser'])->find($serviceId);
        if ($cs) {
            $this->edit_service_id = $cs->id;
            $this->edit_service_type = $cs->pppoeUser ? 'pppoe' : ($cs->hotspotUser ? 'hotspot' : 'pppoe');
            $this->edit_service_profile_id = $cs->service_profile_id ?? '';
            $this->edit_service_username = $cs->username ?? '';
            $this->edit_service_password = $cs->password ?? '';
            $this->edit_service_password_mode = ($this->edit_service_username === $this->edit_service_password && $this->edit_service_username !== '') ? 'same' : 'custom';
            $this->showEditServiceModal = true;
        }
    }

    public function updateService()
    {
        $this->validate([
            'edit_service_type' => 'required|in:pppoe,hotspot',
            'edit_service_profile_id' => 'required|exists:service_profiles,id',
            'edit_service_username' => 'required|string',
            'edit_service_password' => 'nullable|string',
        ]);

        $cs = \App\Models\Customer\CustomerService::with(['pppoeUser', 'hotspotUser'])->find($this->edit_service_id);
        if ($cs) {
            $newType = $this->edit_service_type;
            $oldType = $cs->pppoeUser ? 'pppoe' : ($cs->hotspotUser ? 'hotspot' : null);

            // Fetch the new profile to get details like billing_cycle
            $profile = \App\Models\ISP\ServiceProfile::find($this->edit_service_profile_id);

            $userUpdateData = [
                'username' => $this->edit_service_username,
                'service_profile_id' => $this->edit_service_profile_id,
            ];
            
            // Jika password diisi, gunakan yang baru. Jika kosong, gunakan password lama.
            $password = $this->edit_service_password ?: ($cs->password ?? '123456');
            $userUpdateData['password'] = $password;

            if ($newType !== $oldType) {
                // Change type
                if ($oldType === 'pppoe') $cs->pppoeUser()->delete();
                if ($oldType === 'hotspot') $cs->hotspotUser()->delete();

                // Create new
                $userUpdateData['billing_cycle'] = 'monthly';
                $userUpdateData['status'] = $cs->status ?? 'active';
                $userUpdateData['uuid'] = (string) \Illuminate\Support\Str::uuid();
                $userUpdateData['created_by'] = auth()->id();
                $userUpdateData['updated_by'] = auth()->id();
                $userUpdateData['reseller_id'] = $cs->customer->reseller_id ?? null;
                
                if ($newType === 'pppoe') {
                    $cs->pppoeUser()->create($userUpdateData);
                } else {
                    $cs->hotspotUser()->create($userUpdateData);
                }
            } else {
                // Update existing
                if ($newType === 'pppoe') {
                    $cs->pppoeUser()->update($userUpdateData);
                } else {
                    $cs->hotspotUser()->update($userUpdateData);
                }
            }
            
            // Update CustomerService itself
            $cs->update([
                'service_profile_id' => $this->edit_service_profile_id,
                'username' => $this->edit_service_username,
                'password' => $this->edit_service_password ?: $cs->password,
            ]);

            $this->showEditServiceModal = false;
            $this->getCustomer()->refresh();
            session()->flash('success', 'Layanan dan Paket berhasil diperbarui!');
        }
    }

        // === ACS / TR-069 FUNCTIONS ===
    public function rebootModem($deviceId)
    {
        try {
            $device = \App\Models\ACS\ACSDevice::findOrFail($deviceId);
            $driver = new \App\Services\Adapters\Monitoring\GenieACSDriver();
            $driver->rebootDevice($device->uuid);
            session()->flash('success', 'Perintah reboot telah dikirim ke modem.');
        } catch (\Exception $e) {
            session()->flash('error', 'Gagal mengirim perintah reboot: ' . $e->getMessage());
        }
    }

    public function resetModem($deviceId)
    {
        try {
            $device = \App\Models\ACS\ACSDevice::findOrFail($deviceId);
            $driver = new \App\Services\Adapters\Monitoring\GenieACSDriver();
            $driver->factoryResetDevice($device->uuid);
            session()->flash('success', 'Perintah Factory Reset telah dikirim ke modem.');
        } catch (\Exception $e) {
            session()->flash('error', 'Gagal reset modem: ' . $e->getMessage());
        }
    }

    public function openWifiModal($deviceId)
    {
        $this->acsDeviceIdForWifi = $deviceId;
        $this->showWifiModal = true;
        $this->cachedDeviceParams = null;
        $this->wifiErrorMessage = null;
        
        $this->availableWlans = $this->getAvailableWlans();
        if (!isset($this->availableWlans[$this->wlanTarget])) {
            $this->wlanTarget = (string)(array_key_first($this->availableWlans) ?? '1');
        }
        $this->loadWifiCredentials();
    }

    private function getAvailableWlans(): array
    {
        $wlans = [];
        try {
            $device = \App\Models\ACS\ACSDevice::findOrFail($this->acsDeviceIdForWifi);
            $driver = new \App\Services\Adapters\Monitoring\GenieACSDriver();
            if (!$this->cachedDeviceParams) {
                $this->cachedDeviceParams = $driver->getDeviceParameters($device->uuid);
            }
            $params = $this->cachedDeviceParams;
            if (!$params) return ['1' => 'WLAN 1 (2.4GHz)'];

            // Check TR-098
            $wlanNode = $params['InternetGatewayDevice']['LANDevice']['1']['WLANConfiguration'] ?? [];
            if (is_array($wlanNode)) {
                foreach ($wlanNode as $key => $node) {
                    if (is_numeric($key) && is_array($node)) {
                        $ssid = $node['SSID']['_value'] ?? $node['SSID'] ?? '';
                        $name = $ssid ? "WLAN $key ($ssid)" : "WLAN $key";
                        $wlans[(string)$key] = $name;
                    }
                }
            }

            // Check TR-181
            if (empty($wlans)) {
                $wlanNode = $params['Device']['WiFi']['SSID'] ?? [];
                if (is_array($wlanNode)) {
                    foreach ($wlanNode as $key => $node) {
                        if (is_numeric($key) && is_array($node)) {
                            $ssid = $node['SSID']['_value'] ?? $node['SSID'] ?? '';
                            $name = $ssid ? "WLAN $key ($ssid)" : "WLAN $key";
                            $wlans[(string)$key] = $name;
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("Customer360 getAvailableWlans error: " . $e->getMessage());
        }

        if (empty($wlans)) {
            $wlans = [
                '1' => 'WLAN 1 (Utama - 2.4GHz)',
                '5' => 'WLAN 5 (Utama - 5GHz)'
            ];
        }

        return $wlans;
    }
    
    public function updatedWlanTarget()
    {
        $this->loadWifiCredentials();
    }

    private function extractParam(array $params, string $path)
    {
        $parts = explode('.', $path);
        $node = $params;
        foreach ($parts as $p) {
            if (!is_array($node) || !array_key_exists($p, $node)) return null;
            $node = $node[$p];
        }
        return isset($node['_value']) ? $node['_value'] : null;
    }

    private function pathExists(array $params, string $path): bool
    {
        $parts = explode('.', $path);
        $node = $params;
        foreach ($parts as $p) {
            if (!is_array($node) || !array_key_exists($p, $node)) return false;
            $node = $node[$p];
        }
        return true;
    }

    public function loadWifiCredentials()
    {
        try {
            $device = \App\Models\ACS\ACSDevice::findOrFail($this->acsDeviceIdForWifi);
            $driver = new \App\Services\Adapters\Monitoring\GenieACSDriver();
            
            if (!$this->cachedDeviceParams) {
                $this->cachedDeviceParams = $driver->getDeviceParameters($device->uuid);
            }
            $params = $this->cachedDeviceParams;
            $wlanIndex = $this->wlanTarget;
            
            $this->wifiSsid = 
                $this->extractParam($params, "InternetGatewayDevice.LANDevice.1.WLANConfiguration.{$wlanIndex}.SSID")
                ?? $this->extractParam($params, "Device.WiFi.SSID.{$wlanIndex}.SSID") ?? '';
            
            $this->wifiPassword = 
                $this->extractParam($params, "InternetGatewayDevice.LANDevice.1.WLANConfiguration.{$wlanIndex}.PreSharedKey.1.KeyPassphrase")
                ?? $this->extractParam($params, "InternetGatewayDevice.LANDevice.1.WLANConfiguration.{$wlanIndex}.KeyPassphrase")
                ?? $this->extractParam($params, "Device.WiFi.AccessPoint.{$wlanIndex}.Security.KeyPassphrase") ?? '';
            
        } catch (\Exception $e) {
            $this->wifiErrorMessage = 'Gagal mengambil data WiFi: ' . $e->getMessage();
        }
    }

    public function saveWifi()
    {
        $this->validate([
            'wifiSsid' => 'required|string|min:3',
            'wifiPassword' => 'nullable|string|min:8',
        ]);

        $this->wifiSaving = true;
        $this->wifiErrorMessage = null;

        try {
            $device = \App\Models\ACS\ACSDevice::findOrFail($this->acsDeviceIdForWifi);
            $driver = new \App\Services\Adapters\Monitoring\GenieACSDriver();
            $wlanIndex = $this->wlanTarget;
            
            if (!$this->cachedDeviceParams) {
                $this->cachedDeviceParams = $driver->getDeviceParameters($device->uuid);
            }
            $params = $this->cachedDeviceParams;
            $paramsToSet = [];
            
            $ssidCandidates = ["InternetGatewayDevice.LANDevice.1.WLANConfiguration.{$wlanIndex}.SSID", "Device.WiFi.SSID.{$wlanIndex}.SSID"];
            foreach ($ssidCandidates as $path) {
                if ($this->pathExists($params, $path)) {
                    $paramsToSet[$path] = $this->wifiSsid;
                    break;
                }
            }
            if (!isset($paramsToSet[$ssidCandidates[0]]) && !isset($paramsToSet[$ssidCandidates[1]])) {
                $paramsToSet[$ssidCandidates[0]] = $this->wifiSsid;
            }
            
            if (!empty($this->wifiPassword)) {
                $passCandidates = [
                    "InternetGatewayDevice.LANDevice.1.WLANConfiguration.{$wlanIndex}.PreSharedKey.1.KeyPassphrase",
                    "InternetGatewayDevice.LANDevice.1.WLANConfiguration.{$wlanIndex}.KeyPassphrase",
                    "Device.WiFi.AccessPoint.{$wlanIndex}.Security.KeyPassphrase"
                ];
                $passSet = false;
                foreach ($passCandidates as $path) {
                    if ($this->pathExists($params, $path)) {
                        $paramsToSet[$path] = $this->wifiPassword;
                        $passSet = true;
                        break;
                    }
                }
                if (!$passSet) $paramsToSet[$passCandidates[0]] = $this->wifiPassword;
            }
            
            $trueDeviceId = $params['_id'] ?? $device->uuid;
            $driver->setParameterValues($trueDeviceId, $paramsToSet);

            // Record task log
            try {
                \App\Models\ACS\ACSTaskLog::create([
                    'device_id' => $device->id,
                    'task_name' => "Change WiFi (WLAN {$wlanIndex})",
                    'type' => "change_wifi_{$wlanIndex}",
                    'status' => 'completed',
                    'created_by' => auth()->id()
                ]);
            } catch (\Throwable) {}

            // Sync to ONU if linked
            if ($device->onu) {
                try {
                    $device->onu->update([
                        'wifi_ssid' => $this->wifiSsid,
                        'wifi_password' => $this->wifiPassword ?: $device->onu->wifi_password,
                    ]);
                } catch (\Throwable) {}
            }

            $this->cachedDeviceParams = null;
            $this->showWifiModal = false;
            session()->flash('success', 'Task perubahan WiFi berhasil dikirim ke modem!');
            $this->dispatch('notify', ['type' => 'success', 'message' => 'Task perubahan WiFi berhasil dikirim ke modem!']);
        } catch (\Exception $e) {
            $this->wifiErrorMessage = 'Gagal mengirim task WiFi: ' . $e->getMessage();
            session()->flash('error', 'Gagal mengirim task WiFi: ' . $e->getMessage());
        } finally {
            $this->wifiSaving = false;
        }
    }

    public function formatBytes($bytes, $precision = 2): string
    {
        $bytes = (float) $bytes;
        if ($bytes <= 0) return '0 B';
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        $bytes /= pow(1024, $pow);
        return round($bytes, $precision) . ' ' . $units[$pow];
    }

    public function formatSeconds($seconds): string
    {
        $seconds = (int) $seconds;
        if ($seconds <= 0) return '0 detik';
        $d = floor($seconds / 86400);
        $h = floor(($seconds % 86400) / 3600);
        $m = floor(($seconds % 3600) / 60);
        $s = $seconds % 60;
        
        $parts = [];
        if ($d > 0) $parts[] = "{$d}h";
        if ($h > 0) $parts[] = "{$h}j";
        if ($m > 0) $parts[] = "{$m}m";
        if ($s > 0 || empty($parts)) $parts[] = "{$s}d";
        return implode(' ', $parts);
    }

    public function render()
    {
        // Hydrate customer if not set
        if (!$this->customer) {
            $this->customer = \App\Models\CRM\Customer::with([
                'customerServices.service',
                'customerServices.serviceProfile',
                'customerServices.acsDevice',
                'customerServices.onu.odp.odc',
                'customerServices.onu.ponPort',
                'customerServices.onu.olt',
                'customerServices.pppoeUser',
                'customerServices.hotspotUser',
                'customerServices.subscription',
                'invoices',
                'payments',
                'contracts',
                'installations', 'tickets',
            ])->findOrFail($this->customerId);
        }
        
        $customer = $this->customer;
        // 1. Timeline Building
        $timeline = [];
        $timeline[] = ['date' => $this->getCustomer()->created_at, 'title' => 'Pendaftaran Akun', 'description' => 'Customer terdaftar di sistem', 'type' => 'create'];
        
        if ($this->getCustomer()->installations) {
            foreach ($this->getCustomer()->installations as $inst) {
                $timeline[] = ['date' => $inst->completed_at ?? $inst->scheduled_at ?? $inst->created_at, 'title' => 'Instalasi Jaringan', 'description' => $inst->notes ?? 'Instalasi pelanggan dilakukan', 'type' => 'installation'];
            }
        }
        
        if ($this->getCustomer()->tickets) {
            foreach ($this->getCustomer()->tickets as $tick) {
                $timeline[] = ['date' => $tick->created_at, 'title' => 'Komplain / Tiket', 'description' => $tick->subject ?? $tick->title ?? 'Tiket dibuat', 'type' => 'ticket'];
                if ($tick->resolved_at) {
                    $timeline[] = ['date' => $tick->resolved_at, 'title' => 'Tiket Diselesaikan', 'description' => 'Komplain telah diselesaikan', 'type' => 'ticket_resolved'];
                }
            }
        }
        
        if ($this->getCustomer()->invoices) {
            foreach ($this->getCustomer()->invoices as $inv) {
                if ($inv->status === 'paid' && $inv->paid_at) {
                    $timeline[] = ['date' => $inv->paid_at, 'title' => 'Pembayaran Tagihan', 'description' => 'Tagihan ' . $inv->invoice_number . ' Lunas', 'type' => 'payment'];
                }
            }
        }
        
        // Sort timeline descending by date
        usort($timeline, function($a, $b) {
            return $b['date'] <=> $a['date'];
        });

        // 2. Tickets
        $tickets = $this->getCustomer()->tickets ?? collect([]);

        // 3. Notifications (fetch if user_id exists)
        $notifications = collect([]);
        if ($this->getCustomer()->user_id) {
            $notifications = \App\Models\Notification\Notification::where('recipient_id', $this->getCustomer()->user_id)->orderBy('created_at', 'desc')->get()->map(function($notif) {
                return [
                    'title' => $notif->title,
                    'message' => $notif->message,
                    'created_at' => $notif->created_at,
                    'read' => $notif->status === 'read'
                ];
            });
        }

        // 4. Activities (Mock audit trail based on timeline but formatted for activities)
        $activities = [];
        foreach (array_slice($timeline, 0, 15) as $t) {
            $user = 'Sistem';
            $module = 'System';
            if ($t['type'] === 'create') { $user = $this->getCustomer()->createdBy->name ?? 'Admin'; $module = 'CRM'; }
            if ($t['type'] === 'installation') { $module = 'Teknisi'; }
            if ($t['type'] === 'ticket') { $module = 'Support'; }
            if ($t['type'] === 'payment') { $module = 'Finance'; }
            
            $activities[] = [
                'user' => $user,
                'action' => $t['title'] . ' - ' . $t['description'],
                'module' => $module,
                'time' => \Carbon\Carbon::parse($t['date'])->diffForHumans()
            ];
        }

        $invoices = $this->getCustomer()->invoices ?? collect([]);
        $payments = $this->getCustomer()->payments ?? collect([]);
        $installations = $this->getCustomer()->installations ?? collect([]);
        
        $devices = [];
        if ($this->getCustomer()->customerServices) {
            $this->getCustomer()->customerServices->each(function ($service) use (&$devices) {
                if ($service->onu) {
                    $devices[] = [
                        'id' => $service->onu->id, 
                        'type' => 'ONT', 
                        'brand' => $service->onu->brand ?? 'Unknown', 
                        'model' => $service->onu->model ?? 'Unknown', 
                        'serial' => $service->onu->serial_number ?? 'Unknown', 
                        'status' => $service->onu->status ?? 'active',
                        'wifi_ssid' => $service->onu->wifi_ssid ?? '-',
                        'wifi_password' => $service->onu->wifi_password ?? '-',
                        'topology' => [
                            'odp' => $service->onu->odp->name ?? 'Belum terhubung ODP',
                            'odc' => $service->onu->odp->odc->name ?? '-',
                            'pon_port' => $service->onu->formatted_pon_port ?? $service->onu->ponPort->name ?? '-',
                            'olt' => $service->onu->olt->name ?? 'Belum terhubung OLT',
                            'onu_id' => $service->onu->onu_id_on_olt ?? '-'
                        ]
                    ];
                }
            });
        }
        
        $monthlyBill = 0;
        if ($this->getCustomer()->customerServices) {
            $this->getCustomer()->customerServices->each(function ($service) use (&$monthlyBill) {
                if ($service->status !== 'terminated' && $service->status !== 'cancelled' && $service->serviceProfile) {
                    $price = (float) ($service->price ?? $service->serviceProfile->price ?? $service->serviceProfile->base_price ?? $service->monthly_fee ?? 0);
                    $monthlyBill += $price;
                }
            });
        }
        if ($monthlyBill <= 0 && $this->getCustomer()->customerServices) {
            foreach ($this->getCustomer()->customerServices as $service) {
                if ($service->serviceProfile) {
                    $p = (float) ($service->serviceProfile->price ?? $service->serviceProfile->base_price ?? 0);
                    if ($p > 0) {
                        $monthlyBill = $p;
                        break;
                    }
                }
            }
        }
        if ($monthlyBill <= 0 && $this->getCustomer()->invoices) {
            $latestInv = $this->getCustomer()->invoices->sortByDesc('created_at')->first();
            if ($latestInv) {
                $monthlyBill = (float) $latestInv->total_amount;
            }
        }

        $unpaidBill = 0;
        $unpaidDueDate = null;
        $latestPaidDueDate = null;
        $dueDateType = 'none';
        $dueDateExplanation = '';

        if ($this->getCustomer()->invoices && $this->getCustomer()->invoices->isNotEmpty()) {
            foreach ($this->getCustomer()->invoices as $inv) {
                if ($inv->status !== 'paid' && $inv->status !== 'cancelled') {
                    $unpaidBill += (float) $inv->total_amount;
                    if ($inv->due_date) {
                        if (!$unpaidDueDate || $inv->due_date->lt($unpaidDueDate)) {
                            $unpaidDueDate = $inv->due_date;
                        }
                    }
                }
            }

            $latestPaid = $this->getCustomer()->invoices->where('status', 'paid')
                ->sortByDesc(fn($i) => $i->due_date ?? $i->issue_date ?? $i->created_at)
                ->first();
            if ($latestPaid) {
                $latestPaidDueDate = $latestPaid->due_date ?? $latestPaid->issue_date;
            }
        }

        // Cek juga masa aktif layanan (expires_at) pada customer service / pppoe / hotspot
        $serviceExpiry = null;
        if ($this->getCustomer()->customerServices) {
            foreach ($this->getCustomer()->customerServices as $cs) {
                $exp = $cs->expires_at ?? $cs->pppoeUser?->expires_at ?? $cs->hotspotUser?->expires_at;
                if ($exp) {
                    $expCarbon = is_string($exp) ? \Carbon\Carbon::parse($exp) : $exp;
                    if (!$serviceExpiry || $expCarbon->gt($serviceExpiry)) {
                        $serviceExpiry = $expCarbon;
                    }
                }
            }
        }

        // SSOT siklus berikutnya: ambil next_billing_date terdekat yang belum lewat dari
        // subscription layanan pelanggan, agar konsisten dengan form Edit & engine billing.
        $subscriptionNextDue = null;
        if ($this->getCustomer()->customerServices) {
            foreach ($this->getCustomer()->customerServices as $cs) {
                $nb = $cs->subscription?->next_billing_date;
                if ($nb) {
                    $nbCarbon = is_string($nb) ? \Carbon\Carbon::parse($nb) : $nb;
                    if ($nbCarbon->gte(now()->startOfDay()) && (!$subscriptionNextDue || $nbCarbon->lt($subscriptionNextDue))) {
                        $subscriptionNextDue = $nbCarbon;
                    }
                }
            }
        }

        // Tentukan jatuh tempo efektif ($earliestDueDate) dan analisis penjelasannya
        if ($unpaidBill > 0 && $unpaidDueDate) {
            $earliestDueDate = $unpaidDueDate;
            $dueDateType = 'unpaid';
            $isOverdue = $unpaidDueDate->startOfDay()->lt(now()->startOfDay());
            $dueDateExplanation = $isOverdue 
                ? 'Tagihan tertunda melewati jatuh tempo' 
                : 'Jatuh tempo tagihan belum lunas';
        } elseif ($latestPaidDueDate || $subscriptionNextDue) {
            // Sudah lunas! Tentukan jatuh tempo periode berikutnya dari SSOT billing.
            if ($serviceExpiry && $serviceExpiry->gt(now())) {
                $earliestDueDate = $serviceExpiry;
                $dueDateExplanation = 'Jatuh tempo siklus langganan aktif (Lunas)';
            } elseif ($subscriptionNextDue) {
                $earliestDueDate = $subscriptionNextDue;
                $dueDateExplanation = 'Jatuh tempo periode berikutnya (Lunas)';
            } else {
                $nextDueDate = $latestPaidDueDate->copy()->addMonth();
                while ($nextDueDate->lt(now()->startOfDay())) {
                    $nextDueDate->addMonth();
                }
                $earliestDueDate = $nextDueDate;
                $dueDateExplanation = 'Jatuh tempo periode berikutnya (Lunas)';
            }
            $dueDateType = 'renewal';
        } elseif ($serviceExpiry) {
            $earliestDueDate = $serviceExpiry;
            $dueDateType = 'service_expiry';
            $dueDateExplanation = 'Masa aktif layanan pelanggan';
        } else {
            // Pelanggan baru terdaftar
            $earliestDueDate = $this->getCustomer()->created_at ? $this->getCustomer()->created_at->copy()->addMonth() : now()->addMonth();
            $dueDateType = 'new_customer';
            $dueDateExplanation = 'Estimasi jatuh tempo periode pertama';
        }

        $monitoring = [];
        if ($this->getCustomer()->customerServices) {
            $this->getCustomer()->customerServices->each(function ($service) use (&$monitoring) {
                $ip = 'Dynamic';
                $mac = 'N/A';
                if ($service->pppoeUser) {
                    $ip = $service->pppoeUser->static_ip ?? 'Dynamic';
                    $mac = $service->pppoeUser->mac_address ?? 'N/A';
                } elseif ($service->hotspotUser) {
                    $ip = $service->hotspotUser->static_ip ?? 'Dynamic';
                    $mac = $service->hotspotUser->mac_address ?? 'N/A';
                }
                
                $mon = [
                    'service' => $service->service->name ?? 'Unknown',
                    'status' => $service->status,
                    'onu_rx' => $service->onu->rx_power_dbm ?? 'N/A',
                    'onu_tx' => $service->onu->tx_power_dbm ?? 'N/A',
                    'onu_status' => $service->onu->status ?? 'Unknown',
                    'last_seen' => $service->onu->last_seen_at ?? 'Never',
                    'ip' => $ip,
                    'mac' => $mac,
                ];
                $monitoring[] = $mon;
            });
        }

        // Collect candidate usernames and service IDs for Radius Session History
        $serviceIds = $this->getCustomer()->customerServices ? $this->getCustomer()->customerServices->pluck('id')->filter()->values()->all() : [];
        $candidateUsernames = collect();
        if (!empty($this->getCustomer()->username)) {
            $candidateUsernames->push($this->getCustomer()->username);
        }
        if (!empty($this->getCustomer()->customer_code)) {
            $candidateUsernames->push($this->getCustomer()->customer_code);
        }
        if ($this->getCustomer()->customerServices) {
            foreach ($this->getCustomer()->customerServices as $cs) {
                if (!empty($cs->pppoeUser?->username)) {
                    $candidateUsernames->push($cs->pppoeUser->username);
                }
                if (!empty($cs->hotspotUser?->username)) {
                    $candidateUsernames->push($cs->hotspotUser->username);
                }
            }
        }
        $candidateUsernames = $candidateUsernames->filter()->unique()->values()->all();

        $baseRadiusQuery = RadiusAccounting::query()
            ->where(function ($q) use ($serviceIds, $candidateUsernames) {
                $hasCond = false;
                if (!empty($serviceIds)) {
                    $q->whereIn('customer_service_id', $serviceIds);
                    $hasCond = true;
                }
                if (!empty($candidateUsernames)) {
                    if ($hasCond) {
                        $q->orWhereIn('username', $candidateUsernames);
                    } else {
                        $q->whereIn('username', $candidateUsernames);
                        $hasCond = true;
                    }
                }
                if (!$hasCond) {
                    $q->whereRaw('1 = 0');
                }
            });

        $activeRadiusSession = (clone $baseRadiusQuery)->whereNull('acct_stop_time')->latest('acct_start_time')->first();
        $radiusStats = [
            'total_sessions'     => (clone $baseRadiusQuery)->count(),
            'currently_online'   => !empty($activeRadiusSession),
            'current_session'    => $activeRadiusSession,
            'total_time_seconds' => (clone $baseRadiusQuery)->sum('acct_session_time') ?: 0,
            'total_input_octets' => (clone $baseRadiusQuery)->sum('acct_input_octets') ?: 0,
            'total_output_octets'=> (clone $baseRadiusQuery)->sum('acct_output_octets') ?: 0,
        ];

        $radiusSessions = (clone $baseRadiusQuery)
            ->with(['radiusNas', 'nasDevice'])
            ->orderByDesc('acct_start_time')
            ->orderByDesc('id')
            ->paginate(10, ['*'], 'radius_page');

        return view('livewire.crm.customer.customer360', compact(
            'customer', 'monthlyBill', 
            'unpaidBill', 
            'earliestDueDate',
            'dueDateType',
            'dueDateExplanation',
            'timeline', 
            'activities', 
            'invoices', 
            'payments', 
            'tickets', 
            'devices', 
            'installations',
            'notifications',
            'monitoring',
            'radiusSessions',
            'radiusStats'
        ));
    }
}