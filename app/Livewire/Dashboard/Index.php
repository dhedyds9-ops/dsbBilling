<?php

namespace App\Livewire\Dashboard;

use Livewire\Component;
use App\Models\CRM\Customer;
use App\Models\ISP\PPPoEUser;
use App\Models\ISP\HotspotUser;
use App\Models\ISP\Router;
use App\Models\ISP\Olt;
use App\Models\ISP\Onu;
use App\Models\Billing\Invoice;
use App\Models\Payment\Payment;
use App\Models\ISP\Voucher;
use App\Models\ISP\OnlineSession;
use App\Models\ISP\PppActiveSession;
use App\Models\ISP\HotspotActiveSession;
use App\Models\ISP\RadiusNas;
use App\Models\ISP\RadiusAccounting;
use App\Models\ISP\RouterMonitoringLog;
use App\Models\ACS\ACSDevice;
use App\Models\Alarm;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Carbon\Carbon;

class Index extends Component
{
    public string $dateRange = 'today';
    
    public array $kpi = [];
    public array $systemInfo = [];
    public array $licenseInfo = [];
    public array $chartData = [];
    public array $activities = [];
    public array $topTraffic = [];
    public array $alerts = [];

    // Workforce Attendance Real-Time Tracking
    public string $workforceTab = 'working'; // 'working' | 'unattended' | 'done' | 'all'
    public array $workforceStats = [
        'working' => 0,
        'done' => 0,
        'leave' => 0,
        'unattended' => 0,
        'total' => 0,
    ];
    public array $workforceList = [
        'working' => [],
        'done' => [],
        'leave' => [],
        'unattended' => [],
        'all' => [],
    ];

    public function mount()
    {
        $user = auth()->user();
        if ($user && !$user->isSuperAdmin()) {
            if ($user->hasRole('customer')) {
                return redirect()->route('customer-portal.dashboard');
            }
            if ($user->hasRole('reseller')) {
                return redirect()->route('reseller-portal.dashboard');
            }
            if (method_exists($user, 'isTechnician') && $user->isTechnician()) {
                return redirect()->route('technician.dashboard');
            }
            if (strtoupper($user->job_function ?? '') === 'NOC' || $user->hasRole('noc')) {
                return redirect()->route('noc.overview');
            }
            if (str_contains(strtolower($user->job_title ?? ''), 'gudang') 
                || str_contains(strtolower($user->job_title ?? ''), 'logistik')
                || ($user->hasPermission('inventory.view') && !$user->hasPermission('router.view') && !$user->hasPermission('customer.view'))) {
                return redirect()->route('inventory.dashboard');
            }
        }

        $this->loadData();
    }

    public function setDateRange(string $range): void
    {
        $this->dateRange = $range;
        $this->loadData();
    }

    private function getDashboardCacheScope(): string
    {
        $user = auth()->user();
        $branch = $user?->branch_id ?? 'all';
        $reseller = ($user && method_exists($user, 'getEffectiveResellerId'))
            ? ($user->getEffectiveResellerId() ?? 'all')
            : 'all';
        return "b{$branch}_r{$reseller}";
    }

    public function loadData(): void
    {
        $scope = $this->getDashboardCacheScope();

        // 0. Determine Date Range Filter Bounds
        [$startDate, $endDate] = match ($this->dateRange) {
            'today' => [Carbon::today()->startOfDay(), Carbon::today()->endOfDay()],
            'yesterday' => [Carbon::yesterday()->startOfDay(), Carbon::yesterday()->endOfDay()],
            'this_week' => [Carbon::now()->startOfWeek(), Carbon::now()->endOfWeek()],
            'last_week' => [Carbon::now()->subWeek()->startOfWeek(), Carbon::now()->subWeek()->endOfWeek()],
            'last_month' => [Carbon::now()->subMonth()->startOfMonth(), Carbon::now()->subMonth()->endOfMonth()],
            default => [Carbon::now()->startOfMonth(), Carbon::now()->endOfMonth()], // 'this_month'
        };

        // 1-5. Caching KPI metrics
        $this->kpi = Cache::remember("dashboard_kpi_{$scope}_{$this->dateRange}", 15, function() use ($startDate, $endDate) {
            // 1. Customer Metrics (hanya pelanggan reguler)
            try {
                $baseCust         = Customer::withoutGuests();
                $totalCustomers   = (clone $baseCust)->count();
                $suspendCustomers = (clone $baseCust)->where(function($q) {
                    $q->whereIn('status', \App\Models\Customer\CustomerService::SUSPENDED_STATUSES)
                      ->orWhereHas('customerServices', function($cs) {
                          $cs->whereIn('status', \App\Models\Customer\CustomerService::SUSPENDED_STATUSES)
                             ->orWhereNotNull('suspended_at')
                             ->orWhereHas('pppoeUser', fn($pu) => $pu->whereIn('status', \App\Models\Customer\CustomerService::SUSPENDED_STATUSES))
                             ->orWhereHas('hotspotUser', fn($hu) => $hu->whereIn('status', \App\Models\Customer\CustomerService::SUSPENDED_STATUSES));
                      });
                })->count();
                $activeCustomers  = max(0, $totalCustomers - $suspendCustomers);
                $newCustomers     = (clone $baseCust)->whereBetween('created_at', [$startDate, $endDate])->count();
            } catch (\Exception $e) {
                $totalCustomers = 0; $activeCustomers = 0; $suspendCustomers = 0; $newCustomers = 0;
            }

            // 2. Services Metrics (sinkron dengan halaman PPPoE & Hotspot Users: pakai freshness guard)
            try {
                $pppoeTotal = PPPoEUser::count();
                $pppoeOnline = PPPoEUser::where('status', 'active')->whereOnline()->count();
                $pppoeOffline = max(0, $pppoeTotal - $pppoeOnline);

                $hotspotTotal = HotspotUser::count();
                $hsFreshThreshold = now()->subMinutes(HotspotUser::SESSION_FRESH_MINUTES);
                $hsPollThreshold = now()->subMinutes(5);
                $hotspotOnline = HotspotUser::where('status', 'active')->where(function($q) use ($hsFreshThreshold, $hsPollThreshold) {
                    $q->whereExists(function($aq) {
                        $aq->select(DB::raw(1))
                           ->from('hotspot_active_sessions')
                           ->whereColumn('hotspot_active_sessions.user', 'hotspot_users.username');
                    })->orWhere(function($nonPolled) use ($hsFreshThreshold, $hsPollThreshold) {
                        $nonPolled->where(function($rp) use ($hsPollThreshold) {
                            $rp->whereNull('hotspot_users.router_id')
                               ->orWhereNotExists(function($rq) use ($hsPollThreshold) {
                                   $rq->select(DB::raw(1))
                                      ->from('routers')
                                      ->whereColumn('routers.id', 'hotspot_users.router_id')
                                      ->where('routers.last_seen_at', '>=', $hsPollThreshold);
                               });
                        })->where(function($sub) use ($hsFreshThreshold) {
                            $sub->whereExists(function($oq) use ($hsFreshThreshold) {
                                $oq->select(DB::raw(1))
                                   ->from('online_sessions')
                                   ->where('online_sessions.protocol', 'hotspot')
                                   ->whereColumn('online_sessions.username', 'hotspot_users.username')
                                   ->where('online_sessions.last_seen_at', '>=', $hsFreshThreshold);
                            })->orWhereHas('radiusAccountings', function($rq) use ($hsFreshThreshold) {
                                $rq->whereNull('acct_stop_time')
                                   ->where(function($tq) use ($hsFreshThreshold) {
                                       $tq->where('received_at', '>=', $hsFreshThreshold)
                                          ->orWhere('updated_at', '>=', $hsFreshThreshold)
                                          ->orWhere('created_at', '>=', $hsFreshThreshold);
                                   });
                            });
                        });
                    });
                })->count();
            } catch (\Exception $e) {
                $pppoeTotal = 0; $pppoeOnline = 0; $pppoeOffline = 0; $hotspotTotal = 0; $hotspotOnline = 0;
            }

            // 3. Voucher Metrics
            try {
                $voucherSold = Voucher::whereNotIn('status', ['available', 'expired', 'void'])
                    ->whereBetween(DB::raw('COALESCE(activated_at, updated_at)'), [$startDate, $endDate])
                    ->count();

                $voucherSoldTotal = Voucher::whereNotIn('status', ['available', 'expired', 'void'])->count();

                $voucherRevenue = Voucher::whereNotIn('vouchers.status', ['available', 'expired', 'void'])
                    ->whereBetween(DB::raw('COALESCE(vouchers.activated_at, vouchers.updated_at)'), [$startDate, $endDate])
                    ->join('service_profiles', 'vouchers.service_profile_id', '=', 'service_profiles.id')
                    ->sum(DB::raw('CASE WHEN service_profiles.promo_price IS NOT NULL AND service_profiles.promo_price > 0 THEN service_profiles.promo_price ELSE COALESCE(service_profiles.base_price, 0) END'));

                $voucherAvailable = Voucher::where('status', 'available')->count();
            } catch (\Exception $e) {
                $voucherSold = 0; $voucherSoldTotal = 0; $voucherRevenue = 0; $voucherAvailable = 0;
            }

            // 4. Billing Metrics (konsisten terhadap periode tanggal & sisa piutang aktual)
            try {
                $remainingExpr = DB::raw('CASE WHEN (COALESCE(total_amount, 0) - COALESCE(paid_amount, 0)) > 0 THEN (COALESCE(total_amount, 0) - COALESCE(paid_amount, 0)) ELSE 0 END');

                $tagihan = Invoice::whereBetween('created_at', [$startDate, $endDate])->sum('total_amount');

                // Lunas = porsi terbayar dari tagihan yang DITERBITKAN pada periode ini.
                // Basis kolom invoice (sama dengan Tagihan/Belum/Overdue) agar
                // Lunas + Belum + Overdue = Tagihan (SSOT tunggal untuk kartu ini).
                $paid = (float) Invoice::whereBetween('created_at', [$startDate, $endDate])->sum('paid_amount');

                $unpaid = Invoice::whereBetween('created_at', [$startDate, $endDate])
                    ->whereIn('status', ['unpaid', 'partial', 'pending'])
                    ->sum($remainingExpr);

                $overdue = Invoice::whereBetween('created_at', [$startDate, $endDate])
                    ->where('status', 'overdue')
                    ->sum($remainingExpr);
                $overdueCount = Invoice::whereBetween('created_at', [$startDate, $endDate])
                    ->where('status', 'overdue')
                    ->count();

                $allOverdue = Invoice::where('status', 'overdue')->sum($remainingExpr);
                $allOverdueCount = Invoice::where('status', 'overdue')->count();
            } catch (\Exception $e) {
                $tagihan = 0; $paid = 0; $unpaid = 0; $overdue = 0; $overdueCount = 0;
                $allOverdue = 0; $allOverdueCount = 0;
            }

            // 5. Network Metrics
            try {
                $onuTotal = Onu::count();
                $onuOnline = Onu::where('status', 'active')->count();
                $onuLos = Onu::where('status', 'los')->count();

                $routerTotal = Router::count();
                $routerOnline = Router::where('status', 'active')->count();
                $routerOffline = max(0, $routerTotal - $routerOnline);

                $oltTotal = Olt::count();
                $oltOnline = Olt::where('status', 'active')->count();
            } catch (\Exception $e) {
                $onuTotal = 0; $onuOnline = 0; $onuLos = 0;
                $routerTotal = 0; $routerOnline = 0; $routerOffline = 0;
                $oltTotal = 0; $oltOnline = 0;
            }

            return [
                'customer' => [
                    'total' => $totalCustomers,
                    'active' => $activeCustomers,
                    'suspend' => $suspendCustomers,
                    'new' => $newCustomers,
                ],
                'service' => [
                    'pppoe_total' => $pppoeTotal,
                    'pppoe_online' => $pppoeOnline,
                    'pppoe_offline' => $pppoeOffline,
                    'hotspot_total' => $hotspotTotal,
                    'hotspot_online' => $hotspotOnline,
                    'total_online' => $pppoeOnline + $hotspotOnline,
                ],
                'billing' => [
                    'tagihan' => $tagihan,
                    'paid' => $paid,
                    'unpaid' => $unpaid,
                    'overdue' => $overdue,
                    'overdue_count' => $overdueCount,
                    'all_overdue' => $allOverdue,
                    'all_overdue_count' => $allOverdueCount,
                ],
                'voucher' => [
                    'sold' => $voucherSold,
                    'sold_total' => $voucherSoldTotal,
                    'revenue' => $voucherRevenue,
                    'available' => $voucherAvailable,
                ],
                'network' => [
                    'onu_total' => $onuTotal,
                    'onu_online' => $onuOnline,
                    'onu_los' => $onuLos,
                    'router_total' => $routerTotal,
                    'router_online' => $routerOnline,
                    'router_offline' => $routerOffline,
                    'olt_total' => $oltTotal,
                    'olt_online' => $oltOnline,
                ]
            ];
        });

        $onuLos = $this->kpi['network']['onu_los'] ?? 0;
        $routerOffline = $this->kpi['network']['router_offline'] ?? 0;
        $routerTotal = $this->kpi['network']['router_total'] ?? 0;
        $routerOnline = $this->kpi['network']['router_online'] ?? 0;
        $overdueCount = $this->kpi['billing']['all_overdue_count'] ?? ($this->kpi['billing']['overdue_count'] ?? 0);
        $overdue = $this->kpi['billing']['all_overdue'] ?? ($this->kpi['billing']['overdue'] ?? 0);
        $pppoeOnline = $this->kpi['service']['pppoe_online'] ?? 0;
        $hotspotOnline = $this->kpi['service']['hotspot_online'] ?? 0;
        $pppoeTotal = $this->kpi['service']['pppoe_total'] ?? 0;
        $hotspotTotal = $this->kpi['service']['hotspot_total'] ?? 0;
        $voucherSoldTotal = $this->kpi['voucher']['sold_total'] ?? ($this->kpi['voucher']['sold'] ?? 0);

        // 5.5 License Information
        try {
            $this->licenseInfo = app(\App\Services\License\LicenseManager::class)->getLicenseInfo();
        } catch (\Throwable $e) {
            $this->licenseInfo = [
                'valid' => false,
                'status' => 'unavailable',
                'package' => 'Belum Terverifikasi',
                'max_users' => 0,
                'max_routers' => 0,
                'expires_at' => null,
            ];
        }

        // 6. Real System & RADIUS Health (Cached 30s)
        $this->systemInfo = Cache::remember("dashboard_system_info_{$scope}", 30, function() use ($routerTotal, $routerOnline, $pppoeOnline, $hotspotOnline) {
            try {
                $dbHealthy = false;
                try {
                    DB::connection()->getPdo();
                    $dbHealthy = true;
                } catch (\Exception $e) {
                    $dbHealthy = false;
                }

                $isRadiusRunning = true;
                if (strtoupper(substr(PHP_OS, 0, 3)) !== 'WIN') {
                    $chk = @shell_exec('systemctl is-active freeradius 2>/dev/null');
                    $isRadiusRunning = trim($chk ?? '') === 'active';
                }

                $radiusNasCount = RadiusNas::where('status', 'active')->count();
                $radiusAcctToday = RadiusAccounting::whereDate('created_at', Carbon::today())->count();
                $radiusActiveSessions = RadiusAccounting::whereNull('acct_stop_time')
                    ->where(function ($q) {
                        $freshThreshold = now()->subMinutes(PPPoEUser::SESSION_FRESH_MINUTES);
                        $q->where('received_at', '>=', $freshThreshold)
                          ->orWhere('updated_at', '>=', $freshThreshold);
                    })
                    ->count();

                $acsCount = ACSDevice::count();
                $acsOnlineCount = ACSDevice::where('status', 'online')->count();

                return [
                    'database_status' => $dbHealthy ? 'HEALTHY' : 'DEGRADED',
                    'radius_running' => $isRadiusRunning,
                    'radius_nas_count' => $radiusNasCount,
                    'radius_acct_today' => $radiusAcctToday,
                    'radius_active_sessions' => $radiusActiveSessions > 0 ? $radiusActiveSessions : ($pppoeOnline + $hotspotOnline),
                    'acs_device_count' => $acsCount,
                    'acs_online_count' => $acsOnlineCount,
                    'router_total' => $routerTotal,
                    'router_online' => $routerOnline,
                    'router_status_text' => $routerTotal > 0 ? "{$routerOnline}/{$routerTotal} Online" : "0 Terdaftar",
                ];
            } catch (\Exception $e) {
                return [
                    'database_status' => 'UNKNOWN',
                    'radius_running' => false,
                    'radius_nas_count' => 0,
                    'radius_acct_today' => 0,
                    'radius_active_sessions' => 0,
                    'acs_device_count' => 0,
                    'acs_online_count' => 0,
                    'router_total' => 0,
                    'router_online' => 0,
                    'router_status_text' => '0 Terdaftar',
                ];
            }
        });

        // 7. System Alerts (Real Data)
        $realAlerts = [];
        if ($onuLos > 0) {
            $realAlerts[] = [
                'level' => 'red',
                'title' => "{$onuLos} ONU Mengalami LOS",
                'desc' => 'Prioritas Tinggi · Cek kabel fiber atau redaman ODP segera.',
            ];
        }
        if ($routerOffline > 0) {
            $realAlerts[] = [
                'level' => 'red',
                'title' => "{$routerOffline} Router Offline",
                'desc' => 'Perangkat router tidak merespons API / ping.',
            ];
        }
        if ($overdueCount > 0) {
            $realAlerts[] = [
                'level' => 'amber',
                'title' => "{$overdueCount} Tagihan Melewati Jatuh Tempo",
                'desc' => 'Total Rp ' . number_format($overdue, 0, ',', '.') . ' belum dilunasi pelanggan.',
            ];
        }

        // Fetch open system alarms from Alarm model
        try {
            $systemAlarms = Alarm::where('status', 'open')->latest()->take(3)->get();
            foreach ($systemAlarms as $alarm) {
                $realAlerts[] = [
                    'level' => $alarm->level === 'critical' ? 'red' : 'amber',
                    'title' => $alarm->title,
                    'desc' => $alarm->description ?? 'Peringatan otomatis sistem monitoring.',
                ];
            }
        } catch (\Exception $e) {}

        $this->alerts = $realAlerts;

        // 8. Recent Activity (Cached 30s)
        $this->activities = Cache::remember("dashboard_recent_activities_{$scope}", 30, function() {
            $recentActivities = [];
            try {
                $payments = Payment::with('invoices.customer')->latest()->take(5)->get();
                foreach ($payments as $payment) {
                    $customerName = 'Pelanggan';
                    if ($payment->invoices && $payment->invoices->count() > 0 && $payment->invoices->first()->customer) {
                        $customerName = $payment->invoices->first()->customer->name;
                    }
                    
                    $recentActivities[] = [
                        'type' => 'payment',
                        'color' => 'emerald',
                        'text' => 'Pembayaran Rp ' . number_format($payment->amount, 0, ',', '.') . ' dari ' . $customerName,
                        'time' => $payment->created_at ? $payment->created_at->diffForHumans() : 'Baru saja',
                    ];
                }

                if (count($recentActivities) < 5) {
                    $newestCustomers = Customer::latest()->take(5 - count($recentActivities))->get();
                    foreach ($newestCustomers as $nc) {
                        $recentActivities[] = [
                            'type' => 'customer',
                            'color' => 'indigo',
                            'text' => 'Pendaftaran pelanggan baru: ' . $nc->name,
                            'time' => $nc->created_at ? $nc->created_at->diffForHumans() : 'Baru saja',
                        ];
                    }
                }
            } catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::error("Dashboard recent activities: " . $e->getMessage());
            }
            return $recentActivities;
        });

        // 9-10. Caching Chart Data (Revenue & Traffic)
        $this->chartData = Cache::remember("dashboard_chart_{$scope}_{$this->dateRange}", 60, function() use ($startDate, $endDate, $pppoeTotal, $hotspotTotal, $voucherSoldTotal) {
            $weeklyPaid = [];
            $weeklyUnpaid = [];
            $revenueCategories = [];
            $remainingExpr = DB::raw('CASE WHEN (COALESCE(total_amount, 0) - COALESCE(paid_amount, 0)) > 0 THEN (COALESCE(total_amount, 0) - COALESCE(paid_amount, 0)) ELSE 0 END');

            if (in_array($this->dateRange, ['today', 'yesterday'])) {
                // Group by 4-hour intervals
                for ($h = 0; $h < 24; $h += 4) {
                    $bStart = $startDate->copy()->addHours($h);
                    $bEnd = $startDate->copy()->addHours($h + 4)->subSecond();
                    $revenueCategories[] = sprintf('%02d:00', $h);

                    $wPaid = $this->sumCollectedRevenueBetween($bStart, $bEnd);
                    $wUnpaid = Invoice::whereBetween('created_at', [$bStart, $bEnd])
                        ->whereIn('status', ['unpaid', 'partial', 'pending', 'overdue'])
                        ->sum($remainingExpr);
                    $weeklyPaid[] = (int) $wPaid;
                    $weeklyUnpaid[] = (int) $wUnpaid;
                }
            } else {
                // Group by 4 weeks
                for ($i = 1; $i <= 4; $i++) {
                    $start = $startDate->copy()->addDays(($i - 1) * 7);
                    $end = ($i == 4) ? $endDate->copy() : $start->copy()->addDays(6)->endOfDay();
                    $revenueCategories[] = 'Minggu ' . $i;

                    $wPaid = $this->sumCollectedRevenueBetween($start, $end);
                    $wUnpaid = Invoice::whereBetween('created_at', [$start, $end])
                        ->whereIn('status', ['unpaid', 'partial', 'pending', 'overdue'])
                        ->sum($remainingExpr);
                    $weeklyPaid[] = (int) $wPaid;
                    $weeklyUnpaid[] = (int) $wUnpaid;
                }
            }

            // Real Traffic Chart Data (Optimized with DB aggregate)
            $trafficCategories = [];
            $downloadTraffic = [];
            $uploadTraffic = [];

            $now = Carbon::now();
            for ($i = 9; $i >= 0; $i--) {
                $bucketStart = $now->copy()->subHours(($i + 1) * 2);
                $bucketEnd = $now->copy()->subHours($i * 2);
                $trafficCategories[] = $bucketEnd->format('H:i');

                try {
                    $stat = RouterMonitoringLog::whereBetween('created_at', [$bucketStart, $bucketEnd])
                        ->selectRaw('AVG(rx_bps) as avg_rx, AVG(tx_bps) as avg_tx')
                        ->first();
                    $avgRx = $stat?->avg_rx ?? 0;
                    $avgTx = $stat?->avg_tx ?? 0;
                    $downloadTraffic[] = round($avgRx / 1000000, 2); // In Mbps
                    $uploadTraffic[] = round($avgTx / 1000000, 2);   // In Mbps
                } catch (\Exception $e) {
                    $downloadTraffic[] = 0;
                    $uploadTraffic[] = 0;
                }
            }

            return [
                'revenue' => [
                    'categories' => $revenueCategories,
                    'paid' => $weeklyPaid,
                    'unpaid' => $weeklyUnpaid,
                ],
                'distribution' => [$pppoeTotal, $hotspotTotal, $voucherSoldTotal],
                'traffic' => [
                    'categories' => $trafficCategories,
                    'download' => $downloadTraffic,
                    'upload' => $uploadTraffic,
                ]
            ];
        });

        // 11. Top Traffic Users (Cached 30s)
        $formatBytes = function ($bytes) {
            $bytes = (float) ($bytes ?? 0);
            if ($bytes >= 1073741824) {
                return number_format($bytes / 1073741824, 2) . ' GB';
            } elseif ($bytes >= 1048576) {
                return number_format($bytes / 1048576, 1) . ' MB';
            } elseif ($bytes >= 1024) {
                return number_format($bytes / 1024, 0) . ' KB';
            }
            return number_format($bytes, 0) . ' B';
        };

        $this->topTraffic = Cache::remember("dashboard_top_traffic_{$scope}", 30, function() use ($formatBytes) {
            $top = [];
            try {
                $topTrafficRaw = OnlineSession::orderByRaw('(bytes_in + bytes_out) DESC')->take(5)->get();
                if ($topTrafficRaw->isNotEmpty()) {
                    foreach ($topTrafficRaw as $sess) {
                        $top[] = [
                            'name' => $sess->username ?? 'Unknown',
                            'service' => strtoupper($sess->protocol ?? 'PPPoE'),
                            'ip' => $sess->address ?? '-',
                            'download' => $formatBytes($sess->bytes_out ?? 0),
                            'upload' => $formatBytes($sess->bytes_in ?? 0),
                        ];
                    }
                } else {
                    // Fallback to active PPPoE sessions
                    $pppSessions = PppActiveSession::orderByRaw('(bytes_in + bytes_out) DESC')->take(5)->get();
                    foreach ($pppSessions as $sess) {
                        $top[] = [
                            'name' => $sess->name ?? 'Unknown',
                            'service' => 'PPPOE',
                            'ip' => $sess->address ?? '-',
                            'download' => $formatBytes($sess->bytes_out ?? 0),
                            'upload' => $formatBytes($sess->bytes_in ?? 0),
                        ];
                    }
                }
            } catch (\Exception $e) {}
            return $top;
        });

        // 12. Workforce & Attendance Real-time Monitoring
        $this->loadWorkforceData();

        // Sinkronkan chart ApexCharts di browser saat filter dateRange / polling berubah
        $this->dispatch('dashboard-charts-updated', chartData: $this->chartData);
    }

    /**
     * Sum collected revenue within a date range from successful payments,
     * falling back to paid invoices when no payment records exist in that window.
     */
    private function sumCollectedRevenueBetween(Carbon $start, Carbon $end): float
    {
        $paidFromPayments = (float) Payment::whereIn('status', ['paid', 'success', 'approved'])
            ->whereBetween(DB::raw('COALESCE(paid_at, created_at)'), [$start, $end])
            ->sum('amount');

        if ($paidFromPayments > 0) {
            return $paidFromPayments;
        }

        return (float) Invoice::where('status', 'paid')
            ->whereBetween('updated_at', [$start, $end])
            ->sum('paid_amount');
    }

    public function setWorkforceTab(string $tab): void
    {
        $this->workforceTab = $tab;
    }

    public function refreshWorkforce(): void
    {
        Cache::forget('dashboard_workforce_data_' . $this->getDashboardCacheScope());
        $this->loadWorkforceData();
        $this->dispatch('notify', [
            'type' => 'success',
            'message' => 'Data kehadiran dan tugas staf berhasil disegarkan.',
        ]);
    }

    public function loadWorkforceData(): void
    {
        $scope = $this->getDashboardCacheScope();
        $workforceData = Cache::remember("dashboard_workforce_data_{$scope}", 20, function () {
            $today = Carbon::today();

            // 1. Ambil absensi hari ini dengan relasi lengkap
            try {
                $attendances = \App\Models\Workforce\Attendance::with([
                    'technician.employee',
                    'technician.branch',
                    'technician.roles',
                ])
                ->whereDate('date', $today)
                ->latest('checked_in_at')
                ->get();
            } catch (\Throwable) {
                $attendances = collect();
            }

            $attendedUserIds = $attendances->pluck('technician_id')->filter()->unique()->toArray();

            // 2. Ambil penugasan tiket aktif (open, in_progress, pending)
            $activeTickets = [];
            try {
                $rawTickets = \App\Models\Support\Ticket::withoutGlobalScopes()
                    ->whereIn('status', ['open', 'in_progress', 'pending'])
                    ->whereNotNull('assigned_to')
                    ->latest('updated_at')
                    ->get();

                foreach ($rawTickets as $t) {
                    if (! isset($activeTickets[$t->assigned_to])) {
                        $code = ! empty($t->uuid) 
                            ? ('TKT-' . strtoupper(substr(str_replace('-', '', $t->uuid), 0, 6))) 
                            : ('#' . $t->id);
                        $activeTickets[$t->assigned_to] = [
                            'id' => $t->id,
                            'code' => $code,
                            'title' => $t->title,
                            'status' => $t->status,
                            'priority' => $t->priority ?? 'medium',
                        ];
                    }
                }
            } catch (\Throwable) {}

            $workingList = [];
            $doneList = [];
            $leaveList = [];

            foreach ($attendances as $att) {
                $user = $att->technician;
                if (! $user) continue;

                $emp = $user->employee;
                $name = $emp?->name ?? $user->name;
                $role = $user->job_title ?: ($user->job_function ?: ($emp?->position ?: 'Staf Operasional'));
                $branch = $user->branch?->name ?? ($emp?->branch?->name ?? 'Pusat');
                $avatar = $user->avatar;
                $phone = $user->whatsapp ?: ($user->phone ?: $emp?->phone);

                $checkInTime = $att->checked_in_at ? Carbon::parse($att->checked_in_at)->format('H:i') : '-';
                $checkOutTime = $att->checked_out_at ? Carbon::parse($att->checked_out_at)->format('H:i') : null;

                $duration = '-';
                if ($att->checked_in_at) {
                    $end = $att->checked_out_at ? Carbon::parse($att->checked_out_at) : Carbon::now();
                    $diffMinutes = max(1, Carbon::parse($att->checked_in_at)->diffInMinutes($end));
                    $hours = floor($diffMinutes / 60);
                    $mins = $diffMinutes % 60;
                    $duration = $hours > 0 ? "{$hours}j {$mins}m" : "{$mins}m";
                }

                $lat = $att->check_in_latitude;
                $lng = $att->check_in_longitude;
                $hasGps = ! empty($lat) && ! empty($lng);
                $gpsUrl = $hasGps ? "https://www.google.com/maps?q={$lat},{$lng}" : null;

                $statusVal = is_object($att->status) 
                    ? ($att->status->value ?? (string) $att->status) 
                    : (string) $att->status;

                $cleanPhone = null;
                if (! empty($phone)) {
                    $cleanPhone = preg_replace('/[^0-9]/', '', (string) $phone);
                    if (str_starts_with($cleanPhone, '0')) {
                        $cleanPhone = '62' . substr($cleanPhone, 1);
                    }
                }

                $item = [
                    'user_id' => $user->id,
                    'name' => $name,
                    'role' => $role,
                    'branch' => $branch,
                    'avatar' => $avatar,
                    'phone' => $phone,
                    'wa_phone' => $cleanPhone,
                    'status' => $statusVal,
                    'check_in_time' => $checkInTime,
                    'check_out_time' => $checkOutTime,
                    'duration' => $duration,
                    'has_gps' => $hasGps,
                    'gps_url' => $gpsUrl,
                    'notes' => $att->notes,
                    'active_task' => $activeTickets[$user->id] ?? null,
                ];

                if (in_array($statusVal, ['permission', 'sick', 'absent'])) {
                    $leaveList[] = $item;
                } elseif ($att->checked_out_at || $statusVal === 'checked_out') {
                    $doneList[] = $item;
                } else {
                    $workingList[] = $item;
                }
            }

            // 3. Staf yang BELUM absen hari ini
            $unattendedList = [];
            try {
                $staffUsers = \App\Models\User::with(['employee', 'branch'])
                    ->where('is_active', true)
                    ->whereNotIn('id', $attendedUserIds)
                    ->where(function ($q) {
                        $q->whereHas('employee', fn($e) => $e->where('status', 'active'))
                          ->orWhereNotNull('job_function')
                          ->orWhereNotNull('job_title')
                          ->orWhereHas('roles', fn($r) => $r->whereIn('name', ['technician', 'noc', 'admin_gudang', 'kasir', 'customer_service']));
                    })
                    ->whereDoesntHave('roles', function ($r) {
                        $r->whereIn('name', ['customer', 'reseller']);
                    })
                    ->orderBy('name')
                    ->take(30)
                    ->get();

                foreach ($staffUsers as $staff) {
                    if ($staff->isSuperAdmin() && empty($staff->job_function) && empty($staff->job_title)) {
                        continue;
                    }

                    $emp = $staff->employee;
                    $phone = $staff->whatsapp ?: ($staff->phone ?: $emp?->phone);
                    $cleanPhone = null;
                    if (! empty($phone)) {
                        $cleanPhone = preg_replace('/[^0-9]/', '', (string) $phone);
                        if (str_starts_with($cleanPhone, '0')) {
                            $cleanPhone = '62' . substr($cleanPhone, 1);
                        }
                    }

                    $unattendedList[] = [
                        'user_id' => $staff->id,
                        'name' => $emp?->name ?? $staff->name,
                        'role' => $staff->job_title ?: ($staff->job_function ?: ($emp?->position ?: 'Staf Operasional')),
                        'branch' => $staff->branch?->name ?? ($emp?->branch?->name ?? 'Pusat'),
                        'avatar' => $staff->avatar,
                        'phone' => $phone,
                        'wa_phone' => $cleanPhone,
                        'status' => 'unattended',
                        'check_in_time' => '-',
                        'check_out_time' => null,
                        'duration' => '-',
                        'has_gps' => false,
                        'gps_url' => null,
                        'notes' => 'Belum check-in hari ini',
                        'active_task' => $activeTickets[$staff->id] ?? null,
                    ];
                }
            } catch (\Throwable) {}

            return [
                'stats' => [
                    'working' => count($workingList),
                    'done' => count($doneList),
                    'leave' => count($leaveList),
                    'unattended' => count($unattendedList),
                    'total' => count($workingList) + count($doneList) + count($leaveList) + count($unattendedList),
                ],
                'list' => [
                    'working' => $workingList,
                    'done' => $doneList,
                    'leave' => $leaveList,
                    'unattended' => $unattendedList,
                    'all' => array_merge($workingList, $doneList, $leaveList, $unattendedList),
                ],
            ];
        });

        $this->workforceStats = $workforceData['stats'] ?? $this->workforceStats;
        $this->workforceList = $workforceData['list'] ?? $this->workforceList;
    }

    public function restartRadius(): void
    {
        // Hanya Administrator (hak akses tertinggi) yang boleh me-restart layanan inti.
        $user = auth()->user();
        abort_unless($user && $user->isSuperAdmin(), 403, 'Anda tidak berhak me-restart layanan FreeRADIUS.');

        if (strtoupper(substr(PHP_OS, 0, 3)) !== 'WIN') {
            @shell_exec('sudo systemctl restart freeradius 2>/dev/null');
        }
        Cache::forget('dashboard_system_info_' . $this->getDashboardCacheScope());
        $this->loadData();
        $this->dispatch('notify', [
            'type' => 'success',
            'message' => 'Layanan Core FreeRADIUS berhasil di-restart.',
        ]);
    }

    public function render()
    {
        return view('livewire.dashboard.index', [
            'kpi' => $this->kpi,
            'systemInfo' => $this->systemInfo,
            'licenseInfo' => $this->licenseInfo,
            'activities' => $this->activities,
            'chartData' => $this->chartData,
            'topTraffic' => $this->topTraffic,
            'alerts' => $this->alerts,
            'workforceStats' => $this->workforceStats,
            'workforceList' => $this->workforceList,
            'workforceTab' => $this->workforceTab,
        ]);
    }
}
