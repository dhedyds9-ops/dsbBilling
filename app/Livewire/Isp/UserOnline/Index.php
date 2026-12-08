<?php

namespace App\Livewire\Isp\UserOnline;

use App\Livewire\Isp\BaseNetworkComponent;
use App\Models\ISP\PppActiveSession;
use App\Models\ISP\HotspotActiveSession;
use App\Models\ISP\Router;
use App\Models\ISP\Voucher;
use App\Jobs\Monitoring\PollSingleRouterJob;
use App\Services\ISP\Session\SessionKickService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

class Index extends BaseNetworkComponent
{
    public string $activeTab = 'pppoe';
    public bool $showFilterModal = false;
    public string $selectedRouterId = '';
    
    protected $listeners = ['echo:user-online,UserOnlineUpdated' => '$refresh', 'refresh-online' => '$refresh'];

    public function updatedSelectedRouterId()
    {
        $this->resetPage();
    }

    public function updatedSearch()
    {
        $this->resetPage();
    }

    public function mount()
    {
        parent::mount();
        $this->activeModule = 'isp';
        $this->activePage = 'user-online';
        $this->filters = [];
        $this->breadcrumbs = [
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'ISP', 'url' => route('isp.service-profiles.index')],
            ['label' => 'User Online'],
        ];
    }

    public function autoPollSync()
    {
        // Jangan pernah memblokir HTTP request dengan TCP/RouterOS API sinkron saat poll UI.
        // Jika queue worker aktif (non-sync), antrekan job refresh secara async dengan throttle 30 detik.
        if (config('queue.default', 'sync') === 'sync') {
            return;
        }

        $lockKey = 'user_online_auto_sync_lock';
        if (!\Illuminate\Support\Facades\Cache::has($lockKey)) {
            \Illuminate\Support\Facades\Cache::put($lockKey, true, 30);
            $routersQuery = Router::query()->where('status', '!=', 'disabled');
            if (!empty($this->selectedRouterId)) {
                $routersQuery->where('id', $this->selectedRouterId);
            }
            foreach ($routersQuery->get(['id', 'name', 'ip_address', 'api_port', 'timeout', 'status']) as $router) {
                PollSingleRouterJob::dispatch($router);
            }
        }
    }

    public function syncRouters(bool $isAuto = false)
    {
        try {
            $routersQuery = Router::query()->where('status', '!=', 'disabled');
            if (!empty($this->selectedRouterId)) {
                $routersQuery->where('id', $this->selectedRouterId);
            }
            $routers = $routersQuery->get();

            if ($routers->isEmpty()) {
                if (!$isAuto) {
                    session()->flash('warning', 'Tidak ada router aktif yang ditemukan untuk disinkronkan.');
                }
                return;
            }

            $successList = [];
            $failList = [];
            $driver = app(\App\Services\Adapters\Monitoring\MikroTikDriver::class);

            foreach ($routers as $router) {
                try {
                    $probeRouter = clone $router;
                    $probeRouter->timeout = min((int) ($router->timeout ?: 4), 4);
                    $job = new PollSingleRouterJob($probeRouter);
                    $job->handle($driver);
                    $successList[] = $router->name;
                } catch (\Throwable $th) {
                    $msg = $th->getMessage() ?: 'Gagal terhubung';
                    $failList[] = "{$router->name} ({$router->ip_address}): {$msg}";
                    Log::warning('syncRouters poll error', [
                        'router_id' => $router->id,
                        'name' => $router->name,
                        'err' => $msg,
                    ]);
                }
            }

            if (!$isAuto) {
                if (!empty($successList) && empty($failList)) {
                    session()->flash('success', 'Berhasil menyinkronkan data sesi dari router: ' . implode(', ', $successList) . '.');
                } elseif (!empty($successList) && !empty($failList)) {
                    session()->flash('warning', 'Sebagian router berhasil (' . implode(', ', $successList) . '), namun gagal pada: ' . implode('; ', $failList));
                } else {
                    session()->flash('error', 'Gagal menyinkronkan router: ' . implode('; ', $failList) . '. Pastikan IP, Port API (8728), user & password router benar.');
                }
            }

            $this->dispatch('refresh-online');
        } catch (\Throwable $e) {
            Log::error('syncRouters failed: ' . $e->getMessage());
            if (!$isAuto) {
                session()->flash('error', 'Gagal memicu sinkronisasi router: ' . $e->getMessage());
            }
        }
    }

    public function openFilterModal()
    {
        $this->showFilterModal = true;
    }

    public function applyFilter()
    {
        $this->showFilterModal = false;
        $this->resetPage();
    }

    public function setActiveTab(string $tab)
    {
        $this->activeTab = $tab;
        $this->resetPage();
    }

    public function kickPppoe(int $sessionId, ?string $username = null, ?int $routerId = null)
    {
        try {
            $kicker = app(SessionKickService::class);
            $result = $kicker->resolveAndKickPppoe($sessionId, $username, $routerId, Auth::user());

            if (($result['status'] ?? '') === 'already_inactive') {
                session()->flash('warning', $result['message'] ?? 'Sesi PPPoE sudah tidak aktif atau telah terputus sebelumnya.');
            } elseif (($result['status'] ?? '') === 'fallback_pod') {
                session()->flash('success', $result['message']);
            } else {
                $msg = 'PPPoE user berhasil diputuskan!';
                $pod = $result['pod'] ?? null;
                if (!$result['success'] || $pod === null || !($pod['success'] ?? false)) {
                    $msg .= ' (Hanya via API RouterOS — PoD RADIUS gagal/tidak tersedia. Radius user dapat reconnect.)';
                }
                session()->flash('success', $msg);
            }
            $this->dispatch('refresh-online');
        } catch (\Throwable $e) {
            Log::error('Failed to kick PPPoE user', [
                'session_id' => $sessionId,
                'username' => $username,
                'error' => $e->getMessage(),
            ]);
            session()->flash('error', 'Gagal memutuskan PPPoE user: ' . $e->getMessage());
        }
    }

    public function kickHotspot(int $sessionId, ?string $username = null, ?int $routerId = null)
    {
        try {
            $kicker = app(SessionKickService::class);
            $result = $kicker->resolveAndKickHotspot($sessionId, $username, $routerId, Auth::user());

            if (($result['status'] ?? '') === 'already_inactive') {
                session()->flash('warning', $result['message'] ?? 'Sesi Hotspot sudah tidak aktif atau telah terputus sebelumnya.');
            } elseif (($result['status'] ?? '') === 'fallback_pod') {
                session()->flash('success', $result['message']);
            } else {
                $msg = 'Hotspot user berhasil diputuskan!';
                $pod = $result['pod'] ?? null;
                if (!$result['success'] || $pod === null || !($pod['success'] ?? false)) {
                    $msg .= ' (Hanya via API RouterOS — PoD RADIUS gagal/tidak tersedia.)';
                }
                session()->flash('success', $msg);
            }
            $this->dispatch('refresh-online');
        } catch (\Throwable $e) {
            Log::error('Failed to kick Hotspot user', [
                'session_id' => $sessionId,
                'username' => $username,
                'error' => $e->getMessage(),
            ]);
            session()->flash('error', 'Gagal memutuskan Hotspot user: ' . $e->getMessage());
        }
    }

    public function render()
    {
        $user = \Illuminate\Support\Facades\Auth::user();

        $routers = Router::query()->orderBy('name')->get(['id', 'name', 'ip_address', 'status']);

        $pppoeQuery = \App\Models\ISP\PppActiveSession::with(['router', 'pppoeUser.reseller', 'pppoeUser.customer.reseller', 'pppoeUser.customerService.customer.reseller', 'pppoeUser.serviceProfile', 'pppoeUser.customerService.serviceProfile'])
            ->where(function ($q) {
                $q->whereNull('service')
                  ->orWhere('service', 'pppoe')
                  ->orWhere('service', '');
            });
        
        $voucherQuery = \App\Models\ISP\HotspotActiveSession::with(['router', 'voucher.reseller', 'voucher.serviceProfile', 'voucher.voucherPool.serviceProfile'])
            ->whereExists(function ($q) {
                $q->select(\Illuminate\Support\Facades\DB::raw(1))->from('vouchers')->whereRaw('vouchers.code = hotspot_active_sessions.user');
            });

        $hotspotQuery = \App\Models\ISP\HotspotActiveSession::with(['router', 'hotspotUser.reseller', 'hotspotUser.customer.reseller', 'hotspotUser.customerService.customer.reseller', 'hotspotUser.serviceProfile', 'hotspotUser.customerService.serviceProfile'])
            ->whereNotExists(function ($q) {
                $q->select(\Illuminate\Support\Facades\DB::raw(1))->from('vouchers')->whereRaw('vouchers.code = hotspot_active_sessions.user');
            });
        
        if ($user->hasRole('reseller')) {
            $effectiveResellerId = $user->getEffectiveResellerId();
            $pppoeQuery->whereExists(function ($sub) use ($effectiveResellerId) {
                $sub->select(\Illuminate\Support\Facades\DB::raw(1))
                    ->from('pppoe_users')
                    ->join('customer_services', 'pppoe_users.customer_service_id', '=', 'customer_services.id')
                    ->join('customers', 'customer_services.customer_id', '=', 'customers.id')
                    ->whereRaw('pppoe_users.username = ppp_active_sessions.name')
                    ->where(function($q) use ($effectiveResellerId) {
                        $q->where('customers.reseller_id', $effectiveResellerId)
                          ->orWhere('pppoe_users.reseller_id', $effectiveResellerId)
                          ->orWhere('customers.created_by', $effectiveResellerId);
                    });
            });
            $hotspotQuery->whereExists(function ($sub) use ($effectiveResellerId) {
                $sub->select(\Illuminate\Support\Facades\DB::raw(1))
                    ->from('hotspot_users')
                    ->join('customer_services', 'hotspot_users.customer_service_id', '=', 'customer_services.id')
                    ->join('customers', 'customer_services.customer_id', '=', 'customers.id')
                    ->whereRaw('hotspot_users.username = hotspot_active_sessions.user')
                    ->where(function($q) use ($effectiveResellerId) {
                        $q->where('customers.reseller_id', $effectiveResellerId)
                          ->orWhere('hotspot_users.reseller_id', $effectiveResellerId)
                          ->orWhere('customers.created_by', $effectiveResellerId);
                    });
            });
            $voucherQuery->whereExists(function ($sub) use ($effectiveResellerId) {
                $sub->select(\Illuminate\Support\Facades\DB::raw(1))
                    ->from('vouchers')
                    ->whereRaw('vouchers.code = hotspot_active_sessions.user')
                    ->where('vouchers.reseller_id', $effectiveResellerId);
            });
        }

        // Filter berdasarkan router yang dipilih jika ada
        if (!empty($this->selectedRouterId)) {
            $pppoeQuery->where('router_id', $this->selectedRouterId);
            $hotspotQuery->where('router_id', $this->selectedRouterId);
            $voucherQuery->where('router_id', $this->selectedRouterId);
        }

        $stats = [
            'pppoe' => (clone $pppoeQuery)->count(),
            'hotspot' => (clone $hotspotQuery)->count(),
            'voucher' => (clone $voucherQuery)->count(),
        ];
        $stats['total'] = $stats['pppoe'] + $stats['hotspot'] + $stats['voucher'];

        $term = trim((string) $this->search);
        if ($term !== '') {
            $like = '%' . $term . '%';
            $filterPpp = function ($subQuery) use ($like) {
                $subQuery->where('name', 'like', $like)
                    ->orWhere('address', 'like', $like)
                    ->orWhere('caller_id', 'like', $like)
                    ->orWhere('uptime', 'like', $like)
                    ->orWhereHas('router', function ($routerQuery) use ($like) {
                        $routerQuery->where('name', 'like', $like);
                    })
                    ->orWhereHas('pppoeUser', function ($puQuery) use ($like) {
                        $puQuery->withoutGlobalScopes()
                            ->where(function ($pu) use ($like) {
                                $pu->where('mac_address', 'like', $like)
                                    ->orWhere('username', 'like', $like)
                                    ->orWhereHas('customer', fn ($cq) => $cq->withoutGlobalScopes()->where('name', 'like', $like))
                                    ->orWhereHas('customerService.customer', fn ($cq) => $cq->withoutGlobalScopes()->where('name', 'like', $like));
                            });
                    });
            };

            $filterHs = function ($subQuery) use ($like) {
                $subQuery->where('user', 'like', $like)
                    ->orWhere('address', 'like', $like)
                    ->orWhere('mac_address', 'like', $like)
                    ->orWhere('server', 'like', $like)
                    ->orWhereHas('router', function ($routerQuery) use ($like) {
                        $routerQuery->where('name', 'like', $like);
                    })
                    ->orWhereHas('hotspotUser', function ($huQuery) use ($like) {
                        $huQuery->withoutGlobalScopes()
                            ->where(function ($hu) use ($like) {
                                $hu->where('mac_address', 'like', $like)
                                    ->orWhere('username', 'like', $like)
                                    ->orWhereHas('customer', fn ($cq) => $cq->withoutGlobalScopes()->where('name', 'like', $like))
                                    ->orWhereHas('customerService.customer', fn ($cq) => $cq->withoutGlobalScopes()->where('name', 'like', $like));
                            });
                    })
                    ->orWhereHas('voucher', function ($vq) use ($like) {
                        $vq->withoutGlobalScopes()
                            ->where('code', 'like', $like)
                            ->orWhereHas('hotspotUser', function ($huQuery) use ($like) {
                                $huQuery->withoutGlobalScopes()
                                    ->whereHas('customer', fn ($cq) => $cq->withoutGlobalScopes()->where('name', 'like', $like))
                                    ->orWhereHas('customerService.customer', fn ($cq) => $cq->withoutGlobalScopes()->where('name', 'like', $like));
                            });
                    });
            };

            if ($this->activeTab === 'pppoe') {
                $pppoeQuery->where($filterPpp);
            } elseif ($this->activeTab === 'hotspot') {
                $hotspotQuery->where($filterHs);
            } elseif ($this->activeTab === 'voucher') {
                $voucherQuery->where($filterHs);
            } else {
                // Tab 'all': filter semua query
                $pppoeQuery->where($filterPpp);
                $hotspotQuery->where($filterHs);
                $voucherQuery->where($filterHs);
            }
        }

        $results = [];
        if ($this->activeTab === 'pppoe') {
            $results = $pppoeQuery->orderBy('session_started_at', 'desc')->paginate($this->perPage);
        } elseif ($this->activeTab === 'hotspot') {
            $results = $hotspotQuery->orderBy('session_started_at', 'desc')->paginate($this->perPage);
        } elseif ($this->activeTab === 'voucher') {
            $results = $voucherQuery->orderBy('session_started_at', 'desc')->paginate($this->perPage);
        } else {
            // Tab 'all': gabungkan hanya top (page * perPage) dari tiap tabel agar tidak muat seluruh DB ke memori
            $page = max(1, (int) $this->getPage());
            $perPage = (int) $this->perPage;
            $sliceLimit = $page * $perPage;

            $total = $term !== ''
                ? ((clone $pppoeQuery)->count() + (clone $hotspotQuery)->count() + (clone $voucherQuery)->count())
                : $stats['total'];

            $pppItems = (clone $pppoeQuery)->orderBy('session_started_at', 'desc')->limit($sliceLimit)->get()->map(function ($item) {
                $item->session_type = 'pppoe';
                return $item;
            });
            $hsItems = (clone $hotspotQuery)->orderBy('session_started_at', 'desc')->limit($sliceLimit)->get()->map(function ($item) {
                $item->session_type = 'hotspot';
                return $item;
            });
            $vcItems = (clone $voucherQuery)->orderBy('session_started_at', 'desc')->limit($sliceLimit)->get()->map(function ($item) {
                $item->session_type = 'voucher';
                return $item;
            });

            $merged = $pppItems->concat($hsItems)->concat($vcItems);
            $sorted = $merged->sortByDesc(fn($s) => $s->session_started_at ?? $s->created_at ?? $s->id)->values();
            $items = $sorted->slice(($page - 1) * $perPage, $perPage)->values();

            $results = new \Illuminate\Pagination\LengthAwarePaginator(
                $items,
                $total,
                $perPage,
                $page,
                ['path' => request()->url(), 'pageName' => 'page']
            );
        }

        return view('livewire.isp.user-online.index', compact('results', 'stats', 'routers'));
    }
}
