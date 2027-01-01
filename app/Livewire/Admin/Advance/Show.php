<?php

namespace App\Livewire\Admin\Advance;

use App\Livewire\AdminComponent;
use App\Models\Workforce\EmployeeAdvance;
use App\Services\Workforce\EmployeeAdvanceService;
use Illuminate\Support\Facades\Gate;
use Src\Domain\Workforce\Enums\AdvanceStatus;

class Show extends AdminComponent
{
    public EmployeeAdvance $advance;

    public $repayAmount;
    public $repayMethod = 'cash';
    public $repayNotes;
    public $rejectReason = '';

    public function mount($id = null)
    {
        parent::mount();

        $this->advance = EmployeeAdvance::with(['employee.user', 'approvedBy', 'creator', 'reseller'])
            ->findOrFail($id);

        Gate::authorize('view', $this->advance);

        $this->activeModule = 'admin';
        $this->activePage   = 'advances';
        $this->breadcrumbs  = [
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'Kepegawaian', 'url' => '#'],
            ['label' => 'Kasbon Karyawan', 'url' => route('admin.advances.index')],
            ['label' => $this->advance->code],
        ];

        $this->repayAmount = null;
    }

    public function approve(EmployeeAdvanceService $service)
    {
        Gate::authorize('approve', $this->advance);
        try {
            $service->approve($this->advance, auth()->user());
            $this->refreshAdvance();
            $this->dispatch('toast', ['type' => 'success', 'message' => 'Kasbon disetujui.']);
        } catch (\Throwable $e) {
            $this->dispatch('toast', ['type' => 'error', 'message' => $e->getMessage()]);
        }
    }

    public function reject(EmployeeAdvanceService $service)
    {
        Gate::authorize('approve', $this->advance);
        $this->validate(['rejectReason' => 'required|string|max:500']);

        try {
            $service->reject($this->advance, auth()->user(), $this->rejectReason);
            $this->refreshAdvance();
            $this->rejectReason = '';
            $this->dispatch('toast', ['type' => 'success', 'message' => 'Kasbon ditolak.']);
        } catch (\Throwable $e) {
            $this->dispatch('toast', ['type' => 'error', 'message' => $e->getMessage()]);
        }
    }

    public function disburse(EmployeeAdvanceService $service)
    {
        Gate::authorize('disburse', $this->advance);
        try {
            $service->disburse($this->advance, auth()->user());
            $this->refreshAdvance();
            $this->dispatch('toast', ['type' => 'success', 'message' => 'Kasbon dicairkan & jurnal tercatat.']);
        } catch (\Throwable $e) {
            $this->dispatch('toast', ['type' => 'error', 'message' => $e->getMessage()]);
        }
    }

    public function cancel(EmployeeAdvanceService $service)
    {
        Gate::authorize('update', $this->advance);
        try {
            $service->cancel($this->advance, auth()->user());
            $this->refreshAdvance();
            $this->dispatch('toast', ['type' => 'success', 'message' => 'Kasbon dibatalkan.']);
        } catch (\Throwable $e) {
            $this->dispatch('toast', ['type' => 'error', 'message' => $e->getMessage()]);
        }
    }

    public function repay(EmployeeAdvanceService $service)
    {
        Gate::authorize('repay', $this->advance);
        $this->validate([
            'repayAmount' => 'required|numeric|min:1',
            'repayMethod' => 'required|in:cash,transfer',
        ]);

        try {
            $service->recordCashRepayment($this->advance, (float) $this->repayAmount, auth()->user(), [
                'method' => $this->repayMethod,
                'notes'  => $this->repayNotes,
            ]);
            $this->refreshAdvance();
            $this->repayAmount = null;
            $this->repayNotes  = null;
            $this->dispatch('toast', ['type' => 'success', 'message' => 'Pelunasan kasbon tercatat & jurnal dibuat.']);
        } catch (\Throwable $e) {
            $this->dispatch('toast', ['type' => 'error', 'message' => $e->getMessage()]);
        }
    }

    private function refreshAdvance(): void
    {
        $this->advance = $this->advance->fresh(['employee.user', 'approvedBy', 'creator', 'reseller']);
    }

    public function render(EmployeeAdvanceService $service)
    {
        $status = $this->advance->status instanceof AdvanceStatus
            ? $this->advance->status
            : AdvanceStatus::tryFrom((string) $this->advance->status);

        return view('livewire.admin.advance.show', [
            'payments'    => $this->advance->payments()->with('journalEntry')->get(),
            'outstanding' => $service->outstanding($this->advance),
            'status'      => $status,
        ])->layout('layouts.enterprise');
    }
}
