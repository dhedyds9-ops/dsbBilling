<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce;

use App\Models\CRM\Customer;
use App\Models\CRM\Installation;
use App\Models\Master\Branch;
use App\Models\Support\SupportMaintenance;
use App\Models\Support\Ticket;
use App\Models\User;
use App\Models\Workforce\WorkOrder;
use App\Services\Workforce\UnifiedFieldService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class UnifiedFieldServiceLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $branch;
    protected User $technician;
    protected Customer $customer;
    protected UnifiedFieldService $fieldService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::create([
            'name' => 'Cabang Tangerang',
            'code' => 'TGR',
            'is_active' => true,
        ]);

        $this->technician = User::factory()->create([
            'name' => 'Ahmad Teknisi',
            'branch_id' => $this->branch->id,
            'job_function' => 'technician',
        ]);

        $this->customer = Customer::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'PT Mitra Sejahtera',
            'code' => 'CUST-TGR-001',
            'phone' => '081234567890',
            'branch_id' => $this->branch->id,
            'status' => 'active',
        ]);

        $this->fieldService = app(UnifiedFieldService::class);
    }

    public function test_ticket_creation_and_update_triggers_unified_field_service_sync(): void
    {
        // 1. Create a ticket
        $ticket = Ticket::create([
            'ticket_code' => 'TKT-' . strtoupper(Str::random(6)),
            'title' => 'Kabel Dropcore Terjepit Pagar',
            'description' => 'Redaman drop ke -30 dBm karena kabel terjepit',
            'customer_id' => $this->customer->id,
            'branch_id' => $this->branch->id,
            'category' => 'troubleshooting',
            'priority' => 'high',
            'status' => 'open',
            'assigned_to' => $this->technician->id,
        ]);

        // 2. Assert 1:1 WorkOrder created by observer
        $workOrders = WorkOrder::where('source_type', 'ticket')
            ->where('source_id', $ticket->id)
            ->get();

        $this->assertCount(1, $workOrders);
        $wo = $workOrders->first();
        $this->assertEquals($ticket->id, $wo->ticket_id);
        $this->assertEquals($this->technician->id, $wo->assigned_to);
        $this->assertEquals('assigned', $wo->status);
        $this->assertEquals('high', $wo->priority);
        $this->assertEquals('TICKET-' . $ticket->id, $wo->idempotency_key);

        // 3. Update the ticket and assert update is idempotent (no duplicate created)
        $ticket->update([
            'status' => 'in_progress',
            'optical_power' => -18.75,
            'resolution_notes' => 'Kabel dipindahkan dari jepitan pagar',
        ]);

        $workOrdersAfterUpdate = WorkOrder::where('source_type', 'ticket')
            ->where('source_id', $ticket->id)
            ->get();

        $this->assertCount(1, $workOrdersAfterUpdate);
        $woUpdated = $workOrdersAfterUpdate->first();
        $this->assertEquals($wo->id, $woUpdated->id); // Same record preserved
        $this->assertEquals('in_progress', $woUpdated->status);
        $this->assertEquals(-18.75, (float) $woUpdated->optical_rx_power);
        $this->assertEquals('Kabel dipindahkan dari jepitan pagar', $woUpdated->notes);
    }

    public function test_installation_triggers_unified_field_service_sync(): void
    {
        $installation = Installation::create([
            'uuid' => (string) Str::uuid(),
            'branch_id' => $this->branch->id,
            'customer_id' => $this->customer->id,
            'assigned_to' => $this->technician->id,
            'status' => 'scheduled',
            'notes' => 'Tarik kabel 150 meter dari ODP-TGR-01',
            'priority' => 'medium',
        ]);

        $workOrders = WorkOrder::where('source_type', 'installation')
            ->where('source_id', $installation->id)
            ->get();

        $this->assertCount(1, $workOrders);
        $wo = $workOrders->first();
        $this->assertEquals('installation', $wo->type);
        $this->assertEquals($installation->id, $wo->installation_id);
        $this->assertEquals($this->customer->id, $wo->customer_id);
        $this->assertEquals('assigned', $wo->status);
        $this->assertEquals('INSTALLATION-' . $installation->id, $wo->idempotency_key);

        // Update installation to completed
        $installation->update([
            'status' => 'completed',
            'optical_power' => -19.10,
        ]);

        $workOrdersAfter = WorkOrder::where('source_type', 'installation')
            ->where('source_id', $installation->id)
            ->get();

        $this->assertCount(1, $workOrdersAfter);
        $woUpdated = $workOrdersAfter->first();
        $this->assertEquals('completed', $woUpdated->status);
        $this->assertEquals(-19.10, (float) $woUpdated->optical_rx_power);
    }

    public function test_maintenance_triggers_unified_field_service_sync(): void
    {
        $maintenance = SupportMaintenance::create([
            'branch_id' => $this->branch->id,
            'device_name' => 'Switch OLT ZTE C320 Core',
            'location_name' => 'POP Sudirman',
            'title' => 'Preventive Cleaning Port Fan OLT',
            'status' => 'scheduled',
            'assigned_to' => $this->technician->id,
            'priority' => 'high',
        ]);

        $workOrders = WorkOrder::where('source_type', 'maintenance')
            ->where('source_id', $maintenance->id)
            ->get();

        $this->assertCount(1, $workOrders);
        $wo = $workOrders->first();
        $this->assertEquals('maintenance', $wo->type);
        $this->assertEquals($maintenance->id, $wo->source_id);
        $this->assertEquals('assigned', $wo->status);
        $this->assertEquals('MAINTENANCE-' . $maintenance->id, $wo->idempotency_key);
    }

    public function test_reconcile_all_active_jobs_is_idempotent(): void
    {
        // Create an unlinked installation by disabling observers temporarily
        Installation::unsetEventDispatcher();
        $unlinkedInst = Installation::create([
            'uuid' => (string) Str::uuid(),
            'branch_id' => $this->branch->id,
            'customer_id' => $this->customer->id,
            'assigned_to' => $this->technician->id,
            'status' => 'pending',
        ]);

        $countBefore = WorkOrder::where('source_type', 'installation')
            ->where('source_id', $unlinkedInst->id)
            ->count();
        $this->assertEquals(0, $countBefore);

        // Run reconciliation
        $this->fieldService->reconcileAllActiveJobs($this->technician);

        // Assert now linked
        $countAfter = WorkOrder::where('source_type', 'installation')
            ->where('source_id', $unlinkedInst->id)
            ->count();
        $this->assertEquals(1, $countAfter);

        // Run reconciliation a second time to ensure idempotency
        $this->fieldService->reconcileAllActiveJobs($this->technician);

        $countIdempotent = WorkOrder::where('source_type', 'installation')
            ->where('source_id', $unlinkedInst->id)
            ->count();
        $this->assertEquals(1, $countIdempotent);
    }

    public function test_ticket_linked_to_installation_never_spawns_second_work_order_on_category_change(): void
    {
        // 1. Instalasi PSB → observer membuat 1 SPK Instalasi
        $installation = Installation::create([
            'uuid' => (string) Str::uuid(),
            'branch_id' => $this->branch->id,
            'customer_id' => $this->customer->id,
            'assigned_to' => $this->technician->id,
            'status' => 'scheduled',
            'priority' => 'medium',
        ]);

        // 2. Tiket PSB yang bertaut ke Instalasi
        $ticket = Ticket::create([
            'ticket_code' => 'TKT-' . strtoupper(Str::random(6)),
            'title' => 'Pasang Baru FTTH',
            'description' => 'Instalasi pasang baru pelanggan',
            'customer_id' => $this->customer->id,
            'branch_id' => $this->branch->id,
            'installation_id' => $installation->id,
            'category' => 'psb',
            'priority' => 'medium',
            'status' => 'open',
            'assigned_to' => $this->technician->id,
        ]);

        // Tiket yang bertaut Instalasi TIDAK boleh membuat SPK tiket terpisah.
        $this->assertEquals(0, WorkOrder::where('source_type', 'ticket')
            ->where('source_id', $ticket->id)->count());

        // 3. Kategori tiket diubah keluar dari psb/installation (edge case #2).
        $ticket->update(['category' => 'troubleshooting']);

        // Tetap hanya 1 SPK total, dan tetap diarahkan ke SPK Instalasi.
        $this->assertEquals(1, WorkOrder::count());
        $this->assertEquals(0, WorkOrder::where('source_type', 'ticket')
            ->where('source_id', $ticket->id)->count());

        $wo = WorkOrder::first();
        $this->assertEquals('installation', $wo->source_type);
        $this->assertEquals($installation->id, $wo->source_id);
        $this->assertEquals('INSTALLATION-' . $installation->id, $wo->idempotency_key);
    }
}
