<?php

namespace App\Services\Pelanggan;

use App\Enums\UserRole;
use App\Models\ISP\HotspotUser;
use App\Models\ISP\PPPoEUser;
use App\Repositories\ISP\HotspotUserRepository;
use App\Repositories\ISP\PPPoEUserRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Src\Domain\Pelanggan\Events\UserReactivatedEvent;

class IsolirService
{
    public function __construct(
        protected PPPoEUserRepository $pppoeRepository,
        protected HotspotUserRepository $hotspotRepository,
    ) {}

    protected function unionBaseQuery(?string $search, array $filters): Builder
    {
        $customerTable = \Illuminate\Support\Facades\Schema::hasTable('customers') ? 'customers' : 'members';
        $isSqlite = DB::connection()->getDriverName() === 'sqlite';
        $pppoeDisplayId = $isSqlite ? "('P-' || pppoe_users.id)" : "CONCAT('P-', pppoe_users.id)";
        $hotspotDisplayId = $isSqlite ? "('H-' || hotspot_users.id)" : "CONCAT('H-', hotspot_users.id)";

        $pppoe = PPPoEUser::withoutGlobalScopes()
            ->leftJoin('customer_services as cs_p', 'pppoe_users.customer_service_id', '=', 'cs_p.id')
            ->leftJoin("{$customerTable} as m_p", 'cs_p.customer_id', '=', 'm_p.id')
            ->leftJoin('service_profiles as sp_p', 'pppoe_users.service_profile_id', '=', 'sp_p.id')
            ->leftJoin('invoices as inv_p', function ($j) {
                // Scope invoice ke layanan terkait (customer_service_id) agar tidak salah
                // mengambil invoice layanan lain pada pelanggan multi-layanan; invoice legacy
                // tanpa tautan layanan tetap dicocokkan via customer_id.
                $j->whereIn('inv_p.status', ['unpaid', 'pending', 'overdue', 'partial'])
                  ->where(function ($q) {
                      $q->whereColumn('inv_p.customer_service_id', '=', 'cs_p.id')
                        ->orWhere(function ($q2) {
                            $q2->whereNull('inv_p.customer_service_id')
                               ->whereColumn('inv_p.customer_id', '=', 'm_p.id');
                        });
                  });
            })
            ->where(function($q) {
                $q->whereIn('pppoe_users.status', ['suspended', 'suspend'])
                  ->orWhereNotNull('pppoe_users.suspended_at')
                  ->orWhereIn('cs_p.status', ['suspended', 'suspend'])
                  ->orWhereNotNull('cs_p.suspended_at');
            })
            ->select([
                DB::raw("'pppoe' as source_type"),
                'pppoe_users.id as id',
                DB::raw("{$pppoeDisplayId} as display_id"),
                'pppoe_users.username',
                'm_p.name as customer_name',
                'm_p.phone as customer_phone',
                'm_p.id as customer_id',
                'sp_p.name as package_name',
                DB::raw("NULL as router_name"),
                'pppoe_users.status',
                DB::raw("'Non pembayaran / Billing' as alasan"),
                'pppoe_users.suspended_at as since_isolir',
                'inv_p.due_date as last_due_date',
                'pppoe_users.service_profile_id as package_id',
                DB::raw("NULL as router_id"),
                // Reseller yang memiliki customer (bukan created_by — created_by adalah siapa yang input)
                'pppoe_users.reseller_id as sales_id',
                'pppoe_users.reseller_id as reseller_id',
                DB::raw("NULL as wilayah_id"),
                'pppoe_users.suspended_at',
            ]);

        $hotspot = HotspotUser::withoutGlobalScopes()
            ->leftJoin('customer_services as cs_h', 'hotspot_users.customer_service_id', '=', 'cs_h.id')
            ->leftJoin("{$customerTable} as m_h", 'cs_h.customer_id', '=', 'm_h.id')
            ->leftJoin('service_profiles as sp_h', 'hotspot_users.service_profile_id', '=', 'sp_h.id')
            ->leftJoin('invoices as inv_h', function ($j) {
                // Scope invoice ke layanan terkait (customer_service_id) agar tidak salah
                // mengambil invoice layanan lain pada pelanggan multi-layanan; invoice legacy
                // tanpa tautan layanan tetap dicocokkan via customer_id.
                $j->whereIn('inv_h.status', ['unpaid', 'pending', 'overdue', 'partial'])
                  ->where(function ($q) {
                      $q->whereColumn('inv_h.customer_service_id', '=', 'cs_h.id')
                        ->orWhere(function ($q2) {
                            $q2->whereNull('inv_h.customer_service_id')
                               ->whereColumn('inv_h.customer_id', '=', 'm_h.id');
                        });
                  });
            })
            ->where(function($q) {
                $q->whereIn('hotspot_users.status', ['suspended', 'suspend'])
                  ->orWhereNotNull('hotspot_users.suspended_at')
                  ->orWhereIn('cs_h.status', ['suspended', 'suspend'])
                  ->orWhereNotNull('cs_h.suspended_at');
            })
            ->select([
                DB::raw("'hotspot' as source_type"),
                'hotspot_users.id as id',
                DB::raw("{$hotspotDisplayId} as display_id"),
                'hotspot_users.username',
                'm_h.name as customer_name',
                'm_h.phone as customer_phone',
                'm_h.id as customer_id',
                'sp_h.name as package_name',
                DB::raw("NULL as router_name"),
                'hotspot_users.status',
                DB::raw("'Non pembayaran / Billing' as alasan"),
                'hotspot_users.suspended_at as since_isolir',
                'inv_h.due_date as last_due_date',
                'hotspot_users.service_profile_id as package_id',
                DB::raw("NULL as router_id"),
                // Reseller yang memiliki customer (bukan created_by — created_by adalah siapa yang input)
                'hotspot_users.reseller_id as sales_id',
                'hotspot_users.reseller_id as reseller_id',
                DB::raw("NULL as wilayah_id"),
                'hotspot_users.suspended_at',
            ]);

        if (\Illuminate\Support\Facades\Auth::check() && \Illuminate\Support\Facades\Auth::user()->hasRole(UserRole::Reseller->value)) {
            // Reseller hanya bisa lihat customer miliknya berdasarkan reseller_id
            $pppoe->where('pppoe_users.reseller_id', \Illuminate\Support\Facades\Auth::id());
            $hotspot->where('hotspot_users.reseller_id', \Illuminate\Support\Facades\Auth::id());
        }

        return $pppoe->unionAll($hotspot);
    }

    public function list(
        ?string $search,
        array $filters,
        string $sort,
        string $dir,
        int $page,
        int $perpage
    ): LengthAwarePaginator {
        $union = $this->unionBaseQuery($search, $filters);

        $sortCol = match ($sort) {
            'username' => 'username',
            'customer_name' => 'customer_name',
            'package_name' => 'package_name',
            'status' => 'status',
            'alasan' => 'alasan',
            'since_isolir' => 'since_isolir',
            'last_due_date' => 'last_due_date',
            default => 'since_isolir',
        };
        $sortDir = strtolower($dir) === 'asc' ? 'asc' : 'desc';

        $wrapped = DB::query()->from(DB::raw("({$union->toSql()}) as iso"))
            ->mergeBindings($union->getQuery());

        if (!empty($search)) {
            $wrapped->where(function ($sq) use ($search) {
                $sq->where('username', 'like', "%{$search}%")
                   ->orWhere('customer_name', 'like', "%{$search}%")
                   ->orWhere('customer_phone', 'like', "%{$search}%")
                   ->orWhere('package_name', 'like', "%{$search}%");
            });
        }

        if (!empty($filters['package_id'])) {
            $wrapped->where('package_id', $filters['package_id']);
        }
        if (!empty($filters['sales_id'])) {
            $wrapped->where('sales_id', $filters['sales_id']);
        }
        if (!empty($filters['reseller_id'])) {
            $wrapped->where('reseller_id', $filters['reseller_id']);
        }
        if (!empty($filters['start_date'])) {
            $wrapped->whereDate('since_isolir', '>=', $filters['start_date']);
        }
        if (!empty($filters['end_date'])) {
            $wrapped->whereDate('since_isolir', '<=', $filters['end_date']);
        }

        $wrapped->orderBy($sortCol, $sortDir);

        return $wrapped->paginate($perpage, ['*'], 'page', $page);
    }

    public function summary(): array
    {
        $pppoeBase = PPPoEUser::withoutGlobalScopes()->where(function($q) {
            $q->whereIn('pppoe_users.status', ['suspended', 'suspend'])
              ->orWhereNotNull('pppoe_users.suspended_at')
              ->orWhereHas('customerService', fn($cs) => $cs->withoutGlobalScopes()->whereIn('status', ['suspended', 'suspend'])->orWhereNotNull('suspended_at'));
        });
        $hotspotBase = HotspotUser::withoutGlobalScopes()->where(function($q) {
            $q->whereIn('hotspot_users.status', ['suspended', 'suspend'])
              ->orWhereNotNull('hotspot_users.suspended_at')
              ->orWhereHas('customerService', fn($cs) => $cs->withoutGlobalScopes()->whereIn('status', ['suspended', 'suspend'])->orWhereNotNull('suspended_at'));
        });

        if (\Illuminate\Support\Facades\Auth::check() && \Illuminate\Support\Facades\Auth::user()->hasRole(UserRole::Reseller->value)) {
            $userId = method_exists(\Illuminate\Support\Facades\Auth::user(), 'getEffectiveResellerId')
                ? \Illuminate\Support\Facades\Auth::user()->getEffectiveResellerId()
                : \Illuminate\Support\Facades\Auth::id();
            // Scope berdasarkan reseller_id, bukan created_by
            $pppoeBase->where('reseller_id', $userId);
            $hotspotBase->where('reseller_id', $userId);
        }

        $total = (clone $pppoeBase)->count() + (clone $hotspotBase)->count();

        $today = (clone $pppoeBase)->whereDate('suspended_at', today())->count()
               + (clone $hotspotBase)->whereDate('suspended_at', today())->count();

        $longestPppoe = (clone $pppoeBase)->min('suspended_at');
        $longestHotspot = (clone $hotspotBase)->min('suspended_at');
        $longest = collect([$longestPppoe, $longestHotspot])->filter()->min();
        $terlama = '-';
        if ($longest) {
            $carbonLongest = \Illuminate\Support\Carbon::parse($longest);
            $diffDays = max(0, (int) abs(now()->diffInDays($carbonLongest)));
            $diffHours = max(0, (int) abs(now()->diffInHours($carbonLongest)));
            $terlama = $diffDays > 0 ? "{$diffDays} hari" : "{$diffHours} jam";
        }

        return [
            'total' => $total,
            'today' => $today,
            'terlama' => $terlama,
        ];
    }

    public function bulkActivate(array $ids): int
    {
        return DB::transaction(function () use ($ids) {
            $count = 0;
            foreach ($ids as $displayId) {
                [$type, $id] = $this->parseDisplayId($displayId);
                if ($type && $id && $this->reactivateUserInternal($type, $id)) {
                    $count++;
                }
            }
            return $count;
        });
    }

    public function parseDisplayId(mixed $raw): array
    {
        $s = (string)$raw;
        if (str_starts_with($s, 'P-')) {
            return ['pppoe', (int) substr($s, 2)];
        }
        if (str_starts_with($s, 'H-')) {
            return ['hotspot', (int) substr($s, 2)];
        }
        if (is_numeric($s)) {
            return ['pppoe', (int)$s];
        }
        return [null, null];
    }

    public function reactivateUser(int|string $id): bool
    {
        return DB::transaction(function () use ($id) {
            [$type, $realId] = $this->parseDisplayId($id);
            if (!$type || !$realId) {
                return false;
            }
            return $this->reactivateUserInternal($type, $realId);
        });
    }

    protected function reactivateUserInternal(string $type, int $id): bool
    {
        $userId = auth()->id() ?? 0;

        try {
            if ($type === 'pppoe') {
                $user = PPPoEUser::find($id);
                if (!$user) {
                    return false;
                }
                $user->update([
                    'status' => 'active',
                    'suspended_at' => null,
                    'updated_by' => $userId,
                ]);
                $customerId = $user->customer?->id ?? null;
                if ($user->customer_service_id) {
                    $cs = \App\Models\Customer\CustomerService::find($user->customer_service_id);
                    if ($cs) {
                        $cs->update(['status' => 'active', 'suspended_at' => null]);
                        $this->syncCustomerActiveStatus($cs->customer_id);
                    }
                }
                try {
                    app(\App\Services\ISP\PPPoEService::class)->provisionToMikrotik($user);
                } catch (\Throwable $e) {
                    Log::warning('Provision reactivate PPPoE to Mikrotik failed', ['err' => $e->getMessage()]);
                }
            } else {
                $user = HotspotUser::find($id);
                if (!$user) {
                    return false;
                }
                $user->update([
                    'status' => 'active',
                    'suspended_at' => null,
                    'updated_by' => $userId,
                ]);
                $customerId = $user->customer?->id ?? null;
                if ($user->customer_service_id) {
                    $cs = \App\Models\Customer\CustomerService::find($user->customer_service_id);
                    if ($cs) {
                        $cs->update(['status' => 'active', 'suspended_at' => null]);
                        $this->syncCustomerActiveStatus($cs->customer_id);
                    }
                }
                try {
                    app(\App\Services\ISP\HotspotService::class)->provisionToMikrotik($user);
                } catch (\Throwable $e) {
                    Log::warning('Provision reactivate Hotspot to Mikrotik failed', ['err' => $e->getMessage()]);
                }
            }

            try {
                Event::dispatch(new UserReactivatedEvent(
                    userId: $id,
                    userType: $type,
                    customerId: $customerId,
                    reactivatedBy: $userId,
                ));
            } catch (\Throwable $e) {
                Log::warning('UserReactivatedEvent dispatch failed', ['err' => $e->getMessage()]);
            }

            return true;
        } catch (\Throwable $e) {
            Log::error('Reactivate user failed', ['type' => $type, 'id' => $id, 'err' => $e->getMessage()]);
            return false;
        }
    }

    /**
     * Pulihkan status Customer ke 'active' hanya bila tidak ada lagi layanan
     * (CustomerService) yang masih suspended. Mencegah pelanggan multi-layanan
     * ditandai aktif padahal layanan lain masih terisolir.
     */
    protected function syncCustomerActiveStatus(?int $customerId): void
    {
        if (!$customerId) {
            return;
        }

        $stillSuspended = \App\Models\Customer\CustomerService::withoutGlobalScopes()
            ->where('customer_id', $customerId)
            ->where('status', 'suspended')
            ->exists();

        if (!$stillSuspended) {
            \App\Models\CRM\Customer::where('id', $customerId)->update(['status' => 'active']);
        }
    }

    public function kickUserSession(mixed $displayId): bool
    {
        [$type, $id] = $this->parseDisplayId($displayId);
        if (!$type || !$id) return false;

        try {
            if ($type === 'pppoe') {
                $user = PPPoEUser::find($id);
                if ($user) {
                    app(\App\Services\ISP\PPPoEService::class)->kickActiveSession($user);
                    return true;
                }
            } else {
                $user = HotspotUser::find($id);
                if ($user) {
                    app(\App\Services\ISP\HotspotService::class)->kickActiveSession($user);
                    return true;
                }
            }
        } catch (\Throwable $e) {
            Log::error('Kick user session failed', ['type' => $type, 'id' => $id, 'err' => $e->getMessage()]);
        }
        return false;
    }

    public function sendWaBulk(array $ids): int
    {
        $count = 0;
        $users = collect($ids)->map(fn($raw) => $this->parseDisplayId($raw))
            ->filter(fn($pair) => $pair[0] !== null);

        foreach ($users as [$type, $id]) {
            $phone = null;
            if ($type === 'pppoe') {
                $u = PPPoEUser::with('customer')->find($id);
                $phone = $u?->customer?->phone ?? null;
            } else {
                $u = HotspotUser::with('customer')->find($id);
                $phone = $u?->customer?->phone ?? null;
            }
            if ($phone) {
                $count++;
            }
        }
        return $count;
    }

    public function exportCsv($rows): \Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        $filename = 'isolir_' . date('Ymd_His') . '.csv';
        $path = storage_path('app/private/' . $filename);

        $handle = fopen($path, 'w+');
        fputcsv($handle, [
            'Tipe', 'Username', 'Nama Pelanggan', 'Paket', 'Router', 'Status',
            'Alasan', 'Sejak Isolir', 'Jatuh Tempo Terakhir',
        ]);

        foreach ($rows as $r) {
            fputcsv($handle, [
                strtoupper($r->source_type ?? '-'),
                $r->username,
                $r->customer_name,
                $r->package_name,
                $r->router_name ?? '-',
                $r->status,
                $r->alasan,
                $r->since_isolir ? (is_string($r->since_isolir) ? $r->since_isolir : \Illuminate\Support\Carbon::parse($r->since_isolir)->format('d/m/Y H:i')) : '',
                $r->last_due_date ? (is_string($r->last_due_date) ? $r->last_due_date : \Illuminate\Support\Carbon::parse($r->last_due_date)->format('d/m/Y')) : '',
            ]);
        }
        fclose($handle);

        return response()->download($path, $filename)->deleteFileAfterSend(true);
    }
}
