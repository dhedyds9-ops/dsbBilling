<?php

namespace App\Livewire\Admin\Advance;

use App\Enums\UserRole;
use App\Livewire\Admin\BaseAdminComponent;
use App\Models\Employee;
use App\Models\Workforce\EmployeeAdvance;
use App\Services\Workforce\EmployeeAdvanceService;
use Illuminate\Support\Facades\Gate;
use Src\Domain\Workforce\Enums\AdvanceStatus;

class Form extends BaseAdminComponent
{
    public ?EmployeeAdvance $advance = null;

    public $employee_id;
    public $principal_amount;
    public $installment_amount;
    public $request_date;
    public $reason;
    public $notes;

    public function mount($id = null)
    {
        parent::mount();

        $this->activeModule = 'admin';
        $this->activePage   = 'advances';

        if ($id) {
            $this->advance = EmployeeAdvance::findOrFail($id);
            Gate::authorize('update', $this->advance);

            $this->breadcrumbs = [
                ['label' => 'Dashboard', 'url' => route('dashboard')],
                ['label' => 'Kepegawaian', 'url' => '#'],
                ['label' => 'Kasbon Karyawan', 'url' => route('admin.advances.index')],
                ['label' => 'Edit Pengajuan'],
            ];

            $this->employee_id        = $this->advance->employee_id;
            $this->principal_amount   = $this->advance->principal_amount;
            $this->installment_amount = $this->advance->installment_amount;
            $this->request_date       = optional($this->advance->request_date)->toDateString();
            $this->reason             = $this->advance->reason;
            $this->notes              = $this->advance->notes;
        } else {
            Gate::authorize('create', EmployeeAdvance::class);

            $this->breadcrumbs = [
                ['label' => 'Dashboard', 'url' => route('dashboard')],
                ['label' => 'Kepegawaian', 'url' => '#'],
                ['label' => 'Kasbon Karyawan', 'url' => route('admin.advances.index')],
                ['label' => 'Ajukan Kasbon'],
            ];

            $this->request_date = now()->toDateString();
        }
    }

    public function save(EmployeeAdvanceService $service)
    {
        $this->validate([
            'employee_id'        => 'required|exists:employees,id',
            'principal_amount'   => 'required|numeric|min:1',
            'installment_amount' => 'nullable|numeric|min:0',
            'request_date'       => 'required|date',
            'reason'             => 'nullable|string|max:500',
            'notes'              => 'nullable|string|max:1000',
        ]);

        try {
            if ($this->advance) {
                $current = $this->advance->status instanceof AdvanceStatus
                    ? $this->advance->status->value
                    : (string) $this->advance->status;

                if ($current !== AdvanceStatus::PENDING->value) {
                    session()->flash('error', 'Hanya kasbon berstatus Menunggu Persetujuan yang dapat diubah.');
                    return;
                }

                $this->advance->update([
                    'employee_id'        => $this->employee_id,
                    'principal_amount'   => $this->principal_amount,
                    'installment_amount' => $this->installment_amount ?: null,
                    'request_date'       => $this->request_date,
                    'reason'             => $this->reason,
                    'notes'              => $this->notes,
                ]);

                session()->flash('success', 'Pengajuan kasbon berhasil diperbarui.');
            } else {
                $service->createAdvance([
                    'employee_id'        => $this->employee_id,
                    'principal_amount'   => $this->principal_amount,
                    'installment_amount' => $this->installment_amount ?: null,
                    'request_date'       => $this->request_date,
                    'reason'             => $this->reason,
                    'notes'              => $this->notes,
                ], auth()->user());

                session()->flash('success', 'Pengajuan kasbon berhasil dibuat dan menunggu persetujuan.');
            }

            return redirect()->route('admin.advances.index');
        } catch (\Throwable $e) {
            session()->flash('error', $e->getMessage());
        }
    }

    /**
     * Opsi pegawai yang boleh dipilih (mengikuti isolasi tenant actor).
     */
    public function getEmployeeOptionsProperty()
    {
        $user  = auth()->user();
        $query = Employee::where('status', 'active');

        if ($user->hasRole(UserRole::Reseller->value)) {
            $query->where('reseller_id', $user->getEffectiveResellerId());
        } elseif ($user->branch_id && $user->hasRole(UserRole::Manager->value)) {
            $query->where(function ($q) use ($user) {
                $q->where('branch_id', $user->branch_id)->orWhereNull('branch_id');
            });
        }

        return $query->orderBy('name')->get();
    }

    public function render()
    {
        return view('livewire.admin.advance.form', [
            'employees' => $this->employeeOptions,
        ]);
    }
}
