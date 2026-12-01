<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\CRM\Installation;
use App\Models\Support\SupportMaintenance;
use App\Models\Support\Ticket;
use App\Models\User;
use App\Models\Workforce\Attendance;
use App\Models\Workforce\GPSLog;
use App\Models\Workforce\MaterialUsage;
use App\Models\Workforce\WorkOrder;
use App\Services\Support\SlaTrackingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class MobileWorkforceApiController extends Controller
{
    /**
     * Backward-compatible login endpoint for GenieACS Mobile Client.
     * Delegates to MobileAuthController logic.
     */
    public function login(Request $request): JsonResponse
    {
        return app(MobileAuthController::class)->login($request);
    }

    /**
     * Check if user is authorized to manage the given Work Order.
     */
    protected function authorizeWorkOrderAccess(User $user, WorkOrder $workOrder): ?JsonResponse
    {
        // 1. Check company isolation
        if ($user->company_id && $workOrder->company_id && $user->company_id !== $workOrder->company_id && !$user->isSuperAdmin()) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak: SPK ini milik perusahaan lain.',
            ], 403);
        }

        // 2. Cross-branch and assignment authorization (Directive Section 6)
        $techIds = array_map('intval', (array) ($workOrder->technician_ids ?? []));
        $isAssigned = ($workOrder->assigned_to && (int)$workOrder->assigned_to === (int)$user->id)
            || in_array((int)$user->id, $techIds, true);
        $isManagerOrAdmin = $this->isManagerOrAdmin($user);

        if ($user->branch_id && $workOrder->branch_id && (int)$user->branch_id !== (int)$workOrder->branch_id && !$user->isSuperAdmin()) {
            if (!$isAssigned && !$isManagerOrAdmin) {
                return response()->json([
                    'success' => false,
                    'message' => 'Akses ditolak: SPK ini milik cabang lain.',
                ], 403);
            }
        }

        // 3. Check technician assignment ownership
        if ($user->isTechnician() && !$user->isSuperAdmin() && !$isManagerOrAdmin) {
            if ($workOrder->assigned_to && !$isAssigned) {
                return response()->json([
                    'success' => false,
                    'message' => 'Akses ditolak: SPK ini ditugaskan kepada teknisi lain.',
                ], 403);
            }
        }

        return null;
    }

    /**
     * Find WorkOrder bypassing branch/reseller global scopes so detail/action endpoints stay parity with workOrders() list,
     * then rely on authorizeWorkOrderAccess() for RBAC/tenant/branch verification.
     */
    protected function findWorkOrderForMobile(int $id, array $with = []): WorkOrder
    {
        $query = WorkOrder::withoutGlobalScopes();
        if (!empty($with)) {
            $query->with($with);
        }

        return $query->findOrFail($id);
    }

    /**
     * Helper to verify if user has manager or administrator privileges.
     */
    protected function isManagerOrAdmin(User $user): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        // Direct check on user roles relation to prevent false positives from staff role fallbacks
        $hasManagerRole = $user->roles->contains(function ($role) {
            return in_array($role->name, ['manager', 'administrator', 'superadmin']);
        });

        if ($hasManagerRole) {
            return true;
        }

        $jobFunc = strtoupper((string)$user->job_function);
        return in_array($jobFunc, ['MANAGER', 'ADMINISTRATOR', 'ADMIN', 'NOC']);
    }

    /**
     * Get work orders (SPK) with dynamic filtering (Phase 2A).
     */
    public function workOrders(Request $request): JsonResponse
    {
        $user = $request->user();

        // Otomatis sinkronisasi tugas aktif (Tiket Gangguan & SPK Instalasi CRM) ke tabel WorkOrder sebelum query
        $this->syncActiveTasksToWorkOrders($user);

        $query = WorkOrder::withoutGlobalScopes()
            ->with([
                'customer' => fn ($q) => $q->withoutGlobalScopes(),
                'technician',
                'approver',
                'ticket' => fn ($q) => $q->withoutGlobalScopes()->with(['customer' => fn ($cq) => $cq->withoutGlobalScopes()->with('reseller'), 'reseller' => fn ($rq) => $rq->withoutGlobalScopes()]),
                'checklists',
                'materialUsages',
                'installation' => fn ($q) => $q->withoutGlobalScopes()->with([
                    'customer' => fn ($cq) => $cq->withoutGlobalScopes()->with('reseller'),
                    'reseller' => fn ($rq) => $rq->withoutGlobalScopes(),
                    'survey.prospect.reseller',
                    'package',
                ]),
            ])
            ->orderByRaw("CASE 
                WHEN priority = 'urgent' THEN 1 
                WHEN priority = 'high' THEN 2 
                WHEN priority = 'medium' THEN 3 
                ELSE 4 END")
            ->orderBy('id', 'desc');

        // Apply company scope
        if ($user->company_id && !$user->isSuperAdmin()) {
            $query->where(function ($q) use ($user) {
                $q->where('company_id', $user->company_id)
                    ->orWhereNull('company_id');
            });
        }

        // Apply reseller isolation explicitly when logged in as Reseller
        if (($user->hasRole(\App\Enums\UserRole::Reseller->value) || $user->isReseller()) && !$user->isSuperAdmin()) {
            $effectiveResellerId = $user->getEffectiveResellerId() ?: $user->id;
            $query->where('reseller_id', $effectiveResellerId);
        }

        // Apply branch & assignment scope (Cross-branch assignment supported per Directive Section 6)
        $hasTechIdsCol = false;
        try {
            $hasTechIdsCol = in_array('technician_ids', (new WorkOrder)->getConnection()->getSchemaBuilder()->getColumnListing('work_orders'));
        } catch (\Throwable $e) {
            $hasTechIdsCol = false;
        }
        if ($user->isTechnician() && !$this->isManagerOrAdmin($user)) {
            $query->where(function ($q) use ($user, $hasTechIdsCol) {
                // 1. Show work orders assigned to this technician (regardless of branch)
                $q->where(function ($sub) use ($user, $hasTechIdsCol) {
                    $sub->where('assigned_to', $user->id);
                    if ($hasTechIdsCol) {
                        $sub->orWhereJsonContains('technician_ids', $user->id)
                            ->orWhereJsonContains('technician_ids', (string) $user->id);
                    }
                });
                // 2. Or unassigned work orders in their home branch or global (null branch_id)
                $q->orWhere(function ($sub) use ($user) {
                    $sub->whereNull('assigned_to');
                    if ($user->branch_id) {
                        $sub->where(function ($bq) use ($user) {
                            $bq->where('branch_id', $user->branch_id)
                                ->orWhereNull('branch_id');
                        });
                    }
                });
            });
        } elseif ($user->branch_id && !$user->isSuperAdmin()) {
            $query->where(function ($q) use ($user) {
                $q->where('branch_id', $user->branch_id)
                    ->orWhereNull('branch_id');
            });
        }

        // Filter by status (single or comma-separated)
        if ($request->filled('status')) {
            $statuses = array_map('trim', explode(',', (string)$request->input('status')));
            $query->whereIn('status', $statuses);
        }

        // Filter by type (installation, troubleshooting, maintenance, survey)
        if ($request->filled('type')) {
            $types = array_map('trim', explode(',', strtolower((string)$request->input('type'))));
            $query->whereIn('type', $types);
        }

        // Filter by priority
        if ($request->filled('priority')) {
            $query->where('priority', strtolower((string)$request->input('priority')));
        }

        // Filter by assigned technician (for manager/admin)
        if ($request->filled('assigned_to')) {
            $query->where('assigned_to', (int)$request->input('assigned_to'));
        }

        // Filter by search query
        if ($request->filled('search')) {
            $search = '%' . trim((string)$request->input('search')) . '%';
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', $search)
                    ->orWhere('description', 'like', $search)
                    ->orWhere('notes', 'like', $search)
                    ->orWhereHas('customer', function ($cq) use ($search) {
                        $cq->where('name', 'like', $search)
                            ->orWhere('email', 'like', $search)
                            ->orWhere('whatsapp', 'like', $search)
                            ->orWhere('address', 'like', $search)
                            ->orWhere('customer_code', 'like', $search);
                    });
            });
        }

        $rawWorkOrders = $query->limit(100)->get();

        // Filter out legacy/stale duplicate WorkOrders so 1 Ticket / PSB produces strictly 1 job card
        $workOrders = $rawWorkOrders->filter(function (WorkOrder $wo) {
            if ($wo->source_type === 'ticket' && $wo->ticket) {
                $cat = strtolower((string) $wo->ticket->category);
                if (in_array($cat, ['installation', 'psb'], true) && !empty($wo->ticket->installation_id)) {
                    return false;
                }
            }

            if ($wo->source_type === 'maintenance') {
                $title = (string) $wo->title;
                if (!empty($wo->ticket_id)
                    || str_starts_with($title, 'Pemeliharaan: Perbaikan Gangguan:')
                    || str_starts_with($title, 'Perbaikan Gangguan:')) {
                    return false;
                }
            }

            return true;
        })->values();

        $formatted = $workOrders->map(fn(WorkOrder $wo) => $this->formatWorkOrder($wo, $user));

        return response()->json([
            'success' => true,
            'data' => $formatted,
            'summary' => [
                'total' => $workOrders->count(),
                'pending' => $workOrders->where('status', 'pending')->count(),
                'assigned' => $workOrders->where('status', 'assigned')->count(),
                'in_progress' => $workOrders->where('status', 'in_progress')->count(),
                'pending_approval' => $workOrders->where('status', 'pending_approval')->count(),
                'completed' => $workOrders->where('status', 'completed')->count(),
            ],
        ]);
    }

    /**
     * Show single work order detail (Phase 2A).
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $workOrder = $this->findWorkOrderForMobile($id, [
            'customer' => fn ($q) => $q->withoutGlobalScopes()->with('reseller'),
            'technician',
            'approver',
            'ticket' => fn ($q) => $q->withoutGlobalScopes()->with(['customer' => fn ($cq) => $cq->withoutGlobalScopes()->with('reseller'), 'reseller' => fn ($rq) => $rq->withoutGlobalScopes()]),
            'installation' => fn ($q) => $q->withoutGlobalScopes()->with([
                'customer' => fn ($cq) => $cq->withoutGlobalScopes()->with('reseller'),
                'reseller' => fn ($rq) => $rq->withoutGlobalScopes(),
                'survey.prospect.reseller',
                'package',
            ]),
            'checklists',
            'materialUsages',
            'branch',
        ]);

        if ($authCheck = $this->authorizeWorkOrderAccess($user, $workOrder)) {
            return $authCheck;
        }

        return response()->json([
            'success' => true,
            'data' => $this->formatWorkOrder($workOrder, $user, true),
        ]);
    }

    /**
     * Assign technician to work order (Phase 2A - Manager/Admin only).
     */
    public function assign(Request $request, int $id): JsonResponse
    {
        $user = $request->user();

        if (!$this->isManagerOrAdmin($user)) {
            return response()->json([
                'success' => false,
                'message' => 'Hanya Administrator atau Manager yang berwenang menugaskan teknisi.',
            ], 403);
        }

        $workOrder = $this->findWorkOrderForMobile($id);

        if ($authCheck = $this->authorizeWorkOrderAccess($user, $workOrder)) {
            return $authCheck;
        }

        $request->validate([
            'technician_id' => 'required|integer|exists:users,id',
            'notes' => 'nullable|string|max:500',
        ]);

        $technician = User::findOrFail($request->input('technician_id'));

        // Validate technician branch isolation
        if ($user->branch_id && $technician->branch_id && $user->branch_id !== $technician->branch_id && !$user->isSuperAdmin()) {
            return response()->json([
                'success' => false,
                'message' => 'Teknisi yang dipilih berada di cabang yang berbeda.',
            ], 422);
        }

        $newStatus = in_array($workOrder->status, ['pending', 'cancelled']) ? 'assigned' : $workOrder->status;

        $workOrder->update([
            'assigned_to' => $technician->id,
            'status' => $newStatus,
            'notes' => $request->input('notes') ?? $workOrder->notes,
        ]);

        if ($workOrder->ticket_id) {
            Ticket::withoutGlobalScopes()
                ->where('id', $workOrder->ticket_id)
                ->update(['assigned_to' => $technician->id, 'status' => 'assigned']);
        }

        return response()->json([
            'success' => true,
            'message' => "SPK #{$id} berhasil ditugaskan kepada teknisi {$technician->name}.",
            'data' => $this->formatWorkOrder($workOrder->fresh(['technician', 'customer']), $user),
        ]);
    }

    /**
     * Update work order operational status (Phase 2A State Machine).
     */
    public function updateStatus(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $workOrder = $this->findWorkOrderForMobile($id);

        if ($authCheck = $this->authorizeWorkOrderAccess($user, $workOrder)) {
            return $authCheck;
        }

        $request->validate([
            'status' => 'required|string|in:draft,open,verified,assigned,accepted,on_the_way,checked_in,in_progress,pending,submitted,qc_review,pending_approval,completed,closed,revision,rejected,cancelled',
            'notes' => 'nullable|string|max:1000',
            'pending_reason' => 'nullable|string|max:500',
            'cancellation_reason' => 'nullable|string|max:500',
            'root_cause' => 'nullable|string|max:100',
            'resolution_code' => 'nullable|string|max:100',
            'rejection_reason' => 'nullable|string|max:500',
        ]);

        $targetStatus = strtolower((string)$request->input('status'));
        $notes = $request->input('notes');
        $isManager = $this->isManagerOrAdmin($user);

        // Jika Manager menyetujui (completed) atau menolak (rejected), gunakan UnifiedQcApprovalService SSOT
        if ($isManager && $targetStatus === 'completed') {
            try {
                $approvedWo = app(\App\Services\Workforce\UnifiedQcApprovalService::class)->approve($workOrder, $user, $notes);
                return response()->json([
                    'success' => true,
                    'message' => "QC SPK #{$id} berhasil disetujui (Completed).",
                    'data' => $this->formatWorkOrder($approvedWo, $user),
                ]);
            } catch (\Illuminate\Auth\Access\AuthorizationException $e) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 403);
            } catch (\Throwable $e) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
            }
        }

        if ($isManager && $targetStatus === 'rejected') {
            try {
                $rejectedWo = app(\App\Services\Workforce\UnifiedQcApprovalService::class)->reject($workOrder, $user, $notes ?: 'Pekerjaan perlu direvisi');
                return response()->json([
                    'success' => true,
                    'message' => "QC SPK #{$id} ditolak dan dikembalikan ke teknisi untuk revisi.",
                    'data' => $this->formatWorkOrder($rejectedWo, $user),
                ]);
            } catch (\Illuminate\Auth\Access\AuthorizationException $e) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 403);
            } catch (\Throwable $e) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
            }
        }

        if (!$isManager && $targetStatus === 'completed') {
            $targetStatus = 'pending_approval';
        }

        // State Machine validation & Documentation Gate
        try {
            \App\Services\Workforce\WorkOrderStateMachine::validateTransition(
                $workOrder->status,
                $targetStatus,
                $user,
                $workOrder,
                $request->only(['notes', 'pending_reason', 'cancellation_reason', 'rejection_reason', 'root_cause', 'resolution_code'])
            );
        } catch (\Illuminate\Validation\ValidationException $e) {
            $firstMsg = $e->validator->errors()->first();
            return response()->json(['success' => false, 'message' => $firstMsg ?: 'Transisi status tidak valid.'], 422);
        }

        if (!$isManager) {
            // Technician rules: completion requests are routed to pending_approval / qc_review
            if ($targetStatus === 'completed') {
                $targetStatus = 'pending_approval';
            }

            // Quality & Documentation Gate (Phase 12 Integrity Gate)
            if (in_array($targetStatus, ['completed', 'pending_approval'])) {
                $isForce = (bool) $request->input('force', false);
                if (!$isForce) {
                    $woPhotos = (array) ($workOrder->evidence_photos ?? []);
                    if (empty($woPhotos) && !empty($workOrder->photos)) {
                        $woPhotos = (array) $workOrder->photos;
                    }
                    if (empty($woPhotos) && $workOrder->installation && !empty($workOrder->installation->photos)) {
                        $woPhotos = (array) $workOrder->installation->photos;
                    }
                    if (empty($woPhotos) && $workOrder->ticket && !empty($workOrder->ticket->photos)) {
                        $woPhotos = (array) $workOrder->ticket->photos;
                    }
                    $photoCount = count($woPhotos);
                    $isInstallation = in_array(strtolower((string)$workOrder->type), ['installation', 'psb', 'install']);
                    $hasSignature = !empty($workOrder->customer_signature);

                    if ($isInstallation && ($photoCount < 1 || ($photoCount < 2 && !$hasSignature))) {
                        return response()->json([
                            'success' => false,
                            'message' => 'Dokumentasi PSB belum lengkap: Harap unggah foto bukti pekerjaan (sebelum, ODP/ONT, dan sesudah) atau tanda tangan pelanggan sebelum menyelesaikan SPK.',
                            'required_evidence' => true,
                            'current_photos_count' => $photoCount,
                        ], 422);
                    } elseif (!$isInstallation && $photoCount < 1) {
                        return response()->json([
                            'success' => false,
                            'message' => 'Dokumentasi tiket belum lengkap: Harap unggah minimal foto titik kendala atau hasil perbaikan sebelum menyelesaikan penanganan.',
                            'required_evidence' => true,
                            'current_photos_count' => $photoCount,
                        ], 422);
                    }
                }
            }
        }

        $updates = [
            'status' => $targetStatus,
        ];

        // Auto log GPS if provided during status transition
        if ($request->filled('latitude') && $request->filled('longitude')) {
            $updates['latitude'] = (float) $request->input('latitude');
            $updates['longitude'] = (float) $request->input('longitude');
            try {
                GPSLog::create([
                    'uuid' => (string) Str::uuid(),
                    'user_id' => $user->id,
                    'latitude' => (float) $request->input('latitude'),
                    'longitude' => (float) $request->input('longitude'),
                    'accuracy' => (float) $request->input('accuracy', 0),
                    'logged_at' => now(),
                ]);
            } catch (\Throwable $e) {}
        }

        if ($notes) {
            $updates['notes'] = $workOrder->notes ? ($workOrder->notes . "\n[" . now()->toDateTimeString() . " {$user->name}]: " . $notes) : $notes;
        }

        if ($request->filled('root_cause')) {
            $updates['root_cause'] = $request->input('root_cause');
        }
        if ($request->filled('resolution_code')) {
            $updates['resolution_code'] = $request->input('resolution_code');
        }
        if ($request->filled('rejection_reason')) {
            $updates['rejection_reason'] = $request->input('rejection_reason');
        }

        if ($targetStatus === 'in_progress') {
            if (!$workOrder->started_at) {
                $updates['started_at'] = now();
            }
            $updates['assigned_to'] = $workOrder->assigned_to ?? $user->id;

            if ($workOrder->ticket_id) {
                Ticket::withoutGlobalScopes()
                    ->where('id', $workOrder->ticket_id)
                    ->update(['status' => 'in_progress']);

                if (\Illuminate\Support\Facades\Schema::hasTable('support_maintenances')) {
                    \Illuminate\Support\Facades\DB::table('support_maintenances')
                        ->where('ticket_id', $workOrder->ticket_id)
                        ->update(['status' => 'in_progress', 'updated_at' => now()]);
                }
            }

            if ($workOrder->installation_id) {
                \App\Models\CRM\Installation::withoutGlobalScopes()
                    ->where('id', $workOrder->installation_id)
                    ->update([
                        'status' => 'in_progress',
                        'assigned_to' => $workOrder->assigned_to ?? $user->id,
                        'technician_id' => $workOrder->assigned_to ?? $user->id,
                    ]);
            }
        } elseif ($targetStatus === 'pending_approval') {
            // Waiting for supervisor approval - tandai pekerjaan fisik selesai di CRM Installation & SupportMaintenance
            if ($workOrder->ticket_id) {
                if (\Illuminate\Support\Facades\Schema::hasTable('support_maintenances')) {
                    \Illuminate\Support\Facades\DB::table('support_maintenances')
                        ->where('ticket_id', $workOrder->ticket_id)
                        ->update([
                            'status' => 'completed',
                            'completed_at' => now(),
                            'resolution_notes' => $notes ?: null,
                            'updated_at' => now(),
                        ]);
                }
            }

            if ($workOrder->installation_id) {
                $instUpdates = [
                    'status' => 'completed',
                    'completed_at' => now(),
                    'completed_by' => $user->id,
                ];
                if (!empty($workOrder->optical_rx_power)) {
                    $instUpdates['optical_power'] = (string) $workOrder->optical_rx_power;
                }
                \App\Models\CRM\Installation::withoutGlobalScopes()
                    ->where('id', $workOrder->installation_id)
                    ->update($instUpdates);
            }
        } elseif ($targetStatus === 'completed') {
            $updates['completed_at'] = $workOrder->completed_at ?? now();
            $updates['approved_by'] = $user->id;
            $updates['approved_at'] = now();

            if ($workOrder->ticket_id) {
                Ticket::withoutGlobalScopes()
                    ->where('id', $workOrder->ticket_id)
                    ->update([
                        'status' => 'resolved',
                        'resolved_at' => now(),
                        'resolution_notes' => $notes ?: null,
                    ]);

                if (\Illuminate\Support\Facades\Schema::hasTable('support_maintenances')) {
                    \Illuminate\Support\Facades\DB::table('support_maintenances')
                        ->where('ticket_id', $workOrder->ticket_id)
                        ->update([
                            'status' => 'completed',
                            'completed_at' => now(),
                            'resolution_notes' => $notes ?: null,
                            'updated_at' => now(),
                        ]);
                }
            }

            if ($workOrder->installation_id) {
                $inst = \App\Models\CRM\Installation::withoutGlobalScopes()->find($workOrder->installation_id);
                if ($inst) {
                    $inst->update([
                        'status' => 'verified',
                        'completed_at' => $inst->completed_at ?? ($workOrder->completed_at ?? now()),
                        'completed_by' => $inst->completed_by ?: $user->id,
                    ]);
                    if ($inst->survey) {
                        $inst->survey->update(['status' => 'completed']);
                    }
                }
            }
        } elseif ($targetStatus === 'closed') {
            $updates['completed_at'] = $workOrder->completed_at ?? now();
            $updates['approved_by'] = $workOrder->approved_by ?? $user->id;
            $updates['approved_at'] = $workOrder->approved_at ?? now();

            if ($workOrder->ticket_id) {
                Ticket::withoutGlobalScopes()
                    ->where('id', $workOrder->ticket_id)
                    ->update([
                        'status' => 'closed',
                        'closed_at' => now(),
                    ]);
            }
        } elseif ($targetStatus === 'pending') {
            $pendingReason = $request->input('pending_reason') ?: $notes;
            if ($pendingReason) {
                $updates['notes'] = $workOrder->notes
                    ? ($workOrder->notes . "\n[" . now()->toDateTimeString() . " PENDING - {$user->name}]: " . $pendingReason)
                    : $pendingReason;
            }
        } elseif ($targetStatus === 'cancelled') {
            if ($workOrder->ticket_id) {
                Ticket::withoutGlobalScopes()
                    ->where('id', $workOrder->ticket_id)
                    ->update(['status' => 'closed']);

                if (\Illuminate\Support\Facades\Schema::hasTable('support_maintenances')) {
                    \Illuminate\Support\Facades\DB::table('support_maintenances')
                        ->where('ticket_id', $workOrder->ticket_id)
                        ->update(['status' => 'cancelled', 'updated_at' => now()]);
                }
            }

            if ($workOrder->installation_id) {
                \App\Models\CRM\Installation::withoutGlobalScopes()
                    ->where('id', $workOrder->installation_id)
                    ->update(['status' => 'cancelled']);
            }
        }

        if ($workOrder->source_type === 'maintenance' && $workOrder->source_id && \Illuminate\Support\Facades\Schema::hasTable('support_maintenances')) {
            $maintStatus = in_array($targetStatus, ['completed', 'pending_approval']) ? 'completed' : ($targetStatus === 'in_progress' ? 'in_progress' : ($targetStatus === 'cancelled' ? 'cancelled' : 'scheduled'));
            $maintUpdates = [
                'status' => $maintStatus,
                'resolution_notes' => $notes ?: null,
                'completed_at' => in_array($targetStatus, ['completed', 'pending_approval']) ? now() : null,
                'updated_at' => now(),
            ];
            if ($request->filled('latitude') && $request->filled('longitude')) {
                $maintUpdates['latitude'] = (float) $request->input('latitude');
                $maintUpdates['longitude'] = (float) $request->input('longitude');
            }
            \Illuminate\Support\Facades\DB::table('support_maintenances')
                ->where('id', $workOrder->source_id)
                ->update($maintUpdates);

            // Two-way sync: jika maintenance ini terikat pada tiket, selesaikan tiketnya juga
            $maintRow = \Illuminate\Support\Facades\DB::table('support_maintenances')->where('id', $workOrder->source_id)->first();
            if ($maintRow && !empty($maintRow->ticket_id) && in_array($targetStatus, ['completed', 'pending_approval'])) {
                Ticket::withoutGlobalScopes()
                    ->where('id', $maintRow->ticket_id)
                    ->update([
                        'status' => 'resolved',
                        'resolved_at' => now(),
                        'resolution_notes' => $notes ?: null,
                    ]);
            }

            // Phase 4: Recurring Maintenance Spawn on completion
            if ($targetStatus === 'completed') {
                $maintModel = \App\Models\Support\SupportMaintenance::withoutGlobalScopes()->find($workOrder->source_id);
                if ($maintModel && $maintModel->is_recurring) {
                    try {
                        app(\App\Services\Support\MaintenanceService::class)->spawnNextRecurringMaintenance($maintModel);
                    } catch (\Throwable $re) {
                        \Illuminate\Support\Facades\Log::warning("[MobileWorkforceApiController] Recurring maintenance spawn warning: {$re->getMessage()}");
                    }
                }
            }
        }

        if ($workOrder->source_type === 'survey' && $workOrder->source_id && \Illuminate\Support\Facades\Schema::hasTable('surveys')) {
            \Illuminate\Support\Facades\DB::table('surveys')
                ->where('id', $workOrder->source_id)
                ->update([
                    'status' => $targetStatus === 'completed' ? 'completed' : ($targetStatus === 'in_progress' ? 'in_progress' : ($targetStatus === 'cancelled' ? 'canceled' : 'scheduled')),
                    'notes' => $notes ?: null,
                    'completed_at' => $targetStatus === 'completed' ? now() : null,
                    'updated_at' => now(),
                ]);
        }

        if ($workOrder->ticket_id) {
            $ticketSync = array_filter([
                'root_cause' => $updates['root_cause'] ?? null,
                'resolution_code' => $updates['resolution_code'] ?? null,
                'rejection_reason' => $updates['rejection_reason'] ?? null,
            ]);
            if (!empty($ticketSync)) {
                Ticket::withoutGlobalScopes()
                    ->where('id', $workOrder->ticket_id)
                    ->update($ticketSync);
            }
        }

        $workOrder->update($updates);

        // Auto-Close Rule Engine Evaluation (Shadow Mode / Active Mode)
        $autoCloseEval = null;
        if (in_array($targetStatus, ['pending_approval', 'submitted'])) {
            try {
                $autoCloseEval = app(\App\Services\Workforce\AutoCloseRuleEngine::class)->evaluate($workOrder->fresh());
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning("[WorkforceApi] AutoCloseRuleEngine error: " . $e->getMessage());
            }
        }

        // Dispatch Operational Notification Event
        if ($targetStatus === 'in_progress') {
            \App\Events\FieldService\WorkOrderOperationalEvent::dispatch('started', $workOrder, $user->id);
        } elseif ($targetStatus === 'pending_approval') {
            \App\Events\FieldService\WorkOrderOperationalEvent::dispatch('completed', $workOrder, $user->id);
        } elseif ($targetStatus === 'completed') {
            \App\Events\FieldService\WorkOrderOperationalEvent::dispatch('approved', $workOrder, $user->id);
        }

        $resData = [
            'success' => true,
            'status' => $targetStatus,
            'message' => "Status SPK #{$id} berhasil diperbarui menjadi {$targetStatus}.",
            'data' => $this->formatWorkOrder($workOrder->fresh(['technician', 'customer', 'approver']), $user),
        ];

        if ($autoCloseEval) {
            $resData['auto_close_evaluation'] = $autoCloseEval;
        }

        return response()->json($resData);
    }

    /**
     * Start work order (mark in progress) - convenience wrapper.
     */
    public function startWorkOrder(Request $request, int $id): JsonResponse
    {
        $request->merge(['status' => 'in_progress']);
        return $this->updateStatus($request, $id);
    }

    /**
     * Complete work order (mark completed) - convenience wrapper.
     */
    public function completeWorkOrder(Request $request, int $id): JsonResponse
    {
        $request->merge(['status' => 'completed']);
        return $this->updateStatus($request, $id);
    }

    /**
     * Close work order (supervisor permanent closure).
     */
    public function closeWorkOrder(Request $request, int $id): JsonResponse
    {
        $request->merge(['status' => 'closed']);
        return $this->updateStatus($request, $id);
    }

    /**
     * Accept work order assignment (Teknisi SOP konfirmasi penerimaan tugas).
     */
    public function acceptAssignment(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $workOrder = $this->findWorkOrderForMobile($id);

        if ($authCheck = $this->authorizeWorkOrderAccess($user, $workOrder)) {
            return $authCheck;
        }

        $isAssigned = (int) $workOrder->assigned_to === (int) $user->id
            || in_array((int) $user->id, array_map('intval', (array) ($workOrder->technician_ids ?? [])), true);

        if (!$isAssigned && !$this->isManagerOrAdmin($user)) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak ditugaskan pada SPK ini sehingga tidak dapat mengonfirmasi penerimaan tugas.',
            ], 403);
        }

        try {
            \App\Services\Workforce\WorkOrderStateMachine::validateTransition(
                $workOrder->status,
                \App\Services\Workforce\WorkOrderStateMachine::STATUS_ACCEPTED,
                $user,
                $workOrder
            );
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json(['success' => false, 'message' => $e->validator->errors()->first('status')], 422);
        }

        $workOrder->update([
            'status' => 'accepted',
            'acknowledged_at' => now(),
            'acknowledged_by' => $user->id,
        ]);

        if ($workOrder->ticket_id) {
            Ticket::withoutGlobalScopes()->where('id', $workOrder->ticket_id)->update([
                'acknowledged_at' => now(),
                'acknowledged_by' => $user->id,
            ]);
        }

        \App\Models\AuditLog::record(
            $user,
            'work_order_accepted',
            "Teknisi {$user->name} mengonfirmasi penerimaan penugasan SPK #{$id}",
            ['work_order_id' => $id, 'technician_id' => $user->id],
            $workOrder
        );

        \App\Events\FieldService\WorkOrderOperationalEvent::dispatch('accepted', $workOrder, $user->id);

        return response()->json([
            'success' => true,
            'status' => 'accepted',
            'message' => "Penugasan SPK #{$id} berhasil diterima. Selamat bertugas!",
            'data' => $this->formatWorkOrder($workOrder->fresh(['technician', 'customer', 'approver']), $user),
        ]);
    }

    /**
     * Reject work order assignment with mandatory reason (Teknisi SOP penolakan tugas).
     */
    public function rejectAssignment(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $workOrder = $this->findWorkOrderForMobile($id);

        if ($authCheck = $this->authorizeWorkOrderAccess($user, $workOrder)) {
            return $authCheck;
        }

        $request->validate([
            'reason' => 'required|string|min:5|max:500',
        ]);

        $reason = trim((string) $request->input('reason'));

        $isAssigned = (int) $workOrder->assigned_to === (int) $user->id
            || in_array((int) $user->id, array_map('intval', (array) ($workOrder->technician_ids ?? [])), true);

        if (!$isAssigned && !$this->isManagerOrAdmin($user)) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak berhak menolak SPK yang tidak ditugaskan kepada Anda.',
            ], 403);
        }

        $workOrder->update([
            'status' => 'open',
            'assigned_to' => null,
            'rejection_reason' => $reason,
            'notes' => $workOrder->notes ? ($workOrder->notes . "\n[" . now()->toDateTimeString() . " {$user->name}]: Penolakan tugas: {$reason}") : "Penolakan tugas: {$reason}",
        ]);

        if ($workOrder->ticket_id) {
            Ticket::withoutGlobalScopes()->where('id', $workOrder->ticket_id)->update([
                'status' => 'open',
                'assigned_to' => null,
                'rejection_reason' => $reason,
            ]);
        }

        \App\Models\AuditLog::record(
            $user,
            'work_order_assignment_rejected',
            "Teknisi {$user->name} menolak penugasan SPK #{$id}: {$reason}",
            ['work_order_id' => $id, 'technician_id' => $user->id, 'reason' => $reason],
            $workOrder
        );

        \App\Events\FieldService\WorkOrderOperationalEvent::dispatch('rejected', $workOrder, $user->id);

        return response()->json([
            'success' => true,
            'status' => 'open',
            'message' => "Penugasan SPK #{$id} berhasil ditolak dengan alasan: '{$reason}'. Notifikasi telah diteruskan ke NOC untuk penugasan ulang.",
            'data' => $this->formatWorkOrder($workOrder->fresh(['technician', 'customer', 'approver']), $user),
        ]);
    }

    /**
     * Get Ticket standard options for mobile client (Categories, Root Causes, Resolution Codes, Priorities).
     */
    public function ticketOptions(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => [
                'categories' => config('ticket.categories', []),
                'root_causes' => config('ticket.root_causes', []),
                'resolution_codes' => config('ticket.resolution_codes', []),
                'priorities' => config('ticket.priorities', []),
            ],
        ]);
    }

    /**
     * Get Maintenance standard options for mobile client (Types, Objects, Checklists, Periods, Inspection Results).
     */
    public function maintenanceOptions(Request $request): JsonResponse
    {
        /** @var \App\Services\Support\MaintenanceService $service */
        $service = app(\App\Services\Support\MaintenanceService::class);
        return response()->json([
            'success' => true,
            'data' => $service->getMaintenanceOptions(),
        ]);
    }

    /**
     * Get Maintenance history per asset or device.
     */
    public function assetMaintenanceHistory(Request $request): JsonResponse
    {
        $deviceId = $request->query('device_id') ?? $request->query('asset_id');
        if (!$deviceId) {
            return response()->json(['success' => false, 'message' => 'Parameter device_id atau asset_id wajib disertakan.'], 422);
        }
        $deviceType = $request->query('device_type');
        /** @var \App\Services\Support\MaintenanceService $service */
        $service = app(\App\Services\Support\MaintenanceService::class);
        $history = $service->getAssetMaintenanceHistory($deviceId, $deviceType);
        return response()->json([
            'success' => true,
            'data' => $history,
        ]);
    }

    /**
     * Submit checklist results for a maintenance work order.
     */
    public function saveMaintenanceChecklist(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $workOrder = $this->findWorkOrderForMobile($id);

        if ($authCheck = $this->authorizeWorkOrderAccess($user, $workOrder)) {
            return $authCheck;
        }

        $request->validate([
            'checklist_results' => 'required|array',
        ]);

        $results = $request->input('checklist_results');
        $workOrder->update(['checklist_results' => $results]);

        if ($workOrder->source_type === 'maintenance' && $workOrder->source_id) {
            \App\Models\Support\SupportMaintenance::withoutGlobalScopes()
                ->where('id', $workOrder->source_id)
                ->update(['checklist_results' => json_encode($results)]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Hasil checklist maintenance berhasil disimpan.',
            'data' => $workOrder->fresh(),
        ]);
    }

    /**
     * Submit inspection, measurements, photos, recommendations, and critical issue escalation for a maintenance work order.
     */
    public function saveMaintenanceInspection(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $workOrder = $this->findWorkOrderForMobile($id);

        if ($authCheck = $this->authorizeWorkOrderAccess($user, $workOrder)) {
            return $authCheck;
        }

        $request->validate([
            'inspection_result' => 'required|in:pass,warning,fail,needs_action',
            'measurements' => 'nullable|array',
            'recommendations' => 'nullable|string|max:1000',
            'before_photos' => 'nullable|array',
            'after_photos' => 'nullable|array',
            'has_critical_issue' => 'nullable|boolean',
            'critical_issue_title' => 'nullable|string|max:255',
            'critical_issue_description' => 'nullable|string|max:1000',
        ]);

        $inspectionResult = $request->input('inspection_result');
        $measurements = $request->input('measurements', []);
        $recommendations = $request->input('recommendations');
        $beforePhotos = $request->input('before_photos', []);
        $afterPhotos = $request->input('after_photos', []);
        $hasCritical = (bool) $request->input('has_critical_issue', false);
        if ($inspectionResult === 'fail') {
            $hasCritical = true;
        }

        $updatePayload = [
            'inspection_result' => $inspectionResult,
            'measurements' => $measurements,
            'recommendations' => $recommendations,
            'before_photos' => $beforePhotos,
            'after_photos' => $afterPhotos,
            'has_critical_issue' => $hasCritical,
        ];

        if (isset($measurements['optical_power_rx']) && is_numeric($measurements['optical_power_rx'])) {
            $updatePayload['optical_rx_power'] = (float) $measurements['optical_power_rx'];
        }
        if (isset($measurements['optical_power_tx']) && is_numeric($measurements['optical_power_tx'])) {
            $updatePayload['optical_tx_power'] = (float) $measurements['optical_power_tx'];
        }

        $workOrder->update($updatePayload);

        $correctiveTicket = null;
        $correctiveWorkOrder = null;

        // Sync to SupportMaintenance if linked
        if ($workOrder->source_type === 'maintenance' && $workOrder->source_id) {
            $maint = \App\Models\Support\SupportMaintenance::withoutGlobalScopes()->find($workOrder->source_id);
            if ($maint) {
                $maint->update([
                    'inspection_result' => $inspectionResult,
                    'measurements' => $measurements,
                    'recommendations' => $recommendations,
                    'before_photos' => $beforePhotos,
                    'after_photos' => $afterPhotos,
                    'has_critical_issue' => $hasCritical,
                ]);

                if ($hasCritical) {
                    /** @var \App\Services\Support\MaintenanceService $service */
                    $service = app(\App\Services\Support\MaintenanceService::class);
                    $correctiveTicket = $service->escalateCriticalIssue(
                        $maint,
                        [
                            'title' => $request->input('critical_issue_title') ?: 'Kerusakan Kritis Terdeteksi di Lapangan',
                            'description' => $request->input('critical_issue_description') ?: 'Ditemukan anomali kritis saat pemeliharaan.',
                            'notes' => $recommendations,
                        ],
                        $user->id
                    );
                    $correctiveWorkOrder = WorkOrder::withoutGlobalScopes()->where('ticket_id', $correctiveTicket->id)->first();
                }
            }
        }

        return response()->json([
            'success' => true,
            'message' => $hasCritical
                ? 'Inspeksi tersimpan. Kerusakan kritis telah dieskalasi menjadi Tiket Korektif & SPK Lapangan.'
                : 'Hasil inspeksi dan pengukuran maintenance berhasil disimpan.',
            'data' => [
                'work_order' => $workOrder->fresh(),
                'corrective_ticket' => $correctiveTicket,
                'corrective_work_order' => $correctiveWorkOrder,
            ],
        ]);
    }

    /**
     * Get list of active technicians in the user's branch for assignment.
     */
    public function technicians(Request $request): JsonResponse
    {
        $user = $request->user();

        $query = User::query()
            ->where('is_active', true)
            ->where(function ($q) {
                $q->whereHas('roles', function ($rq) {
                    $rq->whereIn('name', ['technician', 'Technician', 'teknisi']);
                })
                ->orWhereRaw('UPPER(COALESCE(job_function, "")) IN (?, ?)', ['TECHNICIAN', 'TEKNISI'])
                ->orWhereRaw('UPPER(COALESCE(job_title, "")) LIKE ?', ['%TEKNISI%'])
                ->orWhereRaw('UPPER(COALESCE(job_title, "")) LIKE ?', ['%TECHNICIAN%']);
            });

        if ($user->branch_id && !$user->isSuperAdmin()) {
            $query->where(function ($q) use ($user) {
                $q->where('branch_id', $user->branch_id)
                    ->orWhereNull('branch_id');
            });
        }

        $technicians = $query->select(['id', 'name', 'email', 'whatsapp', 'job_title', 'branch_id'])
            ->orderBy('name')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $technicians,
        ]);
    }

    /**
     * Record material usage under the specified work order.
     */
    public function addMaterialUsage(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $workOrder = $this->findWorkOrderForMobile($id);

        if ($authCheck = $this->authorizeWorkOrderAccess($user, $workOrder)) {
            return $authCheck;
        }

        $request->validate([
            'material_name' => 'required|string|max:255',
            'quantity' => 'required|numeric|min:0.01',
            'material_id' => 'nullable',
            'serial_number' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:500',
            'uuid' => 'nullable|string|max:100',
            'idempotency_key' => 'nullable|string|max:100',
        ]);

        $idempotencyKey = $request->input('idempotency_key') ?? $request->input('uuid');

        try {
            /** @var \App\Services\Inventory\StockMutationService $stockService */
            $stockService = app(\App\Services\Inventory\StockMutationService::class);
            $result = $stockService->recordWorkOrderMaterialUsage(
                workOrderId: $workOrder->id,
                technicianId: $user->id,
                materialIdOrCustodyId: $request->input('material_id', 0),
                quantity: (float) $request->input('quantity', 1),
                materialName: $request->input('material_name'),
                serialNumber: $request->input('serial_number'),
                notes: $request->input('notes'),
                idempotencyKey: $idempotencyKey
            );

            return response()->json([
                'success' => true,
                'message' => $result['message'],
                'data' => $result['material_usage'],
                'remaining_custody' => $result['remaining_custody'] ?? null,
            ]);
        } catch (\Illuminate\Auth\Access\AuthorizationException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 403);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => 'Gagal mencatat pemakaian material: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Add a new checklist item to the specified work order (Phase 2C).
     */
    public function addChecklist(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $workOrder = $this->findWorkOrderForMobile($id);

        if ($authCheck = $this->authorizeWorkOrderAccess($user, $workOrder)) {
            return $authCheck;
        }

        $request->validate([
            'item' => 'required|string|max:255',
        ]);

        $checklist = $workOrder->checklists()->create([
            'uuid' => (string) Str::uuid(),
            'item' => $request->input('item'),
            'completed' => false,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Item checklist berhasil ditambahkan.',
            'data' => [
                'id' => $checklist->id,
                'item' => $checklist->item,
                'completed' => false,
            ],
        ]);
    }

    /**
     * Toggle checklist item completion status (Phase 2C).
     */
    public function toggleChecklist(Request $request, int $id, int $checklistId): JsonResponse
    {
        $user = $request->user();
        $workOrder = $this->findWorkOrderForMobile($id);

        if ($authCheck = $this->authorizeWorkOrderAccess($user, $workOrder)) {
            return $authCheck;
        }

        $checklist = \App\Models\Workforce\WorkOrderChecklist::where('work_order_id', $id)->findOrFail($checklistId);

        $newCompleted = $request->has('completed') 
            ? (bool)$request->input('completed') 
            : !$checklist->completed;

        $checklist->update([
            'completed' => $newCompleted,
            'completed_at' => $newCompleted ? now() : null,
        ]);

        $total = $workOrder->checklists()->count();
        $completed = $workOrder->checklists()->where('completed', true)->count();

        return response()->json([
            'success' => true,
            'message' => 'Status checklist diperbarui.',
            'data' => [
                'id' => $checklist->id,
                'item' => $checklist->item,
                'completed' => (bool)$checklist->completed,
                'completed_at' => $checklist->completed_at?->toIso8601String(),
                'total_checklists' => $total,
                'completed_checklists' => $completed,
            ],
        ]);
    }

    /**
     * Save optical power measurements (RX/TX redaman dBm) (Phase 2C).
     */
    public function saveMeasurements(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $workOrder = $this->findWorkOrderForMobile($id);

        if ($authCheck = $this->authorizeWorkOrderAccess($user, $workOrder)) {
            return $authCheck;
        }

        $request->validate([
            'optical_rx_power' => 'required|numeric|between:-45,15',
            'optical_tx_power' => 'nullable|numeric|between:-45,15',
            'notes' => 'nullable|string|max:500',
        ]);

        $rx = (float)$request->input('optical_rx_power');
        $tx = $request->filled('optical_tx_power') ? (float)$request->input('optical_tx_power') : null;

        $updates = [
            'optical_rx_power' => $rx,
        ];
        if ($tx !== null) {
            $updates['optical_tx_power'] = $tx;
        }
        if ($request->filled('notes')) {
            $updates['notes'] = $workOrder->notes ? ($workOrder->notes . "\n[Redaman RX {$rx} dBm]: " . $request->input('notes')) : "Redaman RX {$rx} dBm: " . $request->input('notes');
        }

        $workOrder->update($updates);

        $quality = match (true) {
            $rx >= -23.0 && $rx <= -14.0 => 'Optimal (Bagus)',
            $rx >= -26.0 && $rx < -23.0 => 'Waspada (Batas Toleransi)',
            $rx < -26.0 => 'Kritis (Redaman Redup)',
            default => 'Tinggi',
        };

        return response()->json([
            'success' => true,
            'message' => "Hasil ukur redaman tersimpan: {$rx} dBm ({$quality}).",
            'data' => [
                'optical_rx_power' => $rx,
                'optical_tx_power' => $tx,
                'quality' => $quality,
            ],
        ]);
    }

    /**
     * Upload work evidence photo (Phase 2C & Phase 12 Addendum).
     * Accepts photo file, categories, GPS location, and idempotency key.
     */
    public function uploadEvidence(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $workOrder = $this->findWorkOrderForMobile($id);

        if ($authCheck = $this->authorizeWorkOrderAccess($user, $workOrder)) {
            return $authCheck;
        }

        $request->validate([
            'photo' => 'required|file|mimes:jpeg,png,jpg,webp|max:10240',
            'type' => 'nullable|string|max:50',
            'caption' => 'nullable|string|max:255',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'accuracy' => 'nullable|numeric|min:0',
            'captured_at' => 'nullable|string|max:50',
            'uuid' => 'nullable|string|max:64',
        ]);

        $file = $request->file('photo');
        $photoType = strtolower(trim((string)$request->input('type', 'general')));
        $caption = trim((string)$request->input('caption', ''));
        $lat = $request->filled('latitude') ? (float)$request->input('latitude') : null;
        $lng = $request->filled('longitude') ? (float)$request->input('longitude') : null;
        $acc = $request->filled('accuracy') ? (float)$request->input('accuracy') : null;
        $capturedAt = $request->input('captured_at') ?: now()->toIso8601String();
        $uuid = (string)($request->input('uuid') ?: Str::uuid());

        $filename = 'evidence_' . time() . '_' . Str::random(8) . '.' . $file->getClientOriginalExtension();
        try {
            $path = $file->storeAs('evidence/' . $id, $filename, 'public');
        } catch (\Throwable $e) {
            $path = $file->storeAs('public/evidence/' . $id, $filename);
        }

        // Guarantee copy in standard public storage for direct Nginx serving
        $publicDest = storage_path('app/public/evidence/' . $id . '/' . $filename);
        if (!file_exists($publicDest)) {
            @mkdir(dirname($publicDest), 0775, true);
            if (file_exists($file->getRealPath())) {
                @copy($file->getRealPath(), $publicDest);
            }
        }
        $publicUrl = '/storage/evidence/' . $id . '/' . $filename;

        $photos = is_array($workOrder->evidence_photos) ? $workOrder->evidence_photos : [];

        // Idempotency check: if photo with uuid exists, update entry
        $existingIndex = null;
        foreach ($photos as $i => $p) {
            if (is_array($p) && isset($p['uuid']) && $p['uuid'] === $uuid) {
                $existingIndex = $i;
                break;
            }
        }

        $photoData = [
            'uuid' => $uuid,
            'type' => $photoType,
            'category' => $photoType,
            'caption' => $caption,
            'url' => $publicUrl,
            'path' => $path,
            'latitude' => $lat,
            'longitude' => $lng,
            'accuracy' => $acc,
            'captured_at' => $capturedAt,
            'uploaded_by' => $user->id,
            'technician_name' => $user->name,
            'uploaded_at' => now()->toIso8601String(),
        ];

        if ($existingIndex !== null) {
            $photos[$existingIndex] = $photoData;
        } else {
            $photos[] = $photoData;
        }

        $workOrder->update(['evidence_photos' => $photos]);

        // Auto log GPS if technician provided coordinates
        if ($lat !== null && $lng !== null) {
            try {
                GPSLog::create([
                    'uuid' => (string) Str::uuid(),
                    'user_id' => $user->id,
                    'latitude' => $lat,
                    'longitude' => $lng,
                    'accuracy' => $acc ?: 0,
                    'logged_at' => now(),
                ]);
            } catch (\Throwable $e) {}
        }

        // Two-way sync to CRM Installation or Support Ticket
        if ($workOrder->installation_id) {
            try {
                $inst = Installation::withoutGlobalScopes()->find($workOrder->installation_id);
                if ($inst) {
                    $instPhotos = is_array($inst->photos) ? $inst->photos : [];
                    $instPhotos[] = $photoData;
                    $inst->update(['photos' => $instPhotos]);
                }
            } catch (\Throwable $e) {}
        }

        if ($workOrder->ticket_id) {
            try {
                $ticket = Ticket::withoutGlobalScopes()->find($workOrder->ticket_id);
                if ($ticket) {
                    $ticketPhotos = is_array($ticket->photos) ? $ticket->photos : [];
                    $ticketPhotos[] = $photoData;
                    $ticket->update(['photos' => $ticketPhotos]);
                }
            } catch (\Throwable $e) {}
        }

        return response()->json([
            'success' => true,
            'message' => 'Foto bukti pekerjaan berhasil diunggah dan diverifikasi.',
            'data' => [
                'photo' => $photoData,
                'photos' => $photos,
                'count' => count($photos),
            ],
        ]);
    }

    /**
     * Direct upload work evidence for Ticket (Phase 12 Addendum).
     */
    public function uploadTicketEvidence(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $ticket = Ticket::withoutGlobalScopes()->findOrFail($id);

        $request->validate([
            'photo' => 'required|file|mimes:jpeg,png,jpg,webp|max:10240',
            'type' => 'nullable|string|max:50',
            'caption' => 'nullable|string|max:255',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'accuracy' => 'nullable|numeric|min:0',
            'captured_at' => 'nullable|string|max:50',
            'uuid' => 'nullable|string|max:64',
        ]);

        $file = $request->file('photo');
        $photoType = strtolower(trim((string)$request->input('type', 'inspection')));
        $caption = trim((string)$request->input('caption', ''));
        $lat = $request->filled('latitude') ? (float)$request->input('latitude') : null;
        $lng = $request->filled('longitude') ? (float)$request->input('longitude') : null;
        $acc = $request->filled('accuracy') ? (float)$request->input('accuracy') : null;
        $capturedAt = $request->input('captured_at') ?: now()->toIso8601String();
        $uuid = (string)($request->input('uuid') ?: Str::uuid());

        $filename = 'ticket_evidence_' . time() . '_' . Str::random(8) . '.' . $file->getClientOriginalExtension();
        try {
            $path = $file->storeAs('evidence/tickets/' . $id, $filename, 'public');
        } catch (\Throwable $e) {
            $path = $file->storeAs('public/evidence/tickets/' . $id, $filename);
        }

        // Guarantee copy in standard public storage for direct Nginx serving
        $publicDest = storage_path('app/public/evidence/tickets/' . $id . '/' . $filename);
        if (!file_exists($publicDest)) {
            @mkdir(dirname($publicDest), 0775, true);
            if (file_exists($file->getRealPath())) {
                @copy($file->getRealPath(), $publicDest);
            }
        }
        $publicUrl = '/storage/evidence/tickets/' . $id . '/' . $filename;

        $photoData = [
            'uuid' => $uuid,
            'ticket_id' => $id,
            'type' => $photoType,
            'category' => $photoType,
            'caption' => $caption,
            'url' => $publicUrl,
            'path' => $path,
            'latitude' => $lat,
            'longitude' => $lng,
            'accuracy' => $acc,
            'captured_at' => $capturedAt,
            'uploaded_by' => $user->id,
            'technician_name' => $user->name,
            'uploaded_at' => now()->toIso8601String(),
        ];

        $existingPhotos = is_array($ticket->photos) ? $ticket->photos : [];
        $existingPhotos[] = $photoData;
        $ticket->update(['photos' => $existingPhotos]);

        // Auto log GPS
        if ($lat !== null && $lng !== null) {
            try {
                GPSLog::create([
                    'uuid' => (string) Str::uuid(),
                    'user_id' => $user->id,
                    'latitude' => $lat,
                    'longitude' => $lng,
                    'accuracy' => $acc ?: 0,
                    'logged_at' => now(),
                ]);
            } catch (\Throwable $e) {}
        }

        // Sync to corresponding WorkOrder if exists
        $linkedWo = WorkOrder::withoutGlobalScopes()->where('ticket_id', $id)->first();
        if ($linkedWo) {
            $woPhotos = is_array($linkedWo->evidence_photos) ? $linkedWo->evidence_photos : [];
            $woPhotos[] = $photoData;
            $linkedWo->update(['evidence_photos' => $woPhotos]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Foto bukti kendala tiket berhasil disimpan.',
            'data' => [
                'photo' => $photoData,
                'photos' => $existingPhotos,
                'count' => count($existingPhotos),
            ],
        ]);
    }

    /**
     * Save customer digital signature (Phase 2C).
     */
    public function saveSignature(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $workOrder = $this->findWorkOrderForMobile($id);

        if ($authCheck = $this->authorizeWorkOrderAccess($user, $workOrder)) {
            return $authCheck;
        }

        $request->validate([
            'signature' => 'required|string',
        ]);

        $workOrder->update([
            'customer_signature' => $request->input('signature'),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Tanda tangan digital pelanggan berhasil disimpan.',
        ]);
    }

    /**
     * Log GPS coordinates of technician.
     */
    public function logGPS(Request $request): JsonResponse
    {
        $request->validate([
            'latitude' => 'required|numeric',
            'longitude' => 'required|numeric',
        ]);

        $user = $request->user();

        GPSLog::create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $user->id,
            'latitude' => (float) $request->input('latitude'),
            'longitude' => (float) $request->input('longitude'),
            'accuracy' => (float) $request->input('accuracy', 0),
            'logged_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Lokasi GPS berhasil dicatat.',
        ]);
    }

    /**
     * Sinkronisasi otomatis SPK Instalasi (CRM) dan Tiket Gangguan aktif ke WorkOrder untuk aplikasi mobile.
     */
    protected function syncActiveTasksToWorkOrders(User $user): void
    {
        try {
            app(\App\Services\Workforce\UnifiedFieldService::class)->reconcileAllActiveJobs($user);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[WorkforceApi] Gagal rekonsiliasi UnifiedFieldService: ' . $e->getMessage());
        }
    }

    /**
     * Format a work order for API response with role-aware permissions.
     */
    public function formatWorkOrder(WorkOrder $wo, User $user, bool $includeDetails = false): array
    {
        $customer = $wo->customer ?: $wo->userCustomer;
        if (!$customer && !empty($wo->customer_id)) {
            $customer = \App\Models\CRM\Customer::withoutGlobalScopes()->find($wo->customer_id)
                ?: \App\Models\User::withoutGlobalScopes()->find($wo->customer_id);
        }
        $customerData = null;
        $packageName = null;
        $latitude = $wo->latitude;
        $longitude = $wo->longitude;

        if ($customer) {
            $activeService = null;
            if (method_exists($customer, 'customerServices')) {
                try {
                    $activeService = $customer->customerServices()->with('serviceProfile')->first();
                } catch (\Throwable) {
                    $activeService = null;
                }
            } elseif ($customer instanceof User && $customer->customer) {
                try {
                    $activeService = $customer->customer->customerServices()->with('serviceProfile')->first();
                } catch (\Throwable) {
                    $activeService = null;
                }
            }

            $packageName = $customer->package_name 
                ?? $activeService?->serviceProfile?->name 
                ?? $wo->installation?->package_name 
                ?? $wo->installation?->package?->name 
                ?? null;

            $latitude = $customer->latitude ?? $wo->installation?->latitude;
            $longitude = $customer->longitude ?? $wo->installation?->longitude;

            $customerData = [
                'id' => $customer->id,
                'name' => $customer->name,
                'email' => $customer->email,
                'phone' => $customer->whatsapp ?? $customer->phone ?? null,
                'whatsapp' => $customer->whatsapp ?? $customer->phone ?? null,
                'address' => $customer->address ?? ($customer->wilayah ?? null),
                'customer_code' => $customer->customer_code ?? ($customer->code ?? null),
                'package_name' => $packageName,
                'latitude' => $latitude,
                'longitude' => $longitude,
                'pppoe_username' => $customer->pppoe_username ?? null,
                'onu_sn' => $customer->onu_sn ?? null,
            ];
        } elseif (!empty($wo->installation_id) || $wo->relationLoaded('installation') || $wo->installation) {
            $inst = $wo->installation;
            if (!$inst && !empty($wo->installation_id)) {
                $inst = Installation::withoutGlobalScopes()
                    ->with(['customer' => fn ($q) => $q->withoutGlobalScopes()->with('reseller'), 'survey.prospect.reseller', 'reseller', 'package'])
                    ->find($wo->installation_id);
            }
            if ($inst) {
                if (!$inst->relationLoaded('customer') || !$inst->relationLoaded('reseller') || !$inst->relationLoaded('survey')) {
                    $inst->loadMissing([
                        'customer' => fn ($q) => $q->withoutGlobalScopes()->with('reseller'),
                        'survey.prospect.reseller',
                        'reseller' => fn ($q) => $q->withoutGlobalScopes(),
                        'package',
                    ]);
                }
                $instCust = $inst->customer;
                if (!$instCust && !empty($inst->customer_id)) {
                    $instCust = \App\Models\CRM\Customer::withoutGlobalScopes()->with('reseller')->find($inst->customer_id);
                }

                // Smart Regex Fallback dari notes jika field di tabel masih kosong (kompatibilitas SPK lama)
                $notesPhone = null;
                $notesAddress = null;
                $notesPackage = null;
                if (!empty($inst->notes)) {
                    if (preg_match('/(?:Telp|Phone|WA|WhatsApp):\s*([0-9+\s\-]+?)(?:\s*\||\n|$)/i', $inst->notes, $m)) {
                        $notesPhone = trim($m[1]);
                    }
                    if (preg_match('/(?:Alamat|Address):\s*([^|\n]+?)(?:\s*\||\n|$)/i', $inst->notes, $m)) {
                        $notesAddress = trim($m[1]);
                    }
                    if (preg_match('/(?:Paket|Package):\s*([^|\n]+?)(?:\s*\||\n|$)/i', $inst->notes, $m)) {
                        $notesPackage = trim($m[1]);
                    }
                }

                $phone = $instCust?->phone 
                    ?: ($instCust?->whatsapp 
                    ?: ($inst->customer_phone 
                    ?: ($inst->survey?->prospect?->phone 
                    ?: ($notesPhone ?? null))));

                $address = $instCust?->address 
                    ?: ($inst->installation_address 
                    ?: ($inst->survey?->address 
                    ?: ($inst->survey?->prospect?->address 
                    ?: ($notesAddress ?? null))));

                $resellerId = $inst->reseller_id 
                    ?? $instCust?->reseller_id 
                    ?? $inst->survey?->prospect?->reseller_id 
                    ?? null;

                $resellerName = $inst->reseller?->name 
                    ?? $instCust?->reseller?->name 
                    ?? $inst->survey?->prospect?->reseller?->name 
                    ?? null;

                $packageName = $inst->package_name 
                    ?? $inst->package?->name 
                    ?? $instCust?->package_name 
                    ?? ($notesPackage ?? null);

                $latitude = $inst->latitude 
                    ?? $instCust?->latitude 
                    ?? $inst->survey?->latitude 
                    ?? null;

                $longitude = $inst->longitude 
                    ?? $instCust?->longitude 
                    ?? $inst->survey?->longitude 
                    ?? null;

                $sanitized = \App\Services\Support\CustomerFieldSanitizer::sanitize(
                    name: $instCust?->name ?? ($inst->survey?->prospect?->name ?? ($inst->customer_name ?: 'Pelanggan Baru')),
                    phone: $phone,
                    address: $address,
                    notesOrDesc: $inst->notes,
                    latitude: $latitude,
                    longitude: $longitude
                );

                $latitude = $sanitized['latitude'];
                $longitude = $sanitized['longitude'];

                $customerData = [
                    'id' => $instCust?->id ?? null,
                    'name' => $sanitized['name'],
                    'email' => $instCust?->email ?? null,
                    'phone' => $sanitized['phone'],
                    'whatsapp' => $sanitized['whatsapp'],
                    'address' => $sanitized['address'],
                    'customer_code' => $instCust?->code ?? null,
                    'reseller_id' => $resellerId,
                    'reseller_name' => $resellerName,
                    'package_name' => $packageName,
                    'latitude' => $latitude,
                    'longitude' => $longitude,
                    'pppoe_username' => null,
                    'onu_sn' => $inst->onu_serial_number ?? null,
                ];
            }
        }

        $ticket = $wo->ticket;
        if (!$ticket && !empty($wo->ticket_id)) {
            $ticket = Ticket::withoutGlobalScopes()->with(['customer' => fn ($q) => $q->withoutGlobalScopes()->with('reseller'), 'reseller' => fn ($q) => $q->withoutGlobalScopes()])->find($wo->ticket_id);
        } elseif (!$ticket && !empty($wo->installation_id) && \Illuminate\Support\Facades\Schema::hasColumn('tickets', 'installation_id')) {
            $ticket = Ticket::withoutGlobalScopes()->with(['customer' => fn ($q) => $q->withoutGlobalScopes()->with('reseller'), 'reseller' => fn ($q) => $q->withoutGlobalScopes()])->where('installation_id', $wo->installation_id)->first();
        }
        $ticketPayload = [];
        if ($ticket && method_exists($ticket, 'getNotificationPayload')) {
            try {
                $ticketPayload = $ticket->getNotificationPayload();
            } catch (\Throwable) {}
        }

        $resellerName = $ticket?->reseller?->name 
            ?? $ticket?->customer?->reseller?->name 
            ?? $wo->reseller?->name 
            ?? ($customerData['reseller_name'] ?? null);

        $resellerId = $ticket?->reseller_id 
            ?? $ticket?->customer?->reseller_id 
            ?? $wo->reseller_id 
            ?? ($customerData['reseller_id'] ?? null);

        $ticketCode = $ticket 
            ? (!empty($ticket->uuid) ? ('TKT-' . strtoupper(substr(str_replace('-', '', $ticket->uuid), 0, 6))) : ('TKT-' . $ticket->id)) 
            : null;

        $ticketLat = $ticketPayload['latitude'] ?? ($ticket?->customer?->latitude ?? null);
        $ticketLng = $ticketPayload['longitude'] ?? ($ticket?->customer?->longitude ?? null);

        $latitude = $latitude ?: $ticketLat;
        $longitude = $longitude ?: $ticketLng;

        if (!$customerData && $ticket) {
            $custName = ($ticketPayload['customer_name'] ?? null) && ($ticketPayload['customer_name'] !== 'Pelanggan')
                ? $ticketPayload['customer_name']
                : ($ticketPayload['object_name'] ?? ($ticket->title ?: 'Pelanggan Lapangan'));

            $rawTicketPhone = (($ticketPayload['contact_phone'] ?? null) !== '-') ? ($ticketPayload['contact_phone'] ?? null) : ($ticket->customer?->phone ?? null);
            $rawTicketAddress = (($ticketPayload['address'] ?? null) !== '-') ? ($ticketPayload['address'] ?? null) : ($ticket->customer?->address ?? null);

            $sanitized = \App\Services\Support\CustomerFieldSanitizer::sanitize(
                name: $custName,
                phone: $rawTicketPhone,
                address: $rawTicketAddress,
                notesOrDesc: $ticket->description,
                latitude: $latitude,
                longitude: $longitude
            );

            $latitude = $sanitized['latitude'];
            $longitude = $sanitized['longitude'];

            $customerData = [
                'id' => $ticket->customer_id ?? null,
                'name' => $sanitized['name'],
                'email' => $ticket->customer?->email ?? null,
                'phone' => $sanitized['phone'],
                'whatsapp' => $sanitized['whatsapp'],
                'address' => $sanitized['address'],
                'customer_code' => $ticketCode,
                'reseller_id' => $resellerId,
                'reseller_name' => $resellerName,
                'package_name' => $ticket->title ?? $packageName,
                'latitude' => $latitude,
                'longitude' => $longitude,
                'pppoe_username' => null,
                'onu_sn' => null,
            ];
        } elseif ($customerData) {
            if (empty($customerData['reseller_name']) && $resellerName) {
                $customerData['reseller_name'] = $resellerName;
                $customerData['reseller_id'] = $resellerId;
            }
            if (empty($customerData['address']) && !empty($ticketPayload['address']) && $ticketPayload['address'] !== '-') {
                $customerData['address'] = $ticketPayload['address'];
            }
            if (empty($customerData['phone']) && !empty($ticketPayload['contact_phone']) && $ticketPayload['contact_phone'] !== '-') {
                $customerData['phone'] = $ticketPayload['contact_phone'];
                if (empty($customerData['whatsapp'])) {
                    $customerData['whatsapp'] = $ticketPayload['contact_phone'];
                }
            }
            if (empty($customerData['latitude']) && $latitude) {
                $customerData['latitude'] = $latitude;
                $customerData['longitude'] = $longitude;
            }
            if (empty($customerData['customer_code']) && $ticketCode) {
                $customerData['customer_code'] = $ticketCode;
            }
        }

        $photos = is_array($wo->evidence_photos) && !empty($wo->evidence_photos) 
            ? $wo->evidence_photos 
            : ($ticket?->photos ?? ($wo->installation?->photos ?? []));

        $evidencePhotosList = [];
        $plainPhotos = [];
        if (is_array($photos)) {
            foreach ($photos as $p) {
                if (is_string($p) && trim($p) !== '') {
                    $evidencePhotosList[] = [
                        'uuid' => null,
                        'type' => 'evidence',
                        'category' => 'evidence',
                        'caption' => null,
                        'url' => trim($p),
                        'latitude' => null,
                        'longitude' => null,
                        'accuracy' => null,
                        'captured_at' => null,
                        'uploaded_by' => null,
                        'technician_name' => null,
                        'uploaded_at' => null,
                    ];
                    $plainPhotos[] = trim($p);
                } elseif (is_array($p)) {
                    $url = $p['url'] ?? ($p['path'] ?? '');
                    $evidencePhotosList[] = [
                        'uuid' => $p['uuid'] ?? null,
                        'type' => $p['type'] ?? ($p['category'] ?? 'evidence'),
                        'category' => $p['category'] ?? ($p['type'] ?? 'evidence'),
                        'caption' => $p['caption'] ?? null,
                        'url' => $url,
                        'latitude' => isset($p['latitude']) ? (float)$p['latitude'] : null,
                        'longitude' => isset($p['longitude']) ? (float)$p['longitude'] : null,
                        'accuracy' => isset($p['accuracy']) ? (float)$p['accuracy'] : null,
                        'captured_at' => $p['captured_at'] ?? null,
                        'uploaded_by' => $p['uploaded_by'] ?? null,
                        'technician_name' => $p['technician_name'] ?? null,
                        'uploaded_at' => $p['uploaded_at'] ?? null,
                    ];
                    if ($url) {
                        $plainPhotos[] = $url;
                    }
                }
            }
        }

        $ticketPlainPhotos = [];
        $rawTicketPhotos = $ticket?->photos;
        if (is_string($rawTicketPhotos)) {
            $decoded = json_decode($rawTicketPhotos, true);
            $rawTicketPhotos = is_array($decoded) ? $decoded : (trim($rawTicketPhotos) !== '' ? [$rawTicketPhotos] : []);
        }
        if (is_array($rawTicketPhotos)) {
            foreach ($rawTicketPhotos as $tp) {
                if (is_string($tp) && trim($tp) !== '') {
                    $ticketPlainPhotos[] = trim($tp);
                } elseif (is_array($tp)) {
                    $u = $tp['url'] ?? ($tp['path'] ?? ($tp['file'] ?? (is_string(reset($tp)) ? reset($tp) : '')));
                    if (is_string($u) && trim($u) !== '') {
                        $ticketPlainPhotos[] = trim($u);
                    }
                } elseif (is_object($tp)) {
                    $u = $tp->url ?? ($tp->path ?? ($tp->file ?? ''));
                    if (is_string($u) && trim($u) !== '') {
                        $ticketPlainPhotos[] = trim($u);
                    }
                }
            }
        }

        $technician = $wo->technician;
        $isManager = $this->isManagerOrAdmin($user);
        $isAssignedTech = $wo->assigned_to && (int)$wo->assigned_to === (int)$user->id;

        $payload = [
            'id' => $wo->id,
            'uuid' => $wo->uuid ?? (string) Str::uuid(),
            'title' => $wo->title ?? 'SPK #' . $wo->id,
            'description' => $wo->description ?? '',
            'notes' => $wo->notes ?? '',
            'type' => $wo->type ?? 'maintenance',
            'package_name' => $packageName,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'maps_url' => ($latitude && $longitude) ? "https://www.google.com/maps/search/?api=1&query={$latitude},{$longitude}" : null,
            'source_type' => $wo->source_type ?: ($wo->ticket_id ? 'ticket' : ($wo->installation_id ? 'installation' : 'manual')),
            'source_id' => $wo->source_id ?: ($wo->ticket_id ?: $wo->installation_id),
            'status' => $wo->status ?? 'pending',
            'priority' => $wo->priority ?? 'medium',
            'scheduled_at' => $wo->scheduled_at?->toIso8601String(),
            'started_at' => $wo->started_at?->toIso8601String(),
            'completed_at' => $wo->completed_at?->toIso8601String(),
            'approved_at' => $wo->approved_at?->toIso8601String(),
            'customer_id' => $wo->customer_id ?: ($customerData['id'] ?? null),
            'customer' => (!empty($customerData) && is_array($customerData)) ? $customerData : null,
            'assigned_to' => $wo->assigned_to,
            'assigned_technician' => ($technician && is_object($technician)) ? [
                'id' => $technician->id,
                'name' => $technician->name,
                'email' => $technician->email,
                'phone' => $technician->whatsapp ?? null,
            ] : null,
            'approver' => ($wo->approver && is_object($wo->approver)) ? [
                'id' => $wo->approver->id,
                'name' => $wo->approver->name,
            ] : null,
            'ticket_id' => $wo->ticket_id,
            'ticket_code' => $ticketCode,
            'reseller_id' => $resellerId,
            'reseller_name' => $resellerName,
            'odp_name' => $ticketPayload['object_name'] ?? $ticketPayload['network_details'] ?? null,
            'network_object' => $ticketPayload['object_name'] ?? null,
            'ticket' => ($ticket && is_object($ticket)) ? [
                'id' => $ticket->id,
                'ticket_code' => $ticketCode,
                'ticket_number' => $ticket->ticket_number ?? $ticketCode ?? ('#' . $ticket->id),
                'subject' => $ticket->subject ?? $ticket->title,
                'status' => $ticket->status,
                'priority' => $ticket->priority,
                'reseller_id' => $resellerId,
                'reseller_name' => $resellerName,
                'object_name' => $ticketPayload['object_name'] ?? null,
                'photos' => array_values($ticketPlainPhotos),
                'latitude' => $latitude,
                'longitude' => $longitude,
            ] : null,
            'evidence_photos' => array_values($evidencePhotosList),
            'photos' => array_values($plainPhotos),
            'checklists_count' => $wo->checklists->count(),
            'checklists_completed_count' => $wo->checklists->where('completed', true)->count(),
            'materials_count' => $wo->materialUsages->count(),
            'optical_rx_power' => $wo->optical_rx_power ? (float)$wo->optical_rx_power : null,
            'optical_tx_power' => $wo->optical_tx_power ? (float)$wo->optical_tx_power : null,
            'has_signature' => !empty($wo->customer_signature),
            'evidence_photos_count' => count($evidencePhotosList),
            'sla_status' => $wo->sla_status,
            'sla_due_at' => $wo->sla_due_at?->toIso8601String(),
            'sla_target_minutes' => $wo->sla_target_minutes,
            'auto_close_status' => $wo->auto_close_status,
            'auto_close_notes' => $wo->auto_close_notes,
            'auto_close_evaluated_at' => $wo->auto_close_evaluated_at?->toIso8601String(),
            'root_cause' => $wo->root_cause,
            'root_cause_label' => $wo->root_cause ? config("ticket.root_causes.{$wo->root_cause}", $wo->root_cause) : null,
            'resolution_code' => $wo->resolution_code,
            'resolution_code_label' => $wo->resolution_code ? config("ticket.resolution_codes.{$wo->resolution_code}", $wo->resolution_code) : null,
            'rejection_reason' => $wo->rejection_reason,
            'acknowledged_at' => $wo->acknowledged_at?->toIso8601String(),
            'permissions' => [
                'can_accept' => ($isAssignedTech || $isManager) && in_array($wo->status, ['assigned', 'open']),
                'can_reject' => ($isAssignedTech || $isManager) && in_array($wo->status, ['assigned', 'accepted']),
                'can_start' => ($isAssignedTech || $isManager) && in_array($wo->status, ['pending', 'assigned', 'accepted', 'on_the_way', 'checked_in']),
                'can_request_approval' => ($isAssignedTech || $isManager) && in_array($wo->status, ['in_progress', 'checked_in']),
                'can_complete' => $isManager || ($isAssignedTech && in_array($wo->status, ['in_progress', 'pending_approval', 'submitted'])),
                'can_approve' => $isManager && in_array($wo->status, ['pending_approval', 'in_progress', 'submitted', 'qc_review']),
                'can_assign' => $isManager,
                'can_cancel' => $isManager && !in_array($wo->status, ['completed', 'cancelled']),
            ],
        ];

        if ($includeDetails) {
            $payload['evidence_photos'] = $evidencePhotosList;
            $payload['customer_signature'] = $wo->customer_signature;
            $payload['checklists'] = $wo->checklists->map(fn($c) => [
                'id' => $c->id,
                'item' => $c->item,
                'completed' => (bool) $c->completed,
                'completed_at' => $c->completed_at?->toIso8601String(),
            ])->values();

            $payload['material_usages'] = $wo->materialUsages->map(fn($m) => [
                'id' => $m->id,
                'material_name' => $m->material_name,
                'quantity' => (int) $m->quantity,
                'serial_number' => $m->serial_number,
            ])->values();
        }

        return $payload;
    }

    /**
     * Get troubleshooting tickets assigned to technician or open in branch.
     * Mirrors Web Portal Tickets\Index.php.
     *
     * GET /api/mobile/workforce/tickets
     */
    public function tickets(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            $ownerId = $user->getEffectiveResellerId() ?? ($user->hasRole('reseller') ? $user->id : null);
            $isManager = $this->isManagerOrAdmin($user);

            $query = \App\Models\Support\Ticket::withoutGlobalScopes()
                ->with([
                    'customer' => fn ($q) => $q->withoutGlobalScopes(),
                    'workOrder' => fn ($q) => $q->withoutGlobalScopes(),
                ]);

            $columns = [];
            try {
                $columns = (new Ticket)->getConnection()->getSchemaBuilder()->getColumnListing('tickets');
            } catch (\Throwable $e) {}

            $hasBranchId = in_array('branch_id', $columns);
            $hasCreatedBy = in_array('created_by', $columns);
            $hasTicketTechIds = in_array('technician_ids', $columns);

            if ($ownerId) {
                $query->where(function ($q) use ($ownerId, $user, $hasCreatedBy) {
                    $q->where('reseller_id', $ownerId);
                    if ($hasCreatedBy) {
                        $q->orWhere('created_by', $user->id);
                    }
                    $q->orWhereHas('customer', function ($cq) use ($ownerId) {
                        $cq->withoutGlobalScopes()->where('reseller_id', $ownerId);
                    });
                });
            } elseif (!$isManager) {
                $query->where(function ($q) use ($user, $hasTicketTechIds, $hasBranchId) {
                    $q->where(function ($sub) use ($user, $hasTicketTechIds) {
                        $sub->where('assigned_to', $user->id);
                        if ($hasTicketTechIds) {
                            $sub->orWhereJsonContains('technician_ids', $user->id)
                                ->orWhereJsonContains('technician_ids', (string) $user->id);
                        }
                    })
                    ->orWhere(function ($sub) use ($user, $hasBranchId) {
                        $sub->whereNull('assigned_to')
                            ->whereIn('status', ['open', 'pending']);
                        if ($user->branch_id && $hasBranchId) {
                            $sub->where(function ($bq) use ($user) {
                                $bq->where('branch_id', $user->branch_id)
                                   ->orWhereNull('branch_id');
                            });
                        }
                    });
                });
            } elseif ($user->branch_id && $hasBranchId && !$user->isSuperAdmin()) {
                $query->where(function ($q) use ($user) {
                    $q->where('branch_id', $user->branch_id)
                      ->orWhereNull('branch_id');
                });
            }

            if ($status = $request->input('status')) {
                $query->where('status', $status);
            }

            if ($search = trim((string) $request->input('q', ''))) {
                $query->where(function ($q) use ($search) {
                    $q->where('title', 'LIKE', "%{$search}%")
                      ->orWhere('description', 'LIKE', "%{$search}%");
                });
            }

            $tickets = $query->orderBy('created_at', 'desc')
                ->limit(50)
                ->get()
                ->map(function ($t) {
                    return [
                        'id' => $t->id,
                        'title' => $t->title,
                        'description' => $t->description,
                        'status' => $t->status,
                        'priority' => $t->priority,
                        'category' => $t->category,
                        'customer_id' => $t->customer_id,
                        'customer_name' => $t->customer?->name ?? 'Klien Umum',
                        'assigned_to' => $t->assigned_to,
                        'work_order_id' => $t->workOrder?->id,
                        'photos' => array_values(array_filter(array_map(function ($p) {
                            if (is_string($p)) return trim($p);
                            if (is_array($p)) return trim($p['url'] ?? ($p['path'] ?? ($p['file'] ?? (is_string(reset($p)) ? reset($p) : ''))));
                            if (is_object($p)) return trim($p->url ?? ($p->path ?? ($p->file ?? '')));
                            return '';
                        }, is_array($t->photos) ? $t->photos : (is_string($t->photos) ? (json_decode($t->photos, true) ?: [$t->photos]) : [])))),
                        'created_at' => $t->created_at?->format('d M Y H:i'),
                    ];
                });

            return response()->json([
                'success' => true,
                'count' => $tickets->count(),
                'data' => $tickets,
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error("MobileWorkforceApi tickets error: {$e->getMessage()}");
            return response()->json([
                'success' => true,
                'count' => 0,
                'data' => [],
                'message' => 'Data tiket gangguan kosong atau belum tersedia.',
            ]);
        }
    }

    /**
     * Reseller / Staff submit trouble ticket to central NOC.
     * POST /api/mobile/tickets
     */
    public function createTicket(Request $request): JsonResponse
    {
        $user = $request->user();
        $ownerId = $user->getEffectiveResellerId() ?? ($user->hasRole('reseller') ? $user->id : null);

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'required|string',
            'customer_id' => 'nullable|integer',
            'priority' => 'nullable|string|in:low,medium,high,urgent',
            'category' => 'nullable|string',
        ]);

        $columns = [];
        try {
            $columns = (new Ticket)->getConnection()->getSchemaBuilder()->getColumnListing('tickets');
        } catch (\Throwable $e) {}

        $payload = [
            'uuid' => (string) Str::uuid(),
            'title' => $validated['title'],
            'description' => $validated['description'],
            'customer_id' => $validated['customer_id'] ?? null,
            'status' => 'open',
            'priority' => $validated['priority'] ?? 'medium',
            'category' => $validated['category'] ?? 'troubleshoot',
            'reseller_id' => $ownerId,
        ];

        if (in_array('branch_id', $columns) && !empty($user->branch_id)) {
            $payload['branch_id'] = $user->branch_id;
        }
        if (in_array('created_by', $columns)) {
            $payload['created_by'] = $user->id;
        }

        $ticket = \App\Models\Support\Ticket::create($payload);

        try {
            \Illuminate\Support\Facades\Event::dispatch(\Src\Domain\Support\Events\TicketCreatedEvent::create(
                (string) $ticket->id,
                (string) $ticket->uuid,
                (string) ($ticket->customer_id ?? ''),
                $ticket->title,
                (string) ($ticket->priority ?? 'medium'),
                (string) $user->id
            ));
            \App\Events\FieldService\TicketOperationalEvent::dispatch('created', $ticket, $user->id);
        } catch (\Throwable $ne) {
            \Illuminate\Support\Facades\Log::warning('[MobileWorkforceApi::createTicket] Gagal dispatch notifikasi: ' . $ne->getMessage());
        }

        return response()->json([
            'success' => true,
            'message' => 'Tiket gangguan berhasil dilaporkan ke pusat NOC.',
            'data' => $ticket,
        ], 201);
    }

    /**
     * Unified Operational Control Center for Field Service (Phase 4.4).
     * GET /api/mobile/workforce/control-center
     */
    public function controlCenter(Request $request, SlaTrackingService $slaService): JsonResponse
    {
        $user = $request->user();

        $filters = [
            'start_date' => now()->startOfDay()->toDateString(),
            'end_date'   => now()->endOfDay()->toDateString(),
            'branch_id'  => $request->input('branch_id') ?: ($user->branch_id ?: null),
            'reseller_id'=> $user->isReseller() ? $user->getEffectiveResellerId() : $request->input('reseller_id'),
        ];

        // 1. Fetch Active Jobs via SSOT SlaTrackingService
        $allActiveJobs = $slaService->getActiveJobsMonitoring($filters, $user);

        $totalActiveJobs = $allActiveJobs->count();
        $pendingQcCount = $allActiveJobs->where('status', 'pending_approval')->count();

        $slaBreachedCount = 0;
        $slaWarningCount = 0;
        $urgentJobs = [];

        foreach ($allActiveJobs as $job) {
            $metrics = $job->metrics ?? [];
            $isBreached = !empty($metrics['is_breached']) || ($metrics['status'] ?? '') === 'breached';
            $isWarning = !empty($metrics['is_warning']) || ($metrics['status'] ?? '') === 'warning';

            if ($isBreached) {
                $slaBreachedCount++;
            } elseif ($isWarning) {
                $slaWarningCount++;
            }

            // Include coordinates if available
            $model = $job->model ?? null;
            $lat = null;
            $lng = null;
            if ($model instanceof WorkOrder) {
                $lat = $model->customer?->latitude ?: ($model->installation?->latitude ?: null);
                $lng = $model->customer?->longitude ?: ($model->installation?->longitude ?: null);
            } elseif ($model instanceof Installation) {
                $lat = $model->latitude ?: ($model->customer?->latitude ?: null);
                $lng = $model->longitude ?: ($model->customer?->longitude ?: null);
            } elseif ($model instanceof Ticket) {
                $lat = $model->customer?->latitude ?: null;
                $lng = $model->customer?->longitude ?: null;
            }

            $urgentJobs[] = [
                'id'              => $job->entity_id,
                'entity_type'     => $job->entity_type,
                'code'            => $job->code,
                'type'            => $job->type,
                'title'           => $job->title,
                'customer_name'   => $job->customer_name,
                'technician_name' => $job->technician_name,
                'status'          => $job->status,
                'priority'        => $job->priority,
                'is_breached'     => $isBreached,
                'is_warning'      => $isWarning,
                'is_qc_pending'   => $job->status === 'pending_approval',
                'remaining_text'  => $metrics['remaining_formatted'] ?? '-',
                'due_at'          => !empty($metrics['due_at']) ? $metrics['due_at']->toIso8601String() : null,
                'latitude'        => $lat ? (float) $lat : null,
                'longitude'       => $lng ? (float) $lng : null,
            ];
        }

        // 2. Fetch Technicians On Duty
        $techQuery = User::withoutGlobalScopes()
            ->where(function ($q) {
                $q->whereHas('roles', fn($rq) => $rq->whereIn('name', ['technician', 'teknisi']))
                  ->orWhere('job_function', 'TECHNICIAN');
            })
            ->where('is_active', true);

        if (!empty($filters['branch_id'])) {
            $techQuery->where('branch_id', (int) $filters['branch_id']);
        }
        $techs = $techQuery->get();
        $techIds = $techs->pluck('id')->toArray();

        $today = now()->toDateString();
        $attendances = Attendance::whereIn('technician_id', $techIds)
            ->whereDate('date', $today)
            ->get()
            ->keyBy('technician_id');

        $recentGpsLogs = GPSLog::whereIn('user_id', $techIds)
            ->where('logged_at', '>=', now()->subHours(12))
            ->orderBy('logged_at', 'desc')
            ->get()
            ->groupBy('user_id')
            ->map(fn($logs) => $logs->first());

        $techsOnDuty = [];
        $onDutyCount = 0;
        foreach ($techs as $tech) {
            $att = $attendances->get($tech->id);
            $gps = $recentGpsLogs->get($tech->id);
            $isWorking = !empty($att?->checked_in_at) && empty($att?->checked_out_at);
            if ($isWorking) {
                $onDutyCount++;
            }

            $lat = $gps?->latitude ?: ($att?->check_in_latitude ?: null);
            $lng = $gps?->longitude ?: ($att?->check_in_longitude ?: null);

            $techsOnDuty[] = [
                'id'            => $tech->id,
                'name'          => $tech->name,
                'phone'         => $tech->whatsapp ?: $tech->phone,
                'branch_name'   => $tech->branch?->name ?? 'Pusat',
                'is_on_duty'    => $isWorking,
                'checked_in_at' => $att?->checked_in_at?->format('H:i'),
                'latitude'      => $lat ? (float) $lat : null,
                'longitude'     => $lng ? (float) $lng : null,
                'last_seen'     => ($gps?->logged_at ?: $att?->checked_in_at)?->diffForHumans(),
            ];
        }

        // 3. Compliance Rate
        $slaReport = $slaService->getSlaReport($filters, $user);

        // 4. Recent Audit Log (Last 10)
        $activities = AuditLog::query()
            ->whereIn('auditable_type', [
                WorkOrder::class,
                Ticket::class,
                Installation::class,
                SupportMaintenance::class,
            ])
            ->with(['user'])
            ->latest()
            ->limit(10)
            ->get()
            ->map(fn($act) => [
                'id'         => $act->id,
                'event'      => $act->event,
                'notes'      => $act->notes,
                'user_name'  => $act->user?->name ?? 'Sistem',
                'created_at' => $act->created_at->diffForHumans(),
            ]);

        return response()->json([
            'success' => true,
            'message' => 'Operational Control Center data loaded successfully.',
            'data'    => [
                'kpi' => [
                    'total_active_jobs'  => $totalActiveJobs,
                    'techs_on_duty'      => $onDutyCount,
                    'techs_total'        => count($techs),
                    'pending_qc'         => $pendingQcCount,
                    'sla_breached'       => $slaBreachedCount,
                    'sla_warning'        => $slaWarningCount,
                    'compliance_rate'    => $slaReport['compliance_rate'] ?? 100.0,
                    'total_resolved'     => $slaReport['total_jobs'] ?? 0,
                ],
                'active_jobs'        => $urgentJobs,
                'technicians'        => $techsOnDuty,
                'recent_activities'  => $activities,
            ],
        ]);
    }
}
