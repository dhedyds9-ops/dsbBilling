<?php

namespace App\Models\ISP;

use App\Livewire\Gis\GisMap;
use App\Services\Adapters\Provisioning\Contracts\OltDriverInterface;
use App\Services\Adapters\Provisioning\OltRegistry;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Olt extends Model
{
    use \App\Traits\HasBranchScope;
    use HasFactory, SoftDeletes;

    protected static function booted()
    {
        static::saving(function ($model) {
            if (!empty($model->ip_address)) {
                $model->ip_address = trim($model->ip_address);
            }
            if (array_key_exists('web_url', $model->getAttributes())) {
                $trimmedUrl = trim((string) ($model->web_url ?? ''));
                $model->web_url = $trimmedUrl !== '' ? $trimmedUrl : null;
            }
            if (!empty($model->host)) {
                $model->host = trim($model->host);
            }
            if (!empty($model->serial_number)) {
                $model->serial_number = strtoupper(trim($model->serial_number));
            }
            if (!empty($model->code)) {
                $model->code = trim($model->code);
            }
            if (!empty($model->name)) {
                $model->name = trim($model->name);
            }
            if (!empty($model->snmp_version)) {
                $model->snmp_version = preg_replace('/^v/i', '', trim($model->snmp_version));
            }
            if (!empty($model->username)) {
                $model->username = trim($model->username);
            }
            if (!empty($model->latitude)) {
                $model->latitude = trim($model->latitude);
            }
            if (!empty($model->longitude)) {
                $model->longitude = trim($model->longitude);
            }
            if (!empty($model->address)) {
                $model->address = trim($model->address);
            }
        });

        static::saved(function ($model) {
            GisMap::flushCache();
            if ($model->wasChanged('branch_id') && !empty($model->branch_id)) {
                // Otomatis sinkronkan seluruh ONU dan ODC di bawah OLT ini ke cabang baru
                Onu::withoutGlobalScopes()
                    ->where('olt_id', $model->id)
                    ->update(['branch_id' => $model->branch_id]);
                Odc::withoutGlobalScopes()
                    ->where('olt_id', $model->id)
                    ->update(['branch_id' => $model->branch_id]);
            }
        });

        static::deleted(function ($model) {
            GisMap::flushCache();
            try {
                Onu::withoutGlobalScopes()
                    ->where('olt_id', $model->id)
                    ->update([
                        'status' => 'inactive',
                        'rx_power_dbm' => null,
                        'tx_power_dbm' => null,
                    ]);
            } catch (\Throwable) {}
        });

        static::restored(function () {
            GisMap::flushCache();
        });
    }

    protected $fillable = [
        'branch_id',
        'pop_id',
        'vendor_id',
        'code',
        'name',
        'description',
        'model',
        'pon_type',
        'serial_number',
        'ip_address',
        'web_url',
        'username',
        'password',
        'zabbix_host_id',
        'enable_secret',
        'port_count',
        'pon_port_count',
        'active_port_count',
        'onu_capacity',
        'onu_active_count',
        'latitude',
        'longitude',
        'address',
        'host',
        'snmp_version',
        'snmp_port',
        'snmp_community_read',
        'snmp_community_write',
        'cli_port',
        'cli_mode',
        'status',
        'last_polled_at',
        'last_error',
        'uptime_text',
        'temperature',
        'firmware_version',
        'photos',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'port_count' => 'integer',
        'pon_port_count' => 'integer',
        'active_port_count' => 'integer',
        'onu_capacity' => 'integer',
        'onu_active_count' => 'integer',
        'snmp_port' => 'integer',
        'cli_port' => 'integer',
        'temperature' => 'float',
        'last_polled_at' => 'datetime',
        'photos' => 'array',
    ];

    protected $hidden = [
        'password',
        'zabbix_host_id',
        'enable_secret',
        'snmp_community_write',
    ];

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    public function scopeForReseller($query, $user = null)
    {
        $user = $user ?? auth()->user();
        if ($user && $user->hasRole('reseller')) {
            $ctx = \App\Services\Auth\ResellerScopeHelper::resolveContext($user);
            $resellerId = $ctx['reseller_id'];
            $branchId = $ctx['branch_id'];

            return $query->where(function ($q) use ($ctx, $resellerId, $branchId) {
                // 1. OLT berdasarkan Cabang Kantor (branch_id) & kata kunci wilayah (selalu aktif berdampingan)
                \App\Services\Auth\ResellerScopeHelper::applyOltTerritory($q, $ctx, 'olts');

                // 2. OLT yang dibuat langsung oleh reseller
                if ($resellerId) {
                    $q->orWhere('olts.created_by', $resellerId);
                }

                // 3. OLT yang membawahi ODC atau ODP di wilayah reseller
                $q->orWhereHas('odcs', function ($odcQ) use ($ctx, $resellerId) {
                    $odcQ->where(function ($sub) use ($ctx, $resellerId) {
                        \App\Services\Auth\ResellerScopeHelper::applyOdcTerritory($sub, $ctx, 'odcs');
                        if ($resellerId) {
                            $sub->orWhere('odcs.created_by', $resellerId);
                        }
                        $sub->orWhereHas('odps', function ($odpQ) use ($ctx, $resellerId) {
                            $odpQ->where(function ($oSub) use ($ctx, $resellerId) {
                                \App\Services\Auth\ResellerScopeHelper::applyOdpTerritory($oSub, $ctx, 'odps');
                                if ($resellerId) {
                                    $oSub->orWhere('odps.created_by', $resellerId);
                                }
                            });
                        });
                    });
                });

                // 4. OLT yang mensuplai ONU milik pelanggan reseller atau cabang reseller
                $q->orWhereHas('onus', function ($onuQ) use ($resellerId, $branchId) {
                    $onuQ->withoutGlobalScopes()->where(function ($sub) use ($resellerId, $branchId) {
                        if ($resellerId) {
                            \App\Services\Auth\ResellerScopeHelper::applyOnuOwnership($sub, $resellerId, 'onus');
                        }
                        if ($branchId) {
                            $sub->orWhere('onus.branch_id', $branchId);
                        }
                    });
                });
            });
        }
        return $query;
    }

    public function scopeReachable($query)
    {
        return $query->whereNotNull('ip_address');
    }

    public function pop()
    {
        return $this->belongsTo(Pop::class);
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class);
    }

    public function odcs()
    {
        return $this->hasMany(Odc::class);
    }

    public function onus()
    {
        return $this->hasMany(Onu::class);
    }

    public function networkInterfaces()
    {
        return $this->morphMany(NetworkInterface::class, 'device');
    }

    public function ponPorts()
    {
        return $this->hasMany(PonPort::class);
    }

    public function distributionLinks()
    {
        return $this->hasMany(DistributionLink::class);
    }

    public function powerSupplies()
    {
        return $this->morphMany(PowerSupply::class, 'device');
    }

    public function ups()
    {
        return $this->morphMany(Ups::class, 'device');
    }

    public function oltMetrics()
    {
        return $this->hasMany(OltMetric::class);
    }

    public function jointClosures()
    {
        return $this->hasMany(JointClosure::class);
    }

    public function onuSignals()
    {
        return $this->hasManyThrough(OnuSignal::class, Onu::class);
    }

    public function customerServices()
    {
        return $this->hasManyThrough(\App\Models\Customer\CustomerService::class, Onu::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(\App\Models\User::class, 'created_by');
    }

    public function updatedBy()
    {
        return $this->belongsTo(\App\Models\User::class, 'updated_by');
    }

    public function driver(): OltDriverInterface
    {
        return app(OltRegistry::class)->forOlt($this);
    }

    protected function occupancyPercent(): Attribute
    {
        return Attribute::make(
            get: function (): float {
                $cap = max(1, (int)$this->onu_capacity ?? ($this->pon_port_count * 64));
                return round(min(100, (($this->onu_active_count ?? 0) / $cap) * 100), 1);
            }
        );
    }

    public function isOnline(): Attribute
    {
        return Attribute::make(
            get: function (): bool {
                if (!$this->last_polled_at) {
                    return false;
                }
                return $this->last_polled_at->diffInMinutes(now()) <= 15;
            }
        );
    }

    /**
     * SSOT status OLT lintas UI (Web NOC /noc/olts, Web NOC /noc/olts/{id}, Mobile /api/mobile/network/olts).
     * ONLINE  : status active & polling terakhir <= 60 menit.
     * WARNING : aktif & ter-polling, tetapi suhu > 60°C.
     * UNKNOWN : aktif namun belum pernah di-polling.
     * OFFLINE : status bukan active, atau polling terakhir > 60 menit.
     */
    public function resolveStatusBadge(): string
    {
        if ($this->status !== 'active') {
            return 'OFFLINE';
        }
        if (!$this->last_polled_at) {
            return 'UNKNOWN';
        }
        if (abs($this->last_polled_at->diffInMinutes(now())) > 60) {
            return 'OFFLINE';
        }
        if ($this->temperature && $this->temperature > 60) {
            return 'WARNING';
        }
        return 'ONLINE';
    }

    /**
     * Kembalikan URL Web GUI eksternal yang valid (http:// atau https://), atau null.
     */
    public function getResolvedWebUrlAttribute(): ?string
    {
        $raw = trim((string) ($this->web_url ?? ''));
        if ($raw === '') {
            return null;
        }
        $scheme = strtolower((string) parse_url($raw, PHP_URL_SCHEME));
        if (!in_array($scheme, ['http', 'https'], true)) {
            return null;
        }
        return filter_var($raw, FILTER_VALIDATE_URL) !== false ? $raw : null;
    }

    public function branch()
    {
        return $this->belongsTo(\App\Models\Master\Branch::class);
    }
}


