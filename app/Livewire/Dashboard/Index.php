<?php

namespace App\Livewire\Dashboard;

use App\Livewire\AdminComponent;
use App\Models\Payment\Payment;
use App\Models\User;
use App\Models\ISP\PppActiveSession;
use App\Models\ISP\HotspotActiveSession;
use App\Models\ISP\Voucher;
use App\Models\ISP\Router;
use App\Models\Billing\Invoice;
use App\Models\ISP\PPPoEUser;
use App\Models\ISP\HotspotUser;
use App\Models\CRM\Customer;
use App\Integration\MikroTik\Services\RouterOSService;
use Carbon\Carbon;

class Index extends AdminComponent
{
    public array $mixData = [];
    public $recentIncomes;
    public $recentInvoices;
    public string $activeTab = 'ringkasan';
    
    // Mikrotik Traffic Properties
    public $selectedRouter = '';
    public $selectedInterface = '';
    public $routers = [];
    public $interfaces = [];
    public $trafficData = ['tx' => 0, 'rx' => 0];
    
    // Activity Log
    public $activities = [];

    public function mount(): void
    {
        parent::mount();
        $this->activeModule = 'dashboard';
        $this->activePage = 'index';
        
        $this->loadRouters();
        $this->loadDashboardData();
        $this->loadActivities();
    }

    public function setTab($tab)
    {
        $this->activeTab = $tab;
    }
    
    public function loadRouters()
    {
        $this->routers = Router::active()->get();
    }

    public function updatedSelectedRouter($value)
    {
        $this->interfaces = [];
        $this->selectedInterface = '';
        $this->trafficData = ['tx' => 0, 'rx' => 0];

        if ($value) {
            try {
                $router = Router::find($value);
                if ($router) {
                    $service = app(RouterOSService::class);
                    $driver = $service->getDriver($router);
                    $interfaces = $driver->getInterfaceStats();
                    foreach ($interfaces as $iface) {
                        $this->interfaces[] = $iface['name'];
                    }
                }
            } catch (\Exception $e) {
                // Ignore connection errors for UI
                session()->flash('error', 'Gagal terhubung ke Mikrotik: ' . $e->getMessage());
            }
        }
    }
    
    public function pollTraffic()
    {
        if ($this->selectedRouter && $this->selectedInterface) {
            try {
                $router = Router::find($this->selectedRouter);
                if ($router) {
                    $service = app(RouterOSService::class);
                    $driver = $service->getDriver($router);
                    $stats = $driver->getTrafficStats($this->selectedInterface);
                    if (!empty($stats)) {
                        $this->trafficData = [
                            'tx' => $stats['tx-bits-per-second'] ?? 0,
                            'rx' => $stats['rx-bits-per-second'] ?? 0,
                        ];
                        
                        $this->dispatch('traffic-updated', $this->trafficData);
                    }
                }
            } catch (\Exception $e) {
                // Ignore error during poll to avoid spamming UI
            }
        }
    }
    
    public function loadActivities()
    {
        // Load recent payments as subscription extension activities
        $payments = Payment::with('customer')
            ->whereIn('status', ['paid', 'success'])
            ->latest('paid_at')
            ->take(20)
            ->get();
            
        $logs = [];
        foreach ($payments as $payment) {
            $customer = $payment->customer;
            if ($customer) {
                $type = $customer->service_type ?? 'hotspot';
                $timeAgo = $payment->paid_at ? $payment->paid_at->diffForHumans() : Carbon::parse($payment->created_at)->diffForHumans();
                $id = $customer->customer_id;
                $name = $customer->name;
                
                $logs[] = [
                    'time' => $timeAgo,
                    'message' => "customer {$type} : {$id} # ( {$name} ) langganan diperpanjang",
                ];
            }
        }
        
        $this->activities = $logs;
    }

    public function loadDashboardData(): void
    {
        // Top Row
        $incomeHariIni = Payment::where('status', 'success')
            ->whereDate('paid_at', today())
            ->sum('amount');
            
        // Fallback if 'success' and 'paid_at' are not the exact schema
        if ($incomeHariIni == 0) {
            $incomeHariIni = Payment::where('status', 'paid')
                ->whereDate('created_at', today())
                ->sum('amount');
        }

        $invoiceDataTagihan = Invoice::where('status', 'unpaid')->count();
        $pppOnline = PppActiveSession::count();
        $hotspotOnline = HotspotActiveSession::count();

        // System Info (Actual VPS/Mikrotik data, cached for 60s)
        $systemInfo = \Illuminate\Support\Facades\Cache::remember('dashboard_vps_system_info', 60, function () {
            $info = [
                'uptime' => 'N/A',
                'ramTotal' => 'N/A MB TOTAL',
                'ramFree' => 'N/A MB FREE',
                'hddFree' => 'N/A GB FREE',
            ];
            
            try {
                $router = \App\Models\ISP\Router::active()->first();
                if ($router) {
                    $service = app(\App\Integration\MikroTik\Services\RouterOSService::class);
                    $driver = $service->getDriver($router);
                    $sysInfo = $driver->getSystemInfo();
                    
                    if ($sysInfo['uptime'] !== 'unknown') {
                        // Mikrotik uptime format is like '1w2d3h4m5s' or '3h15m10s'
                        // Just display it directly, it's readable enough or format it later.
                        // Let's capitalize it to match design.
                        $info['uptime'] = strtoupper($sysInfo['uptime']);
                        
                        $info['ramTotal'] = round($sysInfo['total_memory'] / 1024 / 1024) . ' MB TOTAL';
                        $info['ramFree'] = round($sysInfo['free_memory'] / 1024 / 1024) . ' MB FREE';
                        
                        if (isset($sysInfo['free_hdd_space']) && $sysInfo['free_hdd_space'] > 0) {
                            $freeGb = round($sysInfo['free_hdd_space'] / 1024 / 1024 / 1024, 2);
                            if ($freeGb < 1) {
                                $freeMb = round($sysInfo['free_hdd_space'] / 1024 / 1024, 2);
                                $info['hddFree'] = "{$freeMb} MB FREE";
                            } else {
                                $info['hddFree'] = "{$freeGb} GB FREE";
                            }
                        }
                    }
                }
            } catch (\Exception $e) {}
            
            return $info;
        });
        
        $uptime = $systemInfo['uptime'];
        $ramTotal = $systemInfo['ramTotal'];
        $ramFree = $systemInfo['ramFree'];
        $hddFree = $systemInfo['hddFree'];

        // Ringkasan
        try {
            $hotspotUser = HotspotUser::count();
        } catch (\Exception $e) {
            $hotspotUser = 0;
        }

        try {
            $pppoeUser = PPPoEUser::count();
        } catch (\Exception $e) {
            $pppoeUser = 0;
        }

        $vpnUser = 0;
        $totalVoucher = Voucher::count();
        $vcCreatedToday = Voucher::whereDate('created_at', today())->count();
        $vcLoginToday = HotspotActiveSession::count();
        
        try {
            $expVoucher = Voucher::where('status', 'expired')->count();
        } catch (\Exception $e) {
            $expVoucher = 0;
        }
        
        $expCustomer = Customer::where('status', 'suspended')->count();

        // Informasi Layanan
        $coreRadius = 'Running';
        $mikrotikRouter = Router::count();
        $mikrotikQuota = 'Unlimited';
        $sessionActive = $pppOnline + $hotspotOnline;
        $sessionQuota = 'Unlimited';
        $pelangganStatus = 'Unlimited';
        $voucherStatus = 'Unlimited';
        
        $jatuhTempo = Invoice::where('status', 'unpaid')
            ->whereDate('due_date', '<', today())
            ->count();

        $this->mixData = [
            'income_hari_ini' => $incomeHariIni,
            'invoice_data_tagihan' => $invoiceDataTagihan,
            'ppp_online' => $pppOnline,
            'hotspot_online' => $hotspotOnline,
            
            'uptime' => $uptime,
            'ram_total' => $ramTotal,
            'ram_free' => $ramFree,
            'hdd_free' => $hddFree,
            
            'hotspot_user' => $hotspotUser,
            'pppoe_user' => $pppoeUser,
            'vpn_user' => $vpnUser,
            'total_voucher' => $totalVoucher,
            'vc_created_today' => $vcCreatedToday,
            'vc_login_today' => $vcLoginToday,
            'exp_voucher' => $expVoucher,
            'exp_customer' => $expCustomer,
            
            'core_radius' => $coreRadius,
            'mikrotik_router' => $mikrotikRouter,
            'mikrotik_quota' => $mikrotikQuota,
            'session_active' => $sessionActive,
            'session_quota' => $sessionQuota,
            'pelanggan_status' => $pelangganStatus,
            'voucher_status' => $voucherStatus,
            'jatuh_tempo' => $jatuhTempo,
        ];
        
        // Tables
        $this->recentIncomes = Payment::with('customer')
            ->whereIn('status', ['paid', 'success'])
            ->latest('paid_at')
            ->take(10)
            ->get();
            
        $this->recentInvoices = Invoice::with('customer')
            ->where('status', 'unpaid')
            ->latest()
            ->take(10)
            ->get();
    }

    public function render()
    {
        return view('livewire.dashboard.index');
    }
}

