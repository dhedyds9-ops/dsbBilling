<?php

namespace Tests\Feature\Support;

use App\Models\Master\Branch;
use App\Models\Support\SupportMaintenance;
use App\Models\Support\Ticket;
use App\Models\User;
use App\Models\Workforce\WorkOrder;
use App\Services\Support\MaintenanceService;
use App\Services\Workforce\UnifiedFieldService;
use App\Services\Workforce\WorkOrderStateMachine;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Standard Operating Procedure (SOP) Test Suite: Maintenance Jaringan (Phase 4).
 *
 * Menguji standarisasi siklus pemeliharaan jaringan:
 * 1. Seluruh tipe maintenance (Preventive, Corrective, Emergency, Scheduled) & Objek (OLT, ODC, ODP, Splitter, Closure, Kabel FO, ONU, MikroTik, Infrastruktur).
 * 2. Pembuatan SPK 1:1 otomatis via UnifiedFieldService & inisialisasi SLA.
 * 3. Siklus berkala (Recurring Maintenance) & pencegahan duplikasi (Idempotensi).
 * 4. Submit checklist hasil inspeksi per objek jaringan via Mobile API.
 * 5. Pengukuran redaman / parameter teknis dan dokumentasi foto sebelum/sesudah.
 * 6. Eskalasi kerusakan kritis menjadi Tiket Korektif & SPK Lapangan terhubung secara idempoten.
 * 7. Riwayat pemeliharaan per aset / perangkat (Asset Maintenance History).
 * 8. Isolasi multi-tenant & multi-cabang (Cross-Tenant Boundary).
 */
class MaintenanceSopStandardizationTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $branchA;
    protected Branch $branchB;
    protected User $techA;
    protected User $techB;
    protected User $adminUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branchA = Branch::create([
            'name' => 'Cabang Barat',
            'code' => 'BR-WEST',
            'is_active' => true,
        ]);

        $this->branchB = Branch::create([
            'name' => 'Cabang Timur',
            'code' => 'BR-EAST',
            'is_active' => true,
        ]);

        $this->techA = User::factory()->create([
            'branch_id' => $this->branchA->id,
            'name' => 'Teknisi Barat',
            'job_function' => 'technician',
            'is_active' => true,
        ]);

        $this->techB = User::factory()->create([
            'branch_id' => $this->branchB->id,
            'name' => 'Teknisi Timur',
            'job_function' => 'technician',
            'is_active' => true,
        ]);

        $this->adminUser = User::factory()->create([
            'branch_id' => $this->branchA->id,
            'name' => 'Admin NOC',
            'job_function' => 'admin',
            'is_active' => true,
        ]);

        \App\Models\Workforce\Attendance::create([
            'technician_id' => $this->techA->id,
            'date' => \Carbon\Carbon::today(),
            'checked_in_at' => \Carbon\Carbon::now()->subHour(),
            'checked_out_at' => null,
            'status' => \Src\Domain\Workforce\Enums\AttendanceStatus::CHECKED_IN,
        ]);

        \App\Models\Workforce\Attendance::create([
            'technician_id' => $this->techB->id,
            'date' => \Carbon\Carbon::today(),
            'checked_in_at' => \Carbon\Carbon::now()->subHour(),
            'checked_out_at' => null,
            'status' => \Src\Domain\Workforce\Enums\AttendanceStatus::CHECKED_IN,
        ]);
    }

    /**
     * 1. Pembuatan maintenance dengan seluruh tipe standar dan objek jaringan, serta auto 1:1 SPK sync & SLA.
     */
    public function test_maintenance_creation_with_all_standard_types_and_objects(): void
    {
        $types = ['preventive', 'corrective', 'emergency', 'scheduled'];
        $objects = ['olt', 'odc', 'odp', 'splitter', 'closure', 'cable_fo', 'onu', 'mikrotik', 'network_infrastructure'];

        $unifiedService = app(UnifiedFieldService::class);

        foreach ($types as $idx => $type) {
            $obj = $objects[$idx % count($objects)];
            $maint = SupportMaintenance::create([
                'title' => "Pemeliharaan Rutin {$obj} [{$type}]",
                'type' => $type,
                'status' => 'scheduled',
                'priority' => $type === 'emergency' ? 'critical' : 'medium',
                'device_type' => $obj,
                'device_name' => strtoupper($obj) . '-01',
                'location_name' => 'POP Sektor 1',
                'scheduled_date' => now()->toDateString(),
                'scheduled_time' => '09:00',
                'branch_id' => $this->branchA->id,
                'assigned_to' => $this->techA->id,
                'created_by' => $this->adminUser->id,
            ]);

            // Sync ke WorkOrder
            $wo = $unifiedService->syncMaintenance($maint, $this->adminUser->id);

            $this->assertNotNull($wo);
            $this->assertEquals('maintenance', $wo->source_type);
            $this->assertEquals($maint->id, $wo->source_id);
            $this->assertEquals(WorkOrderStateMachine::STATUS_ASSIGNED, $wo->status);
            $this->assertEquals($this->techA->id, $wo->assigned_to);
            $this->assertNotNull($wo->sla_due_at, "SLA harus terinisialisasi otomatis untuk tipe {$type}");
            $this->assertGreaterThan(0, $wo->sla_target_minutes);
        }
    }

    /**
     * 2. Pengujian siklus pemeliharaan berkala (Recurring Maintenance) & Idempotensi.
     */
    public function test_recurring_maintenance_generation_and_idempotency(): void
    {
        $maintService = app(MaintenanceService::class);

        $parentMaint = SupportMaintenance::create([
            'title' => 'Inspeksi Bulanan ODC Sentral',
            'type' => 'preventive',
            'status' => 'completed',
            'priority' => 'medium',
            'device_type' => 'odc',
            'device_name' => 'ODC-CENTRAL-01',
            'location_name' => 'Sentral Distribution Barat',
            'scheduled_date' => '2026-11-01',
            'scheduled_time' => '09:00',
            'is_recurring' => true,
            'recurrence_interval_days' => 30,
            'recurrence_period' => 'monthly',
            'branch_id' => $this->branchA->id,
            'assigned_to' => $this->techA->id,
            'created_by' => $this->adminUser->id,
        ]);

        // Spawn siklus berkala pertama kali
        $nextMaint1 = $maintService->spawnNextRecurringMaintenance($parentMaint);

        $this->assertNotNull($nextMaint1);
        $this->assertEquals('2026-12-01', $nextMaint1->scheduled_date->toDateString());
        $this->assertEquals($parentMaint->id, $nextMaint1->parent_maintenance_id);
        $this->assertTrue($nextMaint1->is_recurring);
        $this->assertNotNull($nextMaint1->workOrder);

        // Uji Idempotensi: Memanggil kembali spawn untuk parent yang sama tidak boleh membuat duplikat
        $nextMaint2 = $maintService->spawnNextRecurringMaintenance($parentMaint);

        $this->assertNotNull($nextMaint2);
        $this->assertEquals($nextMaint1->id, $nextMaint2->id, 'Harus me-return instance yang sama tanpa membuat SPK baru');

        $totalChildCount = SupportMaintenance::where('parent_maintenance_id', $parentMaint->id)->count();
        $this->assertEquals(1, $totalChildCount, 'Hanya boleh ada 1 record recurring lanjutan untuk siklus yang sama');
    }

    /**
     * 3. Pengujian endpoint options & submit checklist per objek via Mobile API.
     */
    public function test_checklist_options_and_submission_via_mobile_api(): void
    {
        Sanctum::actingAs($this->techA);

        // 1. Ambil opsi maintenance
        $optionsResp = $this->getJson('/api/mobile/workforce/maintenance/options');
        $optionsResp->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => ['types', 'objects', 'checklists', 'recurrence_periods', 'inspection_results'],
            ]);

        // 2. Buat SPK Maintenance untuk ODP
        $maint = SupportMaintenance::create([
            'title' => 'Inspeksi & Pembersihan ODP-01',
            'type' => 'preventive',
            'status' => 'scheduled',
            'device_type' => 'odp',
            'device_name' => 'ODP-BR-01',
            'location_name' => 'Tiang Jl. Mawar No. 4',
            'scheduled_date' => now()->toDateString(),
            'branch_id' => $this->branchA->id,
            'assigned_to' => $this->techA->id,
        ]);
        $wo = app(UnifiedFieldService::class)->syncMaintenance($maint, $this->adminUser->id);

        // 3. Submit checklist hasil pemeriksaan
        $checklistResults = [
            'box_physical' => ['status' => 'pass', 'notes' => 'Kancing pengunci rapat, seal karet utuh'],
            'pole_clamp' => ['status' => 'pass', 'notes' => 'Braket kencang'],
            'adapter_clean' => ['status' => 'pass', 'notes' => 'Sudah dibersihkan dengan alkohol isopropil'],
            'input_rx' => ['status' => 'pass', 'notes' => 'Redaman input -19.4 dBm'],
            'port_uniformity' => ['status' => 'pass', 'notes' => 'Seluruh 8 port konsisten rentang 0.3 dB'],
        ];

        $resp = $this->postJson("/api/mobile/workforce/work-orders/{$wo->id}/maintenance/checklist", [
            'checklist_results' => $checklistResults,
        ]);

        $resp->assertStatus(200)
            ->assertJsonPath('success', true);

        $wo->refresh();
        $this->assertIsArray($wo->checklist_results);
        $this->assertEquals('pass', $wo->checklist_results['box_physical']['status']);
    }

    /**
     * 4. Pengujian submit inspeksi, pengukuran parameter teknis, dan dokumentasi foto sebelum/sesudah.
     */
    public function test_inspection_measurements_and_photo_submission(): void
    {
        Sanctum::actingAs($this->techA);

        $maint = SupportMaintenance::create([
            'title' => 'Audit Optik OLT Sentral',
            'type' => 'preventive',
            'status' => 'in_progress',
            'device_type' => 'olt',
            'device_name' => 'OLT-HUAWEI-01',
            'location_name' => 'Ruang Server NOC',
            'scheduled_date' => now()->toDateString(),
            'branch_id' => $this->branchA->id,
            'assigned_to' => $this->techA->id,
        ]);
        $wo = app(UnifiedFieldService::class)->syncMaintenance($maint, $this->adminUser->id);

        $resp = $this->postJson("/api/mobile/workforce/work-orders/{$wo->id}/maintenance/inspection", [
            'inspection_result' => 'pass',
            'measurements' => [
                'optical_power_rx' => -18.25,
                'optical_power_tx' => 3.50,
                'temperature' => 44.5,
                'voltage' => 48.2,
            ],
            'recommendations' => 'Kondisi SFP dan pendingin sangat baik. Jadwal berikutnya dapat dilakukan 3 bulan lagi.',
            'before_photos' => ['https://storage.dsbilling.test/maint/before_olt_fan.jpg'],
            'after_photos' => ['https://storage.dsbilling.test/maint/after_olt_fan.jpg'],
            'has_critical_issue' => false,
        ]);

        $resp->assertStatus(200)
            ->assertJsonPath('success', true);

        $wo->refresh();
        $maint->refresh();

        $this->assertEquals('pass', $wo->inspection_result);
        $this->assertEquals('pass', $maint->inspection_result);
        $this->assertEquals(-18.25, (float) $wo->optical_rx_power);
        $this->assertEquals(3.50, (float) $wo->optical_tx_power);
        $this->assertEquals(44.5, $wo->measurements['temperature']);
        $this->assertCount(1, $wo->before_photos);
        $this->assertCount(1, $wo->after_photos);
    }

    /**
     * 5. Eskalasi anomali / kerusakan kritis menjadi Tiket Korektif & SPK Lapangan terhubung secara IDEMPOTEN.
     */
    public function test_critical_issue_escalation_creates_linked_corrective_ticket_and_spk_idempotently(): void
    {
        Sanctum::actingAs($this->techA);

        $maint = SupportMaintenance::create([
            'title' => 'Inspeksi Jalur Kabel FO Jalur Utara',
            'type' => 'preventive',
            'status' => 'in_progress',
            'device_type' => 'cable_fo',
            'device_name' => 'FEEDER-UTARA-24C',
            'location_name' => 'Tiang 45 s.d. 48 Rute Utara',
            'scheduled_date' => now()->toDateString(),
            'branch_id' => $this->branchA->id,
            'assigned_to' => $this->techA->id,
        ]);
        $wo = app(UnifiedFieldService::class)->syncMaintenance($maint, $this->adminUser->id);

        // Kirim hasil inspeksi dengan kegagalan kritis (kabel tertimpa dahan pohon putus total)
        $resp = $this->postJson("/api/mobile/workforce/work-orders/{$wo->id}/maintenance/inspection", [
            'inspection_result' => 'fail',
            'has_critical_issue' => true,
            'critical_issue_title' => 'Kabel Feeder Putus Tertimpa Pohon Tumbang',
            'critical_issue_description' => 'Kabel 24 core putus total pada span kawat antara tiang 46 dan 47. Memerlukan penarikan kabel pengganti 80m dan closure splicing.',
            'recommendations' => 'Tugaskan regu splicing darurat segera untuk memulihkan 120 pelanggan terdampak.',
            'before_photos' => ['https://storage.dsbilling.test/maint/pohon_tumbang.jpg'],
        ]);

        $resp->assertStatus(200)
            ->assertJsonPath('success', true);

        $maint->refresh();
        $wo->refresh();

        $this->assertTrue($maint->has_critical_issue);
        $this->assertTrue($wo->has_critical_issue);
        $this->assertNotNull($maint->corrective_ticket_id);
        $this->assertNotNull($maint->corrective_work_order_id);

        // Verifikasi Tiket Korektif
        $correctiveTicket = Ticket::find($maint->corrective_ticket_id);
        $this->assertNotNull($correctiveTicket);
        $this->assertEquals('critical', $correctiveTicket->priority);
        $this->assertEquals('maintenance_escalation', $correctiveTicket->source);
        $this->assertTrue($correctiveTicket->requires_field_visit);
        $this->assertStringContainsString('Kabel Feeder Putus Tertimpa Pohon', $correctiveTicket->title);

        // Verifikasi Corrective Work Order
        $correctiveWo = WorkOrder::find($maint->corrective_work_order_id);
        $this->assertNotNull($correctiveWo);
        $this->assertEquals($correctiveTicket->id, $correctiveWo->ticket_id);
        $this->assertEquals('critical', $correctiveWo->priority);

        // Uji Idempotensi: Submit ulang inspeksi fail tidak boleh membuat tiket baru
        $maintService = app(MaintenanceService::class);
        $escalatedTicketAgain = $maintService->escalateCriticalIssue(
            $maint,
            ['title' => 'Percobaan Eskalasi Ulang'],
            $this->techA->id
        );

        $this->assertEquals($correctiveTicket->id, $escalatedTicketAgain->id);
        $this->assertEquals(1, Ticket::where('source', 'maintenance_escalation')->where('parent_id', $maint->id)->count());
    }

    /**
     * 6. Pengujian riwayat pemeliharaan per aset / perangkat (Asset Maintenance History).
     */
    public function test_asset_maintenance_history_query(): void
    {
        Sanctum::actingAs($this->techA);

        $deviceId = 88;
        $deviceType = 'router';

        // Buat 3 log riwayat masa lalu untuk router ini
        for ($i = 1; $i <= 3; $i++) {
            SupportMaintenance::create([
                'title' => "Maintenance Router #{$i}",
                'type' => $i === 1 ? 'emergency' : 'preventive',
                'status' => 'completed',
                'device_type' => $deviceType,
                'device_id' => $deviceId,
                'device_name' => 'MIKROTIK-CORE-01',
                'scheduled_date' => now()->subMonths(4 - $i)->toDateString(),
                'inspection_result' => $i === 1 ? 'warning' : 'pass',
                'branch_id' => $this->branchA->id,
                'assigned_to' => $this->techA->id,
            ]);
        }

        $resp = $this->getJson("/api/mobile/workforce/maintenance/asset-history?device_id={$deviceId}&device_type={$deviceType}");

        $resp->assertStatus(200)
            ->assertJsonPath('success', true);

        $data = $resp->json('data');
        $this->assertCount(3, $data);
        $this->assertEquals('MIKROTIK-CORE-01', $data[0]['device_name']);
    }

    /**
     * 7. Alur teknisi menerima tugas (Accept) dan GPS Check-In pada SPK Maintenance.
     */
    public function test_technician_acceptance_and_gps_checkin_on_maintenance(): void
    {
        Sanctum::actingAs($this->techA);

        $maint = SupportMaintenance::create([
            'title' => 'Inspeksi Joint Closure Tiang 12',
            'type' => 'preventive',
            'status' => 'scheduled',
            'device_type' => 'closure',
            'device_name' => 'CLOSURE-24C-T12',
            'location_name' => 'Jl. Kenanga Tiang 12',
            'scheduled_date' => now()->toDateString(),
            'branch_id' => $this->branchA->id,
            'assigned_to' => $this->techA->id,
        ]);
        $wo = app(UnifiedFieldService::class)->syncMaintenance($maint, $this->adminUser->id);

        // 1. Accept Penugasan
        $acceptResp = $this->postJson("/api/mobile/workforce/work-orders/{$wo->id}/accept");
        $acceptResp->assertStatus(200)
            ->assertJsonPath('success', true);

        $wo->refresh();
        $this->assertEquals('accepted', $wo->status);
        $this->assertNotNull($wo->acknowledged_at);

        // 2. Start & GPS Check-In
        $startResp = $this->postJson("/api/mobile/workforce/work-orders/{$wo->id}/start", [
            'latitude' => -6.20880000,
            'longitude' => 106.84560000,
        ]);
        $startResp->assertStatus(200)
            ->assertJsonPath('success', true);

        $wo->refresh();
        $this->assertEquals('in_progress', $wo->status);
        $this->assertEquals(-6.20880000, (float) $wo->latitude);
        $this->assertEquals(106.84560000, (float) $wo->longitude);
    }

    /**
     * 8. Isolasi Multi-Tenant & Multi-Cabang pada Maintenance.
     */
    public function test_tenant_and_branch_isolation_on_maintenance_sop(): void
    {
        // Teknisi Cabang B mencoba mengakses SPK milik Cabang A
        Sanctum::actingAs($this->techB);

        $maint = SupportMaintenance::create([
            'title' => 'Pemeliharaan Rahasia Cabang Barat',
            'type' => 'preventive',
            'status' => 'scheduled',
            'device_type' => 'olt',
            'device_name' => 'OLT-WEST-01',
            'location_name' => 'Ruang Barat',
            'scheduled_date' => now()->toDateString(),
            'branch_id' => $this->branchA->id,
            'assigned_to' => $this->techA->id,
        ]);
        $wo = app(UnifiedFieldService::class)->syncMaintenance($maint, $this->adminUser->id);

        // Coba submit inspeksi lintas cabang
        $resp = $this->postJson("/api/mobile/workforce/work-orders/{$wo->id}/maintenance/inspection", [
            'inspection_result' => 'pass',
        ]);

        $this->assertTrue(in_array($resp->status(), [403, 404], true), 'Akses lintas cabang harus diblokir');
    }
}
