<?php

declare(strict_types=1);

namespace Tests\Unit\Workforce;

use App\Models\User;
use App\Models\Workforce\WorkOrder;
use App\Services\Workforce\WorkOrderStateMachine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class WorkOrderStateMachineTest extends TestCase
{
    use RefreshDatabase;

    public function test_normalize_status_maps_legacy_statuses_correctly(): void
    {
        $this->assertEquals(WorkOrderStateMachine::STATUS_PENDING, WorkOrderStateMachine::normalizeStatus('pending'));
        $this->assertEquals(WorkOrderStateMachine::STATUS_OPEN, WorkOrderStateMachine::normalizeStatus('unassigned'));
        $this->assertEquals(WorkOrderStateMachine::STATUS_ON_THE_WAY, WorkOrderStateMachine::normalizeStatus('otw'));
        $this->assertEquals(WorkOrderStateMachine::STATUS_CHECKED_IN, WorkOrderStateMachine::normalizeStatus('checkin'));
        $this->assertEquals(WorkOrderStateMachine::STATUS_IN_PROGRESS, WorkOrderStateMachine::normalizeStatus('progress'));
        $this->assertEquals(WorkOrderStateMachine::STATUS_QC_REVIEW, WorkOrderStateMachine::normalizeStatus('pending_approval'));
        $this->assertEquals(WorkOrderStateMachine::STATUS_REVISION, WorkOrderStateMachine::normalizeStatus('rejected'));
        $this->assertEquals(WorkOrderStateMachine::STATUS_AUTO_CLOSED, WorkOrderStateMachine::normalizeStatus('autoclosed'));
        $this->assertEquals(WorkOrderStateMachine::STATUS_CANCELLED, WorkOrderStateMachine::normalizeStatus('canceled'));
    }

    public function test_allowed_transitions_follow_strict_sop_lifecycle(): void
    {
        $openTransitions = WorkOrderStateMachine::getAllowedTransitions(WorkOrderStateMachine::STATUS_OPEN);
        $this->assertContains(WorkOrderStateMachine::STATUS_ASSIGNED, $openTransitions);
        $this->assertContains(WorkOrderStateMachine::STATUS_CANCELLED, $openTransitions);
        $this->assertNotContains(WorkOrderStateMachine::STATUS_COMPLETED, $openTransitions);

        $assignedTransitions = WorkOrderStateMachine::getAllowedTransitions(WorkOrderStateMachine::STATUS_ASSIGNED);
        $this->assertContains(WorkOrderStateMachine::STATUS_ACCEPTED, $assignedTransitions);
        $this->assertContains(WorkOrderStateMachine::STATUS_ON_THE_WAY, $assignedTransitions);
        $this->assertContains(WorkOrderStateMachine::STATUS_IN_PROGRESS, $assignedTransitions);
        $this->assertNotContains(WorkOrderStateMachine::STATUS_CLOSED, $assignedTransitions);

        $inProgressTransitions = WorkOrderStateMachine::getAllowedTransitions(WorkOrderStateMachine::STATUS_IN_PROGRESS);
        $this->assertContains(WorkOrderStateMachine::STATUS_SUBMITTED, $inProgressTransitions);
        $this->assertContains(WorkOrderStateMachine::STATUS_QC_REVIEW, $inProgressTransitions);
        $this->assertNotContains(WorkOrderStateMachine::STATUS_CLOSED, $inProgressTransitions);

        // Terminal states have no transitions
        $closedTransitions = WorkOrderStateMachine::getAllowedTransitions(WorkOrderStateMachine::STATUS_CLOSED);
        $this->assertEmpty($closedTransitions);

        $cancelledTransitions = WorkOrderStateMachine::getAllowedTransitions(WorkOrderStateMachine::STATUS_CANCELLED);
        $this->assertEmpty($cancelledTransitions);
    }

    public function test_technician_cannot_directly_complete_or_close_work_order(): void
    {
        $technician = User::factory()->create([
            'job_function' => 'technician',
        ]);

        $workOrder = WorkOrder::create([
            'status' => WorkOrderStateMachine::STATUS_IN_PROGRESS,
            'assigned_to' => $technician->id,
            'title' => 'Test WO',
        ]);

        // Technician cannot jump directly to COMPLETED or CLOSED
        $canComplete = WorkOrderStateMachine::canTransition(
            WorkOrderStateMachine::STATUS_IN_PROGRESS,
            WorkOrderStateMachine::STATUS_COMPLETED,
            $technician,
            $workOrder
        );
        $this->assertFalse($canComplete);

        $canClose = WorkOrderStateMachine::canTransition(
            WorkOrderStateMachine::STATUS_IN_PROGRESS,
            WorkOrderStateMachine::STATUS_CLOSED,
            $technician,
            $workOrder
        );
        $this->assertFalse($canClose);

        // Technician cannot cancel
        $canCancel = WorkOrderStateMachine::canTransition(
            WorkOrderStateMachine::STATUS_IN_PROGRESS,
            WorkOrderStateMachine::STATUS_CANCELLED,
            $technician,
            $workOrder
        );
        $this->assertFalse($canCancel);
    }

    public function test_technician_can_submit_for_qc_review(): void
    {
        $technician = User::factory()->create([
            'job_function' => 'technician',
        ]);

        $workOrder = WorkOrder::create([
            'status' => WorkOrderStateMachine::STATUS_IN_PROGRESS,
            'assigned_to' => $technician->id,
            'title' => 'Test WO',
        ]);

        $canSubmit = WorkOrderStateMachine::canTransition(
            WorkOrderStateMachine::STATUS_IN_PROGRESS,
            WorkOrderStateMachine::STATUS_SUBMITTED,
            $technician,
            $workOrder
        );
        $this->assertTrue($canSubmit);

        $canRequestApproval = WorkOrderStateMachine::canTransition(
            WorkOrderStateMachine::STATUS_IN_PROGRESS,
            WorkOrderStateMachine::STATUS_QC_REVIEW,
            $technician,
            $workOrder
        );
        $this->assertTrue($canRequestApproval);
    }

    public function test_unassigned_technician_cannot_transition_work_order(): void
    {
        $tech1 = User::factory()->create(['job_function' => 'technician']);
        $otherTechnician = User::factory()->create(['job_function' => 'technician']);

        $workOrder = WorkOrder::create([
            'status' => WorkOrderStateMachine::STATUS_ASSIGNED,
            'assigned_to' => $tech1->id,
            'technician_ids' => [$tech1->id],
            'title' => 'Test WO',
        ]);

        $canAccept = WorkOrderStateMachine::canTransition(
            WorkOrderStateMachine::STATUS_ASSIGNED,
            WorkOrderStateMachine::STATUS_ACCEPTED,
            $otherTechnician,
            $workOrder
        );
        $this->assertFalse($canAccept);
    }

    public function test_supervisor_can_approve_or_reject_qc_review(): void
    {
        $supervisor = User::factory()->create([
            'job_function' => 'NOC',
        ]);

        $workOrder = WorkOrder::create([
            'status' => WorkOrderStateMachine::STATUS_QC_REVIEW,
            'title' => 'Test WO',
        ]);

        // Supervisor can approve (COMPLETED)
        $canApprove = WorkOrderStateMachine::canTransition(
            WorkOrderStateMachine::STATUS_QC_REVIEW,
            WorkOrderStateMachine::STATUS_COMPLETED,
            $supervisor,
            $workOrder
        );
        $this->assertTrue($canApprove);

        // Supervisor can reject back to REVISION
        $canReject = WorkOrderStateMachine::canTransition(
            WorkOrderStateMachine::STATUS_QC_REVIEW,
            WorkOrderStateMachine::STATUS_REVISION,
            $supervisor,
            $workOrder
        );
        $this->assertTrue($canReject);
    }

    public function test_validate_transition_throws_exception_on_illegal_move(): void
    {
        $this->expectException(ValidationException::class);

        $technician = User::factory()->create(['job_function' => 'technician']);

        $workOrder = WorkOrder::create([
            'status' => WorkOrderStateMachine::STATUS_OPEN,
            'assigned_to' => $technician->id,
            'title' => 'Test WO',
        ]);

        // OPEN directly to CLOSED is illegal
        WorkOrderStateMachine::validateTransition(
            WorkOrderStateMachine::STATUS_OPEN,
            WorkOrderStateMachine::STATUS_CLOSED,
            $technician,
            $workOrder
        );
    }
}
