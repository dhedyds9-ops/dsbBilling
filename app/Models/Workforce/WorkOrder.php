<?php

namespace App\Models\Workforce;

use App\Models\Master\Branch;
use App\Models\Support\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkOrder extends Model
{
    use HasFactory, \App\Traits\HasBranchScope, \App\Traits\HasResellerScope;

    protected $fillable = [
        'uuid',
        'company_id',
        'branch_id',
        'reseller_id',
        'type',
        'source_type',
        'source_id',
        'ticket_id',
        'installation_id',
        'customer_id',
        'assigned_to',
        'technician_ids',
        'status',
        'title',
        'description',
        'notes',
        'scheduled_at',
        'started_at',
        'completed_at',
        'approved_by',
        'approved_at',
        'priority',
        'optical_rx_power',
        'optical_tx_power',
        'latitude',
        'longitude',
        'customer_signature',
        'evidence_photos',
        'sla_due_at',
        'sla_started_at',
        'sla_target_minutes',
        'sla_status',
        'sla_warning_sent_at',
        'sla_breached_sent_at',
        'estimated_hours',
        'idempotency_key',
        'auto_close_status',
        'auto_close_notes',
        'auto_close_evaluated_at',
        'auto_close_results',
        'root_cause',
        'resolution_code',
        'rejection_reason',
        'acknowledged_at',
        'acknowledged_by',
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
    ];

    protected $casts = [
        'scheduled_at' => 'datetime',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'approved_at' => 'datetime',
        'auto_close_evaluated_at' => 'datetime',
        'auto_close_results' => 'array',
        'acknowledged_at' => 'datetime',
        'acknowledged_by' => 'integer',
        'optical_rx_power' => 'decimal:2',
        'optical_tx_power' => 'decimal:2',
        'latitude' => 'float',
        'longitude' => 'float',
        'evidence_photos' => 'array',
        'before_photos' => 'array',
        'after_photos' => 'array',
        'checklist' => 'array',
        'checklist_results' => 'array',
        'measurements' => 'array',
        'has_critical_issue' => 'boolean',
        'technician_ids' => 'array',
        'sla_due_at' => 'datetime',
        'sla_started_at' => 'datetime',
        'sla_target_minutes' => 'integer',
        'sla_warning_sent_at' => 'datetime',
        'sla_breached_sent_at' => 'datetime',
        'estimated_hours' => 'float',
    ];

    protected static function booted(): void
    {
        static::creating(function (WorkOrder $model) {
            if (empty($model->uuid)) {
                $model->uuid = (string) \Illuminate\Support\Str::uuid();
            }
        });
    }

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
        return '4 Jam';
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(\App\Models\CRM\Customer::class, 'customer_id');
    }

    public function userCustomer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class, 'ticket_id');
    }

    public function installation(): BelongsTo
    {
        return $this->belongsTo(\App\Models\CRM\Installation::class, 'installation_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function reseller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reseller_id');
    }

    public function checklists(): HasMany
    {
        return $this->hasMany(WorkOrderChecklist::class);
    }

    public function materialUsages(): HasMany
    {
        return $this->hasMany(MaterialUsage::class);
    }

    public function auditLogs(): \Illuminate\Database\Eloquent\Relations\MorphMany
    {
        return $this->morphMany(\App\Models\AuditLog::class, 'auditable');
    }
}
