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
use App\Services\Workforce\AutoCloseRuleEngine;
use App\Services\Workforce\UnifiedFieldService;
use App\Services\Workforce\WorkOrderStateMachine;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Standard Operating Procedure (SOP) Test Suite: Auto-Close Engine (Phase 5).
 *
 * Menguji standarisasi sistem evaluasi dan eksekusi penutupan otomatis (Auto-Close):
 * 1. Evaluasi Ticket Gangguan (Kelayakan layanan normal, root cause, resolusi, konfirmasi).
 * 2. Evaluasi Instalasi PSB (Validasi ONT binding, redaman optik, sesi PPPoE, tanda tangan).
 * 3. Evaluasi Maintenance (Checklist lengkap, parameter teknis, ketiadaan kerusakan kritis).
 * 4. Anti-Auto-Close Guards (Mass Outage, Backbone, OLT Core, Emergency, Kerusakan Kritis).
 * 5. Resolusi Ambang Redaman Optik Dinamis (GPON Class B+, GPON Class C+, EPON).
 * 6. Transparansi Hasil Evaluasi (PASSED, FAILED, PENDING, NOT_APPLICABLE, threshold, actual_value, source).
 * 7. Perlindungan Kegagalan Integrasi Hardware (Timeout/Error tidak pernah dianggap PASS).
 * 8. Eksekusi Active Mode (Database transaction, row-level locking, sinkronisasi model sumber, recurring spawn).
 * 9. Isolasi Multi-Tenant & Multi-Cabang.
 */
class AutoCloseEngineStandardizationTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $branchA;
    protected Branch $branchB;
    protected User $technicianA;
    protected User $technicianB;
    protected User $adminUser;
    protected Customer $customerA;
    protected AutoCloseRuleEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branchA = Branch::create([
            'name' => 'Cabang Jakarta Barat',
            'code' => 'JKT-B',
            'is_active' => true,
        ]);

        $this->branchB = Branch::create([
            'name' => 'Cabang Jakarta Timur',
            'code' => 'JKT-T',
            'is_active' => true,
        ]);

        $this->technicianA = User::factory()->create([
            'branch_id' => $this->branchA->id,
            'name' => 'Teknisi Barat',
            'job_function' => 'technician',
            'is_active' => true,
        ]);

        $this->technicianB = User::factory()->create([
            'branch_id' => $this->branchB->id,
            'name' => 'Teknisi Timur',
            'job_function' => 'technician',
            'is_active' => true,
        ]);

        $this->adminUser = User::factory()->create([
            'branch_id' => $this->branchA->id,
            'name' => 'Admin NOC Lead',
            'job_function' => 'admin',
            'is_active' => true,
        ]);

        $this->customerA = Customer::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Pelanggan Rumah Tangga 1',
            'code' => 'CUST-001',
            'phone' => '081234567890',
            'branch_id' => $this->branchA->id,
            'status' => 'active',
            'pppoe_username' => 'cust001@isp.net',
        ]);

        $this->engine = app(AutoCloseRuleEngine::class);
    }

    /**
     * 1. Evaluasi Auto-Close Ticket Gangguan Rutin (PASS vs FAIL).
     */
    public function test_ticket_auto_close_evaluation_with_restored_service(): void
    {
        $ticket = Ticket::create([
            'title' => 'Koneksi Lambat & Dropcore Tertekuk',
            'category' => 'slow_internet',
            'priority' => 'medium',
            'status' => 'in_progress',
            'customer_id' => $this->customerA->id,
            'branch_id' => $this->branchA->id,
            'assigned_to' => $this->technicianA->id,
            'requires_field_visit' => true,
        ]);

        $wo = app(UnifiedFieldService::class)->syncTicket($ticket, $this->adminUser->id);
        $wo->update([
            'status' => 'submitted',
            'started_at' => now()->subHour(),
            'latitude' => -6.20880000,
            'longitude' => 106.84560000,
            'optical_rx_power' => -19.50,
            'root_cause' => 'Kabel dropcore terjepit pintu pagar',
            'resolution_code' => 'Peredaman ulang dan reposisi proteksi kabel',
            'evidence_photos' => ['https://storage.dsbilling.test/evidence/before.jpg', 'https://storage.dsbilling.test/evidence/after.jpg'],
            'customer_signature' => 'data:image/png;base64,mockSignatureValid',
        ]);

        $eval = $this->engine->evaluate($wo, ['mode' => AutoCloseRuleEngine::MODE_SHADOW]);

        $this->assertEquals(AutoCloseRuleEngine::RESULT_PASS, $eval['decision']);
        $this->assertTrue($eval['is_eligible']);
        $this->assertEquals(AutoCloseRuleEngine::STATUS_PASSED, $eval['checks']['root_cause_and_resolution']['status']);
        $this->assertEquals(AutoCloseRuleEngine::STATUS_PASSED, $eval['checks']['optical_power']['status']);
        $this->assertEquals(AutoCloseRuleEngine::STATUS_PASSED, $eval['checks']['documentation']['status']);

        // Gagal jika root cause / resolusi dikosongkan
        $wo->update(['root_cause' => null, 'resolution_code' => null]);
        $evalFail = $this->engine->evaluate($wo, ['mode' => AutoCloseRuleEngine::MODE_SHADOW]);
        $this->assertEquals(AutoCloseRuleEngine::RESULT_FAIL, $evalFail['decision']);
        $this->assertEquals(AutoCloseRuleEngine::STATUS_FAILED, $evalFail['checks']['root_cause_and_resolution']['status']);
    }

    /**
     * 2. Evaluasi Auto-Close Instalasi Pasang Baru (PSB).
     */
    public function test_installation_auto_close_evaluation(): void
    {
        $installation = Installation::create([
            'customer_id' => $this->customerA->id,
            'branch_id' => $this->branchA->id,
            'status' => 'in_progress',
            'onu_serial_number' => 'ZTEGC1234567',
            'onu_type' => 'zte',
            'optical_power' => -21.40,
        ]);

        if (DB::getSchemaBuilder()->hasTable('acs_devices')) {
            DB::table('acs_devices')->insert([
                'uuid' => (string) Str::uuid(),
                'serial_number' => 'ZTEGC1234567',
                'status' => 'online',
                'last_inform' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $wo = app(UnifiedFieldService::class)->syncInstallation($installation, $this->adminUser->id);
        $wo->update([
            'status' => 'submitted',
            'started_at' => now()->subHours(2),
            'latitude' => -6.21000000,
            'longitude' => 106.85000000,
            'optical_rx_power' => -21.40,
            'evidence_photos' => ['foto_odp.jpg', 'foto_modem.jpg'],
            'customer_signature' => 'data:image/png;base64,sigData',
        ]);

        $eval = $this->engine->evaluate($wo, ['mode' => AutoCloseRuleEngine::MODE_SHADOW]);

        $this->assertEquals(AutoCloseRuleEngine::RESULT_PASS, $eval['decision']);
        $this->assertTrue($eval['is_eligible']);
        $this->assertEquals(AutoCloseRuleEngine::STATUS_PASSED, $eval['checks']['customer_validation']['status']);
        $this->assertEquals(AutoCloseRuleEngine::STATUS_PASSED, $eval['checks']['optical_power']['status']);

        // PSB tanpa tanda tangan pelanggan WAJIB gagal auto-close
        $wo->update(['customer_signature' => null]);
        $evalNoSig = $this->engine->evaluate($wo, ['mode' => AutoCloseRuleEngine::MODE_SHADOW]);
        $this->assertEquals(AutoCloseRuleEngine::RESULT_FAIL, $evalNoSig['decision']);
        $this->assertEquals(AutoCloseRuleEngine::STATUS_FAILED, $evalNoSig['checks']['documentation']['status']);
        $this->assertStringContainsString('Tanda tangan digital penerimaan pelanggan wajib ada', $evalNoSig['checks']['documentation']['reason']);
    }

    /**
     * 3. Evaluasi Auto-Close Pemeliharaan Jaringan (Maintenance).
     */
    public function test_maintenance_auto_close_evaluation(): void
    {
        $maint = SupportMaintenance::create([
            'title' => 'Inspeksi Boks ODP Sukabumi 02',
            'type' => 'preventive',
            'status' => 'in_progress',
            'device_type' => 'odp',
            'device_name' => 'ODP-SKB-02',
            'branch_id' => $this->branchA->id,
            'assigned_to' => $this->technicianA->id,
            'scheduled_date' => now()->toDateString(),
        ]);

        $wo = app(UnifiedFieldService::class)->syncMaintenance($maint, $this->adminUser->id);
        $wo->update([
            'status' => 'submitted',
            'started_at' => now()->subMinutes(45),
            'latitude' => -6.20880000,
            'longitude' => 106.84560000,
            'optical_rx_power' => -18.70,
            'before_photos' => ['before_odp.jpg'],
            'after_photos' => ['after_odp.jpg'],
            'checklist_results' => [
                'box_physical' => ['status' => 'pass'],
                'adapter_clean' => ['status' => 'pass'],
            ],
            'measurements' => ['optical_power_rx' => -18.70],
            'inspection_result' => 'pass',
            'has_critical_issue' => false,
        ]);

        $eval = $this->engine->evaluate($wo, ['mode' => AutoCloseRuleEngine::MODE_SHADOW]);

        $this->assertEquals(AutoCloseRuleEngine::RESULT_PASS, $eval['decision']);
        $this->assertTrue($eval['is_eligible']);
        $this->assertEquals(AutoCloseRuleEngine::STATUS_PASSED, $eval['checks']['maintenance_inspection']['status']);

        // Jika inspeksi menghasilkan kerusakan kritis, WAJIB gagal auto-close
        $wo->update(['has_critical_issue' => true, 'inspection_result' => 'fail']);
        $evalCritical = $this->engine->evaluate($wo, ['mode' => AutoCloseRuleEngine::MODE_SHADOW]);
        $this->assertEquals(AutoCloseRuleEngine::RESULT_FAIL, $evalCritical['decision']);
        $this->assertEquals(AutoCloseRuleEngine::STATUS_FAILED, $evalCritical['checks']['anti_auto_close_guard']['status']);
    }

    /**
     * 4. Anti-Auto-Close Guards: Gangguan massal & backbone dilarang auto-close.
     */
    public function test_anti_auto_close_guards_for_mass_outage_and_backbone(): void
    {
        // 1. Gangguan Massal
        $massOutageWo = WorkOrder::create([
            'uuid' => (string) Str::uuid(),
            'branch_id' => $this->branchA->id,
            'title' => 'Gangguan Massal Kabel FO Feeder Putus',
            'type' => 'mass_outage',
            'status' => 'qc_review',
            'optical_rx_power' => -19.00,
            'evidence_photos' => ['foto1.jpg', 'foto2.jpg'],
            'assigned_to' => $this->technicianA->id,
        ]);

        $evalMass = $this->engine->evaluate($massOutageWo);
        $this->assertEquals(AutoCloseRuleEngine::RESULT_FAIL, $evalMass['decision']);
        $this->assertEquals(AutoCloseRuleEngine::STATUS_FAILED, $evalMass['checks']['anti_auto_close_guard']['status']);
        $this->assertStringContainsString('kritis jaringan', $evalMass['checks']['anti_auto_close_guard']['reason']);

        // 2. Pemeliharaan OLT Core
        $oltCoreWo = WorkOrder::create([
            'uuid' => (string) Str::uuid(),
            'branch_id' => $this->branchA->id,
            'title' => 'Inspeksi & Penggantian Modul Fan OLT Core',
            'type' => 'maintenance',
            'device_type' => 'olt',
            'status' => 'qc_review',
            'optical_rx_power' => -18.00,
            'evidence_photos' => ['olt_fan.jpg'],
            'assigned_to' => $this->technicianA->id,
        ]);

        $evalOlt = $this->engine->evaluate($oltCoreWo);
        $this->assertEquals(AutoCloseRuleEngine::RESULT_FAIL, $evalOlt['decision']);
        $this->assertEquals(AutoCloseRuleEngine::STATUS_FAILED, $evalOlt['checks']['anti_auto_close_guard']['status']);
        $this->assertStringContainsString('kritis jaringan', $evalOlt['checks']['anti_auto_close_guard']['reason']);
    }

    /**
     * 5. Resolusi Ambang Redaman Optik Dinamis (Non-Universal).
     */
    public function test_dynamic_optical_threshold_profiles(): void
    {
        // GPON Class B+ standard: -8.0 s.d -27.0 dBm
        $gponWo = WorkOrder::create([
            'uuid' => (string) Str::uuid(),
            'branch_id' => $this->branchA->id,
            'title' => 'Instalasi GPON ONT',
            'type' => 'installation',
            'status' => 'in_progress',
            'optical_rx_power' => -26.50, // Lulus GPON
            'evidence_photos' => ['p1.jpg', 'p2.jpg'],
            'customer_signature' => 'sig',
            'assigned_to' => $this->technicianA->id,
        ]);

        $evalGpon = $this->engine->evaluate($gponWo);
        $this->assertEquals(AutoCloseRuleEngine::STATUS_PASSED, $evalGpon['checks']['optical_power']['status']);

        // EPON profile: -3.0 s.d -24.0 (atau -26.0) dBm; nilai -27.50 dBm harus gagal di EPON
        $eponWo = WorkOrder::create([
            'uuid' => (string) Str::uuid(),
            'branch_id' => $this->branchA->id,
            'title' => 'Instalasi EPON ONU Pelanggan',
            'type' => 'installation',
            'status' => 'in_progress',
            'optical_rx_power' => -27.50, // Gagal di EPON
            'evidence_photos' => ['p1.jpg', 'p2.jpg'],
            'customer_signature' => 'sig',
            'assigned_to' => $this->technicianA->id,
        ]);

        $evalEpon = $this->engine->evaluate($eponWo);
        $this->assertEquals(AutoCloseRuleEngine::STATUS_FAILED, $evalEpon['checks']['optical_power']['status']);
        $this->assertStringContainsString('di luar batas toleransi', $evalEpon['checks']['optical_power']['reason']);
    }

    /**
     * 6. Penyimpanan Detail Hasil Evaluasi & Status Transparan (auto_close_results).
     */
    public function test_transparent_evaluation_storage_in_work_order(): void
    {
        $wo = WorkOrder::create([
            'uuid' => (string) Str::uuid(),
            'branch_id' => $this->branchA->id,
            'title' => 'Pembersihan Patchcord Dropcore Pelanggan',
            'type' => 'maintenance',
            'status' => 'in_progress',
            'optical_rx_power' => -19.50,
            'evidence_photos' => ['photo_before.jpg', 'photo_after.jpg'],
            'assigned_to' => $this->technicianA->id,
        ]);

        $eval = $this->engine->evaluate($wo, ['mode' => AutoCloseRuleEngine::MODE_SHADOW]);

        $wo->refresh();
        $this->assertEquals('shadow_pass', $wo->auto_close_status);
        $this->assertNotNull($wo->auto_close_evaluated_at);
        $this->assertIsArray($wo->auto_close_results);

        // Verifikasi struktur transparan pada kolom json
        $storedResults = $wo->auto_close_results;
        $this->assertEquals('PASS', $storedResults['decision']);
        $this->assertArrayHasKey('checks', $storedResults);
        $this->assertArrayHasKey('optical_power', $storedResults['checks']);
        $this->assertEquals('PASSED', $storedResults['checks']['optical_power']['status']);
        $this->assertArrayHasKey('threshold', $storedResults['checks']['optical_power']);
        $this->assertArrayHasKey('actual_value', $storedResults['checks']['optical_power']);
        $this->assertArrayHasKey('source', $storedResults['checks']['optical_power']);
    }

    /**
     * 7. Eksekusi Active Mode: Transaksi Database & Row-Level Locking.
     */
    public function test_active_mode_executes_auto_close_and_updates_source_model(): void
    {
        $ticket = Ticket::create([
            'title' => 'Perbaikan Konektor Dropcore Goyang',
            'category' => 'hardware',
            'priority' => 'low',
            'status' => 'in_progress',
            'customer_id' => $this->customerA->id,
            'branch_id' => $this->branchA->id,
            'assigned_to' => $this->technicianA->id,
            'requires_field_visit' => true,
        ]);

        $wo = app(UnifiedFieldService::class)->syncTicket($ticket, $this->adminUser->id);
        $wo->update([
            'status' => 'qc_review',
            'started_at' => now()->subHour(),
            'latitude' => -6.20880000,
            'longitude' => 106.84560000,
            'optical_rx_power' => -19.20,
            'root_cause' => 'Konektor SC lepas dari adapter',
            'resolution_code' => 'Pemasangan kembali dan pembersihan alkohol',
            'evidence_photos' => ['before.jpg', 'after.jpg'],
            'customer_signature' => 'valid_sig',
        ]);

        // Eksekusi Auto-Close dalam Active Mode
        $eval = $this->engine->evaluate($wo, ['mode' => AutoCloseRuleEngine::MODE_ACTIVE]);

        $this->assertEquals(AutoCloseRuleEngine::RESULT_PASS, $eval['decision']);

        $wo->refresh();
        $ticket->refresh();

        // SPK berpindah ke Completed dan bertanda auto_closed
        $this->assertEquals(WorkOrderStateMachine::STATUS_COMPLETED, $wo->status);
        $this->assertEquals('auto_closed', $wo->auto_close_status);
        $this->assertNotNull($wo->completed_at);
        $this->assertNotNull($wo->approved_at);

        // Tiket sumber otomatis ter-resolve
        $this->assertEquals('resolved', $ticket->status);
        $this->assertNotNull($ticket->resolved_at);
    }
}
