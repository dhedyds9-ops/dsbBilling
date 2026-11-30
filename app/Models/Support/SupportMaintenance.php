<?php

namespace App\Models\Support;

use App\Models\CRM\Customer;
use App\Models\User;
use App\Traits\HasBranchScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SupportMaintenance extends Model
{
    use HasFactory, HasBranchScope;

    protected $table = 'support_maintenances';

    protected $fillable = [
        'branch_id',
        'asset_id',
        'ticket_id',
        'customer_id',
        'customer_name',
        'customer_phone',
        'customer_address',
        'title',
        'type',
        'source',
        'status',
        'priority',
        'device_type',
        'device_id',
        'device_name',
        'location_name',
        'latitude',
        'longitude',
        'scheduled_date',
        'scheduled_time',
        'is_recurring',
        'recurrence_interval_days',
        'recurrence_period',
        'last_recurring_run_at',
        'next_scheduled_date',
        'parent_maintenance_id',
        'completed_at',
        'assigned_to',
        'notes',
        'checklist',
        'checklist_results',
        'measurements',
        'inspection_result',
        'has_critical_issue',
        'corrective_ticket_id',
        'corrective_work_order_id',
        'recommendations',
        'before_photos',
        'after_photos',
        'resolution_notes',
        'qc_verified_by',
        'qc_verified_at',
        'qc_notes',
        'sla_due_at',
        'sla_started_at',
        'sla_target_minutes',
        'sla_status',
        'estimated_hours',
        'rejection_reason',
        'acknowledged_at',
        'acknowledged_by',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'scheduled_date' => 'date',
        'next_scheduled_date' => 'date',
        'is_recurring' => 'boolean',
        'recurrence_interval_days' => 'integer',
        'last_recurring_run_at' => 'datetime',
        'completed_at' => 'datetime',
        'qc_verified_at' => 'datetime',
        'sla_due_at' => 'datetime',
        'sla_started_at' => 'datetime',
        'sla_target_minutes' => 'integer',
        'estimated_hours' => 'float',
        'checklist' => 'array',
        'checklist_results' => 'array',
        'measurements' => 'array',
        'has_critical_issue' => 'boolean',
        'latitude' => 'float',
        'longitude' => 'float',
        'before_photos' => 'array',
        'after_photos' => 'array',
        'acknowledged_at' => 'datetime',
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
        return '24 Jam';
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Master\Branch::class, 'branch_id');
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Inventory\Asset::class, 'asset_id');
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class, 'ticket_id');
    }

    public function correctiveTicket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class, 'corrective_ticket_id');
    }

    public function correctiveWorkOrder(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Workforce\WorkOrder::class, 'corrective_work_order_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_maintenance_id');
    }

    public function recurringChildren(): HasMany
    {
        return $this->hasMany(self::class, 'parent_maintenance_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function qcVerifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'qc_verified_by');
    }

    public function acknowledgedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by');
    }

    public function workOrder(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(\App\Models\Workforce\WorkOrder::class, 'source_id')
            ->where('source_type', 'maintenance')
            ->latestOfMany();
    }

    public function workOrders(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(\App\Models\Workforce\WorkOrder::class, 'source_id')
            ->where('source_type', 'maintenance');
    }

    /**
     * Scope query untuk mencari histori maintenance berdasarkan aset atau perangkat.
     */
    public function scopeForDevice($query, string $deviceType, int|string $deviceId = null)
    {
        $q = $query->where('device_type', $deviceType);
        if ($deviceId !== null) {
            $q->where(function ($sub) use ($deviceId) {
                $sub->where('device_id', $deviceId)
                    ->orWhere('asset_id', $deviceId);
            });
        }
        return $q;
    }

    public function scopeForAsset($query, int $assetId)
    {
        return $query->where('asset_id', $assetId);
    }
}
