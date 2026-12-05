<?php

declare(strict_types=1);

namespace Tests\Feature\Support;

use App\Models\CRM\Customer;
use App\Models\Master\Branch;
use App\Models\Support\Ticket;
use App\Models\User;
use App\Models\Workforce\WorkOrder;
use App\Services\Support\TicketService;
use App\Services\Workforce\UnifiedFieldService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TicketSopStandardizationTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $branchA;
    protected Branch $branchB;
    protected User $adminUser;
    protected User $technicianA;
    protected User $technicianB;
    protected Customer $customerA;
    protected Customer $customerB;
    protected TicketService $ticketService;
    protected UnifiedFieldService $fieldService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branchA = Branch::create([
            'name' => 'Cabang Jakarta Selatan',
            'code' => 'JS01',
            'is_active' => true,
        ]);

        $this->branchB = Branch::create([
            'name' => 'Cabang Bandung',
            'code' => 'BDG01',
            'is_active' => true,
        ]);

        $this->adminUser = User::factory()->create([
            'name' => 'NOC Admin Lead',
            'email' => 'noc@dsbilling.test',
            'branch_id' => $this->branchA->id,
            'job_function' => 'admin',
        ]);

        $this->technicianA = User::factory()->create([
            'name' => 'Budi Teknisi Jakarta',
            'email' => 'budi@dsbilling.test',
            'branch_id' => $this->branchA->id,
            'job_function' => 'technician',
        ]);

        $this->technicianB = User::factory()->create([
            'name' => 'Asep Teknisi Bandung',
            'email' => 'asep@dsbilling.test',
            'branch_id' => $this->branchB->id,
            'job_function' => 'technician',
        ]);

        $this->customerA = Customer::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Pelanggan Jakarta 1',
            'code' => 'CUST-JKT-001',
            'phone' => '081234567891',
            'branch_id' => $this->branchA->id,
            'status' => 'active',
        ]);

        $this->customerB = Customer::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Pelanggan Bandung 1',
            'code' => 'CUST-BDG-001',
            'phone' => '081234567892',
            'branch_id' => $this->branchB->id,
            'status' => 'active',
        ]);

        $this->ticketService = app(TicketService::class);
        $this->fieldService = app(UnifiedFieldService::class);

        \App\Models\Workforce\Attendance::create([
            'technician_id' => $this->technicianA->id,
            'date' => \Carbon\Carbon::today(),
            'checked_in_at' => \Carbon\Carbon::now()->subHour(),
            'checked_out_at' => null,
            'status' => \Src\Domain\Workforce\Enums\AttendanceStatus::CHECKED_IN,
        ]);

        \App\Models\Workforce\Attendance::create([
            'technician_id' => $this->technicianB->id,
            'date' => \Carbon\Carbon::today(),
            'checked_in_at' => \Carbon\Carbon::now()->subHour(),
            'checked_out_at' => null,
            'status' => \Src\Domain\Workforce\Enums\AttendanceStatus::CHECKED_IN,
        ]);
    }

    public function test_ticket_creation_with_standard_categories_and_sla_preset(): void
    {
        $ticket = Ticket::create([
            'ticket_code' => 'TKT-' . strtoupper(Str::random(6)),
            'title' => 'Indikator LOS Merah Menyala',
            'description' => 'Redaman putus total sejak hujan badai',
            'customer_id' => $this->customerA->id,
            'branch_id' => $this->branchA->id,
            'category' => 'los',
            'priority' => 'high',
            'status' => 'open',
            'assigned_to' => $this->technicianA->id,
        ]);

        $spk = $this->fieldService->syncTicketToWorkOrder($ticket);

        $this->assertNotNull($spk);
        $this->assertEquals('los', $ticket->category);
        $this->assertEquals('high', $ticket->priority);
        // Default SLA for high priority is 8 hours (480 minutes)
        $this->assertNotNull($spk->sla_due_at);
        $this->assertEquals(480, $spk->sla_target_minutes);
    }

    public function test_preliminary_diagnosis_stores_data_and_syncs_to_spk(): void
    {
        $ticket = Ticket::create([
            'ticket_code' => 'TKT-' . strtoupper(Str::random(6)),
            'title' => 'Internet Sering Putus RTO',
            'description' => 'Pelanggan komplain streaming putus-putus',
            'customer_id' => $this->customerA->id,
            'branch_id' => $this->branchA->id,
            'category' => 'slow_internet',
            'priority' => 'medium',
            'status' => 'open',
            'assigned_to' => $this->technicianA->id,
        ]);

        $diagnosisData = [
            'ont_status' => 'online',
            'optical_rx' => -27.8,
            'pppoe_status' => 'authenticated',
            'preliminary_cause' => 'Bending pada patchcord pelanggan',
            'recommended_action' => 'Kunjungan teknisi penggantian patchcord',
        ];

        $updatedTicket = $this->ticketService->preliminaryDiagnosis($ticket, $diagnosisData, $this->adminUser->id);

        $this->assertNotNull($updatedTicket->preliminary_diagnosis);
        $this->assertEquals('online', $updatedTicket->preliminary_diagnosis['ont_status']);
        $this->assertEquals(-27.8, $updatedTicket->preliminary_diagnosis['optical_rx']);

        // Assert SPK notes contains diagnosis notes
        $spk = WorkOrder::where('ticket_id', $ticket->id)->first();
        $this->assertNotNull($spk);
        $this->assertStringContainsString('DIAGNOSIS AWAL NOC', $spk->notes);
    }

    public function test_mass_outage_aggregation_updates_all_affected_tickets(): void
    {
        $ticket1 = Ticket::create([
            'ticket_code' => 'TKT-' . strtoupper(Str::random(6)),
            'title' => 'LOS Massal Cluster Mawar',
            'customer_id' => $this->customerA->id,
            'branch_id' => $this->branchA->id,
            'category' => 'los',
            'priority' => 'medium',
            'status' => 'open',
        ]);

        $ticket2 = Ticket::create([
            'ticket_code' => 'TKT-' . strtoupper(Str::random(6)),
            'title' => 'LOS Massal Cluster Melati',
            'customer_id' => $this->customerA->id,
            'branch_id' => $this->branchA->id,
            'category' => 'los',
            'priority' => 'medium',
            'status' => 'open',
        ]);

        $result = $this->ticketService->markMassOutage(
            [$ticket1->id, $ticket2->id],
            'Kabel FO Feeder Putus ditabrak crane kontainer',
            null,
            $this->adminUser->id
        );

        $this->assertEquals(2, $result['affected_count']);

        $ticket1Fresh = $ticket1->fresh();
        $ticket2Fresh = $ticket2->fresh();

        $this->assertTrue((bool)$ticket1Fresh->is_mass_outage);
        $this->assertTrue((bool)$ticket2Fresh->is_mass_outage);
        $this->assertEquals('mass_outage', $ticket1Fresh->category);
        $this->assertEquals('urgent', $ticket1Fresh->priority);
        $this->assertEquals(2, $ticket1Fresh->affected_onu_count);
    }

    public function test_technician_accept_assignment_api(): void
    {
        $ticket = Ticket::create([
            'ticket_code' => 'TKT-' . strtoupper(Str::random(6)),
            'title' => 'Modem Mati Terkena Petir',
            'customer_id' => $this->customerA->id,
            'branch_id' => $this->branchA->id,
            'category' => 'onu_offline',
            'priority' => 'high',
            'status' => 'assigned',
            'assigned_to' => $this->technicianA->id,
        ]);

        $spk = $this->fieldService->syncTicketToWorkOrder($ticket);
        $spk->update(['status' => 'assigned', 'assigned_to' => $this->technicianA->id]);

        Sanctum::actingAs($this->technicianA, ['*']);

        $response = $this->postJson("/api/mobile/workforce/work-orders/{$spk->id}/accept", [
            'notes' => 'Siap berangkat ke lokasi pelanggan',
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'status' => 'accepted',
            ]);

        $spkFresh = $spk->fresh();
        $this->assertEquals('accepted', $spkFresh->status);
        $this->assertNotNull($spkFresh->acknowledged_at);
        $this->assertEquals($this->technicianA->id, $spkFresh->acknowledged_by);

        // Check Ticket sync
        $ticketFresh = $ticket->fresh();
        $this->assertNotNull($ticketFresh->acknowledged_at);
    }

    public function test_technician_reject_assignment_api_with_reason(): void
    {
        $ticket = Ticket::create([
            'ticket_code' => 'TKT-' . strtoupper(Str::random(6)),
            'title' => 'Dropcore Tertimpa Dahan Pohon',
            'customer_id' => $this->customerA->id,
            'branch_id' => $this->branchA->id,
            'category' => 'dropcore',
            'priority' => 'high',
            'status' => 'assigned',
            'assigned_to' => $this->technicianA->id,
        ]);

        $spk = $this->fieldService->syncTicketToWorkOrder($ticket);
        $spk->update(['status' => 'assigned', 'assigned_to' => $this->technicianA->id]);

        Sanctum::actingAs($this->technicianA, ['*']);

        $response = $this->postJson("/api/mobile/workforce/work-orders/{$spk->id}/reject", [
            'reason' => 'Sedang menangani insiden backbone di site BSD',
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'status' => 'open',
            ]);

        $spkFresh = $spk->fresh();
        $this->assertEquals('open', $spkFresh->status);
        $this->assertNull($spkFresh->assigned_to);
        $this->assertEquals('Sedang menangani insiden backbone di site BSD', $spkFresh->rejection_reason);

        // Check Ticket sync
        $ticketFresh = $ticket->fresh();
        $this->assertEquals('Sedang menangani insiden backbone di site BSD', $ticketFresh->rejection_reason);
        $this->assertNull($ticketFresh->assigned_to);
    }

    public function test_technician_reject_requires_reason(): void
    {
        $ticket = Ticket::create([
            'ticket_code' => 'TKT-' . strtoupper(Str::random(6)),
            'title' => 'Dropcore Tertimpa Dahan Pohon',
            'customer_id' => $this->customerA->id,
            'branch_id' => $this->branchA->id,
            'category' => 'dropcore',
            'priority' => 'high',
            'status' => 'assigned',
            'assigned_to' => $this->technicianA->id,
        ]);

        $spk = $this->fieldService->syncTicketToWorkOrder($ticket);
        $spk->update(['status' => 'assigned', 'assigned_to' => $this->technicianA->id]);

        Sanctum::actingAs($this->technicianA, ['*']);

        $response = $this->postJson("/api/mobile/workforce/work-orders/{$spk->id}/reject", [
            // empty reason
        ]);

        $response->assertStatus(422);
    }

    public function test_work_order_completion_with_root_cause_and_resolution_code(): void
    {
        $ticket = Ticket::create([
            'ticket_code' => 'TKT-' . strtoupper(Str::random(6)),
            'title' => 'Internet Loss Redaman drop',
            'customer_id' => $this->customerA->id,
            'branch_id' => $this->branchA->id,
            'category' => 'dropcore',
            'priority' => 'medium',
            'status' => 'in_progress',
            'assigned_to' => $this->technicianA->id,
        ]);

        $spk = $this->fieldService->syncTicketToWorkOrder($ticket);
        $spk->update([
            'status' => 'in_progress',
            'assigned_to' => $this->technicianA->id,
            'evidence_photos' => ['https://img.test/evidence1.jpg'],
        ]);

        Sanctum::actingAs($this->technicianA, ['*']);

        $response = $this->postJson("/api/mobile/workforce/work-orders/{$spk->id}/status", [
            'status' => 'pending_approval',
            'root_cause' => 'fiber_cut_dropcore',
            'resolution_code' => 'spliced_fiber',
            'notes' => 'Penyambungan core dropcore menggunakan SOC fusion splicer berhasil',
        ]);

        $response->assertStatus(200);

        $spkFresh = $spk->fresh();
        $this->assertEquals('fiber_cut_dropcore', $spkFresh->root_cause);
        $this->assertEquals('spliced_fiber', $spkFresh->resolution_code);

        $ticketFresh = $ticket->fresh();
        $this->assertEquals('fiber_cut_dropcore', $ticketFresh->root_cause);
        $this->assertEquals('spliced_fiber', $ticketFresh->resolution_code);
    }

    public function test_ticket_options_api_returns_standard_presets(): void
    {
        Sanctum::actingAs($this->technicianA, ['*']);

        $response = $this->getJson('/api/mobile/workforce/tickets/options');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'data' => [
                    'categories',
                    'root_causes',
                    'resolution_codes',
                    'priorities',
                ],
            ]);

        $data = $response->json('data');
        $this->assertArrayHasKey('internet_down', $data['categories']);
        $this->assertArrayHasKey('los', $data['categories']);
        $this->assertArrayHasKey('fiber_cut_dropcore', $data['root_causes']);
        $this->assertArrayHasKey('spliced_fiber', $data['resolution_codes']);
    }

    public function test_tenant_isolation_on_ticket_sop_actions(): void
    {
        // Work order belongs to Branch B
        $ticket = Ticket::create([
            'ticket_code' => 'TKT-' . strtoupper(Str::random(6)),
            'title' => 'Bandung Ticket Only',
            'customer_id' => $this->customerB->id,
            'branch_id' => $this->branchB->id,
            'category' => 'los',
            'priority' => 'high',
            'status' => 'assigned',
            'assigned_to' => $this->technicianB->id,
        ]);

        $spk = $this->fieldService->syncTicketToWorkOrder($ticket);
        $spk->update(['status' => 'assigned', 'assigned_to' => $this->technicianB->id]);

        // Technician A (Branch A) attempts to accept/reject Bandung work order
        Sanctum::actingAs($this->technicianA, ['*']);

        $response = $this->postJson("/api/mobile/workforce/work-orders/{$spk->id}/accept");

        // Must be rejected (403 Forbidden or 404 depending on scope filtering)
        $this->assertContains($response->status(), [403, 404]);
    }

    public function test_ticket_claim_is_atomic_and_prevents_double_claim(): void
    {
        $ticket = Ticket::create([
            'ticket_code' => 'TKT-' . strtoupper(Str::random(6)),
            'title' => 'Gangguan LOS Belum Ditugaskan',
            'customer_id' => $this->customerA->id,
            'branch_id' => $this->branchA->id,
            'category' => 'los',
            'priority' => 'high',
            'status' => 'open',
            'assigned_to' => null,
        ]);

        // Klaim pertama berhasil: tiket menjadi milik teknisi & status naik ke in_progress.
        $claimed = $this->ticketService->claim($ticket->id, $this->technicianA->id, $this->technicianA->id);
        $this->assertEquals($this->technicianA->id, (int) $claimed->assigned_to);
        $this->assertEquals('in_progress', $claimed->status);
        $this->assertContains($this->technicianA->id, (array) $claimed->technician_ids);

        // Klaim kedua oleh teknisi lain ditolak (guard atomik — anti race condition).
        $this->expectException(\RuntimeException::class);
        $this->ticketService->claim($ticket->id, $this->technicianB->id, $this->technicianB->id);
    }

    public function test_ticket_claim_rejects_already_resolved_ticket(): void
    {
        $ticket = Ticket::create([
            'ticket_code' => 'TKT-' . strtoupper(Str::random(6)),
            'title' => 'Gangguan Selesai',
            'customer_id' => $this->customerA->id,
            'branch_id' => $this->branchA->id,
            'category' => 'los',
            'priority' => 'low',
            'status' => 'resolved',
            'assigned_to' => null,
        ]);

        $this->expectException(\RuntimeException::class);
        $this->ticketService->claim($ticket->id, $this->technicianA->id, $this->technicianA->id);
    }
}
