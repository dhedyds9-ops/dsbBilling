<?php

namespace App\Livewire\Isp\Technician\MyJobs;

use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use App\Models\CRM\Survey;
use App\Models\CRM\Installation;
use App\Models\Customer\CustomerService;
use App\Models\Support\Ticket;
use App\Models\ISP\Odp;
use Livewire\WithPagination;
use Livewire\WithFileUploads;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Pagination\LengthAwarePaginator;
use Src\Domain\Support\Events\TicketResolvedEvent;

#[Layout('layouts.technician-app')]
class Index extends Component
{
    use WithPagination, WithFileUploads;

    #[Url]
    public string $activeTab = 'active'; // active, history

    #[Url]
    public string $scope = 'my'; // 'my' (Tugas Saya), 'all' (Semua Tugas - khusus admin)

    #[Url]
    public string $jobType = 'all'; // all, installation, ticket, maintenance, survey

    #[Url]
    public string $search = '';

    // Modal Input Hasil Survey
    public $showInputResultModal = false;
    public $selectedSurveyId = null;

    public $input_odp_id = '';
    public $input_port = '';
    public $input_distance = '';
    public $input_cable_estimation = '';
    public $input_latitude = '';
    public $input_longitude = '';
    public $input_recommendation = 'feasible';
    public $input_notes = '';

    // Modal Selesaikan / Edit Tiket
    public bool $showResolveTicketModal = false;
    public bool $showEditTicketResolutionModal = false;
    public ?int $selectedTicketId = null;
    public ?string $selectedTicketCode = null;
    public ?string $selectedTicketTitle = null;
    public ?string $selectedTicketCustomer = null;
    public ?int $selectedTicketCustomerId = null;
    public string $ticket_resolution_notes = '';
    public string $ticket_edit_status = 'resolved';

    // Upload Foto Bukti Lapangan untuk Tiket
    public $ticket_upload_photos = [];

    // Bukti Pekerjaan Lanjutan (Redaman OPM, Tanda Tangan, SOP & Material)
    public string $ticket_optical_power = '';
    public string $ticket_digital_signature = '';
    public array $ticket_checklists = [
        'odp_checked' => true,
        'cable_installed' => true,
        'onu_online' => true,
        'speedtest_ok' => true,
        'customer_informed' => true,
    ];
    public ?int $ticket_material_id = null;
    public int $ticket_material_qty = 0;

    // Edit Progress Tiket
    public bool $showProgressTicketModal = false;
    public ?int $progressTicketId = null;
    public string $progress_status = 'in_progress';
    public string $progress_notes = '';
    public string $progress_category = '';

    // Modal Selesaikan / Edit Maintenance Jaringan
    public bool $showResolveMaintModal = false;
    public bool $isEditingMaintResolution = false;
    public ?int $selectedMaintId = null;
    public ?string $selectedMaintTitle = null;
    public ?string $selectedMaintDevice = null;
    public string $maint_resolution_notes = '';
    public string $maint_edit_status = 'completed';

    private function isAdminOversight(): bool
    {
        $user = Auth::user();
        if (!$user) {
            return false;
        }

        return $user->hasRole(['administrator', 'superadmin', 'manager', 'admin'])
            || in_array(strtolower((string) ($user->role ?? '')), ['administrator', 'superadmin', 'manager', 'admin'], true);
    }

    private function canOperateTicket(Ticket $ticket): bool
    {
        if ($this->isAdminOversight()) {
            return true;
        }

        $userId = (int) Auth::id();

        // Predikat murni tanpa efek samping klaim. Klaim tiket dilakukan lewat aksi eksplisit claimTicket().
        return (int) $ticket->assigned_to === $userId
            || in_array($userId, (array) ($ticket->technician_ids ?? []), true);
    }

    /**
     * Klaim tiket yang belum ditugaskan secara eksplisit & atomik (anti race condition).
     */
    public function claimTicket(int $id): void
    {
        try {
            app(\App\Services\Support\TicketService::class)->claim($id, (int) Auth::id(), (int) Auth::id());
            session()->flash('success', 'Tiket berhasil diambil. Silakan dikerjakan.');
        } catch (\Throwable $e) {
            session()->flash('error', $e->getMessage());
        }
    }

    public function mount()
    {
        if (!in_array($this->activeTab, ['active', 'history'], true)) {
            $this->activeTab = 'active';
        }
        if (!in_array($this->jobType, ['all', 'installation', 'ticket', 'maintenance', 'survey'], true)) {
            $this->jobType = 'all';
        }
    }

    public function updatingSearch()
    {
        $this->resetPage();
    }

    public function switchTab($tab)
    {
        $this->activeTab = in_array($tab, ['active', 'history'], true) ? $tab : 'active';
        $this->resetPage();
    }

    public function filterJobType($type)
    {
        $this->jobType = in_array($type, ['all', 'installation', 'ticket', 'maintenance', 'survey'], true) ? $type : 'all';
        $this->resetPage();
    }

    public function setScope(string $scope): void
    {
        $this->scope = in_array($scope, ['my', 'all'], true) ? $scope : 'my';
        $this->resetPage();
    }

    public function removeTicketPhoto(int $index): void
    {
        if (is_array($this->ticket_upload_photos) && isset($this->ticket_upload_photos[$index])) {
            unset($this->ticket_upload_photos[$index]);
            $this->ticket_upload_photos = array_values($this->ticket_upload_photos);
        }
    }

    public function updatedTicketUploadPhotos(): void
    {
        if (!is_array($this->ticket_upload_photos)) {
            $this->ticket_upload_photos = $this->ticket_upload_photos ? [$this->ticket_upload_photos] : [];
        }

        $this->validate([
            'ticket_upload_photos.*' => 'image|mimes:jpeg,png,jpg,webp|max:5120',
        ], [
            'ticket_upload_photos.*.image' => 'File bukti harus berupa gambar valid.',
            'ticket_upload_photos.*.mimes' => 'Format file bukti hanya boleh JPEG, PNG, JPG, atau WEBP.',
            'ticket_upload_photos.*.max' => 'Ukuran file bukti maksimal 5 MB per foto.',
        ]);
    }

    public function updateCustomerCoordinates(int $customerId, $latitude, $longitude): void
    {
        try {
            $customer = \App\Models\CRM\Customer::withoutGlobalScopes()->find($customerId);
            if ($customer) {
                $customer->update([
                    'latitude' => round((float) $latitude, 8),
                    'longitude' => round((float) $longitude, 8),
                ]);
                session()->flash('success', "Titik koordinat pelanggan {$customer->name} berhasil diperbarui dari GPS HP Anda!");
            } else {
                session()->flash('error', "Pelanggan tidak ditemukan.");
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('[MyJobs] updateCustomerCoordinates error: ' . $e->getMessage());
            session()->flash('error', "Gagal memperbarui koordinat pelanggan: " . $e->getMessage());
        }
    }

    public function openProgressTicketModal(int $id): void
    {
        try {
            $ticket = Ticket::withoutGlobalScopes()
                ->with(['customer' => fn ($q) => $q->withoutGlobalScopes()])
                ->findOrFail($id);

            if (!$this->canOperateTicket($ticket)) {
                session()->flash('error', 'Tiket ini tidak ditugaskan kepada Anda.');
                return;
            }

            $this->progressTicketId = $ticket->id;
            $this->selectedTicketId = $ticket->id;
            $this->selectedTicketCode = !empty($ticket->uuid)
                ? ('TKT-' . strtoupper(substr(str_replace('-', '', $ticket->uuid), 0, 6)))
                : ('#' . $ticket->id);
            $this->selectedTicketTitle = $ticket->title;
            $this->selectedTicketCustomer = $ticket->customer?->name ?? 'Pelanggan #' . ($ticket->customer_id ?? '-');
            $this->selectedTicketCustomerId = $ticket->customer_id;
            $this->progress_status = $ticket->status ?? 'in_progress';
            $this->progress_notes = (string) ($ticket->description ?? '');
            $this->progress_category = (string) ($ticket->category ?? '');
            $this->ticket_upload_photos = [];
            $this->showProgressTicketModal = true;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('[MyJobs] openProgressTicketModal error: ' . $e->getMessage());
            session()->flash('error', 'Gagal membuka detail progress: ' . $e->getMessage());
        }
    }

    public function saveTicketProgress(): void
    {
        if (!$this->progressTicketId) return;

        try {
            $ticket = Ticket::withoutGlobalScopes()->findOrFail($this->progressTicketId);
            if (!$this->canOperateTicket($ticket)) {
                session()->flash('error', 'Tiket ini tidak ditugaskan kepada Anda.');
                return;
            }

            $payload = [
                'status' => in_array($this->progress_status, ['open', 'in_progress', 'pending_customer', 'pending_material']) ? $this->progress_status : 'in_progress',
                'description' => trim($this->progress_notes) !== '' ? trim($this->progress_notes) : $ticket->description,
                'category' => trim($this->progress_category) !== '' ? trim($this->progress_category) : $ticket->category,
            ];

        // Upload dan simpan foto bukti jika teknisi mengunggah saat update progress
        $photos = is_array($ticket->photos) ? $ticket->photos : [];
        if (!empty($this->ticket_upload_photos)) {
            $this->validate([
                'ticket_upload_photos.*' => 'image|mimes:jpeg,png,jpg,webp|max:5120',
            ], [
                'ticket_upload_photos.*.image' => 'File bukti harus berupa gambar valid.',
                'ticket_upload_photos.*.mimes' => 'Format file bukti hanya boleh JPEG, PNG, JPG, atau WEBP.',
                'ticket_upload_photos.*.max' => 'Ukuran file bukti maksimal 5 MB per foto.',
            ]);

            $photosToProcess = is_array($this->ticket_upload_photos) ? $this->ticket_upload_photos : [$this->ticket_upload_photos];
            foreach ($photosToProcess as $photo) {
                if ($photo) {
                    $ext = strtolower($photo->getClientOriginalExtension());
                    if (!in_array($ext, ['jpeg', 'png', 'jpg', 'webp'], true)) {
                        $ext = $photo->extension() ?: 'jpg';
                    }
                    $filename = \Illuminate\Support\Str::random(40) . '.' . $ext;
                    $path = $photo->storeAs('tickets/' . $ticket->id, $filename, 'local');
                    $photos[] = route('technician.tickets.photo', ['ticket' => $ticket->id, 'filename' => $filename], false);
                }
            }
            $this->ticket_upload_photos = [];
        }
        if (Schema::hasColumn('tickets', 'photos')) {
            $payload['photos'] = $photos;
        }
        if (Schema::hasColumn('tickets', 'optical_power') && !empty(trim($this->ticket_optical_power))) {
            $payload['optical_power'] = trim($this->ticket_optical_power);
        }
        if (Schema::hasColumn('tickets', 'digital_signature') && !empty($this->ticket_digital_signature)) {
            $payload['digital_signature'] = $this->ticket_digital_signature;
        }
        if (Schema::hasColumn('tickets', 'checklists')) {
            $payload['checklists'] = $this->ticket_checklists;
        }

        // Catat penggunaan material jika teknisi memilih material terpakai
        if ($this->ticket_material_id && $this->ticket_material_qty > 0 && Schema::hasTable('support_maintenance_materials')) {
            try {
                $mat = DB::table('support_maintenance_materials')->where('id', $this->ticket_material_id)->first();
                if ($mat) {
                    DB::table('support_maintenance_materials')->where('id', $mat->id)->decrement('stock', $this->ticket_material_qty);
                    DB::table('support_maintenance_usages')->insert([
                        'ticket_id' => $ticket->id,
                        'material_id' => $mat->id,
                        'material_name' => $mat->name,
                        'quantity' => $this->ticket_material_qty,
                        'unit' => $mat->unit ?: 'pcs',
                        'technician_id' => Auth::id(),
                        'technician_name' => Auth::user()->name,
                        'used_date' => now()->toDateString(),
                        'notes' => 'Penyelesaian Tiket ' . ($this->selectedTicketCode ?? ('#' . $ticket->id)),
                        'created_by' => Auth::id(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            } catch (\Throwable) {}
        }

        $ticket->update($payload);

        $code = $this->selectedTicketCode ?? ('#' . $ticket->id);
        $this->showProgressTicketModal = false;
        $this->progressTicketId = null;
        session()->flash('success', "Progress pekerjaan tiket {$code} berhasil diperbarui.");
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('[MyJobs] saveTicketProgress error: ' . $e->getMessage());
            session()->flash('error', 'Gagal memperbarui progress tiket: ' . $e->getMessage());
        }
    }

    public function openResolveTicketModal($ticketId)
    {
        try {
            $ticket = Ticket::withoutGlobalScopes()
                ->with(['customer' => fn ($q) => $q->withoutGlobalScopes()])
                ->findOrFail($ticketId);

            if (!$this->canOperateTicket($ticket)) {
                session()->flash('error', 'Tiket ini tidak ditugaskan kepada Anda.');
                return;
            }

            $this->selectedTicketId = $ticket->id;
            $this->selectedTicketCode = !empty($ticket->uuid) ? ('TKT-' . strtoupper(substr(str_replace('-', '', $ticket->uuid), 0, 6))) : ('#' . $ticket->id);
            $this->selectedTicketTitle = $ticket->title;
            $this->selectedTicketCustomer = $ticket->customer?->name ?? 'Pelanggan #' . $ticket->customer_id;
            $this->selectedTicketCustomerId = $ticket->customer_id;
            $this->ticket_resolution_notes = (string) ($ticket->resolution_notes ?? '');
            $this->ticket_optical_power = (string) ($ticket->optical_power ?? '');
            $this->ticket_digital_signature = (string) ($ticket->digital_signature ?? '');
            $this->ticket_checklists = is_array($ticket->checklists) && !empty($ticket->checklists) ? $ticket->checklists : [
                'odp_checked' => true,
                'cable_installed' => true,
                'onu_online' => true,
                'speedtest_ok' => true,
                'customer_informed' => true,
            ];
            $this->ticket_material_id = null;
            $this->ticket_material_qty = 0;
            $this->ticket_upload_photos = [];
            $this->showResolveTicketModal = true;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('[MyJobs] openResolveTicketModal error: ' . $e->getMessage());
            session()->flash('error', 'Gagal membuka modal penyelesaian tiket: ' . $e->getMessage());
        }
    }

    public function confirmResolveTicket()
    {
        if (!$this->selectedTicketId) {
            return;
        }

        try {
            $ticket = Ticket::withoutGlobalScopes()->findOrFail($this->selectedTicketId);

            if (!$this->canOperateTicket($ticket)) {
                session()->flash('error', 'Tiket ini tidak ditugaskan kepada Anda.');
                return;
            }

            // Proteksi Anti-Duplikasi Penyelesaian & Upload Foto oleh Tim
            if (in_array($ticket->status, ['resolved', 'closed']) || !empty($ticket->resolved_by)) {
                $completer = $ticket->resolvedBy?->name ?? 'teknisi lain';
                session()->flash('warning', "Tiket ini telah diselesaikan oleh {$completer}. Tidak perlu mengupload atau menyelesaikan ulang.");
                $this->showResolveTicketModal = false;
                return;
            }

            $note = trim($this->ticket_resolution_notes) !== ''
                ? trim($this->ticket_resolution_notes)
                : 'Diselesaikan oleh teknisi melalui portal tugas';

            $payload = [
                'status' => 'resolved',
                'resolved_at' => now(),
                'resolved_by' => Auth::id(),
            ];
            if (Schema::hasColumn('tickets', 'resolution_notes')) {
                $payload['resolution_notes'] = $note;
            }

            // Upload dan simpan foto bukti pekerjaan jika ada
            $photos = is_array($ticket->photos) ? $ticket->photos : [];
            if (!empty($this->ticket_upload_photos)) {
                $this->validate([
                    'ticket_upload_photos.*' => 'image|mimes:jpeg,png,jpg,webp|max:5120',
                ], [
                    'ticket_upload_photos.*.image' => 'File bukti harus berupa gambar valid.',
                    'ticket_upload_photos.*.mimes' => 'Format file bukti hanya boleh JPEG, PNG, JPG, atau WEBP.',
                    'ticket_upload_photos.*.max' => 'Ukuran file bukti maksimal 5 MB per foto.',
                ]);

                $photosToProcess = is_array($this->ticket_upload_photos) ? $this->ticket_upload_photos : [$this->ticket_upload_photos];
                foreach ($photosToProcess as $photo) {
                    if ($photo) {
                        $ext = strtolower($photo->getClientOriginalExtension());
                        if (!in_array($ext, ['jpeg', 'png', 'jpg', 'webp'], true)) {
                            $ext = $photo->extension() ?: 'jpg';
                        }
                        $filename = \Illuminate\Support\Str::random(40) . '.' . $ext;
                        $path = $photo->storeAs('tickets/' . $ticket->id, $filename, 'local');
                        $photos[] = route('technician.tickets.photo', ['ticket' => $ticket->id, 'filename' => $filename], false);
                    }
                }
            }
            if (Schema::hasColumn('tickets', 'photos')) {
                $payload['photos'] = $photos;
            }
            if (Schema::hasColumn('tickets', 'optical_power') && !empty(trim($this->ticket_optical_power))) {
                $payload['optical_power'] = trim($this->ticket_optical_power);
            }
            if (Schema::hasColumn('tickets', 'digital_signature') && !empty($this->ticket_digital_signature)) {
                $payload['digital_signature'] = $this->ticket_digital_signature;
            }
            if (Schema::hasColumn('tickets', 'checklists')) {
                $payload['checklists'] = $this->ticket_checklists;
            }

            // Catat penggunaan material jika teknisi memilih material terpakai
            if ($this->ticket_material_id && $this->ticket_material_qty > 0 && Schema::hasTable('support_maintenance_materials')) {
                try {
                    $mat = DB::table('support_maintenance_materials')->where('id', $this->ticket_material_id)->first();
                    if ($mat) {
                        DB::table('support_maintenance_materials')->where('id', $mat->id)->decrement('stock', $this->ticket_material_qty);
                        DB::table('support_maintenance_usages')->insert([
                            'ticket_id' => $ticket->id,
                            'material_id' => $mat->id,
                            'material_name' => $mat->name,
                            'quantity' => $this->ticket_material_qty,
                            'unit' => $mat->unit ?: 'pcs',
                            'technician_id' => Auth::id(),
                            'technician_name' => Auth::user()->name,
                            'used_date' => now()->toDateString(),
                            'notes' => 'Penyelesaian Tiket ' . ($this->selectedTicketCode ?? ('#' . $ticket->id)),
                            'created_by' => Auth::id(),
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                } catch (\Throwable) {}
            }

            $ticket->update($payload);

            // Sinkronkan penyelesaian ke Work Order Maintenance terkait agar teknisi tidak perlu selesaikan 2x
            if (Schema::hasTable('support_maintenances')) {
                try {
                    $maintPayload = [
                        'status' => 'completed',
                        'completed_at' => now(),
                        'updated_by' => Auth::id(),
                        'updated_at' => now(),
                    ];
                    if (Schema::hasColumn('support_maintenances', 'resolution_notes')) {
                        $maintPayload['resolution_notes'] = $note;
                    }

                    if (!empty($ticket->maintenance_wo_id)) {
                        DB::table('support_maintenances')->where('id', $ticket->maintenance_wo_id)->update($maintPayload);
                    }
                    if (Schema::hasColumn('support_maintenances', 'ticket_id')) {
                        DB::table('support_maintenances')->where('ticket_id', $ticket->id)->update($maintPayload);
                    }
                } catch (\Throwable $syncEx) {
                    \Illuminate\Support\Facades\Log::warning('[MyJobs] Sync maintenance on resolve ticket failed: ' . $syncEx->getMessage());
                }
            }

            try {
                Event::dispatch(
                    TicketResolvedEvent::create(
                        (string) $ticket->id,
                        (string) Auth::id(),
                        $note
                    )
                );
            } catch (\Throwable $evErr) {
                \Illuminate\Support\Facades\Log::warning('[MyJobs] TicketResolvedEvent error: ' . $evErr->getMessage());
            }

            $code = $this->selectedTicketCode ?? ('#' . $ticket->id);
            $this->showResolveTicketModal = false;
            $this->selectedTicketId = null;
            $this->ticket_resolution_notes = '';
            $this->ticket_upload_photos = [];

            session()->flash('success', "Tiket {$code} berhasil diselesaikan.");
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('[MyJobs] confirmResolveTicket error: ' . $e->getMessage());
            session()->flash('error', 'Gagal menyelesaikan tiket: ' . $e->getMessage());
        }
    }

    public function openEditTicketResolutionModal($ticketId)
    {
        try {
            $ticket = Ticket::withoutGlobalScopes()
                ->with(['customer' => fn ($q) => $q->withoutGlobalScopes()])
                ->findOrFail($ticketId);

            if (!$this->canOperateTicket($ticket)) {
                session()->flash('error', 'Tiket ini tidak ditugaskan kepada Anda.');
                return;
            }

            if ($ticket->status === 'closed') {
                session()->flash('error', 'Tiket sudah ditutup permanen (Closed) oleh Admin dan tidak dapat diubah kembali.');
                return;
            }

            $this->selectedTicketId = $ticket->id;
            $this->selectedTicketCode = !empty($ticket->uuid) ? ('TKT-' . strtoupper(substr(str_replace('-', '', $ticket->uuid), 0, 6))) : ('#' . $ticket->id);
            $this->selectedTicketTitle = $ticket->title;
            $this->selectedTicketCustomer = $ticket->customer?->name ?? 'Pelanggan #' . $ticket->customer_id;
            $this->selectedTicketCustomerId = $ticket->customer_id;
            $this->ticket_resolution_notes = (string) ($ticket->resolution_notes ?? '');
            $this->ticket_edit_status = 'resolved';
            $this->showEditTicketResolutionModal = true;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('[MyJobs] openEditTicketResolutionModal error: ' . $e->getMessage());
            session()->flash('error', 'Gagal membuka modal edit tiket: ' . $e->getMessage());
        }
    }

    public function saveTicketResolutionUpdate()
    {
        if (!$this->selectedTicketId) {
            return;
        }

        try {
            $ticket = Ticket::withoutGlobalScopes()->findOrFail($this->selectedTicketId);

            if (!$this->canOperateTicket($ticket)) {
                session()->flash('error', 'Tiket ini tidak ditugaskan kepada Anda.');
                return;
            }

            if ($ticket->status === 'closed') {
                $this->showEditTicketResolutionModal = false;
                session()->flash('error', 'Tiket sudah ditutup permanen (Closed) oleh Admin.');
                return;
            }

            $code = $this->selectedTicketCode ?? ('#' . $ticket->id);
            $hasNotesCol = Schema::hasColumn('tickets', 'resolution_notes');

            if ($this->ticket_edit_status === 'in_progress') {
                $payload = [
                    'status' => 'in_progress',
                    'resolved_at' => null,
                ];
                if ($hasNotesCol) {
                    $payload['resolution_notes'] = trim($this->ticket_resolution_notes) !== '' ? trim($this->ticket_resolution_notes) : null;
                }
                $ticket->update($payload);

                if (Schema::hasTable('support_maintenances')) {
                    try {
                        $maintReopen = [
                            'status' => 'in_progress',
                            'completed_at' => null,
                            'updated_by' => Auth::id(),
                            'updated_at' => now(),
                        ];
                        if (!empty($ticket->maintenance_wo_id)) {
                            DB::table('support_maintenances')->where('id', $ticket->maintenance_wo_id)->update($maintReopen);
                        }
                        if (Schema::hasColumn('support_maintenances', 'ticket_id')) {
                            DB::table('support_maintenances')->where('ticket_id', $ticket->id)->update($maintReopen);
                        }
                    } catch (\Throwable) {}
                }

                $this->showEditTicketResolutionModal = false;
                $this->selectedTicketId = null;
                $this->activeTab = 'active';
                session()->flash('success', "Tiket {$code} dibuka kembali ke Tugas Aktif.");
                return;
            }

            $note = trim($this->ticket_resolution_notes) !== ''
                ? trim($this->ticket_resolution_notes)
                : 'Diselesaikan oleh teknisi melalui portal tugas';

            $payload = [
                'status' => 'resolved',
                'resolved_at' => $ticket->resolved_at ?? now(),
            ];
            if ($hasNotesCol) {
                $payload['resolution_notes'] = $note;
            }
            $ticket->update($payload);

            if (Schema::hasTable('support_maintenances')) {
                try {
                    $maintSync = [
                        'status' => 'completed',
                        'completed_at' => $ticket->resolved_at ?? now(),
                        'updated_by' => Auth::id(),
                        'updated_at' => now(),
                    ];
                    if (Schema::hasColumn('support_maintenances', 'resolution_notes')) {
                        $maintSync['resolution_notes'] = $note;
                    }
                    if (!empty($ticket->maintenance_wo_id)) {
                        DB::table('support_maintenances')->where('id', $ticket->maintenance_wo_id)->update($maintSync);
                    }
                    if (Schema::hasColumn('support_maintenances', 'ticket_id')) {
                        DB::table('support_maintenances')->where('ticket_id', $ticket->id)->update($maintSync);
                    }
                } catch (\Throwable) {}
            }

            $this->showEditTicketResolutionModal = false;
            $this->selectedTicketId = null;
            session()->flash('success', "Catatan penyelesaian tiket {$code} berhasil diperbarui.");
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('[MyJobs] saveTicketResolutionUpdate error: ' . $e->getMessage());
            session()->flash('error', 'Gagal menyimpan perubahan tiket: ' . $e->getMessage());
        }
    }

    public function startMaintenance(int $maintId): void
    {
        if (!Schema::hasTable('support_maintenances')) {
            return;
        }

        try {
            $row = DB::table('support_maintenances')->where('id', $maintId)->first();
            if (!$row) {
                return;
            }

            if (!$this->isAdminOversight() && (int) ($row->assigned_to ?? 0) !== (int) Auth::id()) {
                session()->flash('error', 'Jadwal maintenance ini tidak ditugaskan kepada Anda.');
                return;
            }

            DB::table('support_maintenances')->where('id', $maintId)->update([
                'status' => 'in_progress',
                'updated_by' => Auth::id(),
                'updated_at' => now(),
            ]);

            // Sinkronkan status tiket jika maintenance ini terikat tiket
            if (!empty($row->ticket_id)) {
                Ticket::withoutGlobalScopes()
                    ->where('id', $row->ticket_id)
                    ->where('status', 'open')
                    ->update(['status' => 'in_progress']);
            }

            session()->flash('success', "Maintenance #MT-{$maintId} mulai dikerjakan.");
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('[MyJobs] startMaintenance error: ' . $e->getMessage());
            session()->flash('error', 'Gagal memulai maintenance: ' . $e->getMessage());
        }
    }

    public function openResolveMaintenanceModal(int $maintId, bool $isEdit = false): void
    {
        if (!Schema::hasTable('support_maintenances')) {
            return;
        }

        try {
            $row = DB::table('support_maintenances')->where('id', $maintId)->first();
            if (!$row) {
                return;
            }

            if (!$this->isAdminOversight() && (int) ($row->assigned_to ?? 0) !== (int) Auth::id()) {
                session()->flash('error', 'Jadwal maintenance ini tidak ditugaskan kepada Anda.');
                return;
            }

            $this->selectedMaintId = (int) $row->id;
            $this->selectedMaintTitle = (string) ($row->title ?? ('Maintenance #' . $row->id));
            $this->selectedMaintDevice = trim(($row->device_name ?? '') . ' ' . ($row->location_name ? '(' . $row->location_name . ')' : ''));
            $this->maint_resolution_notes = (string) ($row->resolution_notes ?? '');
            $this->isEditingMaintResolution = $isEdit;
            $this->maint_edit_status = 'completed';
            $this->showResolveMaintModal = true;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('[MyJobs] openResolveMaintenanceModal error: ' . $e->getMessage());
            session()->flash('error', 'Gagal membuka modal maintenance: ' . $e->getMessage());
        }
    }

    public function confirmResolveMaintenance(): void
    {
        if (!$this->selectedMaintId || !Schema::hasTable('support_maintenances')) {
            return;
        }

        try {
            $row = DB::table('support_maintenances')->where('id', $this->selectedMaintId)->first();
            if (!$row) {
                return;
            }

            if (!$this->isAdminOversight() && (int) ($row->assigned_to ?? 0) !== (int) Auth::id()) {
                session()->flash('error', 'Jadwal maintenance ini tidak ditugaskan kepada Anda.');
                return;
            }

            $id = (int) $row->id;

            if ($this->isEditingMaintResolution && $this->maint_edit_status === 'in_progress') {
                DB::table('support_maintenances')->where('id', $id)->update([
                    'status' => 'in_progress',
                    'completed_at' => null,
                    'resolution_notes' => trim($this->maint_resolution_notes) !== '' ? trim($this->maint_resolution_notes) : null,
                    'updated_by' => Auth::id(),
                    'updated_at' => now(),
                ]);

                // Sinkronkan status tiket jika maintenance dibuka kembali
                if (!empty($row->ticket_id)) {
                    Ticket::withoutGlobalScopes()
                        ->where('id', $row->ticket_id)
                        ->update(['status' => 'in_progress', 'resolved_at' => null]);
                }

                $this->showResolveMaintModal = false;
                $this->selectedMaintId = null;
                $this->activeTab = 'active';
                session()->flash('success', "Maintenance #MT-{$id} dibuka kembali ke Tugas Aktif.");
                return;
            }

            $note = trim($this->maint_resolution_notes) !== ''
                ? trim($this->maint_resolution_notes)
                : 'Pemeliharaan jaringan selesai dikerjakan oleh teknisi';

            DB::table('support_maintenances')->where('id', $id)->update([
                'status' => 'completed',
                'completed_at' => $row->completed_at ?? now(),
                'resolution_notes' => $note,
                'updated_by' => Auth::id(),
                'updated_at' => now(),
            ]);

            // Sinkronisasi penyelesaian 2 arah ke Tiket terkait (jika ada)
            if (!empty($row->ticket_id)) {
                $ticket = Ticket::withoutGlobalScopes()->find($row->ticket_id);
                if ($ticket && !in_array($ticket->status, ['resolved', 'closed'])) {
                    $ticket->update([
                        'status' => 'resolved',
                        'resolved_at' => now(),
                        'resolution_notes' => $note,
                    ]);
                    try {
                        Event::dispatch(
                            TicketResolvedEvent::create(
                                (string) $ticket->id,
                                (string) Auth::id(),
                                $note
                            )
                        );
                    } catch (\Throwable) {}
                }
            }

            $wasEdit = $this->isEditingMaintResolution;
            $this->showResolveMaintModal = false;
            $this->selectedMaintId = null;
            $this->maint_resolution_notes = '';

            session()->flash(
                'success',
                $wasEdit
                    ? "Catatan penyelesaian Maintenance #MT-{$id} berhasil diperbarui."
                    : "Maintenance #MT-{$id} berhasil diselesaikan."
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('[MyJobs] confirmResolveMaintenance error: ' . $e->getMessage());
            session()->flash('error', 'Gagal menyelesaikan maintenance: ' . $e->getMessage());
        }
    }

    public function startTicket(int $id): void
    {
        try {
            $ticket = Ticket::withoutGlobalScopes()->findOrFail($id);

            if (!$this->canOperateTicket($ticket)) {
                session()->flash('error', 'Tiket ini tidak ditugaskan kepada Anda.');
                return;
            }

            if ($ticket->status === 'open') {
                $ticket->update(['status' => 'in_progress']);

                // Sinkronkan status maintenance terkait jika ada
                if (Schema::hasTable('support_maintenances')) {
                    try {
                        $maintStart = [
                            'status' => 'in_progress',
                            'updated_by' => Auth::id(),
                            'updated_at' => now(),
                        ];
                        if (!empty($ticket->maintenance_wo_id)) {
                            DB::table('support_maintenances')->where('id', $ticket->maintenance_wo_id)->where('status', 'scheduled')->update($maintStart);
                        }
                        if (Schema::hasColumn('support_maintenances', 'ticket_id')) {
                            DB::table('support_maintenances')->where('ticket_id', $ticket->id)->where('status', 'scheduled')->update($maintStart);
                        }
                    } catch (\Throwable) {}
                }

                session()->flash('success', 'Status tiket diperbarui menjadi Sedang Diproses.');
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('[MyJobs] startTicket error: ' . $e->getMessage());
            session()->flash('error', 'Gagal memulai pengerjaan tiket: ' . $e->getMessage());
        }
    }

    public function markTicketResolved($id)
    {
        $this->openResolveTicketModal($id);
    }

    public function openInputResultModal($surveyId)
    {
        try {
            $survey = Survey::withoutGlobalScopes()->findOrFail($surveyId);

            if (!$this->isAdminOversight() && (int) $survey->assigned_to !== (int) Auth::id()) {
                session()->flash('error', 'Tugas survey ini tidak ditugaskan kepada Anda.');
                return;
            }

            $this->selectedSurveyId = $survey->id;
            $this->input_odp_id = $survey->odp_id;
            $this->input_port = $survey->port;
            $this->input_distance = $survey->distance;
            $this->input_cable_estimation = $survey->cable_estimation;
            $this->input_latitude = $survey->latitude;
            $this->input_longitude = $survey->longitude;
            $this->input_recommendation = $survey->recommendation ?? 'feasible';
            $this->input_notes = $survey->notes;

            $this->showInputResultModal = true;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('[MyJobs] openInputResultModal error: ' . $e->getMessage());
            session()->flash('error', 'Gagal membuka modal survey: ' . $e->getMessage());
        }
    }

    public function saveSurveyResult()
    {
        $this->validate([
            'input_recommendation' => 'required|in:feasible,not_feasible',
        ]);

        try {
            $survey = Survey::withoutGlobalScopes()->findOrFail($this->selectedSurveyId);

            if (!$this->isAdminOversight() && (int) $survey->assigned_to !== (int) Auth::id()) {
                session()->flash('error', 'Tugas survey ini tidak ditugaskan kepada Anda.');
                return;
            }

            $survey->update([
                'odp_id' => $this->input_odp_id ?: null,
                'port' => $this->input_port,
                'distance' => $this->input_distance !== '' ? (float) $this->input_distance : null,
                'cable_estimation' => $this->input_cable_estimation !== '' ? (float) $this->input_cable_estimation : null,
                'latitude' => $this->input_latitude !== '' ? (float) $this->input_latitude : null,
                'longitude' => $this->input_longitude !== '' ? (float) $this->input_longitude : null,
                'recommendation' => $this->input_recommendation,
                'notes' => $this->input_notes,
                'status' => 'completed',
                'completed_at' => now(),
            ]);

            $this->showInputResultModal = false;
            $this->activeTab = 'history';
            session()->flash('success', 'Hasil survey berhasil disimpan dan ditandai selesai.');
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('[MyJobs] saveSurveyResult error: ' . $e->getMessage());
            session()->flash('error', 'Gagal menyimpan hasil survey: ' . $e->getMessage());
        }
    }

    private function applyTechnicianIdsScope($query, $userId, string $column = 'technician_ids')
    {
        $query->whereNotNull($column)
            ->where($column, '!=', '');

        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'])) {
            $query->whereRaw("JSON_VALID(`{$column}`)");
        }

        $query->whereJsonContains($column, $userId);
    }

    public function getJobsProperty()
    {
        $userId = Auth::id();
        $isAdmin = $this->isAdminOversight();
        $isAllScope = ($this->scope === 'all' && $isAdmin);
        $search = trim($this->search);

        $items = collect();

        // 1. Fetch Installations from CustomerService (created/handled by this technician)
        if ($this->jobType === 'all' || $this->jobType === 'installation') {
            $csQuery = CustomerService::withoutGlobalScopes()
                ->with([
                    'customer' => fn ($q) => $q->withoutGlobalScopes()->with('reseller'),
                    'onu' => fn ($q) => $q->withoutGlobalScopes()->with('olt'),
                    'serviceProfile' => fn ($q) => $q->withoutGlobalScopes(),
                    'service',
                ]);

            if (!$isAllScope) {
                $csQuery->where('created_by', $userId);
            }

            if ($this->activeTab === 'active') {
                $csQuery->whereIn('status', ['pending', 'provisioning', 'in_progress']);
            } else {
                $csQuery->whereIn('status', ['active', 'completed'])
                    ->whereNotNull('activated_at')
                    ->where('activated_at', '>=', now()->subDays(30));
            }

            if ($search) {
                $csQuery->where(function ($q) use ($search) {
                    $q->where('username', 'like', "%{$search}%")
                      ->orWhereHas('customer', function ($cq) use ($search) {
                          $cq->withoutGlobalScopes()->where(function ($sub) use ($search) {
                              $sub->where('name', 'like', "%{$search}%")
                                  ->orWhere('phone', 'like', "%{$search}%")
                                  ->orWhere('address', 'like', "%{$search}%")
                                  ->orWhere('code', 'like', "%{$search}%");
                          });
                      })
                      ->orWhereHas('onu', function ($oq) use ($search) {
                          $oq->withoutGlobalScopes()->where(function ($sub) use ($search) {
                              $sub->where('serial_number', 'like', "%{$search}%")
                                  ->orWhere('name', 'like', "%{$search}%");
                          });
                      });
                });
            }

            $customerServices = $csQuery->latest('activated_at')->latest('created_at')->get();

            foreach ($customerServices as $cs) {
                $serviceName = $cs->serviceProfile?->name ?? ($cs->service?->name ?? 'Layanan Internet');
                $serviceType = strtoupper($cs->serviceProfile?->service_type ?? ($cs->service?->type ?? 'PPPOE'));
                $isActive = in_array($cs->status, ['active', 'completed']);

                $items->push((object) [
                    'id' => 'cs_' . $cs->id,
                    'raw_id' => $cs->id,
                    'source' => 'customer_service',
                    'job_type' => 'installation',
                    'type_badge' => 'Instalasi ' . $serviceType,
                    'service_type' => $serviceType,
                    'title' => $cs->customer?->name ?? 'Pelanggan #' . $cs->customer_id,
                    'subject' => $serviceName,
                    'description' => null,
                    'priority' => 'normal',
                    'category' => 'installation',
                    'code' => $cs->customer?->code ?? '-',
                    'phone' => $cs->customer?->phone ?? '-',
                    'address' => $cs->customer?->address ?? 'Alamat tidak tersedia',
                    'username' => $cs->username,
                    'package_name' => $serviceName,
                    'onu_sn' => $cs->onu?->serial_number ?? null,
                    'onu_name' => $cs->onu?->name ?? null,
                    'date' => $cs->activated_at ?? $cs->created_at,
                    'status' => $cs->status,
                    'status_label' => $isActive ? 'Selesai / Aktif' : 'Menunggu / Proses',
                    'is_completed' => $isActive,
                    'customer_id' => $cs->customer_id,
                    'reseller_name' => $cs->customer?->reseller?->name ?? null,
                    'reseller_id' => $cs->customer?->reseller_id ?? null,
                    'photos' => null,
                    'latitude' => $cs->customer?->latitude,
                    'longitude' => $cs->customer?->longitude,
                    'survey_id' => null,
                    'ticket_id' => null,
                    'maint_id' => null,
                    'sla_due_at' => null,
                    'sla_started_at' => null,
                    'sla_status' => 'normal',
                    'resolution_notes' => null,
                ]);
            }

            // 1b. Fetch CRM Work Order Installations (strictly assigned_to or technician_id)
            $instQuery = Installation::withoutGlobalScopes()
                ->with([
                    'customer' => fn ($q) => $q->withoutGlobalScopes()->with('reseller'),
                    'survey.prospect',
                    'onu' => fn ($q) => $q->withoutGlobalScopes(),
                ]);

            $hasInstTechIds = \Illuminate\Support\Facades\Schema::hasColumn('installations', 'technician_ids');
            if (!$isAllScope) {
                $instQuery->where(function ($q) use ($userId, $hasInstTechIds) {
                    $q->where('technician_id', $userId)
                      ->orWhere('assigned_to', $userId);
                    if ($hasInstTechIds) {
                        $q->orWhere(fn ($sub) => $this->applyTechnicianIdsScope($sub, $userId, 'technician_ids'));
                    }
                });
            }

            if ($this->activeTab === 'active') {
                $instQuery->whereIn('status', ['pending', 'scheduled', 'in_progress']);
            } else {
                $instQuery->whereIn('status', ['completed', 'cancelled']);
            }

            if ($search) {
                $instQuery->where(function ($q) use ($search) {
                    $q->where('customer_name', 'like', "%{$search}%")
                      ->orWhere('onu_serial_number', 'like', "%{$search}%")
                      ->orWhereHas('customer', function ($cq) use ($search) {
                          $cq->withoutGlobalScopes()->where(function ($sub) use ($search) {
                              $sub->where('name', 'like', "%{$search}%")
                                  ->orWhere('phone', 'like', "%{$search}%")
                                  ->orWhere('address', 'like', "%{$search}%");
                          });
                      });
                });
            }

            $installations = $instQuery->latest('scheduled_at')->latest('created_at')->get();
            $handledTicketIds = $installations->pluck('ticket_id')->filter()->toArray();
            $handledInstIds = $installations->pluck('id')->toArray();

            foreach ($installations as $inst) {
                $isCompleted = in_array($inst->status, ['completed']);
                $custName = !empty($inst->customer_name) ? $inst->customer_name : ($inst->customer?->name ?? ($inst->survey?->prospect?->name ?? 'Pelanggan #' . $inst->customer_id));
                $custPhone = $inst->customer_phone ?: ($inst->customer?->phone ?? ($inst->survey?->prospect?->phone ?? '-'));
                $custAddr = $inst->installation_address ?: ($inst->customer?->address ?? ($inst->survey?->prospect?->address ?? 'Alamat tidak tersedia'));
                $pkgName = $inst->package_name ?: ($inst->package?->name ?: 'Instalasi Pasang Baru');
                $lat = $inst->latitude ?: ($inst->customer?->latitude ?? $inst->survey?->latitude);
                $lng = $inst->longitude ?: ($inst->customer?->longitude ?? $inst->survey?->longitude);

                $items->push((object) [
                    'id' => 'inst_' . $inst->id,
                    'raw_id' => $inst->id,
                    'source' => 'installation',
                    'job_type' => 'installation',
                    'type_badge' => 'Instalasi WO',
                    'service_type' => 'INSTALASI',
                    'title' => $custName,
                    'subject' => 'Instalasi Pasang Baru',
                    'description' => $inst->notes,
                    'priority' => $inst->priority ?? 'normal',
                    'category' => 'installation',
                    'code' => $inst->customer?->code ?? ('WO-' . $inst->id),
                    'phone' => $custPhone,
                    'address' => $custAddr,
                    'username' => null,
                    'package_name' => $pkgName,
                    'onu_sn' => $inst->onu_serial_number ?? ($inst->onu?->serial_number ?? null),
                    'onu_name' => $inst->onu?->name ?? null,
                    'date' => $inst->scheduled_at ?? $inst->created_at,
                    'status' => $inst->status,
                    'status_label' => $isCompleted ? 'Selesai' : (in_array($inst->status, ['in_progress']) ? 'Dalam Pengerjaan' : 'Dijadwalkan'),
                    'is_completed' => $isCompleted,
                    'customer_id' => $inst->customer_id,
                    'reseller_name' => $inst->customer?->reseller?->name ?? null,
                    'reseller_id' => $inst->customer?->reseller_id ?? null,
                    'photos' => null,
                    'latitude' => $lat,
                    'longitude' => $lng,
                    'survey_id' => null,
                    'ticket_id' => $inst->ticket_id ?? null,
                    'sla_due_at' => $inst->sla_due_at,
                    'sla_started_at' => $inst->sla_started_at ?: ($inst->scheduled_at ?: $inst->created_at),
                    'sla_status' => $inst->sla_status ?? 'normal',
                ]);
            }
        }

        // 2. Fetch Support Tickets (strictly assigned to this technician)
        if ($this->jobType === 'all' || $this->jobType === 'ticket') {
            $ticketQuery = Ticket::withoutGlobalScopes()
                ->with([
                    'customer' => fn ($q) => $q->withoutGlobalScopes()->with('reseller'),
                    'reseller' => fn ($q) => $q->withoutGlobalScopes(),
                    'assignedTo',
                ]);

            $hasTicketTechIds = \Illuminate\Support\Facades\Schema::hasColumn('tickets', 'technician_ids');
            if (!$isAllScope) {
                $ticketQuery->where(function ($q) use ($userId, $hasTicketTechIds) {
                    $q->where('assigned_to', $userId);
                    if ($hasTicketTechIds) {
                        $q->orWhere(fn ($sub) => $this->applyTechnicianIdsScope($sub, $userId, 'technician_ids'));
                    }
                });
            }

            $handledInstIds = $handledInstIds ?? [];
            if (!empty($handledTicketIds)) {
                $ticketQuery->whereNotIn('id', $handledTicketIds);
            }
            if (\Illuminate\Support\Facades\Schema::hasColumn('tickets', 'installation_id')) {
                $ticketQuery->where(function ($q) use ($handledInstIds) {
                    $q->whereNull('installation_id');
                    if (!empty($handledInstIds)) {
                        $q->orWhere(function ($sub) use ($handledInstIds) {
                            $sub->whereNotIn('installation_id', $handledInstIds)
                                ->whereNotIn('category', ['installation', 'psb']);
                        });
                    }
                });
            }

            if ($this->activeTab === 'active') {
                $ticketQuery->whereIn('status', ['open', 'in_progress', 'pending_customer']);
            } else {
                $ticketQuery->whereIn('status', ['resolved', 'closed']);
            }

            if ($search) {
                $ticketQuery->where(function ($q) use ($search) {
                    $q->where('title', 'like', "%{$search}%")
                      ->orWhere('description', 'like', "%{$search}%")
                      ->orWhere('category', 'like', "%{$search}%")
                      ->orWhere('id', $search)
                      ->orWhereHas('customer', function ($cq) use ($search) {
                          $cq->withoutGlobalScopes()->where(function ($sub) use ($search) {
                              $sub->where('name', 'like', "%{$search}%")
                                  ->orWhere('phone', 'like', "%{$search}%")
                                  ->orWhere('address', 'like', "%{$search}%")
                                  ->orWhere('code', 'like', "%{$search}%");
                          });
                      });
                });
            }

            $tickets = $ticketQuery->latest('created_at')->get();

            foreach ($tickets as $ticket) {
                if (!empty($ticket->installation_id) && in_array($ticket->installation_id, $handledInstIds)) {
                    continue;
                }

                $isResolved = in_array($ticket->status, ['resolved', 'closed']);
                $code = !empty($ticket->uuid) ? ('TKT-' . strtoupper(substr(str_replace('-', '', $ticket->uuid), 0, 6))) : ('TKT-' . $ticket->id);

                $payload = method_exists($ticket, 'getNotificationPayload') ? $ticket->getNotificationPayload() : [];
                $custName = $payload['customer_name'] ?? ($ticket->customer?->name ?? 'Pelanggan #' . ($ticket->customer_id ?? '-'));
                $custPhone = $payload['customer_phone'] ?? ($ticket->customer?->phone ?? '-');
                $custAddr = $payload['address'] ?? ($ticket->customer?->address ?? 'Alamat tidak tersedia');
                $lat = $payload['latitude'] ?? $ticket->customer?->latitude;
                $lng = $payload['longitude'] ?? $ticket->customer?->longitude;

                $items->push((object) [
                    'id' => 'ticket_' . $ticket->id,
                    'raw_id' => $ticket->id,
                    'source' => 'ticket',
                    'job_type' => 'ticket',
                    'type_badge' => 'Tiket ' . strtoupper($ticket->category ?? 'Gangguan'),
                    'service_type' => 'TIKET',
                    'title' => $custName,
                    'subject' => $ticket->title,
                    'description' => $ticket->description,
                    'priority' => $ticket->priority ?? 'medium',
                    'category' => $ticket->category ?? 'gangguan',
                    'code' => $code,
                    'phone' => $custPhone,
                    'address' => $custAddr,
                    'username' => null,
                    'package_name' => $ticket->title,
                    'onu_sn' => null,
                    'onu_name' => null,
                    'date' => $ticket->created_at,
                    'status' => $ticket->status,
                    'assigned_to' => $ticket->assigned_to,
                    'status_label' => $isResolved ? 'Selesai' : (in_array($ticket->status, ['in_progress']) ? 'Dalam Pengerjaan' : 'Tiket Aktif'),
                    'is_completed' => $isResolved,
                    'resolution_notes' => $ticket->resolution_notes ?? null,
                    'photos' => $ticket->photos ?? null,
                    'customer_id' => $ticket->customer_id,
                    'reseller_name' => $ticket->reseller?->name ?? $ticket->customer?->reseller?->name ?? null,
                    'reseller_id' => $ticket->reseller_id ?? $ticket->customer?->reseller_id ?? null,
                    'latitude' => $lat,
                    'longitude' => $lng,
                    'survey_id' => null,
                    'ticket_id' => $ticket->id,
                    'maint_id' => null,
                    'sla_due_at' => $ticket->sla_due_at,
                    'sla_started_at' => $ticket->sla_started_at ?: $ticket->created_at,
                    'sla_status' => $ticket->sla_status ?? 'normal',
                ]);
            }
        }

        // 2b. Fetch Network Maintenance Schedules (support_maintenances assigned to this technician)
        if (($this->jobType === 'all' || $this->jobType === 'maintenance') && Schema::hasTable('support_maintenances')) {
            $maintQuery = DB::table('support_maintenances');

            if (!$isAllScope) {
                $maintQuery->where('assigned_to', $userId);
            }

            // Cegah duplikasi tugas: Work Order Maintenance yang dibuat otomatis dari tiket aduan pelanggan
            // sudah direpresentasikan secara utuh oleh kartu Tiket di atas.
            if (Schema::hasColumn('support_maintenances', 'ticket_id')) {
                $maintQuery->whereNull('ticket_id');
            }
            if (Schema::hasColumn('support_maintenances', 'source')) {
                $maintQuery->where(function ($q) {
                    $q->whereNull('source')->orWhere('source', '!=', 'ticket');
                });
            }

            if ($this->activeTab === 'active') {
                $maintQuery->whereIn('status', ['scheduled', 'in_progress']);
            } else {
                $maintQuery->whereIn('status', ['completed', 'cancelled']);
            }

            if ($search) {
                $maintQuery->where(function ($q) use ($search) {
                    $q->where('title', 'like', "%{$search}%")
                      ->orWhere('device_name', 'like', "%{$search}%")
                      ->orWhere('location_name', 'like', "%{$search}%")
                      ->orWhere('notes', 'like', "%{$search}%");
                });
            }

            $maintenances = $maintQuery->orderByDesc('scheduled_date')->orderByDesc('id')->get();

            foreach ($maintenances as $mt) {
                $isCompleted = in_array($mt->status, ['completed', 'cancelled']);
                $schedStr = trim(($mt->scheduled_date ?? '') . ' ' . ($mt->scheduled_time ?? '09:00'));

                $items->push((object) [
                    'id' => 'maint_' . $mt->id,
                    'raw_id' => $mt->id,
                    'source' => 'maintenance',
                    'job_type' => 'maintenance',
                    'type_badge' => 'Maintenance ' . strtoupper($mt->type ?? 'Preventive'),
                    'service_type' => 'MAINTENANCE',
                    'title' => $mt->device_name ?: ('Perangkat ' . strtoupper($mt->device_type ?? 'Jaringan')),
                    'subject' => $mt->title,
                    'description' => $mt->notes,
                    'priority' => $mt->priority ?? 'medium',
                    'category' => $mt->type ?? 'preventive',
                    'code' => 'MT-' . $mt->id,
                    'phone' => '-',
                    'address' => $mt->location_name ?: 'Lokasi Infrastruktur Jaringan',
                    'username' => null,
                    'package_name' => $mt->device_name,
                    'onu_sn' => null,
                    'onu_name' => null,
                    'date' => $schedStr ?: $mt->created_at,
                    'status' => $mt->status,
                    'status_label' => $mt->status === 'completed' ? 'Selesai' : ($mt->status === 'in_progress' ? 'Sedang Dikerjakan' : ($mt->status === 'cancelled' ? 'Dibatalkan' : 'Dijadwalkan')),
                    'is_completed' => $isCompleted,
                    'resolution_notes' => $mt->resolution_notes ?? null,
                    'latitude' => null,
                    'longitude' => null,
                    'survey_id' => null,
                    'ticket_id' => null,
                    'maint_id' => $mt->id,
                    'sla_due_at' => null,
                    'sla_started_at' => null,
                    'sla_status' => 'normal',
                    'customer_id' => null,
                    'reseller_name' => null,
                    'reseller_id' => null,
                    'photos' => null,
                ]);
            }
        }

        // 3. Fetch Surveys (strictly assigned to this technician)
        if ($this->jobType === 'all' || $this->jobType === 'survey') {
            $surveyQuery = Survey::withoutGlobalScopes()
                ->with(['prospect', 'odp']);

            if (!$isAllScope) {
                $surveyQuery->where('assigned_to', $userId);
            }

            if ($this->activeTab === 'active') {
                $surveyQuery->whereIn('status', ['scheduled', 'in_progress', 'pending']);
            } else {
                $surveyQuery->whereIn('status', ['completed', 'activated']);
            }

            if ($search) {
                $surveyQuery->whereHas('prospect', function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('phone', 'like', "%{$search}%")
                      ->orWhere('address', 'like', "%{$search}%");
                });
            }

            $surveys = $surveyQuery->latest('scheduled_at')->latest('created_at')->get();

            foreach ($surveys as $survey) {
                $isCompleted = in_array($survey->status, ['completed', 'activated']);

                $items->push((object) [
                    'id' => 'survey_' . $survey->id,
                    'raw_id' => $survey->id,
                    'source' => 'survey',
                    'job_type' => 'survey',
                    'type_badge' => 'Survey Lapangan',
                    'service_type' => 'SURVEY',
                    'title' => $survey->prospect?->name ?? 'Calon Pelanggan',
                    'subject' => 'Survey Jalur & ODP',
                    'description' => $survey->notes,
                    'priority' => 'normal',
                    'category' => 'survey',
                    'code' => $survey->odp ? 'ODP: ' . $survey->odp->name : '-',
                    'phone' => $survey->prospect?->phone ?? '-',
                    'address' => $survey->prospect?->address ?? 'Alamat tidak tersedia',
                    'username' => null,
                    'package_name' => $survey->odp ? 'ODP: ' . $survey->odp->name : 'Survey Jalur',
                    'onu_sn' => null,
                    'onu_name' => null,
                    'date' => $survey->scheduled_at ?? $survey->created_at,
                    'status' => $survey->status,
                    'status_label' => $isCompleted ? 'Survey Selesai' : 'Dijadwalkan',
                    'is_completed' => $isCompleted,
                    'latitude' => $survey->prospect?->latitude ?? $survey->latitude,
                    'longitude' => $survey->prospect?->longitude ?? $survey->longitude,
                    'survey_id' => $survey->id,
                    'ticket_id' => null,
                    'maint_id' => null,
                    'sla_due_at' => null,
                    'sla_started_at' => null,
                    'sla_status' => 'normal',
                    'customer_id' => null,
                    'reseller_name' => null,
                    'reseller_id' => null,
                    'photos' => null,
                    'resolution_notes' => null,
                ]);
            }
        }

        return $items->sortByDesc(function ($item) {
            if (empty($item->date)) {
                return 0;
            }
            try {
                return \Carbon\Carbon::parse($item->date)->timestamp;
            } catch (\Throwable) {
                return 0;
            }
        });
    }

    public function getStatsProperty()
    {
        $userId = Auth::id();
        $isAdmin = $this->isAdminOversight();
        $isAllScope = ($this->scope === 'all' && $isAdmin);

        // Active & History CS
        $activeCs = CustomerService::withoutGlobalScopes()
            ->when(!$isAllScope, fn ($q) => $q->where('created_by', $userId))
            ->whereIn('status', ['pending', 'provisioning', 'in_progress'])
            ->count();

        $historyCs = CustomerService::withoutGlobalScopes()
            ->when(!$isAllScope, fn ($q) => $q->where('created_by', $userId))
            ->whereIn('status', ['active', 'completed'])
            ->whereNotNull('activated_at')
            ->where('activated_at', '>=', now()->subDays(30))
            ->count();

        $hasInstTechIds = \Illuminate\Support\Facades\Schema::hasColumn('installations', 'technician_ids');
        $hasTicketTechIds = \Illuminate\Support\Facades\Schema::hasColumn('tickets', 'technician_ids');

        // Active & History Installations (CRM)
        $activeInst = Installation::withoutGlobalScopes()
            ->when(!$isAllScope, function ($q) use ($userId, $hasInstTechIds) {
                $q->where(function ($sub) use ($userId, $hasInstTechIds) {
                    $sub->where('technician_id', $userId)->orWhere('assigned_to', $userId);
                    if ($hasInstTechIds) {
                        $sub->orWhere(fn ($jsonQ) => $this->applyTechnicianIdsScope($jsonQ, $userId, 'technician_ids'));
                    }
                });
            })
            ->whereIn('status', ['pending', 'scheduled', 'in_progress'])
            ->count();

        $historyInst = Installation::withoutGlobalScopes()
            ->when(!$isAllScope, function ($q) use ($userId, $hasInstTechIds) {
                $q->where(function ($sub) use ($userId, $hasInstTechIds) {
                    $sub->where('technician_id', $userId)->orWhere('assigned_to', $userId);
                    if ($hasInstTechIds) {
                        $sub->orWhere(fn ($jsonQ) => $this->applyTechnicianIdsScope($jsonQ, $userId, 'technician_ids'));
                    }
                });
            })
            ->whereIn('status', ['completed', 'cancelled'])
            ->count();

        // Active & History Surveys
        $activeSurveys = Survey::withoutGlobalScopes()
            ->when(!$isAllScope, fn ($q) => $q->where('assigned_to', $userId))
            ->whereIn('status', ['scheduled', 'in_progress', 'pending'])
            ->count();

        $historySurveys = Survey::withoutGlobalScopes()
            ->when(!$isAllScope, fn ($q) => $q->where('assigned_to', $userId))
            ->whereIn('status', ['completed', 'activated'])
            ->count();

        // Active & History Tickets (exclude tickets already represented by an Installation SPK)
        $hasTicketInstId = Schema::hasColumn('tickets', 'installation_id');
        $activeTickets = Ticket::withoutGlobalScopes()
            ->when($hasTicketInstId, fn ($q) => $q->whereNull('installation_id'))
            ->when(!$isAllScope, function ($q) use ($userId, $hasTicketTechIds) {
                $q->where(function ($sub) use ($userId, $hasTicketTechIds) {
                    $sub->where('assigned_to', $userId);
                    if ($hasTicketTechIds) {
                        $sub->orWhere(fn ($jsonQ) => $this->applyTechnicianIdsScope($jsonQ, $userId, 'technician_ids'));
                    }
                });
            })
            ->whereIn('status', ['open', 'in_progress', 'pending_customer'])
            ->count();

        $historyTickets = Ticket::withoutGlobalScopes()
            ->when($hasTicketInstId, fn ($q) => $q->whereNull('installation_id'))
            ->when(!$isAllScope, function ($q) use ($userId, $hasTicketTechIds) {
                $q->where(function ($sub) use ($userId, $hasTicketTechIds) {
                    $sub->where('assigned_to', $userId);
                    if ($hasTicketTechIds) {
                        $sub->orWhere(fn ($jsonQ) => $this->applyTechnicianIdsScope($jsonQ, $userId, 'technician_ids'));
                    }
                });
            })
            ->whereIn('status', ['resolved', 'closed'])
            ->count();

        // Active & History Network Maintenances (exclude ticket-generated maintenance to prevent double-counting)
        $activeMaint = 0;
        $historyMaint = 0;
        if (Schema::hasTable('support_maintenances')) {
            $baseMaintQuery = DB::table('support_maintenances')
                ->when(!$isAllScope, fn ($q) => $q->where('assigned_to', $userId));

            if (Schema::hasColumn('support_maintenances', 'ticket_id')) {
                $baseMaintQuery->whereNull('ticket_id');
            }
            if (Schema::hasColumn('support_maintenances', 'source')) {
                $baseMaintQuery->where(function ($q) {
                    $q->whereNull('source')->orWhere('source', '!=', 'ticket');
                });
            }

            $activeMaint = (clone $baseMaintQuery)
                ->whereIn('status', ['scheduled', 'in_progress'])
                ->count();

            $historyMaint = (clone $baseMaintQuery)
                ->whereIn('status', ['completed', 'cancelled'])
                ->count();
        }

        $activeInstallations = $activeCs + $activeInst;
        $historyInstallations = $historyCs + $historyInst;

        return [
            'active' => $activeCs + $activeInst + $activeSurveys + $activeTickets + $activeMaint,
            'history' => $historyCs + $historyInst + $historySurveys + $historyTickets + $historyMaint,
            'active_installations' => $activeInstallations,
            'history_installations' => $historyInstallations,
            'active_tickets' => $activeTickets,
            'history_tickets' => $historyTickets,
            'active_surveys' => $activeSurveys,
            'history_surveys' => $historySurveys,
            'active_maintenances' => $activeMaint,
            'history_maintenances' => $historyMaint,
            'total_installations' => $activeInstallations + $historyInstallations,
            'total_surveys' => $activeSurveys + $historySurveys,
            'total_tickets' => $activeTickets + $historyTickets,
            'total_maintenances' => $activeMaint + $historyMaint,
        ];
    }

    public function render()
    {
        $allJobs = $this->jobs;
        $page = $this->getPage();
        $perPage = 10;

        $paginatedJobs = new LengthAwarePaginator(
            $allJobs->forPage($page, $perPage),
            $allJobs->count(),
            $perPage,
            $page,
            ['path' => request()->url(), 'query' => request()->query()]
        );

        $stats = $this->stats;
        $odps = Odp::withoutGlobalScopes()->get();
        $availableMaterials = Schema::hasTable('support_maintenance_materials')
            ? DB::table('support_maintenance_materials')->where('stock', '>', 0)->orderBy('name')->get()
            : collect();

        return view('livewire.isp.technician.my-jobs.index', [
            'jobs' => $paginatedJobs,
            'stats' => $stats,
            'odps' => $odps,
            'isAdmin' => $this->isAdminOversight(),
            'availableMaterials' => $availableMaterials,
            'activeTab' => $this->activeTab,
            'scope' => $this->scope,
            'jobType' => $this->jobType,
            'search' => $this->search,
        ]);
    }
}
