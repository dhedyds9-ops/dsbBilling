<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Models\CRM\Customer;
use App\Models\Customer\CustomerService;
use App\Models\ISP\Odc;
use App\Models\ISP\Odp;
use App\Models\ISP\Olt;
use App\Models\ISP\Onu;
use App\Models\ISP\Vendor;
use App\Models\ISP\JointClosure;
use App\Models\ISP\PonPort;
use App\Models\Workforce\WorkOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class MobileNetworkApiController extends Controller
{
    /**
     * Versi cache jaringan mobile. Dinaikkan setiap ada perubahan data sehingga seluruh
     * key lama otomatis tidak terpakai kembali tanpa perlu enumerasi key satu per satu.
     */
    protected function networkCacheVersion(string $bucket): int
    {
        return (int) \Illuminate\Support\Facades\Cache::get("mobile.network.cache_version.{$bucket}", 1);
    }

    /**
     * Invalidasi cache jaringan mobile untuk bucket tertentu (devices, topology).
     */
    protected function bumpNetworkCache(string ...$buckets): void
    {
        foreach ($buckets as $bucket) {
            \Illuminate\Support\Facades\Cache::put(
                "mobile.network.cache_version.{$bucket}",
                $this->networkCacheVersion($bucket) + 1,
                now()->addDays(30)
            );
        }
    }

    /**
     * List OLTs accessible to the authenticated staff/reseller.
     * GET /api/mobile/network/olts
     */
    public function olts(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = Olt::withoutGlobalScope(\App\Traits\HasBranchScope::class)
            ->whereNull('deleted_at')
            ->where('status', 'active');

        $effectiveResellerId = $user ? $user->getEffectiveResellerId() : null;
        if ($effectiveResellerId || ($user && $user->hasRole('reseller'))) {
            $query->forReseller($user);
        } elseif ($user && !$user->isTechnician() && !$user->hasAnyRole(['admin', 'administrator', 'manager', 'noc'])) {
            if (!empty($user->branch_id)) {
                $query->where(function ($q) use ($user) {
                    $q->where('branch_id', $user->branch_id)
                      ->orWhereNull('branch_id');
                });
            }
        }

        if ($search = trim((string) $request->input('q', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'LIKE', "%{$search}%")
                  ->orWhere('code', 'LIKE', "%{$search}%")
                  ->orWhere('ip_address', 'LIKE', "%{$search}%")
                  ->orWhere('model', 'LIKE', "%{$search}%");
            });
        }

        $olts = $query->with('vendor')->withCount([
            'ponPorts' => fn($q) => $q->whereNull('deleted_at'),
            'onus' => function ($q) use ($effectiveResellerId) {
                $q->whereNull('deleted_at');
                if ($effectiveResellerId) {
                    \App\Services\Auth\ResellerScopeHelper::applyOnuOwnership($q, $effectiveResellerId, 'onus');
                }
            },
            // Hitung ONU online sekali saja via subquery (menghindari N+1 count per OLT).
            'onus as online_onus_count' => function ($q) use ($effectiveResellerId) {
                $q->whereNull('deleted_at')->where('status', 'online');
                if ($effectiveResellerId) {
                    \App\Services\Auth\ResellerScopeHelper::applyOnuOwnership($q, $effectiveResellerId, 'onus');
                }
            },
        ])->get()->map(function (Olt $olt) use ($effectiveResellerId) {
            return [
                'id' => $olt->id,
                'name' => $olt->name,
                'code' => $olt->code,
                'ip_address' => $olt->ip_address,
                'brand' => is_string($olt->brand) ? $olt->brand : ($olt->brand?->name ?? ($olt->vendor?->name ?? (is_string($olt->vendor) ? $olt->vendor : null))),
                'model' => $olt->model,
                'status' => $olt->status ?? 'active',
                // SSOT status badge (parity dengan Web NOC /noc/olts)
                'olt_status' => $olt->resolveStatusBadge(),
                'last_polled_at' => $olt->last_polled_at?->toIso8601String(),
                'temperature' => $olt->temperature,
                'uptime_text' => $olt->uptime_text,
                'last_error' => $olt->last_error,
                'pon_ports_count' => $olt->pon_ports_count,
                'total_onus_count' => $olt->onus_count,
                'online_onus_count' => (int) $olt->online_onus_count,
                'branch_id' => $olt->branch_id,
            ];
        });

        return response()->json([
            'success' => true,
            'message' => 'Daftar OLT berhasil dimuat.',
            'count' => $olts->count(),
            'data' => $olts,
        ]);
    }

    /**
     * Show detail of single OLT with its PON ports.
     * GET /api/mobile/network/olts/{id}
     */
    public function showOlt(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $query = Olt::withoutGlobalScope(\App\Traits\HasBranchScope::class)->whereNull('deleted_at')->where('id', $id);

        $effectiveResellerId = $user->getEffectiveResellerId();
        if ($effectiveResellerId || $user->hasRole('reseller')) {
            $query->forReseller($user);
        } elseif (!empty($user->branch_id)) {
            $query->where(function ($q) use ($user) {
                $q->where('branch_id', $user->branch_id)
                  ->orWhereNull('branch_id');
            });
        }

        $olt = $query->with(['ponPorts'])->first();
        if (!$olt) {
            return response()->json([
                'success' => false,
                'message' => 'OLT tidak ditemukan atau berada di luar cakupan akses Anda.',
            ], 404);
        }

        // Agregasi ONU per PON port dalam SATU query (menghindari 2N query count).
        $portIds = $olt->ponPorts->pluck('id')->all();
        $counts = collect();
        if (!empty($portIds)) {
            $countQuery = Onu::withoutGlobalScopes()
                ->whereIn('pon_port_id', $portIds)
                ->selectRaw('pon_port_id, COUNT(*) as total_onus, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as online_onus', ['online'])
                ->groupBy('pon_port_id');
            if ($effectiveResellerId) {
                \App\Services\Auth\ResellerScopeHelper::applyOnuOwnership($countQuery, $effectiveResellerId, 'onus');
            }
            $counts = $countQuery->get()->keyBy('pon_port_id');
        }

        $ports = $olt->ponPorts->map(function ($port) use ($counts) {
            $row = $counts->get($port->id);

            return [
                'id' => $port->id,
                'port_number' => $port->port_number,
                'port_index' => $port->port_index,
                'name' => $port->name ?? "PON {$port->port_number}",
                'status' => $port->status ?? 'active',
                'total_onus' => (int) ($row->total_onus ?? 0),
                'online_onus' => (int) ($row->online_onus ?? 0),
                'max_onus' => $port->max_onus ?? 128,
            ];
        });

        return response()->json([
            'success' => true,
            'message' => 'Detail OLT berhasil dimuat.',
            'data' => [
                'id' => $olt->id,
                'name' => $olt->name,
                'code' => $olt->code,
                'ip_address' => $olt->ip_address,
                'brand' => $olt->brand ?? $olt->vendor,
                'model' => $olt->model,
                'status' => $olt->status ?? 'active',
                // SSOT status badge (parity dengan Web NOC /noc/olts/{id})
                'olt_status' => $olt->resolveStatusBadge(),
                'last_polled_at' => $olt->last_polled_at?->toIso8601String(),
                'temperature' => $olt->temperature,
                'uptime_text' => $olt->uptime_text,
                'last_error' => $olt->last_error,
                'ports' => $ports,
            ],
        ]);
    }

    /**
     * Get PON ports of an OLT.
     * GET /api/mobile/network/olts/{id}/pon-ports
     */
    public function ponPorts(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $query = Olt::withoutGlobalScope(\App\Traits\HasBranchScope::class)->whereNull('deleted_at')->where('id', $id);

        $effectiveResellerId = $user->getEffectiveResellerId();
        if ($effectiveResellerId || $user->hasRole('reseller')) {
            $query->forReseller($user);
        } elseif (!empty($user->branch_id)) {
            $query->where(function ($q) use ($user) {
                $q->where('branch_id', $user->branch_id)
                  ->orWhereNull('branch_id');
            });
        }

        $olt = $query->first();
        if (!$olt) {
            return response()->json([
                'success' => false,
                'message' => 'OLT tidak ditemukan atau berada di luar cakupan akses Anda.',
            ], 404);
        }

        $portList = $olt->ponPorts()->orderBy('port_number')->get();

        // Agregasi ONU per PON port dalam SATU query (menghindari 2N query count).
        $portIds = $portList->pluck('id')->all();
        $counts = collect();
        if (!empty($portIds)) {
            $countQuery = Onu::withoutGlobalScopes()
                ->whereIn('pon_port_id', $portIds)
                ->selectRaw('pon_port_id, COUNT(*) as total_onus, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as online_onus', ['online'])
                ->groupBy('pon_port_id');
            if ($effectiveResellerId) {
                \App\Services\Auth\ResellerScopeHelper::applyOnuOwnership($countQuery, $effectiveResellerId, 'onus');
            }
            $counts = $countQuery->get()->keyBy('pon_port_id');
        }

        $ports = $portList->map(function ($port) use ($counts) {
            $row = $counts->get($port->id);

            return [
                'id' => $port->id,
                'olt_id' => $port->olt_id,
                'port_number' => $port->port_number,
                'port_index' => $port->port_index,
                'name' => $port->name ?? "PON {$port->port_number}",
                'status' => $port->status ?? 'active',
                'total_onus' => (int) ($row->total_onus ?? 0),
                'online_onus' => (int) ($row->online_onus ?? 0),
                'max_onus' => $port->max_onus ?? 128,
            ];
        });

        return response()->json([
            'success' => true,
            'message' => 'Daftar PON port berhasil dimuat.',
            'count' => $ports->count(),
            'data' => $ports,
        ]);
    }

    /**
     * Discover unregistered/unconfigured ONUs connected to an OLT (optionally filtered by PON port).
     * GET /api/mobile/network/olts/{id}/unregistered-onus
     */
    public function unregisteredOnus(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $query = Olt::withoutGlobalScope(\App\Traits\HasBranchScope::class)->whereNull('deleted_at')->where('id', $id);

        $effectiveResellerId = $user ? $user->getEffectiveResellerId() : null;
        $isReseller = ($effectiveResellerId !== null || ($user && ($user->hasRole('reseller') || (method_exists($user, 'isReseller') && $user->isReseller()))));
        if ($effectiveResellerId || $isReseller) {
            $query->forReseller($user);
        } elseif ($user && !empty($user->branch_id)) {
            $branchName = strtolower($user->branch?->name ?? '');
            $isGlobalBranch = in_array($branchName, ['pusat', 'cabang pusat', 'utama', 'cabang utama', 'head office', 'kantor pusat']);

            if (!$isGlobalBranch) {
                $userAllowedBranches = [(int) $user->branch_id];
                if (!empty($user->wilayah)) {
                    $kws = $user->getEffectiveTerritoryKeywords();
                    if (!empty($kws)) {
                        $matched = \App\Models\Master\Branch::where(function ($bq) use ($kws) {
                            foreach ($kws as $kw) {
                                $bq->orWhere('name', 'like', "%{$kw}%")
                                   ->orWhere('code', 'like', "%{$kw}%");
                            }
                        })->pluck('id')->all();
                        $userAllowedBranches = array_values(array_unique(array_merge($userAllowedBranches, $matched)));
                    }
                }

                $query->where(function ($q) use ($userAllowedBranches) {
                    $q->whereIn('branch_id', $userAllowedBranches)
                      ->orWhereNull('branch_id');
                });
            }
        }

        $olt = $query->first();
        if (!$olt) {
            return response()->json([
                'success' => false,
                'message' => 'OLT tidak ditemukan atau berada di luar cakupan akses Anda.',
            ], 404);
        }

        $ponPort = $request->query('pon_port') ? (int) $request->query('pon_port') : null;

        $unregistered = [];
        try {
            $registry = app(\App\Services\Adapters\Provisioning\OltRegistry::class);
            $driver = $registry->forOlt($olt);
            $discovered = $driver->discoverUnregisteredOnus();
            if (is_array($discovered)) {
                $unregistered = array_values(array_filter($discovered, function ($item) {
                    $sn = strtoupper(trim($item['serial_number'] ?? ''));
                    return \App\Services\Adapters\Provisioning\Drivers\BaseOltDriver::isValidOnuSerial($sn);
                }));
            }
        } catch (\Throwable $e) {
            \Log::warning("[unregisteredOnus] OLT {$id} discovery error: " . $e->getMessage());
        }

        // Filter by PON port if requested
        if ($ponPort !== null && !empty($unregistered)) {
            $unregistered = array_values(array_filter($unregistered, function ($item) use ($ponPort) {
                return isset($item['pon_port']) && (int) $item['pon_port'] === $ponPort;
            }));
        }

        // Brownfield/Offline fallback: jika hardware OLT belum terhubung langsung, ambil dari database inventory unprovisioned
        if (empty($unregistered)) {
            $dbQuery = Onu::withoutGlobalScopes()
                ->whereNull('deleted_at')
                ->where('olt_id', $olt->id)
                ->where(function ($q) {
                    $q->whereIn('provision_status', ['unprovisioned', 'pending', 'new'])
                      ->orWhereDoesntHave('customerService')
                      ->orWhereHas('customerService', function ($csQ) {
                          $csQ->withoutGlobalScopes()->whereNull('customer_id');
                      });
                });

            // 1. Reseller scope isolation: hanya tampilkan modem milik reseller bersangkutan
            if ($isReseller && $effectiveResellerId) {
                $resellerSerials = [];
                try {
                    $resellerWarehouses = \App\Models\Inventory\Warehouse::where('reseller_id', $effectiveResellerId)->pluck('id')->all();
                    if (!empty($resellerWarehouses)) {
                        $wSerials = \App\Models\Inventory\ItemSerial::whereIn('warehouse_id', $resellerWarehouses)
                            ->where('status', 'available')
                            ->pluck('serial_number')
                            ->all();
                        $resellerSerials = array_merge($resellerSerials, $wSerials);
                    }
                } catch (\Throwable) {}

                try {
                    $cSerials = \App\Models\Inventory\ItemSerial::where('custodian_id', $effectiveResellerId)
                        ->whereIn('status', ['in_custody_reseller', 'in_custody_technician', 'available'])
                        ->pluck('serial_number')
                        ->all();
                    $resellerSerials = array_merge($resellerSerials, $cSerials);
                } catch (\Throwable) {}

                $allowedResellerSerials = array_values(array_unique(array_filter(array_map('strtoupper', array_map('trim', $resellerSerials)))));

                $dbQuery->where(function ($rq) use ($effectiveResellerId, $allowedResellerSerials) {
                    $rq->where('reseller_id', $effectiveResellerId);
                    if (!empty($allowedResellerSerials)) {
                        $rq->orWhereIn(\Illuminate\Support\Facades\DB::raw('UPPER(serial_number)'), $allowedResellerSerials);
                    }
                });
            } elseif ($user && ($user->isTechnician() || $user->hasRole('technician') || $user->hasRole('teknisi')) && !$user->isSuperAdmin() && !$user->hasRole(['administrator', 'admin', 'manager', 'admin_gudang'])) {
                // 2. Teknisi Lapangan: HANYA boleh mengambil modem yang berada di tangan/custody teknisi sendiri!
                // Jangan biarkan teknisi tanpa stok mengambil stok dari gudang pusat.
                $itemSerials = [];
                try {
                    $itemSerials = \App\Models\Inventory\ItemSerial::where('custodian_id', $user->id)
                        ->where('status', 'in_custody_technician')
                        ->pluck('serial_number')
                        ->toArray();
                } catch (\Throwable $e) {}

                $custodySerials = [];
                try {
                    $custodySerials = \App\Models\Inventory\InventoryCustody::where('holder_id', $user->id)
                        ->whereRaw('(quantity - used_quantity - returned_quantity) > 0')
                        ->whereNotNull('item_serial_id')
                        ->with('itemSerial')
                        ->get()
                        ->map(fn($c) => $c->itemSerial?->serial_number)
                        ->filter()
                        ->toArray();
                } catch (\Throwable $e) {}

                $allowedSerials = array_values(array_unique(array_filter(array_map('strtoupper', array_map('trim', array_merge($itemSerials, $custodySerials))))));

                if (!empty($allowedSerials)) {
                    $dbQuery->whereIn(\Illuminate\Support\Facades\DB::raw('UPPER(serial_number)'), $allowedSerials);
                } else {
                    // Teknisi tidak memiliki stok modem di tangannya: kunci query agar stok gudang pusat tidak bocor
                    $dbQuery->whereRaw('1 = 0');
                }
            }

            if ($ponPort !== null) {
                $dbQuery->where(function ($pq) use ($ponPort) {
                    $pq->where('pon_port', $ponPort)
                       ->orWhereHas('ponPort', fn ($sub) => $sub->where('port_number', $ponPort));
                });
            }
            $dbOnus = $dbQuery->limit(50)->get();
            foreach ($dbOnus as $dbOnu) {
                $unregistered[] = [
                    'pon_port' => (int) ($dbOnu->pon_port ?: $dbOnu->ponPort?->port_number ?: $ponPort ?: 1),
                    'onu_id' => (int) ($dbOnu->onu_id_on_olt ?: 1),
                    'serial_number' => strtoupper($dbOnu->serial_number),
                    'vendor_oui' => strtoupper(substr($dbOnu->serial_number, 0, 4)),
                    'source' => 'inventory',
                ];
            }
        }

        $message = count($unregistered) > 0
            ? 'Ditemukan ' . count($unregistered) . ' ONT unconfigured di OLT ' . $olt->name . ($ponPort ? " (Port PON {$ponPort})" : '') . '.'
            : 'Tidak ada ONT unconfigured yang terdeteksi di OLT ' . $olt->name . ($ponPort ? " (Port PON {$ponPort})" : '') . '.';

        if (count($unregistered) === 0 && $user && ($user->isTechnician() || $user->hasRole('technician') || $user->hasRole('teknisi')) && !$user->isSuperAdmin() && !$user->hasRole(['administrator', 'admin', 'manager', 'admin_gudang'])) {
            $message = 'Tidak ada ONT di stok/custody Anda. Silakan ajukan permintaan barang ke gudang terlebih dahulu.';
        }

        return response()->json([
            'success' => true,
            'message' => $message,
            'count' => count($unregistered),
            'data' => $unregistered,
        ]);
    }

    /**
     * Poll and synchronize OLT to discover newly connected ONUs.
     * POST /api/mobile/network/olts/{id}/sync
     */
    public function syncOlt(Request $request, int $id): JsonResponse
    {
        $olt = \App\Models\ISP\Olt::withoutGlobalScope(\App\Traits\HasBranchScope::class)->whereNull('deleted_at')->find($id);
        if (!$olt) {
            return response()->json([
                'success' => false,
                'message' => 'Perangkat OLT tidak ditemukan.',
            ], 404);
        }

        $lockKey = "rate_limit_olt_sync_{$olt->id}";
        if (\Illuminate\Support\Facades\Cache::has($lockKey)) {
            return response()->json([
                'success' => false,
                'message' => "Sinkronisasi OLT {$olt->name} sedang cooldown. Silakan tunggu 15 detik.",
            ], 429);
        }
        \Illuminate\Support\Facades\Cache::put($lockKey, true, 15);

        try {
            $poller = app(\App\Services\ISP\OltPollingService::class);
            $res = $poller->pollOlt($olt);

            if (isset($res['success']) && !$res['success']) {
                throw new \Exception($res['error'] ?? $res['message'] ?? 'Gagal menghubungi perangkat OLT.');
            }

            $recentOnus = Onu::withoutGlobalScopes()
                ->where('olt_id', $olt->id)
                ->latest('updated_at')
                ->limit(10)
                ->get()
                ->map(fn($o) => $this->formatOnuDevice($o));

            // Sinkronisasi mengubah status/redaman ONU → invalidasi cache daftar & topologi.
            $this->bumpNetworkCache('devices', 'topology');

            return response()->json([
                'success' => true,
                'message' => "✅ Sinkronisasi OLT {$olt->name} berhasil.",
                'data' => $recentOnus,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => "Gagal sinkronisasi OLT {$olt->name}: " . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Search and list ONT/ONU devices with customer and ODP information.
     */
    public function devices(Request $request): JsonResponse
    {
        $user = $request->user();
        $sourceFilter = strtolower(trim((string) $request->input('source', '')));

        $query = Onu::query()
            ->withoutGlobalScopes()
            ->whereNull('onus.deleted_at');

        // Scope by reseller if user is a reseller, otherwise by branch
        $effectiveResellerId = $user ? $user->getEffectiveResellerId() : null;
        $isReseller = ($effectiveResellerId !== null || ($user && ($user->hasRole('reseller') || (method_exists($user, 'isReseller') && $user->isReseller()))));
        if ($effectiveResellerId || $isReseller) {
            $query->forReseller($user);
        } elseif ($user && !empty($user->branch_id)) {
            $branchName = strtolower($user->branch?->name ?? '');
            $isGlobalBranch = in_array($branchName, ['pusat', 'cabang pusat', 'utama', 'cabang utama', 'head office', 'kantor pusat']);

            if (!$isGlobalBranch) {
                $userAllowedBranches = [(int) $user->branch_id];
                if (!empty($user->wilayah)) {
                    $kws = $user->getEffectiveTerritoryKeywords();
                    if (!empty($kws)) {
                        $matched = \App\Models\Master\Branch::where(function ($bq) use ($kws) {
                            foreach ($kws as $kw) {
                                $bq->orWhere('name', 'like', "%{$kw}%")
                                   ->orWhere('code', 'like', "%{$kw}%");
                            }
                        })->pluck('id')->all();
                        $userAllowedBranches = array_values(array_unique(array_merge($userAllowedBranches, $matched)));
                    }
                }

                $query->where(function ($q) use ($userAllowedBranches) {
                    $q->whereIn('branch_id', $userAllowedBranches)
                      ->orWhereNull('branch_id');
                });
            }
        }

        // Multi-candidate search query (prefix matching FHTT, HWTC, ZTEG, VSOL, customer, etc.)
        $search = trim((string) $request->input('q', ''));
        $candidates = [];
        if ($search !== '') {
            $candidates = array_values(array_unique(array_merge(
                [$search],
                \App\Services\Network\CanonicalOnuDataService::normalizeSnCandidates($search)
            )));

            $query->where(function ($q) use ($search, $candidates) {
                foreach ($candidates as $cand) {
                    $q->orWhere('serial_number', 'LIKE', "%{$cand}%")
                      ->orWhere('mac_address', 'LIKE', "%{$cand}%");
                }
                $q->orWhere('name', 'LIKE', "%{$search}%")
                  ->orWhere('code', 'LIKE', "%{$search}%")
                  ->orWhere('model', 'LIKE', "%{$search}%")
                  ->orWhereHas('customerService', function ($csq) use ($search) {
                      $csq->withoutGlobalScopes()->whereHas('customer', function ($cq) use ($search) {
                          $cq->withoutGlobalScopes()->where('name', 'LIKE', "%{$search}%")
                             ->orWhere('phone', 'LIKE', "%{$search}%")
                             ->orWhere('code', 'LIKE', "%{$search}%");
                      })
                      ->orWhereHas('pppoeUser', function ($pu) use ($search) {
                          $pu->withoutGlobalScopes()->where('username', 'LIKE', "%{$search}%");
                      });
                  });
            });
        }

        // Status filter
        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        // ODP filter
        if ($odpId = $request->input('odp_id')) {
            $query->where('odp_id', $odpId);
        }

        // OLT filter
        if ($oltId = $request->input('olt_id')) {
            $query->where('olt_id', $oltId);
        }

        // PON Port filter
        if ($ponPortId = $request->input('pon_port_id')) {
            $query->where('pon_port_id', $ponPortId);
        }

        // Paginasi: default 100 baris/halaman (maks 200) — menggantikan tarik 5000 sekaligus.
        $perPage = (int) $request->input('per_page', $request->input('limit', 100));
        $perPage = min(200, max(1, $perPage));
        $page = max(1, (int) $request->input('page', 1));

        // Cache TTL pendek: mempercepat buka ulang layar/tab tanpa query ulang.
        $scopeKey = $user
            ? ('u' . $user->id . '-' . md5((string) $user->getEffectiveResellerId() . '|' . (string) $user->branch_id))
            : 'guest';
        $cacheKey = 'mobile.network.devices.v' . $this->networkCacheVersion('devices')
            . '.' . $scopeKey . '.' . md5((string) $request->getQueryString());

        $cachedPayload = \Illuminate\Support\Facades\Cache::get($cacheKey);
        if (is_array($cachedPayload)) {
            return response()->json($cachedPayload)
                ->header('Cache-Control', 'private, max-age=45')
                ->header('Vary', 'Authorization');
        }

        $paginator = $query->with([
                'odp' => fn($q) => $q->withoutGlobalScopes(),
                'olt' => fn($q) => $q->withoutGlobalScopes(),
                'ponPort' => fn($q) => $q->withoutGlobalScopes(),
                'branch',
                'vendor',
                'acsDevice' => fn($q) => $q->withoutGlobalScopes()->whereNull('deleted_at'),
                'customer' => fn($q) => $q->withoutGlobalScopes(),
                'customerService' => fn($q) => $q->withoutGlobalScopes()->with([
                    'customer' => fn($cq) => $cq->withoutGlobalScopes()->with('branch'),
                    'pppoeUser' => fn($pq) => $pq->withoutGlobalScopes()->with('ipAllocation'),
                ]),
            ])
            ->orderByDesc('updated_at')
            ->paginate($perPage, ['*'], 'page', $page);

        $devices = $paginator->getCollection()->map(function (Onu $onu) {
            return $this->formatOnuDevice($onu);
        });

        $meta = [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'has_more' => $paginator->hasMorePages(),
        ];

        // Fallback: search ACSDevice table ONLY when not strictly requesting OLT-only source
        if ($page === 1 && $devices->isEmpty() && $sourceFilter !== 'olt') {
            $acsQuery = \App\Models\ACS\ACSDevice::withoutGlobalScopes()
                ->whereNull('acs_devices.deleted_at')
                ->with([
                    'olt' => fn($q) => $q->withoutGlobalScopes(),
                    'customerService' => fn($q) => $q->withoutGlobalScopes()->with([
                        'customer' => fn($cq) => $cq->withoutGlobalScopes(),
                    ]),
                ]);

            if (!empty($search)) {
                $acsQuery->where(function ($aq) use ($search, $candidates) {
                    foreach ($candidates as $cand) {
                        $aq->orWhere('serial_number', 'LIKE', "%{$cand}%")
                           ->orWhere('mac_address', 'LIKE', "%{$cand}%");
                    }
                    $aq->orWhere('model', 'LIKE', "%{$search}%");
                });
            }

            if ($effectiveResellerId || ($user && $user->hasRole('reseller'))) {
                $acsQuery->forReseller($user);
            }

            $acsMatches = $acsQuery->limit($perPage)
                ->get()
                ->map(function ($ad) {
                    $rx = $ad->signal !== null ? (float) $ad->signal : null;
                    $isOnline = (strtolower((string) $ad->status) === 'online')
                        && ($ad->last_inform ? abs(\Carbon\Carbon::parse($ad->last_inform)->diffInMinutes(now())) <= 120 : true);
                    $mfg = $ad->manufacturer
                        ?: (\App\Services\Network\CanonicalOnuDataService::resolveVendorFromSerial((string) $ad->serial_number) ?? 'ONT');
                    return [
                        'id' => $ad->id,
                        'data_source' => 'genieacs',
                        'serial_number' => $ad->serial_number,
                        'mac_address' => $ad->mac_address,
                        'ip_address' => $ad->ip_address,
                        'vendor' => $mfg,
                        'manufacturer' => $mfg,
                        'model' => $ad->model ?: ($ad->product_class ?: 'ONT'),
                        'product_class' => $ad->model ?: ($ad->product_class ?: 'ONT'),
                        'name' => $ad->model,
                        'code' => $ad->serial_number,
                        'status' => $isOnline ? 'online' : ($ad->status ?: 'offline'),
                        'status_label' => $isOnline ? 'ONLINE' : 'OFFLINE',
                        'management_status' => $isOnline ? 'ONLINE' : 'OFFLINE',
                        'is_online' => $isOnline,
                        'provision_status' => 'provisioned',
                        'rx_power' => $rx,
                        'rx_power_dbm' => $rx,
                        'tx_power_dbm' => null,
                        'optical_quality' => $rx !== null ? ($rx >= -23.0 ? 'Optimal' : ($rx < -26.0 ? 'Loss/Kritis' : 'Toleransi')) : 'Belum Diukur',
                        'wifi_ssid' => $ad->wifi_ssid ?: null,
                        'odp_id' => null,
                        'odp_code' => null,
                        'odp_name' => null,
                        'olt_id' => $ad->olt_id,
                        'olt_name' => $ad->olt?->name ?? 'OLT',
                        'olt_code' => $ad->olt?->code,
                        'pon_port_id' => null,
                        'pon_port_number' => null,
                        'customer_name' => $ad->customerService?->customer?->name,
                        'customer_code' => $ad->customerService?->customer?->code,
                        'last_seen_at' => $ad->last_inform ? $ad->last_inform->format('Y-m-d H:i:s') : null,
                    ];
                });

            if ($acsMatches->isNotEmpty()) {
                $devices = $acsMatches;
                $meta = [
                    'current_page' => 1,
                    'last_page' => 1,
                    'per_page' => $perPage,
                    'total' => $acsMatches->count(),
                    'has_more' => false,
                ];
            }
        }

        $payload = [
            'success' => true,
            'message' => 'Daftar perangkat berhasil dimuat.',
            'count' => $devices->count(),
            'meta' => $meta,
            'data' => $devices,
        ];

        \Illuminate\Support\Facades\Cache::put($cacheKey, $payload, 45);

        return response()->json($payload)
            ->header('Cache-Control', 'private, max-age=45')
            ->header('Vary', 'Authorization');
    }

    /**
     * Get device detail by Serial Number or ID.
     */
    public function showDevice(string $identifier): JsonResponse
    {
        $onu = Onu::withoutGlobalScopes()
            ->where(function ($q) use ($identifier) {
                $q->where('serial_number', $identifier)
                  ->orWhere('mac_address', $identifier)
                  ->orWhere('id', is_numeric($identifier) ? (int) $identifier : 0);
            })
            ->with(['odp'])
            ->first();

        if (!$onu) {
            return response()->json([
                'success' => false,
                'message' => "Perangkat dengan identifier '{$identifier}' tidak ditemukan.",
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $this->formatOnuDevice($onu, true),
        ]);
    }

    /**
     * Update ONU name / label.
     * PUT /api/mobile/network/devices/{id}/name
     */
    public function updateName(Request $request, string $id): JsonResponse
    {
        $request->validate([
            'name' => 'nullable|string|max:100',
            'customer_id' => 'nullable|integer',
        ]);

        $user = $request->user();
        $cleanIdentifier = trim(urldecode($id));
        $newName = trim((string) ($request->name ?? ''));
        $customerId = $request->has('customer_id') ? (int) $request->input('customer_id') : null;

        $query = Onu::query()->withoutGlobalScopes();
        if (is_numeric($cleanIdentifier)) {
            $query->where(function ($q) use ($cleanIdentifier) {
                $q->where('id', (int) $cleanIdentifier)
                  ->orWhere('serial_number', $cleanIdentifier)
                  ->orWhere('code', $cleanIdentifier);
            });
        } else {
            $upper = strtoupper($cleanIdentifier);
            $parts = explode('-', $upper);
            $shortSn = end($parts);
            $query->where(function ($q) use ($cleanIdentifier, $upper, $shortSn) {
                $q->where('serial_number', $cleanIdentifier)
                  ->orWhere('serial_number', $upper)
                  ->orWhere('serial_number', $shortSn)
                  ->orWhere('code', $cleanIdentifier)
                  ->orWhere('mac_address', $cleanIdentifier);
            });
        }

        $effectiveResellerId = $user ? $user->getEffectiveResellerId() : null;
        if ($effectiveResellerId || ($user && $user->hasRole('reseller'))) {
            $query->forReseller($user);
        } elseif ($user && !$user->isSuperAdmin() && !empty($user->branch_id)) {
            $query->where(function ($q) use ($user) {
                $q->where('branch_id', $user->branch_id)
                  ->orWhereNull('branch_id');
            });
        }

        $onu = $query->first();
        if ($onu) {
            $customerMsg = '';
            if ($customerId !== null) {
                if ($customerId > 0) {
                    $custQuery = \App\Models\CRM\Customer::withoutGlobalScopes();
                    if ($effectiveResellerId) {
                        $custQuery->where('reseller_id', $effectiveResellerId);
                    }
                    $customer = $custQuery->findOrFail($customerId);

                    // Lepaskan service yang sebelumnya tertaut pada ONU ini
                    \App\Models\Customer\CustomerService::withoutGlobalScopes()
                        ->where('onu_id', $onu->id)
                        ->update(['onu_id' => null]);

                    // Tautkan service pelanggan ini ke ONU
                    $cs = \App\Models\Customer\CustomerService::withoutGlobalScopes()
                        ->where('customer_id', $customer->id)
                        ->first();
                    if ($cs) {
                        $cs->onu_id = $onu->id;
                        $cs->save();
                    }

                    if (empty($newName) || $newName === 'Modem ONU' || $newName === 'ONT') {
                        $newName = $customer->name;
                    }
                    $customerMsg = " dan ditautkan ke {$customer->name}";
                } else {
                    // Lepas tautan pelanggan
                    \App\Models\Customer\CustomerService::withoutGlobalScopes()
                        ->where('onu_id', $onu->id)
                        ->update(['onu_id' => null]);
                    if (empty($newName)) {
                        $newName = 'Belum Terikat';
                    }
                    $customerMsg = ' (tautan pelanggan dilepas)';
                }
            }

            if (!empty($newName)) {
                $onu->update(['name' => $newName]);
            }

            // Sync with local ACS device if exists
            \App\Models\ACS\ACSDevice::withoutGlobalScopes()
                ->where('onu_id', $onu->id)
                ->orWhere('serial_number', $onu->serial_number)
                ->update(['model' => $newName]);

            $this->bumpNetworkCache('devices', 'topology');

            return response()->json([
                'success' => true,
                'message' => "Nama ONU berhasil diperbarui{$customerMsg}.",
                'data' => $this->formatOnuDevice($onu),
            ]);
        }

        // Fallback: check ACSDevice if not found in onus table
        $acsDevice = \App\Models\ACS\ACSDevice::withoutGlobalScopes()
            ->where(function ($q) use ($cleanIdentifier) {
                $upper = strtoupper($cleanIdentifier);
                $parts = explode('-', $upper);
                $shortSn = end($parts);
                $q->where('uuid', $cleanIdentifier)
                  ->orWhere('serial_number', $cleanIdentifier)
                  ->orWhere('serial_number', $upper)
                  ->orWhere('serial_number', $shortSn);
            })->first();

        if ($acsDevice) {
            $acsDevice->update(['model' => $newName]);
            $this->bumpNetworkCache('devices', 'topology');
            return response()->json([
                'success' => true,
                'message' => 'Nama perangkat ACS berhasil diperbarui.',
                'data' => [
                    'id' => $acsDevice->id,
                    'serial_number' => $acsDevice->serial_number,
                    'name' => $newName,
                    'model' => $newName,
                ],
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => 'Perangkat ONU tidak ditemukan atau di luar cakupan akses Anda.',
        ], 404);
    }

    /**
     * DELETE /api/mobile/network/devices/{id}
     */
    public function deleteDevice(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        $cleanIdentifier = trim(urldecode($id));

        $query = Onu::query()->withoutGlobalScopes()->with('olt');
        if (is_numeric($cleanIdentifier)) {
            $query->where(function ($q) use ($cleanIdentifier) {
                $q->where('id', (int) $cleanIdentifier)
                  ->orWhere('serial_number', $cleanIdentifier);
            });
        } else {
            $query->where('serial_number', $cleanIdentifier);
        }

        $effectiveResellerId = $user ? $user->getEffectiveResellerId() : null;
        if ($effectiveResellerId || ($user && $user->hasRole('reseller'))) {
            $query->forReseller($user);
        } elseif ($user && !$user->isSuperAdmin() && !empty($user->branch_id)) {
            $query->where(function ($q) use ($user) {
                $q->where('branch_id', $user->branch_id)
                  ->orWhereNull('branch_id');
            });
        }

        $onu = $query->first();
        if (!$onu) {
            return response()->json([
                'success' => false,
                'message' => 'Perangkat ONU tidak ditemukan atau di luar wewenang Anda.',
            ], 404);
        }

        $sn = $onu->serial_number ?: ('#' . $onu->id);
        $oltDeleted = false;

        if ($onu->olt && !empty($onu->olt->ip_address)) {
            try {
                // Eksekusi penghapusan di OLT dengan safeguard agar tidak blocking proses mobile
                $driver = app(\App\Services\Adapters\Provisioning\OltRegistry::class)->forOlt($onu->olt);
                $oltDeleted = $driver->deleteOnu($onu);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning("Mobile delete ONU {$sn} OLT error: " . $e->getMessage());
            }
        }

        // Hapus juga record di ACSDevice jika ada
        try {
            \App\Models\ACS\ACSDevice::withoutGlobalScopes()
                ->where(function ($q) use ($sn) {
                    $q->where('serial_number', $sn)->orWhere('mac_address', $sn);
                })->delete();
        } catch (\Throwable) {}

        $onu->delete();

        $this->bumpNetworkCache('devices', 'topology');

        $msg = "ONU {$sn} berhasil dihapus.";
        if ($oltDeleted) {
            $msg .= ' Registrasi di perangkat OLT fisik juga berhasil dihapus.';
        }

        return response()->json([
            'success' => true,
            'message' => $msg,
        ]);
    }

    /**
     * Search and list ODPs (Optical Distribution Points).
     * Supports GPS radius proximity calculation when lat/lng are supplied.
     */
    public function odps(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = Odp::withoutGlobalScope(\App\Traits\HasBranchScope::class)->whereNull('deleted_at');

        if (!empty($user->branch_id)) {
            $query->where(function ($q) use ($user) {
                $q->where('branch_id', $user->branch_id)
                  ->orWhereNull('branch_id');
            });
        }

        // Search text
        if ($search = trim((string) $request->input('q', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('code', 'LIKE', "%{$search}%")
                  ->orWhere('name', 'LIKE', "%{$search}%")
                  ->orWhere('address', 'LIKE', "%{$search}%");
            });
        }

        // Optional status filter
        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        $lat = $request->input('latitude');
        $lng = $request->input('longitude');

        $odps = $query->orderBy('name')
            ->limit(60)
            ->get()
            ->map(function (Odp $odp) use ($lat, $lng) {
                $totalPorts = (int) ($odp->port_count ?: 8);
                $usedPorts = (int) ($odp->used_port_count ?: 0);
                $available = max(0, $totalPorts - $usedPorts);

                $distanceMeters = null;
                if (is_numeric($lat) && is_numeric($lng) && !empty($odp->latitude) && !empty($odp->longitude)) {
                    $distanceMeters = $this->calculateDistanceMeters(
                        (float) $lat, (float) $lng,
                        (float) $odp->latitude, (float) $odp->longitude
                    );
                }

                return [
                    'id' => $odp->id,
                    'code' => $odp->code,
                    'name' => $odp->name ?: $odp->code,
                    'address' => $odp->address ?: 'Lokasi ODP',
                    'latitude' => $odp->latitude ? (float) $odp->latitude : null,
                    'longitude' => $odp->longitude ? (float) $odp->longitude : null,
                    'port_count' => $totalPorts,
                    'used_port_count' => $usedPorts,
                    'available_ports' => $available,
                    'status' => $odp->status ?: 'active',
                    'distance_meters' => $distanceMeters !== null ? round($distanceMeters) : null,
                    'is_full' => $available <= 0,
                ];
            });

        // If coordinates provided, sort by nearest distance
        if (is_numeric($lat) && is_numeric($lng)) {
            $odps = $odps->sortBy(function ($item) {
                return $item['distance_meters'] ?? PHP_INT_MAX;
            })->values();
        }

        return response()->json([
            'success' => true,
            'message' => 'Daftar ODP berhasil dimuat.',
            'count' => $odps->count(),
            'data' => $odps,
        ]);
    }

    /**
     * List network vendors (used for ONT/ONU vendor selection, parity with web wizard).
     */
    public function vendors(Request $request): JsonResponse
    {
        $query = Vendor::withoutGlobalScopes()->whereNull('deleted_at');

        if ($search = trim((string) $request->input('q', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'LIKE', "%{$search}%")
                  ->orWhere('code', 'LIKE', "%{$search}%");
            });
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        $vendors = $query->orderBy('name')
            ->get()
            ->map(function (Vendor $vendor) {
                return [
                    'id' => $vendor->id,
                    'code' => $vendor->code,
                    'name' => $vendor->name ?: $vendor->code,
                    'status' => $vendor->status ?: 'active',
                ];
            });

        return response()->json([
            'success' => true,
            'message' => 'Daftar vendor berhasil dimuat.',
            'count' => $vendors->count(),
            'data' => $vendors,
        ]);
    }

    /**
     * Pair and provision an ONT/ONU to a Work Order / Customer.
     */
    public function provisionOnt(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'serial_number' => 'required|string|min:4|max:50',
            'mac_address' => 'nullable|string|max:30',
            'model' => 'nullable|string|max:50',
            'onu_vendor_id' => 'nullable|integer|exists:vendors,id',
            'work_order_id' => 'nullable|integer',
            'customer_id' => 'nullable|integer',
            'customer_name' => 'nullable|string|max:150',
            'customer_phone' => 'nullable|string|max:50',
            'customer_address' => 'nullable|string|max:255',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'service_profile_id' => 'nullable|integer',
            'odp_id' => 'nullable|integer',
            'odp_port' => 'nullable|integer|min:1|max:64',
            'olt_id' => 'nullable|integer',
            'pon_port' => 'nullable|integer|min:1|max:64',
            'wifi_security_mode' => 'nullable|string|in:wpa2,open,wpa_mixed,wpa3',
            'wifi_ssid' => 'nullable|string|max:32',
            'wifi_password' => 'nullable|string|max:64',
            'pppoe_username' => 'nullable|string|max:100',
            'pppoe_password' => 'nullable|string|max:100',
            'optical_power' => 'nullable|numeric',
            'dropcore_meters' => 'nullable|numeric|min:0',
            'fast_connector_qty' => 'nullable|integer|min:0',
            'enable_tr069_iphost' => 'nullable|boolean',
            'tr069_mode' => 'nullable|string|in:dhcp,static',
            'tr069_vlan' => 'nullable|integer|min:1|max:4094',
            'tr069_static_ip' => 'nullable|ip',
            'tr069_netmask' => 'nullable|string',
            'tr069_gateway' => 'nullable|ip',
            'tr069_acs_url' => 'nullable|string',
            'transaction_id' => 'nullable|string|max:100',
        ]);

        $user = $request->user();
        $isAdmin = $user && ($user->isSuperAdmin() || $user->hasRole(['administrator', 'superadmin', 'admin', 'manager', 'dispatcher']));

        // Validasi Otorisasi Paket Gratis (0 Rupiah): Hanya Administrator yang diizinkan memilih Paket Gratis
        if (!empty($validated['service_profile_id'])) {
            $checkProfile = \App\Models\ISP\ServiceProfile::withoutGlobalScopes()->find((int) $validated['service_profile_id']);
            if ($checkProfile && $checkProfile->isFreePackage() && (!$user || !$user->isSuperAdmin())) {
                return response()->json([
                    'success' => false,
                    'message' => 'Aktivasi ditolak: Hanya Administrator yang memiliki izin untuk memilih Paket Gratis (0 Rupiah).',
                ], 403);
            }
        }

        // Kebijakan Keamanan Jaringan & Anti-Perangkat Liar (Parity 100% dengan Web Installation Wizard)
        // Teknisi lapangan WAJIB memiliki penugasan Work Order / SPK PSB yang sah sebelum mengaktivasi ONT.
        // Reseller yang memasang mandiri diizinkan untuk pelanggan binaannya tanpa mewajibkan SPK internal teknisi.
        $workOrderId = $validated['work_order_id'] ?? null;
        $customerId = $validated['customer_id'] ?? null;
        $isReseller = $user && $user->isReseller();

        if ($isReseller) {
            $effectiveResellerId = $user->getEffectiveResellerId();
            if ($customerId) {
                $checkCust = Customer::withoutGlobalScopes()->find((int) $customerId);
                if ($checkCust && $checkCust->reseller_id && (int) $checkCust->reseller_id !== (int) $effectiveResellerId) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Aktivasi ditolak: Pelanggan ini bukan bagian dari pelanggan binaan/reseller Anda.',
                    ], 403);
                }
            }
        } elseif (!$isAdmin && empty($workOrderId)) {
            return response()->json([
                'success' => false,
                'message' => 'Aktivasi Pasang ONT ditolak: Teknisi lapangan wajib mengaitkan pemasangan dengan Surat Perintah Kerja (SPK) atau Tiket PSB resmi yang sah.',
            ], 422);
        }

        if (!empty($workOrderId)) {
            $targetWo = WorkOrder::withoutGlobalScopes()->find($workOrderId);
            if (!$targetWo) {
                return response()->json([
                    'success' => false,
                    'message' => "Surat Perintah Kerja (SPK) #{$workOrderId} tidak ditemukan di sistem.",
                ], 404);
            }

            // Validasi penugasan teknisi
            if (!$isAdmin && $targetWo->assigned_to && $targetWo->assigned_to !== $user->id) {
                return response()->json([
                    'success' => false,
                    'message' => "Surat Perintah Kerja (SPK) #{$workOrderId} tidak ditugaskan kepada Anda.",
                ], 403);
            }

            // Validasi branch isolation teknisi
            if (!$isAdmin && $user && $user->branch_id && $targetWo->branch_id && (int) $user->branch_id !== (int) $targetWo->branch_id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Aktivasi ditolak: Anda tidak memiliki wewenang untuk menyelesaikan SPK di luar cabang kantor Anda (Branch Isolation).',
                ], 403);
            }

            // Pastikan status SPK belum selesai atau dibatalkan
            if (in_array(strtolower((string) $targetWo->status), ['completed', 'closed', 'cancelled'])) {
                return response()->json([
                    'success' => false,
                    'message' => "SPK #{$workOrderId} sudah berstatus {$targetWo->status} dan tidak dapat digunakan untuk pemasangan baru.",
                ], 422);
            }
        }

        // Validasi branch isolation pelanggan
        if (!$isAdmin && $user && $user->branch_id && !empty($customerId)) {
            $checkCust = Customer::withoutGlobalScopes()->find((int) $customerId);
            if ($checkCust && $checkCust->branch_id && (int) $user->branch_id !== (int) $checkCust->branch_id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Aktivasi ditolak: Pelanggan berada di luar cabang kantor Anda (Branch Isolation).',
                ], 403);
            }
        }

        // Validasi branch isolation ODP dan OLT
        if (!$isAdmin && $user && $user->branch_id) {
            if (!empty($validated['odp_id'])) {
                $checkOdp = \App\Models\ISP\Odp::withoutGlobalScopes()->find((int) $validated['odp_id']);
                if ($checkOdp && $checkOdp->branch_id && (int) $user->branch_id !== (int) $checkOdp->branch_id) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Aktivasi ditolak: ODP berada di luar cabang kantor Anda (Branch Isolation).',
                    ], 403);
                }
            }
            if (!empty($validated['olt_id'])) {
                $checkOlt = \App\Models\ISP\Olt::withoutGlobalScopes()->find((int) $validated['olt_id']);
                if ($checkOlt && $checkOlt->branch_id && (int) $user->branch_id !== (int) $checkOlt->branch_id) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Aktivasi ditolak: OLT berada di luar cabang kantor Anda (Branch Isolation).',
                    ], 403);
                }
            }
        }

        $sn = strtoupper(trim($validated['serial_number']));
        $wifiSecMode = $validated['wifi_security_mode'] ?? 'wpa2';

        if ($wifiSecMode !== 'open' && !empty($validated['wifi_password']) && strlen($validated['wifi_password']) < 8) {
            return response()->json([
                'success' => false,
                'message' => 'Password Wi-Fi minimal 8 karakter untuk mode keamanan WPA2/Mixed.',
            ], 422);
        }

        $txId = !empty($validated['transaction_id'])
            ? trim((string) $validated['transaction_id'])
            : ('PROV-' . ($workOrderId ?: 'DIRECT') . '-' . $sn . '-' . date('YmdHis'));

        // Idempotency check: jika transaction_id sudah pernah sukses tercatat pada OnuHistory, kembalikan hasil sebelumnya
        if (\Illuminate\Support\Facades\Schema::hasTable('onu_histories')) {
            $existingHistory = \App\Models\ISP\OnuHistory::withoutGlobalScopes()
                ->where('transaction_id', $txId)
                ->first();
            if ($existingHistory && !empty($existingHistory->payload)) {
                $replayData = is_array($existingHistory->payload) ? $existingHistory->payload : json_decode($existingHistory->payload, true);
                return response()->json(array_merge($replayData, [
                    'idempotent_replay' => true,
                    'message' => "ONT SN {$sn} sudah pernah diprovisioning sebelumnya (Idempotent Replay).",
                ]));
            }
        }

        // Validasi ketersediaan stok fisik / custody teknisi sebelum provisioning dimulai
        if (!$isAdmin && $user && ($user->isTechnician() || $user->hasRole('technician') || $user->hasRole('teknisi'))) {
            $hasCustody = false;
            $itemSerial = \App\Models\Inventory\ItemSerial::where('serial_number', $sn)->first();
            if ($itemSerial) {
                $hasCustody = \App\Models\Inventory\InventoryCustody::where('item_serial_id', $itemSerial->id)
                    ->where('holder_id', $user->id)
                    ->where('status', 'in_custody')
                    ->exists();
            }
            if (!$hasCustody) {
                $hasCustody = \App\Models\Inventory\InventoryCustody::where('holder_id', $user->id)
                    ->where('status', 'in_custody')
                    ->whereHas('item', function ($q) {
                        $q->where('name', 'like', '%ONU%')
                          ->orWhere('name', 'like', '%ONT%')
                          ->orWhere('name', 'like', '%Modem%')
                          ->orWhere('sku', 'like', '%ONU%')
                          ->orWhere('sku', 'like', '%ONT%');
                    })
                    ->whereRaw('(quantity - used_quantity - returned_quantity) >= 1')
                    ->exists();
            }

            if (!$hasCustody) {
                return response()->json([
                    'success' => false,
                    'message' => "Aktivasi PSB ditolak: Perangkat ONT [{$sn}] tidak ditemukan dalam custody/bagasi aktif Anda. Ambil material terlebih dahulu dari gudang sebelum melakukan aktivasi.",
                ], 422);
            }
        }

        // Konteks I/O eksternal (OLT/TR-069) diisi di dalam transaksi lalu dieksekusi
        // setelah transaksi commit, agar row lock ONU tidak tertahan selama panggilan jaringan.
        $provisioningContext = null;
        $responseData = null;

        try {
            $responseData = DB::transaction(function () use ($validated, $user, $sn, $wifiSecMode, $txId, &$provisioningContext) {
                // Pre-check: cegah duplikasi ONT serial number yang sedang aktif terpasang pada pelanggan lain
                $targetCustomerId = $validated['customer_id'] ?? null;
                if (!$targetCustomerId && !empty($validated['work_order_id'])) {
                    $checkWo = WorkOrder::withoutGlobalScopes()->find($validated['work_order_id']);
                    $targetCustomerId = $checkWo?->customer_id;
                }

                // 1. Find or create ONU record
                $onu = Onu::withoutGlobalScopes()->where('serial_number', $sn)->lockForUpdate()->first();

                if ($onu) {
                    $existingActiveCs = CustomerService::withoutGlobalScopes()
                        ->where('onu_id', $onu->id)
                        ->where('status', 'active')
                        ->first();
                    if ($existingActiveCs && (!$targetCustomerId || (int) $existingActiveCs->customer_id !== (int) $targetCustomerId)) {
                        $otherCust = Customer::withoutGlobalScopes()->find($existingActiveCs->customer_id);
                        $otherName = $otherCust ? $otherCust->name : "ID #{$existingActiveCs->customer_id}";
                        throw new \InvalidArgumentException("Aktivasi PSB ditolak: Serial number ONU [{$sn}] sedang aktif digunakan oleh pelanggan lain ({$otherName}). Lakukan Swap ONT atau periksa kembali serial number.");
                    }
                }

                $existingSerial = \App\Models\Inventory\ItemSerial::where('serial_number', $sn)->first();
                if ($existingSerial && $existingSerial->status === 'installed' && $existingSerial->customer_id && (!$targetCustomerId || (int) $existingSerial->customer_id !== (int) $targetCustomerId)) {
                    $otherCust = Customer::withoutGlobalScopes()->find($existingSerial->customer_id);
                    $otherName = $otherCust ? $otherCust->name : "ID #{$existingSerial->customer_id}";
                    throw new \InvalidArgumentException("Aktivasi PSB ditolak: Serial number ONU [{$sn}] sudah berstatus 'installed' pada pelanggan lain ({$otherName}).");
                }

                if (!$onu) {
                    $onu = new Onu();
                    $onu->serial_number = $sn;
                    $onu->code = 'ONU-' . substr(preg_replace('/[^A-Z0-9]/', '', $sn), -6);
                    $onu->name = ($validated['model'] ?? 'ONT') . ' ' . substr($sn, -6);
                }

            // Update attributes
            if (!empty($validated['mac_address'])) {
                $onu->mac_address = strtoupper(trim($validated['mac_address']));
            }
            if (!empty($validated['model'])) {
                $onu->model = trim($validated['model']);
            }
            if (!empty($validated['onu_vendor_id'])) {
                $onu->vendor_id = (int) $validated['onu_vendor_id'];
            }
            if (!empty($validated['odp_id'])) {
                $onu->odp_id = (int) $validated['odp_id'];
            }
            if (!empty($validated['wifi_ssid'])) {
                $onu->wifi_ssid = trim($validated['wifi_ssid']);
            }
            if ($wifiSecMode === 'open') {
                $onu->wifi_password = null;
            } elseif (!empty($validated['wifi_password'])) {
                $onu->wifi_password = trim($validated['wifi_password']);
            }
            if (!empty($validated['olt_id'])) {
                $onu->olt_id = (int) $validated['olt_id'];
            }
            if (!empty($validated['pon_port'])) {
                $onu->pon_port_id = (int) $validated['pon_port'];
            }
            if (isset($validated['optical_power']) && $validated['optical_power'] !== null && $validated['optical_power'] !== '') {
                $onu->rx_power_dbm = (float) $validated['optical_power'];
            }

            $onu->branch_id = $user->branch_id ?? $onu->branch_id;
            $onu->created_by = $onu->created_by ?? $user->id;
            $onu->status = 'active';
            $onu->condition = 'good';
            $onu->audit_status = 'audited';
            $onu->operational_status = (isset($validated['optical_power']) && $validated['optical_power'] !== null && $validated['optical_power'] !== '') ? 'online' : 'unknown';
            $onu->provision_status = 'provisioned';
            $onu->provisioned_at = now();
            $onu->updated_by = $user->id;
            $onu->save();

            // 2. If ODP assigned, update ODP used ports
            $odpInfo = null;
            if (!empty($validated['odp_id'])) {
                $odp = Odp::withoutGlobalScopes()->find($validated['odp_id']);
                if ($odp) {
                    $activeOnusCount = Onu::withoutGlobalScopes()->where('odp_id', $odp->id)->count();
                    $odp->used_port_count = max($odp->used_port_count, $activeOnusCount);
                    $odp->save();

                    $odpInfo = [
                        'id' => $odp->id,
                        'code' => $odp->code,
                        'name' => $odp->name,
                        'port' => $validated['odp_port'] ?? null,
                    ];
                }
            }

            // 3. If Work Order is referenced
            $workOrderInfo = null;
            $customerId = $validated['customer_id'] ?? null;
            $wo = null;

            if (!empty($validated['work_order_id'])) {
                $wo = WorkOrder::withoutGlobalScopes()->find($validated['work_order_id']);
                if ($wo) {
                    if (!$customerId && $wo->customer_id) {
                        $customerId = $wo->customer_id;
                    }

                    $prevNotes = $wo->notes ? $wo->notes . "\n" : '';
                    $odpDesc = $odpInfo ? " di ODP {$odpInfo['code']}" : '';
                    $wo->notes = $prevNotes . "ONT [{$sn}]{$odpDesc} dipasangkan oleh {$user->name} pada " . now()->format('d/m/Y H:i');

                    $materialsUsed = [];
                    if (!empty($validated['dropcore_meters'])) {
                        $materialsUsed[] = "Dropcore: {$validated['dropcore_meters']}m";
                    }
                    if (!empty($validated['fast_connector_qty'])) {
                        $materialsUsed[] = "Fast Connector: {$validated['fast_connector_qty']} pcs";
                    }
                    if (!empty($materialsUsed)) {
                        $wo->notes .= "\nPenggunaan Material: " . implode(', ', $materialsUsed);
                    }

                    if (isset($validated['optical_power']) && $validated['optical_power'] !== null) {
                        $wo->optical_rx_power = (float) $validated['optical_power'];
                    }
                    $wo->save();

                    $workOrderInfo = [
                        'id' => $wo->id,
                        'title' => $wo->title,
                        'status' => $wo->status,
                    ];
                }
            }

            // Catat pemakaian material kabel dropcore & fast connector pada tabel operasional
            if ((!empty($validated['dropcore_meters']) || !empty($validated['fast_connector_qty'])) && \Illuminate\Support\Facades\Schema::hasTable('support_maintenance_materials')) {
                try {
                    if (!empty($validated['dropcore_meters']) && (int)$validated['dropcore_meters'] > 0) {
                        $dc = \DB::table('support_maintenance_materials')->where('name', 'like', '%Dropcore%')->first();
                        if ($dc) {
                            \DB::table('support_maintenance_materials')->where('id', $dc->id)->decrement('stock', (int) $validated['dropcore_meters']);
                        }
                        \DB::table('support_maintenance_usages')->insert([
                            'material_id' => $dc?->id,
                            'material_name' => $dc?->name ?? 'Kabel Dropcore Optik 1 Core',
                            'quantity' => (int) $validated['dropcore_meters'],
                            'unit' => 'meter',
                            'technician_id' => $user->id,
                            'technician_name' => $user->name,
                            'used_date' => now()->toDateString(),
                            'notes' => 'PSB SPK #' . ($wo->id ?? '-') . ' oleh ' . $user->name,
                            'created_by' => $user->id,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                    if (!empty($validated['fast_connector_qty']) && (int)$validated['fast_connector_qty'] > 0) {
                        $fc = \DB::table('support_maintenance_materials')->where('name', 'like', '%Fast Connector%')->first();
                        if ($fc) {
                            \DB::table('support_maintenance_materials')->where('id', $fc->id)->decrement('stock', (int) $validated['fast_connector_qty']);
                        }
                        \DB::table('support_maintenance_usages')->insert([
                            'material_id' => $fc?->id,
                            'material_name' => $fc?->name ?? 'Fast Connector SC/UPC',
                            'quantity' => (int) $validated['fast_connector_qty'],
                            'unit' => 'pcs',
                            'technician_id' => $user->id,
                            'technician_name' => $user->name,
                            'used_date' => now()->toDateString(),
                            'notes' => 'PSB SPK #' . ($wo->id ?? '-') . ' oleh ' . $user->name,
                            'created_by' => $user->id,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                } catch (\Throwable $me) {
                    \Log::warning("[provisionOnt] Gagal catat pemakaian material: " . $me->getMessage());
                }
            }

            // 4. Link atau Buat Pelanggan Baru (Customer) & CustomerService
            $credUser = !empty($validated['pppoe_username']) 
                ? trim($validated['pppoe_username']) 
                : ('onu_' . strtolower(substr($sn, -6)));
            $credPass = !empty($validated['pppoe_password']) 
                ? trim($validated['pppoe_password']) 
                : $credUser;

            $customerInfo = null;
            $customer = null;

            if ($customerId) {
                $customer = Customer::withoutGlobalScopes()->find($customerId);
                if (!$customer) {
                    $userCustomer = \App\Models\User::withoutGlobalScopes()->find($customerId);
                    if ($userCustomer) {
                        $customer = Customer::withoutGlobalScopes()->where('user_id', $userCustomer->id)
                            ->orWhere('email', $userCustomer->email)
                            ->first();
                        if (!$customer) {
                            $customer = Customer::create([
                                'uuid' => (string) Str::uuid(),
                                'user_id' => $userCustomer->id,
                                'code' => \App\Services\CRM\CustomerCodeGenerator::generate(),
                                'name' => $userCustomer->name,
                                'email' => $userCustomer->email,
                                'phone' => $userCustomer->phone ?? $userCustomer->whatsapp ?? ('08' . str_pad((string) rand(100000000, 999999999), 10, '0', STR_PAD_RIGHT)),
                                'address' => $userCustomer->address,
                                'status' => 'active',
                                'branch_id' => $userCustomer->branch_id ?? $user->branch_id,
                                'reseller_id' => $userCustomer->reseller_id ?? $user->getEffectiveResellerId(),
                                'created_by' => $user->id,
                            ]);
                        }
                    }
                }
            }

            // Jika Customer belum ada (misal SPK dibuat untuk calon pelanggan/lead baru), auto-create Customer
            if (!$customer) {
                $sanitized = \App\Services\Support\CustomerFieldSanitizer::sanitize(
                    name: $validated['customer_name'] ?? ($wo ? $wo->title : null),
                    phone: $validated['customer_phone'] ?? null,
                    address: $validated['customer_address'] ?? null,
                    notesOrDesc: ($wo ? ($wo->title . ' ' . $wo->description . ' ' . $wo->notes) : null),
                    latitude: isset($validated['latitude']) ? (float)$validated['latitude'] : ($wo?->latitude),
                    longitude: isset($validated['longitude']) ? (float)$validated['longitude'] : ($wo?->longitude)
                );

                $candName = $sanitized['name'];
                $candPhone = $sanitized['phone'];
                $candAddress = $sanitized['address'] !== 'Alamat belum tercatat' ? $sanitized['address'] : 'Alamat pemasangan lapangan';
                $lat = $sanitized['latitude'];
                $lng = $sanitized['longitude'];

                // Cek apakah sudah pernah terdaftar berdasarkan nomor telepon (hindari penggabungan hanya berdasar nama)
                if (!empty($candPhone)) {
                    [$cleanCandPhone, $candP0, $candP62] = \App\Services\CRM\CustomerValidationService::normalizePhone($candPhone);
                    if (!empty($cleanCandPhone)) {
                        $customer = Customer::withoutGlobalScopes()
                            ->where(function ($q) use ($candPhone, $candP0, $candP62) {
                                $q->where('phone', $candPhone)
                                    ->orWhere('phone', $candP0)
                                    ->orWhere('phone', $candP62);
                            })
                            ->first();
                    }
                }

                // Jika benar-benar pelanggan baru, create ke tabel customers
                if (!$customer && (!empty($candName) || !empty($candPhone) || $wo)) {
                    try {
                        $customerCode = \App\Services\CRM\CustomerCodeGenerator::generate();
                        $customer = Customer::create([
                            'code' => $customerCode,
                            'name' => $candName ?: ('Pelanggan ' . substr($sn, -6)),
                            'phone' => $candPhone ?: ('08' . str_pad((string) rand(100000000, 999999999), 10, '0', STR_PAD_RIGHT)),
                            'address' => $candAddress,
                            'latitude' => $lat,
                            'longitude' => $lng,
                            'status' => 'active',
                            'branch_id' => $user->branch_id,
                            'reseller_id' => $wo->reseller_id ?? $user->getEffectiveResellerId(),
                            'created_by' => $user->id,
                        ]);

                        if ($customer && !empty($candPhone)) {
                            app(\App\Services\CustomerPortal\CustomerCredentialService::class)->provisionAndNotify($customer, [
                                'portal_only' => true,
                            ], sync: false);
                        }
                    } catch (\Throwable $ce) {
                        \Log::warning("[provisionOnt] Gagal auto-create Customer baru: " . $ce->getMessage());
                    }
                }
            }

            if ($customer) {
                $customerId = $customer->id;

                // Tautkan kembali Customer ID ke Work Order jika sebelumnya kosong
                if ($wo && empty($wo->customer_id)) {
                    $wo->customer_id = $customer->id;
                    $wo->save();
                }

                // Perbarui kontak/alamat jika teknisi melakukan update di lapangan
                $customerContactUpdates = [];
                $cleanInputPhone = \App\Services\Support\CustomerFieldSanitizer::cleanPhone($validated['customer_phone'] ?? null);
                if ($cleanInputPhone && $customer->phone !== $cleanInputPhone) {
                    $customerContactUpdates['phone'] = $cleanInputPhone;
                }
                $cleanInputAddr = \App\Services\Support\CustomerFieldSanitizer::cleanAddress($validated['customer_address'] ?? null);
                if ($cleanInputAddr && $customer->address !== $cleanInputAddr) {
                    $customerContactUpdates['address'] = $cleanInputAddr;
                }
                if (isset($validated['latitude']) && (float)$validated['latitude'] != (float)$customer->latitude) {
                    $customerContactUpdates['latitude'] = (float)$validated['latitude'];
                }
                if (isset($validated['longitude']) && (float)$validated['longitude'] != (float)$customer->longitude) {
                    $customerContactUpdates['longitude'] = (float)$validated['longitude'];
                }
                if (!empty($customerContactUpdates)) {
                    $customer->update($customerContactUpdates);
                }

                $customerInfo = [
                    'id' => $customer->id,
                    'name' => $customer->name,
                    'code' => $customer->code ?? $customer->customer_code ?? null,
                ];

                // Cari atau buat CustomerService
                $cs = CustomerService::withoutGlobalScopes()
                    ->where('customer_id', $customerId)
                    ->first();

                $targetProfileId = null;
                if (!empty($validated['service_profile_id'])) {
                    $spCheck = \App\Models\ISP\ServiceProfile::withoutGlobalScopes()->find($validated['service_profile_id']);
                    if (!$spCheck) {
                        throw new \InvalidArgumentException("Aktivasi gagal: Paket Layanan ID '{$validated['service_profile_id']}' tidak ditemukan.");
                    }
                    if (!$spCheck->is_active) {
                        throw new \InvalidArgumentException("Aktivasi gagal: Paket Layanan '{$spCheck->name}' berstatus nonaktif.");
                    }
                    if (!empty($spCheck->branch_id) && $user->branch_id && (int) $spCheck->branch_id !== (int) $user->branch_id) {
                        throw new \InvalidArgumentException("Aktivasi gagal: Paket Layanan '{$spCheck->name}' hanya berlaku untuk cabang ID #{$spCheck->branch_id}.");
                    }
                    $targetProfileId = $spCheck->id;
                } else {
                    $spQuery = \App\Models\ISP\ServiceProfile::withoutGlobalScopes()->active();
                    if ($user->branch_id) {
                        $spQuery->where(function ($q) use ($user) {
                            $q->whereNull('branch_id')->orWhere('branch_id', $user->branch_id);
                        });
                    }
                    $targetProfileId = (clone $spQuery)->whereIn('service_type', ['pppoe', 'PPPoE', 'ftth', 'FTTH', 'kombinasi', 'Kombinasi'])->value('id')
                        ?? $spQuery->value('id')
                        ?? \App\Models\ISP\ServiceProfile::withoutGlobalScopes()->value('id');

                    if (!$targetProfileId && \Illuminate\Support\Facades\Schema::hasTable('service_profiles')) {
                        try {
                            $spType = \App\Models\ISP\ServiceProfileType::firstOrCreate(
                                ['code' => 'DEFAULT'],
                                ['name' => 'Default Service Profile Type', 'status' => 'active']
                            );
                            $defSp = \App\Models\ISP\ServiceProfile::withoutGlobalScopes()->create([
                                'service_profile_type_id' => $spType->id,
                                'name' => 'Paket Internet Standar',
                                'code' => 'DEFAULT-INET',
                                'service_type' => 'pppoe',
                                'download_speed' => 10240,
                                'upload_speed' => 10240,
                                'price' => 0,
                                'status' => 'active',
                                'branch_id' => $customer->branch_id ?? $user->branch_id,
                            ]);
                            $targetProfileId = $defSp->id;
                        } catch (\Throwable $spe) {
                            \Log::warning("[provisionOnt] Gagal fallback auto-create ServiceProfile: " . $spe->getMessage());
                        }
                    }
                }

                $targetCs = null;
                if ($cs) {
                    $cs->onu_id = $onu->id;
                    $cs->tr069_status = 'provisioned';
                    $cs->status = 'active';
                    $cs->service_profile_id = $targetProfileId ?: $cs->service_profile_id;
                    if (!empty($validated['pppoe_username'])) {
                        $cs->username = trim($validated['pppoe_username']);
                    }
                    if (!empty($validated['pppoe_password'])) {
                        $cs->password = bcrypt(trim($validated['pppoe_password']));
                    }
                    if (empty($cs->branch_id)) {
                        $cs->branch_id = $customer->branch_id ?? $user->branch_id;
                    }
                    if (empty($cs->reseller_id)) {
                        $cs->reseller_id = $customer->reseller_id ?? $user->getEffectiveResellerId();
                    }
                    $cs->save();
                    $targetCs = $cs;
                } else {
                    $contractId = null;
                    try {
                        // Pastikan ada contract_id yang valid
                        $contractId = \DB::table('contracts')->where('customer_id', $customerId)->value('id');
                        if (!$contractId && \Illuminate\Support\Facades\Schema::hasTable('contracts')) {
                            $contractId = \DB::table('contracts')->insertGetId([
                                'uuid' => (string) Str::uuid(),
                                'customer_id' => $customerId,
                                'contract_number' => 'CTR-' . date('Ymd') . '-' . substr(strtoupper(md5(uniqid())), 0, 4),
                                'start_date' => now(),
                                'status' => 'active',
                                'created_by' => $user->id,
                                'created_at' => now(),
                                'updated_at' => now(),
                            ]);
                        }
                    } catch (\Throwable $ce) {
                        \Log::warning("[provisionOnt] Gagal create Contract: " . $ce->getMessage());
                    }

                    try {

                        $catalogServiceId = \DB::table('services')->value('id');
                        if (!$catalogServiceId && \Illuminate\Support\Facades\Schema::hasTable('services')) {
                            $catalogId = \DB::table('service_catalogs')->value('id');
                            if (!$catalogId && \Illuminate\Support\Facades\Schema::hasTable('service_catalogs')) {
                                $catalogId = \DB::table('service_catalogs')->insertGetId([
                                    'uuid' => (string) Str::uuid(),
                                    'name' => 'Default Catalog',
                                    'is_active' => true,
                                    'created_at' => now(),
                                    'updated_at' => now(),
                                ]);
                            }

                            $catalogServiceId = \DB::table('services')->insertGetId([
                                'uuid' => (string) Str::uuid(),
                                'service_catalog_id' => $catalogId ?: 1,
                                'name' => 'Default Internet Service',
                                'type' => 'pppoe',
                                'price' => 0,
                                'is_active' => true,
                                'created_at' => now(),
                                'updated_at' => now(),
                            ]);
                        }

                        $newCs = new CustomerService();
                        $newCs->customer_id = $customerId;
                        $newCs->uuid = (string) Str::uuid();
                        $newCs->status = 'active';
                        $newCs->branch_id = $customer->branch_id ?? $user->branch_id;
                        $newCs->reseller_id = $customer->reseller_id ?? $user->getEffectiveResellerId();
                        $newCs->onu_id = $onu->id;
                        $newCs->tr069_status = 'provisioned';
                        $newCs->service_profile_id = $targetProfileId;
                        $newCs->username = !empty($validated['pppoe_username']) ? trim($validated['pppoe_username']) : ('onu_' . strtolower(substr($sn, -6)));
                        $newCs->password = !empty($validated['pppoe_password']) ? bcrypt(trim($validated['pppoe_password'])) : bcrypt(Str::random(12));
                        $newCs->contract_id = $contractId ?: 1;
                        $newCs->service_id = $catalogServiceId ?: 1;
                        $newCs->save();
                        $targetCs = $newCs;
                    } catch (\Throwable $e) {
                        \Log::error("[provisionOnt] Gagal create CustomerService: " . $e->getMessage());
                    }
                }

                // Sinkronkan ke tabel akun otentikasi (PPPoE User atau Hotspot User) agar muncul di modul jaringan
                if ($targetCs) {
                    $serviceProfile = null;
                    if (!empty($targetCs->service_profile_id)) {
                        $serviceProfile = \App\Models\ISP\ServiceProfile::withoutGlobalScopes()->find($targetCs->service_profile_id);
                    }
                    if (!$serviceProfile) {
                        $serviceProfile = \App\Models\ISP\ServiceProfile::withoutGlobalScopes()->first();
                    }
                    if (!$serviceProfile && \Illuminate\Support\Facades\Schema::hasTable('service_profiles')) {
                        try {
                            $spType = \App\Models\ISP\ServiceProfileType::firstOrCreate(
                                ['code' => 'DEFAULT'],
                                ['name' => 'Default Service Profile Type', 'status' => 'active']
                            );
                            $serviceProfile = \App\Models\ISP\ServiceProfile::withoutGlobalScopes()->create([
                                'service_profile_type_id' => $spType->id,
                                'name' => 'Paket Internet Standar',
                                'code' => 'DEFAULT-INET',
                                'service_type' => 'pppoe',
                                'download_speed' => 10240,
                                'upload_speed' => 10240,
                                'price' => 0,
                                'status' => 'active',
                                'branch_id' => $customer->branch_id ?? $user->branch_id,
                            ]);
                        } catch (\Throwable $spe) {
                            \Log::warning("[provisionOnt] Gagal fallback auto-create ServiceProfile: " . $spe->getMessage());
                        }
                    }

                    $serviceType = strtolower($serviceProfile?->service_type ?? 'pppoe');
                    $effectiveBranchId = $customer->branch_id ?? $user->branch_id;
                    $routerId = \DB::table('routers')->where('branch_id', $effectiveBranchId)->value('id') 
                             ?? \DB::table('routers')->value('id');

                    $credUser = !empty($validated['pppoe_username']) 
                        ? trim($validated['pppoe_username']) 
                        : ('onu_' . strtolower(substr($sn, -6)));
                    $credPass = !empty($validated['pppoe_password']) 
                        ? trim($validated['pppoe_password']) 
                        : $credUser;

                    if ($serviceType === 'hotspot' && \Illuminate\Support\Facades\Schema::hasTable('hotspot_users')) {
                        try {
                            \App\Models\ISP\HotspotUser::updateOrCreate(
                                ['customer_service_id' => $targetCs->id],
                                [
                                    'uuid' => (string) Str::uuid(),
                                    'username' => $credUser,
                                    'password' => $credPass,
                                    'customer_service_id' => $targetCs->id,
                                    'service_profile_id' => $serviceProfile?->id,
                                    'router_id' => $routerId,
                                    'odp_id' => !empty($validated['odp_id']) ? (int) $validated['odp_id'] : null,
                                    'port_number' => !empty($validated['odp_port']) ? (int) $validated['odp_port'] : null,
                                    'mac_address' => $sn,
                                    'status' => 'active',
                                    'branch_id' => $effectiveBranchId,
                                    'reseller_id' => $customer->reseller_id ?? $user->getEffectiveResellerId(),
                                    'activated_at' => now(),
                                    'created_by' => $user->id,
                                ]
                            );
                        } catch (\Throwable $he) {
                            \Log::warning("[provisionOnt] Gagal sinkron HotspotUser: " . $he->getMessage());
                        }
                    } elseif (\Illuminate\Support\Facades\Schema::hasTable('pppoe_users')) {
                        try {
                            \App\Models\ISP\PPPoEUser::updateOrCreate(
                                ['customer_service_id' => $targetCs->id],
                                [
                                    'uuid' => (string) Str::uuid(),
                                    'username' => $credUser,
                                    'password' => $credPass,
                                    'customer_service_id' => $targetCs->id,
                                    'service_profile_id' => $serviceProfile?->id,
                                    'router_id' => $routerId,
                                    'odp_id' => !empty($validated['odp_id']) ? (int) $validated['odp_id'] : null,
                                    'port_number' => !empty($validated['odp_port']) ? (int) $validated['odp_port'] : null,
                                    'mac_address' => $sn,
                                    'status' => 'active',
                                    'branch_id' => $effectiveBranchId,
                                    'reseller_id' => $customer->reseller_id ?? $user->getEffectiveResellerId(),
                                    'activated_at' => now(),
                                    'created_by' => $user->id,
                                ]
                            );
                        } catch (\Throwable $pe) {
                            \Log::warning("[provisionOnt] Gagal sinkron PPPoEUser: " . $pe->getMessage());
                        }
                    }
                }

                // Pasang mesin penagih (Subscription + invoice periode pertama). Layanan yang
                // dibuat dari wizard mobile ini sebelumnya tidak punya Subscription sehingga
                // tidak pernah masuk pipeline tagihan harian (Customer 360 selalu "Lunas").
                if ($targetCs) {
                    try {
                        if ($serviceProfile) {
                            $targetCs->setRelation('serviceProfile', $serviceProfile);
                        }
                        app(\App\Services\Billing\ServiceBillingProvisioner::class)
                            ->ensure($targetCs, (int) $user->id);
                    } catch (\Throwable $be) {
                        \Log::warning("[provisionOnt] Gagal pasang Subscription: " . $be->getMessage());
                    }
                }

                // Buat atau sinkronkan ServiceInstance dan ProvisionPipeline untuk CustomerService (SSOT)
                if ($targetCs) {
                    try {
                        $serviceInstance = \App\Models\Provisioning\ServiceInstance::withoutGlobalScopes()
                            ->where('customer_service_id', $targetCs->id)
                            ->first();

                        if (!$serviceInstance && \Illuminate\Support\Facades\Schema::hasTable('service_instances')) {
                            $serviceInstance = \App\Models\Provisioning\ServiceInstance::create([
                                'uuid' => (string) Str::uuid(),
                                'customer_service_id' => $targetCs->id,
                                'service_id' => $targetCs->service_id,
                                'status' => 'active',
                                'provisioned_at' => now(),
                                'activated_at' => now(),
                                'created_by' => $user->id,
                                'updated_by' => $user->id,
                            ]);
                        }

                        if ($serviceInstance && \Illuminate\Support\Facades\Schema::hasTable('provision_pipelines')) {
                            $pipeline = \App\Models\Provisioning\ProvisionPipeline::withoutGlobalScopes()
                                ->where('service_instance_id', $serviceInstance->id)
                                ->first();

                            if (!$pipeline) {
                                \App\Models\Provisioning\ProvisionPipeline::create([
                                    'uuid' => (string) Str::uuid(),
                                    'service_instance_id' => $serviceInstance->id,
                                    'status' => 'completed',
                                    'completed_at' => now(),
                                    'created_by' => $user->id,
                                    'updated_by' => $user->id,
                                ]);
                            }
                        }
                    } catch (\Throwable $sie) {
                        \Log::warning("[provisionOnt] ServiceInstance / ProvisionPipeline creation non-fatal: " . $sie->getMessage());
                    }
                }

                // Catat riwayat aktivasi resmi pada CRM
                if (\Illuminate\Support\Facades\Schema::hasTable('activations')) {
                    try {
                        \App\Models\CRM\Activation::create([
                            'uuid' => (string) Str::uuid(),
                            'customer_name' => $customer->name,
                            'activation_date' => now()->toDateString(),
                            'service_package' => !empty($targetCs?->service_profile_id) ? ('Paket #' . $targetCs->service_profile_id) : 'Internet Standar',
                            'status' => 'completed',
                            'notes' => "Aktivasi resmi via Mobile Wizard Teknisi {$user->name} (ONU SN: {$sn})",
                            'created_by' => $user->id,
                        ]);
                    } catch (\Throwable $ae) {
                        \Log::warning("[provisionOnt] Gagal catat CRM Activation: " . $ae->getMessage());
                    }
                }

                // Potong Barang dari Bagasi / Custody Teknisi & Reseller (Wajib Berhasil — Tanpa Silent Catch)
                if ($customer) {
                    $stockService = app(\App\Services\Inventory\StockMutationService::class);
                    $stockService->recordPsbConsumption(
                        technicianId: (int) $user->id,
                        customerId: (int) $customer->id,
                        onuSn: (string) $sn,
                        dropcoreMeters: (float) ($validated['dropcore_meters'] ?? 0),
                        fastConnectorQty: (int) ($validated['fast_connector_qty'] ?? 0),
                        opticalPower: !empty($validated['optical_power']) ? (string) $validated['optical_power'] : null,
                        installationId: $wo->installation_id ?? null,
                        ticketId: $wo->ticket_id ?? null,
                        resellerId: $wo->reseller_id ?? $customer->reseller_id ?? $user->getEffectiveResellerId(),
                        transactionId: $txId
                    );
                }

                // Tuntaskan status SPK HANYA jika Customer, CustomerService, Paket, dan ONU terpenuhi
                if ($wo) {
                    $isCoreValid = $customer && $customer->exists
                        && $targetCs && $targetCs->exists
                        && !empty($targetCs->service_profile_id)
                        && !empty($targetCs->onu_id);

                    if (!$isCoreValid) {
                        \Log::warning("[provisionOnt] Work Order #{$wo->id} ditunda: Data layanan (CustomerService/Paket/ONU) belum lengkap.");
                        $wo->status = 'in_progress';
                        $wo->save();
                    } else {
                        $isSupervisor = $user && ($user->isSuperAdmin() || $user->hasRole(['administrator', 'superadmin', 'admin', 'noc', 'manager', 'owner', 'root']));
                        $targetWoStatus = $isSupervisor ? 'completed' : 'pending_approval';

                        $wo->status = $targetWoStatus;
                        if (!$wo->started_at) {
                            $wo->started_at = now();
                        }
                        if ($targetWoStatus === 'completed') {
                            $wo->completed_at = now();
                            $wo->approved_by = $user->id;
                            $wo->approved_at = now();
                        }
                        $wo->save();

                        // Evaluasi Auto-Close jika berstatus pending_approval
                        if ($targetWoStatus === 'pending_approval') {
                            try {
                                app(\App\Services\Workforce\AutoCloseRuleEngine::class)->evaluate($wo->fresh());
                            } catch (\Throwable $ace) {
                                \Log::warning("[provisionOnt] Auto-close evaluation notice: " . $ace->getMessage());
                            }
                        }

                        if ($wo->ticket_id) {
                            try {
                                \App\Models\Support\Ticket::withoutGlobalScopes()
                                    ->where('id', $wo->ticket_id)
                                    ->update([
                                        'status' => 'resolved',
                                        'resolved_at' => now(),
                                        'resolved_by' => $user->id,
                                        'resolution_notes' => "PSB berhasil diaktivasi oleh teknisi {$user->name} (ONT SN: {$sn})",
                                    ]);
                            } catch (\Throwable $te) {
                                \Log::warning("[provisionOnt] Gagal update ticket dari work order: " . $te->getMessage());
                            }
                        }

                        if (\Illuminate\Support\Facades\Schema::hasColumn('work_orders', 'installation_id') && $wo->installation_id) {
                            try {
                                $instUpdates = [
                                    'status' => 'completed',
                                    'completed_at' => now(),
                                    'completed_by' => $user->id,
                                    'onu_serial_number' => $sn,
                                    'onu_id' => $onu->id,
                                ];
                                if (!empty($validated['model'])) {
                                    $instUpdates['router_model'] = trim($validated['model']);
                                }
                                if (!empty($validated['odp_id'])) {
                                    $instUpdates['odp_id'] = (int) $validated['odp_id'];
                                }
                                if (!empty($validated['odp_port'])) {
                                    $instUpdates['odp_port'] = (int) $validated['odp_port'];
                                }
                                if (isset($validated['optical_power']) && $validated['optical_power'] !== null && $validated['optical_power'] !== '') {
                                    $instUpdates['optical_power'] = (string) $validated['optical_power'];
                                }
                                if (!empty($validated['dropcore_meters'])) {
                                    $instUpdates['dropcore_length_meters'] = (float) $validated['dropcore_meters'];
                                }

                                \App\Models\CRM\Installation::withoutGlobalScopes()
                                    ->where('id', $wo->installation_id)
                                    ->update($instUpdates);
                            } catch (\Throwable $ie) {
                                \Log::warning("[provisionOnt] Gagal update installation dari work order: " . $ie->getMessage());
                            }
                        }
                    }

                    $workOrderInfo = [
                        'id' => $wo->id,
                        'title' => $wo->title,
                        'status' => $wo->status,
                    ];
                }
            }

            // Pastikan status registrasi perangkat ONU tetap 'provisioned' di modul jaringan
            $onu->refresh();
            if ($onu->provision_status !== 'provisioned') {
                $onu->provision_status = 'provisioned';
                $onu->save();
            }

            // ===== Kumpulkan konteks I/O eksternal =====
            // OLT OMCI push (langkah 5) & TR-069 GenieACS (langkah 6) DIJALANKAN SETELAH
            // transaksi commit (lihat blok "I/O EKSTERNAL" pasca DB::transaction), sehingga row
            // lock ONU + koneksi database tidak tertahan selama panggilan jaringan yang lambat.
            $serviceType = strtolower($serviceProfile?->service_type ?? 'pppoe');
            $acsSettings = \App\Models\Setting::getValue('connection.acs', []);
            $npVlan = (int) ($validated['tr069_vlan'] ?? ($serviceProfile?->vlan_id ?? ($onu->olt?->vlan_id ?? 200)));
            $wifiSsid = $onu->wifi_ssid ?: trim((string)($validated['wifi_ssid'] ?? ''));
            $wifiPass = $onu->wifi_password ?: trim((string)($validated['wifi_password'] ?? ''));
            $wifiSecModeCtx = $validated['wifi_security_mode'] ?? (!empty($wifiPass) ? 'wpa2' : 'open');

            $provisioningContext = [
                'onu' => $onu,
                'user_id' => $user->id,
                'cs_id' => (isset($cs) && $cs) ? $cs->id : null,
                'wo_id' => $wo?->id,
                'enable_tr069' => $validated['enable_tr069_iphost'] ?? true,
                'olt_id' => $validated['olt_id'] ?? null,
                'service_type' => $serviceType,
                'np_vlan' => $npVlan,
                'cred_user' => $credUser ?? ('onu_' . strtolower(substr($sn, -6))),
                'cred_pass' => $credPass ?? 'pppoe',
                'tr069_mode' => $validated['tr069_mode'] ?? 'dhcp',
                'tr069_vlan' => (int) ($validated['tr069_vlan'] ?? ($acsSettings['management_vlan'] ?? 901)),
                'tr069_static_ip' => $validated['tr069_static_ip'] ?? '',
                'tr069_netmask' => $validated['tr069_netmask'] ?? '255.255.255.0',
                'tr069_gateway' => $validated['tr069_gateway'] ?? '',
                'acs_url' => $validated['tr069_acs_url'] ?? ($acsSettings['acs_url'] ?? config('genieacs.cpe_defaults.acs_url', '')),
                'wifi_ssid' => $wifiSsid,
                'wifi_pass' => $wifiPass,
                'wifi_sec_mode' => $wifiSecModeCtx,
            ];

            $responseData = [
                'success' => true,
                'message' => "ONT SN {$sn} berhasil dipasangkan dan diprovisioning!",
                'data' => [
                    'onu' => $this->formatOnuDevice($onu),
                    'odp' => $odpInfo,
                    'customer' => $customerInfo,
                    'work_order' => $workOrderInfo,
                    'transaction_id' => $txId,
                ],
            ];

            if (\Illuminate\Support\Facades\Schema::hasTable('onu_histories')) {
                try {
                    \App\Models\ISP\OnuHistory::withoutGlobalScopes()->create([
                        'transaction_id' => $txId,
                        'onu_id' => $onu->id,
                        'serial_number' => $onu->serial_number,
                        'customer_id' => $customerInfo['id'] ?? null,
                        'old_status' => 'spare',
                        'new_status' => $onu->status,
                        'condition' => $onu->condition ?? 'good',
                        'old_olt_id' => null,
                        'new_olt_id' => $onu->olt_id,
                        'old_odp_id' => null,
                        'new_odp_id' => $onu->odp_id,
                        'activity' => 'psb',
                        'technician_id' => $user->id,
                        'ticket_id' => $wo->ticket_id ?? null,
                        'work_order_id' => $wo->id ?? null,
                        'branch_id' => $onu->branch_id,
                        'payload' => $responseData,
                        'description' => "Aktivasi PSB ONT SN {$sn} oleh {$user->name} [TX: {$txId}]",
                    ]);
                } catch (\Throwable $he) {
                    \Log::warning("[provisionOnt] Gagal mencatat riwayat OnuHistory: " . $he->getMessage());
                }
            }

            return $responseData;
        });

        // ===== I/O EKSTERNAL (OLT & GenieACS) — DI LUAR DB::transaction =====
        // Dijalankan SETELAH transaksi commit agar koneksi/row lock database tidak
        // tertahan selama panggilan jaringan (OMCI push ke OLT & TR-069 ke GenieACS).
        if (is_array($provisioningContext) && !empty($responseData)) {
            $ctx = $provisioningContext;
            $hardwareWarning = null;

            // Langkah 5: Injeksi OMCI WAN & TR-069 IP Host ke OLT (bila OLT ditentukan)
            if (($ctx['enable_tr069'] ?? true) && !empty($ctx['olt_id'])) {
                try {
                    $oltModel = Olt::withoutGlobalScopes()->find($ctx['olt_id']);
                    if ($oltModel) {
                        $driver = app(\App\Services\Adapters\Provisioning\OltRegistry::class)->forOlt($oltModel);
                        $driver->pushOnuWanConfig($ctx['onu'], [
                            'mode' => $ctx['service_type'] === 'hotspot' ? 'dhcp' : 'pppoe',
                            'vlan_id' => $ctx['np_vlan'],
                            'username' => $ctx['cred_user'],
                            'password' => $ctx['cred_pass'],
                            'tr069_mode' => $ctx['tr069_mode'],
                            'tr069_vlan' => $ctx['tr069_vlan'],
                            'tr069_static_ip' => $ctx['tr069_static_ip'],
                            'tr069_netmask' => $ctx['tr069_netmask'],
                            'tr069_gateway' => $ctx['tr069_gateway'],
                            'acs_url' => $ctx['acs_url'],
                        ]);
                    }
                } catch (\Throwable $oe) {
                    \Log::warning("[provisionOnt] Gagal push IP Host TR-069 ke OLT via OMCI: " . $oe->getMessage());
                    $hardwareWarning = "Provisioning database dan stok selesai, namun konfigurasi OLT hardware memerlukan verifikasi/rekonsiliasi: " . $oe->getMessage();

                    // Tandai SPK perlu rekonsiliasi (transaksi singkat terpisah, di luar blok utama)
                    if (!empty($ctx['wo_id'])) {
                        try {
                            DB::transaction(function () use ($ctx, $oe) {
                                $failedWo = WorkOrder::withoutGlobalScopes()->find($ctx['wo_id']);
                                if ($failedWo) {
                                    $failedWo->status = 'in_progress';
                                    $failedWo->completed_at = null;
                                    $failedWo->notes = ($failedWo->notes ? $failedWo->notes . "\n" : '') . "[Peringatan Hardware OLT: Memerlukan Rekonsiliasi] " . $oe->getMessage();
                                    $failedWo->save();
                                }
                            });
                            if (isset($responseData['data']['work_order'])) {
                                $responseData['data']['work_order']['status'] = 'in_progress';
                            }
                        } catch (\Throwable $we) {
                            \Log::warning("[provisionOnt] Gagal menandai SPK in_progress pasca kegagalan OLT: " . $we->getMessage());
                        }
                    }
                }
            }

            // Langkah 6: Push Konfigurasi WAN PPPoE / Hotspot Bridge & Wi-Fi via TR-069 GenieACS
            $acsProv = app(\App\Services\ISP\GenieAcsProvisioningService::class);

            if ($ctx['service_type'] === 'hotspot') {
                try {
                    $acsProv->provisionHotspotBridge($ctx['onu'], [
                        'vlan_id' => $ctx['np_vlan'],
                        'wifi_ssid' => $ctx['wifi_ssid'],
                    ]);
                } catch (\Throwable $hbe) {
                    \Log::warning("[provisionOnt] Gagal push Hotspot Bridge TR-069 ke GenieACS: " . $hbe->getMessage());
                }
            } else {
                try {
                    $acsProv->provisionOnt($ctx['onu'], [
                        'pppoe_username' => $ctx['cred_user'],
                        'pppoe_password' => $ctx['cred_pass'],
                        'vlan_id' => $ctx['np_vlan'],
                        'wifi_ssid' => $ctx['wifi_ssid'],
                        'wifi_password' => $ctx['wifi_sec_mode'] === 'open' ? null : ($ctx['wifi_pass'] ?: null),
                        'force_retry' => true,
                    ]);
                } catch (\Throwable $ppe) {
                    \Log::warning("[provisionOnt] Gagal push WAN PPPoE TR-069 ke GenieACS: " . $ppe->getMessage());
                }
            }

            if (!empty($ctx['wifi_ssid'])) {
                try {
                    $wifiService = app(\App\Services\Provisioning\WifiConfigurationService::class);
                    $wifiService->configureWifi($ctx['onu'], [
                        1 => [
                            'ssid' => $ctx['wifi_ssid'],
                            'security' => $ctx['wifi_sec_mode'] === 'open' ? 'None' : 'WPA2-PSK',
                            'password' => $ctx['wifi_sec_mode'] === 'open' ? '' : ($ctx['wifi_pass'] ?: ''),
                            'enable' => true,
                        ],
                    ], $ctx['cs_id'] ?? null, $ctx['user_id']);
                } catch (\Throwable $we) {
                    \Log::warning("[provisionOnt] Gagal dispatch OnuConfigurationJobEngine untuk WiFi: " . $we->getMessage());
                }

                try {
                    $acsProv->updateSsidAndPassword(
                        $ctx['onu'],
                        $ctx['wifi_ssid'],
                        $ctx['wifi_sec_mode'] === 'open' ? null : ($ctx['wifi_pass'] ?: null),
                        1,
                        $ctx['wifi_sec_mode'] === 'open' ? 'None' : 'WPA_WPA2',
                        false,
                        true
                    );
                } catch (\Throwable $ae) {
                    \Log::warning("[provisionOnt] Gagal push WiFi TR-069 ke GenieACS: " . $ae->getMessage());
                }
            }

            if ($hardwareWarning) {
                $responseData['hardware_warning'] = $hardwareWarning;
            }

            // Paritas perilaku lama: status registrasi jaringan ONU tetap 'provisioned'
            // (status/error TR-069 GenieACS tetap tercatat di kolom attributes). Karena
            // panggilan GenieACS kini di luar transaksi, reset dijalankan pasca-commit.
            try {
                if (!empty($ctx['onu']) && $ctx['onu']->provision_status !== 'provisioned') {
                    $ctx['onu']->provision_status = 'provisioned';
                    $ctx['onu']->save();
                }
            } catch (\Throwable $pe) {
                \Log::warning("[provisionOnt] Gagal menjaga status provisioned pasca GenieACS: " . $pe->getMessage());
            }

            // Invalidasi cache daftar perangkat & topologi setelah perubahan data
            $this->bumpNetworkCache('devices', 'topology');
        }

        return response()->json($responseData);
    } catch (\InvalidArgumentException $ie) {
        return response()->json([
            'success' => false,
            'message' => $ie->getMessage(),
        ], 422);
    } catch (\Throwable $e) {
        \Log::error("[provisionOnt] Fatal error: " . $e->getMessage());
        return response()->json([
            'success' => false,
            'message' => 'Gagal melakukan provisioning ONT: ' . $e->getMessage(),
        ], 500);
    }
}

    /**
     * Get live device diagnostics (Optical RX/TX power, online status, GenieACS link).
     */
    public function diagnostics(Request $request, string $serialNumber): JsonResponse
    {
        $user = $request->user();
        $sn = strtoupper(trim($serialNumber));
        $onu = Onu::withoutGlobalScopes()
            ->where('serial_number', $sn)
            ->orWhere('mac_address', $sn)
            ->with(['odp', 'olt', 'ponPort'])
            ->first();

        // Fallback: search ACSDevice if not registered in Onu
        if (!$onu) {
            $ad = \App\Models\ACS\ACSDevice::withoutGlobalScopes()
                ->where('serial_number', 'like', "%{$sn}%")
                ->orWhere('mac_address', 'like', "%{$sn}%")
                ->with(['olt', 'customerService.customer'])
                ->first();

            if ($ad) {
                if ($user && ($user->hasRole('reseller') || $user->isReseller())) {
                    $effectiveResellerId = $user->getEffectiveResellerId() ?: $user->id;
                    $adCs = $ad->customerService;
                    $adCustResellerId = $adCs?->reseller_id ?? $adCs?->customer?->reseller_id;
                    if (!empty($adCustResellerId) && (int) $adCustResellerId !== (int) $effectiveResellerId) {
                        return response()->json([
                            'success' => false,
                            'message' => 'Akses ditolak: Perangkat ini terdaftar pada pelanggan Mitra Reseller lain.',
                        ], 403);
                    }
                }

                $rx = $ad->signal !== null ? (float) $ad->signal : null;
                $quality = 'Belum Diukur';
                if ($rx !== null) {
                    if ($rx >= -23.0 && $rx <= -14.0) {
                        $quality = 'Optimal';
                    } elseif ($rx < -26.0 || $rx > -8.0) {
                        $quality = 'Loss/Kritis';
                    } else {
                        $quality = 'Waspada/Toleransi';
                    }
                }
                return response()->json([
                    'success' => true,
                    'data' => [
                        'serial_number' => $ad->serial_number,
                        'mac_address' => $ad->mac_address,
                        'model' => $ad->model ?: 'ONT Terminal',
                        'is_online' => strtolower((string) $ad->status) === 'online',
                        'status' => $ad->status ?: 'unknown',
                        'rx_power_dbm' => $rx,
                        'tx_power_dbm' => null,
                        'optical_quality' => $quality,
                        'last_seen_at' => $ad->last_inform ? $ad->last_inform->format('Y-m-d H:i:s') : null,
                        'wifi_ssid' => $ad->wifi_ssid ?: null,
                        'olt' => $ad->olt ? [
                            'id' => $ad->olt->id,
                            'name' => $ad->olt->name,
                            'code' => $ad->olt->code,
                        ] : null,
                        'pon_port' => null,
                        'odp' => null,
                        'customer' => $ad->customerService?->customer ? [
                            'name' => $ad->customerService->customer->name,
                            'code' => $ad->customerService->customer->code,
                            'phone' => $ad->customerService->customer->phone,
                            'address' => $ad->customerService->customer->address,
                        ] : null,
                        'pppoe_username' => $ad->customerService?->username,
                    ],
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => "Perangkat ONT dengan Serial Number '{$sn}' tidak ditemukan di OLT maupun ACS.",
            ], 404);
        }

        if ($user) {
            $effectiveResellerId = $user->getEffectiveResellerId() ?: ($user->hasRole('reseller') ? $user->id : null);
            if ($effectiveResellerId) {
                // 1. Cek kepemilikan langsung atau teritori reseller via scope forReseller
                $isOwned = Onu::withoutGlobalScopes()
                    ->forReseller($user)
                    ->where('id', $onu->id)
                    ->exists();

                // 2. Jika belum masuk kepemilikan langsung, cek apakah perangkat unassigned (belum terikat pelanggan reseller lain)
                $isBoundToOtherReseller = false;
                if (!$isOwned) {
                    $isBoundToOtherReseller = \App\Models\Customer\CustomerService::withoutGlobalScopes()
                        ->where('onu_id', $onu->id)
                        ->where(function ($q) use ($effectiveResellerId) {
                            $q->where(function ($sub) use ($effectiveResellerId) {
                                $sub->whereNotNull('reseller_id')
                                    ->where('reseller_id', '!=', $effectiveResellerId);
                            })->orWhereHas('customer', function ($cq) use ($effectiveResellerId) {
                                $cq->withoutGlobalScopes()
                                    ->whereNotNull('reseller_id')
                                    ->where('reseller_id', '!=', $effectiveResellerId);
                            });
                        })->exists();

                    if (!empty($onu->reseller_id) && (int) $onu->reseller_id !== (int) $effectiveResellerId) {
                        $isBoundToOtherReseller = true;
                    }

                    if (!empty($onu->created_by) && (int) $onu->created_by !== (int) $user->id) {
                        $isBoundToOtherReseller = true;
                    }
                }

                if ($isBoundToOtherReseller) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Akses ditolak: Perangkat ini terdaftar pada pelanggan Mitra Reseller lain.',
                    ], 403);
                }
            }
        }

        // 1. Coba baca Live Diagnostics dari GenieAcsDiagnosticService (sama dengan Web Technician Portal)
        $liveDiag = null;
        try {
            /** @var \App\Services\ISP\GenieAcsDiagnosticService $genieService */
            $genieService = app(\App\Services\ISP\GenieAcsDiagnosticService::class);
            $liveDiag = $genieService->getLiveDiagnostics($onu, $request->boolean('refresh'));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("MobileNetworkApiController live diagnostics error on ONU {$onu->id}: " . $e->getMessage());
        }

        // Cek juga ACSDevice untuk fallback status inform & IP
        $ad = \App\Models\ACS\ACSDevice::withoutGlobalScopes()
            ->where(function ($q) use ($sn) {
                $q->where('serial_number', $sn)
                  ->orWhere('mac_address', $sn);
            })
            ->first();

        // 2. Multi-layer customer resolution (Parity 100% dengan Technician Portal Diagnostic)
        $cs = null;
        $customer = null;

        // Layer A: Cek dari CustomerService pada ONU
        $cs = CustomerService::withoutGlobalScopes()
            ->with([
                'customer' => fn($q) => $q->withoutGlobalScopes(),
                'serviceProfile' => fn($q) => $q->withoutGlobalScopes(),
                'pppoeUser' => fn($q) => $q->withoutGlobalScopes(),
            ])
            ->where('onu_id', $onu->id)
            ->latest('id')
            ->first();

        // Layer B: Cek via ACSDevice relation / tabel acs_devices
        if (!$cs) {
            $acsCsId = $onu->acsDevice?->customer_service_id ?: ($ad?->customer_service_id);
            if ($acsCsId) {
                $cs = CustomerService::withoutGlobalScopes()
                    ->with([
                        'customer' => fn($q) => $q->withoutGlobalScopes(),
                        'serviceProfile' => fn($q) => $q->withoutGlobalScopes(),
                        'pppoeUser' => fn($q) => $q->withoutGlobalScopes(),
                    ])
                    ->find($acsCsId);
            }
        }

        // Layer C: Cek via customer_id di ONU
        if (!$cs && !empty($onu->customer_id)) {
            $cs = CustomerService::withoutGlobalScopes()
                ->with([
                    'customer' => fn($q) => $q->withoutGlobalScopes(),
                    'serviceProfile' => fn($q) => $q->withoutGlobalScopes(),
                    'pppoeUser' => fn($q) => $q->withoutGlobalScopes(),
                ])
                ->where('customer_id', $onu->customer_id)
                ->latest('id')
                ->first();
        }

        // Layer D: Cek via MAC Address di PPPoEUser
        if (!$cs && (!empty($onu->mac_address) || !empty($ad?->mac_address))) {
            $rawMac = $onu->mac_address ?: $ad->mac_address;
            $cleanMac = strtoupper(preg_replace('/[^A-F0-9]/i', '', (string)$rawMac));
            $formattedMac = strlen($cleanMac) === 12 ? implode(':', str_split($cleanMac, 2)) : $rawMac;

            $pppoe = \App\Models\ISP\PPPoEUser::withoutGlobalScopes()
                ->where(function ($mq) use ($cleanMac, $formattedMac) {
                    $mq->where('mac_address', $formattedMac)
                       ->orWhere('mac_address', $cleanMac)
                       ->orWhere('mac_address', 'like', "%{$cleanMac}%");
                })
                ->latest('id')
                ->first();

            if ($pppoe && $pppoe->customer_service_id) {
                $cs = CustomerService::withoutGlobalScopes()
                    ->with([
                        'customer' => fn($q) => $q->withoutGlobalScopes(),
                        'serviceProfile' => fn($q) => $q->withoutGlobalScopes(),
                        'pppoeUser' => fn($q) => $q->withoutGlobalScopes(),
                    ])
                    ->find($pppoe->customer_service_id);
            }
        }

        // Layer E: Cek via PPPoE username dari GenieACS live parameters
        $pppoeUserFromGenie = $liveDiag['pppoe_username'] ?? null;
        if (!$cs && !empty($pppoeUserFromGenie)) {
            $pppoe = \App\Models\ISP\PPPoEUser::withoutGlobalScopes()
                ->where('username', trim($pppoeUserFromGenie))
                ->latest('id')
                ->first();

            if ($pppoe && $pppoe->customer_service_id) {
                $cs = CustomerService::withoutGlobalScopes()
                    ->with([
                        'customer' => fn($q) => $q->withoutGlobalScopes(),
                        'serviceProfile' => fn($q) => $q->withoutGlobalScopes(),
                        'pppoeUser' => fn($q) => $q->withoutGlobalScopes(),
                    ])
                    ->find($pppoe->customer_service_id);
            }
        }

        $customer = $cs?->customer;
        if (!$customer && !empty($onu->customer_id)) {
            $customer = Customer::withoutGlobalScopes()->find($onu->customer_id);
        }

        // Reseller Privacy Isolation: Jika perangkat ternyata terikat ke pelanggan milik reseller lain, jangan sertakan data pribadi pelanggan tersebut
        if ($user && ($user->hasRole('reseller') || $user->isReseller())) {
            $effectiveResellerId = $user->getEffectiveResellerId() ?: $user->id;
            $custResellerId = $customer?->reseller_id ?? $cs?->reseller_id;
            if (!empty($custResellerId) && (int) $custResellerId !== (int) $effectiveResellerId) {
                $customer = null;
                $cs = null;
            }
        }

        // 3. Resolusi Redaman Optik (RX & TX)
        $rx = null;
        $tx = null;
        // Prioritaskan data DDM OLT yang valid sebagai acuan standar perangkat keras OLT
        if ($onu->rx_power_dbm !== null && (float)$onu->rx_power_dbm <= -8.0 && (float)$onu->rx_power_dbm >= -35.0) {
            $rx = (float) $onu->rx_power_dbm;
        } elseif ($liveDiag && isset($liveDiag['optical']['rx_power']) && is_numeric($liveDiag['optical']['rx_power'])) {
            $rx = (float) $liveDiag['optical']['rx_power'];
        } elseif ($ad && $ad->signal !== null) {
            $rx = (float) $ad->signal;
        }

        if ($liveDiag && isset($liveDiag['optical']['tx_power']) && is_numeric($liveDiag['optical']['tx_power'])) {
            $tx = (float) $liveDiag['optical']['tx_power'];
        } elseif ($onu->tx_power_dbm !== null) {
            $tx = (float) $onu->tx_power_dbm;
        }

        // Deteksi & Swap Anomali TR-069 Vendor (ZTE F609 / TR-069 memetakan Tx sebagai Rx, misal Rx: 1.09 dBm & Tx: 17.21 dBm)
        if ($rx !== null && $tx !== null && $rx > 0.0 && $rx <= 5.0 && (abs($tx) >= 8.0)) {
            $realTx = round($rx, 2);
            $realRx = -abs($tx > 10.0 && $tx < 50.0 ? $tx / 10.0 : ($tx >= 50.0 ? $tx / 100.0 : $tx));
            $tx = $realTx;
            // Jika OLT tidak punya data DDM, gunakan hasil kalkulasi swap
            if ($rx > -8.0) {
                $rx = $realRx;
            }
        }

        // Normalisasi Redaman Optik (GPON RX selalu negatif, TX normal +1.0 s/d +5.0 dBm)
        if ($rx !== null) {
            // Jika nilai TR-069 bogus/tidak valid (> -8.0 dBm, misal 1.09 dBm atau 0), fallback ke data DDM OLT yang valid
            if (($rx > -8.0 || $rx > 0.0) && $onu->rx_power_dbm !== null && (float)$onu->rx_power_dbm <= -8.0 && (float)$onu->rx_power_dbm >= -35.0) {
                $rx = (float) $onu->rx_power_dbm;
            } else {
                // Di receiver GPON, RX Power SELALU bernilai negatif
                $rx = -abs($rx);
            }
        }
        if ($tx !== null) {
            // Jika nilai TX dilaporkan dalam skala tanpa desimal yang benar (misal 17.21 dBm padahal 1.72 dBm)
            if ($tx > 10.0 && $tx < 50.0) {
                $tx = round($tx / 10.0, 2);
            } elseif ($tx >= 50.0) {
                $tx = round($tx / 100.0, 2);
            }
        }

        $quality = 'Belum Diukur';
        if ($rx !== null) {
            if ($rx >= -23.0 && $rx <= -14.0) {
                $quality = 'Optimal';
            } elseif ($rx < -26.0 || $rx > -8.0) {
                $quality = 'Loss/Kritis';
            } else {
                $quality = 'Waspada/Toleransi';
            }
        }

        // 4. Evaluasi Murni Status Hardware Perangkat (OLT, DDM Optical, TR-069 Inform)
        // JANGAN mengambil sesi aktif PPPoE atau Hotspot
        $hasOpticalSignal = ($rx !== null && $rx !== 0.0 && $rx > -35.0);
        $isOltActive = in_array(strtolower((string) $onu->operational_status), ['online', 'active', 'up', 'working'])
            || in_array(strtolower((string) $onu->status), ['online', 'active', 'up', 'working']);
        $isAcsActive = $ad && (strtolower((string) $ad->status) === 'online' || ($ad->last_inform && $ad->last_inform->diffInMinutes(now()) <= 15));

        $isOnline = false;
        if ($liveDiag && !empty($liveDiag['is_online']) && ($rx === null || $rx > -35.0)) {
            $isOnline = true;
        } elseif ($hasOpticalSignal && $isOltActive) {
            $isOnline = true;
        } elseif ($isOltActive && ($rx === null || $rx > -35.0)) {
            $isOnline = true;
        } elseif ($hasOpticalSignal) {
            $isOnline = true;
        } elseif ($isAcsActive && ($rx === null || $rx > -35.0)) {
            $isOnline = true;
        }

        // 5. Resolusi SSID, IP, dan Port
        $wifiSsid = $liveDiag['wifi']['ssid_24'] ?? ($ad?->wifi_ssid ?: ($onu->wifi_ssid ?: null));
        $uptime = $liveDiag['uptime'] ?? null;
        $lastSeenTime = $ad?->last_inform ?? $onu->last_seen_at;
        $lastSeenDisplay = $liveDiag['last_inform'] ?? ($lastSeenTime ? $lastSeenTime->format('d/m/Y H:i') : null);

        $rawTr069 = $ad?->connection_request_url ? parse_url($ad->connection_request_url, PHP_URL_HOST) : null;
        $tr069Ip = ($rawTr069 && $rawTr069 !== '0.0.0.0' && filter_var($rawTr069, FILTER_VALIDATE_IP)) ? $rawTr069 : null;
        $rawPpp = ($liveDiag['ip_wan'] ?? null) ?: (($ad?->ip_address && $ad->ip_address !== '0.0.0.0') ? $ad->ip_address : ($cs?->ip_address ?? null));
        $pppoeIp = ($rawPpp && $rawPpp !== $tr069Ip) ? $rawPpp : null;

        // Resolusi nama PON Port manusiawi (misal "PON 34865153" atau "GPON 0/2/1")
        $ponPortNumber = $onu->pon_port ?: ($onu->ponPort?->port_number ?? null);
        $ponPortName = !empty($onu->pon_port) ? ("PON " . $onu->pon_port) : ($onu->ponPort?->name ?? ($ponPortNumber ? "GPON " . $ponPortNumber : null));

        $connectedClients = $liveDiag['wifi']['connected_clients'] ?? $liveDiag['wifi']['clients'] ?? [];
        $connectedDevicesCount = count($connectedClients);

        try {
            \App\Models\AuditLog::create([
                'user_id' => $user?->id,
                'action' => 'onu_diagnostics',
                'description' => "Diagnostik perangkat ONT {$sn} via mobile API.",
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {}

        // 6. Resolusi status kanonik (SSOT) agar badge detail selaras dengan daftar ONU/ACS.
        $canonicalService = app(\App\Services\Network\CanonicalOnuDataService::class);
        $ponStatus = $canonicalService->resolvePonStatus($onu, $ad);
        $tr069Status = $canonicalService->resolveTr069Status($onu, $ad);
        $managementStatus = $canonicalService->resolveManagementStatus($ponStatus, $tr069Status);

        return response()->json([
            'success' => true,
            'data' => [
                'serial_number' => $onu->serial_number,
                'mac_address' => $onu->mac_address ?: ($ad?->mac_address ?: ($liveDiag['mac_address'] ?? null)),
                'model' => $onu->model ?: ($ad?->model ?: 'ONT Terminal'),
                'is_online' => $isOnline,
                'status' => $isOnline ? 'online' : ($onu->status ?: 'offline'),
                'pon_status' => $ponStatus,
                'tr069_status' => $tr069Status,
                'management_status' => $managementStatus,
                'status_label' => $managementStatus,
                'rx_power_dbm' => $rx,
                'tx_power_dbm' => $tx,
                'optical_quality' => $quality,
                'cpu_usage' => $liveDiag['hardware']['cpu_usage'] ?? null,
                'ram_usage' => $liveDiag['hardware']['ram_usage'] ?? null,
                'temperature' => $liveDiag['hardware']['temperature'] ?? ($liveDiag['optical']['optical_temperature'] ?? null),
                'last_seen_at' => $lastSeenDisplay,
                'uptime' => $uptime,
                'wifi_ssid' => $wifiSsid,
                'olt' => $onu->olt ? [
                    'id' => $onu->olt->id,
                    'name' => $onu->olt->name,
                    'code' => $onu->olt->code,
                ] : ($ad?->olt ? [
                    'id' => $ad->olt->id,
                    'name' => $ad->olt->name,
                    'code' => $ad->olt->code,
                ] : null),
                'pon_port' => $onu->ponPort ? [
                    'id' => $onu->ponPort->id,
                    'port_number' => $onu->ponPort->port_number,
                    'name' => $ponPortName,
                ] : ($ponPortName ? ['id' => 0, 'port_number' => (int)$ponPortNumber, 'name' => $ponPortName] : null),
                'pon_port_name' => $ponPortName,
                'odp' => $onu->odp ? [
                    'id' => $onu->odp->id,
                    'code' => $onu->odp->code,
                    'name' => $onu->odp->name,
                ] : null,
                'customer' => $customer ? [
                    'id' => $customer->id,
                    'name' => $customer->name,
                    'code' => $customer->code,
                    'phone' => $customer->phone,
                    'address' => $customer->address,
                ] : null,
                'customer_name' => $customer?->name,
                'pppoe_username' => $cs?->pppoeUser?->username ?: ($cs?->username ?: ($ad?->customerService?->username ?: $pppoeUserFromGenie)),
                'pppoe_ip' => $pppoeIp,
                'tr069_ip' => $tr069Ip,
                'wan_ip' => $pppoeIp ?: $tr069Ip,
                'service_profile_name' => $cs?->serviceProfile?->name,
                'connected_clients' => $connectedClients,
                'connected_devices_count' => $connectedDevicesCount,
            ],
        ]);
    }

    /**
     * Helper to format ONU model into mobile JSON response.
     */
    private function formatOnuDevice(Onu $onu, bool $withDetails = false): array
    {
        $canonical = app(\App\Services\Network\CanonicalOnuDataService::class)->format($onu);
        $canonical['condition'] = $onu->condition ?: 'good';
        $canonical['audit_status'] = $onu->audit_status ?: 'pending';
        return $canonical;
    }

    /**
     * Haversine formula to calculate distance in meters between two GPS coordinates.
     */
    private function calculateDistanceMeters(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadius = 6371000; // meters

        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);

        $a = sin($dLat / 2) * sin($dLat / 2) +
             cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
             sin($dLon / 2) * sin($dLon / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return $earthRadius * $c;
    }

    /**
     * Sensus / Field Audit ONT & ODP via Mobile API.
     * POST /api/mobile/network/devices/sensus
     */
    public function sensusOnt(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'transaction_id' => 'nullable|string|max:100',
            'serial_number' => 'required|string|max:100',
            'olt_id' => 'required|integer|exists:olts,id',
            'pon_port' => 'nullable|integer|min:1',
            'odp_id' => 'required|integer|exists:odps,id',
            'odp_port' => 'nullable|integer|min:1|max:128',
            'customer_id' => 'nullable|integer',
            'is_titipan' => 'nullable|boolean',
            'titipan_name' => 'nullable|string|max:100',
            'titipan_notes' => 'nullable|string',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
        ]);

        try {
            $result = app(\App\Services\ISP\OntLifecycleService::class)->recordSensus($validated, $request->user());
            return response()->json([
                'success' => true,
                'message' => 'Data Sensus ONU & Audit ODP berhasil disimpan ke sistem!',
                'data' => $result,
            ]);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * One-click ONT Swap for replacing damaged/defective customer ONT in field.
     * Uses unified OntLifecycleService (shared with Web Portal Swap\Index.php).
     *
     * POST /api/mobile/network/devices/swap-ont
     */
    public function swapOnt(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'transaction_id' => 'nullable|string|max:100',
            'old_serial_number' => 'required|string',
            'old_onu_id' => 'nullable|integer',
            'new_serial_number' => 'required|string',
            'new_mac_address' => 'nullable|string',
            'new_model' => 'nullable|string',
            'new_wifi_ssid' => 'nullable|string',
            'new_wifi_password' => 'nullable|string',
            'optical_power' => 'nullable|numeric',
            'old_device_condition' => 'nullable|in:good,damaged,rusak,berfungsi',
            'replacement_reason' => 'nullable|string',
            'work_order_id' => 'nullable|integer',
            'ticket_id' => 'nullable|integer',
            'customer_id' => 'nullable|integer',
            'photo_before_path' => 'nullable|string',
            'photo_after_path' => 'nullable|string',
            'digital_signature' => 'nullable|string',
            'notes' => 'nullable|string',
        ]);

        $user = $request->user();
        $oldSn = strtoupper(trim($validated['old_serial_number']));
        $newSn = strtoupper(trim($validated['new_serial_number']));

        $oldOnu = null;
        if (!empty($validated['old_onu_id'])) {
            $oldOnu = Onu::withoutGlobalScopes()->whereNull('deleted_at')->find((int) $validated['old_onu_id']);
        }
        if (!$oldOnu) {
            $oldOnu = Onu::withoutGlobalScopes()->where('serial_number', $oldSn)->first();
        }
        if (!$oldOnu && empty($validated['transaction_id'])) {
            return response()->json([
                'success' => false,
                'message' => "Perangkat ONT lama ({$oldSn}) tidak ditemukan.",
            ], 404);
        }

        $userResellerId = $user->getEffectiveResellerId();
        if ($userResellerId && $oldOnu && $oldOnu->reseller_id && (int) $oldOnu->reseller_id !== (int) $userResellerId) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak: Perangkat ONT bukan milik reseller/tenant Anda.'
            ], 403);
        }

        try {
            $result = app(\App\Services\ISP\OntLifecycleService::class)->executeSwap(array_merge($validated, [
                'old_onu_id' => $oldOnu?->id,
                'old_serial_number' => $oldSn,
                'new_serial_number' => $newSn,
            ]), $user);

            $newOnu = Onu::withoutGlobalScopes()->find($result['new_onu_id']);

            $this->bumpNetworkCache('devices', 'topology');

            return response()->json([
                'success' => true,
                'message' => "Penggantian ONT berhasil: [{$oldSn}] -> [{$newSn}]",
                'data' => [
                    'old_onu' => [
                        'serial_number' => $oldSn,
                        'status' => $result['old_status'],
                        'condition' => $result['old_condition'],
                    ],
                    'new_onu' => $newOnu ? $this->formatOnuDevice($newOnu) : null,
                    'customer_service_id' => $result['customer_service_id'],
                    'acs_provision_status' => $result['acs_provision_status'],
                    'ticket_resolved' => $result['ticket_resolved'],
                    'idempotent_replay' => $result['idempotent_replay'] ?? false,
                ],
            ]);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Dismantle ONT/ONU and equipment upon service termination.
     * Uses unified OntLifecycleService (shared with Web Portal Dismantle\Index.php).
     *
     * POST /api/mobile/network/devices/dismantle
     */
    public function dismantle(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'transaction_id' => 'nullable|string|max:100',
            'serial_number' => 'required|string',
            'dismantle_reason' => 'nullable|string',
            'device_condition' => 'required|in:good,damaged',
            'checklist' => 'nullable|array',
            'notes' => 'nullable|string',
            'work_order_id' => 'nullable|integer',
            'ticket_id' => 'nullable|integer',
            'photo_path' => 'nullable|string',
            'digital_signature' => 'nullable|string',
        ]);

        $user = $request->user();
        $sn = strtoupper(trim($validated['serial_number']));
        $wifiSecMode = $validated['wifi_security_mode'] ?? 'wpa2';

        if ($wifiSecMode !== 'open' && !empty($validated['wifi_password']) && strlen($validated['wifi_password']) < 8) {
            return response()->json([
                'success' => false,
                'message' => 'Password Wi-Fi minimal 8 karakter untuk mode keamanan WPA2/Mixed.',
            ], 422);
        }

        $onu = Onu::withoutGlobalScopes()->where('serial_number', $sn)->firstOrFail();

        $userResellerId = $user->getEffectiveResellerId();
        if ($userResellerId && $onu->reseller_id && (int) $onu->reseller_id !== (int) $userResellerId) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak: Perangkat ONT bukan milik reseller/tenant Anda.'
            ], 403);
        }

        try {
            $result = app(\App\Services\ISP\OntLifecycleService::class)->executeDismantle(array_merge($validated, [
                'onu_id' => $onu->id,
                'serial_number' => $sn,
            ]), $user);

            $this->bumpNetworkCache('devices', 'topology');

            return response()->json([
                'success' => true,
                'message' => "Perangkat ONT {$sn} berhasil ditarik (Dismantle).",
                'data' => [
                    'serial_number' => $result['serial_number'],
                    'status' => $result['status'],
                    'condition' => $result['condition'],
                    'device_condition' => $result['device_condition'],
                    'checklist' => $result['checklist'],
                    'customer_id' => $result['customer_id'],
                    'ticket_resolved' => $result['ticket_resolved'],
                    'idempotent_replay' => $result['idempotent_replay'] ?? false,
                ],
            ]);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Unified network topology for Web & Mobile map (OLT, ODC, Joint Closure, ODP, ONU).
     * GET /api/mobile/network/topology
     */
    public function topology(Request $request): JsonResponse
    {
        $user = $request->user();
        $effectiveResellerId = $user ? $user->getEffectiveResellerId() : null;
        $isReseller = ($effectiveResellerId !== null || ($user && $user->hasRole('reseller')));

        // Cache TTL menengah (120s): topologi berat (OLT/ODC/Closure/ODP/ONU) jarang berubah.
        $scopeKey = $user
            ? ('u' . $user->id . '-' . md5((string) $effectiveResellerId . '|' . (string) $user->branch_id))
            : 'guest';
        $cacheKey = 'mobile.network.topology.v' . $this->networkCacheVersion('topology')
            . '.' . $scopeKey . '.' . md5((string) $request->getQueryString());

        $cachedPayload = \Illuminate\Support\Facades\Cache::get($cacheKey);
        if (is_array($cachedPayload)) {
            return response()->json($cachedPayload)
                ->header('Cache-Control', 'private, max-age=120')
                ->header('Vary', 'Authorization');
        }

        // 1. OLTs (Hanya OLT aktif dan belum dihapus)
        $oltsQuery = Olt::withoutGlobalScope(\App\Traits\HasBranchScope::class)->whereNull('deleted_at')->where(function ($q) {
            $q->whereNull('status')->orWhereNotIn('status', ['inactive', 'deleted', 'disabled']);
        });
        // Unified photo URL formatter (handles Base64 Data URI, full URL, and relative storage path)
        $baseUrl = config('app.url') ?? '';
        $formatPhotos = function ($rawPhotos) {
            return array_values(array_filter(array_map(function ($p) {
                if (empty($p)) return null;
                $p = trim((string) $p);
                if (empty($p)) return null;
                // Preserve Data URIs intact: extract clean data:image/ or data:application/ even if prefixed
                $dataPos = strpos($p, 'data:image/');
                if ($dataPos === false) {
                    $dataPos = strpos($p, 'data:application/');
                }
                if ($dataPos !== false) {
                    return substr($p, $dataPos);
                }
                // If already a full HTTP(S) URL, keep it
                if (str_starts_with($p, 'http://') || str_starts_with($p, 'https://')) {
                    return $p;
                }
                // Ensure absolute storage URL
                $clean = ltrim(preg_replace('#^/?storage/#', '', $p), '/');
                return url('storage/' . $clean);
            }, (array) ($rawPhotos ?? []))));
        };

        $olts = $oltsQuery->get()->map(function (Olt $olt) use ($formatPhotos) {
            return [
                'id' => $olt->id,
                'type' => 'olt',
                'code' => $olt->code,
                'name' => $olt->name,
                'model' => $olt->model,
                'ip_address' => $olt->ip_address,
                'latitude' => $olt->latitude ? (float)$olt->latitude : null,
                'longitude' => $olt->longitude ? (float)$olt->longitude : null,
                'status' => $olt->status ?? 'active',
                'photos' => $formatPhotos($olt->photos),
                'address' => $olt->address ?? 'Lokasi POP / Server',
            ];
        });

        // 2. ODCs (Semua role diizinkan tampil sesuai instruksi)
        $odcsQuery = Odc::withoutGlobalScopes()->whereNull('deleted_at')->with(['olt:id,name,code', 'odps:id,odc_id']);
        $odcs = $odcsQuery->get()->map(function (Odc $odc) use ($formatPhotos) {
            $totalPorts = (int)($odc->port_count ?? 48);
            $connectedOdps = $odc->odps ? $odc->odps->count() : 0;
            $activePorts = max((int)($odc->active_port_count ?? 0), $connectedOdps);
            $availablePorts = max(0, $totalPorts - $activePorts);

            return [
                'id' => $odc->id,
                'type' => 'odc',
                'olt_id' => $odc->olt_id,
                'parent_odc_id' => $odc->parent_odc_id,
                'joint_closure_id' => $odc->joint_closure_id,
                'olt_name' => $odc->olt?->name ?? 'OLT Core',
                'code' => $odc->code,
                'name' => $odc->name,
                'latitude' => $odc->latitude ? (float)$odc->latitude : null,
                'longitude' => $odc->longitude ? (float)$odc->longitude : null,
                'port_count' => $totalPorts,
                'active_port_count' => $activePorts,
                'available_port_count' => $availablePorts,
                'odps_count' => $connectedOdps,
                'status' => $odc->status ?? 'active',
                'photos' => $formatPhotos($odc->photos),
                'address' => $odc->address ?? 'Kabinet Distribusi',
            ];
        });

        // 3. Joint Closures (Closure FO - Semua role diizinkan tampil)
        $closuresQuery = JointClosure::withoutGlobalScopes()->whereNull('deleted_at')->with(['odc:id,name,code', 'olt:id,name,code']);
        $closures = $closuresQuery->get()->map(function (JointClosure $jc) use ($formatPhotos) {
            return [
                'id' => $jc->id,
                'type' => 'closure',
                'odc_id' => $jc->odc_id,
                'odc_name' => $jc->odc?->name ?? '-',
                'olt_id' => $jc->olt_id,
                'olt_name' => $jc->olt?->name ?? '-',
                'parent_closure_id' => $jc->parent_closure_id,
                'pon_port' => $jc->pon_port,
                'code' => $jc->code,
                'name' => $jc->name,
                'closure_type' => $jc->type ?? 'Dome',
                'latitude' => $jc->latitude ? (float)$jc->latitude : null,
                'longitude' => $jc->longitude ? (float)$jc->longitude : null,
                'port_count' => (int)($jc->port_count ?? 24),
                'status' => $jc->status ?? 'active',
                'photos' => $formatPhotos($jc->photos),
                'address' => $jc->address ?? 'Sambungan Tiang / Handhole',
            ];
        });

        // 4. ODPs (Semua role diizinkan tampil - Data Akurat)
        $odpsQuery = Odp::withoutGlobalScopes()->whereNull('deleted_at')->with(['odc:id,name,code', 'onus:id,odp_id', 'jointClosure:id,name,code']);
        $odps = $odpsQuery->get()->map(function (Odp $odp) use ($formatPhotos) {
            $totalPorts = (int)($odp->port_count ?? 8);
            $onuCount = $odp->onus ? $odp->onus->count() : 0;
            $activePorts = max((int)($odp->active_port_count ?? 0), $onuCount);
            $availablePorts = max(0, $totalPorts - $activePorts);

            return [
                'id' => $odp->id,
                'type' => 'odp',
                'odc_id' => $odp->odc_id,
                'joint_closure_id' => $odp->joint_closure_id,
                'closure_name' => $odp->jointClosure?->name,
                'odc_name' => $odp->odc?->name ?? 'ODC Utama',
                'odc_code' => $odp->odc?->code ?? '-',
                'code' => $odp->code,
                'name' => $odp->name,
                'latitude' => $odp->latitude ? (float)$odp->latitude : null,
                'longitude' => $odp->longitude ? (float)$odp->longitude : null,
                'port_count' => $totalPorts,
                'active_port_count' => $activePorts,
                'available_port_count' => $availablePorts,
                'status' => $odp->status ?? 'active',
                'photos' => $formatPhotos($odp->photos),
                'address' => $odp->address ?? 'Tiang Distribusi',
            ];
        });

        // 5. ONUs (ONT Pelanggan) — dipaginasi: default 100 baris/halaman (maks 200),
        // menggantikan tarik 500 sekaligus sehingga payload peta lebih ringan.
        $onusPerPage = (int) $request->input('onu_per_page', $request->input('per_page', 100));
        $onusPerPage = min(200, max(1, $onusPerPage));
        $onusPage = max(1, (int) $request->input('onu_page', $request->input('page', 1)));

        $onusQuery = Onu::withoutGlobalScopes()->whereNull('onus.deleted_at')->with(['customerService.customer']);
        if ($isReseller) {
            $onusQuery->where('reseller_id', $effectiveResellerId);
        } elseif ($user && !$user->isSuperAdmin() && !empty($user->branch_id)) {
            $onusQuery->where(function ($q) use ($user) {
                $q->where('branch_id', $user->branch_id)->orWhereNull('branch_id')->orWhere('branch_id', 1);
            });
        }

        $onusPaginator = $onusQuery->orderByDesc('updated_at')->paginate($onusPerPage, ['*'], 'onu_page', $onusPage);

        $onus = $onusPaginator->getCollection()->map(function (Onu $onu) {
            $cust = $onu->customerService?->customer;
            $lat = $onu->latitude ?: ($cust?->latitude ?? null);
            $lng = $onu->longitude ?: ($cust?->longitude ?? null);

            return [
                'id' => $onu->id,
                'type' => 'onu',
                'odp_id' => $onu->odp_id,
                'olt_id' => $onu->olt_id,
                'serial_number' => $onu->serial_number,
                'code' => $onu->code ?: $onu->serial_number,
                'name' => $onu->name ?: ($cust?->name ?? 'ONT Pelanggan'),
                'customer_name' => $cust?->name ?? '-',
                'latitude' => $lat ? (float)$lat : null,
                'longitude' => $lng ? (float)$lng : null,
                'status' => $onu->status ?? 'offline',
                'rx_power_dbm' => $onu->rx_power_dbm,
                'address' => $cust?->address ?? '-',
            ];
        });

        $meta = [
            'onu_current_page' => $onusPaginator->currentPage(),
            'onu_last_page' => $onusPaginator->lastPage(),
            'onu_per_page' => $onusPaginator->perPage(),
            'onu_total' => $onusPaginator->total(),
            'onus_has_more' => $onusPaginator->hasMorePages(),
        ];

        $payload = [
            'success' => true,
            'message' => 'Topologi peta jaringan berhasil dimuat.',
            'summary' => [
                'olts_count' => $olts->count(),
                'odcs_count' => $odcs->count(),
                'closures_count' => $closures->count(),
                'odps_count' => $odps->count(),
                'onus_count' => $onus->count(),
            ],
            'meta' => $meta,
            'data' => [
                'olts' => $olts,
                'odcs' => $odcs,
                'closures' => $closures,
                'odps' => $odps,
                'onus' => $onus,
            ],
        ];

        \Illuminate\Support\Facades\Cache::put($cacheKey, $payload, 120);

        return response()->json($payload)
            ->header('Cache-Control', 'private, max-age=120')
            ->header('Vary', 'Authorization');
    }

    /**
     * Store new network node (ODP, Closure, ODC) with optional location photo.
     * POST /api/mobile/network/nodes/store
     */
    public function storeNode(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'type' => 'required|string|in:odp,closure,joint_closure,odc,olt',
            'code' => 'required|string|max:100',
            'name' => 'required|string|max:255',
            'latitude' => 'required|numeric',
            'longitude' => 'required|numeric',
            'address' => 'nullable|string|max:500',
            'port_count' => 'nullable|integer|min:1|max:512',
            'parent_id' => 'nullable|integer',
            'closure_type' => 'nullable|string|in:Dome,Inline,Wall Mount',
            'photo' => 'nullable|image|max:10240',
        ]);

        $effectiveResellerId = $user ? $user->getEffectiveResellerId() : null;
        $photos = [];

        $type = $validated['type'];
        $createdNode = null;

        if ($type === 'odp') {
            $createdNode = Odp::create([
                'code' => $validated['code'],
                'name' => $validated['name'],
                'latitude' => (string)$validated['latitude'],
                'longitude' => (string)$validated['longitude'],
                'address' => $validated['address'] ?? null,
                'port_count' => $validated['port_count'] ?? 8,
                'odc_id' => $validated['parent_id'] ?? null,
                'branch_id' => $user->branch_id,
                'reseller_id' => $effectiveResellerId,
                'photos' => $photos,
                'created_by' => $user->id,
            ]);
        } elseif ($type === 'closure' || $type === 'joint_closure') {
            $createdNode = JointClosure::create([
                'code' => $validated['code'],
                'name' => $validated['name'],
                'type' => $validated['closure_type'] ?? 'Dome',
                'latitude' => (string)$validated['latitude'],
                'longitude' => (string)$validated['longitude'],
                'address' => $validated['address'] ?? null,
                'port_count' => $validated['port_count'] ?? 24,
                'odc_id' => $validated['parent_id'] ?? null,
                'branch_id' => $user->branch_id,
                'reseller_id' => $effectiveResellerId,
                'photos' => $photos,
                'created_by' => $user->id,
            ]);
        } elseif ($type === 'odc') {
            $createdNode = Odc::create([
                'code' => $validated['code'],
                'name' => $validated['name'],
                'latitude' => (string)$validated['latitude'],
                'longitude' => (string)$validated['longitude'],
                'address' => $validated['address'] ?? null,
                'port_count' => $validated['port_count'] ?? 48,
                'olt_id' => $validated['parent_id'] ?? null,
                'branch_id' => $user->branch_id,
                'reseller_id' => $effectiveResellerId,
                'photos' => $photos,
                'created_by' => $user->id,
            ]);
        } elseif ($type === 'olt') {
            $createdNode = Olt::create([
                'code' => $validated['code'],
                'name' => $validated['name'],
                'latitude' => (string)$validated['latitude'],
                'longitude' => (string)$validated['longitude'],
                'address' => $validated['address'] ?? null,
                'port_count' => $validated['port_count'] ?? 8,
                'pon_port_count' => $validated['port_count'] ?? 8,
                'ip_address' => $request->input('ip_address') ?: '127.0.0.1',
                'host' => $request->input('ip_address') ?: '127.0.0.1',
                'model' => $request->input('model') ?: 'OLT Standalone',
                'branch_id' => $user->branch_id,
                'photos' => $photos,
                'created_by' => $user->id,
            ]);
        }

        if ($createdNode && $request->hasFile('photo')) {
            $photoTarget = ($type === 'closure' || $type === 'joint_closure') ? 'closure' : $type;
            \App\Services\ISP\NodePhotoService::attachPhoto($createdNode, $request->file('photo'), $photoTarget, true);
            $createdNode->refresh();
        }

        // Flush GIS cache if exists
        try {
            if (class_exists(\App\Livewire\Gis\GisMap::class) && method_exists(\App\Livewire\Gis\GisMap::class, 'flushCache')) {
                \App\Livewire\Gis\GisMap::flushCache();
            }
        } catch (\Throwable $e) {
            // Ignore cache flush failures
        }

        $this->bumpNetworkCache('topology');

        $formattedNode = [
            'id' => $createdNode->id,
            'type' => ($type === 'joint_closure' ? 'closure' : $type),
            'code' => $createdNode->code,
            'name' => $createdNode->name,
            'latitude' => (float) $createdNode->latitude,
            'longitude' => (float) $createdNode->longitude,
            'address' => $createdNode->address ?? '',
            'port_count' => (int) ($createdNode->port_count ?? 8),
            'active_port_count' => 0,
            'available_port_count' => (int) ($createdNode->port_count ?? 8),
            'photos' => array_values(array_filter((array) ($createdNode->photos ?? []))),
            'status' => 'active',
        ];

        return response()->json([
            'success' => true,
            'message' => 'Titik ' . strtoupper($type) . ' berhasil didaftarkan.',
            'data' => $formattedNode,
        ], 201);
    }

    /**
     * Upload / Append photo documentation to existing node.
     * POST /api/mobile/network/nodes/{type}/{id}/photo
     */
    public function uploadNodePhoto(Request $request, string $type, int $id): JsonResponse
    {
        $request->validate([
            'photo' => 'required|image|max:12288',
        ]);

        $file = $request->file('photo');

        $node = match(strtolower($type)) {
            'odp' => Odp::withoutGlobalScopes()->find($id),
            'closure', 'joint_closure' => JointClosure::withoutGlobalScopes()->find($id),
            'odc' => Odc::withoutGlobalScopes()->find($id),
            'olt' => Olt::withoutGlobalScopes()->find($id),
            default => null,
        };

        if (!$node) {
            return response()->json(['success' => false, 'message' => 'Node perangkat tidak ditemukan.'], 404);
        }

        $photoTarget = ($type === 'closure' || $type === 'joint_closure') ? 'closure' : $type;
        $res = \App\Services\ISP\NodePhotoService::attachPhoto($node, $file, $photoTarget, true);

        $this->bumpNetworkCache('topology');

        return response()->json([
            'success' => true,
            'message' => 'Foto dokumentasi lokasi berhasil disimpan.',
            'photo_url' => $res['dataUri'] ?: $res['relUrl'],
            'all_photos' => $res['photos'],
        ]);
    }

    /**
     * Delete all photos attached to network node.
     * DELETE /api/mobile/network/nodes/{type}/{id}/photo
     */
    public function deleteNodePhoto(Request $request, string $type, int $id): JsonResponse
    {
        $node = match(strtolower($type)) {
            'odp' => Odp::withoutGlobalScopes()->find($id),
            'closure', 'joint_closure' => JointClosure::withoutGlobalScopes()->find($id),
            'odc' => Odc::withoutGlobalScopes()->find($id),
            'olt' => Olt::withoutGlobalScopes()->find($id),
            default => null,
        };

        if (!$node) {
            return response()->json(['success' => false, 'message' => 'Node perangkat tidak ditemukan.'], 404);
        }

        \App\Services\ISP\NodePhotoService::deletePhotos($node);

        $this->bumpNetworkCache('topology');

        return response()->json([
            'success' => true,
            'message' => 'Foto dokumentasi node berhasil dihapus.',
            'all_photos' => [],
        ]);
    }

    /**
     * Show detail of single network node (ODP, ODC, Closure, OLT).
     * GET /api/mobile/network/nodes/{type}/{id}
     */
    public function showNode(Request $request, string $type, int $id): JsonResponse
    {
        $node = match(strtolower($type)) {
            'odp' => Odp::withoutGlobalScopes()->find($id),
            'closure', 'joint_closure' => JointClosure::withoutGlobalScopes()->find($id),
            'odc' => Odc::withoutGlobalScopes()->find($id),
            'olt' => Olt::withoutGlobalScopes()->find($id),
            default => null,
        };

        if (!$node) {
            return response()->json(['success' => false, 'message' => 'Node perangkat tidak ditemukan.'], 404);
        }

        $data = $node->toArray();
        $data['address'] = $node->address ?? '';
        $data['code'] = $node->code ?? '';
        $data['name'] = $node->name ?? '';
        $data['latitude'] = (string)($node->latitude ?? '');
        $data['longitude'] = (string)($node->longitude ?? '');
        $data['port_count'] = (int)($node->port_count ?? 8);
        $data['type'] = $node->type ?? 'Dome';
        $data['photos'] = is_array($node->photos) ? $node->photos : (is_string($node->photos) ? (json_decode($node->photos, true) ?: []) : []);

        return response()->json([
            'success' => true,
            'message' => 'Detail node ' . strtoupper($type) . ' berhasil dimuat.',
            'data' => $data,
        ]);
    }

    /**
     * Update network node attributes and optional photo.
     * POST /api/mobile/network/nodes/{type}/{id}/update
     */
    public function updateNode(Request $request, string $type, int $id): JsonResponse
    {
        $node = match(strtolower($type)) {
            'odp' => Odp::withoutGlobalScopes()->find($id),
            'closure', 'joint_closure' => JointClosure::withoutGlobalScopes()->find($id),
            'odc' => Odc::withoutGlobalScopes()->find($id),
            'olt' => Olt::withoutGlobalScopes()->find($id),
            default => null,
        };

        if (!$node) {
            return response()->json(['success' => false, 'message' => 'Node perangkat tidak ditemukan.'], 404);
        }

        if ($request->filled('name')) $node->name = $request->input('name');
        if ($request->filled('code')) $node->code = $request->input('code');
        if ($request->filled('latitude')) $node->latitude = (string)$request->input('latitude');
        if ($request->filled('longitude')) $node->longitude = (string)$request->input('longitude');
        if ($request->has('address')) $node->address = $request->input('address');
        if ($request->filled('port_count')) $node->port_count = (int)$request->input('port_count');
        if ($request->has('description')) $node->description = $request->input('description');
        if ($request->filled('status')) $node->status = $request->input('status');

        if ($type === 'olt') {
            if ($request->filled('ip_address')) {
                $node->ip_address = $request->input('ip_address');
                $node->host = $request->input('ip_address');
            }
            if ($request->filled('model')) $node->model = $request->input('model');
            if ($request->filled('pon_port_count')) {
                $node->pon_port_count = (int)$request->input('pon_port_count');
                $node->port_count = (int)$request->input('pon_port_count');
            }
        } elseif ($type === 'odp') {
            if ($request->filled('odc_id')) $node->odc_id = $request->input('odc_id');
            if ($request->filled('color')) $node->color = $request->input('color');
        } elseif ($type === 'odc') {
            if ($request->filled('olt_id')) $node->olt_id = $request->input('olt_id');
        } elseif ($type === 'closure' || $type === 'joint_closure') {
            if ($request->filled('closure_type')) $node->type = $request->input('closure_type');
            if ($request->filled('type') && in_array($request->input('type'), ['Dome', 'Inline', 'Wall Mount'])) {
                $node->type = $request->input('type');
            }
        }

        if ($request->hasFile('photo')) {
            $photoTarget = ($type === 'closure' || $type === 'joint_closure') ? 'closure' : $type;
            \App\Services\ISP\NodePhotoService::attachPhoto($node, $request->file('photo'), $photoTarget, true);
        }

        $node->save();

        \Illuminate\Support\Facades\Cache::forget('gis_map_data');
        \Illuminate\Support\Facades\Cache::forget('gis_map_nodes');

        $this->bumpNetworkCache('topology');

        return response()->json([
            'success' => true,
            'message' => 'Data titik ' . strtoupper($type) . ' berhasil diperbarui.',
            'data' => $node,
        ]);
    }

    /**
     * Update device (customer / ONU) coordinates and ODP connection.
     * POST /api/mobile/network/devices/location
     */
    public function updateDeviceLocation(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'device_id' => 'required|string',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'odp_id' => 'nullable|integer',
            'odp_name' => 'nullable|string',
        ]);

        $deviceId = $validated['device_id'];
        $lat = isset($validated['latitude']) ? (string)$validated['latitude'] : null;
        $lng = isset($validated['longitude']) ? (string)$validated['longitude'] : null;
        $odpId = $validated['odp_id'] ?? null;
        $odpName = $validated['odp_name'] ?? null;

        if (!$odpId && !empty($odpName)) {
            $odpId = Odp::withoutGlobalScopes()->where('name', $odpName)->value('id');
        }

        $customer = null;
        $onu = null;
        $acsDevice = null;

        $devParts = explode('-', $deviceId);
        $candidateSn = end($devParts);

        if (str_starts_with($deviceId, 'cust-')) {
            $cId = (int)substr($deviceId, 5);
            $customer = Customer::withoutGlobalScopes()->find($cId);
        } elseif (str_starts_with($deviceId, 'onu-')) {
            $oId = (int)substr($deviceId, 4);
            $onu = Onu::withoutGlobalScopes()->find($oId);
        } elseif (is_numeric($deviceId)) {
            $customer = Customer::withoutGlobalScopes()->find((int)$deviceId);
            if (!$customer) {
                $onu = Onu::withoutGlobalScopes()->find((int)$deviceId);
            }
        } else {
            $onu = Onu::withoutGlobalScopes()->where('serial_number', $deviceId)
                ->orWhere('serial_number', $candidateSn)
                ->first();

            $acsDevice = \App\Models\ACS\ACSDevice::withoutGlobalScopes()
                ->where('uuid', $deviceId)
                ->orWhere('serial_number', $deviceId)
                ->orWhere('serial_number', $candidateSn)
                ->first();

            if (!$onu && $acsDevice && $acsDevice->onu_id) {
                $onu = Onu::withoutGlobalScopes()->find($acsDevice->onu_id);
            }

            if (!$customer && $acsDevice && $acsDevice->customer_service_id) {
                $cs = CustomerService::withoutGlobalScopes()->find($acsDevice->customer_service_id);
                $customer = $cs?->customer;
            }

            if (!$customer) {
                $customer = Customer::withoutGlobalScopes()->where('code', $deviceId)
                    ->orWhere('code', $candidateSn)
                    ->first();
            }
        }

        if ($customer) {
            if ($lat !== null && $lng !== null) {
                $customer->latitude = $lat;
                $customer->longitude = $lng;
                $customer->save();
            }

            $cs = $customer->customerServices()->first();
            if ($cs && $cs->onu) {
                $onu = $cs->onu;
            }
        }

        if ($onu) {
            if ($lat !== null && $lng !== null) {
                $onu->latitude = $lat;
                $onu->longitude = $lng;
            }
            if ($odpId) {
                $onu->odp_id = $odpId;
            }
            $onu->save();

            if (!$customer && $lat !== null && $lng !== null) {
                $linkedCs = CustomerService::where('onu_id', $onu->id)->first();
                if ($linkedCs && $linkedCs->customer) {
                    $linkedCs->customer->latitude = $lat;
                    $linkedCs->customer->longitude = $lng;
                    $linkedCs->customer->save();
                }
            }
        }

        if ($acsDevice) {
            $acsDevice->latitude = $lat;
            $acsDevice->longitude = $lng;
            if ($odpId) {
                $acsDevice->odp_id = $odpId;
            }
            $acsDevice->save();
        }

        if (!$customer && !$onu && !$acsDevice) {
            return response()->json([
                'success' => false,
                'message' => 'Perangkat/Pelanggan tidak ditemukan dengan ID: ' . $deviceId,
            ], 404);
        }

        \Illuminate\Support\Facades\Cache::forget('gis_map_data');
        \Illuminate\Support\Facades\Cache::forget('gis_map_nodes');

        $this->bumpNetworkCache('devices', 'topology');

        return response()->json([
            'success' => true,
            'message' => 'Titik lokasi berhasil disimpan secara permanen ke database.',
            'data' => [
                'device_id' => $deviceId,
                'latitude' => $lat,
                'longitude' => $lng,
                'odp_id' => $odpId,
                'customer_id' => $customer?->id,
                'onu_id' => $onu?->id,
            ],
        ]);
    }
}
