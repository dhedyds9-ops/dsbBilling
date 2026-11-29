<?php

namespace App\Livewire\Crm\Survey;

use App\Livewire\AdminComponent;
use App\Models\CRM\Survey;

class Create extends AdminComponent
{
    public $customer_name = '';
    public $address = '';
    public $survey_date = '';
    public $notes = '';
    public $status = 'scheduled';

    public function mount()
    {
        parent::mount();
        $this->activeModule = 'crm';
        $this->activePage = 'surveys';
        $this->survey_date = now()->format('Y-m-d');
    }

    public function save()
    {
        $this->validate([
            'customer_name' => 'required|string|max:255',
            'address' => 'required|string',
            'survey_date' => 'required|date',
            'notes' => 'nullable|string',
            'status' => 'required|string|in:scheduled,in_progress,completed,canceled,cancelled,activated',
        ]);

        $status = in_array(strtolower($this->status), ['canceled', 'cancelled'], true) ? 'canceled' : $this->status;

        $prospect = \App\Models\CRM\Prospect::create([
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'name' => $this->customer_name,
            'phone' => '0000000000',
            'address' => $this->address,
            'status' => 'survey_scheduled',
            'created_by' => auth()->id(),
        ]);

        Survey::create([
            'prospect_id' => $prospect->id,
            'address' => $this->address,
            'scheduled_at' => $this->survey_date,
            'notes' => $this->notes,
            'status' => $status,
            'created_by' => auth()->id(),
        ]);

        session()->flash('success', 'Survey berhasil dibuat!');
        return redirect()->route('crm.surveys.index');
    }

    public function render()
    {
        return view('livewire.crm.survey.create');
    }
}
