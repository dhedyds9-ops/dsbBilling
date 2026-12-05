<?php

namespace App\Services\Support;

use App\Models\CRM\Customer;
use App\Models\Support\Ticket;
use App\Services\Auth\UserQueryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Src\Domain\Support\Events\TicketAssignedEvent;
use Src\Domain\Support\Events\TicketClosedEvent;
use Src\Domain\Support\Events\TicketCreatedEvent;
use Src\Domain\Support\Events\TicketResolvedEvent;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TicketService
{
    private function scopedQuery()
    {
        $user = auth()->user();
        $query = Ticket::forUserArea($user);

        if ($user && strtoupper((string) $user->job_function) === 'TECHNICIAN' && !$user->hasRole(['administrator', 'superadmin'])) {
            $query->where('assigned_to', $user->id);
        }

        return $query;
    }

    public function query(
        array $filters = [],
        string $search = '',
        string $sortField = 'created_at',
        string $sortDirection = 'desc'
    ) {
        $query = $this->scopedQuery()->with(['customer', 'assignedTo', 'reseller', 'installation']);

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (!empty($filters['priority'])) {
            $query->where('priority', $filters['priority']);
        }
        if (!empty($filters['reseller_id'])) {
            if ($filters['reseller_id'] === 'hq' || $filters['reseller_id'] === '0') {
                $query->whereNull('reseller_id');
            } else {
                $query->where('reseller_id', $filters['reseller_id']);
            }
        }
        if (!empty($filters['assigned_to'])) {
            $query->where('assigned_to', $filters['assigned_to']);
        }
        if (!empty($filters['customer_id'])) {
            $query->where('customer_id', $filters['customer_id']);
        }
        if (!empty($filters['category'])) {
            $query->where('category', $filters['category']);
        }
        if (!empty($filters['due_from']) && Schema::hasColumn('tickets', 'due_date')) {
            $query->whereDate('due_date', '>=', $filters['due_from']);
        }
        if (!empty($filters['due_to']) && Schema::hasColumn('tickets', 'due_date')) {
            $query->whereDate('due_date', '<=', $filters['due_to']);
        }
        if (!empty($filters['ignored'])) {
            // Tiket terabaikan (contoh: status open/in_progress dan sudah lebih dari 24 jam tidak di-update)
            $query->whereIn('status', ['open', 'in_progress'])
                  ->where('updated_at', '<=', now()->subHours(24));
        }

        if ($search) {
            $like = '%' . $search . '%';
            $query->where(function ($q) use ($like) {
                $q->where('title', 'like', $like)
                    ->orWhere('uuid', 'like', $like)
                    ->orWhere('description', 'like', $like)
                    ->orWhereHas('customer', fn($sq) => $sq->where('name', 'like', $like)->orWhere('email', 'like', $like))
                    ->orWhereHas('assignedTo', fn($sq) => $sq->where('name', 'like', $like));
            });
        }

        $allowed = ['id', 'title', 'status', 'priority', 'created_at', 'updated_at'];
        if (Schema::hasColumn('tickets', 'due_date')) {
            $allowed[] = 'due_date';
        }
        $field = in_array($sortField, $allowed) ? $sortField : 'created_at';
        $query->orderBy($field, $sortDirection);

        return $query;
    }

    public function list(
        array $filters = [],
        string $search = '',
        string $sortField = 'created_at',
        string $sortDirection = 'desc',
        int $perPage = 15
    ) {
        $query = $this->query($filters, $search, $sortField, $sortDirection);

        return $perPage > 0 ? $query->paginate($perPage) : $query->get();
    }

    public function summary(): array
    {
        $dailyChart = $this->scopedQuery()->select(DB::raw('DATE(created_at) as date'), DB::raw('count(*) as count'))
            ->where('created_at', '>=', now()->subDays(7))
            ->groupBy('date')
            ->orderBy('date')
            ->get()
            ->pluck('count', 'date')
            ->toArray();

        return [
            'open' => $this->scopedQuery()->where('status', 'open')->count(),
            'in_progress' => $this->scopedQuery()->where('status', 'in_progress')->count(),
            'pending_customer' => $this->scopedQuery()->where('status', 'pending_customer')->count(),
            'resolved' => $this->scopedQuery()->where('status', 'resolved')->count(),
            'closed' => $this->scopedQuery()->where('status', 'closed')->count(),
            'daily_chart' => $dailyChart,
        ];
    }

    public function kanbanByStatus(): array
    {
        $statuses = ['open', 'in_progress', 'pending_customer', 'resolved', 'closed'];
        $out = [];
        foreach ($statuses as $s) {
            $out[$s] = $this->scopedQuery()->with(['customer', 'assignedTo', 'reseller', 'installation'])
                ->where('status', $s)
                ->orderByDesc('priority')
                ->orderBy('created_at')
                ->limit(30)
                ->get();
        }
        return $out;
    }

    public function create(array $data, int $userId): Ticket
    {
        return DB::transaction(function () use ($data, $userId) {
            $assignedTo = !empty($data['assigned_to']) ? (int) $data['assigned_to'] : null;
            $technicianIds = !empty($data['technician_ids']) ? array_values(array_filter(array_map('intval', (array) $data['technician_ids']))) : null;
            if (empty($assignedTo) && !empty($technicianIds)) {
                $assignedTo = $technicianIds[0];
            }
            if (!empty($assignedTo) && empty($technicianIds)) {
                $technicianIds = [$assignedTo];
            }

            $status = $data['status'] ?? ($assignedTo ? 'in_progress' : 'open');

            $cust = !empty($data['customer_id']) ? Customer::withoutGlobalScopes()->find($data['customer_id']) : null;
            $resellerId = null;
            if (isset($data['reseller_id']) && $data['reseller_id'] !== '' && $data['reseller_id'] !== 'hq') {
                $resellerId = (int) $data['reseller_id'];
            } elseif ($cust) {
                $resellerId = $cust->reseller_id;
            }

            $branchId = $data['branch_id'] ?? $cust?->branch_id ?? auth()->user()?->branch_id;

            $ticketData = [
                'uuid' => (string) Str::uuid(),
                'customer_id' => $data['customer_id'],
                'reseller_id' => $resellerId,
                'title' => $data['title'],
                'description' => $data['description'] ?? '',
                'category' => $data['category'] ?? 'other',
                'priority' => $data['priority'] ?? 'medium',
                'status' => $status,
                'assigned_to' => $assignedTo,
            ];

            if ($branchId && Schema::hasColumn('tickets', 'branch_id')) {
                $ticketData['branch_id'] = (int) $branchId;
            }
            if (Schema::hasColumn('tickets', 'technician_ids')) {
                $ticketData['technician_ids'] = $technicianIds;
            }
            if (Schema::hasColumn('tickets', 'installation_id')) {
                $ticketData['installation_id'] = $data['installation_id'] ?? null;
            }

            if (Schema::hasColumn('tickets', 'due_date')) {
                $ticketData['due_date'] = !empty($data['due_date']) ? $data['due_date'] : null;
            }

            if (Schema::hasColumn('tickets', 'estimated_hours') && !empty($data['estimated_hours']) && is_numeric($data['estimated_hours']) && (float) $data['estimated_hours'] > 0) {
                $ticketData['estimated_hours'] = (float) $data['estimated_hours'];
            }

            try {
                $ticket = Ticket::create($ticketData);
            } catch (\Illuminate\Database\QueryException $e) {
                if (str_contains($e->getMessage(), 'due_date')) {
                    unset($ticketData['due_date']);
                    $ticket = Ticket::create($ticketData);
                } else {
                    throw $e;
                }
            }

            try {
                app(\App\Services\Support\SlaTrackingService::class)->initializeSla($ticket);
            } catch (\Throwable $slaEx) {
                Log::warning('SLA initialization failed non-fatal: ' . $slaEx->getMessage());
            }

            Event::dispatch(TicketCreatedEvent::create(
                (string) $ticket->id,
                $ticket->uuid,
                (string) $ticket->customer_id,
                $ticket->title,
                $ticket->priority,
                (string) $userId,
            ));

            \App\Events\FieldService\TicketOperationalEvent::dispatch('created', $ticket, $userId);

            if ($assignedTo) {
                Event::dispatch(TicketAssignedEvent::create(
                    (string) $ticket->id,
                    (string) $assignedTo,
                    (string) $userId,
                ));

                \App\Events\FieldService\TicketOperationalEvent::dispatch('assigned', $ticket, $userId);

                // Otomatisasi Terintegrasi: Buat Work Order Maintenance lapangan jika tiket lapangan
                try {
                    app(\App\Services\Support\MaintenanceWorkOrderService::class)->syncFromTicket($ticket, $userId);
                } catch (\Throwable $maintEx) {
                    Log::warning('Auto sync Maintenance WO failed non-fatal: ' . $maintEx->getMessage());
                }
            }

            return $ticket;
        });
    }

    public function update(Ticket $ticket, array $data, int $userId): Ticket
    {
        $updateData = [
            'title' => $data['title'] ?? $ticket->title,
            'description' => $data['description'] ?? $ticket->description,
            'category' => $data['category'] ?? $ticket->category,
            'priority' => $data['priority'] ?? $ticket->priority,
            'status' => $data['status'] ?? $ticket->status,
        ];

        if (array_key_exists('reseller_id', $data)) {
            $updateData['reseller_id'] = ($data['reseller_id'] === 'hq' || $data['reseller_id'] === '' || $data['reseller_id'] === null) ? null : (int) $data['reseller_id'];
        }

        if (array_key_exists('technician_ids', $data)) {
            $techIds = !empty($data['technician_ids']) ? array_values(array_filter(array_map('intval', (array) $data['technician_ids']))) : null;
            if (Schema::hasColumn('tickets', 'technician_ids')) {
                $updateData['technician_ids'] = $techIds;
            }
            if (!empty($techIds) && empty($data['assigned_to'])) {
                $updateData['assigned_to'] = $techIds[0];
            }
        }

        if (array_key_exists('assigned_to', $data)) {
            $updateData['assigned_to'] = !empty($data['assigned_to']) ? (int) $data['assigned_to'] : null;
        }

        if (Schema::hasColumn('tickets', 'due_date') && array_key_exists('due_date', $data)) {
            $updateData['due_date'] = !empty($data['due_date']) ? $data['due_date'] : null;
        }

        if (Schema::hasColumn('tickets', 'estimated_hours') && array_key_exists('estimated_hours', $data)) {
            $rawEst = $data['estimated_hours'];
            $updateData['estimated_hours'] = (!empty($rawEst) && is_numeric($rawEst) && (float) $rawEst > 0) ? (float) $rawEst : null;
        }

        $ticket->update($updateData);

        if (!empty($data['estimated_hours']) || !empty($data['priority'])) {
            try {
                app(\App\Services\Support\SlaTrackingService::class)->initializeSla($ticket, force: true);
            } catch (\Throwable) {}
        }

        if (!empty($ticket->assigned_to)) {
            try {
                app(\App\Services\Support\MaintenanceWorkOrderService::class)->syncFromTicket($ticket, $userId);
            } catch (\Throwable $e) {
                Log::warning('Maintenance WO sync on update failed: ' . $e->getMessage());
            }
        }

        if ($ticket->status === 'cancelled') {
            try {
                app(\App\Services\Support\MaintenanceWorkOrderService::class)->cancelMaintenanceForTicket($ticket, $userId);
            } catch (\Throwable $e) {
                Log::warning('Maintenance WO cancel failed: ' . $e->getMessage());
            }
        }

        return $ticket;
    }

    public function delete(Ticket $ticket): void
    {
        try {
            app(\App\Services\Support\MaintenanceWorkOrderService::class)->cancelMaintenanceForTicket($ticket, auth()->id() ?? 0);
        } catch (\Throwable $e) {
            Log::warning('Maintenance WO cancel on delete failed: ' . $e->getMessage());
        }
        $ticket->delete();
    }

    public function assign(int $ticketId, int $assigneeId, int $userId): Ticket
    {
        return DB::transaction(function () use ($ticketId, $assigneeId, $userId) {
            $ticket = Ticket::findOrFail($ticketId);
            if (in_array(strtolower((string) $ticket->status), ['resolved', 'closed', 'canceled', 'cancelled'], true)) {
                throw new \InvalidArgumentException("Tiket #{$ticketId} sudah selesai/ditutup sehingga tidak dapat ditugaskan kembali.");
            }

            $this->finalizeAssignment($ticket, $assigneeId, $userId);

            return $ticket;
        });
    }

    /**
     * Klaim tiket secara eksplisit (self-claim) oleh teknisi/pengawas.
     *
     * Memakai conditional UPDATE atomik pada kolom `assigned_to` sehingga bila
     * dua pengguna menekan "Ambil Tiket" bersamaan, hanya satu yang berhasil
     * (mencegah race condition / tiket tercuri).
     *
     * @throws \RuntimeException jika tiket sudah selesai/ditutup atau sudah diklaim pengguna lain.
     */
    public function claim(int $ticketId, int $claimantId, int $byUserId): Ticket
    {
        return DB::transaction(function () use ($ticketId, $claimantId, $byUserId) {
            $ticket = Ticket::withoutGlobalScopes()->findOrFail($ticketId);

            if (in_array(strtolower((string) $ticket->status), ['resolved', 'closed', 'canceled', 'cancelled'], true)) {
                throw new \RuntimeException("Tiket #{$ticketId} sudah selesai/ditutup sehingga tidak dapat diambil.");
            }

            // Guard atomik: UPDATE hanya mengubah baris bila `assigned_to` masih NULL.
            $affected = Ticket::withoutGlobalScopes()
                ->whereKey($ticket->id)
                ->whereNull('assigned_to')
                ->update(['assigned_to' => $claimantId]);

            if ($affected === 0) {
                throw new \RuntimeException('Tiket sudah diambil oleh pengguna lain.');
            }

            $ticket->refresh();
            $this->finalizeAssignment($ticket, $claimantId, $byUserId);

            return $ticket;
        });
    }

    /**
     * Terapkan efek samping penugasan tiket (SSOT): status, tim teknisi,
     * sinkronisasi SPK Instalasi & Work Order, serta event domain.
     */
    private function finalizeAssignment(Ticket $ticket, int $assigneeId, int $userId): void
    {
        $updatePayload = [
            'assigned_to' => $assigneeId,
            'status' => $ticket->status === 'open' ? 'in_progress' : $ticket->status,
        ];
        if (Schema::hasColumn('tickets', 'technician_ids')) {
            $updatePayload['technician_ids'] = [$assigneeId];
        }

        $ticket->update($updatePayload);

        // Jika tiket PSB bertautan ke Instalasi, sinkronkan teknisi pada SPK Instalasi terkait
        if (!empty($ticket->installation_id)) {
            $inst = \App\Models\CRM\Installation::withoutGlobalScopes()->find($ticket->installation_id);
            if ($inst && !in_array(strtolower((string) $inst->status), ['completed', 'verified', 'active', 'canceled', 'cancelled'], true)) {
                $inst->technician_id = $assigneeId;
                $inst->assigned_to = $assigneeId;
                if (Schema::hasColumn('installations', 'technician_ids')) {
                    $inst->technician_ids = [$assigneeId];
                }
                if ($inst->status === 'pending') {
                    $inst->status = 'scheduled';
                }
                $inst->save();
            }
        }

        Event::dispatch(TicketAssignedEvent::create(
            (string) $ticket->id,
            (string) $assigneeId,
            (string) $userId,
        ));
        \App\Events\FieldService\TicketOperationalEvent::dispatch('assigned', $ticket, $userId);
        Log::info('Ticket assigned', ['ticket_id' => $ticket->id, 'assignee' => $assigneeId, 'by' => $userId]);

        try {
            app(\App\Services\Support\MaintenanceWorkOrderService::class)->syncFromTicket($ticket, $userId);
        } catch (\Throwable $maintEx) {
            Log::warning('Auto sync Maintenance WO on assign failed non-fatal: ' . $maintEx->getMessage());
        }
    }

    public function bulkAssign(array $ids, int $assigneeId, int $userId): int
    {
        $count = 0;
        foreach ($ids as $id) {
            try {
                $this->assign((int) $id, $assigneeId, $userId);
                $count++;
            } catch (\Throwable $e) {
                Log::warning('Bulk assign skip', ['id' => $id, 'err' => $e->getMessage()]);
            }
        }
        return $count;
    }

    public function syncLinkedInstallationCompleted(Ticket $ticket, int $userId): void
    {
        if (empty($ticket->installation_id)) {
            return;
        }

        try {
            $inst = \App\Models\CRM\Installation::withoutGlobalScopes()->find($ticket->installation_id);
            if ($inst && !in_array(strtolower((string) $inst->status), ['completed', 'verified', 'active', 'canceled', 'cancelled'], true)) {
                $inst->status = 'completed';
                $inst->completed_at = $inst->completed_at ?: now();
                $inst->completed_by = $inst->completed_by ?: $userId;
                $inst->save();
            }
        } catch (\Throwable $e) {
            Log::warning('Sync linked installation on ticket resolution failed: ' . $e->getMessage());
        }
    }

    public function resolve(int $ticketId, ?string $note, int $userId): Ticket
    {
        return DB::transaction(function () use ($ticketId, $note, $userId) {
            $ticket = Ticket::findOrFail($ticketId);
            $payload = [
                'status' => 'resolved',
                'resolved_at' => $ticket->resolved_at ?: now(),
                'resolved_by' => $ticket->resolved_by ?: $userId,
            ];
            if ($note !== null && trim($note) !== '' && \Illuminate\Support\Facades\Schema::hasColumn('tickets', 'resolution_notes')) {
                $payload['resolution_notes'] = trim($note);
            }
            $ticket->update($payload);

            // Sinkronkan status WO Maintenance terkait jika belum completed
            try {
                \App\Models\Support\SupportMaintenance::withoutGlobalScopes()
                    ->where(function ($q) use ($ticket) {
                        $q->where('ticket_id', $ticket->id);
                        if (!empty($ticket->maintenance_wo_id)) {
                            $q->orWhere('id', $ticket->maintenance_wo_id);
                        }
                    })
                    ->whereNotIn('status', ['completed', 'cancelled'])
                    ->update([
                        'status' => 'completed',
                        'completed_at' => now(),
                        'resolution_notes' => $note ?: $ticket->resolution_notes,
                        'updated_by' => $userId,
                    ]);
            } catch (\Throwable $maintEx) {
                Log::warning('Sync maintenance status on ticket resolve failed: ' . $maintEx->getMessage());
            }

            $this->syncLinkedInstallationCompleted($ticket, $userId);

            Event::dispatch(TicketResolvedEvent::create(
                (string) $ticketId,
                (string) $userId,
                $note ?: $ticket->resolution_notes,
            ));
            \App\Events\FieldService\TicketOperationalEvent::dispatch('resolved', $ticket, $userId);
            return $ticket;
        });
    }

    public function bulkResolve(array $ids, ?string $note, int $userId): int
    {
        $count = 0;
        foreach ($ids as $id) {
            try {
                $this->resolve((int) $id, $note, $userId);
                $count++;
            } catch (\Throwable $e) {
                Log::warning('Bulk resolve skip', ['id' => $id, 'err' => $e->getMessage()]);
            }
        }
        return $count;
    }

    public function close(int $ticketId, int $userId): Ticket
    {
        return DB::transaction(function () use ($ticketId, $userId) {
            $ticket = Ticket::findOrFail($ticketId);
            $ticket->update(['status' => 'closed']);
            $this->syncLinkedInstallationCompleted($ticket, $userId);
            Event::dispatch(TicketClosedEvent::create(
                (string) $ticketId,
                (string) $userId,
            ));
            return $ticket;
        });
    }

    public function bulkClose(array $ids, int $userId): int
    {
        $count = 0;
        foreach ($ids as $id) {
            try {
                $this->close((int) $id, $userId);
                $count++;
            } catch (\Throwable $e) {
                Log::warning('Bulk close skip', ['id' => $id, 'err' => $e->getMessage()]);
            }
        }
        return $count;
    }

    public function bulkDelete(array $ids): int
    {
        return $this->scopedQuery()->whereIn('id', $ids)->delete();
    }

    public function exportCsv($rows): StreamedResponse
    {
        $filename = 'Tickets_' . now()->format('YmdHis') . '.csv';
        $headers = ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => "attachment; filename=\"{$filename}\""];
        return response()->stream(function () use ($rows) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, ['Ticket ID', 'UUID', 'Title', 'Customer', 'Reseller', 'Category', 'Priority', 'Status', 'Assignee', 'Due Date', 'Last Update']);
            foreach ($rows as $r) {
                fputcsv($handle, [
                    $r->id,
                    $r->uuid,
                    $r->title,
                    $r->customer?->name ?? '-',
                    $r->reseller?->name ?? ($r->customer?->reseller?->name ?? 'Kantor Pusat (HQ)'),
                    $r->category,
                    $r->priority,
                    $r->status,
                    $r->assignedTo?->name ?? '-',
                    $r->due_date,
                    $r->updated_at,
                ]);
            }
            fclose($handle);
        }, 200, $headers);
    }

    /**
     * Dapatkan daftar assignee untuk ticket.
     * Assignee adalah administrator dan manager yang aktif.
     * DILARANG: supervisor/operator sebagai role — gunakan permission ticket.assign.
     */
    public function getAssigneeOptions(bool $attendedOnly = false): array
    {
        return app(UserQueryService::class)->getEligibleAssigneesWithAttendance($attendedOnly);
    }

    /**
     * Dapatkan daftar customer untuk ticket dari model CRM\Customer.
     * DILARANG: query User dengan role='customer' — customer entity ada di members table.
     */
    public function getCustomerOptions(): array
    {
        return Customer::withoutGuests()
            ->where('status', 'active')
            ->orderBy('name')
            ->pluck('name', 'id')
            ->toArray();
    }

    public function timeline(int $ticketId): array
    {
        $ticket = $this->scopedQuery()->with(['customer', 'assignedTo', 'reseller'])->findOrFail($ticketId);
        $events = [
            ['time' => $ticket->created_at, 'type' => 'create', 'title' => 'Tiket dibuat', 'by' => $ticket->customer?->name ?? 'Sistem', 'detail' => $ticket->description],
        ];
        if ($ticket->assignedTo) {
            $events[] = ['time' => $ticket->created_at->addMinutes(30), 'type' => 'assign', 'title' => 'Ditetapkan petugas', 'by' => 'Admin', 'detail' => 'Petugas: ' . $ticket->assignedTo->name];
        }
        if ($ticket->resolved_at) {
            $events[] = ['time' => $ticket->resolved_at, 'type' => 'resolve', 'title' => 'Tiket diselesaikan', 'by' => $ticket->assignedTo?->name ?? 'Petugas', 'detail' => $ticket->resolution_notes ?: 'Masalah telah diperbaiki'];
        }
        if ($ticket->status === 'closed') {
            $events[] = ['time' => $ticket->updated_at, 'type' => 'close', 'title' => 'Tiket ditutup', 'by' => 'Admin', 'detail' => 'Tiket selesai dan ditutup'];
        }
        usort($events, fn($a, $b) => $a['time'] <=> $b['time']);
        return ['ticket' => $ticket, 'events' => $events];
    }

    public function getCategories(): array
    {
        return config('ticket.categories', []);
    }

    public function getRootCauses(): array
    {
        return config('ticket.root_causes', []);
    }

    public function getResolutionCodes(): array
    {
        return config('ticket.resolution_codes', []);
    }

    public function getPriorities(): array
    {
        return config('ticket.priorities', []);
    }

    public function preliminaryDiagnosis(Ticket $ticket, array $diagnosisData, int $actorId): Ticket
    {
        return DB::transaction(function () use ($ticket, $diagnosisData, $actorId) {
            $remoteResult = $diagnosisData['remote_troubleshoot_result'] ?? null;
            $rootCause = $diagnosisData['root_cause'] ?? null;

            $updateData = [
                'preliminary_diagnosis' => $diagnosisData,
            ];
            if ($remoteResult) {
                $updateData['remote_troubleshoot_result'] = $remoteResult;
            }
            if ($rootCause) {
                $updateData['root_cause'] = $rootCause;
            }

            $ticket->update($updateData);

            try {
                app(\App\Services\Workforce\UnifiedFieldService::class)->syncTicket($ticket, $actorId);
            } catch (\Throwable $e) {
                Log::warning('[TicketService] syncTicket after preliminaryDiagnosis failed: ' . $e->getMessage());
            }

            return $ticket->fresh();
        });
    }

    public function markMassOutage(array $ticketIds, string $reason, ?int $odpId, int $actorId): array
    {
        return DB::transaction(function () use ($ticketIds, $reason, $odpId, $actorId) {
            $tickets = Ticket::whereIn('id', $ticketIds)->get();
            $count = 0;

            foreach ($tickets as $ticket) {
                $ticket->update([
                    'is_mass_outage' => true,
                    'category' => 'mass_outage',
                    'priority' => 'urgent',
                    'affected_odp_id' => $odpId,
                    'affected_onu_count' => count($tickets),
                    'description' => $ticket->description . "\n[GANGGUAN MASSAL]: " . $reason,
                ]);

                try {
                    app(\App\Services\Support\SlaTrackingService::class)->initializeSla($ticket, force: true);
                } catch (\Throwable) {}

                try {
                    app(\App\Services\Workforce\UnifiedFieldService::class)->syncTicket($ticket, $actorId);
                } catch (\Throwable) {}

                $count++;
            }

            return [
                'success' => true,
                'affected_tickets_count' => $count,
                'affected_count' => $count,
                'message' => "Sebanyak {$count} tiket berhasil ditandai sebagai Gangguan Massal.",
            ];
        });
    }

    public function resolveWithRootCause(
        Ticket $ticket,
        string $rootCause,
        string $resolutionCode,
        ?string $notes = null,
        ?float $opticalRx = null,
        int $userId = 1
    ): Ticket {
        return DB::transaction(function () use ($ticket, $rootCause, $resolutionCode, $notes, $opticalRx, $userId) {
            $payload = [
                'status' => 'resolved',
                'resolved_at' => now(),
                'resolved_by' => $userId,
                'root_cause' => $rootCause,
                'resolution_code' => $resolutionCode,
            ];

            if ($notes !== null && trim($notes) !== '') {
                $payload['resolution_notes'] = trim($notes);
            }
            if ($opticalRx !== null) {
                $payload['optical_power'] = $opticalRx;
            }

            $ticket->update($payload);

            try {
                \App\Models\Support\SupportMaintenance::withoutGlobalScopes()
                    ->where(function ($q) use ($ticket) {
                        $q->where('ticket_id', $ticket->id);
                        if (!empty($ticket->maintenance_wo_id)) {
                            $q->orWhere('id', $ticket->maintenance_wo_id);
                        }
                    })
                    ->whereNotIn('status', ['completed', 'cancelled'])
                    ->update([
                        'status' => 'completed',
                        'completed_at' => now(),
                        'resolution_notes' => $notes ?: $ticket->resolution_notes,
                        'updated_by' => $userId,
                    ]);
            } catch (\Throwable $maintEx) {
                Log::warning('Sync maintenance status on ticket resolve failed: ' . $maintEx->getMessage());
            }

            try {
                app(\App\Services\Workforce\UnifiedFieldService::class)->syncTicket($ticket, $userId);
            } catch (\Throwable $woEx) {
                Log::warning('Sync work order status on ticket resolve failed: ' . $woEx->getMessage());
            }

            Event::dispatch(TicketResolvedEvent::create(
                (string) $ticket->id,
                (string) $userId,
                $notes ?: $ticket->resolution_notes,
            ));
            \App\Events\FieldService\TicketOperationalEvent::dispatch('resolved', $ticket, $userId);

            return $ticket;
        });
    }
}
