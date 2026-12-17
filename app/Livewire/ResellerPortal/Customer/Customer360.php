<?php

namespace App\Livewire\ResellerPortal\Customer;

use App\Livewire\AdminComponent;
use App\Models\CRM\Customer;
use App\Models\ISP\RadiusAccounting;
use App\Traits\ManagesCashRenewalInList;
use Livewire\WithPagination;

class Customer360 extends AdminComponent
{
    use WithPagination;
    use ManagesCashRenewalInList;

    protected $paginationTheme = 'tailwind';
    public $customerId;
    protected $customer;
    public string $activeTab = 'profile';
    
    // Edit Customer State
    public $showEditModal = false;
    public $edit_name, $edit_phone, $edit_email, $edit_address, $edit_latitude, $edit_longitude;
    public $edit_reseller_id = '', $edit_branch_id = '', $edit_notes = '', $edit_status = 'active';
    public $edit_onu_sn = '';
    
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
    public $wifiSsid = '';
    public $wifiPassword = '';

    protected function getCustomer()
    {
        if (!$this->customer) {
            $this->customer = \App\Models\CRM\Customer::withoutGlobalScopes()->with([
                'customerServices' => function ($query) {
                    $query->withoutGlobalScopes()
                          ->with([
                              'service' => fn($q) => $q->withoutGlobalScopes(),
                              'serviceProfile' => fn($q) => $q->withoutGlobalScopes(),
                              'onu.odp.odc', 'onu.ponPort', 'onu.olt',
                              'pppoeUser' => fn($q) => $q->withoutGlobalScopes(),
                              'hotspotUser' => fn($q) => $q->withoutGlobalScopes(),
                          ]);
                },
                'invoices' => fn($q) => $q->withoutGlobalScopes(),
                'payments' => fn($q) => $q->withoutGlobalScopes(),
                'contracts' => fn($q) => $q->withoutGlobalScopes(),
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
        $this->edit_onu_sn     = $this->getCustomer()->onu_device['sn'] ?? '';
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
            'edit_onu_sn'      => 'nullable|string|max:100',
        ]);

        if ($this->edit_phone) {
            try {
                \App\Services\CRM\CustomerValidationService::validatePhone($this->edit_phone, $this->getCustomer()->id, $this->getCustomer()->user_id);
            } catch (\InvalidArgumentException $e) {
                $this->addError('edit_phone', $e->getMessage());
                session()->flash('error', $e->getMessage());
                return;
            }
        }

        $this->getCustomer()->update([
            'name'        => $this->edit_name,
            'phone'       => $this->edit_phone,
            'email'       => $this->edit_email,
            'address'     => $this->edit_address,
            'latitude'    => $this->edit_latitude,
            'longitude'   => $this->edit_longitude,
            'status'      => $this->edit_status,
            'reseller_id' => $this->edit_reseller_id ?: null,
            'branch_id'   => $this->edit_branch_id   ?: null,
            'notes'       => $this->edit_notes,
            'updated_by'  => auth()->user()->getEffectiveResellerId(),
        ]);

        // Manage ONU SN
        $actualOnuId = null;
        if (!empty(trim((string)$this->edit_onu_sn))) {
            $cleanSn = strtoupper(trim($this->edit_onu_sn));
            $onu = \App\Models\ISP\Onu::where('serial_number', $cleanSn)->orWhere('id', $cleanSn)->first();
            if (!$onu) {
                $onu = \App\Models\ISP\Onu::create([
                    'name' => 'ONU-' . $cleanSn,
                    'code' => 'ONU-' . strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $cleanSn), -6)),
                    'model' => 'ONT',
                    'serial_number' => $cleanSn,
                    'status' => 'active',
                    'branch_id' => $this->getCustomer()->branch_id,
                    'created_by' => auth()->id(),
                ]);
            }
            $actualOnuId = $onu->id;
        }

        $service = $this->getCustomer()->customerServices()->first();
        if ($service) {
            $service->update(['onu_id' => $actualOnuId]);
        } elseif ($actualOnuId) {
            $this->getCustomer()->customerServices()->create([
                'uuid' => (string) \Illuminate\Support\Str::uuid(),
                'onu_id' => $actualOnuId,
                'status' => 'active',
                'created_by' => auth()->id(),
            ]);
        }

        $this->showEditModal = false;
        $this->getCustomer()->refresh();
        session()->flash('success', 'Data pelanggan dan ONU berhasil diperbarui!');
    }

    public function saveCoordinates($lat, $lng)
    {
        $lat = trim((string)$lat);
        $lng = trim((string)$lng);

        if (!$lat || !$lng) {
            session()->flash('error', 'Titik koordinat Latitude dan Longitude wajib diisi.');
            return;
        }

        $customer = $this->getCustomer();
        $customer->update([
            'latitude' => $lat,
            'longitude' => $lng,
        ]);

        // Sync with associated ONU device if present
        $customer->customerServices()->each(function ($svc) use ($lat, $lng) {
            if ($svc->onu_id && $svc->onu) {
                $svc->onu->update([
                    'latitude' => $lat,
                    'longitude' => $lng,
                ]);
            }
        });

        $this->getCustomer()->refresh();
        session()->flash('success', 'Titik koordinat lokasi pelanggan berhasil disimpan!');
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
                $userUpdateData['created_by'] = auth()->user()->getEffectiveResellerId();
                $userUpdateData['updated_by'] = auth()->user()->getEffectiveResellerId();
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

            // SSOT: saat paket diganti dari Customer360 reseller, sinkronkan harga
            // berlangganan (recurring_price) & invoice periode berjalan yang belum lunas
            // ke paket baru agar tidak menyisakan tagihan berharga paket lama.
            app(\App\Services\Billing\ServiceBillingProvisioner::class)
                ->syncSubscriptionPrice($cs->fresh());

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
        $this->wlanTarget = '1';
        
        $this->showWifiModal = true;
        $this->loadWifiCredentials();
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
            $wlanIndex = $this->wlanTarget === '1' ? '1' : '5';
            
            $this->wifiSsid = 
                $this->extractParam($params, "InternetGatewayDevice.LANDevice.1.WLANConfiguration.{$wlanIndex}.SSID")
                ?? $this->extractParam($params, "Device.WiFi.SSID.{$wlanIndex}.SSID") ?? '';
            
            $this->wifiPassword = 
                $this->extractParam($params, "InternetGatewayDevice.LANDevice.1.WLANConfiguration.{$wlanIndex}.PreSharedKey.1.KeyPassphrase")
                ?? $this->extractParam($params, "InternetGatewayDevice.LANDevice.1.WLANConfiguration.{$wlanIndex}.KeyPassphrase")
                ?? $this->extractParam($params, "Device.WiFi.AccessPoint.{$wlanIndex}.Security.KeyPassphrase") ?? '';
            
        } catch (\Exception $e) {
            session()->flash('error', 'Gagal mengambil data WiFi: ' . $e->getMessage());
        }
    }

    public function saveWifi()
    {
        $this->validate([
            'wifiSsid' => 'required|string|min:3',
            'wifiPassword' => 'nullable|string|min:8',
        ]);

        try {
            $device = \App\Models\ACS\ACSDevice::findOrFail($this->acsDeviceIdForWifi);
            $driver = new \App\Services\Adapters\Monitoring\GenieACSDriver();
            $wlanIndex = $this->wlanTarget === '1' ? 1 : 5;
            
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
                $passCandidates = ["InternetGatewayDevice.LANDevice.1.WLANConfiguration.{$wlanIndex}.PreSharedKey.1.KeyPassphrase", "InternetGatewayDevice.LANDevice.1.WLANConfiguration.{$wlanIndex}.KeyPassphrase", "Device.WiFi.AccessPoint.{$wlanIndex}.Security.KeyPassphrase"];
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

            $this->showWifiModal = false;
            session()->flash('success', 'Task perubahan WiFi berhasil dikirim ke modem!');
        } catch (\Exception $e) {
            session()->flash('error', 'Gagal mengirim task WiFi: ' . $e->getMessage());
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
            $this->customer = $this->getCustomer();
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

        // Tentukan jatuh tempo efektif ($earliestDueDate) dan analisis penjelasannya
        if ($unpaidBill > 0 && $unpaidDueDate) {
            $earliestDueDate = $unpaidDueDate;
            $dueDateType = 'unpaid';
            $isOverdue = $unpaidDueDate->startOfDay()->lt(now()->startOfDay());
            $dueDateExplanation = $isOverdue 
                ? 'Tagihan tertunda melewati jatuh tempo' 
                : 'Jatuh tempo tagihan belum lunas';
        } elseif ($latestPaidDueDate) {
            // Sudah lunas! Hitung jatuh tempo periode berikutnya (Next Billing Cycle)
            $nextDueDate = $latestPaidDueDate->copy()->addMonth();
            while ($nextDueDate->lt(now()->startOfDay())) {
                $nextDueDate->addMonth();
            }

            if ($serviceExpiry && $serviceExpiry->gt(now())) {
                $earliestDueDate = $serviceExpiry;
                $dueDateExplanation = 'Jatuh tempo siklus langganan aktif (Lunas)';
            } else {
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
                $isOnline = false;
                if ($service->pppoeUser) {
                    $ip = $service->pppoeUser->static_ip ?? 'Dynamic';
                    $mac = $service->pppoeUser->mac_address ?? 'N/A';
                    $isOnline = $service->pppoeUser->is_online ?? false;
                } elseif ($service->hotspotUser) {
                    $ip = $service->hotspotUser->static_ip ?? 'Dynamic';
                    $mac = $service->hotspotUser->mac_address ?? 'N/A';
                    $isOnline = $service->hotspotUser->is_online ?? false;
                }
                
                $mon = [
                    'service' => $service->service->name ?? $service->serviceProfile?->name ?? 'Internet Service',
                    'status' => $service->status,
                    'is_online' => $isOnline,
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

        return view('livewire.reseller-portal.customer.customer360', compact(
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
