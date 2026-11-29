<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Models\CRM\Customer;
use App\Models\CRM\Installation;
use App\Models\Inventory\InventoryCustody;
use App\Models\Inventory\Item;
use App\Models\Inventory\ItemSerial;
use App\Models\Inventory\Warehouse;
use App\Models\ISP\Odp;
use App\Models\ISP\Olt;
use App\Models\ISP\ServiceProfile;
use App\Models\ISP\ServiceProfileType;
use App\Models\Master\Branch;
use App\Models\User;
use App\Models\Workforce\Attendance;
use App\Models\Workforce\WorkOrder;
use App\Services\Workforce\UnifiedFieldService;
use App\Services\Workforce\WorkOrderStateMachine;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

class InstallationSopStandardizationTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $branchA;
    protected Branch $branchB;
    protected User $adminUser;
    protected User $technicianA;
    protected User $technicianB;
    protected Customer $customerA;
    protected Customer $customerB;
    protected Odp $odpA;
    protected Olt $oltA;
    protected ServiceProfile $packageA;
    protected UnifiedFieldService $fieldService;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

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
            'name' => 'Admin Sales & NOC Lead',
            'email' => 'admin.psb@dsbilling.test',
            'branch_id' => $this->branchA->id,
            'job_function' => 'admin',
            'is_active' => true,
        ]);

        $this->technicianA = User::factory()->create([
            'name' => 'Budi Teknisi PSB',
            'email' => 'budi.psb@dsbilling.test',
            'branch_id' => $this->branchA->id,
            'job_function' => 'technician',
            'is_active' => true,
        ]);

        $this->technicianB = User::factory()->create([
            'name' => 'Asep Teknisi Bandung',
            'email' => 'asep.bdg@dsbilling.test',
            'branch_id' => $this->branchB->id,
            'job_function' => 'technician',
            'is_active' => true,
        ]);

        $this->customerA = Customer::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Calon Pelanggan Tebet',
            'code' => 'CUST-TBT-001',
            'phone' => '081298765432',
            'address' => 'Jl. Tebet Barat Dalam No. 10, Jakarta Selatan',
            'latitude' => -6.234567,
            'longitude' => 106.845678,
            'branch_id' => $this->branchA->id,
            'status' => 'active',
        ]);

        $this->customerB = Customer::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Calon Pelanggan Dago',
            'code' => 'CUST-DGO-001',
            'phone' => '081298765433',
            'address' => 'Jl. Ir. H. Djuanda No. 50, Bandung',
            'latitude' => -6.884567,
            'longitude' => 107.615678,
            'branch_id' => $this->branchB->id,
            'status' => 'active',
        ]);

        $spType = ServiceProfileType::firstOrCreate(
            ['code' => 'FTTH'],
            ['name' => 'Fiber To The Home', 'status' => 'active']
        );

        $this->packageA = ServiceProfile::create([
            'service_profile_type_id' => $spType->id,
            'name' => 'Ultra Fast 50 Mbps',
            'code' => 'ULTRA-50',
            'service_type' => 'pppoe',
            'download_speed' => 51200,
            'upload_speed' => 51200,
            'base_price' => 350000,
            'price' => 350000,
            'status' => 'active',
            'branch_id' => $this->branchA->id,
        ]);

        $this->oltA = Olt::create([
            'name' => 'OLT ZTE C320 Tebet',
            'code' => 'OLT-TBT-01',
            'ip_address' => '10.10.10.1',
            'brand' => 'zte',
            'model' => 'C320',
            'branch_id' => $this->branchA->id,
            'status' => 'active',
        ]);

        \App\Models\ISP\PonPort::create([
            'olt_id' => $this->oltA->id,
            'port_number' => 1,
            'code' => 'PON-01',
            'name' => 'PON 1',
            'status' => 'active',
        ]);

        $this->odpA = Odp::create([
            'name' => 'ODP-TBT-01/04',
            'code' => 'ODP-TBT-04',
            'olt_id' => $this->oltA->id,
            'branch_id' => $this->branchA->id,
            'port_count' => 8,
            'used_port_count' => 2,
            'reserved_port_count' => 1,
            'latitude' => -6.234500,
            'longitude' => 106.845600,
            'status' => 'active',
        ]);

        $this->fieldService = app(UnifiedFieldService::class);

        // Kehadiran teknisi (attendance check-in required by workforce middleware)
        Attendance::create([
            'technician_id' => $this->technicianA->id,
            'date' => Carbon::today(),
            'checked_in_at' => Carbon::now()->subHour(),
            'status' => \Src\Domain\Workforce\Enums\AttendanceStatus::CHECKED_IN,
        ]);

        Attendance::create([
            'technician_id' => $this->technicianB->id,
            'date' => Carbon::today(),
            'checked_in_at' => Carbon::now()->subHour(),
            'status' => \Src\Domain\Workforce\Enums\AttendanceStatus::CHECKED_IN,
        ]);
    }

    public function test_installation_creation_with_sanitized_customer_info_and_1to1_spk_sync(): void
    {
        $installation = Installation::create([
            'customer_id' => $this->customerA->id,
            'customer_name' => '  Bpk. Ahmad Yani  ',
            'customer_phone' => '+62 812-3456-7890',
            'installation_address' => 'Jl. Tebet Raya No. 45, RT 02 / RW 05',
            'package_id' => $this->packageA->id,
            'package_name' => $this->packageA->name,
            'branch_id' => $this->branchA->id,
            'odp_id' => $this->odpA->id,
            'odp_port' => 3,
            'latitude' => -6.234567,
            'longitude' => 106.845678,
            'priority' => 'medium',
            'estimated_hours' => 4,
            'status' => 'scheduled',
            'assigned_to' => $this->technicianA->id,
        ]);

        // Verifikasi Sanitizer Accessors
        $this->assertEquals('+6281234567890', $installation->whatsapp);
        $this->assertStringContainsString('Tebet Raya No. 45', $installation->clean_address);

        // Sinkronisasi SPK 1:1 via UnifiedFieldService
        $spk = $this->fieldService->syncInstallationToWorkOrder($installation);

        $this->assertNotNull($spk);
        $this->assertEquals('installation', $spk->type);
        $this->assertEquals('installation', $spk->source_type);
        $this->assertEquals($installation->id, $spk->source_id);
        $this->assertEquals($installation->id, $spk->installation_id);
        $this->assertEquals($this->technicianA->id, $spk->assigned_to);
        $this->assertEquals(-6.234567, (float) $spk->latitude);
        $this->assertEquals(106.845678, (float) $spk->longitude);
        $this->assertNotNull($spk->sla_due_at);
        $this->assertEquals(4.0, (float) $spk->estimated_hours);
    }

    public function test_odp_capacity_validation_and_reservation(): void
    {
        // 1. ODP penuh (8/8 port terpakai)
        $fullOdp = Odp::create([
            'name' => 'ODP Penuh',
            'code' => 'ODP-FULL-01',
            'olt_id' => $this->oltA->id,
            'branch_id' => $this->branchA->id,
            'port_count' => 8,
            'used_port_count' => 8,
            'reserved_port_count' => 0,
            'status' => 'active',
        ]);

        $this->assertEquals(0, $fullOdp->available_port_count);
        $this->assertFalse($fullOdp->hasAvailablePort());
        $this->assertFalse($fullOdp->reservePort());

        // 2. ODP tersedia (8 port, 2 used, 1 reserved -> 5 available)
        $this->assertEquals(5, $this->odpA->available_port_count);
        $this->assertTrue($this->odpA->hasAvailablePort());

        $this->assertTrue($this->odpA->reservePort());
        $this->odpA->refresh();
        $this->assertEquals(2, $this->odpA->reserved_port_count);
        $this->assertEquals(4, $this->odpA->available_port_count);

        $this->assertTrue($this->odpA->releaseReservedPort());
        $this->odpA->refresh();
        $this->assertEquals(1, $this->odpA->reserved_port_count);
        $this->assertEquals(5, $this->odpA->available_port_count);
    }

    public function test_technician_assignment_quota_and_attendance_check_via_livewire(): void
    {
        $this->actingAs($this->adminUser);

        // Buat teknisi tanpa absen hari ini
        $unattendedTech = User::factory()->create([
            'name' => 'Teknisi Bolos',
            'email' => 'bolos@dsbilling.test',
            'branch_id' => $this->branchA->id,
            'job_function' => 'technician',
            'is_active' => true,
        ]);

        Livewire::test(\App\Livewire\Support\Installation\Index::class)
            ->set('newWo.source', 'existing')
            ->set('newWo.customer_id', $this->customerA->id)
            ->set('newWo.technician_ids', [$unattendedTech->id])
            ->call('submitCreateWo')
            ->assertSet('errorMessage', 'Teknisi terpilih belum absen hadir hari ini.');

        // Sukses assign pada teknisi yang hadir
        Livewire::test(\App\Livewire\Support\Installation\Index::class)
            ->set('newWo.source', 'existing')
            ->set('newWo.customer_id', $this->customerA->id)
            ->set('newWo.technician_ids', [$this->technicianA->id])
            ->set('newWo.package_id', $this->packageA->id)
            ->call('submitCreateWo')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('installations', [
            'customer_id' => $this->customerA->id,
            'technician_id' => $this->technicianA->id,
            'status' => 'scheduled',
        ]);
    }

    public function test_technician_can_accept_and_checkin_psb_work_order(): void
    {
        $installation = Installation::create([
            'customer_id' => $this->customerA->id,
            'branch_id' => $this->branchA->id,
            'status' => 'scheduled',
            'assigned_to' => $this->technicianA->id,
        ]);
        $wo = $this->fieldService->syncInstallationToWorkOrder($installation);

        Sanctum::actingAs($this->technicianA);

        // 1. Terima Penugasan (Accept)
        $response = $this->postJson("/api/mobile/workforce/work-orders/{$wo->id}/accept");
        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'status' => 'accepted',
            ]);

        $wo->refresh();
        $this->assertEquals(WorkOrderStateMachine::STATUS_ACCEPTED, $wo->status);

        // 2. Check-in GPS & Start Work Order
        $startResponse = $this->postJson("/api/mobile/workforce/work-orders/{$wo->id}/start", [
            'latitude' => -6.234567,
            'longitude' => 106.845678,
            'accuracy' => 12.5,
        ]);
        $startResponse->assertStatus(200)
            ->assertJson([
                'success' => true,
                'status' => 'in_progress',
            ]);

        $wo->refresh();
        $this->assertEquals(WorkOrderStateMachine::STATUS_IN_PROGRESS, $wo->status);
        $this->assertNotNull($wo->started_at);
    }

    public function test_ont_provisioning_synchronizes_hardware_and_installation_metrics(): void
    {
        $installation = Installation::create([
            'customer_id' => $this->customerA->id,
            'branch_id' => $this->branchA->id,
            'status' => 'in_progress',
            'assigned_to' => $this->technicianA->id,
        ]);
        $wo = $this->fieldService->syncInstallationToWorkOrder($installation);
        $wo->update(['status' => 'in_progress', 'started_at' => now()]);

        // Buat stok ONT dalam bagasi / custody teknisi
        $warehouse = Warehouse::create([
            'name' => 'Gudang Utama Jakarta',
            'code' => 'WH-JKT',
            'branch_id' => $this->branchA->id,
            'is_active' => true,
        ]);

        $ontItem = Item::create([
            'name' => 'ONU ZTE F609 GPON',
            'sku' => 'ONU-ZTE-F609',
            'type' => 'serialized',
            'unit' => 'unit',
            'is_active' => true,
        ]);

        $itemSerial = ItemSerial::create([
            'item_id' => $ontItem->id,
            'warehouse_id' => $warehouse->id,
            'serial_number' => 'ZTEGC1234567',
            'status' => 'in_custody',
        ]);

        InventoryCustody::create([
            'item_id' => $ontItem->id,
            'item_serial_id' => $itemSerial->id,
            'holder_id' => $this->technicianA->id,
            'warehouse_id' => $warehouse->id,
            'quantity' => 1,
            'used_quantity' => 0,
            'status' => 'in_custody',
        ]);

        Sanctum::actingAs($this->technicianA);

        $payload = [
            'serial_number' => 'ZTEGC1234567',
            'mac_address' => 'AA:BB:CC:DD:EE:FF',
            'model' => 'ZTE F609',
            'work_order_id' => $wo->id,
            'customer_id' => $this->customerA->id,
            'service_profile_id' => $this->packageA->id,
            'odp_id' => $this->odpA->id,
            'odp_port' => 4,
            'olt_id' => $this->oltA->id,
            'pon_port' => 1,
            'pppoe_username' => 'tebet001@dsnet',
            'pppoe_password' => 'secret123',
            'optical_power' => -18.75,
            'dropcore_meters' => 135.5,
            'fast_connector_qty' => 2,
        ];

        $provResponse = $this->postJson('/api/mobile/network/onu/provision', $payload);
        $provResponse->assertStatus(200)
            ->assertJson([
                'success' => true,
            ]);

        // Verifikasi Pembaruan pada Instalasi
        $installation->refresh();
        $this->assertEquals('ZTEGC1234567', $installation->onu_serial_number);
        $this->assertEquals('ZTE F609', $installation->router_model);
        $this->assertEquals($this->odpA->id, $installation->odp_id);
        $this->assertEquals(4, $installation->odp_port);
        $this->assertEquals('-18.75', (string) $installation->optical_power);
        $this->assertEquals(135.5, (float) $installation->dropcore_length_meters);

        // Verifikasi Pembaruan pada Work Order
        $wo->refresh();
        $this->assertEquals(-18.75, (float) $wo->optical_rx_power);
        $this->assertEquals('pending_approval', $wo->status);
        $this->assertEquals(WorkOrderStateMachine::STATUS_QC_REVIEW, WorkOrderStateMachine::normalizeStatus($wo->status));

        // Verifikasi Customer Service & PPPoE User
        $this->assertDatabaseHas('customer_services', [
            'customer_id' => $this->customerA->id,
            'status' => 'active',
            'username' => 'tebet001@dsnet',
        ]);

        $this->assertDatabaseHas('pppoe_users', [
            'username' => 'tebet001@dsnet',
            'odp_id' => $this->odpA->id,
            'port_number' => 4,
        ]);
    }

    public function test_psb_completion_enforces_photo_evidence_gate(): void
    {
        $installation = Installation::create([
            'customer_id' => $this->customerA->id,
            'branch_id' => $this->branchA->id,
            'status' => 'in_progress',
            'assigned_to' => $this->technicianA->id,
        ]);
        $wo = $this->fieldService->syncInstallationToWorkOrder($installation);
        $wo->update(['status' => 'in_progress', 'started_at' => now(), 'evidence_photos' => []]);

        Sanctum::actingAs($this->technicianA);

        // 1. Percobaan complete tanpa foto -> DITOLAK 422
        $failResponse = $this->postJson("/api/mobile/workforce/work-orders/{$wo->id}/complete", [
            'notes' => 'Selesai pasang modem',
        ]);
        $failResponse->assertStatus(422)
            ->assertJson([
                'success' => false,
                'required_evidence' => true,
            ]);

        // 2. Unggah 2 foto dokumentasi (Foto Jalur ODP & Foto Redaman/ONT)
        $file1 = UploadedFile::fake()->image('odp_dropcore.jpg', 800, 600);
        $this->postJson("/api/mobile/workforce/work-orders/{$wo->id}/evidence", [
            'photo' => $file1,
            'type' => 'odp_port',
            'caption' => 'Koneksi ke port 4 ODP',
        ])->assertStatus(200);

        $file2 = UploadedFile::fake()->image('ont_installed.jpg', 800, 600);
        $this->postJson("/api/mobile/workforce/work-orders/{$wo->id}/evidence", [
            'photo' => $file2,
            'type' => 'ont_device',
            'caption' => 'ONT menyala normal RX -18.5 dBm',
        ])->assertStatus(200);

        // 3. Submit complete setelah dokumentasi lengkap -> SUKSES
        $successResponse = $this->postJson("/api/mobile/workforce/work-orders/{$wo->id}/complete", [
            'notes' => 'Instalasi selesai rapi dan internet terverifikasi lancar.',
            'optical_rx_power' => -18.5,
        ]);

        $successResponse->assertStatus(200)
            ->assertJson([
                'success' => true,
                'status' => 'pending_approval',
            ]);

        $wo->refresh();
        $this->assertEquals('pending_approval', $wo->status);
        $this->assertEquals(WorkOrderStateMachine::STATUS_QC_REVIEW, WorkOrderStateMachine::normalizeStatus($wo->status));
        $this->assertNotNull($wo->auto_close_status); // Rule engine evaluated
    }

    public function test_supervisor_approval_finalizes_installation(): void
    {
        $installation = Installation::create([
            'customer_id' => $this->customerA->id,
            'branch_id' => $this->branchA->id,
            'status' => 'in_progress',
            'assigned_to' => $this->technicianA->id,
        ]);
        $wo = $this->fieldService->syncInstallationToWorkOrder($installation);
        $wo->update([
            'status' => 'pending_approval',
            'started_at' => now()->subHours(2),
            'evidence_photos' => [
                ['url' => '/storage/odp.jpg', 'caption' => 'ODP'],
                ['url' => '/storage/ont.jpg', 'caption' => 'ONT'],
            ],
        ]);

        Sanctum::actingAs($this->adminUser);

        $response = $this->postJson("/api/mobile/workforce/work-orders/{$wo->id}/status", [
            'status' => 'completed',
            'notes' => 'QC Passed: Redaman sangat baik dan dropcore rapi.',
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
            ]);

        $wo->refresh();
        $this->assertEquals(WorkOrderStateMachine::STATUS_COMPLETED, $wo->status);
        $this->assertEquals($this->adminUser->id, $wo->approved_by);
        $this->assertNotNull($wo->approved_at);

        $installation->refresh();
        $this->assertEquals('verified', $installation->status);
    }

    public function test_branch_isolation_prevents_cross_branch_provisioning(): void
    {
        // SPK di Cabang Bandung (Branch B)
        $installationB = Installation::create([
            'customer_id' => $this->customerB->id,
            'branch_id' => $this->branchB->id,
            'status' => 'in_progress',
            'assigned_to' => $this->technicianB->id,
        ]);
        $woB = $this->fieldService->syncInstallationToWorkOrder($installationB);

        // Teknisi A dari Cabang Jakarta (Branch A) mencoba provisioning SPK Cabang B
        Sanctum::actingAs($this->technicianA);

        $response = $this->postJson('/api/mobile/network/onu/provision', [
            'serial_number' => 'ZTEGC9999999',
            'work_order_id' => $woB->id,
            'customer_id' => $this->customerB->id,
            'odp_id' => $this->odpA->id,
            'olt_id' => $this->oltA->id,
        ]);

        // Harus dicegat dengan 403 Forbidden (Branch Isolation)
        $response->assertStatus(403);
    }

    public function test_installation_cancellation_synchronizes_work_order_to_cancelled(): void
    {
        $installation = Installation::create([
            'customer_id' => $this->customerA->id,
            'branch_id' => $this->branchA->id,
            'status' => 'scheduled',
            'assigned_to' => $this->technicianA->id,
        ]);
        $wo = $this->fieldService->syncInstallation($installation);
        $this->assertEquals(WorkOrderStateMachine::STATUS_ASSIGNED, $wo->status);

        // Batalkan instalasi
        $installation->cancel('Pelanggan pindah rumah mendadak', $this->adminUser->id);

        $installation->refresh();
        $wo->refresh();

        $this->assertEquals('canceled', $installation->status);
        $this->assertStringContainsString('Pelanggan pindah rumah mendadak', $installation->notes);
        $this->assertEquals(WorkOrderStateMachine::STATUS_CANCELLED, $wo->status);
    }

    public function test_installation_deletion_cascades_and_soft_deletes_linked_work_orders(): void
    {
        $installation = Installation::create([
            'customer_id' => $this->customerA->id,
            'branch_id' => $this->branchA->id,
            'status' => 'scheduled',
            'assigned_to' => $this->technicianA->id,
        ]);
        $wo = $this->fieldService->syncInstallation($installation);

        $this->assertDatabaseHas('installations', ['id' => $installation->id, 'deleted_at' => null]);
        $this->assertDatabaseHas('work_orders', ['id' => $wo->id]);

        // Hapus instalasi
        $installation->delete();

        // Installation harus soft-deleted
        $this->assertSoftDeleted('installations', ['id' => $installation->id]);

        // Linked work order terhapus secara kaskade
        $this->assertDatabaseMissing('work_orders', ['id' => $wo->id]);
    }

    public function test_support_installation_index_can_cancel_and_delete_work_order(): void
    {
        $installation = Installation::create([
            'customer_id' => $this->customerA->id,
            'branch_id' => $this->branchA->id,
            'status' => 'scheduled',
            'assigned_to' => $this->technicianA->id,
        ]);
        $wo = $this->fieldService->syncInstallation($installation);

        $this->actingAs($this->adminUser);

        // 1. Test cancel via Livewire
        Livewire::test(\App\Livewire\Support\Installation\Index::class)
            ->call('rowCancel', $installation->id)
            ->call('handleConfirm');

        $installation->refresh();
        $wo->refresh();
        $this->assertEquals('canceled', $installation->status);
        $this->assertEquals(WorkOrderStateMachine::STATUS_CANCELLED, $wo->status);

        // 2. Test delete via Livewire
        Livewire::test(\App\Livewire\Support\Installation\Index::class)
            ->call('rowDelete', $installation->id)
            ->call('handleConfirm');

        $this->assertSoftDeleted('installations', ['id' => $installation->id]);
        $this->assertDatabaseMissing('work_orders', ['id' => $wo->id]);
    }

    public function test_crm_installation_index_can_cancel_and_delete_installation(): void
    {
        $installation = Installation::create([
            'customer_id' => $this->customerA->id,
            'branch_id' => $this->branchA->id,
            'status' => 'scheduled',
            'assigned_to' => $this->technicianA->id,
        ]);
        $wo = $this->fieldService->syncInstallation($installation);

        $this->actingAs($this->adminUser);

        // 1. Test cancel via CRM Index
        Livewire::test(\App\Livewire\Crm\Installation\Index::class)
            ->call('cancel', $installation->id, 'Batal via CRM Test');

        $installation->refresh();
        $wo->refresh();
        $this->assertEquals('canceled', $installation->status);
        $this->assertEquals(WorkOrderStateMachine::STATUS_CANCELLED, $wo->status);

        // 2. Test delete via CRM Index
        Livewire::test(\App\Livewire\Crm\Installation\Index::class)
            ->call('delete', $installation->id);

        $this->assertSoftDeleted('installations', ['id' => $installation->id]);
        $this->assertDatabaseMissing('work_orders', ['id' => $wo->id]);
    }
}
