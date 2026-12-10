<?php

namespace App\Livewire\Inventory\Custody;

use App\Models\Inventory\InventoryCustody;
use App\Models\Inventory\InventoryCustodyTransfer;
use App\Models\User;
use App\Services\Inventory\StockMutationService;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination, WithFileUploads;

    public string $activeTab = 'custody'; // 'custody' atau 'transfers'
    public string $search = '';
    public string $holderTypeFilter = ''; // reseller, technician, all
    public ?int $holderFilter = null;
    public string|int $perPage = 20;

    // Modal Serah Terima ke Teknisi (Handover - Metode A)
    public bool $showHandoverModal = false;
    public ?int $selectedCustodyId = null;
    public ?int $handover_to_user_id = null;
    public ?int $handover_customer_id = null;
    public string $handover_work_order_type = 'psb';
    public float $handover_quantity = 1;
    public string $handover_notes = '';
    public $handover_photo = null; // bukti foto saat reseller menyerahkan ke teknisi

    // Modal Konfirmasi Terima (oleh Teknisi)
    public bool $showAcceptModal = false;
    public ?int $acceptTransferId = null;
    public $receipt_photo = null; // bukti foto saat teknisi menerima barang

    protected $queryString = [
        'activeTab' => ['except' => 'custody'],
        'search' => ['except' => ''],
        'holderTypeFilter' => ['except' => ''],
        'holderFilter' => ['except' => null],
        'perPage' => ['except' => 20],
        'page' => ['except' => 1],
    ];

    public function updatingPerPage()
    {
        $this->resetPage();
    }

    public function setTab(string $tab)
    {
        $this->activeTab = $tab;
        $this->resetPage();
    }

    public function updatingSearch()
    {
        $this->resetPage();
    }

    public function updatingHolderTypeFilter()
    {
        $this->resetPage();
    }

    public function openHandoverModal(int $custodyId)
    {
        $custody = InventoryCustody::with(['item', 'itemSerial', 'customer'])->findOrFail($custodyId);
        $user = auth()->user();

        // Keamanan: hanya pemilik stok (holder) atau superadmin yang boleh menyerahkan
        if ($custody->holder_id !== $user->id && !$user->isSuperAdmin()) {
            abort(403, 'Anda hanya dapat menyerahkan stok yang berada dalam penguasaan Anda.');
        }

        $this->selectedCustodyId = $custodyId;
        $this->handover_to_user_id = null;
        $this->handover_customer_id = $custody->customer_id;
        $this->handover_work_order_type = 'psb';
        $this->handover_quantity = $custody->itemSerial ? 1 : $custody->available_quantity;
        $this->handover_notes = '';
        $this->handover_photo = null;
        $this->showHandoverModal = true;
    }

    public function submitHandover(StockMutationService $service)
    {
        $this->validate([
            'handover_to_user_id' => 'required|exists:users,id',
            'handover_quantity' => 'required|numeric|min:0.01',
            'handover_customer_id' => 'nullable|exists:customers,id',
            'handover_work_order_type' => 'required|string',
            'handover_notes' => 'nullable|string|max:500',
            'handover_photo' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:5120',
        ], [
            'handover_to_user_id.required' => 'Teknisi penerima barang wajib dipilih.',
            'handover_quantity.min' => 'Jumlah barang yang diserahkan harus lebih besar dari 0.',
            'handover_photo.image' => 'Bukti foto harus berupa gambar valid.',
            'handover_photo.mimes' => 'Format bukti foto hanya boleh JPEG, PNG, JPG, atau WEBP.',
            'handover_photo.max' => 'Ukuran bukti foto maksimal 5 MB.',
        ]);

        $custody = InventoryCustody::findOrFail($this->selectedCustodyId);
        $user = auth()->user();

        if ($custody->holder_id !== $user->id && !$user->isSuperAdmin()) {
            abort(403, 'Anda hanya dapat menyerahkan stok yang berada dalam penguasaan Anda.');
        }

        if ($this->handover_quantity > $custody->available_quantity) {
            $this->addError('handover_quantity', 'Jumlah melebihi stok yang tersedia (' . $custody->available_quantity . ').');
            return;
        }

        try {
            $notesFull = trim(($this->handover_notes ?: 'Alokasi material ke teknisi') . " [Pekerjaan: {$this->handover_work_order_type}]");

            $handoverPhotoPath = $this->handover_photo
                ? $this->handover_photo->store('inventory/custody-transfers', 'public')
                : null;

            $transfer = $service->handoverCustody(
                custodyId: $this->selectedCustodyId,
                toUserId: $this->handover_to_user_id,
                toUserType: 'technician',
                notes: $notesFull,
                quantity: (float) $this->handover_quantity,
                customerId: $this->handover_customer_id,
                handoverPhotoPath: $handoverPhotoPath
            );

            session()->flash('success', "Alokasi material No. {$transfer->transfer_number} telah dibuat dan menunggu konfirmasi penerimaan oleh Teknisi.");
            $this->showHandoverModal = false;
            $this->selectedCustodyId = null;
            $this->handover_photo = null;
        } catch (\Throwable $e) {
            session()->flash('error', 'Gagal memproses alokasi serah terima: ' . $e->getMessage());
        }
    }

    public function openAcceptModal(int $transferId)
    {
        $this->acceptTransferId = $transferId;
        $this->receipt_photo = null;
        $this->resetErrorBag();
        $this->showAcceptModal = true;
    }

    public function closeAcceptModal()
    {
        $this->showAcceptModal = false;
        $this->acceptTransferId = null;
        $this->receipt_photo = null;
    }

    public function confirmAccept(StockMutationService $service)
    {
        $this->validate([
            'receipt_photo' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:5120',
        ], [
            'receipt_photo.image' => 'Bukti foto harus berupa gambar valid.',
            'receipt_photo.mimes' => 'Format bukti foto hanya boleh JPEG, PNG, JPG, atau WEBP.',
            'receipt_photo.max' => 'Ukuran bukti foto maksimal 5 MB.',
        ]);

        try {
            $receiptPhotoPath = $this->receipt_photo
                ? $this->receipt_photo->store('inventory/custody-transfers', 'public')
                : null;

            $service->acceptHandover($this->acceptTransferId, auth()->id(), $receiptPhotoPath);
            session()->flash('success', 'Konfirmasi penerimaan barang berhasil. Material kini resmi berada dalam penguasaan teknisi.');
            $this->closeAcceptModal();
        } catch (\Throwable $e) {
            session()->flash('error', 'Gagal menerima serah terima: ' . $e->getMessage());
        }
    }

    public function getSelectedAcceptTransferProperty(): ?InventoryCustodyTransfer
    {
        if (!$this->acceptTransferId) {
            return null;
        }

        return InventoryCustodyTransfer::with(['item', 'itemSerial', 'fromUser'])->find($this->acceptTransferId);
    }

    public function exportExcel()
    {
        $filename = 'distribusi-serah-terima-custody-' . date('Ymd-His') . '.xlsx';
        return \Maatwebsite\Excel\Facades\Excel::download(
            new \App\Exports\Inventory\CustodyExport($this->search, $this->holderFilter),
            $filename
        );
    }

    public function render()
    {
        $user = auth()->user();

        // 1. Query Custody (Stok di tangan)
        $custodyQuery = InventoryCustody::with(['item', 'itemSerial', 'holder', 'customer'])
            ->activeCustody()
            ->latest('id');

        if ($user && $user->isReseller()) {
            $custodyQuery->where('holder_id', $user->id);
        } elseif ($user && $user->isTechnician()) {
            $custodyQuery->where('holder_id', $user->id);
        } else {
            if (!empty($this->holderTypeFilter)) {
                $custodyQuery->where('holder_type', $this->holderTypeFilter);
            }
            if (!empty($this->holderFilter)) {
                $custodyQuery->where('holder_id', $this->holderFilter);
            }
        }

        if (!empty($this->search)) {
            $s = '%' . trim($this->search) . '%';
            $custodyQuery->where(function ($q) use ($s) {
                $q->whereHas('item', function ($iq) use ($s) {
                    $iq->where('name', 'like', $s)->orWhere('sku', 'like', $s);
                })->orWhereHas('itemSerial', function ($sq) use ($s) {
                    $sq->where('serial_number', 'like', $s);
                })->orWhereHas('holder', function ($hq) use ($s) {
                    $hq->where('name', 'like', $s);
                });
            });
        }

        $perPageInt = match ((string) $this->perPage) {
            '50' => 50,
            '100' => 100,
            'all' => max(1, (clone $custodyQuery)->count()),
            default => 20,
        };
        $custodies = $custodyQuery->paginate($perPageInt);

        // 2. Query Transfers (Riwayat Serah Terima)
        $transferQuery = InventoryCustodyTransfer::with(['fromUser', 'toUser', 'item', 'itemSerial'])
            ->latest('id');

        if ($user && $user->isReseller()) {
            $transferQuery->where('from_user_id', $user->id);
        } elseif ($user && $user->isTechnician()) {
            $transferQuery->where('to_user_id', $user->id);
        }

        if (!empty($this->search)) {
            $s = '%' . trim($this->search) . '%';
            $transferQuery->where(function ($q) use ($s) {
                $q->where('transfer_number', 'like', $s)
                    ->orWhereHas('fromUser', function ($uq) use ($s) {
                        $uq->where('name', 'like', $s);
                    })
                    ->orWhereHas('toUser', function ($uq) use ($s) {
                        $uq->where('name', 'like', $s);
                    })
                    ->orWhereHas('item', function ($iq) use ($s) {
                        $iq->where('name', 'like', $s)->orWhere('sku', 'like', $s);
                    })
                    ->orWhereHas('itemSerial', function ($sq) use ($s) {
                        $sq->where('serial_number', 'like', $s);
                    });
            });
        }

        $transferPerPageInt = match ((string) $this->perPage) {
            '50' => 50,
            '100' => 100,
            'all' => max(1, (clone $transferQuery)->count()),
            default => 20,
        };
        $transfers = $transferQuery->paginate($transferPerPageInt);

        // List Teknisi untuk dropdown modal serah terima
        $technicians = User::getEligibleTechnicians();

        $customers = \App\Models\CRM\Customer::query()
            ->whereRaw("LOWER(COALESCE(name, '')) NOT LIKE 'guest%'")
            ->whereRaw("LOWER(COALESCE(code, '')) NOT LIKE 'gst-%'")
            ->where('status', '!=', 'inactive')
            ->with(['customerServices.serviceProfile'])
            ->orderBy('name')
            ->limit(100)
            ->get();

        $selectedCustody = null;
        if ($this->selectedCustodyId) {
            $selectedCustody = InventoryCustody::with(['item', 'itemSerial', 'holder'])->find($this->selectedCustodyId);
        }

        return view('livewire.inventory.custody.index', [
            'custodies' => $custodies,
            'transfers' => $transfers,
            'technicians' => $technicians,
            'customers' => $customers,
            'selectedCustody' => $selectedCustody,
            'activeTab' => $this->activeTab,
            'showHandoverModal' => $this->showHandoverModal,
        ])->layout('layouts.app', ['title' => 'Distribusi & Serah Terima Material - dsBilling']);
    }
}
