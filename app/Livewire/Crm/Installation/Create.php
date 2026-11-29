<?php

namespace App\Livewire\Crm\Installation;

use App\Livewire\AdminComponent;
use App\Models\CRM\Customer;
use App\Models\CRM\Installation;
use App\Models\CRM\Survey;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class Create extends AdminComponent
{
    public $customer_source = 'manual'; // customer | survey | manual
    public $customer_id = '';
    public $survey_id = '';
    public $customer_name = '';
    public $assigned_to = '';
    public $scheduled_date = '';
    public $scheduled_time = '09:00';
    public $status = 'scheduled';
    public $priority = 'medium';
    public $estimated_hours = 4;
    public $notes = '';

    // Device Information
    public $onu_serial_number = '';
    public $onu_mac_address = '';
    public $router_model = '';
    public $router_serial_number = '';

    public function mount()
    {
        parent::mount();
        $this->activeModule = 'crm';
        $this->activePage = 'installations';

        $this->scheduled_date = Carbon::today()->format('Y-m-d');
        $this->scheduled_time = '09:00';

        // Set default source to customer if customers exist
        if (Customer::count() > 0) {
            $this->customer_source = 'customer';
        } elseif (Survey::count() > 0) {
            $this->customer_source = 'survey';
        } else {
            $this->customer_source = 'manual';
        }

        $this->breadcrumbs = [
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'CRM', 'url' => '#'],
            ['label' => 'Instalasi', 'url' => route('crm.installations.index')],
            ['label' => 'Tambah Instalasi', 'url' => '#'],
        ];
    }

    public function updatedCustomerSource($source)
    {
        if ($source === 'manual') {
            $this->customer_id = '';
            $this->survey_id = '';
        } elseif ($source === 'customer') {
            $this->survey_id = '';
            if ($this->customer_id) {
                $this->updatedCustomerId($this->customer_id);
            }
        } elseif ($source === 'survey') {
            $this->customer_id = '';
            if ($this->survey_id) {
                $this->updatedSurveyId($this->survey_id);
            }
        }
    }

    public function updatedCustomerId($val)
    {
        if ($val) {
            $cust = Customer::find($val);
            if ($cust) {
                $this->customer_name = $cust->name;
            }
        }
    }

    public function updatedSurveyId($val)
    {
        if ($val) {
            $survey = Survey::with('prospect')->find($val);
            if ($survey && $survey->prospect) {
                $this->customer_name = $survey->prospect->name;
            }
        }
    }

    public function save()
    {
        $rules = [
            'customer_source' => 'required|in:customer,survey,manual',
            'scheduled_date' => 'required|date',
            'scheduled_time' => 'required|string',
            'assigned_to' => ['nullable', function ($attr, $value, $fail) {
                if ($value && !\App\Services\CRM\InstallationTechnicianNotifier::technicianQuery()->whereKey($value)->exists()) {
                    $fail('Teknisi yang dipilih tidak valid (hanya user dengan fungsi Teknisi).');
                }
            }],
            'status' => 'required|in:scheduled,pending,in_progress,completed,canceled,cancelled',
            'priority' => 'required|in:low,medium,high,critical',
            'estimated_hours' => 'nullable|numeric|min:0.5|max:720',
            'notes' => 'nullable|string',
            'onu_serial_number' => 'nullable|string|max:100',
            'onu_mac_address' => 'nullable|string|max:100',
            'router_model' => 'nullable|string|max:100',
            'router_serial_number' => 'nullable|string|max:100',
        ];

        if ($this->customer_source === 'customer') {
            $rules['customer_id'] = 'required|exists:customers,id';
        } elseif ($this->customer_source === 'survey') {
            $rules['survey_id'] = 'required|exists:surveys,id';
        } else {
            $rules['customer_name'] = 'required|string|max:255';
        }

        $this->validate($rules, [
            'customer_id.required' => 'Silakan pilih pelanggan terlebih dahulu.',
            'survey_id.required' => 'Silakan pilih data hasil survey terlebih dahulu.',
            'customer_name.required' => 'Nama pelanggan wajib diisi.',
            'scheduled_date.required' => 'Tanggal jadwal instalasi wajib diisi.',
        ]);

        // Auto-resolve customer name if not provided
        $finalName = $this->customer_name;
        if ($this->customer_source === 'customer' && $this->customer_id) {
            $cust = Customer::find($this->customer_id);
            if ($cust) $finalName = $cust->name;
        } elseif ($this->customer_source === 'survey' && $this->survey_id) {
            $survey = Survey::with('prospect')->find($this->survey_id);
            if ($survey && $survey->prospect) $finalName = $survey->prospect->name;
        }

        $scheduledAt = Carbon::parse($this->scheduled_date . ' ' . ($this->scheduled_time ?: '09:00:00'));

        $wo = Installation::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $this->customer_source === 'customer' ? $this->customer_id : null,
            'survey_id' => $this->customer_source === 'survey' ? $this->survey_id : null,
            'customer_name' => $finalName,
            'assigned_to' => $this->assigned_to ?: null,
            'technician_id' => $this->assigned_to ?: null,
            'scheduled_date' => $this->scheduled_date,
            'scheduled_time' => $this->scheduled_time ?: '09:00',
            'scheduled_at' => $scheduledAt,
            'status' => $this->status,
            'priority' => $this->priority,
            'estimated_hours' => (!empty($this->estimated_hours) && is_numeric($this->estimated_hours) && (float) $this->estimated_hours > 0) ? (float) $this->estimated_hours : 4,
            'notes' => $this->notes,
            'onu_serial_number' => $this->onu_serial_number,
            'onu_mac_address' => $this->onu_mac_address,
            'router_model' => $this->router_model,
            'router_serial_number' => $this->router_serial_number,
            'created_by' => Auth::id() ?? 1,
        ]);

        try {
            app(\App\Services\Support\SlaTrackingService::class)->initializeSla($wo, $scheduledAt);
        } catch (\Throwable) {}

        $this->sendInstallationWhatsAppNotification($wo);

        $successMsg = 'Instalasi baru berhasil dijadwalkan!';
        if ($wo->assigned_to) {
            $notif = app(\App\Services\CRM\InstallationTechnicianNotifier::class)->notifyAssigned($wo, 'created');
            $successMsg .= $notif['whatsapp']
                ? ' Notifikasi WhatsApp & Portal Teknisi terkirim.'
                : ' Notifikasi Portal Teknisi terkirim; WhatsApp gagal: ' . ($notif['whatsapp_error'] ?? 'tidak diketahui') . '.';
        }

        session()->flash('success', $successMsg);
        return redirect()->route('crm.installations.index');
    }

    protected function sendInstallationWhatsAppNotification(Installation $wo): void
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
            $customerPhone = $customer?->phone ?: ($survey?->prospect?->phone ?: '-');
            $address = $customer?->address ?: ($survey?->address ?: ($survey?->prospect?->address ?: '-'));
            $lat = $customer?->latitude ?: ($survey?->latitude ?: ($survey?->prospect?->latitude ?: null));
            $lng = $customer?->longitude ?: ($survey?->longitude ?: ($survey?->prospect?->longitude ?: null));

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

            // 2. Notifikasi teknisi (in-app Portal Teknisi + WhatsApp pribadi) ditangani
            //    oleh InstallationTechnicianNotifier di save().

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
                \Illuminate\Support\Facades\Log::warning('[CrmInstallation] Gagal notif Telegram: ' . $te->getMessage());
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[CrmInstallation] Gagal kirim notifikasi WA: ' . $e->getMessage());
        }
    }

    public function render()
    {
        $customers = Customer::orderBy('name')->get(['id', 'name', 'code', 'phone']);
        $surveys = Survey::with('prospect')->orderBy('id', 'desc')->get();
        $technicians = \App\Services\CRM\InstallationTechnicianNotifier::technicianQuery()
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        return view('livewire.crm.installation.create', [
            'customers' => $customers,
            'surveys' => $surveys,
            'technicians' => $technicians,
        ]);
    }
}
