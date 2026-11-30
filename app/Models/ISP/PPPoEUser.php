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

        // 2. Cek unified online_sessions store
        if (\Illuminate\Support\Facades\DB::table('online_sessions')
            ->where('protocol', 'pppoe')
            ->where(function ($q) use ($rawUname, $stripped) {
                $q->where('username', 'like', $rawUname)->orWhere('username', 'like', $stripped);
            })->exists()) {
            return true;
        }

        // 3. Cek sesi RADIUS accounting yang masih aktif dan fresh (update dalam 30 menit terakhir)
        $freshThreshold = now()->subMinutes(30);
        return $this->radiusAccountings()
            ->whereNull('acct_stop_time')
            ->where(function ($q) use ($freshThreshold) {
                $q->where('updated_at', '>=', $freshThreshold)
                  ->orWhere('received_at', '>=', $freshThreshold)
                  ->orWhere('created_at', '>=', $freshThreshold);
            })
            ->exists()
            || \App\Models\ISP\RadiusAccounting::where(function($q) use ($rawUname, $stripped) {
                $q->where('username', 'like', $rawUname)->orWhere('username', 'like', $stripped);
            })->whereNull('acct_stop_time')
              ->where(function ($q) use ($freshThreshold) {
                  $q->where('updated_at', '>=', $freshThreshold)
                    ->orWhere('received_at', '>=', $freshThreshold)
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

        // 5. Query unified online_sessions store
        $online = \App\Models\ISP\OnlineSession::where('protocol', 'pppoe')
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

        // 6. Eager loaded latest RADIUS accounting if active
        if ($this->relationLoaded('latestAccounting') && !empty($this->latestAccounting?->framed_ip_address) && empty($this->latestAccounting?->acct_stop_time)) {
            return $this->latestAccounting->framed_ip_address;
        }

        // 7. Active RADIUS accounting record
        $radiusAcct = $this->radiusAccountings()
            ->whereNull('acct_stop_time')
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

