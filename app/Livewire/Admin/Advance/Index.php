<?php

namespace App\Livewire\Admin\Advance;

use App\Livewire\Admin\BaseAdminComponent;
use App\Models\Workforce\EmployeeAdvance;
use Illuminate\Support\Facades\Gate;
use Src\Domain\Workforce\Enums\AdvanceStatus;

class Index extends BaseAdminComponent
{
    public $filterStatus = '';

    public function mount()
    {
        parent::mount();

        Gate::authorize('viewAny', EmployeeAdvance::class);

        $this->activeModule  = 'admin';
        $this->activePage    = 'advances';
        $this->sortField     = 'id';
        $this->sortDirection = 'desc';
        $this->breadcrumbs   = [
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'Kepegawaian', 'url' => '#'],
            ['label' => 'Kasbon Karyawan', 'url' => route('admin.advances.index')],
        ];
    }

    public function updatingFilterStatus() { $this->resetPage(); }
    public function updatedSearch() { $this->resetPage(); }

    public function render()
    {
        $baseQuery = EmployeeAdvance::with(['employee.user', 'reseller'])
            ->when($this->search, function ($query) {
                $query->where(function ($q) {
                    $q->where('code', 'like', '%' . $this->search . '%')
                      ->orWhereHas('employee', function ($e) {
                          $e->where('name', 'like', '%' . $this->search . '%')
                            ->orWhere('nik', 'like', '%' . $this->search . '%');
                      });
                });
            })
            ->when($this->filterStatus !== '', fn($q) => $q->where('status', $this->filterStatus));

        $stats = [
            'total'       => (clone $baseQuery)->count(),
            'open'        => (clone $baseQuery)->whereIn('status', [
                AdvanceStatus::PENDING->value,
                AdvanceStatus::APPROVED->value,
            ])->count(),
            'active'      => (clone $baseQuery)->where('status', AdvanceStatus::DISBURSED->value)->count(),
            'outstanding' => (clone $baseQuery)->where('status', AdvanceStatus::DISBURSED->value)->sum('outstanding_amount'),
        ];

        $advances = $baseQuery
            ->orderBy($this->sortField, $this->sortDirection)
            ->paginate($this->perPage);

        return view('livewire.admin.advance.index', [
            'advances' => $advances,
            'stats'    => $stats,
            'statuses' => AdvanceStatus::cases(),
        ]);
    }
}
