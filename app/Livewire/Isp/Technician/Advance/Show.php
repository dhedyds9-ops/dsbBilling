<?php
namespace App\Livewire\Isp\Technician\Advance;

use App\Models\Workforce\EmployeeAdvance;
use App\Services\Workforce\EmployeeAdvanceService;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Src\Domain\Workforce\Enums\AdvanceStatus;

class Show extends Component
{
    public EmployeeAdvance $advance;

    public function mount($id)
    {
        $this->advance = EmployeeAdvance::with(['employee.user', 'approvedBy', 'payments'])
            ->findOrFail($id);

        $user = Auth::user();
        if (!$user) {
            abort(403, 'Akses ditolak.');
        }

        // SuperAdmin / Administrator: hak pengawasan global
        $isGlobalAdmin = $user->hasRole(['superadmin', 'administrator', 'admin'])
            || (method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin());

        if ($isGlobalAdmin) {
            return;
        }

        // Pegawai hanya boleh melihat kasbon milik sendiri
        $employeeId = $user->employee->id ?? null;
        if (!$employeeId || (int) $employeeId !== (int) $this->advance->employee_id) {
            abort(403, 'Anda tidak memiliki hak akses untuk melihat kasbon ini.');
        }
    }

    public function render(EmployeeAdvanceService $service)
    {
        $status = $this->advance->status instanceof AdvanceStatus
            ? $this->advance->status
            : AdvanceStatus::tryFrom((string) $this->advance->status);

        return view('livewire.isp.technician.advance.show', [
            'payments'    => $this->advance->payments()->orderBy('installment_no')->get(),
            'outstanding' => $service->outstanding($this->advance),
            'status'      => $status,
        ])->layout('layouts.technician-app');
    }
}
