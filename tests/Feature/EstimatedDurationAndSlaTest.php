<?php

namespace Tests\Feature;

use App\Models\CRM\Customer;
use App\Models\CRM\Installation;
use App\Models\Support\SupportMaintenance;
use App\Models\Support\Ticket;
use App\Services\Notifications\WhatsApp\WaTemplateEngine;
use App\Services\Support\SlaTrackingService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EstimatedDurationAndSlaTest extends TestCase
{
    use RefreshDatabase;

    public function test_ticket_estimated_duration_formatting_and_sla_initialization(): void
    {
        $customer = Customer::create([
            'name' => 'Bpk Ahmad',
            'phone' => '081234567890',
            'address' => 'Jl. Mawar No. 10',
            'status' => 'active',
        ]);

        $ticket = Ticket::create([
            'customer_id' => $customer->id,
            'title' => 'Internet Loss Merah',
            'description' => 'Redaman kabel drop',
            'category' => 'internet',
            'priority' => 'critical',
            'estimated_hours' => 2,
            'status' => 'open',
        ]);

        $this->assertEquals('2 Jam', $ticket->formatEstimatedDuration());

        $slaService = app(SlaTrackingService::class);
        $slaService->initializeSla($ticket);

        $this->assertEquals(120, $ticket->fresh()->sla_target_minutes);
        $this->assertNotNull($ticket->fresh()->sla_due_at);

        $payload = $ticket->getNotificationPayload();
        $this->assertEquals('2 Jam', $payload['estimated_duration']);
        $this->assertNotNull($payload['sla_due_at']);

        $template = app(WaTemplateEngine::class);
        $waCreated = $template->ticketCreated($payload);
        $this->assertStringContainsString('⏳ Estimasi Pengerjaan: *2 Jam*', $waCreated);
        $this->assertStringContainsString('🎯 Target Selesai (SLA):', $waCreated);

        $waAssigned = $template->ticketAssigned($payload);
        $this->assertStringContainsString('⏳ Estimasi Pengerjaan: *2 Jam*', $waAssigned);
        $this->assertStringContainsString('🎯 Target Selesai (SLA):', $waAssigned);
    }

    public function test_installation_psb_estimated_duration_and_wa_template(): void
    {
        $customer = Customer::create([
            'name' => 'Ibu Siti',
            'phone' => '081298765432',
            'address' => 'Jl. Melati No. 5',
            'status' => 'active',
        ]);

        $installation = Installation::create([
            'customer_id' => $customer->id,
            'customer_name' => $customer->name,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '10:00',
            'priority' => 'high',
            'estimated_hours' => 4,
            'status' => 'scheduled',
        ]);

        $this->assertEquals('4 Jam', $installation->formatEstimatedDuration());

        $slaService = app(SlaTrackingService::class);
        $slaService->initializeSla($installation);

        $this->assertEquals(240, $installation->fresh()->sla_target_minutes);

        $template = app(WaTemplateEngine::class);
        $waText = $template->installationCreated([
            'wo_id' => $installation->id,
            'customer_name' => $customer->name,
            'customer_phone' => $customer->phone,
            'customer_address' => $customer->address,
            'scheduled_date' => $installation->scheduled_date,
            'scheduled_time' => $installation->scheduled_time,
            'technician_name' => 'Budi Teknisi',
            'priority' => 'high',
            'estimated_duration' => $installation->formatEstimatedDuration(),
            'sla_due_at' => $installation->fresh()->sla_due_at->format('d/m/Y H:i'),
        ]);

        $this->assertStringContainsString('⏳ Estimasi Pengerjaan: *4 Jam*', $waText);
        $this->assertStringContainsString('🎯 Target Selesai (SLA):', $waText);
    }

    public function test_maintenance_estimated_duration_and_wa_template(): void
    {
        $maint = SupportMaintenance::create([
            'title' => 'Pemeliharaan Core Switch POP',
            'type' => 'preventive',
            'priority' => 'medium',
            'device_type' => 'router',
            'device_name' => 'CCR1036',
            'location_name' => 'POP Cibadak',
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '01:00',
            'estimated_hours' => 24,
            'status' => 'scheduled',
        ]);

        $this->assertEquals('1 Hari', $maint->formatEstimatedDuration());

        $slaService = app(SlaTrackingService::class);
        $slaService->initializeSla($maint);

        $this->assertEquals(1440, $maint->fresh()->sla_target_minutes);

        $template = app(WaTemplateEngine::class);
        $waText = $template->maintenanceAssigned([
            'maintenance_id' => $maint->id,
            'technician_name' => 'NOC Team',
            'title' => $maint->title,
            'type' => 'preventive',
            'priority' => 'medium',
            'device_name' => 'CCR1036',
            'location_name' => 'POP Cibadak',
            'scheduled_date' => $maint->scheduled_date,
            'scheduled_time' => '01:00',
            'estimated_duration' => $maint->formatEstimatedDuration(),
            'sla_due_at' => $maint->fresh()->sla_due_at->format('d/m/Y H:i'),
        ]);

        $this->assertStringContainsString('🔧 *JADWAL MAINTENANCE: #MT-' . $maint->id . '*', $waText);
        $this->assertStringContainsString('⏳ Estimasi Pengerjaan: *1 Hari*', $waText);
        $this->assertStringContainsString('🎯 Target Selesai (SLA):', $waText);
    }

    public function test_uniform_estimated_duration_and_custom_manual_hours_across_all_modules(): void
    {
        $slaService = app(SlaTrackingService::class);

        // Test presets: 1, 2, 3, 4, 5, 6, 8, 12, 24, 48, 72 and custom values
        $testCases = [
            ['hours' => 1, 'expected' => '1 Jam'],
            ['hours' => 2, 'expected' => '2 Jam'],
            ['hours' => 3, 'expected' => '3 Jam'],
            ['hours' => 4, 'expected' => '4 Jam'],
            ['hours' => 5, 'expected' => '5 Jam'],
            ['hours' => 6, 'expected' => '6 Jam'],
            ['hours' => 8, 'expected' => '8 Jam'],
            ['hours' => 12, 'expected' => '12 Jam'],
            ['hours' => 24, 'expected' => '1 Hari'],
            ['hours' => 48, 'expected' => '2 Hari'],
            ['hours' => 72, 'expected' => '3 Hari'],
            // Custom manual values:
            ['hours' => 1.5, 'expected' => '1.5 Jam'],
            ['hours' => 10, 'expected' => '10 Jam'],
            ['hours' => 96, 'expected' => '4 Hari'],
        ];

        foreach ($testCases as $case) {
            $hours = $case['hours'];
            $expectedDisplay = $case['expected'];
            // 1. Ticket
            $ticket = Ticket::create([
                'title' => "Ticket for {$hours}h",
                'priority' => 'medium',
                'estimated_hours' => $hours,
                'status' => 'open',
            ]);
            $this->assertEquals($expectedDisplay, $ticket->formatEstimatedDuration());
            $slaService->initializeSla($ticket, force: true);
            $this->assertEquals((int) round($hours * 60), $ticket->fresh()->sla_target_minutes);

            // 2. Installation
            $inst = Installation::create([
                'customer_name' => "Customer {$hours}h",
                'scheduled_date' => now()->toDateString(),
                'scheduled_time' => '09:00',
                'estimated_hours' => $hours,
                'status' => 'scheduled',
            ]);
            $this->assertEquals($expectedDisplay, $inst->formatEstimatedDuration());
            $slaService->initializeSla($inst, force: true);
            $this->assertEquals((int) round($hours * 60), $inst->fresh()->sla_target_minutes);

            // 3. Maintenance
            $maint = SupportMaintenance::create([
                'title' => "Maint {$hours}h",
                'type' => 'preventive',
                'priority' => 'low',
                'scheduled_date' => now()->toDateString(),
                'scheduled_time' => '08:00',
                'estimated_hours' => $hours,
                'status' => 'scheduled',
            ]);
            $this->assertEquals($expectedDisplay, $maint->formatEstimatedDuration());
            $slaService->initializeSla($maint, force: true);
            $this->assertEquals((int) round($hours * 60), $maint->fresh()->sla_target_minutes);

            // 4. Workforce WorkOrder
            $wo = \App\Models\Workforce\WorkOrder::create([
                'uuid' => (string) \Illuminate\Support\Str::uuid(),
                'title' => "WO {$hours}h",
                'type' => 'installation',
                'priority' => 'medium',
                'estimated_hours' => $hours,
                'status' => 'pending',
            ]);
            $this->assertEquals($expectedDisplay, $wo->formatEstimatedDuration());
            $slaService->initializeSla($wo, force: true);
            $this->assertEquals((int) round($hours * 60), $wo->fresh()->sla_target_minutes);
        }
    }
}
