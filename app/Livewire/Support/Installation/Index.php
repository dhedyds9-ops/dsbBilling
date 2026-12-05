<?php

namespace App\Livewire\Support\Installation;

use App\Livewire\BaseEnterpriseList;
use App\Models\CRM\Installation as CrmInstallation;
use App\Models\CRM\Customer;
use App\Models\ISP\Pop;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class Index extends BaseEnterpriseList
{
    public string $activeModule = 'support';
    public string $activePage = 'installation';
    public string $sortField = 'scheduled_date';

    public array $tabs = [
        'workorder' => 'Work Order',
        'schedule' => 'Jadwal',
        'technician' => 'Beban Teknisi',
        'checklist' => 'Checklist',
    ];

    public ?array $summary = null;
    public ?array $filterOptions = null;
    public ?array $calendar = null;
    public ?array $calendarEvents = null;
    public ?array $technicianLoad = null;
    public ?array $checklistTemplate = null;
    public bool $showAssignModal = false;
    public ?int $assignTechId = null;
    public ?int $assignWoId = null;
    public bool $showCreateWo = false;
    public array $newWo = [];
    public string $scheduleDateFrom = '';
    public string $scheduleDateTo = '';

    public function mount(): void
    {
        parent::mount();
        $this->activeTab = 'workorder';
        $this->filters = [
            'status' => '',
            'technician_id' => '',
            'customer_id' => '',
            'pop_id' => '',
            'priority' => '',
            'scheduled_from' => '',
            'scheduled_to' => '',
        ];
        $this->newWo = [
            'reseller_id' => '',
            'customer_search' => '',
            'source' => 'survey',
            'survey_id' => '',
            'survey_search' => '',
            'job_type' => '',
            'manual_odp_id' => '',
            'manual_package' => '',
            'manual_name' => '',
            'manual_phone' => '',
            'manual_address' => '',
            'latitude' => '',
            'longitude' => '',
            'customer_id' => '',
            'package_id' => '',
            'scheduled_date' => now()->addDay()->toDateString(),
            'scheduled_time' => '09:00',
            'technician_id' => '',
            'technician_ids' => [],
            'notes' => '',
            'priority' => 'medium',
            'estimated_hours' => 4,
        ];

        // Intake dari tombol "arahkan ke Instalasi" pada modul tiket (pra-isi pelanggan).
        $psbName = trim((string) request()->query('psb_name', ''));
        $psbPhone = trim((string) request()->query('psb_phone', ''));
        $psbAddress = trim((string) request()->query('psb_address', ''));
        if ($psbName !== '' || $psbPhone !== '' || $psbAddress !== '') {
            $this->newWo['source'] = 'manual';
            $this->newWo['manual_name'] = $psbName;
            $this->newWo['manual_phone'] = $psbPhone;
            $this->newWo['manual_address'] = $psbAddress;
            $this->showCreateWo = true;
        }

        $this->scheduleDateFrom = now()->startOfMonth()->toDateString();
        $this->scheduleDateTo = now()->endOfMonth()->toDateString();
        $this->loadAll();
    }

    public function authorizeAccess(): void
    {
        if (!Auth::check()) {
            abort(403);
        }
    }

    public function boot(): void
    {
        $this->authorizeAccess();
    }

    public function loadAll(): void
    {
        try {
            $woQuery = CrmInstallation::query();
            $this->summary = [
                'total_wo' => $woQuery->count(),
                'pending' => (clone $woQuery)->where('status', 'pending')->count(),
                'scheduled' => (clone $woQuery)->where('status', 'scheduled')->count(),
                'in_progress' => (clone $woQuery)->where('status', 'in_progress')->count(),
                'completed' => (clone $woQuery)->where('status', 'completed')->count(),
                'cancelled' => (clone $woQuery)->whereIn('status', ['canceled', 'cancelled'])->count(),
                'today_scheduled' => (clone $woQuery)->whereDate('scheduled_date', now()->toDateString())->count(),
            ];
        } catch (Throwable $e) {
            Log::error('Installation summary failed', ['e' => $e->getMessage()]);
            $this->summary = [
                'total_wo' => 0, 'pending' => 0, 'scheduled' => 0, 'in_progress' => 0,
                'completed' => 0, 'cancelled' => 0, 'today_scheduled' => 0,
            ];
        }

        $statuses = [
            'pending' => 'Pending',
            'scheduled' => 'Scheduled',
            'in_progress' => 'In Progress',
            'completed' => 'Completed',
            'canceled' => 'Dibatalkan',
        ];

        try {
            $techs = User::whereHas('roles', fn($q) => $q->whereIn('name', ['administrator', 'manager', 'technician', 'teknisi']))
                ->orWhere('job_function', 'TECHNICIAN')
                ->pluck('name', 'id')->all();
        } catch (Throwable) {
            $techs = User::pluck('name', 'id')->all();
        }

        try {
            $customers = $this->eligibleCustomers()->limit(500)->pluck('name', 'id')->all();
        } catch (Throwable) {
            $customers = [];
        }

        try {
            $pops = Pop::pluck('name', 'id')->all();
        } catch (Throwable) {
            $pops = [];
        }

        $this->filterOptions = [
            'statuses' => $statuses,
            'technicians' => $techs,
            'customers' => $customers,
            'pops' => $pops,
            'priorities' => ['low' => 'Low', 'medium' => 'Medium', 'high' => 'High', 'critical' => 'Critical'],
        ];

        $this->loadCalendar();
        $this->loadTechnicianLoad();
        $this->checklistTemplate = [
            ['id' => 1, 'item' => 'Survey lokasi & titik kabel', 'required' => true],
            ['id' => 2, 'item' => 'Pemasangan kabel drop core', 'required' => true],
            ['id' => 3, 'item' => 'Pemasangan ONT / ONU', 'required' => true],
            ['id' => 4, 'item' => 'Setting PPPoE / Hotspot', 'required' => true],
            ['id' => 5, 'item' => 'Test koneksi & speedtest', 'required' => true],
            ['id' => 6, 'item' => 'Penandatanganan berita acara', 'required' => true],
            ['id' => 7, 'item' => 'Foto dokumentasi lokasi', 'required' => false],
        ];
    }

    protected function loadCalendar(): void
    {
        try {
            $from = $this->scheduleDateFrom ?: now()->startOfMonth()->toDateString();
            $to = $this->scheduleDateTo ?: now()->endOfMonth()->toDateString();
            $startOfMonth = \Carbon\Carbon::parse($from)->startOfMonth();
            $endOfMonth = \Carbon\Carbon::parse($to)->endOfMonth();

            $rows = CrmInstallation::query()
                ->with(['customer', 'technician'])
                ->whereBetween('scheduled_date', [$startOfMonth->toDateString(), $endOfMonth->toDateString()])
                ->limit(500)
                ->get();

            $eventsByDate = [];
            foreach ($rows as $r) {
                $d = $r->scheduled_date ? (is_string($r->scheduled_date) ? $r->scheduled_date : $r->scheduled_date->format('Y-m-d')) : '';
                if ($d) {
                    $eventsByDate[$d][] = [
                        'id' => $r->id,
                        'title' => 'WO #' . $r->id . ' - ' . ($r->customer_name ?: $r->customer?->name ?: 'Pelanggan'),
                        'time' => $r->scheduled_time ?: '09:00',
                        'status' => $r->status,
                        'technician' => $r->technician?->name ?: '-',
                    ];
                }
            }

            $calendar = [];
            $startGrid = $startOfMonth->copy()->startOfWeek(\Carbon\Carbon::SUNDAY);
            $endGrid = $endOfMonth->copy()->endOfWeek(\Carbon\Carbon::SATURDAY);
            $curr = $startGrid->copy();

            while ($curr->lte($endGrid)) {
                $dStr = $curr->toDateString();
                $calendar[] = [
                    'day' => $curr->day,
                    'date' => $dStr,
                    'is_today' => $curr->isToday(),
                    'is_current_month' => $curr->month === $startOfMonth->month,
                    'events' => $eventsByDate[$dStr] ?? [],
                ];
                $curr->addDay();
            }

            $this->calendar = $calendar;
            $this->calendarEvents = $eventsByDate;
        } catch (Throwable $e) {
            Log::error('Installation calendar failed', ['e' => $e->getMessage()]);
            $this->calendar = [];
            $this->calendarEvents = [];
        }
    }

    protected function loadTechnicianLoad(): void
    {
        try {
            $techs = User::whereHas('roles', fn($q) => $q->whereIn('name', ['administrator', 'manager', 'technician', 'teknisi']))
                ->orWhere('job_function', 'TECHNICIAN')
                ->get(['id', 'name']);
            $load = [];
            $weekFrom = now()->startOfWeek()->toDateString();
            $weekTo = now()->endOfWeek()->toDateString();
            foreach ($techs as $t) {
                $pending = CrmInstallation::where('technician_id', $t->id)
                    ->whereBetween('scheduled_date', [$weekFrom, $weekTo])
                    ->whereIn('status', ['pending', 'scheduled', 'in_progress'])
                    ->count();
                $completed = CrmInstallation::where('technician_id', $t->id)
                    ->whereBetween('scheduled_date', [$weekFrom, $weekTo])
                    ->where('status', 'completed')
                    ->count();
                $load[] = [
                    'id' => $t->id,
                    'name' => $t->name,
                    'pending' => $pending,
                    'completed' => $completed,
                    'total' => $pending + $completed,
                ];
            }
            $this->technicianLoad = $load;
        } catch (Throwable $e) {
            Log::error('Installation technician load failed', ['e' => $e->getMessage()]);
            $this->technicianLoad = [];
        }
    }

    public function getRowsQuery()
    {
        return $this->buildWoQuery()->limit(min(500, $this->perPage * 10));
    }

    protected function buildWoQuery()
    {
        $q = CrmInstallation::query()->with(['customer', 'technician', 'assignedTo', 'contract']);

        if (!empty($this->filters['status'])) {
            if (in_array($this->filters['status'], ['canceled', 'cancelled'], true)) {
                $q->whereIn('status', ['canceled', 'cancelled']);
            } else {
                $q->where('status', $this->filters['status']);
            }
        }
        if (!empty($this->filters['technician_id'])) {
            $q->where('technician_id', $this->filters['technician_id']);
        }
        if (!empty($this->filters['customer_id'])) {
            $q->where('customer_id', $this->filters['customer_id']);
        }
        if (!empty($this->filters['pop_id'])) {
            $q->where('pop_id', $this->filters['pop_id']);
        }
        if (!empty($this->filters['priority'])) {
            $q->where('priority', $this->filters['priority']);
        }
        if (!empty($this->filters['scheduled_from'])) {
            $q->whereDate('scheduled_date', '>=', $this->filters['scheduled_from']);
        }
        if (!empty($this->filters['scheduled_to'])) {
            $q->whereDate('scheduled_date', '<=', $this->filters['scheduled_to']);
        }
        if ($this->search) {
            $s = '%' . $this->search . '%';
            $q->where(function ($qq) use ($s) {
                $qq->where('notes', 'like', $s)
                    ->orWhereHas('customer', fn($cq) => $cq->where('name', 'like', $s)->orWhere('code', 'like', $s));
            });
        }

        $dir = $this->sortDirection === 'asc' ? 'asc' : 'desc';
        $field = in_array($this->sortField, ['id', 'scheduled_date', 'scheduled_time', 'status', 'created_at'], true)
            ? $this->sortField : 'scheduled_date';
        $q->orderBy($field, $dir);

        return $q;
    }

    public function getRows()
    {
        return $this->withLoading(function () {
            return $this->buildWoQuery()->paginate($this->perPage);
        }, 'Gagal memuat data Instalasi');
    }

    public function handleBulkAction(string $action, array $ids): int
    {
        $userId = Auth::id() ?? 0;
        try {
            return match ($action) {
                'assign' => (function () use ($ids) {
                    if (!$this->assignTechId) return 0;
                    $techId = (int) $this->assignTechId;
                    $n = 0;
                    foreach ($ids as $id) {
                        $wo = CrmInstallation::find((int) $id);
                        if (!$wo || in_array(strtolower((string) $wo->status), ['completed', 'verified', 'active', 'canceled', 'cancelled'], true)) {
                            continue;
                        }
                        $wo->technician_id = $techId;
                        $wo->assigned_to = $techId;
                        if (\Illuminate\Support\Facades\Schema::hasColumn('installations', 'technician_ids')) {
                            $wo->technician_ids = [$techId];
                        }
                        if ($wo->status === 'pending') {
                            $wo->status = 'scheduled';
                        }
                        $wo->save();

                        // Sinkronkan teknisi ke Tiket PSB tertaut jika masih aktif
                        if (\Illuminate\Support\Facades\Schema::hasColumn('tickets', 'installation_id')) {
                            $linkedTickets = \App\Models\Support\Ticket::withoutGlobalScopes()
                                ->where('installation_id', $wo->id)
                                ->whereNotIn('status', ['resolved', 'closed', 'canceled', 'cancelled'])
                                ->get();
                            foreach ($linkedTickets as $lt) {
                                $tUpdate = [
                                    'assigned_to' => $techId,
                                    'status' => $lt->status === 'open' ? 'in_progress' : $lt->status,
                                ];
                                if (\Illuminate\Support\Facades\Schema::hasColumn('tickets', 'technician_ids')) {
                                    $tUpdate['technician_ids'] = [$techId];
                                }
                                $lt->update($tUpdate);
                            }
                        }

                        // Notifikasi Portal Teknisi & Android
                        try {
                            app(\App\Services\CRM\InstallationTechnicianNotifier::class)->notifyAssigned($wo, 'reassigned');
                        } catch (\Throwable $ne) {
                            Log::warning('[Installation Bulk] Gagal notif teknisi: ' . $ne->getMessage());
                        }

                        $this->sendInstallationWhatsAppNotification($wo);
                        $n++;
                    }
                    $this->loadAll();
                    return $n;
                })(),
                'complete' => (function () use ($ids, $userId) {
                    $n = 0;
                    foreach ($ids as $id) {
                        $wo = CrmInstallation::find((int) $id);
                        if ($wo && $this->markInstallationCompleted($wo, $userId)) {
                            $n++;
                        }
                    }
                    $this->loadAll();
                    return $n;
                })(),
                'cancel' => (function () use ($ids) {
                    $items = CrmInstallation::whereIn('id', $ids)->get();
                    $n = 0;
                    foreach ($items as $wo) {
                        $wo->cancel('Dibatalkan melalui aksi massal');
                        $n++;
                    }
                    $this->loadAll();
                    return $n;
                })(),
                'delete' => (function () use ($ids) {
                    $items = CrmInstallation::whereIn('id', $ids)->get();
                    $n = 0;
                    foreach ($items as $wo) {
                        $wo->delete();
                        $n++;
                    }
                    $this->loadAll();
                    return $n;
                })(),
                'export' => $this->doBulkExport($ids),
                default => 0,
            };
        } catch (Throwable $e) {
            Log::error('Installation bulk action failed', ['e' => $e->getMessage()]);
            return 0;
        }
    }

    protected function doBulkExport(array $ids): int
    {
        $rows = CrmInstallation::whereIn('id', $ids)->get()->all();
        $this->exportCsvDirect($rows);
        return count($ids);
    }

    public function exportCsv(): StreamedResponse|BinaryFileResponse|\Illuminate\Http\RedirectResponse
    {
        try {
            $rows = $this->buildWoQuery()->limit(5000)->get()->all();
            return $this->buildCsvResponse($rows, 'instalasi_' . now()->format('Ymd') . '.csv');
        } catch (Throwable $e) {
            session()->flash('error', 'Export gagal: ' . $e->getMessage());
            return back();
        }
    }

    public function exportCsvDirect(array $rows): void
    {
        $resp = $this->buildCsvResponse($rows, 'instalasi_wo_' . now()->format('Ymd_His') . '.csv');
        $resp->send();
        exit;
    }

    protected function buildCsvResponse(array $rows, string $filename): StreamedResponse
    {
        $headers = ['ID', 'Customer', 'Tgl Jadwal', 'Waktu', 'Teknisi', 'Status', 'Priority', 'Notes'];
        return response()->stream(function () use ($rows, $headers) {
            $fh = fopen('php://output', 'wb');
            fputcsv($fh, $headers);
            foreach ($rows as $r) {
                $data = $r instanceof \Illuminate\Database\Eloquent\Model ? $r->toArray() : (array)$r;
                fputcsv($fh, [
                    $data['id'] ?? '',
                    $data['customer_name'] ?? ($r->customer->name ?? ''),
                    $data['scheduled_date'] ?? '',
                    $data['scheduled_time'] ?? '',
                    $r->technician->name ?? ($data['technician_name'] ?? ''),
                    $data['status'] ?? '',
                    $data['priority'] ?? '',
                    strip_tags($data['notes'] ?? ''),
                ]);
            }
            fclose($fh);
        }, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    public function applyBulk(string $action): void
    {
        if ($action === 'assign') {
            if (count($this->selected) === 0) {
                $this->errorMessage = 'Pilih Work Order terlebih dahulu.';
                return;
            }
            $this->assignTechId = null;
            $this->assignWoId = null;
            $this->showAssignModal = true;
            return;
        }
        parent::applyBulk($action);
    }

    public function submitBulkAssign(): void
    {
        $this->errorMessage = null;
        if (!$this->assignTechId) {
            $this->errorMessage = 'Pilih teknisi.';
            return;
        }
        $this->executeBulk('assign');
        $this->showAssignModal = false;
        $this->assignTechId = null;
        $this->assignWoId = null;
    }

    public function cancelBulkAssign(): void
    {
        $this->showAssignModal = false;
        $this->assignTechId = null;
        $this->assignWoId = null;
    }

    public function getOdpOptions(): array
    {
        return \App\Models\ISP\Odp::active()->orderBy('name')->pluck('name', 'id')->toArray();
    }

    public function getPackageOptions(): array
    {
        try {
            $resellerId = $this->newWo['reseller_id'] ?? '';
            $targetUser = (!empty($resellerId) && $resellerId !== 'direct')
                ? User::withoutGlobalScopes()->find((int) $resellerId)
                : Auth::user();

            $branchId = null;
            if (!empty($this->newWo['manual_odp_id'])) {
                $branchId = \App\Models\ISP\Odp::withoutGlobalScopes()
                    ->where('id', (int) $this->newWo['manual_odp_id'])
                    ->value('branch_id');
            }
            if (!$branchId && $targetUser) {
                $branchId = $targetUser->branch_id ?? null;
            }

            $baseQuery = \App\Models\ISP\ServiceProfile::withoutGlobalScopes()
                ->active()
                ->availableForUser($targetUser);

            $query = clone $baseQuery;
            if ($branchId) {
                $query->where(function ($q) use ($branchId) {
                    $q->where('branch_id', $branchId)
                      ->orWhereNull('branch_id')
                      ->orWhere('visibility', 'global');
                });
            }

            $profiles = $query->orderByRaw("CASE WHEN LOWER(COALESCE(service_type, '')) IN ('pppoe', 'combined', 'broadband') THEN 0 ELSE 1 END")
                ->orderBy('name')
                ->get(['id', 'name', 'service_type', 'download_speed', 'base_price', 'promo_price', 'owner_price', 'reseller_price', 'is_free']);

            if ($profiles->isEmpty()) {
                $profiles = $baseQuery->orderBy('name')
                    ->get(['id', 'name', 'service_type', 'download_speed', 'base_price', 'promo_price', 'owner_price', 'reseller_price', 'is_free']);
            }

            return $profiles->mapWithKeys(function ($p) {
                $type = strtoupper((string) ($p->service_type ?: 'PPPOE'));
                $price = (float) ($p->promo_price ?? $p->base_price ?? $p->owner_price ?? $p->reseller_price ?? 0);
                $priceLabel = $p->isFreePackage() ? 'Gratis (Rp 0)' : 'Rp ' . number_format($price, 0, ',', '.');
                $speedLabel = $p->download_speed ? ' • ' . $p->download_speed . ' Mbps' : '';
                return [$p->id => "{$p->name} [{$type}] — {$priceLabel}{$speedLabel}"];
            })->all();
        } catch (Throwable) {
            return [];
        }
    }

    public function updatedNewWoPackageId($value): void
    {
        if (!empty($value)) {
            $profile = \App\Models\ISP\ServiceProfile::withoutGlobalScopes()->find((int) $value, ['id', 'name']);
            if ($profile) {
                $this->newWo['manual_package'] = $profile->name;
            }
        } else {
            $this->newWo['manual_package'] = '';
        }
    }

    public function updatedNewWoManualOdpId($value): void
    {
        if ($value) {
            $odp = \App\Models\ISP\Odp::withoutGlobalScopes()->find($value);
            if ($odp) {
                if ($odp->latitude !== null && $odp->longitude !== null && (string) $odp->latitude !== '' && (string) $odp->longitude !== '') {
                    $this->newWo['latitude'] = (string) $odp->latitude;
                    $this->newWo['longitude'] = (string) $odp->longitude;
                }

                $cleanOdpAddr = trim((string) $odp->address) ?: "Dekat ODP {$odp->name}";
                if (empty($this->newWo['manual_address']) || str_contains($this->newWo['manual_address'], 'ODP')) {
                    $this->newWo['manual_address'] = $cleanOdpAddr;
                }

                if (!empty($odp->reseller_id) && empty($this->newWo['reseller_id'])) {
                    $this->newWo['reseller_id'] = (string) $odp->reseller_id;
                }
            }
        }
    }

    public function openCreateWo(): void
    {
        $this->newWo = [
            'reseller_id' => '',
            'customer_search' => '',
            'source' => 'survey',
            'survey_id' => '',
            'survey_search' => '',
            'job_type' => '',
            'manual_odp_id' => '',
            'manual_package' => '',
            'manual_name' => '',
            'manual_phone' => '',
            'manual_address' => '',
            'latitude' => '',
            'longitude' => '',
            'customer_id' => '',
            'package_id' => '',
            'scheduled_date' => now()->addDay()->toDateString(),
            'scheduled_time' => '09:00',
            'technician_id' => '',
            'technician_ids' => [],
            'notes' => '',
            'priority' => 'medium',
            'estimated_hours' => 4,
        ];
        $this->showCreateWo = true;
    }

    public function closeCreateWo(): void
    {
        $this->showCreateWo = false;
    }

    /**
     * Pelanggan existing yang boleh dipilih untuk WO (pindah lokasi, pasang ulang,
     * tambah layanan): semua pelanggan non-guest GST-, selain yang sudah terminated.
     */
    protected function eligibleCustomers()
    {
        return Customer::query()
            ->where(function ($g) {
                $g->whereNull('code')->orWhere('code', 'not like', 'GST-%');
            })
            ->where(function ($s) {
                $s->whereNull('status')->orWhereNotIn('status', ['terminated', 'cancelled']);
            });
    }

    /** Daftar teknisi hadir hari ini beserta beban kerja aktif. */
    public function getAttendedTechnicians(): array
    {
        try {
            return app(\App\Services\Auth\UserQueryService::class)->getAttendedTechniciansWithWorkload(2);
        } catch (Throwable $e) {
            Log::error('getAttendedTechnicians failed', ['e' => $e->getMessage()]);
            return [];
        }
    }

    /** Daftar reseller untuk dropdown modal WO. */
    public function getResellerOptions(): array
    {
        try {
            return User::whereHas('roles', fn($q) => $q->where('name', 'reseller'))
                ->orderBy('name')->pluck('name', 'id')->all();
        } catch (Throwable) {
            return [];
        }
    }

    /** Pelanggan existing: filter reseller + pencarian ketik (nama/kode/telepon). */
    public function getModalCustomers(): array
    {
        try {
            $q = $this->eligibleCustomers();
            $reseller = $this->newWo['reseller_id'] ?? '';
            if ($reseller === 'direct') {
                $q->whereNull('reseller_id');
            } elseif ($reseller !== '' && $reseller !== null) {
                $q->where('reseller_id', $reseller);
            }
            $term = trim((string) ($this->newWo['customer_search'] ?? ''));
            if ($term !== '') {
                $like = '%' . $term . '%';
                $q->where(fn($w) => $w->where('name', 'like', $like)
                    ->orWhere('code', 'like', $like)
                    ->orWhere('phone', 'like', $like));
            }
            return $q->orderBy('name')->limit(50)->get(['id', 'name', 'code', 'phone'])
                ->mapWithKeys(fn($c) => [$c->id => trim(($c->code ? $c->code . ' - ' : '') . $c->name . ($c->phone ? ' (' . $c->phone . ')' : ''))])
                ->all();
        } catch (Throwable) {
            return [];
        }
    }

    /** Survey selesai yang belum punya instalasi (jalur PSB utama). */
    public function getModalSurveys(): array
    {
        try {
            $q = \App\Models\CRM\Survey::query()
                ->with('prospect:id,name,phone,address')
                ->where('status', 'completed')
                ->whereDoesntHave('installation');
            $term = trim((string) ($this->newWo['survey_search'] ?? ''));
            if ($term !== '') {
                $like = '%' . $term . '%';
                $q->whereHas('prospect', fn($p) => $p->where('name', 'like', $like)
                    ->orWhere('phone', 'like', $like)
                    ->orWhere('address', 'like', $like));
            }
            return $q->latest('completed_at')->limit(50)->get()
                ->filter(fn($s) => $s->prospect)
                ->mapWithKeys(fn($s) => [$s->id => trim($s->prospect->name . ($s->prospect->phone ? ' (' . $s->prospect->phone . ')' : '') . ' - ' . \Illuminate\Support\Str::limit((string) ($s->address ?: $s->prospect->address), 40))])
                ->all();
        } catch (Throwable) {
            return [];
        }
    }

    public function submitCreateWo(): void
    {
        $this->errorMessage = null;
        $source = $this->newWo['source'] ?? 'survey';
        try {
            $wo = new CrmInstallation();
            $notes = trim((string) ($this->newWo['notes'] ?? ''));

            $selectedProfile = null;
            if (!empty($this->newWo['package_id'])) {
                $selectedProfile = \App\Models\ISP\ServiceProfile::withoutGlobalScopes()->find((int) $this->newWo['package_id']);
                if ($selectedProfile) {
                    $currentUser = Auth::user();
                    $isAdminUser = $currentUser && ($currentUser->isSuperAdmin() || $currentUser->hasRole(['administrator', 'superadmin', 'admin', 'Administrator']));
                    if ($selectedProfile->isFreePackage() && !$isAdminUser) {
                        $this->errorMessage = 'Paket Gratis (0 Rupiah) hanya dapat dipilih oleh Administrator.';
                        return;
                    }
                    $wo->package_id = $selectedProfile->id;
                    $wo->package_name = $selectedProfile->name;
                }
            }

            if ($source === 'survey') {
                if (empty($this->newWo['survey_id'])) {
                    $this->errorMessage = 'Pilih hasil survey terlebih dahulu.';
                    return;
                }
                $survey = \App\Models\CRM\Survey::with(['prospect', 'lead'])->find($this->newWo['survey_id']);
                if (!$survey || !$survey->prospect) {
                    $this->errorMessage = 'Data survey tidak valid.';
                    return;
                }
                $wo->survey_id = $survey->id;
                $wo->customer_name = $survey->prospect->name;
                $wo->customer_phone = $survey->prospect->phone ?? '';
                $wo->installation_address = $survey->address ?: ($survey->prospect->address ?? '');
                $wo->latitude = $survey->latitude ?: ($survey->prospect->latitude ?? null);
                $wo->longitude = $survey->longitude ?: ($survey->prospect->longitude ?? null);
                $wo->reseller_id = $survey->prospect->reseller_id ?? null;
                if (!empty($survey->odp_id)) {
                    $wo->odp_id = $survey->odp_id;
                    $wo->odp_port = $survey->port;
                    $wo->dropcore_length_meters = (float) ($survey->cable_estimation ?: ($survey->distance ?: 0));
                }
            } elseif ($source === 'existing') {
                if (empty($this->newWo['customer_id'])) {
                    $this->errorMessage = 'Pilih pelanggan terlebih dahulu.';
                    return;
                }
                $customer = $this->eligibleCustomers()->find($this->newWo['customer_id']);
                if (!$customer) {
                    $this->errorMessage = 'Pelanggan tidak valid.';
                    return;
                }
                $wo->customer_id = $customer->id;
                $wo->customer_name = $customer->name;
                $wo->customer_phone = $customer->phone ?? ($customer->whatsapp ?? '');
                $wo->installation_address = $customer->address ?? '';
                $wo->latitude = $customer->latitude ?? null;
                $wo->longitude = $customer->longitude ?? null;
                $wo->reseller_id = $customer->reseller_id ?? (!empty($this->newWo['reseller_id']) && $this->newWo['reseller_id'] !== 'direct' ? (int) $this->newWo['reseller_id'] : null);
                $wo->branch_id = $customer->branch_id ?? null;
                $jobTypes = ['pindah' => 'Pindah Lokasi', 'pasang_ulang' => 'Pasang Ulang', 'tambah' => 'Tambah Layanan'];
                $jt = $jobTypes[$this->newWo['job_type'] ?? ''] ?? null;
                if ($jt) {
                    $notes = '[' . $jt . '] ' . $notes;
                }
                if ($selectedProfile) {
                    $notes = trim('Paket: ' . $selectedProfile->name . ($notes ? "\n" . $notes : ''));
                }
            } else {
                $name = trim((string) ($this->newWo['manual_name'] ?? ''));
                if ($name === '') {
                    $this->errorMessage = 'Nama calon pelanggan wajib diisi.';
                    return;
                }
                $phone = trim((string) ($this->newWo['manual_phone'] ?? ''));
                $address = trim((string) ($this->newWo['manual_address'] ?? ''));
                $package = $selectedProfile?->name ?: trim((string) ($this->newWo['manual_package'] ?? ''));
                $resellerId = !empty($this->newWo['reseller_id']) && $this->newWo['reseller_id'] !== 'direct' ? (int) $this->newWo['reseller_id'] : null;

                $sanitized = \App\Services\Support\CustomerFieldSanitizer::sanitize(
                    name: $name,
                    phone: $phone,
                    address: $address,
                    notesOrDesc: $notes,
                    latitude: !empty($this->newWo['latitude']) ? (float) $this->newWo['latitude'] : null,
                    longitude: !empty($this->newWo['longitude']) ? (float) $this->newWo['longitude'] : null
                );

                $wo->customer_name = $sanitized['name'];
                $wo->customer_phone = $sanitized['phone'];
                $wo->installation_address = $sanitized['address'];
                $wo->package_name = $package;
                $wo->reseller_id = $resellerId;
                $wo->latitude = $sanitized['latitude'];
                $wo->longitude = $sanitized['longitude'];

                $info = array_filter([
                    !empty($sanitized['phone']) ? 'Telp: ' . $sanitized['phone'] : null,
                    !empty($package) ? 'Paket: ' . $package : null,
                ]);
                if ($info) {
                    $notes = trim(implode(' | ', $info) . ($notes ? "\n" . $notes : ''));
                }
            }

            // Validasi ODP & Kapasitas Port jika dipilih secara manual
            $odp = null;
            if (!empty($this->newWo['manual_odp_id'])) {
                $odp = \App\Models\ISP\Odp::withoutGlobalScopes()->find((int) $this->newWo['manual_odp_id']);
                if ($odp) {
                    if (!$odp->hasAvailablePort()) {
                        $this->errorMessage = "ODP {$odp->name} ({$odp->code}) telah penuh (Kapasitas {$odp->port_count} port). Pilih ODP lain.";
                        return;
                    }
                    $wo->odp_id = $odp->id;
                }
            }

            if (empty($wo->branch_id)) {
                $wo->branch_id = $odp?->branch_id
                    ?? ($wo->reseller_id ? User::withoutGlobalScopes()->where('id', $wo->reseller_id)->value('branch_id') : null)
                    ?? Auth::user()?->branch_id;
            }

            // Validasi & Pembagian Teknisi (Multi-Technician & Kuota Max 2)
            $selectedTechIds = array_values(array_filter(array_map('intval', (array) ($this->newWo['technician_ids'] ?? []))));
            // Jika single technician_id juga diisi dari legacy fallback
            if (empty($selectedTechIds) && !empty($this->newWo['technician_id'])) {
                $selectedTechIds = [(int) $this->newWo['technician_id']];
            }

            if (!empty($selectedTechIds)) {
                $attendedTechs = $this->getAttendedTechnicians();
                foreach ($selectedTechIds as $tId) {
                    $techData = $attendedTechs[$tId] ?? null;
                    if (!$techData) {
                        $this->errorMessage = 'Teknisi terpilih belum absen hadir hari ini.';
                        return;
                    }
                    if (!empty($techData['is_full'])) {
                        $this->errorMessage = "Teknisi {$techData['name']} telah mencapai batas maksimal 2 tugas aktif. Selesaikan tugas sebelumnya terlebih dahulu.";
                        return;
                    }
                }
            }

            $primaryTechId = !empty($selectedTechIds) ? $selectedTechIds[0] : null;

            $wo->scheduled_date = $this->newWo['scheduled_date'];
            $wo->scheduled_time = $this->newWo['scheduled_time'];
            $wo->technician_id = $primaryTechId;
            $wo->assigned_to = $primaryTechId;
            $wo->technician_ids = !empty($selectedTechIds) ? $selectedTechIds : null;
            $wo->notes = $notes;
            $wo->priority = $this->newWo['priority'] ?? 'medium';
            $rawEst = $this->newWo['estimated_hours'] ?? null;
            $wo->estimated_hours = (!empty($rawEst) && is_numeric($rawEst) && (float) $rawEst > 0) ? (float) $rawEst : 4;
            $wo->status = !empty($primaryTechId) ? 'scheduled' : 'pending';
            $wo->created_by = Auth::id() ?? 0;
            $wo->save();

            try {
                app(\App\Services\Support\SlaTrackingService::class)->initializeSla($wo);
            } catch (\Throwable) {}

            // Notifikasi in-app Portal Teknisi & Mobile App Android untuk semua teknisi di tim
            if (!empty($selectedTechIds)) {
                try {
                    $notifier = app(\App\Services\CRM\InstallationTechnicianNotifier::class);
                    foreach ($selectedTechIds as $tid) {
                        $woCopy = clone $wo;
                        $woCopy->technician_id = $tid;
                        $notifier->notifyAssigned($woCopy, 'created');
                    }
                } catch (\Throwable $ne) {
                    Log::warning('[Installation] Gagal notif teknisi: ' . $ne->getMessage());
                }
            }

            $this->sendInstallationWhatsAppNotification($wo);
            session()->flash('success', 'Work Order #' . $wo->id . ' berhasil dibuat.');
            $this->showCreateWo = false;
            $this->loadAll();
            $this->resetPage();
        } catch (Throwable $e) {
            $this->errorMessage = 'Gagal membuat WO: ' . $e->getMessage();
        }
    }

    public function setActiveTab(string $tab): void
    {
        if (isset($this->tabs[$tab])) {
            $this->activeTab = $tab;
            if ($tab === 'schedule') $this->loadCalendar();
            if ($tab === 'technician') $this->loadTechnicianLoad();
        }
    }

    public function updatedScheduleDateFrom(): void
    {
        if ($this->activeTab === 'schedule') $this->loadCalendar();
    }

    public function updatedScheduleDateTo(): void
    {
        if ($this->activeTab === 'schedule') $this->loadCalendar();
    }

    public function rowDetail(int $id): void
    {
        try {
            $wo = CrmInstallation::find($id);
            if (!$wo) return;
            $tech = $wo->technician_id ? (User::find($wo->technician_id)?->name ?? '-') : '-';
            $this->confirmTitle = 'Work Order #' . $id;
            $this->confirmMessage = 'Customer: ' . ($wo->customer?->name ?? '-') .
                ' | Jadwal: ' . ($wo->scheduled_date ?? '-') . ' ' . ($wo->scheduled_time ?? '') .
                ' | Teknisi: ' . $tech . ' | Status: ' . strtoupper((string)($wo->status ?? 'pending'));
            $this->confirmAction = '';
            $this->confirmBtnText = 'Tutup';
            $this->confirmBtnClass = 'bg-slate-600 hover:bg-slate-700 text-white';
            $this->dispatch('open-modal', name: $this->confirmModal);
        } catch (\Throwable $e) { \Illuminate\Support\Facades\Log::error("Swallowed exception caught: " . $e->getMessage());
        }
    }

    public function rowAssign(int $id): void
    {
        $this->errorMessage = null;
        $wo = CrmInstallation::find($id);
        if (!$wo) {
            $this->errorMessage = 'Work Order tidak ditemukan.';
            return;
        }
        if (in_array(strtolower((string) $wo->status), ['completed', 'verified', 'active', 'canceled', 'cancelled'], true)) {
            $this->errorMessage = 'Work Order yang sudah selesai atau dibatalkan tidak dapat ditugaskan kembali.';
            return;
        }
        $this->selected = [(string) $id];
        $this->assignWoId = $id;
        $this->assignTechId = $wo->technician_id ?: ($wo->assigned_to ?: null);
        $this->showAssignModal = true;
    }

    protected function markInstallationCompleted(CrmInstallation $wo, int $userId): bool
    {
        if (in_array(strtolower((string) $wo->status), ['completed', 'verified', 'active', 'canceled', 'cancelled'], true)) {
            return false;
        }

        $wo->status = 'completed';
        $wo->completed_at = $wo->completed_at ?: now();
        $wo->completed_by = $wo->completed_by ?: $userId;
        $wo->save();

        if (\Illuminate\Support\Facades\Schema::hasColumn('tickets', 'installation_id')) {
            $linkedTickets = \App\Models\Support\Ticket::withoutGlobalScopes()
                ->where('installation_id', $wo->id)
                ->whereNotIn('status', ['resolved', 'closed', 'canceled', 'cancelled'])
                ->get();

            foreach ($linkedTickets as $linkedTicket) {
                $linkedTicket->update([
                    'status' => 'resolved',
                    'resolved_at' => $linkedTicket->resolved_at ?: now(),
                    'resolved_by' => $linkedTicket->resolved_by ?: $userId,
                ]);
            }
        }

        return true;
    }

    public function rowStart(int $id): void
    {
        try {
            $wo = CrmInstallation::find($id);
            if ($wo && !in_array(strtolower((string) $wo->status), ['completed', 'verified', 'active', 'canceled', 'cancelled'], true)) {
                $wo->status = 'in_progress';
                $wo->save();
                session()->flash('success', 'WO #' . $id . ' dimulai.');
                $this->loadAll();
            }
        } catch (Throwable $e) {
            $this->errorMessage = 'Gagal start: ' . $e->getMessage();
        }
    }

    public function rowComplete(int $id): void
    {
        $this->confirmTitle = 'Selesaikan WO #' . $id;
        $this->confirmMessage = 'Anda akan menandai instalasi ini SELESAI. Checklist instalasi sudah lengkap?';
        $this->confirmAction = 'complete-wo';
        $this->confirmParams = ['id' => $id];
        $this->confirmBtnText = 'Selesaikan';
        $this->confirmBtnClass = 'bg-emerald-600 hover:bg-emerald-700 text-white';
        $this->dispatch('open-modal', name: $this->confirmModal);
    }

    public function rowCancel(int $id): void
    {
        $this->confirmTitle = 'Batalkan WO #' . $id;
        $this->confirmMessage = 'Anda akan membatalkan Work Order ini beserta tiket SPK terkait. Lanjutkan?';
        $this->confirmAction = 'cancel-wo';
        $this->confirmParams = ['id' => $id];
        $this->confirmBtnText = 'Batalkan';
        $this->confirmBtnClass = 'bg-amber-600 hover:bg-amber-700 text-white';
        $this->dispatch('open-modal', name: $this->confirmModal);
    }

    public function rowDelete(int $id): void
    {
        $this->confirmTitle = 'Hapus Instalasi #' . $id;
        $this->confirmMessage = 'Anda yakin ingin menghapus data instalasi ini dan membatalkan tiket SPK terkait? Tindakan ini tidak dapat dibatalkan.';
        $this->confirmAction = 'delete-wo';
        $this->confirmParams = ['id' => $id];
        $this->confirmBtnText = 'Hapus Permanen';
        $this->confirmBtnClass = 'bg-rose-600 hover:bg-rose-700 text-white';
        $this->dispatch('open-modal', name: $this->confirmModal);
    }

    public function handleConfirm(): void
    {
        $userId = Auth::id() ?? 0;
        if ($this->confirmAction === 'complete-wo') {
            try {
                $id = (int)($this->confirmParams['id'] ?? 0);
                $wo = CrmInstallation::find($id);
                if ($wo && $this->markInstallationCompleted($wo, $userId)) {
                    session()->flash('success', 'WO #' . $id . ' selesai.');
                    $this->loadAll();
                }
            } catch (Throwable $e) {
                $this->errorMessage = 'Gagal complete: ' . $e->getMessage();
            }
            $this->dispatch('close-modal', name: $this->confirmModal);
            $this->confirmAction = '';
            return;
        }
        if ($this->confirmAction === 'cancel-wo') {
            try {
                $id = (int)($this->confirmParams['id'] ?? 0);
                $wo = CrmInstallation::find($id);
                if ($wo) {
                    $wo->cancel('Dibatalkan melalui Portal Support/Instalasi', $userId);
                    session()->flash('success', 'WO Instalasi #' . $id . ' dan SPK terkait berhasil dibatalkan.');
                    $this->loadAll();
                }
            } catch (Throwable $e) {
                $this->errorMessage = 'Gagal membatalkan WO: ' . $e->getMessage();
            }
            $this->dispatch('close-modal', name: $this->confirmModal);
            $this->confirmAction = '';
            return;
        }
        if ($this->confirmAction === 'delete-wo') {
            try {
                $id = (int)($this->confirmParams['id'] ?? 0);
                $wo = CrmInstallation::find($id);
                if ($wo) {
                    $wo->delete(); // Automatically cascades to linked work orders via model event
                    session()->flash('success', 'Data Instalasi #' . $id . ' dan SPK terkait berhasil dihapus.');
                    $this->loadAll();
                }
            } catch (Throwable $e) {
                $this->errorMessage = 'Gagal menghapus instalasi: ' . $e->getMessage();
            }
            $this->dispatch('close-modal', name: $this->confirmModal);
            $this->confirmAction = '';
            return;
        }
        parent::handleConfirm();
    }

    public function getToolbarActions(): array
    {
        return [
            ['label' => 'WO Baru', 'icon' => 'play', 'action' => 'openCreateWo()'],
            ['label' => 'Export', 'icon' => 'download', 'action' => 'exportCsv()'],
            ['label' => 'Bulk Assign', 'icon' => 'users', 'action' => "applyBulk('assign')"],
        ];
    }

    public function getBulkActions(): array
    {
        return [
            ['key' => 'assign', 'label' => 'Assign Teknisi'],
            ['key' => 'complete', 'label' => 'Complete', 'variant' => 'bg-emerald-600 text-white hover:bg-emerald-700'],
            ['key' => 'export', 'label' => 'Export'],
            ['key' => 'cancel', 'label' => 'Batalkan', 'variant' => 'bg-amber-600 text-white hover:bg-amber-700'],
            ['key' => 'delete', 'label' => 'Hapus', 'variant' => 'bg-rose-600 text-white hover:bg-rose-700'],
        ];
    }

    public function getFilterConfig(): array
    {
        $opts = $this->filterOptions ?? [];
        return [
            ['key' => 'status', 'label' => 'Status', 'type' => 'select', 'options' => $opts['statuses'] ?? []],
            ['key' => 'technician_id', 'label' => 'Teknisi', 'type' => 'select', 'options' => $opts['technicians'] ?? []],
            ['key' => 'customer_id', 'label' => 'Pelanggan', 'type' => 'select', 'options' => $opts['customers'] ?? []],
            ['key' => 'pop_id', 'label' => 'Wilayah / POP', 'type' => 'select', 'options' => $opts['pops'] ?? []],
            ['key' => 'priority', 'label' => 'Priority', 'type' => 'select', 'options' => $opts['priorities'] ?? []],
            ['key' => 'scheduled_from', 'label' => 'Jadwal (Awal)', 'type' => 'date'],
            ['key' => 'scheduled_to', 'label' => 'Jadwal (Akhir)', 'type' => 'date'],
        ];
    }

    public function getSummaryItems(): array
    {
        $s = $this->summary ?? [];
        return [
            ['label' => 'Total WO', 'value' => $s['total_wo'] ?? 0, 'color' => 'blue', 'icon' => 'file-text'],
            ['label' => 'Pending', 'value' => $s['pending'] ?? 0, 'color' => 'slate', 'icon' => 'clock'],
            ['label' => 'Scheduled', 'value' => $s['scheduled'] ?? 0, 'color' => 'amber', 'icon' => 'calendar'],
            ['label' => 'In Progress', 'value' => $s['in_progress'] ?? 0, 'color' => 'purple', 'icon' => 'activity'],
            ['label' => 'Selesai', 'value' => $s['completed'] ?? 0, 'color' => 'green', 'icon' => 'check-circle'],
            ['label' => 'Jadwal Hari Ini', 'value' => $s['today_scheduled'] ?? 0, 'color' => 'cyan', 'icon' => 'zap'],
        ];
    }

    public function render()
    {
        $rows = $this->getRows();
        return view('livewire.support.installation.index', [
            'rows' => $rows,
            'filterConfig' => $this->getFilterConfig(),
            'calendar' => $this->calendar ?? [],
        ]);
    }

    protected function sendInstallationWhatsAppNotification(CrmInstallation $wo): void
    {
        try {
            $wo->loadMissing(['customer', 'technician', 'assignedTo', 'survey.prospect']);
            $customer = $wo->customer;
            $survey = $wo->survey;

            $assignedTechs = $wo->assignedTechnicians();
            $technicianName = $assignedTechs->isNotEmpty()
                ? $assignedTechs->pluck('name')->join(' & ')
                : ($wo->technician?->name ?? ($wo->assignedTo?->name ?? 'Belum Ditugaskan'));

            $customerName = $customer?->name ?? ($wo->customer_name ?: 'Pelanggan');
            $customerPhone = $customer?->phone ?: ($wo->customer_phone ?: ($survey?->prospect?->phone ?: '-'));
            $address = $customer?->address ?: ($wo->installation_address ?: ($survey?->address ?: ($survey?->prospect?->address ?: '-')));
            $lat = $customer?->latitude ?: ($wo->latitude ?: ($survey?->latitude ?: ($survey?->prospect?->latitude ?: null)));
            $lng = $customer?->longitude ?: ($wo->longitude ?: ($survey?->longitude ?: ($survey?->prospect?->longitude ?: null)));

            $template = app(\App\Services\Notifications\WhatsApp\WaTemplateEngine::class);
            $groupText = $template->installationCreated([
                'wo_id'            => $wo->id,
                'customer_name'    => $customerName,
                'customer_phone'   => $customerPhone,
                'customer_address' => $address,
                'latitude'         => $lat,
                'longitude'        => $lng,
                'scheduled_date'   => $wo->scheduled_date ? (is_string($wo->scheduled_date) ? $wo->scheduled_date : $wo->scheduled_date->format('Y-m-d')) : '-',
                'scheduled_time'   => $wo->scheduled_time ?? '09:00',
                'technician_name'  => $technicianName,
                'notes'            => $wo->notes ?? '',
                'priority'         => $wo->priority ?? 'medium',
                'estimated_duration' => method_exists($wo, 'formatEstimatedDuration') ? $wo->formatEstimatedDuration() : null,
                'sla_due_at'       => $wo->sla_due_at ? (is_string($wo->sla_due_at) ? $wo->sla_due_at : $wo->sla_due_at->format('d/m/Y H:i')) : null,
            ]);

            // 1. Kirim ke Grup WhatsApp (ticket_group_id)
            $waConn = \App\Models\Setting::getValue('whatsapp.connection', []);
            $ticketGroupId = trim((string)($waConn['ticket_group_id'] ?? ''));
            if ($ticketGroupId !== '') {
                \App\Services\Notifications\WhatsApp\WhatsAppDirectSender::send($ticketGroupId, $groupText);
            }

            // 2. Kirim ke nomor WhatsApp seluruh teknisi yang ditugaskan (Lead & Tim)
            $allTechIds = (array) ($wo->technician_ids ?? []);
            if ($wo->technician_id && !in_array($wo->technician_id, $allTechIds)) {
                $allTechIds[] = $wo->technician_id;
            }
            if (!empty($allTechIds)) {
                $techUsers = User::whereIn('id', $allTechIds)->get();
                foreach ($techUsers as $techUser) {
                    $rawPhone = $techUser->phone ?? $techUser->whatsapp ?? null;
                    if ($rawPhone) {
                        $techPhone = preg_replace('/\D/', '', (string)$rawPhone);
                        if (str_starts_with($techPhone, '0')) $techPhone = '62' . substr($techPhone, 1);
                        if (!str_starts_with($techPhone, '62')) $techPhone = '62' . $techPhone;

                        if (strlen($techPhone) >= 10) {
                            \App\Services\Notifications\WhatsApp\WhatsAppDirectSender::send($techPhone, $groupText);
                        }
                    }
                }
            }

            // 3. Kirim ke Telegram Bot
            try {
                $telegram = app(\App\Services\Telegram\TelegramService::class);
                if ($telegram->isEnabled()) {
                    $telegram->sendInstallationNotification([
                        'wo_id'            => $wo->id,
                        'customer_name'    => $customerName,
                        'customer_phone'   => $customerPhone,
                        'customer_address' => $address,
                        'latitude'         => $lat,
                        'longitude'        => $lng,
                        'scheduled_date'   => $wo->scheduled_date ? (is_string($wo->scheduled_date) ? $wo->scheduled_date : $wo->scheduled_date->format('Y-m-d')) : '-',
                        'scheduled_time'   => $wo->scheduled_time ?? '09:00',
                        'technician_name'  => $technicianName,
                        'notes'            => $wo->notes ?? '',
                        'priority'         => $wo->priority ?? 'medium',
                    ], 'created');
                }
            } catch (\Throwable $te) {
                \Illuminate\Support\Facades\Log::warning('[Installation] Gagal notif Telegram: ' . $te->getMessage());
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[Installation] Gagal kirim notifikasi WA: ' . $e->getMessage());
        }
    }
}
