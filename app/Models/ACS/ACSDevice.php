<?php

namespace App\Models\ACS;

use App\Models\Customer\CustomerService;
use App\Models\Inventory\Asset;
use App\Models\ISP\Onu;
use App\Models\ISP\Olt;
use App\Models\ISP\Pop;
use App\Models\ISP\Odp;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ACSDevice extends Model
{
    use HasFactory, \App\Traits\HasUserAreaScope, SoftDeletes;

    protected $table = 'acs_devices';

    protected $fillable = [
        'uuid',
        'serial_number',
        'mac_address',
        'oui',
        'manufacturer',
        'vendor_id',
        'model',
        'product_class',
        'hardware_version',
        'software_version',
        'firmware_version',
        'ip_address',
        'connection_request_url',
        'last_inform',
        'last_contact',
        'status',
        'customer_service_id',
        'asset_id',
        'onu_id',
        'olt_id',
        'pop_id',
        'odp_id',
        'latitude',
        'longitude',
        'signal',
        'uptime',
        'cpu',
        'memory',
        'temperature',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'last_inform' => 'datetime',
        'last_contact' => 'datetime',
        'uptime' => 'integer',
        'cpu' => 'float',
        'memory' => 'float',
        'temperature' => 'float',
        'latitude' => 'float',
        'longitude' => 'float',
    ];

    public function scopeOnline($query)
    {
        return $query->where('status', 'online');
    }

    public function scopeOffline($query)
    {
        return $query->where('status', 'offline');
    }

    public function scopeForReseller($query, $user = null)
    {
        $user = $user ?? auth()->user();

        // Option A: Akun customer diblokir total dari antarmuka GenieACS TR-069
        if ($user && ($user->hasRole('customer') || (method_exists($user, 'isCustomer') && $user->isCustomer()))) {
            return $query->whereRaw('0 = 1');
        }

        if ($user && ($user->hasRole('reseller') || (method_exists($user, 'isReseller') && $user->isReseller()))) {
            $ctx = \App\Services\Auth\ResellerScopeHelper::resolveContext($user);
            $resellerId = $ctx['reseller_id'];

            return $query->where(function ($q) use ($user, $ctx, $resellerId) {
                // 1. Perangkat yang BELUM terikat ke layanan pelanggan milik reseller mana pun.
                //    Mencakup device baru tanpa ONU maupun device yang sudah punya relasi ONU
                //    tetapi ONU-nya belum ditautkan ke pelanggan manapun.
                //    Kebijakan (user): perangkat "belum terikat" boleh dilihat & dikonfigurasi
                //    oleh reseller mana saja; yang disembunyikan hanyalah perangkat yang sudah
                //    terikat reseller lain (lihat pengecualian di blok 3).
                $q->where(function ($unassignedQ) {
                    $unassignedQ->whereNull('acs_devices.customer_service_id')
                        ->where(function ($onuQ) {
                            $onuQ->whereNull('acs_devices.onu_id')
                                ->orWhereDoesntHave('onu', function ($oq) {
                                    $oq->withoutGlobalScopes(['branch_isolation'])
                                        ->whereHas('customerService', function ($csQ) {
                                            $csQ->withoutGlobalScopes(['reseller_isolation', 'branch_isolation']);
                                        });
                                });
                        });
                });

                // 2. Kepemilikan langsung via CustomerService, ONU pelanggan, atau created_by
                if ($resellerId) {
                    $q->orWhere('acs_devices.created_by', $resellerId)
                      ->orWhereHas('customerService', function ($csQ) use ($resellerId) {
                          $csQ->withoutGlobalScopes(['reseller_isolation', 'branch_isolation'])
                              ->where(function ($sub) use ($resellerId) {
                                  $sub->where('customer_services.reseller_id', $resellerId)
                                      ->orWhere('customer_services.created_by', $resellerId)
                                      ->orWhereHas('customer', function ($cq) use ($resellerId) {
                                          $cq->withoutGlobalScopes(['reseller_isolation', 'branch_isolation'])
                                             ->where(function ($cSub) use ($resellerId) {
                                                 $cSub->where('customers.reseller_id', $resellerId)
                                                      ->orWhere('customers.created_by', $resellerId);
                                             });
                                      });
                              });
                      })
                      ->orWhereHas('onu', function ($onuQ) use ($resellerId) {
                          $onuQ->withoutGlobalScopes(['branch_isolation'])
                               ->where(function ($uSub) use ($resellerId) {
                                   \App\Services\Auth\ResellerScopeHelper::applyOnuOwnership($uSub, $resellerId, 'onus');
                               });
                      });
                }

                // 3. Relasi ke ONU / Serial Number / OLT / ODP di wilayah reseller
                //    (mengecualikan device yang sudah terikat ke pelanggan reseller lain)
                $q->orWhere(function ($terrQ) use ($user, $ctx, $resellerId) {
                    if ($resellerId) {
                        \App\Services\Auth\ResellerScopeHelper::excludeOtherResellersCustomers($terrQ, $resellerId);
                    }

                    $terrQ->where(function ($linkQ) use ($user, $ctx) {
                        $linkQ->whereHas('onu', function ($onuQ) use ($user) {
                            $onuQ->withoutGlobalScopes(['branch_isolation'])->forReseller($user);
                        })->orWhereIn(
                            'acs_devices.serial_number',
                            Onu::withoutGlobalScopes(['branch_isolation'])
                                ->forReseller($user)
                                ->whereNotNull('onus.serial_number')
                                ->where('onus.serial_number', '!=', '')
                                ->select('onus.serial_number')
                        );

                        if (\App\Services\Auth\ResellerScopeHelper::hasTerritory($ctx)) {
                            $linkQ->orWhereHas('olt', function ($oltQ) use ($ctx) {
                                $oltQ->where(function ($oSub) use ($ctx) {
                                    \App\Services\Auth\ResellerScopeHelper::applyOltTerritory($oSub, $ctx, 'olts');
                                });
                            })->orWhereHas('odp', function ($odpQ) use ($ctx) {
                                $odpQ->where(function ($pSub) use ($ctx) {
                                    \App\Services\Auth\ResellerScopeHelper::applyOdpTerritory($pSub, $ctx, 'odps');
                                });
                            });
                        }
                    });
                });
            });
        }
        return $query;
    }

    public function customerService()
    {
        return $this->belongsTo(CustomerService::class);
    }

    public function customer()
    {
        return $this->hasOneThrough(
            \App\Models\CRM\Customer::class,
            CustomerService::class,
            'id',
            'id',
            'customer_service_id',
            'customer_id'
        );
    }

    /**
     * Memo per-instans untuk accessor resolved_* agar tidak query berulang
     * dalam satu request/render (accessor ini dipakai beberapa kali per baris tabel).
     */
    protected array $acsResolvedMemo = [];

    /**
     * Invalidasi memo resolved_* saat atribut/relasi perangkat berubah
     * (mis. setelah refresh(), update(), atau eager-load relasi).
     */
    public function setRawAttributes(array $attributes, $sync = false)
    {
        $this->acsResolvedMemo = [];
        return parent::setRawAttributes($attributes, $sync);
    }

    public function setAttribute($key, $value)
    {
        $this->acsResolvedMemo = [];
        return parent::setAttribute($key, $value);
    }

    public function setRelation($relation, $value)
    {
        $this->acsResolvedMemo = [];
        return parent::setRelation($relation, $value);
    }

    public function unsetRelation($relation)
    {
        $this->acsResolvedMemo = [];
        return parent::unsetRelation($relation);
    }

    public function getResolvedCustomerAttribute()
    {
        if (array_key_exists('customer', $this->acsResolvedMemo)) {
            return $this->acsResolvedMemo['customer'];
        }

        return $this->acsResolvedMemo['customer'] = $this->computeResolvedCustomer();
    }

    protected function computeResolvedCustomer()
    {
        $user = auth()->user();
        $isReseller = $user && $user->hasRole('reseller');
        $resellerId = $isReseller ? ($user->getEffectiveResellerId() ?: $user->id) : null;

        $canShowCustomer = function ($customer) use ($isReseller, $resellerId): bool {
            if (!$customer) {
                return false;
            }
            if (!$isReseller) {
                return true;
            }
            return empty($customer->reseller_id)
                || (int) $customer->reseller_id === (int) $resellerId
                || (int) ($customer->created_by ?? 0) === (int) $resellerId;
        };

        if ($this->customer_service_id) {
            $cs = $this->relationLoaded('customerService') && $this->customerService
                ? $this->customerService
                : CustomerService::withoutGlobalScopes(['reseller_isolation', 'branch_isolation'])->find($this->customer_service_id);
            
            // Validasi: jika ACSDevice memiliki onu_id, pastikan customerService ini juga masih terhubung dengan ONU tersebut
            if ($cs && $this->onu_id && (int) ($cs->onu_id ?? 0) !== (int) $this->onu_id) {
                $cs = null;
            }

            if ($cs && $cs->customer_id) {
                $cust = $cs->relationLoaded('customer') && $cs->customer
                    ? $cs->customer
                    : \App\Models\CRM\Customer::withoutGlobalScopes(['reseller_isolation', 'branch_isolation'])->find($cs->customer_id);
                if ($canShowCustomer($cust)) {
                    return $cust;
                }
            }
        }

        $onu = $this->resolved_onu;

        if ($onu) {
            $cs = $onu->relationLoaded('customerService') && $onu->customerService
                ? $onu->customerService
                : CustomerService::withoutGlobalScopes(['reseller_isolation', 'branch_isolation'])->where('onu_id', $onu->id)->first();
            if ($cs && $cs->customer_id) {
                $cust = $cs->relationLoaded('customer') && $cs->customer
                    ? $cs->customer
                    : \App\Models\CRM\Customer::withoutGlobalScopes(['reseller_isolation', 'branch_isolation'])->find($cs->customer_id);
                if ($canShowCustomer($cust)) {
                    return $cust;
                }
            }
        }

        return null;
    }

    public function getResolvedOltAttribute(): ?Olt
    {
        if (array_key_exists('olt', $this->acsResolvedMemo)) {
            return $this->acsResolvedMemo['olt'];
        }

        return $this->acsResolvedMemo['olt'] = $this->computeResolvedOlt();
    }

    protected function computeResolvedOlt(): ?Olt
    {
        if ($this->relationLoaded('olt') && $this->olt) {
            return $this->olt;
        }
        if ($this->relationLoaded('onu') && $this->onu && $this->onu->olt) {
            return $this->onu->olt;
        }
        $resolvedOnu = $this->resolved_onu;
        return $resolvedOnu?->olt;
    }

    public function getResolvedOnuAttribute(): ?Onu
    {
        if (array_key_exists('onu', $this->acsResolvedMemo)) {
            return $this->acsResolvedMemo['onu'];
        }

        return $this->acsResolvedMemo['onu'] = $this->computeResolvedOnu();
    }

    protected function computeResolvedOnu(): ?Onu
    {
        if ($this->relationLoaded('onu') && $this->onu) {
            return $this->onu;
        }
        if (!empty($this->onu_id)) {
            return Onu::withoutGlobalScopes(['branch_isolation'])->find($this->onu_id);
        }
        if (!empty($this->serial_number)) {
            $snClean = trim((string)$this->serial_number);
            $onu = Onu::withoutGlobalScopes(['branch_isolation'])->where('serial_number', $snClean)->first();
            if ($onu) return $onu;

            // Huawei HEX (48575443) <-> ASCII (HWTC)
            if (str_starts_with(strtoupper($snClean), '48575443')) {
                $alt = 'HWTC' . substr($snClean, 8);
                $onu = Onu::withoutGlobalScopes(['branch_isolation'])->where('serial_number', $alt)->first();
                if ($onu) return $onu;
            } elseif (str_starts_with(strtoupper($snClean), 'HWTC')) {
                $alt = '48575443' . substr($snClean, 4);
                $onu = Onu::withoutGlobalScopes(['branch_isolation'])->where('serial_number', $alt)->first();
                if ($onu) return $onu;
            }

            // Fiberhome HEX (46485454) <-> ASCII (FHTT)
            if (str_starts_with(strtoupper($snClean), '46485454')) {
                $alt = 'FHTT' . substr($snClean, 8);
                $onu = Onu::withoutGlobalScopes(['branch_isolation'])->where('serial_number', $alt)->first();
                if ($onu) return $onu;
            } elseif (str_starts_with(strtoupper($snClean), 'FHTT')) {
                $alt = '46485454' . substr($snClean, 4);
                $onu = Onu::withoutGlobalScopes(['branch_isolation'])->where('serial_number', $alt)->first();
                if ($onu) return $onu;
            }

            // VSOL HEX (56534F4C) <-> ASCII (VSOL)
            if (str_starts_with(strtoupper($snClean), '56534F4C')) {
                $alt = 'VSOL' . substr($snClean, 8);
                $onu = Onu::withoutGlobalScopes(['branch_isolation'])->where('serial_number', $alt)->first();
                if ($onu) return $onu;
            } elseif (str_starts_with(strtoupper($snClean), 'VSOL')) {
                $alt = '56534F4C' . substr($snClean, 4);
                $onu = Onu::withoutGlobalScopes(['branch_isolation'])->where('serial_number', $alt)->first();
                if ($onu) return $onu;
            }

            // VSOL awalan 12345
            if (str_starts_with($snClean, '12345') && strlen($snClean) >= 12) {
                $alt = 'VSOL' . substr($snClean, -8);
                $onu = Onu::withoutGlobalScopes(['branch_isolation'])->where('serial_number', $alt)->first();
                if ($onu) return $onu;
            }

            // ZTE HEX (5A544547) <-> ASCII (ZTEG)
            if (str_starts_with(strtoupper($snClean), '5A544547')) {
                $alt = 'ZTEG' . substr($snClean, 8);
                $onu = Onu::withoutGlobalScopes(['branch_isolation'])->where('serial_number', $alt)->first();
                if ($onu) return $onu;
            } elseif (str_starts_with(strtoupper($snClean), 'ZTEG')) {
                $alt = '5A544547' . substr($snClean, 4);
                $onu = Onu::withoutGlobalScopes(['branch_isolation'])->where('serial_number', $alt)->first();
                if ($onu) return $onu;
            }
        }

        // Fallback pencocokan via MAC Address (sangat berguna untuk ZTE ONU & EPON)
        if (!empty($this->mac_address)) {
            $macClean = trim((string)$this->mac_address);
            $hexMac = preg_replace('/[^0-9A-Fa-f]/', '', $macClean);
            $onu = Onu::withoutGlobalScopes(['branch_isolation'])
                ->where('mac_address', $macClean)
                ->orWhere('mac_address', strtoupper($macClean))
                ->orWhere('mac_address', $hexMac)
                ->first();
            if ($onu) return $onu;
        }

        return null;
    }

    public function asset()
    {
        return $this->belongsTo(Asset::class);
    }

    public function onu()
    {
        return $this->belongsTo(Onu::class);
    }

    public function olt()
    {
        return $this->belongsTo(Olt::class);
    }

    public function pop()
    {
        return $this->belongsTo(Pop::class);
    }

    public function odp()
    {
        return $this->belongsTo(Odp::class);
    }

    public function vendor()
    {
        return $this->belongsTo(\App\Models\ISP\Vendor::class);
    }

    public function tasks()
    {
        return $this->hasMany(DeviceTask::class, 'acs_device_id');
    }

    public function alarms()
    {
        return $this->hasMany(ACSAlarm::class, 'acs_device_id');
    }

    public function logs()
    {
        return $this->hasMany(ACSLog::class, 'acs_device_id');
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
