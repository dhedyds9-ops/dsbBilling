<?php

namespace Tests\Feature;

use App\Livewire\Isp\Technician\Material\Index;
use App\Models\Inventory\InventoryCustody;
use App\Models\Inventory\InventoryUsage;
use App\Models\Inventory\InventoryUsageItem;
use App\Models\Inventory\Item;
use App\Models\Master\Branch;
use App\Models\Role;
use App\Models\User;
use App\Models\Workforce\Attendance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Src\Domain\Workforce\Enums\AttendanceStatus;
use Tests\TestCase;

class TechnicianMaterialWebTest extends TestCase
{
    use RefreshDatabase;

    private function createCheckedInTechnician(): array
    {
        $branch = Branch::create([
            'name' => 'Cabang Utama',
            'code' => 'CU',
            'is_active' => true,
        ]);

        $role = Role::firstOrCreate(
            ['name' => 'technician'],
            ['display_name' => 'Technician', 'guard_name' => 'web']
        );

        $user = User::factory()->create([
            'branch_id' => $branch->id,
            'job_function' => 'TECHNICIAN',
        ]);
        $user->roles()->syncWithoutDetaching([$role->id]);

        Attendance::create([
            'technician_id' => $user->id,
            'date' => now()->toDateString(),
            'checked_in_at' => now(),
            'status' => AttendanceStatus::CHECKED_IN->value,
        ]);

        return [$branch, $user];
    }

    public function test_pemakaian_tab_uses_valid_material_icons_and_notranslate_attributes(): void
    {
        [$branch, $user] = $this->createCheckedInTechnician();

        $item = Item::create([
            'name' => 'Patchcord SC/APC 3M',
            'sku' => 'MAT-PC-001',
            'category' => 'konektor',
            'unit' => 'pcs',
            'branch_id' => $branch->id,
            'is_serialized' => false,
            'is_active' => true,
        ]);

        $custody = InventoryCustody::create([
            'uuid' => (string) Str::uuid(),
            'item_id' => $item->id,
            'holder_id' => $user->id,
            'holder_type' => 'technician',
            'quantity' => 5,
            'used_quantity' => 2,
            'returned_quantity' => 0,
            'status' => 'in_custody',
            'branch_id' => $branch->id,
        ]);

        $usage = InventoryUsage::create([
            'technician_id' => $user->id,
            'work_order_type' => 'maintenance',
            'usage_date' => now()->toDateString(),
            'branch_id' => $branch->id,
            'notes' => 'Perbaikan redaman pelanggan',
        ]);

        InventoryUsageItem::create([
            'usage_id' => $usage->id,
            'custody_id' => $custody->id,
            'item_id' => $item->id,
            'quantity' => 2,
            'notes' => 'Dipakai 2 pcs',
        ]);

        $response = $this->actingAs($user)->get('/technician-portal/material?activeTab=pemakaian');
        $response->assertStatus(200);
        $response->assertSee($usage->usage_number);
        $response->assertSee('Patchcord SC/APC 3M');

        // Ensure invalid ligatures & broken utility classes are eliminated
        $response->assertDontSee('history_toggle_drop', false);
        $response->assertDontSee('check_small', false);
        $response->assertDontSee('py-0.2', false);

        // Layout must keep zero-specificity :where(.material-symbols-outlined) rule
        $response->assertSee(':where(.material-symbols-outlined)', false);

        // Verify valid icons & notranslate attributes render cleanly in pemakaian cards
        $response->assertSeeHtml('translate="no" style="font-size:20px">history</span>');
        $response->assertSeeHtml('translate="no">check</span>');

        // Ensure materialManager alpine factory is injected in <head> before x-data
        $content = $response->getContent();
        $headScriptPos = strpos($content, 'window.materialManager = function');
        $xDataPos = strpos($content, 'x-data="materialManager()"');
        $this->assertNotFalse($headScriptPos);
        $this->assertNotFalse($xDataPos);
        $this->assertLessThan($xDataPos, $headScriptPos);
    }

    public function test_material_component_renders_single_root_across_all_tabs(): void
    {
        [, $user] = $this->createCheckedInTechnician();
        $this->actingAs($user);

        foreach (['stok', 'gudang', 'pemakaian', 'permintaan'] as $tab) {
            $test = Livewire::test(Index::class, ['activeTab' => $tab]);
            $test->assertStatus(200);
            $html = ltrim($test->html());
            $this->assertStringStartsWith('<div', $html);
            $test->assertDontSee('history_toggle_drop', false);
            $test->assertDontSee('check_small', false);
        }
    }
}
