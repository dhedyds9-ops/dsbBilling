<?php

declare(strict_types=1);

namespace App\Services\Workforce;

use App\Models\AuditLog;
use App\Models\CRM\Installation;
use App\Models\Support\SupportMaintenance;
use App\Models\Support\Ticket;
use App\Models\User;
use App\Models\Workforce\WorkOrder;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * SSOT: Unified Field Service Lifecycle Engine for dsBilling Enterprise.
 *
 * Mengatur siklus hidup pembentukan dan sinkronisasi SPK (WorkOrder) terpusat untuk:
 * - Ticket Gangguan (CRM / Helpdesk / NOC)
 * - Instalasi Pasang Baru (PSB)
 * - Maintenance Jaringan (Preventif & Korektif)
 *
 * Dilengkapi prinsip idempotensi mutlak, row-locking, pencegahan SPK ganda, dan anti-destructive sync.
 */
class UnifiedFieldService
{
    /**
     * Sinkronisasikan Tiket Gangguan ke WorkOrder (1:1 SPK).
     */
    public function syncTicket(Ticket $ticket, ?int $actorId = null): WorkOrder
    {
        return DB::transaction(function () use ($ticket, $actorId) {
            // Tiket yang bertaut ke Instalasi (PSB) SELALU direpresentasikan oleh SPK Instalasi,
            // terlepas dari kategorinya (mis. kategori diubah setelah tiket dibuat). Ini mencegah
            // SPK ganda/tiket tercuri ketika kategori tiket diedit keluar dari 'installation'/'psb'.
            if (!empty($ticket->installation_id)) {
                $installation = Installation::withoutGlobalScopes()->find($ticket->installation_id);
                if ($installation) {
                    WorkOrder::withoutGlobalScopes()
                        ->where('source_type', 'ticket')
                        ->where('source_id', $ticket->id)
                        ->whereIn('status', ['open', 'pending', 'assigned', 'accepted'])
                        ->delete();

                    return $this->syncInstallation($installation, $actorId);
                }
            }

            // 1. Cari SPK yang sudah ada (Idempotent Pre-Check)
            /** @var WorkOrder|null $workOrder */
            $workOrder = WorkOrder::withoutGlobalScopes()
                ->where(function ($q) use ($ticket) {
                    $q->where('source_type', 'ticket')
                        ->where('source_id', $ticket->id);
                })
                ->orWhere(function ($q) use ($ticket) {
                    $q->where('ticket_id', $ticket->id)
                        ->where(function ($sub) {
                            $sub->whereNull('source_type')->orWhere('source_type', 'ticket');
                        });
                })
                ->lockForUpdate()
                ->first();

            $isCancelled = in_array(strtolower((string) $ticket->status), ['canceled', 'cancelled'], true);
            $isCompleted = in_array(strtolower((string) $ticket->status), ['resolved', 'closed'], true);
            $isProgress = in_array(strtolower((string) $ticket->status), ['in_progress', 'progress'], true);

            $status = $isCancelled ? WorkOrderStateMachine::STATUS_CANCELLED
                : ($isCompleted ? WorkOrderStateMachine::STATUS_COMPLETED
                : ($isProgress ? WorkOrderStateMachine::STATUS_IN_PROGRESS
                : ($ticket->assigned_to ? WorkOrderStateMachine::STATUS_ASSIGNED : WorkOrderStateMachine::STATUS_OPEN)));

            $customer = $ticket->customer;
            $ticketPayload = method_exists($ticket, 'getNotificationPayload') ? $ticket->getNotificationPayload() : [];
            $custName = $ticketPayload['customer_name'] ?? ($customer?->name ?? null);
            if (($custName === 'Pelanggan' || empty($custName)) && !empty($ticketPayload['object_name'])) {
                $custName = $ticketPayload['object_name'];
            }

            $title = $ticket->title ?: ($ticket->ticket_code . ' - ' . ($custName ?: 'Gangguan Layanan'));

            if (empty($ticket->sla_due_at)) {
                try {
                    app(\App\Services\Support\SlaTrackingService::class)->initializeSla($ticket);
                    $ticket->refresh();
                } catch (\Throwable) {}
            }

            $data = [
                'company_id' => $customer?->company_id ?: ($ticket->branch?->company_id),
                'branch_id' => $ticket->branch_id ?: ($customer?->branch_id),
                'reseller_id' => $ticket->reseller_id ?: ($customer?->reseller_id),
                'type' => $ticket->category ?: 'troubleshooting',
                'source_type' => 'ticket',
                'source_id' => $ticket->id,
                'ticket_id' => $ticket->id,
                'customer_id' => $ticket->customer_id,
                'assigned_to' => $ticket->assigned_to,
                'technician_ids' => $ticket->technician_ids,
                'status' => $status,
                'title' => $title,
                'description' => $ticket->description ?: '',
                'notes' => (function () use ($ticket) {
                    $notes = $ticket->resolution_notes;
                    if (!empty($ticket->preliminary_diagnosis)) {
                        $diagStr = is_array($ticket->preliminary_diagnosis)
                            ? json_encode($ticket->preliminary_diagnosis, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
                            : (string) $ticket->preliminary_diagnosis;
                        $diagNote = "[DIAGNOSIS AWAL NOC]: {$diagStr}";
                        $notes = $notes ? ($notes . "\n" . $diagNote) : $diagNote;
                    }
                    return $notes;
                })(),
                'priority' => $ticket->priority ?: 'medium',
                'scheduled_at' => $ticket->due_date ? Carbon::parse($ticket->due_date) : $ticket->created_at,
                'completed_at' => $isCompleted ? ($ticket->resolved_at ?: now()) : null,
                'optical_rx_power' => $ticket->optical_power ? (float) $ticket->optical_power : null,
                'customer_signature' => $ticket->digital_signature,
                'evidence_photos' => $ticket->photos,
                'sla_due_at' => $ticket->sla_due_at,
                'sla_started_at' => $ticket->sla_started_at,
                'sla_target_minutes' => $ticket->sla_target_minutes,
                'sla_status' => $ticket->sla_status ?: 'normal',
                'estimated_hours' => $ticket->estimated_hours,
                'root_cause' => $ticket->root_cause,
                'resolution_code' => $ticket->resolution_code,
                'rejection_reason' => $ticket->rejection_reason,
                'acknowledged_at' => $ticket->acknowledged_at,
                'acknowledged_by' => $ticket->acknowledged_by,
            ];

            if ($workOrder) {
                // Update record yang ada tanpa mengubah UUID
                $workOrder->update($data);
            } else {
                // Buat SPK baru secara atomik
                $data['uuid'] = (string) Str::uuid();
                $data['idempotency_key'] = 'TICKET-' . $ticket->id;
                $workOrder = WorkOrder::create($data);
            }

            return $workOrder;
        });
    }

    /**
     * Alias untuk syncTicket.
     */
    public function syncTicketToWorkOrder(Ticket $ticket, ?int $actorId = null): WorkOrder
    {
        return $this->syncTicket($ticket, $actorId);
    }

    /**
     * Sinkronisasikan Order Instalasi PSB ke WorkOrder (1:1 SPK).
     */
    public function syncInstallation(Installation $installation, ?int $actorId = null): WorkOrder
    {
        return DB::transaction(function () use ($installation, $actorId) {
            /** @var WorkOrder|null $workOrder */
            $workOrder = WorkOrder::withoutGlobalScopes()
                ->where(function ($q) use ($installation) {
                    $q->where('installation_id', $installation->id)
                        ->orWhere(function ($sub) use ($installation) {
                            $sub->where('source_type', 'installation')
                                ->where('source_id', $installation->id);
                        });
                })
                ->lockForUpdate()
                ->first();

            $isCancelled = in_array(strtolower((string) $installation->status), ['canceled', 'cancelled'], true);
            $isCompleted = in_array(strtolower((string) $installation->status), ['completed', 'verified', 'active'], true);
            $isProgress = in_array(strtolower((string) $installation->status), ['in_progress', 'progress'], true);

            $assignedTech = $installation->assigned_to ?: ($installation->technician_id ?: null);
            $status = $isCancelled ? WorkOrderStateMachine::STATUS_CANCELLED
                : ($isCompleted ? WorkOrderStateMachine::STATUS_COMPLETED
                : ($isProgress ? WorkOrderStateMachine::STATUS_IN_PROGRESS
                : ($assignedTech ? WorkOrderStateMachine::STATUS_ASSIGNED : WorkOrderStateMachine::STATUS_OPEN)));

            $customer = $installation->customer;
            $custName = $installation->customer_display_name;

            if (empty($installation->sla_due_at)) {
                try {
                    app(\App\Services\Support\SlaTrackingService::class)->initializeSla($installation);
                    $installation->refresh();
                } catch (\Throwable) {}
            }

            $schedAt = null;
            if ($installation->scheduled_at) {
                $schedAt = $installation->scheduled_at;
            } elseif ($installation->scheduled_date) {
                try {
                    $time = $installation->scheduled_time ? substr((string) $installation->scheduled_time, 0, 5) : '09:00';
                    $schedAt = Carbon::parse($installation->scheduled_date . ' ' . $time);
                } catch (\Throwable) {
                    $schedAt = now();
                }
            }

            $lat = $installation->latitude !== null ? (float) $installation->latitude : ($customer?->latitude ? (float) $customer->latitude : null);
            $lng = $installation->longitude !== null ? (float) $installation->longitude : ($customer?->longitude ? (float) $customer->longitude : null);

            $data = [
                'company_id' => $customer?->company_id,
                'branch_id' => $installation->branch_id ?: ($customer?->branch_id),
                'reseller_id' => $installation->reseller_id ?: ($customer?->reseller_id),
                'type' => 'installation',
                'source_type' => 'installation',
                'source_id' => $installation->id,
                'installation_id' => $installation->id,
                'customer_id' => $installation->customer_id,
                'assigned_to' => $assignedTech,
                'technician_ids' => $installation->technician_ids,
                'status' => $status,
                'title' => 'PSB: ' . $custName,
                'description' => 'Instalasi Pasang Baru (PSB)' . ($installation->notes ? " - {$installation->notes}" : ''),
                'notes' => $installation->notes,
                'priority' => $installation->priority ?: 'medium',
                'scheduled_at' => $schedAt ?: $installation->created_at,
                'completed_at' => $isCompleted ? ($installation->completed_at ?: now()) : null,
                'optical_rx_power' => $installation->optical_power ? (float) $installation->optical_power : null,
                'latitude' => $lat,
                'longitude' => $lng,
                'customer_signature' => $installation->digital_signature,
                'evidence_photos' => $installation->photos,
                'sla_due_at' => $installation->sla_due_at,
                'sla_started_at' => $installation->sla_started_at,
                'sla_target_minutes' => $installation->sla_target_minutes,
                'sla_status' => $installation->sla_status ?: 'normal',
                'estimated_hours' => $installation->estimated_hours,
                'rejection_reason' => $installation->rejection_reason,
                'acknowledged_at' => $installation->acknowledged_at,
                'acknowledged_by' => $installation->acknowledged_by,
            ];

            if ($workOrder) {
                $workOrder->update($data);
            } else {
                $data['uuid'] = (string) Str::uuid();
                $data['idempotency_key'] = 'INSTALLATION-' . $installation->id;
                $workOrder = WorkOrder::create($data);
            }

            return $workOrder;
        });
    }

    /**
     * Alias untuk syncInstallation (Parity dengan syncTicketToWorkOrder).
     */
    public function syncInstallationToWorkOrder(Installation $installation, ?int $actorId = null): WorkOrder
    {
        return $this->syncInstallation($installation, $actorId);
    }

    /**
     * Sinkronisasikan Jadwal Pemeliharaan (SupportMaintenance) ke WorkOrder (1:1 SPK).
     */
    public function syncMaintenance(SupportMaintenance $maintenance, ?int $actorId = null): WorkOrder
    {
        return DB::transaction(function () use ($maintenance, $actorId) {
            if (!empty($maintenance->ticket_id) || strtolower((string) ($maintenance->source ?? '')) === 'ticket') {
                WorkOrder::withoutGlobalScopes()
                    ->where('source_type', 'maintenance')
                    ->where('source_id', $maintenance->id)
                    ->whereIn('status', ['open', 'pending', 'assigned', 'accepted'])
                    ->delete();

                if (!empty($maintenance->ticket_id)) {
                    $ticket = Ticket::withoutGlobalScopes()->find($maintenance->ticket_id);
                    if ($ticket) {
                        return $this->syncTicket($ticket, $actorId);
                    }
                }
            }

            /** @var WorkOrder|null $workOrder */
            $workOrder = WorkOrder::withoutGlobalScopes()
                ->where('source_type', 'maintenance')
                ->where('source_id', $maintenance->id)
                ->lockForUpdate()
                ->first();

            $isCompleted = strtolower((string) $maintenance->status) === 'completed';
            $isProgress = in_array(strtolower((string) $maintenance->status), ['in_progress', 'progress'], true);

            $status = $isCompleted ? WorkOrderStateMachine::STATUS_COMPLETED
                : ($isProgress ? WorkOrderStateMachine::STATUS_IN_PROGRESS
                : ($maintenance->assigned_to ? WorkOrderStateMachine::STATUS_ASSIGNED : WorkOrderStateMachine::STATUS_OPEN));

            if (empty($maintenance->sla_due_at)) {
                try {
                    app(\App\Services\Support\SlaTrackingService::class)->initializeSla($maintenance);
                    $maintenance->refresh();
                } catch (\Throwable) {}
            }

            $schedAt = null;
            if ($maintenance->scheduled_date) {
                try {
                    $time = $maintenance->scheduled_time ? substr((string) $maintenance->scheduled_time, 0, 5) : '09:00';
                    $schedAt = Carbon::parse($maintenance->scheduled_date . ' ' . $time);
                } catch (\Throwable) {
                    $schedAt = now();
                }
            }

            $devInfo = array_filter([$maintenance->device_name, $maintenance->location_name]);
            $title = $maintenance->title ?: ('Maintenance: ' . implode(' - ', $devInfo));

            $data = [
                'branch_id' => $maintenance->branch_id,
                'type' => 'maintenance',
                'source_type' => 'maintenance',
                'source_id' => $maintenance->id,
                'ticket_id' => $maintenance->ticket_id,
                'customer_id' => $maintenance->customer_id,
                'assigned_to' => $maintenance->assigned_to,
                'status' => $status,
                'title' => $title,
                'description' => "Pemeliharaan Perangkat: " . ($maintenance->device_name ?? '-') . " (" . ($maintenance->location_name ?? '-') . ")",
                'notes' => $maintenance->notes ?: $maintenance->resolution_notes,
                'priority' => $maintenance->priority ?: 'medium',
                'scheduled_at' => $schedAt ?: $maintenance->created_at,
                'completed_at' => $isCompleted ? ($maintenance->completed_at ?: now()) : null,
                'sla_due_at' => $maintenance->sla_due_at,
                'sla_started_at' => $maintenance->sla_started_at,
                'sla_target_minutes' => $maintenance->sla_target_minutes,
                'sla_status' => $maintenance->sla_status ?: 'normal',
                'estimated_hours' => $maintenance->estimated_hours,
                'checklist' => $maintenance->checklist,
                'checklist_results' => $maintenance->checklist_results,
                'measurements' => $maintenance->measurements,
                'inspection_result' => $maintenance->inspection_result,
                'has_critical_issue' => (bool) $maintenance->has_critical_issue,
                'corrective_ticket_id' => $maintenance->corrective_ticket_id,
                'corrective_work_order_id' => $maintenance->corrective_work_order_id,
                'recommendations' => $maintenance->recommendations,
                'before_photos' => $maintenance->before_photos,
                'after_photos' => $maintenance->after_photos,
                'latitude' => $maintenance->latitude,
                'longitude' => $maintenance->longitude,
                'rejection_reason' => $maintenance->rejection_reason,
                'acknowledged_at' => $maintenance->acknowledged_at,
                'acknowledged_by' => $maintenance->acknowledged_by,
            ];

            if ($workOrder) {
                $workOrder->update($data);
            } else {
                $data['uuid'] = (string) Str::uuid();
                $data['idempotency_key'] = 'MAINTENANCE-' . $maintenance->id;
                $workOrder = WorkOrder::create($data);
            }

            return $workOrder;
        });
    }

    /**
     * Alias untuk syncMaintenance (Parity dengan syncTicketToWorkOrder & syncInstallationToWorkOrder).
     */
    public function syncMaintenanceToWorkOrder(SupportMaintenance $maintenance, ?int $actorId = null): WorkOrder
    {
        return $this->syncMaintenance($maintenance, $actorId);
    }

    /**
     * Rekonsiliasi seluruh order aktif secara aman dan non-destruktif.
     * Menggantikan lazy sync destruktif lama (tanpa drop/delete query).
     */
    public function reconcileAllActiveJobs(User $user): void
    {
        try {
            // 1. Rekonsiliasi Instalasi Aktif terbaru yang belum memiliki WorkOrder
            $installations = Installation::withoutGlobalScopes()
                ->whereDoesntHave('workOrders')
                ->whereIn('status', ['pending', 'scheduled', 'assigned', 'in_progress'])
                ->orderByDesc('id')
                ->limit(50)
                ->get();

            foreach ($installations as $inst) {
                try {
                    $this->syncInstallation($inst, $user->id);
                } catch (\Throwable $ie) {
                    Log::warning("[UnifiedFieldService] Gagal sync instalasi #{$inst->id}: {$ie->getMessage()}");
                }
            }

            // 2. Rekonsiliasi Tiket Gangguan Aktif terbaru yang belum memiliki WorkOrder
            $ticketQuery = Ticket::withoutGlobalScopes()
                ->whereDoesntHave('workOrders')
                ->whereNotIn('category', ['installation', 'psb'])
                ->whereIn('status', ['open', 'assigned', 'in_progress', 'pending_customer']);
            if (\Illuminate\Support\Facades\Schema::hasColumn('tickets', 'installation_id')) {
                $ticketQuery->whereNull('installation_id');
            }
            $tickets = $ticketQuery
                ->orderByDesc('id')
                ->limit(50)
                ->get();

            foreach ($tickets as $t) {
                try {
                    $this->syncTicket($t, $user->id);
                } catch (\Throwable $te) {
                    Log::warning("[UnifiedFieldService] Gagal sync tiket #{$t->id}: {$te->getMessage()}");
                }
            }

            // 3. Rekonsiliasi Pemeliharaan Mandiri Aktif terbaru
            $maintQuery = SupportMaintenance::withoutGlobalScopes()
                ->whereDoesntHave('workOrders')
                ->whereNull('ticket_id')
                ->whereIn('status', ['scheduled', 'in_progress']);
            if (\Illuminate\Support\Facades\Schema::hasColumn('support_maintenances', 'source')) {
                $maintQuery->where(function ($q) {
                    $q->whereNull('source')->orWhere('source', '!=', 'ticket');
                });
            }
            $maintenances = $maintQuery
                ->orderByDesc('id')
                ->limit(50)
                ->get();

            foreach ($maintenances as $mt) {
                try {
                    $this->syncMaintenance($mt, $user->id);
                } catch (\Throwable $me) {
                    Log::warning("[UnifiedFieldService] Gagal sync maintenance #{$mt->id}: {$me->getMessage()}");
                }
            }
        } catch (\Throwable $e) {
            Log::warning("[UnifiedFieldService] Rekonsiliasi background mengalami kendala: {$e->getMessage()}");
        }
    }
}
