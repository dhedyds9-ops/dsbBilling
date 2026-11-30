<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce;

use App\Models\Company;
use App\Models\Master\Branch;
use App\Models\User;
use App\Models\Workforce\WorkOrder;
use App\Services\Workforce\WorkOrderStateMachine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * PHASE 6: WorkOrder State Machine Standardization & Lifecycle Test Suite.
 *
 * Menguji 15 status operasional standar:
 * DRAFT, OPEN, VERIFIED, ASSIGNED, ACCEPTED, ON_THE_WAY, CHECKED_IN, IN_PROGRESS,
 * PENDING, SUBMITTED, QC_REVIEW, REVISION, COMPLETED, CLOSED, CANCELLED.
 */
class WorkOrderStateMachineStandardizationTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;
    protected Branch $branch;
    protected User $supervisor;
    protected User $technician;
    protected User $otherTechnician;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::factory()->create();
        $this->branch = Branch::factory()->create(['company_id' => $this->company->id]);

        $this->supervisor = User::factory()->create([
            'company_id' => $this->company->id,
            'branch_id' => $this->branch->id,
            'job_function' => 'NOC',
            'role' => 'noc',
        ]);

        $this->technician = User::factory()->create([
            'company_id' => $this->company->id,
            'branch_id' => $this->branch->id,
            'job_function' => 'technician',
            'role' => 'technician',
        ]);

        $this->otherTechnician = User::factory()->create([
            'company_id' => $this->company->id,
            'branch_id' => $this->branch->id,
            'job_function' => 'technician',
            'role' => 'technician',
        ]);
    }

    public function test_all_15_operational_lifecycle_statuses_defined_with_labels_and_colors(): void
    {
        $expectedStatuses = [
            'draft',
            'open',
            'verified',
            'assigned',
            'accepted',
            'on_the_way',
            'checked_in',
            'in_progress',
            'pending',
            'submitted',
            'qc_review',
            'revision',
            'completed',
            'closed',
            'cancelled',
        ];

        $statuses = WorkOrderStateMachine::getStatuses();

        $this->assertCount(15, $statuses);
        foreach ($expectedStatuses as $expected) {
            $this->assertContains($expected, $statuses);
            $label = WorkOrderStateMachine::getStatusLabel($expected);
            $this->assertNotEmpty($label, "Status {$expected} harus memiliki label human-readable.");
            $color = WorkOrderStateMachine::getBadgeColor($expected);
            $this->assertNotEmpty($color, "Status {$expected} harus memiliki warna badge.");
        }

        $this->assertTrue(WorkOrderStateMachine::isTerminal('closed'));
        $this->assertTrue(WorkOrderStateMachine::isTerminal('cancelled'));
        $this->assertFalse(WorkOrderStateMachine::isTerminal('in_progress'));
        $this->assertFalse(WorkOrderStateMachine::isTerminal('pending'));
    }

    public function test_normalize_status_handles_all_variants_and_legacy_mappings(): void
    {
        $this->assertEquals(WorkOrderStateMachine::STATUS_PENDING, WorkOrderStateMachine::normalizeStatus('pending'));
        $this->assertEquals(WorkOrderStateMachine::STATUS_OPEN, WorkOrderStateMachine::normalizeStatus('unassigned'));
        $this->assertEquals(WorkOrderStateMachine::STATUS_OPEN, WorkOrderStateMachine::normalizeStatus('new'));
        $this->assertEquals(WorkOrderStateMachine::STATUS_ON_THE_WAY, WorkOrderStateMachine::normalizeStatus('otw'));
        $this->assertEquals(WorkOrderStateMachine::STATUS_CHECKED_IN, WorkOrderStateMachine::normalizeStatus('checkin'));
        $this->assertEquals(WorkOrderStateMachine::STATUS_IN_PROGRESS, WorkOrderStateMachine::normalizeStatus('progress'));
        $this->assertEquals(WorkOrderStateMachine::STATUS_QC_REVIEW, WorkOrderStateMachine::normalizeStatus('pending_approval'));
        $this->assertEquals(WorkOrderStateMachine::STATUS_REVISION, WorkOrderStateMachine::normalizeStatus('rejected'));
        $this->assertEquals(WorkOrderStateMachine::STATUS_AUTO_CLOSED, WorkOrderStateMachine::normalizeStatus('autoclosed'));
        $this->assertEquals(WorkOrderStateMachine::STATUS_CANCELLED, WorkOrderStateMachine::normalizeStatus('canceled'));
    }

    public function test_terminal_states_cannot_transition_to_any_status(): void
    {
        $closedWo = WorkOrder::create([
            'company_id' => $this->company->id,
            'branch_id' => $this->branch->id,
            'title' => 'Closed WO',
            'status' => WorkOrderStateMachine::STATUS_CLOSED,
            'assigned_to' => $this->technician->id,
        ]);

        $this->assertEmpty(WorkOrderStateMachine::getAllowedTransitions(WorkOrderStateMachine::STATUS_CLOSED));
        $this->assertFalse(WorkOrderStateMachine::canTransition('closed', 'in_progress', $this->supervisor, $closedWo));

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage("merupakan status terminal (akhir)");
        WorkOrderStateMachine::validateTransition('closed', 'open', $this->supervisor, $closedWo);
    }

    public function test_cancelled_state_cannot_transition_to_any_status(): void
    {
        $cancelledWo = WorkOrder::create([
            'company_id' => $this->company->id,
            'branch_id' => $this->branch->id,
            'title' => 'Cancelled WO',
            'status' => WorkOrderStateMachine::STATUS_CANCELLED,
            'assigned_to' => $this->technician->id,
        ]);

        $this->assertEmpty(WorkOrderStateMachine::getAllowedTransitions(WorkOrderStateMachine::STATUS_CANCELLED));
        $this->assertFalse(WorkOrderStateMachine::canTransition('cancelled', 'open', $this->supervisor, $cancelledWo));

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage("merupakan status terminal (akhir)");
        WorkOrderStateMachine::validateTransition('cancelled', 'in_progress', $this->supervisor, $cancelledWo);
    }

    public function test_technician_cannot_cancel_work_order(): void
    {
        $wo = WorkOrder::create([
            'company_id' => $this->company->id,
            'branch_id' => $this->branch->id,
            'title' => 'Assigned WO',
            'status' => WorkOrderStateMachine::STATUS_IN_PROGRESS,
            'assigned_to' => $this->technician->id,
        ]);

        $canCancel = WorkOrderStateMachine::canTransition(
            WorkOrderStateMachine::STATUS_IN_PROGRESS,
            WorkOrderStateMachine::STATUS_CANCELLED,
            $this->technician,
            $wo
        );
        $this->assertFalse($canCancel);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage("Teknisi tidak memiliki kewenangan membatalkan SPK");
        WorkOrderStateMachine::validateTransition(
            WorkOrderStateMachine::STATUS_IN_PROGRESS,
            WorkOrderStateMachine::STATUS_CANCELLED,
            $this->technician,
            $wo
        );
    }

    public function test_technician_cannot_directly_complete_or_close_work_order(): void
    {
        $wo = WorkOrder::create([
            'company_id' => $this->company->id,
            'branch_id' => $this->branch->id,
            'title' => 'In Progress WO',
            'status' => WorkOrderStateMachine::STATUS_IN_PROGRESS,
            'assigned_to' => $this->technician->id,
        ]);

        $canComplete = WorkOrderStateMachine::canTransition(
            WorkOrderStateMachine::STATUS_IN_PROGRESS,
            WorkOrderStateMachine::STATUS_COMPLETED,
            $this->technician,
            $wo
        );
        $this->assertFalse($canComplete);

        $canClose = WorkOrderStateMachine::canTransition(
            WorkOrderStateMachine::STATUS_IN_PROGRESS,
            WorkOrderStateMachine::STATUS_CLOSED,
            $this->technician,
            $wo
        );
        $this->assertFalse($canClose);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage("tidak dapat langsung ditandai CLOSED/COMPLETED oleh teknisi");
        WorkOrderStateMachine::validateTransition(
            WorkOrderStateMachine::STATUS_SUBMITTED,
            WorkOrderStateMachine::STATUS_COMPLETED,
            $this->technician,
            $wo
        );
    }

    public function test_supervisor_can_cancel_with_mandatory_reason(): void
    {
        $wo = WorkOrder::create([
            'company_id' => $this->company->id,
            'branch_id' => $this->branch->id,
            'title' => 'Open WO',
            'status' => WorkOrderStateMachine::STATUS_OPEN,
        ]);

        // Cancel tanpa alasan harus gagal
        try {
            WorkOrderStateMachine::validateTransition(
                WorkOrderStateMachine::STATUS_OPEN,
                WorkOrderStateMachine::STATUS_CANCELLED,
                $this->supervisor,
                $wo,
                ['cancellation_reason' => '']
            );
            $this->fail('Harusnya gagal membatalkan tanpa alasan');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Pembatalan SPK (Cancelled) wajib menyertakan alasan pembatalan', $e->getMessage());
        }

        // Cancel dengan alasan harus berhasil
        WorkOrderStateMachine::validateTransition(
            WorkOrderStateMachine::STATUS_OPEN,
            WorkOrderStateMachine::STATUS_CANCELLED,
            $this->supervisor,
            $wo,
            ['cancellation_reason' => 'Pelanggan membatalkan pesanan karena pindah domisili']
        );
        $this->assertTrue(true);
    }

    public function test_transition_to_pending_requires_mandatory_delay_reason(): void
    {
        $wo = WorkOrder::create([
            'company_id' => $this->company->id,
            'branch_id' => $this->branch->id,
            'title' => 'In Progress WO',
            'status' => WorkOrderStateMachine::STATUS_IN_PROGRESS,
            'assigned_to' => $this->technician->id,
        ]);

        // Transisi ke PENDING tanpa notes / pending_reason harus ditolak
        try {
            WorkOrderStateMachine::validateTransition(
                WorkOrderStateMachine::STATUS_IN_PROGRESS,
                WorkOrderStateMachine::STATUS_PENDING,
                $this->technician,
                $wo,
                ['notes' => '']
            );
            $this->fail('Harusnya gagal tunda SPK tanpa catatan alasan');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Penundaan SPK (Pending) wajib menyertakan alasan penundaan', $e->getMessage());
        }

        // Transisi ke PENDING dengan alasan harus berhasil
        WorkOrderStateMachine::validateTransition(
            WorkOrderStateMachine::STATUS_IN_PROGRESS,
            WorkOrderStateMachine::STATUS_PENDING,
            $this->technician,
            $wo,
            ['notes' => 'Hujan lebat disertai petir di lokasi, pekerjaan ditunda demi keselamatan']
        );
        $this->assertTrue(true);
    }

    public function test_transition_to_revision_requires_mandatory_revision_reason(): void
    {
        $wo = WorkOrder::create([
            'company_id' => $this->company->id,
            'branch_id' => $this->branch->id,
            'title' => 'Submitted WO',
            'status' => WorkOrderStateMachine::STATUS_SUBMITTED,
            'assigned_to' => $this->technician->id,
        ]);

        // Transisi ke REVISION tanpa catatan harus ditolak
        try {
            WorkOrderStateMachine::validateTransition(
                WorkOrderStateMachine::STATUS_SUBMITTED,
                WorkOrderStateMachine::STATUS_REVISION,
                $this->supervisor,
                $wo,
                ['rejection_reason' => '']
            );
            $this->fail('Harusnya gagal meminta revisi tanpa alasan');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Pengembalian revisi SPK (Revision) wajib menyertakan catatan revisi', $e->getMessage());
        }

        // Transisi ke REVISION dengan catatan harus berhasil
        WorkOrderStateMachine::validateTransition(
            WorkOrderStateMachine::STATUS_SUBMITTED,
            WorkOrderStateMachine::STATUS_REVISION,
            $this->supervisor,
            $wo,
            ['rejection_reason' => 'Foto bukti redaman optical power tidak jelas, harap ambil ulang']
        );
        $this->assertTrue(true);
    }

    public function test_unassigned_technician_cannot_transition_work_order(): void
    {
        $wo = WorkOrder::create([
            'company_id' => $this->company->id,
            'branch_id' => $this->branch->id,
            'title' => 'Assigned WO',
            'status' => WorkOrderStateMachine::STATUS_ASSIGNED,
            'assigned_to' => $this->technician->id,
        ]);

        $canAccept = WorkOrderStateMachine::canTransition(
            WorkOrderStateMachine::STATUS_ASSIGNED,
            WorkOrderStateMachine::STATUS_ACCEPTED,
            $this->otherTechnician,
            $wo
        );
        $this->assertFalse($canAccept);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Anda tidak memiliki hak untuk mengubah status SPK ini');
        WorkOrderStateMachine::validateTransition(
            WorkOrderStateMachine::STATUS_ASSIGNED,
            WorkOrderStateMachine::STATUS_ACCEPTED,
            $this->otherTechnician,
            $wo
        );
    }

    public function test_supervisor_can_transition_submitted_to_completed_and_closed(): void
    {
        $wo = WorkOrder::create([
            'company_id' => $this->company->id,
            'branch_id' => $this->branch->id,
            'title' => 'Submitted WO',
            'status' => WorkOrderStateMachine::STATUS_SUBMITTED,
            'assigned_to' => $this->technician->id,
        ]);

        // Supervisor approves to COMPLETED
        $canComplete = WorkOrderStateMachine::canTransition(
            WorkOrderStateMachine::STATUS_SUBMITTED,
            WorkOrderStateMachine::STATUS_COMPLETED,
            $this->supervisor,
            $wo
        );
        $this->assertTrue($canComplete);

        WorkOrderStateMachine::validateTransition(
            WorkOrderStateMachine::STATUS_SUBMITTED,
            WorkOrderStateMachine::STATUS_COMPLETED,
            $this->supervisor,
            $wo
        );

        // Supervisor closes from COMPLETED to CLOSED
        $canClose = WorkOrderStateMachine::canTransition(
            WorkOrderStateMachine::STATUS_COMPLETED,
            WorkOrderStateMachine::STATUS_CLOSED,
            $this->supervisor,
            $wo
        );
        $this->assertTrue($canClose);

        WorkOrderStateMachine::validateTransition(
            WorkOrderStateMachine::STATUS_COMPLETED,
            WorkOrderStateMachine::STATUS_CLOSED,
            $this->supervisor,
            $wo
        );
        $this->assertTrue(true);
    }

    public function test_mobile_api_status_transition_enforces_pending_reason_and_supervisor_closure(): void
    {
        $wo = WorkOrder::create([
            'company_id' => $this->company->id,
            'branch_id' => $this->branch->id,
            'title' => 'API In Progress WO',
            'status' => WorkOrderStateMachine::STATUS_IN_PROGRESS,
            'assigned_to' => $this->technician->id,
        ]);

        // 1. Teknisi mencoba pending tanpa alasan -> HTTP 422
        $resPendingFail = $this->actingAs($this->technician, 'sanctum')
            ->postJson("/api/mobile/workforce/work-orders/{$wo->id}/status", [
                'status' => 'pending',
                'notes' => '',
            ]);
        $resPendingFail->assertStatus(422)
            ->assertJson([
                'success' => false,
            ]);
        $this->assertStringContainsString('alasan penundaan', $resPendingFail->json('message'));

        // 2. Teknisi pending dengan catatan -> HTTP 200
        $resPendingSuccess = $this->actingAs($this->technician, 'sanctum')
            ->postJson("/api/mobile/workforce/work-orders/{$wo->id}/status", [
                'status' => 'pending',
                'notes' => 'Pelanggan tidak ada di rumah, menunggu konfirmasi pihak keluarga',
            ]);
        $resPendingSuccess->assertStatus(200)
            ->assertJson([
                'success' => true,
                'status' => 'pending',
            ]);
        $this->assertEquals('pending', $wo->fresh()->status);

        // 3. Teknisi mencoba menutup langsung (closed) -> HTTP 422
        $resCloseTech = $this->actingAs($this->technician, 'sanctum')
            ->postJson("/api/mobile/workforce/work-orders/{$wo->id}/status", [
                'status' => 'closed',
            ]);
        $resCloseTech->assertStatus(422);

        // 4. Ubah ke COMPLETED via supervisor
        $wo->update(['status' => WorkOrderStateMachine::STATUS_COMPLETED]);

        // 5. Supervisor menutup resmi (closed) -> HTTP 200
        $resCloseSupervisor = $this->actingAs($this->supervisor, 'sanctum')
            ->postJson("/api/mobile/workforce/work-orders/{$wo->id}/close");
        $resCloseSupervisor->assertStatus(200)
            ->assertJson([
                'success' => true,
                'status' => 'closed',
            ]);
        $this->assertEquals('closed', $wo->fresh()->status);
    }
}
