<?php

namespace App\Livewire\ResellerPortal\Customer;

use App\Livewire\Isp\BaseNetworkComponent;
use App\Models\ISP\PppActiveSession;
use App\Models\ISP\HotspotActiveSession;
use App\Models\ISP\Voucher;
use App\Services\ISP\Session\SessionKickService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

class UserOnline extends BaseNetworkComponent
{
    public string $activeTab = 'pppoe';
    public bool $showFilterModal = false;
    
    protected $listeners = ['echo:user-online,UserOnlineUpdated' => '$refresh', 'refresh-online' => '$refresh'];

    public function updatedSearch()
    {
        $this->resetPage();
    }

    public function mount()
    {
        parent::mount();
        $this->activeModule = 'reseller-portal';
        $this->activePage = 'customers.user-online';
        $this->perPage = 20;
        $this->filters = [];
        $this->breadcrumbs = [
            ['label' => 'Reseller Portal', 'url' => route('reseller-portal.dashboard')],
            ['label' => 'User Online'],
        ];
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
        $user = Auth::user();

        if (empty($username)) {
            $existing = PppActiveSession::find($sessionId);
            $username = $existing?->name;
            $routerId = $routerId ?: $existing?->router_id;
        }

        if ($user && $user->hasRole('reseller') && !empty($username)) {
            if (!$this->authorizeResellerAccess('pppoe', $username)) {
                session()->flash('error', 'Anda tidak memiliki hak akses untuk memutus sesi pengguna ini.');
                return;
            }
        }

        try {
            $kicker = app(SessionKickService::class);
            $result = $kicker->resolveAndKickPppoe($sessionId, $username, $routerId, $user);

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
            Log::error('Failed to kick PPPoE user in reseller portal', [
                'session_id' => $sessionId,
                'username' => $username,
                'error' => $e->getMessage(),
            ]);
            session()->flash('error', 'Gagal memutuskan PPPoE user: ' . $e->getMessage());
        }
    }

    public function kickHotspot(int $sessionId, ?string $username = null, ?int $routerId = null)
    {
        $user = Auth::user();

        if (empty($username)) {
            $existing = HotspotActiveSession::find($sessionId);
            $username = $existing?->user;
            $routerId = $routerId ?: $existing?->router_id;
        }

        if ($user && $user->hasRole('reseller') && !empty($username)) {
            if (!$this->authorizeResellerAccess('hotspot', $username)) {
                session()->flash('error', 'Anda tidak memiliki hak akses untuk memutus sesi pengguna ini.');
                return;
            }
        }

        try {
            $kicker = app(SessionKickService::class);
            $result = $kicker->resolveAndKickHotspot($sessionId, $username, $routerId, $user);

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
            Log::error('Failed to kick Hotspot user in reseller portal', [
                'session_id' => $sessionId,
                'username' => $username,
                'error' => $e->getMessage(),
            ]);
            session()->flash('error', 'Gagal memutuskan Hotspot user: ' . $e->getMessage());
        }
    }

    private function authorizeResellerAccess(string $type, string $username): bool
    {
        $user = Auth::user();
        if (!$user || !$user->hasRole('reseller')) {
            return true;
        }

        $effectiveResellerId = $user->getEffectiveResellerId();
        if (!$effectiveResellerId) {
            return false;
        }

        $withRealmSuffix = function (string $expr): string {
            if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
                return "CONCAT(LOWER({$expr}), '@%')";
            }
            return "LOWER({$expr}) || '@%'";
        };

        if ($type === 'pppoe') {
            $userLike = $withRealmSuffix('username');
            $paramLike = $withRealmSuffix('?');
            return \App\Models\ISP\PPPoEUser::withoutGlobalScopes()
                ->where(function($uq) use ($username, $userLike, $paramLike) {
                    $uq->whereRaw('LOWER(username) = LOWER(?)', [$username])
                       ->orWhereRaw("LOWER(?) LIKE {$userLike}", [$username])
                       ->orWhereRaw("LOWER(username) LIKE {$paramLike}", [$username]);
                })
                ->where(function($rq) use ($effectiveResellerId) {
                    $rq->where('reseller_id', $effectiveResellerId)
                       ->orWhereHas('customer', fn($cq) => $cq->withoutGlobalScopes()->where('reseller_id', $effectiveResellerId)->orWhere('created_by', $effectiveResellerId))
                       ->orWhereHas('customerService', fn($csq) => $csq->withoutGlobalScopes()->whereHas('customer', fn($cq) => $cq->withoutGlobalScopes()->where('reseller_id', $effectiveResellerId)->orWhere('created_by', $effectiveResellerId)));
                })
                ->exists();
        } else {
            $isVoucher = \App\Models\ISP\Voucher::where('code', $username)
                ->where('reseller_id', $effectiveResellerId)
                ->exists();
            if ($isVoucher) {
                return true;
            }

            return \App\Models\ISP\HotspotUser::withoutGlobalScopes()
                ->where(function($uq) use ($username) {
                    $uq->whereRaw('LOWER(username) = LOWER(?)', [$username]);
                })
                ->where(function($rq) use ($effectiveResellerId) {
                    $rq->where('reseller_id', $effectiveResellerId)
                       ->orWhereHas('customer', fn($cq) => $cq->withoutGlobalScopes()->where('reseller_id', $effectiveResellerId)->orWhere('created_by', $effectiveResellerId))
                       ->orWhereHas('customerService', fn($csq) => $csq->withoutGlobalScopes()->whereHas('customer', fn($cq) => $cq->withoutGlobalScopes()->where('reseller_id', $effectiveResellerId)->orWhere('created_by', $effectiveResellerId)));
                })
                ->exists();
        }
    }

    public function render()
    {
        $user = \Illuminate\Support\Facades\Auth::user();

        $pppoeQuery = \App\Models\ISP\PppActiveSession::with([
            'router',
            'pppoeUser' => fn($q) => $q->withoutGlobalScopes()->with([
                'reseller',
                'customer' => fn($cq) => $cq->withoutGlobalScopes()->with('reseller'),
                'customerService' => fn($csq) => $csq->withoutGlobalScopes()->with([
                    'customer' => fn($cq) => $cq->withoutGlobalScopes()->with('reseller'),
                    'serviceProfile' => fn($sq) => $sq->withoutGlobalScopes(),
                ]),
                'serviceProfile' => fn($sq) => $sq->withoutGlobalScopes(),
            ]),
        ]);
        
        // Hanya sesi PPPoE — sembunyikan tunnel non-PPPoE (PPTP/L2TP/SSTP/OVPN)
        $pppoeQuery->where(function ($q) {
            $q->whereNull('service')->orWhere('service', '')->orWhere('service', 'pppoe');
        });

        $voucherQuery = \App\Models\ISP\HotspotActiveSession::with(['router', 'voucher.reseller'])
            ->whereExists(function ($q) {
                $q->select(\Illuminate\Support\Facades\DB::raw(1))->from('vouchers')->whereRaw('vouchers.code = hotspot_active_sessions.user');
            });

        $hotspotQuery = \App\Models\ISP\HotspotActiveSession::with([
            'router',
            'hotspotUser' => fn($q) => $q->withoutGlobalScopes()->with([
                'reseller',
                'customer' => fn($cq) => $cq->withoutGlobalScopes()->with('reseller'),
                'customerService' => fn($csq) => $csq->withoutGlobalScopes()->with([
                    'customer' => fn($cq) => $cq->withoutGlobalScopes()->with('reseller'),
                    'serviceProfile' => fn($sq) => $sq->withoutGlobalScopes(),
                ]),
                'serviceProfile' => fn($sq) => $sq->withoutGlobalScopes(),
            ]),
        ])
            ->whereNotExists(function ($q) {
                $q->select(\Illuminate\Support\Facades\DB::raw(1))->from('vouchers')->whereRaw('vouchers.code = hotspot_active_sessions.user');
            });
        
        if ($user->hasRole('reseller')) {
            $effectiveResellerId = $user->getEffectiveResellerId();
            $isMysqlFamily = in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);
            $concatRealm = fn (string $expr): string => $isMysqlFamily
                ? "CONCAT(LOWER({$expr}), '@%')"
                : "LOWER({$expr}) || '@%'";

            $pppoeQuery->whereExists(function ($sub) use ($effectiveResellerId, $concatRealm) {
                $sub->select(\Illuminate\Support\Facades\DB::raw(1))
                    ->from('pppoe_users')
                    ->leftJoin('customer_services', 'pppoe_users.customer_service_id', '=', 'customer_services.id')
                    ->leftJoin('customers', 'customer_services.customer_id', '=', 'customers.id')
                    ->where(function($uq) use ($concatRealm) {
                        $uq->whereRaw('LOWER(pppoe_users.username) = LOWER(ppp_active_sessions.name)')
                           ->orWhereRaw('LOWER(ppp_active_sessions.name) LIKE ' . $concatRealm('pppoe_users.username'))
                           ->orWhereRaw('LOWER(pppoe_users.username) LIKE ' . $concatRealm('ppp_active_sessions.name'));
                    })
                    ->whereNull('pppoe_users.deleted_at')
                    ->where(function($q) use ($effectiveResellerId) {
                        $q->where('pppoe_users.reseller_id', $effectiveResellerId)
                          ->orWhere('customers.reseller_id', $effectiveResellerId)
                          ->orWhere('customers.created_by', $effectiveResellerId)
                          ->orWhere('customer_services.reseller_id', $effectiveResellerId);
                    });
            });
            $hotspotQuery->whereExists(function ($sub) use ($effectiveResellerId, $concatRealm) {
                $sub->select(\Illuminate\Support\Facades\DB::raw(1))
                    ->from('hotspot_users')
                    ->leftJoin('customer_services', 'hotspot_users.customer_service_id', '=', 'customer_services.id')
                    ->leftJoin('customers', 'customer_services.customer_id', '=', 'customers.id')
                    ->where(function($uq) use ($concatRealm) {
                        $uq->whereRaw('LOWER(hotspot_users.username) = LOWER(hotspot_active_sessions.user)')
                           ->orWhereRaw('LOWER(hotspot_active_sessions.user) LIKE ' . $concatRealm('hotspot_users.username'))
                           ->orWhereRaw('LOWER(hotspot_users.username) LIKE ' . $concatRealm('hotspot_active_sessions.user'));
                    })
                    ->whereNull('hotspot_users.deleted_at')
                    ->where(function($q) use ($effectiveResellerId) {
                        $q->where('hotspot_users.reseller_id', $effectiveResellerId)
                          ->orWhere('customers.reseller_id', $effectiveResellerId)
                          ->orWhere('customers.created_by', $effectiveResellerId)
                          ->orWhere('customer_services.reseller_id', $effectiveResellerId);
                    });
            });
            $voucherQuery->whereExists(function ($sub) use ($effectiveResellerId) {
                $sub->select(\Illuminate\Support\Facades\DB::raw(1))
                    ->from('vouchers')
                    ->whereRaw('vouchers.code = hotspot_active_sessions.user')
                    ->where('vouchers.reseller_id', $effectiveResellerId);
            });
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
            if ($this->activeTab === 'pppoe') {
                $pppoeQuery->where(function ($subQuery) use ($like) {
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
                });
            } elseif ($this->activeTab === 'hotspot') {
                $hotspotQuery->where(function ($subQuery) use ($like) {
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
                        });
                });
            } elseif ($this->activeTab === 'voucher') {
                $voucherQuery->where(function ($subQuery) use ($like) {
                    $subQuery->where('user', 'like', $like)
                        ->orWhere('address', 'like', $like)
                        ->orWhere('mac_address', 'like', $like)
                        ->orWhere('server', 'like', $like)
                        ->orWhereHas('router', function ($routerQuery) use ($like) {
                            $routerQuery->where('name', 'like', $like);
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
                });
            }
        }

        $results = [];
        if ($this->activeTab === 'pppoe') {
            $results = $pppoeQuery->orderBy('session_started_at', 'desc')->paginate($this->perPage);
        } elseif ($this->activeTab === 'hotspot') {
            $results = $hotspotQuery->orderBy('session_started_at', 'desc')->paginate($this->perPage);
        } else {
            $results = $voucherQuery->orderBy('session_started_at', 'desc')->paginate($this->perPage);
        }

        return view('livewire.reseller-portal.customer.user-online', compact('results', 'stats'));
    }
}
