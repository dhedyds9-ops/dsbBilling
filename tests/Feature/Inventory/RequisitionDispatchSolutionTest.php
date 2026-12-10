<?php

namespace Tests\Feature\Inventory;

use App\Enums\UserRole;
use App\Models\Inventory\InventoryDispatch;
use App\Models\Inventory\InventoryRequisition;
use App\Models\Inventory\InventoryStock;
use App\Models\Inventory\Item;
use App\Models\Inventory\Warehouse;
use App\Models\Master\Branch;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RequisitionDispatchSolutionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $reseller;
    private Warehouse $warehouse;
    private Item $item;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (UserRole::cases() as $role) {
            Role::firstOrCreate(['name' => $role->value], ['display_name' => ucfirst($role->value)]);
        }

        $branch = Branch::factory()->create(['name' => 'Cabang Uji']);

        $this->admin = User::factory()->create([
            'name' => 'Admin Gudang',
            'branch_id' => $branch->id,
            'job_function' => 'GUDANG',
        ]);
        $this->admin->attachRole(UserRole::Administrator->value);

        \App\Models\Workforce\Attendance::create([
            'technician_id' => $this->admin->id,
            'date' => \Carbon\Carbon::today(),
            'checked_in_at' => now(),
            'status' => 'checked_in',
        ]);

        $this->reseller = User::factory()->create([
            'name' => 'Reseller Mitra',
            'branch_id' => $branch->id,
        ]);
        $this->reseller->attachRole(UserRole::Reseller->value);

        $this->warehouse = Warehouse::create([
            'uuid' => (string) \Str::uuid(),
            'name' => 'Gudang Pusat',
            'code' => 'GDG-PST',
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);

        $this->item = Item::create([
            'name' => 'Kabel Dropcore 150m',
            'sku' => 'DC-150',
            'category' => 'Kabel Dropcore',
            'type' => 'consumable',
            'unit' => 'roll',
            'is_serialized' => false,
            'is_active' => true,
        ]);

        InventoryStock::create([
            'warehouse_id' => $this->warehouse->id,
            'item_id' => $this->item->id,
            'quantity' => 10,
        ]);
    }

    public function test_approve_and_dispatch_executes_dispatch_stock_mutation_and_custody_in_one_click(): void
    {
        $this->actingAs($this->admin);

        $req = InventoryRequisition::create([
            'uuid' => (string) \Str::uuid(),
            'requisition_number' => 'REQ-TEST-001',
            'requester_id' => $this->reseller->id,
            'requester_type' => 'reseller',
            'warehouse_id' => $this->warehouse->id,
            'branch_id' => $this->warehouse->branch_id,
            'distribution_method' => 'pickup_reseller',
            'status' => 'pending',
        ]);

        $req->items()->create([
            'item_id' => $this->item->id,
            'quantity_requested' => 2,
        ]);

        Livewire::test(\App\Livewire\Inventory\Requisition\Index::class)
            ->call('openApprovalModal', $req->id)
            ->call('approveAndDispatch')
            ->assertHasNoErrors()
            ->assertNoRedirect()
            ->assertSet('showApprovalModal', false);

        $freshReq = $req->fresh();
        $this->assertEquals('dispatched', $freshReq->status);
        $this->assertEquals($this->admin->id, $freshReq->approved_by);
        $this->assertEquals(2, (float) $freshReq->items()->first()->quantity_dispatched);

        $dispatch = InventoryDispatch::where('requisition_id', $req->id)->first();
        $this->assertNotNull($dispatch);
        $this->assertEquals('dispatched', $dispatch->status);

        $this->assertEquals(8, (float) InventoryStock::where('warehouse_id', $this->warehouse->id)->where('item_id', $this->item->id)->first()->quantity);
        $this->assertDatabaseHas('inventory_custodies', [
            'dispatch_id' => $dispatch->id,
            'requisition_id' => $req->id,
            'item_id' => $this->item->id,
            'holder_id' => $this->reseller->id,
            'quantity' => 2,
        ]);
    }

    public function test_solusi_b_dispatch_form_auto_populates_when_requisition_selected(): void
    {
        $this->actingAs($this->admin);

        $req = InventoryRequisition::create([
            'uuid' => (string) \Str::uuid(),
            'requisition_number' => 'REQ-TEST-002',
            'requester_id' => $this->reseller->id,
            'requester_type' => 'reseller',
            'warehouse_id' => $this->warehouse->id,
            'distribution_method' => 'pickup_reseller',
            'status' => 'approved',
            'approved_by' => $this->admin->id,
            'approved_at' => now(),
        ]);

        $req->items()->create([
            'item_id' => $this->item->id,
            'quantity_requested' => 3,
            'quantity_approved' => 3,
            'quantity_dispatched' => 0,
        ]);

        Livewire::test(\App\Livewire\Inventory\Dispatch\Index::class)
            ->call('openCreateModal')
            ->set('selected_requisition_id', $req->id)
            ->assertSet('warehouse_id', $this->warehouse->id)
            ->assertSet('recipient_id', $this->reseller->id)
            ->assertSet('distribution_method', 'pickup_reseller')
            ->call('saveDispatch')
            ->assertHasNoErrors();

        $latestDispatch = InventoryDispatch::latest('id')->first();
        $this->assertNotNull($latestDispatch);
        $this->assertEquals($req->id, $latestDispatch->requisition_id);

        // Requisition otomatis ter-dispatch
        $freshReq = $req->fresh();
        $this->assertEquals(3, $freshReq->items()->first()->quantity_dispatched);
        $this->assertEquals('dispatched', $freshReq->status);

        // Stok gudang berkurang 3 (10 - 3 = 7)
        $this->assertEquals(7, InventoryStock::where('warehouse_id', $this->warehouse->id)->where('item_id', $this->item->id)->first()->quantity);
    }

    public function test_approve_and_dispatch_requires_serial_numbers_for_serialized_items(): void
    {
        $this->actingAs($this->admin);

        $ont = Item::create([
            'name' => 'ONT ZTE F670L',
            'sku' => 'ONT-F670L',
            'category' => 'Active Equipment',
            'type' => 'device',
            'unit' => 'unit',
            'is_serialized' => true,
            'is_active' => true,
        ]);

        InventoryStock::create([
            'warehouse_id' => $this->warehouse->id,
            'item_id' => $ont->id,
            'quantity' => 2,
        ]);

        $sn1 = \App\Models\Inventory\ItemSerial::create([
            'item_id' => $ont->id,
            'serial_number' => 'ZTE-SN-001',
            'warehouse_id' => $this->warehouse->id,
            'branch_id' => $this->warehouse->branch_id,
            'status' => 'in_warehouse',
            'condition' => 'good',
        ]);

        $req = InventoryRequisition::create([
            'uuid' => (string) \Str::uuid(),
            'requisition_number' => 'REQ-TEST-SN-001',
            'requester_id' => $this->reseller->id,
            'requester_type' => 'reseller',
            'warehouse_id' => $this->warehouse->id,
            'branch_id' => $this->warehouse->branch_id,
            'distribution_method' => 'pickup_reseller',
            'status' => 'pending',
        ]);

        $reqItem = $req->items()->create([
            'item_id' => $ont->id,
            'quantity_requested' => 1,
        ]);

        // Missing SN must fail validation instead of creating corrupt non-serial custody
        Livewire::test(\App\Livewire\Inventory\Requisition\Index::class)
            ->call('openApprovalModal', $req->id)
            ->call('approveAndDispatch')
            ->assertHasErrors("approvalSerials.{$reqItem->id}");

        $this->assertEquals('pending', $req->fresh()->status);

        // Selecting exact SN succeeds and assigns ItemSerial + InventoryCustody
        Livewire::test(\App\Livewire\Inventory\Requisition\Index::class)
            ->call('openApprovalModal', $req->id)
            ->set("approvalSerials.{$reqItem->id}.selected", ['ZTE-SN-001'])
            ->call('approveAndDispatch')
            ->assertHasNoErrors()
            ->assertSet('showApprovalModal', false);

        $this->assertEquals('dispatched', $req->fresh()->status);
        $this->assertEquals('in_custody_reseller', $sn1->fresh()->status);
        $this->assertEquals($this->reseller->id, $sn1->fresh()->custodian_id);
        $this->assertDatabaseHas('inventory_custodies', [
            'requisition_id' => $req->id,
            'item_id' => $ont->id,
            'item_serial_id' => $sn1->id,
            'holder_id' => $this->reseller->id,
        ]);
    }

    public function test_procurement_request_cannot_be_dispatched_via_approve_and_dispatch(): void
    {
        $this->actingAs($this->admin);

        $req = InventoryRequisition::create([
            'uuid' => (string) \Str::uuid(),
            'requisition_number' => 'REQ-PROC-001',
            'requester_id' => $this->reseller->id,
            'requester_type' => 'reseller',
            'requisition_type' => 'procurement_request',
            'warehouse_id' => $this->warehouse->id,
            'branch_id' => $this->warehouse->branch_id,
            'distribution_method' => 'pickup_reseller',
            'status' => 'pending',
        ]);

        $req->items()->create([
            'item_id' => $this->item->id,
            'quantity_requested' => 5,
        ]);

        Livewire::test(\App\Livewire\Inventory\Requisition\Index::class)
            ->call('openApprovalModal', $req->id)
            ->call('approveAndDispatch')
            ->assertHasErrors('approvalDispatch');

        $this->assertEquals('pending', $req->fresh()->status);
        $this->assertSame(0, InventoryDispatch::where('requisition_id', $req->id)->count());
    }
}
