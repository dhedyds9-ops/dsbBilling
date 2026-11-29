<?php

namespace App\Models\CRM;

use App\Models\CRM\Contract;
use App\Models\CRM\Customer;
use App\Models\ISP\Onu;
use App\Models\ISP\Pop;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Installation extends Model
{
    use HasFactory, SoftDeletes, \App\Traits\HasBranchScope, \App\Traits\HasResellerScope;

    protected $fillable = [
        'uuid',
        'branch_id',
        'survey_id',
        'customer_id',
        'reseller_id',
        'customer_name',
        'customer_phone',
        'installation_address',
        'package_name',
        'package_id',
        'contract_id',
        'onu_id',
        'assigned_to',
        'technician_id',
        'technician_ids',
        'scheduled_at',
        'scheduled_date',
        'scheduled_time',
        'completed_at',
        'completed_by',
        'status',
        'priority',
        'pop_id',
        'odp_id',
        'odp_port',
        'latitude',
        'longitude',
        'onu_serial_number',
        'onu_mac_address',
        'router_model',
        'router_serial_number',
        'digital_signature',
        'optical_power',
        'dropcore_length_meters',
        'checklists',
        'photos',
        'notes',
        'rejection_reason',
        'acknowledged_at',
        'acknowledged_by',
        'created_by',
        'updated_by',
        'sla_due_at',
        'sla_started_at',
        'sla_target_minutes',
        'sla_status',
        'sla_warning_sent_at',
        'sla_breached_sent_at',
        'estimated_hours',
    ];

    protected $casts = [
        'scheduled_at' => 'datetime',
        'scheduled_date' => 'date',
        'completed_at' => 'datetime',
        'acknowledged_at' => 'datetime',
        'acknowledged_by' => 'integer',
        'odp_id' => 'integer',
        'odp_port' => 'integer',
        'dropcore_length_meters' => 'float',
        'photos' => 'array',
        'checklists' => 'array',
        'technician_ids' => 'array',
        'sla_due_at' => 'datetime',
        'sla_started_at' => 'datetime',
        'sla_target_minutes' => 'integer',
        'sla_warning_sent_at' => 'datetime',
        'sla_breached_sent_at' => 'datetime',
        'estimated_hours' => 'float',
    ];

    public function formatEstimatedDuration(): string
    {
        if ($this->estimated_hours) {
            $h = (float) $this->estimated_hours;
            return $h >= 24 ? round($h / 24, 1) . ' Hari' : ($h == (int)$h ? (int)$h : $h) . ' Jam';
        }
        if ($this->sla_target_minutes) {
            $m = (int) $this->sla_target_minutes;
            if ($m >= 1440) return round($m / 1440, 1) . ' Hari';
            if ($m >= 60) return round($m / 60, 1) . ' Jam';
            return $m . ' Menit';
        }
        return '24 Jam (1 Hari)';
    }

    protected static function booted()
    {
        static::creating(function ($model) {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid();
            }
        });

        static::saving(function ($model) {
            // Keep assigned_to and technician_id in sync
            if (!empty($model->assigned_to) && empty($model->technician_id)) {
                $model->technician_id = $model->assigned_to;
            } elseif (!empty($model->technician_id) && empty($model->assigned_to)) {
                $model->assigned_to = $model->technician_id;
            }

            // Keep scheduled_at and scheduled_date/time in sync
            if (!empty($model->scheduled_date)) {
                $time = $model->scheduled_time ?: '09:00:00';
                $dateStr = is_string($model->scheduled_date) ? $model->scheduled_date : $model->scheduled_date->format('Y-m-d');
                $model->scheduled_at = Carbon::parse($dateStr . ' ' . $time);
            } elseif (!empty($model->scheduled_at)) {
                $model->scheduled_date = $model->scheduled_at->format('Y-m-d');
                $model->scheduled_time = $model->scheduled_at->format('H:i');
            }
        });

        // Cascading deletion: when installation is deleted, also delete associated work orders regardless of scopes
        static::deleting(function ($model) {
            \App\Models\Workforce\WorkOrder::withoutGlobalScopes()
                ->where('installation_id', $model->id)
                ->orWhere(function ($sub) use ($model) {
                    $sub->where('source_type', 'installation')
                        ->where('source_id', $model->id);
                })
                ->delete();
        });
    }

    /**
     * Batalkan instalasi dan sinkronisasikan status SPK terkait.
     */
    public function cancel(?string $reason = null, ?int $userId = null): bool
    {
        $this->status = 'canceled';
        if ($reason) {
            $this->rejection_reason = $reason;
            $this->notes = $this->notes ? ($this->notes . "\n[DIBATALKAN]: " . $reason) : ("[DIBATALKAN]: " . $reason);
        }
        $saved = $this->save();

        if ($saved) {
            \App\Models\Workforce\WorkOrder::withoutGlobalScopes()
                ->where('installation_id', $this->id)
                ->orWhere(function ($sub) {
                    $sub->where('source_type', 'installation')
                        ->where('source_id', $this->id);
                })
                ->update([
                    'status' => \App\Services\Workforce\WorkOrderStateMachine::STATUS_CANCELLED,
                ]);
        }

        return $saved;
    }

    public function survey()
    {
        return $this->belongsTo(Survey::class);
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function branch()
    {
        return $this->belongsTo(\App\Models\Master\Branch::class, 'branch_id');
    }

    public function reseller()
    {
        return $this->belongsTo(User::class, 'reseller_id');
    }

    public function package()
    {
        return $this->belongsTo(\App\Models\ISP\ServiceProfile::class, 'package_id');
    }

    public function contract()
    {
        return $this->belongsTo(Contract::class);
    }

    public function onu()
    {
        return $this->belongsTo(Onu::class);
    }

    public function assignedTo()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function technician()
    {
        return $this->belongsTo(User::class, 'technician_id');
    }

    public function completedBy()
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    /**
     * Dapatkan semua teknisi yang ditugaskan (Lead + Tim Partner)
     */
    public function assignedTechnicians(): \Illuminate\Database\Eloquent\Collection
    {
        $ids = is_array($this->technician_ids) ? $this->technician_ids : [];
        if (!empty($this->technician_id) && !in_array($this->technician_id, $ids)) {
            $ids[] = $this->technician_id;
        }
        if (!empty($this->assigned_to) && !in_array($this->assigned_to, $ids)) {
            $ids[] = $this->assigned_to;
        }

        if (empty($ids)) {
            return new \Illuminate\Database\Eloquent\Collection();
        }

        return User::withoutGlobalScopes()->whereIn('id', $ids)->get();
    }

    public function pop()
    {
        return $this->belongsTo(Pop::class, 'pop_id');
    }

    public function odp()
    {
        return $this->belongsTo(\App\Models\ISP\Odp::class, 'odp_id');
    }

    public function acknowledgedBy()
    {
        return $this->belongsTo(User::class, 'acknowledged_by');
    }

    public function checklists()
    {
        return $this->hasMany(InstallationChecklist::class);
    }

    public function materials()
    {
        return $this->hasMany(MaterialUsage::class);
    }

    public function workOrder(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(\App\Models\Workforce\WorkOrder::class, 'installation_id')->latestOfMany();
    }

    public function workOrders(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(\App\Models\Workforce\WorkOrder::class, 'installation_id');
    }

    public function qualityControl()
    {
        return $this->hasOne(QualityControl::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function getCustomerDisplayNameAttribute(): string
    {
        if (!empty($this->customer_name)) {
            return $this->customer_name;
        }
        if ($this->customer?->name) {
            return $this->customer->name;
        }
        if ($this->survey?->prospect?->name) {
            return $this->survey->prospect->name;
        }
        if ($this->contract?->customer?->name) {
            return $this->contract->customer->name;
        }
        return 'Pelanggan #' . $this->id;
    }

    public function getTechnicianDisplayNameAttribute(): string
    {
        $techs = $this->assignedTechnicians();
        if ($techs->isNotEmpty()) {
            return $techs->pluck('name')->implode(', ');
        }
        if ($this->assignedTo?->name) {
            return $this->assignedTo->name;
        }
        if ($this->technician?->name) {
            return $this->technician->name;
        }
        return '-';
    }

    public function getWhatsappAttribute(): ?string
    {
        $raw = $this->customer_phone ?: ($this->customer?->phone ?: $this->survey?->prospect?->phone);
        return \App\Services\Support\CustomerFieldSanitizer::cleanPhone($raw);
    }

    public function getCleanAddressAttribute(): ?string
    {
        $raw = $this->installation_address ?: ($this->customer?->address ?: $this->survey?->address ?: $this->survey?->prospect?->address);
        return \App\Services\Support\CustomerFieldSanitizer::cleanAddress($raw);
    }
}
