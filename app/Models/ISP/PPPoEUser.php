<?php

namespace App\Models\ISP;

use App\Models\Billing\Subscription;
use App\Models\Customer\CustomerService;
use App\Models\ISP\ServiceProfile;
use App\Models\ISP\RadiusAccounting;
use App\Models\Provisioning\IpAllocation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class PPPoEUser extends Model
{
    use \App\Traits\HasBranchScope, \App\Traits\HasResellerScope;
    use HasFactory, SoftDeletes;

    protected $table = 'pppoe_users';

    protected $fillable = [
        'uuid', 'username', 'password', 'customer_service_id', 'service_profile_id',
        'ip_allocation_id', 'router_id', 'odp_id', 'port_number', 'mac_address',
        'static_ip', 'status', 'billing_cycle', 'setup_fee', 'payment_status',
        'reseller_id', 'branch_id', 'session_timeout', 'idle_timeout', 'simultaneous_use',
        'framed_pool', 'address_list', 'expires_at', 'activated_at', 'suspended_at',
        'terminated_at', 'created_by', 'updated_by',
    ];

    protected $casts = [
        'activated_at' => 'datetime', 'suspended_at' => 'datetime',
        'terminated_at' => 'datetime', 'expires_at' => 'datetime',
    ];

    public function customerService() { return $this->belongsTo(CustomerService::class); }
    public function serviceProfile()  { return $this->belongsTo(ServiceProfile::class); }
    public function ipAllocation()    { return $this->belongsTo(IpAllocation::class); }
    public function router()          { return $this->belongsTo(Router::class); }
    public function odp()             { return $this->belongsTo(\App\Models\ISP\Odp::class); }
    public function createdBy()       { return $this->belongsTo(User::class, 'created_by'); }
    public function updatedBy()       { return $this->belongsTo(User::class, 'updated_by'); }
    public function reseller()        { return $this->belongsTo(User::class, 'reseller_id'); }
    public function branch()          { return $this->belongsTo(\App\Models\Master\Branch::class, 'branch_id'); }
    public function radiusAccountings() { return $this->hasMany(RadiusAccounting::class, 'pppoe_user_id'); }

    public function customer()
    {
        return $this->hasOneThrough(
            \App\Models\CRM\Customer::class, CustomerService::class,
            'id', 'id', 'customer_service_id', 'customer_id'
        )->select('customers.*');
    }

    public function getRealCustomerAttribute()
    {
        return $this->customerService?->customer ?? $this->customer;
    }

    public function getOnuDeviceAttribute(): ?array
    {
        $cs = $this->customerService;
        if ($cs) {
            if ($cs->onu && !empty(trim((string)$cs->onu->serial_number))) {
                return [
                    'sn' => trim((string)$cs->onu->serial_number),
                    'acs_device_id' => $cs->acsDevice?->id ?? $cs->onu->acsDevice?->id,
                    'onu' => $cs->onu,
                ];
            }
            if ($cs->acsDevice && !empty(trim((string)$cs->acsDevice->serial_number))) {
                return [
                    'sn' => trim((string)$cs->acsDevice->serial_number),
                    'acs_device_id' => $cs->acsDevice->id,
                    'onu' => $cs->onu,
                ];
            }
        }

        $cust = $this->real_customer;
        if ($cust && $cust->onu_device) {
            return $cust->onu_device;
        }

        return null;
    }

    public function subscription()
    {
        return $this->hasOneThrough(
            Subscription::class, CustomerService::class,
            'id', 'customer_service_id', 'customer_service_id', 'id'
        );
    }

    public function getDueDateAttribute(): ?string
    {
        return $this->customerService?->due_date;
    }

    protected static function booted()
    {
        static::creating(function ($model) {
            if (!empty($model->customer_service_id)) {
                $cs = \App\Models\Customer\CustomerService::withoutGlobalScopes()->find($model->customer_service_id);
                if (empty($model->reseller_id)) {
                    $model->reseller_id = $cs?->reseller_id ?? $cs?->customer?->reseller_id;
                }
                if (empty($model->branch_id)) {
                    $model->branch_id = $cs?->branch_id ?? $cs?->customer?->branch_id;
                }
            }
        });

        static::deleted(function ($model) {
            // SSOT cascade: menghapus user PPPoE (halaman ISP, bulk, maupun reseller)
            // otomatis menonaktifkan layanan pelanggan terkait dengan soft delete
            // CustomerService. Customer & tagihan tetap utuh.
            if ($model->isForceDeleting() || empty($model->customer_service_id)) {
                return;
            }
            $cs = \App\Models\Customer\CustomerService::withoutGlobalScopes()
                ->find($model->customer_service_id);
            if ($cs && !$cs->trashed()) {
                $cs->delete();
            }
        });

        static::restoring(function ($model) {
            // Simetri cascade: pulihkan layanan pelanggan bila ikut terhapus bersama
            // user ini. Memakai query builder (bukan $cs->restore()) agar tidak
            // rekursi dengan CustomerService::restoring yang memulihkan user ISP.
            if (empty($model->customer_service_id)) {
                return;
            }
            \App\Models\Customer\CustomerService::withoutGlobalScopes()
                ->withTrashed()
                ->where('id', $model->customer_service_id)
                ->whereNotNull('deleted_at')
                ->update(['deleted_at' => null]);
        });
    }

    public const SESSION_FRESH_MINUTES = 10;

    public function scopeWhereOnline($query)
    {
        $freshThreshold = now()->subMinutes(self::SESSION_FRESH_MINUTES);
        $pollThreshold = now()->subMinutes(5);

        return $query->where(function ($q) use ($freshThreshold, $pollThreshold) {
            $q->whereExists(function ($aq) {
                $aq->select(\Illuminate\Support\Facades\DB::raw(1))
                    ->from('ppp_active_sessions')
                    ->whereColumn('ppp_active_sessions.name', 'pppoe_users.username');
            })->orWhere(function ($nonPolled) use ($freshThreshold, $pollThreshold) {
                $nonPolled->where(function ($rp) use ($pollThreshold) {
                    $rp->whereNull('pppoe_users.router_id')
                        ->orWhereNotExists(function ($rq) use ($pollThreshold) {
                            $rq->select(\Illuminate\Support\Facades\DB::raw(1))
                                ->from('routers')
                                ->whereColumn('routers.id', 'pppoe_users.router_id')
                                ->where('routers.last_seen_at', '>=', $pollThreshold);
                        });
                })->where(function ($sub) use ($freshThreshold) {
                    $sub->whereExists(function ($oq) use ($freshThreshold) {
                        $oq->select(\Illuminate\Support\Facades\DB::raw(1))
                            ->from('online_sessions')
                            ->where('online_sessions.protocol', 'pppoe')
                            ->whereColumn('online_sessions.username', 'pppoe_users.username')
                            ->where('online_sessions.last_seen_at', '>=', $freshThreshold);
                    })->orWhereHas('radiusAccountings', function ($rq) use ($freshThreshold) {
                        $rq->whereNull('acct_stop_time')
                            ->where(function ($tq) use ($freshThreshold) {
                                $tq->where('received_at', '>=', $freshThreshold)
                                    ->orWhere('updated_at', '>=', $freshThreshold)
                                    ->orWhere('created_at', '>=', $freshThreshold);
                            });
                    });
                });
            });
        });
    }

    public function getIsOnlineAttribute()
    {
        $rawUname = trim((string)$this->username);
        if ($rawUname === '') {
            return false;
        }
        $stripped = str_contains($rawUname, '@') ? explode('@', $rawUname)[0] : $rawUname;

        // 1. Cek sesi aktif langsung dari polling router MikroTik (Paling akurat)
        if (\App\Models\ISP\PppActiveSession::where('name', 'like', $rawUname)
            ->orWhere('name', 'like', $stripped)
            ->exists()) {
            return true;
        }

        // Jika router milik user ini baru saja di-poll (<= 5 menit) dan tidak ada di ppp_active_sessions,
        // MikroTik mengonfirmasi user sedang OFFLINE (abaikan sisa cache/accounting).
        if (!empty($this->router_id)) {
            $routerFreshlyPolled = \App\Models\ISP\Router::withoutGlobalScopes()
                ->where('id', $this->router_id)
                ->where('last_seen_at', '>=', now()->subMinutes(5))
                ->exists();
            if ($routerFreshlyPolled) {
                return false;
            }
        }

        $freshThreshold = now()->subMinutes(self::SESSION_FRESH_MINUTES);

        // 2. Cek unified online_sessions store hanya yang masih fresh (<= 10 menit)
        if (\Illuminate\Support\Facades\DB::table('online_sessions')
            ->where('protocol', 'pppoe')
            ->where('last_seen_at', '>=', $freshThreshold)
            ->where(function ($q) use ($rawUname, $stripped) {
                $q->where('username', 'like', $rawUname)->orWhere('username', 'like', $stripped);
            })->exists()) {
            return true;
        }

        // 3. Cek sesi RADIUS accounting yang masih aktif dan fresh (update dalam 10 menit terakhir)
        return $this->radiusAccountings()
            ->whereNull('acct_stop_time')
            ->where(function ($q) use ($freshThreshold) {
                $q->where('received_at', '>=', $freshThreshold)
                  ->orWhere('updated_at', '>=', $freshThreshold)
                  ->orWhere('created_at', '>=', $freshThreshold);
            })
            ->exists()
            || \App\Models\ISP\RadiusAccounting::where(function($q) use ($rawUname, $stripped) {
                $q->where('username', 'like', $rawUname)->orWhere('username', 'like', $stripped);
            })->whereNull('acct_stop_time')
              ->where(function ($q) use ($freshThreshold) {
                  $q->where('received_at', '>=', $freshThreshold)
                    ->orWhere('updated_at', '>=', $freshThreshold)
                    ->orWhere('created_at', '>=', $freshThreshold);
              })
              ->exists();
    }

    public function getIpAddressAttribute(): ?string
    {
        // 1. Static IP explicitly configured
        if (!empty($this->static_ip)) {
            return $this->static_ip;
        }

        // 2. IP Allocation assigned
        if ($this->relationLoaded('ipAllocation') && !empty($this->ipAllocation?->ip_address)) {
            return $this->ipAllocation->ip_address;
        }

        // 3. Eager loaded activeSession from MikroTik polling
        if ($this->relationLoaded('activeSession') && !empty($this->activeSession?->address)) {
            return $this->activeSession->address;
        }

        $rawUname = trim((string)$this->username);
        if ($rawUname === '') {
            return null;
        }
        $stripped = str_contains($rawUname, '@') ? explode('@', $rawUname)[0] : $rawUname;

        // 4. Query active session directly with robust matching
        $active = \App\Models\ISP\PppActiveSession::where(function($q) use ($rawUname, $stripped) {
            $q->where('name', $rawUname)
              ->orWhere('name', $stripped)
              ->orWhere('name', 'like', $rawUname)
              ->orWhere('name', 'like', $stripped)
              ->orWhere('name', 'like', "{$stripped}@%");
        })
        ->whereNotNull('address')
        ->where('address', '!=', '')
        ->where('address', '!=', '0.0.0.0')
        ->orderByDesc('id')
        ->first();
        if ($active?->address) {
            return $active->address;
        }

        // Jika router milik user baru saja di-poll dan tidak ada activeSession, jangan fallback ke cache lama
        if (!empty($this->router_id)) {
            $routerFreshlyPolled = \App\Models\ISP\Router::withoutGlobalScopes()
                ->where('id', $this->router_id)
                ->where('last_seen_at', '>=', now()->subMinutes(5))
                ->exists();
            if ($routerFreshlyPolled) {
                return null;
            }
        }

        // Jika user terkonfirmasi offline di MikroTik, jangan tampilkan IP dinamis dari sisa tabel lama
        $freshThreshold = now()->subMinutes(self::SESSION_FRESH_MINUTES);

        // 5. Query unified online_sessions store yang masih fresh
        $online = \App\Models\ISP\OnlineSession::where('protocol', 'pppoe')
            ->where('last_seen_at', '>=', $freshThreshold)
            ->where(function($q) use ($rawUname, $stripped) {
                if ($this->id) {
                    $q->where('pppoe_user_id', $this->id)
                      ->orWhere('customer_service_id', $this->customer_service_id);
                }
                $q->orWhere('username', $rawUname)
                  ->orWhere('username', $stripped)
                  ->orWhere('username', 'like', $rawUname)
                  ->orWhere('username', 'like', $stripped)
                  ->orWhere('username', 'like', "{$stripped}@%");
            })
            ->where(function($q) {
                $q->whereNotNull('address')->where('address', '!=', '')->where('address', '!=', '0.0.0.0')
                  ->orWhere(function($sq) {
                      $sq->whereNotNull('ip_address')->where('ip_address', '!=', '')->where('ip_address', '!=', '0.0.0.0');
                  });
            })
            ->orderByDesc('id')
            ->first();
        if (!empty($online?->address)) {
            return $online->address;
        }
        if (!empty($online?->ip_address)) {
            return $online->ip_address;
        }

        // 6. Eager loaded latest RADIUS accounting if active & fresh
        $latestAcctTime = $this->latestAccounting?->received_at ?? $this->latestAccounting?->updated_at ?? $this->latestAccounting?->created_at;
        if ($this->relationLoaded('latestAccounting')
            && !empty($this->latestAccounting?->framed_ip_address)
            && empty($this->latestAccounting?->acct_stop_time)
            && $latestAcctTime && $latestAcctTime->gte($freshThreshold)) {
            return $this->latestAccounting->framed_ip_address;
        }

        // 7. Active fresh RADIUS accounting record
        $radiusAcct = $this->radiusAccountings()
            ->whereNull('acct_stop_time')
            ->where(function ($q) use ($freshThreshold) {
                $q->where('received_at', '>=', $freshThreshold)
                    ->orWhere('updated_at', '>=', $freshThreshold)
                    ->orWhere('created_at', '>=', $freshThreshold);
            })
            ->whereNotNull('framed_ip_address')
            ->where('framed_ip_address', '!=', '')
            ->where('framed_ip_address', '!=', '0.0.0.0')
            ->orderByDesc('id')
            ->first();
        if ($radiusAcct?->framed_ip_address) {
            return $radiusAcct->framed_ip_address;
        }

        $fallbackRa = \App\Models\ISP\RadiusAccounting::where(function($q) use ($rawUname, $stripped) {
            $q->where('username', $rawUname)
              ->orWhere('username', $stripped)
              ->orWhere('username', 'like', $rawUname)
              ->orWhere('username', 'like', $stripped)
              ->orWhere('username', 'like', "{$stripped}@%");
        })
        ->whereNull('acct_stop_time')
        ->where(function ($q) use ($freshThreshold) {
            $q->where('received_at', '>=', $freshThreshold)
                ->orWhere('updated_at', '>=', $freshThreshold)
                ->orWhere('created_at', '>=', $freshThreshold);
        })
        ->whereNotNull('framed_ip_address')
        ->where('framed_ip_address', '!=', '')
        ->where('framed_ip_address', '!=', '0.0.0.0')
        ->orderByDesc('id')
        ->first();
        if ($fallbackRa?->framed_ip_address) {
            return $fallbackRa->framed_ip_address;
        }

        return null;
    }

    public function getResolvedRouterAttribute()
    {
        return $this->router 
            ?? $this->activeSession?->router 
            ?? $this->customerService?->router;
    }

    public function getResolvedServiceProfileAttribute()
    {
        return $this->serviceProfile 
            ?? $this->customerService?->serviceProfile;
    }

    public function activeSession()
    {
        return $this->hasOne(\App\Models\ISP\PppActiveSession::class, 'name', 'username')->latestOfMany('id');
    }

    public function latestAccounting()
    {
        return $this->hasOne(\App\Models\ISP\RadiusAccounting::class, 'username', 'username')->latestOfMany('id');
    }
}

