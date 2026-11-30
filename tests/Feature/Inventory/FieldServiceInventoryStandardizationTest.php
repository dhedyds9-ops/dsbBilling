<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Models\CRM\Customer;
use App\Models\Inventory\Asset;
use App\Models\Inventory\InventoryCustody;
use App\Models\Inventory\InventoryDispatch;
use App\Models\Inventory\InventoryRequisition;
use App\Models\Inventory\InventoryReturn;
use App\Models\Inventory\InventoryStock;
use App\Models\Inventory\InventoryStockMutation;
use App\Models\Inventory\Item;
use App\Models\Inventory\Warehouse;
use App\Models\Master\Branch;
use App\Models\User;
use App\Models\Workforce\MaterialUsage;
use App\Models\Workforce\WorkOrder;
use App\Services\Inventory\StockMutationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * PHASE 7: Field Service Inventory, Warehouse & Custody Standardization Test Suite.
 *
 * Verifikasi:
 * 1. Material Reservation: Menambah reserved_quantity tanpa mengurangi stok fisik gudang.
 * 2. Reservation Release: Mengembalikan reserved_quantity saat SPK batal.
 * 3. Material Issue (Dispatch): Memotong stok fisik gudang dan melepaskan reservasi ke custody teknisi.
 * 4. Acknowledge Custody: Teknisi mengonfirmasi penerimaan barang di bagasi.
 * 5. Consumed Material & Auto-Registration Asset: Pemakaian perangkat serial otomatis mendaftarkan Asset installed.
 * 6. Return Custody: Mengembalikan sisa material ke gudang dengan validasi anti-overreturn.
 * 7. Custody Reconciliation: Formula Issued = Consumed + Returned + Remaining dan deteksi selisih/discrepancy.
 * 8. Opening Installed Asset: Registrasi aset saldo awal terpasang tanpa memotong stok gudang.
 * 9. Topology Chain: Penelusuran hierarki OLT -> ODC -> ODP -> Splitter -> ONU.
 * 10. Mobile API Endpoints: Acknowledge, Reconciliation, and Asset Register.
 */
class FieldServiceInventoryStandardizationTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $branch;
    protected User $supervisor;
    protected User $technician;
    protected Warehouse $warehouse;
    protected Item $dropcoreItem;
    protected Item $onuItem;
    protected Customer $customer;
    protected WorkOrder $workOrder;
    protected StockMutationService $mutationService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::create([
            'name' => 'Cabang Medan',
            'code' => 'MDN-01',
            'is_active' => true,
        ]);

        $this->supervisor = User::factory()->create([
            'branch_id' => $this->branch->id,
            'job_function' => 'NOC',
        ]);

        $this->technician = User::factory()->create([
            'branch_id' => $this->branch->id,
            'job_function' => 'technician',
        ]);

        \App\Models\Workforce\Attendance::create([
            'technician_id' => $this->technician->id,
            'date' => \Carbon\Carbon::today(),
            'checked_in_at' => \Carbon\Carbon::now()->subHour(),
            'checked_out_at' => null,
            'status' => \Src\Domain\Workforce\Enums\AttendanceStatus::CHECKED_IN,
        ]);

        $this->warehouse = Warehouse::create([
            'name' => 'Gudang Utama Medan',
            'code' => 'WH-MDN-01',
            'branch_id' => $this->branch->id,
            'is_active' => true,
        ]);

        // Non-serialized item (Kabel Dropcore)
        $this->dropcoreItem = Item::create([
            'name' => 'Kabel Dropcore 1 Core 1000m',
            'sku' => 'DC-1C-1000',
            'category' => 'Passive Material',
            'unit' => 'meter',
            'is_serialized' => false,
            'branch_id' => $this->branch->id,
            'is_active' => true,
        ]);

        // Serialized item (Modem ONT GPON)
        $this->onuItem = Item::create([
            'name' => 'Modem ONT GPON Wi-Fi 6',
            'sku' => 'ONT-WIFI6-ZTE',
            'category' => 'Active Equipment',
            'unit' => 'unit',
            'is_serialized' => true,
            'branch_id' => $this->branch->id,
            'is_active' => true,
        ]);

        $this->customer = Customer::create([
            'branch_id' => $this->branch->id,
            'name' => 'Budi Santoso',
            'phone' => '081234567890',
            'address' => 'Jl. Merdeka No. 45 Medan',
            'status' => 'active',
        ]);

        $this->workOrder = WorkOrder::create([
            'title' => 'Instalasi PSB Pelanggan Budi Santoso',
            'ticket_no' => 'WO-MDN-202611-001',
            'type' => 'installation',
            'status' => 'ASSIGNED',
            'assigned_to' => $this->technician->id,
            'technician_id' => $this->technician->id,
            'customer_id' => $this->customer->id,
            'branch_id' => $this->branch->id,
            'latitude' => 3.5952,
            'longitude' => 98.6722,
        ]);

        $this->mutationService = app(StockMutationService::class);
    }

    /**
     * Test 1: Reservasi material menambah reserved_quantity tanpa mengurangi stok fisik gudang.
     */
    public function test_material_reservation_increases_reserved_quantity_without_decrementing_physical_stock(): void
    {
        // Setup stok fisik 100 meter dropcore
        InventoryStock::create([
            'warehouse_id' => $this->warehouse->id,
            'item_id' => $this->dropcoreItem->id,
            'quantity' => 100,
            'reserved_quantity' => 0,
            'branch_id' => $this->branch->id,
        ]);

        // Reservasi 40 meter untuk WorkOrder
        $requisition = $this->mutationService->reserveWorkOrderMaterials(
            $this->workOrder,
            $this->warehouse->id,
            [
                ['item_id' => $this->dropcoreItem->id, 'quantity' => 40, 'notes' => 'Kabel tarikan PSB'],
            ],
            $this->supervisor->id
        );

        $this->assertInstanceOf(InventoryRequisition::class, $requisition);
        $this->assertEquals('approved', $requisition->status);
        $this->assertEquals($this->workOrder->id, $requisition->work_order_id);

        $stock = InventoryStock::where('warehouse_id', $this->warehouse->id)
            ->where('item_id', $this->dropcoreItem->id)
            ->first();

        // Stok fisik TIDAK berkurang! Tetap 100
        $this->assertEquals(100.0, (float) $stock->quantity);
        // Reserved quantity bertambah menjadi 40
        $this->assertEquals(40.0, (float) $stock->reserved_quantity);
        // Sisa stok yang tersedia untuk dipesan adalah 60
        $this->assertEquals(60.0, $stock->available_quantity);
    }

    /**
     * Test 2: Reservasi material melebihi stok bebas yang tersedia memicu exception.
     */
    public function test_material_reservation_exceeding_available_stock_throws_exception(): void
    {
        InventoryStock::create([
            'warehouse_id' => $this->warehouse->id,
            'item_id' => $this->dropcoreItem->id,
            'quantity' => 50,
            'reserved_quantity' => 40, // sisa available 10
            'branch_id' => $this->branch->id,
        ]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Stok gudang');

        // Minta reservasi 20 (tersedia hanya 10)
        $this->mutationService->reserveWorkOrderMaterials(
            $this->workOrder,
            $this->warehouse->id,
            [
                ['item_id' => $this->dropcoreItem->id, 'quantity' => 20],
            ],
            $this->supervisor->id
        );
    }

    /**
     * Test 3: Pembatalan SPK / reservasi mengembalikan reserved_quantity ke stok bebas.
     */
    public function test_release_work_order_reservation_restores_reserved_quantity(): void
    {
        InventoryStock::create([
            'warehouse_id' => $this->warehouse->id,
            'item_id' => $this->dropcoreItem->id,
            'quantity' => 100,
            'reserved_quantity' => 0,
            'branch_id' => $this->branch->id,
        ]);

        $requisition = $this->mutationService->reserveWorkOrderMaterials(
            $this->workOrder,
            $this->warehouse->id,
            [
                ['item_id' => $this->dropcoreItem->id, 'quantity' => 35],
            ],
            $this->supervisor->id
        );

        $stock = InventoryStock::where('warehouse_id', $this->warehouse->id)
            ->where('item_id', $this->dropcoreItem->id)
            ->first();
        $this->assertEquals(35.0, (float) $stock->reserved_quantity);

        // Batalkan reservasi
        $this->mutationService->releaseWorkOrderReservation($this->workOrder, $this->supervisor->id);

        $stock->refresh();
        $this->assertEquals(0.0, (float) $stock->reserved_quantity);
        $this->assertEquals(100.0, (float) $stock->quantity);
        $this->assertEquals(100.0, $stock->available_quantity);

        $requisition->refresh();
        $this->assertEquals('cancelled', $requisition->status);
    }

    /**
     * Test 4: Pengeluaran fisik material (Dispatch) memotong stok fisik gudang dan membuat Custody teknisi.
     */
    public function test_issue_work_order_materials_decrements_physical_stock_and_creates_custody(): void
    {
        InventoryStock::create([
            'warehouse_id' => $this->warehouse->id,
            'item_id' => $this->dropcoreItem->id,
            'quantity' => 100,
            'reserved_quantity' => 0,
            'branch_id' => $this->branch->id,
        ]);

        // Reservasi dulu 50m
        $this->mutationService->reserveWorkOrderMaterials(
            $this->workOrder,
            $this->warehouse->id,
            [
                ['item_id' => $this->dropcoreItem->id, 'quantity' => 50],
            ],
            $this->supervisor->id
        );

        // Keluarkan material dari gudang ke teknisi pelaksana SPK
        $dispatch = $this->mutationService->issueWorkOrderMaterials(
            $this->workOrder,
            $this->warehouse->id,
            [
                ['item_id' => $this->dropcoreItem->id, 'quantity' => 50],
            ],
            $this->technician->id,
            $this->supervisor->id,
            'Penyerahan material dropcore untuk PSB'
        );

        $this->assertInstanceOf(InventoryDispatch::class, $dispatch);
        $this->assertEquals('dispatched', $dispatch->status);
        $this->assertEquals($this->workOrder->id, $dispatch->work_order_id);

        // Stok fisik gudang berkurang dari 100 -> 50
        $stock = InventoryStock::where('warehouse_id', $this->warehouse->id)
            ->where('item_id', $this->dropcoreItem->id)
            ->first();
        $this->assertEquals(50.0, (float) $stock->quantity);
        $this->assertEquals(0.0, (float) $stock->reserved_quantity);

        // Mutasi stok tercatat
        $mutation = InventoryStockMutation::where('warehouse_id', $this->warehouse->id)
            ->where('item_id', $this->dropcoreItem->id)
            ->latest('id')
            ->first();
        $this->assertEquals('outbound_dispatch', $mutation->type);
        $this->assertEquals(50.0, (float) $mutation->qty_out);

        // Custody tercatat pada teknisi
        $custody = InventoryCustody::where('holder_id', $this->technician->id)
            ->where('item_id', $this->dropcoreItem->id)
            ->first();
        $this->assertNotNull($custody);
        $this->assertEquals(50.0, (float) $custody->quantity);
        $this->assertEquals(0.0, (float) $custody->used_quantity);
        $this->assertEquals(0.0, (float) $custody->returned_quantity);
        $this->assertEquals('in_custody', $custody->status);
        $this->assertEquals($this->workOrder->id, $custody->work_order_id);
    }

    /**
     * Test 5: Teknisi dapat mengonfirmasi penerimaan material (Acknowledge Receipt) via API.
     */
    public function test_technician_can_acknowledge_custody_receipt_via_api(): void
    {
        $custody = InventoryCustody::create([
            'item_id' => $this->dropcoreItem->id,
            'holder_id' => $this->technician->id,
            'holder_type' => 'technician',
            'quantity' => 100,
            'used_quantity' => 0,
            'returned_quantity' => 0,
            'status' => 'in_transit',
            'branch_id' => $this->branch->id,
            'work_order_id' => $this->workOrder->id,
        ]);

        Sanctum::actingAs($this->technician);

        $response = $this->postJson('/api/mobile/inventory/custody/acknowledge', [
            'custody_id' => $custody->id,
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'acknowledged_count' => 1,
                ],
            ]);

        $custody->refresh();
        $this->assertNotNull($custody->acknowledged_at);
        $this->assertEquals($this->technician->id, $custody->acknowledged_by);
        $this->assertEquals('in_custody', $custody->status);
    }

    /**
     * Test 6: Pemakaian material serial di lapangan otomatis meregistrasikan Installed Asset.
     */
    public function test_record_work_order_material_usage_auto_registers_installed_asset_for_serialized_item(): void
    {
        $sn = 'ZTEG-A9B8C7D6';

        // Custody ONT di bagasi teknisi
        $custody = InventoryCustody::create([
            'item_id' => $this->onuItem->id,
            'holder_id' => $this->technician->id,
            'holder_type' => 'technician',
            'quantity' => 1,
            'used_quantity' => 0,
            'returned_quantity' => 0,
            'status' => 'in_custody',
            'branch_id' => $this->branch->id,
            'work_order_id' => $this->workOrder->id,
        ]);

        // Teknisi mencatat pemakaian material ONT di SPK
        $result = $this->mutationService->recordWorkOrderMaterialUsage(
            $this->workOrder->id,
            $this->technician->id,
            $custody->id,
            1.0,
            $this->onuItem->name,
            $sn,
            'Pemasangan ONT pelanggan baru di ruang tengah'
        );

        $this->assertTrue($result['success']);

        // Assert custody terpotong
        $custody->refresh();
        $this->assertEquals(1.0, (float) $custody->used_quantity);
        $this->assertEquals('used', $custody->status);

        // Assert MaterialUsage SSOT terbentuk
        $usage = MaterialUsage::where('work_order_id', $this->workOrder->id)->first();
        $this->assertNotNull($usage);
        $this->assertEquals($sn, $usage->serial_number);

        // Assert Asset otomatis teregistrasi sebagai 'installed'
        $asset = Asset::where('serial_number', $sn)->first();
        $this->assertNotNull($asset, 'Asset dengan serial number ONT harus otomatis terdaftar!');
        $this->assertEquals('installed', $asset->status);
        $this->assertEquals($this->customer->id, $asset->customer_id);
        $this->assertEquals($this->workOrder->id, $asset->work_order_id);
        $this->assertEquals($this->branch->id, $asset->branch_id);
        $this->assertEquals($this->workOrder->latitude, (float) $asset->latitude);
        $this->assertEquals($this->workOrder->longitude, (float) $asset->longitude);
    }

    /**
     * Test 7: Pengembalian sisa material bagasi ke gudang menambah stok gudang dan mencegah overreturn.
     */
    public function test_return_custody_to_warehouse_restocks_warehouse_and_prevents_overreturn(): void
    {
        InventoryStock::create([
            'warehouse_id' => $this->warehouse->id,
            'item_id' => $this->dropcoreItem->id,
            'quantity' => 20,
            'reserved_quantity' => 0,
            'branch_id' => $this->branch->id,
        ]);

        // Teknisi memiliki 50m di bagasi, 30m sudah dipakai (sisa 20m)
        $custody = InventoryCustody::create([
            'item_id' => $this->dropcoreItem->id,
            'holder_id' => $this->technician->id,
            'holder_type' => 'technician',
            'quantity' => 50,
            'used_quantity' => 30,
            'returned_quantity' => 0,
            'status' => 'in_custody',
            'branch_id' => $this->branch->id,
            'work_order_id' => $this->workOrder->id,
        ]);

        // Uji Overreturn: Coba retur 25m padahal sisa hanya 20m -> harus lempar InvalidArgumentException
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('melebihi sisa material yang tersedia di bagasi');

        try {
            $this->mutationService->returnCustodyToWarehouse(
                $custody->id,
                25.0,
                $this->warehouse->id,
                'Coba retur melebihi sisa',
                $this->technician->id
            );
        } catch (\InvalidArgumentException $e) {
            // Lanjutkan uji sukses retur 20m yang sah
            $returnDoc = $this->mutationService->returnCustodyToWarehouse(
                $custody->id,
                20.0,
                $this->warehouse->id,
                'Retur sisa kabel dropcore PSB',
                $this->technician->id,
                'good'
            );

            $this->assertInstanceOf(InventoryReturn::class, $returnDoc);
            $this->assertEquals('completed', $returnDoc->status);

            // Stok fisik gudang bertambah dari 20 -> 40
            $stock = InventoryStock::where('warehouse_id', $this->warehouse->id)
                ->where('item_id', $this->dropcoreItem->id)
                ->first();
            $this->assertEquals(40.0, (float) $stock->quantity);

            // Custody berstatus returned karena used + returned = 50 (habis)
            $custody->refresh();
            $this->assertEquals(20.0, (float) $custody->returned_quantity);
            $this->assertEquals('returned', $custody->status);

            // Lempar kembali exception agar PHPUnit memenuhi expectException
            throw $e;
        }
    }

    /**
     * Test 8: Rekonsiliasi custody mendeteksi kondisi seimbang (balanced) dan selisih (discrepancy).
     */
    public function test_reconcile_technician_custody_detects_balance_and_discrepancies(): void
    {
        // 1. Kasus Seimbang (Balanced)
        $custodyBalanced = InventoryCustody::create([
            'item_id' => $this->dropcoreItem->id,
            'holder_id' => $this->technician->id,
            'holder_type' => 'technician',
            'quantity' => 100,
            'used_quantity' => 60,
            'returned_quantity' => 40,
            'status' => 'returned',
            'branch_id' => $this->branch->id,
        ]);

        // Buat record MaterialUsage yang cocok dengan used_quantity (60)
        MaterialUsage::create([
            'work_order_id' => $this->workOrder->id,
            'custody_id' => $custodyBalanced->id,
            'item_id' => $this->dropcoreItem->id,
            'material_id' => (string) $custodyBalanced->id,
            'material_name' => $this->dropcoreItem->name,
            'quantity' => 60,
        ]);

        $reportBalanced = $this->mutationService->reconcileTechnicianCustody($this->technician->id, $this->branch->id);
        $this->assertTrue($reportBalanced['is_balanced']);
        $this->assertEquals(0, $reportBalanced['discrepancies_count']);

        // 2. Kasus Discrepancy (Selisih data: used_quantity dicatat 80, tapi MaterialUsage riil hanya 50)
        $custodyCorrupt = InventoryCustody::create([
            'item_id' => $this->dropcoreItem->id,
            'holder_id' => $this->technician->id,
            'holder_type' => 'technician',
            'quantity' => 100,
            'used_quantity' => 80, // Ada selisih 30
            'returned_quantity' => 10,
            'status' => 'in_custody',
            'branch_id' => $this->branch->id,
        ]);

        MaterialUsage::create([
            'work_order_id' => $this->workOrder->id,
            'custody_id' => $custodyCorrupt->id,
            'item_id' => $this->dropcoreItem->id,
            'material_id' => (string) $custodyCorrupt->id,
            'material_name' => $this->dropcoreItem->name,
            'quantity' => 50,
        ]);

        $reportCorrupt = $this->mutationService->reconcileTechnicianCustody($this->technician->id, $this->branch->id);
        $this->assertFalse($reportCorrupt['is_balanced']);
        $this->assertGreaterThan(0, $reportCorrupt['discrepancies_count']);

        $discrepancy = collect($reportCorrupt['discrepancies'])->firstWhere('custody_id', $custodyCorrupt->id);
        $this->assertNotNull($discrepancy);
        $this->assertEquals(30.0, (float) $discrepancy['difference']);
    }

    /**
     * Test 9: Registrasi Aset Saldo Awal (Opening Installed Asset) tidak memotong stok gudang.
     */
    public function test_register_opening_installed_asset_does_not_deduct_warehouse_stock(): void
    {
        InventoryStock::create([
            'warehouse_id' => $this->warehouse->id,
            'item_id' => $this->onuItem->id,
            'quantity' => 5,
            'reserved_quantity' => 0,
            'branch_id' => $this->branch->id,
        ]);

        $openingAsset = $this->mutationService->registerOpeningInstalledAsset([
            'code' => 'AST-ODP-MDN-001',
            'name' => 'ODP 8 Port Merdeka',
            'type' => 'odp',
            'branch_id' => $this->branch->id,
            'latitude' => 3.5950,
            'longitude' => 98.6720,
        ], $this->supervisor->id);

        $this->assertInstanceOf(Asset::class, $openingAsset);
        $this->assertEquals('installed', $openingAsset->status);
        $this->assertTrue($openingAsset->custom_fields['is_opening_balance']);

        // Pastikan stok gudang SAMA SEKALI tidak tersentuh!
        $stock = InventoryStock::where('warehouse_id', $this->warehouse->id)
            ->where('item_id', $this->onuItem->id)
            ->first();
        $this->assertEquals(5.0, (float) $stock->quantity);
    }

    /**
     * Test 10: Validasi hierarki topologi jaringan dari ONU ke root (OLT).
     */
    public function test_asset_topology_chain_traversal(): void
    {
        $olt = Asset::create([
            'code' => 'AST-OLT-01',
            'name' => 'OLT ZTE C320 Pusat',
            'type' => 'olt',
            'status' => 'installed',
            'branch_id' => $this->branch->id,
        ]);

        $odc = Asset::create([
            'code' => 'AST-ODC-01',
            'name' => 'ODC 144 Port Segmen 1',
            'type' => 'odc',
            'status' => 'installed',
            'parent_asset_id' => $olt->id,
            'branch_id' => $this->branch->id,
        ]);

        $odp = Asset::create([
            'code' => 'AST-ODP-01',
            'name' => 'ODP 8 Port Gang Kelinci',
            'type' => 'odp',
            'status' => 'installed',
            'parent_asset_id' => $odc->id,
            'branch_id' => $this->branch->id,
        ]);

        $splitter = Asset::create([
            'code' => 'AST-SPL-01',
            'name' => 'Splitter 1:8 ODP Gang Kelinci',
            'type' => 'splitter',
            'status' => 'installed',
            'parent_asset_id' => $odp->id,
            'branch_id' => $this->branch->id,
        ]);

        $onu = Asset::create([
            'code' => 'AST-ONU-01',
            'name' => 'Modem ONT Budi Santoso',
            'type' => 'onu',
            'serial_number' => 'ZTEG-TOPOLOGY-01',
            'status' => 'installed',
            'parent_asset_id' => $splitter->id,
            'customer_id' => $this->customer->id,
            'branch_id' => $this->branch->id,
        ]);

        // Dapatkan Topology Chain dari level terbawah (ONU)
        $chain = $onu->getTopologyChain();

        $this->assertCount(5, $chain);
        $this->assertEquals('AST-ONU-01', $chain[0]['code']);
        $this->assertEquals('AST-SPL-01', $chain[1]['code']);
        $this->assertEquals('AST-ODP-01', $chain[2]['code']);
        $this->assertEquals('AST-ODC-01', $chain[3]['code']);
        $this->assertEquals('AST-OLT-01', $chain[4]['code']);
    }

    /**
     * Test 11: Endpoint Mobile API rekonsiliasi stok bagasi teknisi.
     */
    public function test_mobile_api_reconciliation_endpoint(): void
    {
        InventoryCustody::create([
            'item_id' => $this->dropcoreItem->id,
            'holder_id' => $this->technician->id,
            'holder_type' => 'technician',
            'quantity' => 10,
            'used_quantity' => 0,
            'returned_quantity' => 0,
            'status' => 'in_custody',
            'branch_id' => $this->branch->id,
        ]);

        Sanctum::actingAs($this->technician);

        $response = $this->getJson('/api/mobile/inventory/reconciliation');

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'technician_id' => $this->technician->id,
                    'is_balanced' => true,
                ],
            ]);
    }

    /**
     * Test 12: Endpoint Mobile API registrasi aset terpasang di lapangan.
     */
    public function test_mobile_api_asset_register_endpoint(): void
    {
        Sanctum::actingAs($this->technician);

        $response = $this->postJson('/api/mobile/inventory/assets/register', [
            'name' => 'Modem ONT Lapangan Pelanggan',
            'serial_number' => 'ZTEG-MOB-REG-01',
            'type' => 'onu',
            'customer_id' => $this->customer->id,
            'work_order_id' => $this->workOrder->id,
            'latitude' => 3.5952,
            'longitude' => 98.6722,
            'condition' => 'good',
        ]);

        $response->assertStatus(201)
            ->assertJson([
                'success' => true,
                'data' => [
                    'serial_number' => 'ZTEG-MOB-REG-01',
                    'status' => 'installed',
                ],
            ]);

        $this->assertDatabaseHas('assets', [
            'serial_number' => 'ZTEG-MOB-REG-01',
            'customer_id' => $this->customer->id,
            'work_order_id' => $this->workOrder->id,
            'status' => 'installed',
        ]);
    }
}
