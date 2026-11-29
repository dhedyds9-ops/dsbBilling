<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce;

use App\Models\Inventory\InventoryCustody;
use App\Models\Inventory\InventoryUsage;
use App\Models\Inventory\Item;
use App\Models\Master\Branch;
use App\Models\User;
use App\Models\Workforce\MaterialUsage;
use App\Models\Workforce\WorkOrder;
use App\Services\Inventory\StockMutationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Tests\TestCase;

class MaterialCustodyDeductionTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $branch;
    protected User $technician;
    protected WorkOrder $workOrder;
    protected Item $item;
    protected StockMutationService $mutationService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::create([
            'name' => 'Cabang Utama',
            'code' => 'JKT',
            'is_active' => true,
        ]);

        $this->technician = User::factory()->create([
            'name' => 'Budi Santoso',
            'branch_id' => $this->branch->id,
            'job_function' => 'technician',
        ]);

        $this->workOrder = WorkOrder::create([
            'uuid' => (string) Str::uuid(),
            'branch_id' => $this->branch->id,
            'title' => 'Perbaikan FO Putus',
            'status' => 'in_progress',
            'assigned_to' => $this->technician->id,
        ]);

        $this->item = Item::create([
            'name' => 'Fast Connector SC/UPC',
            'sku' => 'MAT-FC-001',
            'category' => 'connector',
            'unit' => 'pcs',
            'branch_id' => $this->branch->id,
            'is_serialized' => false,
            'is_active' => true,
        ]);

        $this->mutationService = app(StockMutationService::class);
    }

    public function test_record_work_order_material_usage_deducts_custody_and_creates_dual_ledgers(): void
    {
        // 1. Setup initial custody in technician bagasi
        $custody = InventoryCustody::create([
            'uuid' => (string) Str::uuid(),
            'item_id' => $this->item->id,
            'holder_id' => $this->technician->id,
            'holder_type' => 'technician',
            'quantity' => 10,
            'used_quantity' => 0,
            'returned_quantity' => 0,
            'status' => 'in_custody',
            'branch_id' => $this->branch->id,
        ]);

        // 2. Technician uses 3 pcs on the work order
        $result = $this->mutationService->recordWorkOrderMaterialUsage(
            workOrderId: $this->workOrder->id,
            technicianId: $this->technician->id,
            materialIdOrCustodyId: $custody->id,
            quantity: 3,
            notes: 'Pemasangan konektor baru'
        );

        $this->assertTrue($result['success']);
        $this->assertEquals(3, (float) $result['material_usage']->quantity);

        // 3. Verify custody balance reduced
        $custody->refresh();
        $this->assertEquals(3, (float) $custody->used_quantity);
        $this->assertEquals('in_custody', $custody->status);

        // 4. Verify MaterialUsage recorded and linked to WorkOrder
        $materialUsage = MaterialUsage::where('work_order_id', $this->workOrder->id)->first();
        $this->assertNotNull($materialUsage);
        $this->assertEquals(3, (float) $materialUsage->quantity);
        $this->assertEquals($custody->id, $materialUsage->custody_id);
        $this->assertEquals($this->item->id, $materialUsage->item_id);

        // 5. Verify InventoryUsage ledger created and linked
        $inventoryUsage = InventoryUsage::where('work_order_id', $this->workOrder->id)->first();
        $this->assertNotNull($inventoryUsage);
        $this->assertEquals($this->technician->id, $inventoryUsage->technician_id);
        $this->assertEquals($inventoryUsage->id, $materialUsage->inventory_usage_id);
    }

    public function test_negative_stock_prevention_throws_invalid_argument_exception(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/melebihi sisa stok di bagasi Anda/i');

        // Custody only has 2 available
        $custody = InventoryCustody::create([
            'uuid' => (string) Str::uuid(),
            'item_id' => $this->item->id,
            'holder_id' => $this->technician->id,
            'holder_type' => 'technician',
            'quantity' => 2,
            'used_quantity' => 0,
            'returned_quantity' => 0,
            'status' => 'in_custody',
            'branch_id' => $this->branch->id,
        ]);

        // Attempting to consume 5 pcs must fail
        $this->mutationService->recordWorkOrderMaterialUsage(
            workOrderId: $this->workOrder->id,
            technicianId: $this->technician->id,
            materialIdOrCustodyId: $custody->id,
            quantity: 5
        );
    }

    public function test_item_not_in_custody_throws_invalid_argument_exception(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/tidak tersedia di bagasi\/custody teknisi/i');

        // No custody exists for this item
        $this->mutationService->recordWorkOrderMaterialUsage(
            workOrderId: $this->workOrder->id,
            technicianId: $this->technician->id,
            materialIdOrCustodyId: $this->item->id,
            quantity: 1,
            materialName: $this->item->name
        );
    }

    public function test_cross_branch_isolation_throws_authorization_exception(): void
    {
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        $this->expectExceptionMessageMatches('/Pemisahan tenant/i');

        $otherBranch = Branch::create(['name' => 'Cabang Surabaya', 'code' => 'SBY', 'is_active' => true]);
        $otherTechnician = User::factory()->create([
            'branch_id' => $otherBranch->id,
            'job_function' => 'technician',
        ]);

        // otherTechnician belongs to SBY, but workOrder belongs to JKT
        $this->mutationService->recordWorkOrderMaterialUsage(
            workOrderId: $this->workOrder->id,
            technicianId: $otherTechnician->id,
            materialIdOrCustodyId: 1,
            quantity: 1
        );
    }

    public function test_idempotency_key_prevents_duplicate_deduction(): void
    {
        $custody = InventoryCustody::create([
            'uuid' => (string) Str::uuid(),
            'item_id' => $this->item->id,
            'holder_id' => $this->technician->id,
            'holder_type' => 'technician',
            'quantity' => 10,
            'used_quantity' => 0,
            'returned_quantity' => 0,
            'status' => 'in_custody',
            'branch_id' => $this->branch->id,
        ]);

        $idempotencyKey = 'IDEMPOTENT-TEST-' . Str::random(10);

        // First call
        $first = $this->mutationService->recordWorkOrderMaterialUsage(
            workOrderId: $this->workOrder->id,
            technicianId: $this->technician->id,
            materialIdOrCustodyId: $custody->id,
            quantity: 2,
            idempotencyKey: $idempotencyKey
        );
        $this->assertFalse($first['already_recorded'] ?? false);

        $custody->refresh();
        $this->assertEquals(2, (float) $custody->used_quantity);

        // Second call with same idempotency key
        $second = $this->mutationService->recordWorkOrderMaterialUsage(
            workOrderId: $this->workOrder->id,
            technicianId: $this->technician->id,
            materialIdOrCustodyId: $custody->id,
            quantity: 2,
            idempotencyKey: $idempotencyKey
        );
        $this->assertTrue($second['already_recorded'] ?? false);

        // Custody quantity must NOT be deducted again (still 2, not 4)
        $custody->refresh();
        $this->assertEquals(2, (float) $custody->used_quantity);
    }
}
