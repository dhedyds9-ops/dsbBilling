<?php
namespace App\Livewire\Isp\Technician\Advance;

use App\Models\Workforce\EmployeeAdvance;
use Livewire\Component;

class Index extends Component
{
    public function render()
    {
        $employeeId = auth()->user()->employee->id ?? null;

        $advances = $employeeId
            ? EmployeeAdvance::where('employee_id', $employeeId)
                ->orderByDesc('request_date')
                ->orderByDesc('id')
                ->get()
            : collect();

        return view('livewire.isp.technician.advance.index', [
            'advances' => $advances,
        ])->layout('layouts.technician-app');
    }
}
