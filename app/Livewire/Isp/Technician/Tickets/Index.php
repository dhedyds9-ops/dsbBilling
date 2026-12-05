<?php

namespace App\Livewire\Isp\Technician\Tickets;

use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use App\Models\Support\Ticket;
use Livewire\WithPagination;
use Livewire\WithFileUploads;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use App\Models\Inventory\InventoryCustody;
use Src\Domain\Support\Events\TicketResolvedEvent;

#[Layout('layouts.technician-app')]
class Index extends Component
{
    use WithPagination, WithFileUploads;

    #[Url]
    public string $activeTab = 'open'; // open, resolved

    #[Url]
    public string $scope = 'my'; // 'my' (Tiket Saya), 'all' (Semua Tiket - khusus admin)

    #[Url]
    public string $search = '';

    public bool $showResolveModal = false;
    public bool $showEditResolutionModal = false;
    public bool $showProgressModal = false;

    public ?int $selectedTicketId = null;
    public ?string $selectedTicketCode = null;
    public ?string $selectedTicketTitle = null;
    public ?string $selectedTicketCustomer = null;
    public ?int $selectedTicketCustomerId = null;
    public string $resolution_notes = '';
    public string $edit_resolution_status = 'resolved';

    // Upload Foto Bukti Lapangan
    public $upload_photos = [];

    // Bukti Pekerjaan Lanjutan (Redaman OPM, Tanda Tangan, SOP & Material)
    public string $optical_power = '';
    public string $digital_signature = '';
    public array $checklists = [
        'odp_checked' => true,
        'cable_installed' => true,
        'onu_online' => true,
        'speedtest_ok' => true,
        'customer_informed' => true,
    ];
    public ?int $material_id = null;
    public int $material_qty = 0;

    // Edit Progress Lapangan Sebelum Selesai
    public ?int $progressTicketId = null;
    public string $progress_status = 'in_progress';
    public string $progress_notes = '';
    public string $progress_category = '';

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

        // Predikat murni tanpa efek samping. Klaim tiket dilakukan lewat aksi eksplisit claimTicket().
        return (int) $ticket->assigned_to === (int) Auth::id();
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

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function switchTab($tab): void
    {
        $this->activeTab = in_array($tab, ['open', 'resolved'], true) ? $tab : 'open';
        $this->resetPage();
    }

    public function setScope(string $scope): void
    {
        $this->scope = in_array($scope, ['my', 'all'], true) ? $scope : 'my';
        $this->resetPage();
    }

    public function startTicket(int $id): void
    {
        $ticket = Ticket::withoutGlobalScopes()->findOrFail($id);

        if (!$this->canOperateTicket($ticket)) {
            abort(403, 'Tiket ini tidak ditugaskan kepada Anda.');
        }

        if ($ticket->status === 'open') {
            $ticket->update(['status' => 'in_progress']);
            session()->flash('success', 'Status tiket diperbarui menjadi Sedang Diproses.');
        }
    }

    public function updateCustomerCoordinates(int $customerId, $latitude, $longitude): void
    {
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
    }

    public function openProgressModal(int $id): void
    {
        $ticket = Ticket::withoutGlobalScopes()
            ->with(['customer' => fn ($q) => $q->withoutGlobalScopes()])
            ->findOrFail($id);

        if (!$this->canOperateTicket($ticket)) {
            abort(403, 'Tiket ini tidak ditugaskan kepada Anda.');
        }

        $this->progressTicketId = $ticket->id;
        $this->selectedTicketCode = !empty($ticket->uuid)
            ? ('TKT-' . strtoupper(substr(str_replace('-', '', $ticket->uuid), 0, 6)))
            : ('#' . $ticket->id);
        $this->selectedTicketTitle = $ticket->title;
        $this->selectedTicketCustomer = $ticket->customer?->name ?? 'Pelanggan #' . ($ticket->customer_id ?? '-');
        $this->selectedTicketCustomerId = $ticket->customer_id;
        $this->progress_status = $ticket->status ?? 'in_progress';
        $this->progress_notes = (string) ($ticket->description ?? '');
        $this->progress_category = (string) ($ticket->category ?? '');
        $this->upload_photos = [];
        $this->showProgressModal = true;
    }

    public function saveProgress(): void
    {
        if (!$this->progressTicketId) return;

        $ticket = Ticket::withoutGlobalScopes()->findOrFail($this->progressTicketId);
        if (!$this->canOperateTicket($ticket)) {
            abort(403, 'Tiket ini tidak ditugaskan kepada Anda.');
        }

        $payload = [
            'status' => in_array($this->progress_status, ['open', 'in_progress', 'pending_customer', 'pending_material']) ? $this->progress_status : 'in_progress',
            'description' => trim($this->progress_notes) !== '' ? trim($this->progress_notes) : $ticket->description,
            'category' => trim($this->progress_category) !== '' ? trim($this->progress_category) : $ticket->category,
        ];

        // Upload dan simpan foto bukti jika teknisi mengunggah saat update progress
        $photos = is_array($ticket->photos) ? $ticket->photos : [];
        if (!empty($this->upload_photos)) {
            $this->validate([
                'upload_photos.*' => 'image|mimes:jpeg,png,jpg,webp|max:5120',
            ], [
                'upload_photos.*.image' => 'File bukti harus berupa gambar valid.',
                'upload_photos.*.mimes' => 'Format file bukti hanya boleh JPEG, PNG, JPG, atau WEBP.',
                'upload_photos.*.max' => 'Ukuran file bukti maksimal 5 MB per foto.',
            ]);

            $photosToProcess = is_array($this->upload_photos) ? $this->upload_photos : [$this->upload_photos];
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
            $this->upload_photos = [];
        }
        if (Schema::hasColumn('tickets', 'photos')) {
            $payload['photos'] = $photos;
        }
        if (Schema::hasColumn('tickets', 'optical_power') && !empty(trim($this->optical_power))) {
            $payload['optical_power'] = trim($this->optical_power);
        }
        if (Schema::hasColumn('tickets', 'digital_signature') && !empty($this->digital_signature)) {
            $payload['digital_signature'] = $this->digital_signature;
        }
        if (Schema::hasColumn('tickets', 'checklists')) {
            $payload['checklists'] = $this->checklists;
        }

        // Catat penggunaan material dari bagasi teknisi (Enterprise Inventory Custody)
        if ($this->material_id && $this->material_qty > 0) {
            try {
                $custody = InventoryCustody::where('id', $this->material_id)
                    ->where('holder_id', Auth::id())
                    ->first();

                if ($custody) {
                    $stockService = app(\App\Services\Inventory\StockMutationService::class);
                    $stockService->recordTicketMaterialUsage(
                        ticketId: $ticket->id,
                        technicianId: Auth::id(),
                        custodyId: $custody->id,
                        quantity: (float) $this->material_qty,
                        notes: 'Material perbaikan tiket #' . $ticket->id
                    );
                } elseif (Schema::hasTable('support_maintenance_materials')) {
                    $mat = DB::table('support_maintenance_materials')->where('id', $this->material_id)->first();
                    if ($mat) {
                        DB::table('support_maintenance_materials')->where('id', $mat->id)->decrement('stock', $this->material_qty);
                        DB::table('support_maintenance_usages')->insert([
                            'ticket_id' => $ticket->id,
                            'material_id' => $mat->id,
                            'material_name' => $mat->name,
                            'quantity' => $this->material_qty,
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
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('[Tickets] Gagal catat pemakaian material perbaikan: ' . $e->getMessage());
            }
        }

        $ticket->update($payload);

        $code = $this->selectedTicketCode ?? ('#' . $ticket->id);
        $this->showProgressModal = false;
        $this->progressTicketId = null;
        session()->flash('success', "Progress pekerjaan tiket {$code} berhasil diperbarui.");
    }

    public function openResolveModal(int $id): void
    {
        $ticket = Ticket::withoutGlobalScopes()
            ->with(['customer' => fn ($q) => $q->withoutGlobalScopes()])
            ->findOrFail($id);

        if (!$this->canOperateTicket($ticket)) {
            abort(403, 'Tiket ini tidak ditugaskan kepada Anda.');
        }

        $this->selectedTicketId = $ticket->id;
        $this->selectedTicketCode = !empty($ticket->uuid)
            ? ('TKT-' . strtoupper(substr(str_replace('-', '', $ticket->uuid), 0, 6)))
            : ('#' . $ticket->id);
        $this->selectedTicketTitle = $ticket->title;
        $this->selectedTicketCustomer = $ticket->customer?->name ?? 'Pelanggan #' . ($ticket->customer_id ?? '-');
        $this->selectedTicketCustomerId = $ticket->customer_id;
        $this->resolution_notes = (string) ($ticket->resolution_notes ?? '');
        $this->optical_power = (string) ($ticket->optical_power ?? '');
        $this->digital_signature = (string) ($ticket->digital_signature ?? '');
        $this->checklists = is_array($ticket->checklists) && !empty($ticket->checklists) ? $ticket->checklists : [
            'odp_checked' => true,
            'cable_installed' => true,
            'onu_online' => true,
            'speedtest_ok' => true,
            'customer_informed' => true,
        ];
        $this->material_id = null;
        $this->material_qty = 0;
        $this->upload_photos = [];
        $this->showResolveModal = true;
    }

    public function removePhoto(int $index): void
    {
        if (is_array($this->upload_photos) && isset($this->upload_photos[$index])) {
            unset($this->upload_photos[$index]);
            $this->upload_photos = array_values($this->upload_photos);
        }
    }

    public function updatedUploadPhotos(): void
    {
        if (!is_array($this->upload_photos)) {
            $this->upload_photos = $this->upload_photos ? [$this->upload_photos] : [];
        }

        $this->validate([
            'upload_photos.*' => 'image|mimes:jpeg,png,jpg,webp|max:5120',
        ], [
            'upload_photos.*.image' => 'File bukti harus berupa gambar valid.',
            'upload_photos.*.mimes' => 'Format file bukti hanya boleh JPEG, PNG, JPG, atau WEBP.',
            'upload_photos.*.max' => 'Ukuran file bukti maksimal 5 MB per foto.',
        ]);
    }

    public function confirmResolve(): void
    {
        if (!$this->selectedTicketId) {
            return;
        }

        $ticket = Ticket::withoutGlobalScopes()->findOrFail($this->selectedTicketId);

        if (!$this->canOperateTicket($ticket)) {
            abort(403, 'Tiket ini tidak ditugaskan kepada Anda.');
        }

        $note = trim($this->resolution_notes) !== ''
            ? trim($this->resolution_notes)
            : 'Diselesaikan oleh teknisi melalui portal gangguan';

        $payload = [
            'status' => 'resolved',
            'resolved_at' => now(),
        ];
        if (Schema::hasColumn('tickets', 'resolution_notes')) {
            $payload['resolution_notes'] = $note;
        }

        // Upload dan simpan foto bukti pekerjaan jika ada
        $photos = is_array($ticket->photos) ? $ticket->photos : [];
        if (!empty($this->upload_photos)) {
            $this->validate([
                'upload_photos.*' => 'image|mimes:jpeg,png,jpg,webp|max:5120',
            ], [
                'upload_photos.*.image' => 'File bukti harus berupa gambar valid.',
                'upload_photos.*.mimes' => 'Format file bukti hanya boleh JPEG, PNG, JPG, atau WEBP.',
                'upload_photos.*.max' => 'Ukuran file bukti maksimal 5 MB per foto.',
            ]);

            $photosToProcess = is_array($this->upload_photos) ? $this->upload_photos : [$this->upload_photos];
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
        if (Schema::hasColumn('tickets', 'optical_power') && !empty(trim($this->optical_power))) {
            $payload['optical_power'] = trim($this->optical_power);
        }
        if (Schema::hasColumn('tickets', 'digital_signature') && !empty($this->digital_signature)) {
            $payload['digital_signature'] = $this->digital_signature;
        }
        if (Schema::hasColumn('tickets', 'checklists')) {
            $payload['checklists'] = $this->checklists;
        }

        // Catat penggunaan material dari bagasi teknisi (Enterprise Inventory Custody)
        if ($this->material_id && $this->material_qty > 0) {
            try {
                $custody = InventoryCustody::where('id', $this->material_id)
                    ->where('holder_id', Auth::id())
                    ->first();

                if ($custody) {
                    $stockService = app(\App\Services\Inventory\StockMutationService::class);
                    $stockService->recordTicketMaterialUsage(
                        ticketId: $ticket->id,
                        technicianId: Auth::id(),
                        custodyId: $custody->id,
                        quantity: (float) $this->material_qty,
                        notes: 'Material perbaikan tiket #' . $ticket->id
                    );
                } elseif (Schema::hasTable('support_maintenance_materials')) {
                    $mat = DB::table('support_maintenance_materials')->where('id', $this->material_id)->first();
                    if ($mat) {
                        DB::table('support_maintenance_materials')->where('id', $mat->id)->decrement('stock', $this->material_qty);
                        DB::table('support_maintenance_usages')->insert([
                            'ticket_id' => $ticket->id,
                            'material_id' => $mat->id,
                            'material_name' => $mat->name,
                            'quantity' => $this->material_qty,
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
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('[Tickets] Gagal catat pemakaian material perbaikan: ' . $e->getMessage());
            }
        }

        $ticket->update($payload);

        Event::dispatch(
            TicketResolvedEvent::create(
                (string) $ticket->id,
                (string) Auth::id(),
                $note
            )
        );

        $code = $this->selectedTicketCode ?? ('#' . $ticket->id);
        $this->showResolveModal = false;
        $this->selectedTicketId = null;
        $this->resolution_notes = '';
        $this->upload_photos = [];

        session()->flash('success', "Tiket {$code} berhasil diselesaikan.");
    }

    public function openEditResolutionModal(int $id): void
    {
        $ticket = Ticket::withoutGlobalScopes()
            ->with(['customer' => fn ($q) => $q->withoutGlobalScopes()])
            ->findOrFail($id);

        if (!$this->canOperateTicket($ticket)) {
            abort(403, 'Tiket ini tidak ditugaskan kepada Anda.');
        }

        if ($ticket->status === 'closed') {
            session()->flash('error', 'Tiket sudah ditutup permanen (Closed) oleh Admin dan tidak dapat diubah kembali.');
            return;
        }

        $this->selectedTicketId = $ticket->id;
        $this->selectedTicketCode = !empty($ticket->uuid)
            ? ('TKT-' . strtoupper(substr(str_replace('-', '', $ticket->uuid), 0, 6)))
            : ('#' . $ticket->id);
        $this->selectedTicketTitle = $ticket->title;
        $this->selectedTicketCustomer = $ticket->customer?->name ?? 'Pelanggan #' . ($ticket->customer_id ?? '-');
        $this->resolution_notes = (string) ($ticket->resolution_notes ?? '');
        $this->edit_resolution_status = 'resolved';
        $this->showEditResolutionModal = true;
    }

    public function saveResolutionUpdate(): void
    {
        if (!$this->selectedTicketId) {
            return;
        }

        $ticket = Ticket::withoutGlobalScopes()->findOrFail($this->selectedTicketId);

        if (!$this->canOperateTicket($ticket)) {
            abort(403, 'Tiket ini tidak ditugaskan kepada Anda.');
        }

        if ($ticket->status === 'closed') {
            $this->showEditResolutionModal = false;
            session()->flash('error', 'Tiket sudah ditutup permanen (Closed) oleh Admin.');
            return;
        }

        $code = $this->selectedTicketCode ?? ('#' . $ticket->id);
        $hasNotesCol = Schema::hasColumn('tickets', 'resolution_notes');

        if ($this->edit_resolution_status === 'in_progress') {
            $payload = [
                'status' => 'in_progress',
                'resolved_at' => null,
            ];
            if ($hasNotesCol) {
                $payload['resolution_notes'] = trim($this->resolution_notes) !== '' ? trim($this->resolution_notes) : null;
            }
            $ticket->update($payload);

            $this->showEditResolutionModal = false;
            $this->selectedTicketId = null;
            $this->activeTab = 'open';
            session()->flash('success', "Tiket {$code} dibuka kembali ke Tugas Aktif.");
            return;
        }

        $note = trim($this->resolution_notes) !== ''
            ? trim($this->resolution_notes)
            : 'Diselesaikan oleh teknisi melalui portal gangguan';

        $payload = [
            'status' => 'resolved',
            'resolved_at' => $ticket->resolved_at ?? now(),
        ];
        if ($hasNotesCol) {
            $payload['resolution_notes'] = $note;
        }
        $ticket->update($payload);

        $this->showEditResolutionModal = false;
        $this->selectedTicketId = null;
        session()->flash('success', "Catatan penyelesaian tiket {$code} berhasil diperbarui.");
    }

    public function markResolved($id): void
    {
        $this->openResolveModal((int) $id);
    }

    public function render()
    {
        $userId = Auth::id();
        $isAdmin = $this->isAdminOversight();
        $isAllScope = ($this->scope === 'all' && $isAdmin);
        $search = trim($this->search);

        // Secara default HANYA tampilkan tiket yang ditugaskan kepada teknisi yang sedang login
        $baseScope = fn ($q) => $q->when(!$isAllScope, fn ($sq) => $sq->where('assigned_to', $userId));

        $openCount = Ticket::withoutGlobalScopes()
            ->tap($baseScope)
            ->whereIn('status', ['open', 'in_progress', 'pending_customer'])
            ->count();

        $resolvedCount = Ticket::withoutGlobalScopes()
            ->tap($baseScope)
            ->whereIn('status', ['resolved', 'closed'])
            ->count();

        $query = Ticket::withoutGlobalScopes()
            ->with(['customer' => fn ($q) => $q->withoutGlobalScopes()])
            ->tap($baseScope);

        if ($this->activeTab === 'open') {
            $query->whereIn('status', ['open', 'in_progress', 'pending_customer']);
        } else {
            $query->whereIn('status', ['resolved', 'closed']);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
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

        $tickets = $query->latest('created_at')->paginate(10);

        $user = Auth::user();
        $myCustodies = InventoryCustody::activeCustody()
            ->where('holder_id', $user?->id)
            ->with(['item', 'itemSerial'])
            ->get();

        if ($myCustodies->isNotEmpty()) {
            $availableMaterials = $myCustodies->map(function ($c) {
                $name = $c->item?->name ?? ('Material #' . $c->item_id);
                if ($c->itemSerial) {
                    $name .= " [SN: {$c->itemSerial->serial_number}]";
                }
                return (object) [
                    'id' => $c->id,
                    'name' => $name,
                    'stock' => $c->available_quantity,
                    'unit' => $c->item?->unit ?: 'pcs',
                ];
            });
        } elseif (Schema::hasTable('support_maintenance_materials')) {
            $availableMaterials = DB::table('support_maintenance_materials')->where('stock', '>', 0)->orderBy('name')->get();
        } else {
            $availableMaterials = collect();
        }

        return view('livewire.isp.technician.tickets.index', compact(
            'tickets',
            'openCount',
            'resolvedCount',
            'isAdmin',
            'availableMaterials'
        ));
    }
}
