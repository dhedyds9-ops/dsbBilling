<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce;

use App\Models\Master\Branch;
use App\Models\User;
use App\Models\Workforce\WorkOrder;
use App\Services\Workforce\AutoCloseRuleEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AutoCloseRuleEngineShadowModeTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $branch;
    protected User $technician;
    protected AutoCloseRuleEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::create([
            'name' => 'Cabang Pusat',
            'code' => 'JKT',
            'is_active' => true,
        ]);

        $this->technician = User::factory()->create([
            'name' => 'Teknisi 1',
            'branch_id' => $this->branch->id,
            'job_function' => 'technician',
        ]);

        $this->engine = app(AutoCloseRuleEngine::class);
    }

    public function test_critical_category_fails_auto_close_eligibility(): void
    {
        $criticalWo = WorkOrder::create([
            'uuid' => (string) Str::uuid(),
            'branch_id' => $this->branch->id,
            'title' => 'Perbaikan Backbone Fiber Optik Putus',
            'type' => 'backbone',
            'status' => 'qc_review',
            'optical_rx_power' => -18.50,
            'evidence_photos' => ['photo1.jpg', 'photo2.jpg'],
            'assigned_to' => $this->technician->id,
        ]);

        $eval = $this->engine->evaluate($criticalWo, ['mode' => AutoCloseRuleEngine::MODE_SHADOW]);

        $this->assertEquals(AutoCloseRuleEngine::RESULT_FAIL, $eval['decision']);
        $this->assertFalse($eval['is_eligible']);
        $this->assertFalse($eval['checks']['category']['passed']);
        $this->assertStringContainsString('pekerjaan kritis jaringan', $eval['checks']['category']['reason']);

        // In Shadow Mode, auto_close_status is shadow_fail
        $criticalWo->refresh();
        $this->assertEquals('shadow_fail', $criticalWo->auto_close_status);
        // Work order status must remain qc_review (not changed automatically)
        $this->assertEquals('qc_review', $criticalWo->status);
    }

    public function test_optical_power_outside_threshold_fails_evaluation(): void
    {
        // GPON threshold is -27.00 to -8.00 dBm; -31.50 is severely attenuated
        $badOpticalWo = WorkOrder::create([
            'uuid' => (string) Str::uuid(),
            'branch_id' => $this->branch->id,
            'title' => 'Troubleshooting Redaman Tinggi',
            'type' => 'troubleshooting',
            'status' => 'in_progress',
            'optical_rx_power' => -31.50,
            'evidence_photos' => ['photo1.jpg'],
            'assigned_to' => $this->technician->id,
        ]);

        $eval = $this->engine->evaluate($badOpticalWo);

        $this->assertEquals(AutoCloseRuleEngine::RESULT_FAIL, $eval['decision']);
        $this->assertFalse($eval['checks']['optical_power']['passed']);
        $this->assertStringContainsString('di luar batas toleransi', $eval['checks']['optical_power']['reason']);
    }

    public function test_missing_hardware_optical_reading_fails_evaluation(): void
    {
        // When hardware measurement is null/timeout, it must NEVER be considered PASS
        $missingOpticalWo = WorkOrder::create([
            'uuid' => (string) Str::uuid(),
            'branch_id' => $this->branch->id,
            'title' => 'Troubleshooting Layanan',
            'type' => 'troubleshooting',
            'status' => 'in_progress',
            'optical_rx_power' => null,
            'evidence_photos' => ['photo1.jpg'],
            'assigned_to' => $this->technician->id,
        ]);

        $eval = $this->engine->evaluate($missingOpticalWo);

        $this->assertEquals(AutoCloseRuleEngine::RESULT_FAIL, $eval['decision']);
        $this->assertFalse($eval['checks']['optical_power']['passed']);
        $this->assertStringContainsString('hardware timeout', $eval['checks']['optical_power']['reason']);
    }

    public function test_missing_evidence_photos_fails_evaluation(): void
    {
        $noPhotoWo = WorkOrder::create([
            'uuid' => (string) Str::uuid(),
            'branch_id' => $this->branch->id,
            'title' => 'Troubleshooting Rutin',
            'type' => 'troubleshooting',
            'status' => 'in_progress',
            'optical_rx_power' => -19.20,
            'evidence_photos' => [],
            'assigned_to' => $this->technician->id,
        ]);

        $eval = $this->engine->evaluate($noPhotoWo);

        $this->assertEquals(AutoCloseRuleEngine::RESULT_FAIL, $eval['decision']);
        $this->assertFalse($eval['checks']['documentation']['passed']);
        $this->assertStringContainsString('belum lengkap', $eval['checks']['documentation']['reason']);
    }

    public function test_routine_work_with_valid_parameters_evaluates_to_shadow_pass(): void
    {
        $validWo = WorkOrder::create([
            'uuid' => (string) Str::uuid(),
            'branch_id' => $this->branch->id,
            'title' => 'Pembersihan Patchcord Dropcore Pelanggan',
            'type' => 'maintenance',
            'status' => 'in_progress',
            'optical_rx_power' => -19.50,
            'evidence_photos' => ['photo_before.jpg', 'photo_after.jpg'],
            'assigned_to' => $this->technician->id,
        ]);

        $eval = $this->engine->evaluate($validWo, ['mode' => AutoCloseRuleEngine::MODE_SHADOW]);

        $this->assertEquals(AutoCloseRuleEngine::RESULT_PASS, $eval['decision']);
        $this->assertTrue($eval['is_eligible']);
        $this->assertTrue($eval['checks']['category']['passed']);
        $this->assertTrue($eval['checks']['optical_power']['passed']);
        $this->assertTrue($eval['checks']['documentation']['passed']);
        $this->assertTrue($eval['checks']['material_reconciliation']['passed']);

        // Check shadow persistence
        $validWo->refresh();
        $this->assertEquals('shadow_pass', $validWo->auto_close_status);
        $this->assertNotNull($validWo->auto_close_evaluated_at);
        $this->assertStringContainsString('Seluruh parameter teknis terpenuhi', $validWo->auto_close_notes);

        // Crucial Safety Gate: Work order status MUST NOT change to closed
        $this->assertEquals('in_progress', $validWo->status);
    }
}
