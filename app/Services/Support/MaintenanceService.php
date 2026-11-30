<?php

declare(strict_types=1);

namespace App\Services\Support;

use App\Models\AuditLog;
use App\Models\Support\SupportMaintenance;
use App\Models\Support\Ticket;
use App\Models\Workforce\WorkOrder;
use App\Services\Workforce\UnifiedFieldService;
use App\Services\Workforce\WorkOrderStateMachine;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Domain Service: Maintenance Standard Operating Procedure (SOP).
 *
 * Mengelola standarisasi siklus hidup pemeliharaan jaringan (Preventive, Corrective, Emergency, Scheduled):
 * - Auto-Checklist per Objek Jaringan (OLT, ODC, ODP, Splitter, Closure, Kabel FO, ONU, MikroTik, Infrastruktur)
 * - Rekursi Siklus Berkala (Recurring Maintenance)
 * - Eskalasi Kerusakan Kritis (Critical Issue Escalation -> Corrective Ticket & SPK Idempoten)
 * - Riwayat Pemeliharaan per Aset / Perangkat
 */
class MaintenanceService
{
    public function __construct(
        protected UnifiedFieldService $unifiedFieldService,
        protected SlaTrackingService $slaTrackingService
    ) {}

    /**
     * Dapatkan checklist standar untuk tipe objek pemeliharaan jaringan.
     */
    public function getChecklistForObject(string $objectType): array
    {
        $allChecklists = config('maintenance.checklists', []);
        return $allChecklists[$objectType] ?? [];
    }

    /**
     * Dapatkan seluruh opsi konfigurasi maintenance (tipe, objek, checklist, periode).
     */
    public function getMaintenanceOptions(): array
    {
        return [
            'types' => config('maintenance.types', []),
            'objects' => config('maintenance.objects', []),
            'checklists' => config('maintenance.checklists', []),
            'recurrence_periods' => config('maintenance.recurrence_periods', []),
            'inspection_results' => config('maintenance.inspection_results', []),
        ];
    }

    /**
     * Eskalasi anomali / kerusakan kritis yang ditemukan saat pemeliharaan menjadi Tiket Gangguan Korektif & SPK.
     * Dijamin IDEMPOTEN: tidak akan membuat tiket ganda jika dipanggil ulang.
     */
    public function escalateCriticalIssue(SupportMaintenance $maintenance, array $issueData, int $actorId): Ticket
    {
        return DB::transaction(function () use ($maintenance, $issueData, $actorId) {
            // 1. Cek apakah tiket korektif sudah pernah dibuat sebelumnya (Idempotency)
            if ($maintenance->corrective_ticket_id) {
                $existingTicket = Ticket::withoutGlobalScopes()->find($maintenance->corrective_ticket_id);
                if ($existingTicket) {
                    Log::info("[MaintenanceService] Corrective ticket already exists #{$existingTicket->id} for MT #{$maintenance->id}");
                    return $existingTicket;
                }
            }

            // Cek juga dari referensi source
            $existingBySource = Ticket::withoutGlobalScopes()
                ->where('source', 'maintenance_escalation')
                ->where('parent_id', $maintenance->id)
                ->first();

            if ($existingBySource) {
                $maintenance->update([
                    'corrective_ticket_id' => $existingBySource->id,
                    'has_critical_issue' => true,
                ]);
                return $existingBySource;
            }

            // 2. Buat Tiket Gangguan Korektif Baru
            $title = '[KOREKTIF MT-' . $maintenance->id . ']: ' . ($issueData['title'] ?? 'Kerusakan Kritis Terdeteksi');
            $deviceDesc = ($maintenance->device_name ?: $maintenance->device_type) . ' (' . ($maintenance->location_name ?: '-') . ')';
            $description = "Ditemukan kerusakan kritis saat pengerjaan Pemeliharaan #MT-{$maintenance->id} pada perangkat {$deviceDesc}:\n"
                . ($issueData['description'] ?? 'Diperlukan perbaikan korektif darurat di lapangan.')
                . "\n\nCatatan Teknis: " . ($issueData['notes'] ?? '-');

            $ticket = Ticket::create([
                'title' => $title,
                'category' => 'hardware',
                'priority' => 'critical',
                'status' => 'open',
                'description' => $description,
                'source' => 'maintenance_escalation',
                'parent_id' => $maintenance->id,
                'branch_id' => $maintenance->branch_id,
                'customer_id' => $maintenance->customer_id,
                'assigned_to' => $maintenance->assigned_to,
                'requires_field_visit' => true,
                'estimated_hours' => 4,
                'created_by' => $actorId,
            ]);

            // Inisialisasi SLA tiket kritis (default 4 jam / 240 menit)
            $this->slaTrackingService->initializeSla($ticket);

            // 3. Sinkronkan Tiket ke SPK Lapangan via UnifiedFieldService (1:1 SPK)
            $correctiveWorkOrder = $this->unifiedFieldService->syncTicket($ticket, $actorId);

            // 4. Update relasi dua arah pada SupportMaintenance dan WorkOrder Asal
            $maintenance->update([
                'has_critical_issue' => true,
                'corrective_ticket_id' => $ticket->id,
                'corrective_work_order_id' => $correctiveWorkOrder->id,
                'updated_by' => $actorId,
            ]);

            // Update parent WorkOrder jika ada
            $parentWo = WorkOrder::withoutGlobalScopes()
                ->where('source_type', 'maintenance')
                ->where('source_id', $maintenance->id)
                ->first();

            if ($parentWo) {
                $parentWo->update([
                    'has_critical_issue' => true,
                    'corrective_ticket_id' => $ticket->id,
                    'corrective_work_order_id' => $correctiveWorkOrder->id,
                ]);
            }

            AuditLog::record(
                $actorId,
                'maintenance_critical_escalation',
                "Eskalasi kerusakan kritis MT #{$maintenance->id} ke Tiket #{$ticket->ticket_code}",
                [
                    'maintenance_id' => $maintenance->id,
                    'ticket_id' => $ticket->id,
                    'corrective_work_order_id' => $correctiveWorkOrder->id,
                    'issue' => $issueData,
                ],
                $maintenance
            );

            Log::info("[MaintenanceService] Escalated MT #{$maintenance->id} to Corrective Ticket #{$ticket->id} and WO #{$correctiveWorkOrder->id}");

            return $ticket;
        });
    }

    /**
     * Bentuk siklus jadwal berkala berikutnya (Recurring Maintenance Spawn).
     * Dijamin IDEMPOTEN: tidak membuat SPK ganda untuk siklus tanggal yang sama.
     */
    public function spawnNextRecurringMaintenance(SupportMaintenance $maintenance): ?SupportMaintenance
    {
        if (!$maintenance->is_recurring) {
            return null;
        }

        $intervalDays = (int) ($maintenance->recurrence_interval_days ?: 30);
        if ($intervalDays <= 0) {
            return null;
        }

        return DB::transaction(function () use ($maintenance, $intervalDays) {
            $baseDate = $maintenance->scheduled_date
                ? Carbon::parse($maintenance->scheduled_date)
                : now();

            $nextDate = $baseDate->copy()->addDays($intervalDays);
            $rootParentId = $maintenance->parent_maintenance_id ?: $maintenance->id;

            // Cek apakah maintenance untuk tanggal berikutnya sudah pernah di-generate (Idempotency)
            $existingNext = SupportMaintenance::withoutGlobalScopes()
                ->where(function ($q) use ($rootParentId, $maintenance) {
                    $q->where('parent_maintenance_id', $rootParentId)
                        ->orWhere('id', $rootParentId)
                        ->orWhere('parent_maintenance_id', $maintenance->id);
                })
                ->whereDate('scheduled_date', $nextDate->toDateString())
                ->first();

            if ($existingNext) {
                Log::info("[MaintenanceService] Next recurring maintenance already exists #{$existingNext->id} on {$nextDate->toDateString()}");
                return $existingNext;
            }

            // Buat maintenance baru untuk siklus berikutnya
            $nextMaintenance = SupportMaintenance::create([
                'title' => $maintenance->title,
                'type' => $maintenance->type ?: 'preventive',
                'source' => 'recurring',
                'status' => 'scheduled',
                'priority' => $maintenance->priority ?: 'medium',
                'device_type' => $maintenance->device_type,
                'device_id' => $maintenance->device_id,
                'device_name' => $maintenance->device_name,
                'location_name' => $maintenance->location_name,
                'latitude' => $maintenance->latitude,
                'longitude' => $maintenance->longitude,
                'branch_id' => $maintenance->branch_id,
                'asset_id' => $maintenance->asset_id,
                'customer_id' => $maintenance->customer_id,
                'assigned_to' => $maintenance->assigned_to,
                'is_recurring' => true,
                'recurrence_interval_days' => $intervalDays,
                'recurrence_period' => $maintenance->recurrence_period ?: 'monthly',
                'parent_maintenance_id' => $rootParentId,
                'scheduled_date' => $nextDate->toDateString(),
                'scheduled_time' => $maintenance->scheduled_time ?: '09:00',
                'checklist' => $maintenance->checklist,
                'notes' => "Jadwal berkala otomatis lanjutan dari #MT-{$maintenance->id} (Interval: {$intervalDays} Hari)",
                'estimated_hours' => $maintenance->estimated_hours ?: 2,
                'created_by' => $maintenance->created_by ?: 1,
            ]);

            // Inisialisasi SLA
            $this->slaTrackingService->initializeSla($nextMaintenance);

            // Sinkronkan ke WorkOrder (1:1 SPK)
            $this->unifiedFieldService->syncMaintenance($nextMaintenance);

            // Update penanda tanggal berikutnya pada instance aktif
            $maintenance->update([
                'next_scheduled_date' => $nextDate->toDateString(),
                'last_recurring_run_at' => now(),
            ]);

            Log::info("[MaintenanceService] Spawned next recurring MT #{$nextMaintenance->id} for {$nextDate->toDateString()} from parent #{$rootParentId}");

            return $nextMaintenance;
        });
    }

    /**
     * Dapatkan riwayat lengkap maintenance per aset atau perangkat jaringan.
     */
    public function getAssetMaintenanceHistory(int|string $deviceIdOrAssetId, ?string $deviceType = null)
    {
        $query = SupportMaintenance::withoutGlobalScopes()
            ->with(['technician', 'workOrder'])
            ->where(function ($q) use ($deviceIdOrAssetId) {
                $q->where('asset_id', $deviceIdOrAssetId)
                    ->orWhere('device_id', $deviceIdOrAssetId);
            });

        if ($deviceType) {
            $query->where('device_type', $deviceType);
        }

        return $query->orderByDesc('scheduled_date')
            ->orderByDesc('id')
            ->get();
    }
}
