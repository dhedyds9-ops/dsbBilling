<?php

namespace Tests\Feature;

use App\Models\ACS\ACSDevice;
use App\Models\Customer\CustomerService;
use App\Models\ISP\Olt;
use App\Models\ISP\Onu;
use App\Models\Master\Branch;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class ReproResellerAcsShowTest extends TestCase
{
    use RefreshDatabase;

    private function reseller(string $email = 'repro_reseller@dsbilling.test'): User
    {
        $role = Role::firstOrCreate(['name' => 'reseller'], ['display_name' => 'Reseller', 'guard_name' => 'web']);
        $branch = Branch::firstOrCreate(['code' => 'BR-REPRO'], ['name' => 'Cabang Repro']);
        $user = User::factory()->create([
            'name' => 'Repro Reseller',
            'email' => $email,
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);
        $user->roles()->attach($role->id);
        return $user;
    }

    private function olt(): Olt
    {
        return Olt::create([
            'name' => 'OLT REPRO',
            'code' => 'OLT-REPRO',
            'ip_address' => '10.9.9.9',
            'status' => 'online',
        ]);
    }

    public function test_device_linked_to_unbound_onu(): void
    {
        Http::fake(fn () => Http::response([], 200));
        $reseller = $this->reseller();

        $onu = Onu::create([
            'name' => 'ONU Repro',
            'olt_id' => $this->olt()->id,
            'serial_number' => 'HWTCREPROUNB1',
            'status' => 'active',
        ]);

        $device = ACSDevice::create([
            'device_id' => 'HWTC-REPRO-A',
            'uuid' => 'HWTC-REPRO-A',
            'serial_number' => 'HWTCREPROUNB1',
            'manufacturer' => 'Huawei',
            'product_class' => 'HG8245H',
            'status' => 'online',
            'onu_id' => $onu->id,
        ]);

        $this->actingAs($reseller);
        Livewire::test(\App\Livewire\ResellerPortal\Network\AcsDevice\Show::class, ['id' => $device->id])
            ->assertStatus(200);
    }

    public function test_device_linked_to_onu_bound_to_other_reseller(): void
    {
        Http::fake(fn () => Http::response([], 200));
        $reseller = $this->reseller();
        $other = $this->reseller('other_reseller@dsbilling.test');

        $customer = \App\Models\CRM\Customer::create([
            'name' => 'Pelanggan Lain',
            'code' => 'CUST-OTHER',
            'phone' => '081200000000',
            'reseller_id' => $other->id,
            'branch_id' => $other->branch_id,
        ]);

        $onu = Onu::create([
            'name' => 'ONU Bound Other',
            'olt_id' => $this->olt()->id,
            'serial_number' => 'HWTCREPROBND1',
            'status' => 'active',
        ]);

        CustomerService::create([
            'customer_id' => $customer->id,
            'onu_id' => $onu->id,
            'reseller_id' => $other->id,
            'status' => 'active',
        ]);

        $device = ACSDevice::create([
            'device_id' => 'HWTC-REPRO-B',
            'uuid' => 'HWTC-REPRO-B',
            'serial_number' => 'HWTCREPROBND1',
            'manufacturer' => 'Huawei',
            'product_class' => 'HG8245H',
            'status' => 'online',
            'onu_id' => $onu->id,
        ]);

        $this->actingAs($reseller);
        Livewire::test(\App\Livewire\ResellerPortal\Network\AcsDevice\Show::class, ['id' => $device->id])
            ->assertStatus(404);
    }

    public function test_device_with_empty_uuid_linked_to_unbound_onu(): void
    {
        Http::fake(fn () => Http::response([], 200));
        $reseller = $this->reseller();

        $onu = Onu::create([
            'name' => 'ONU Repro No UUID',
            'olt_id' => $this->olt()->id,
            'serial_number' => 'HWTCREPROUNB2',
            'status' => 'active',
        ]);

        $device = ACSDevice::create([
            'device_id' => 'HWTC-REPRO-C',
            'uuid' => '',
            'serial_number' => 'HWTCREPROUNB2',
            'manufacturer' => 'Huawei',
            'product_class' => 'HG8245H',
            'status' => 'online',
            'onu_id' => $onu->id,
        ]);

        $this->actingAs($reseller);
        Livewire::test(\App\Livewire\ResellerPortal\Network\AcsDevice\Show::class, ['id' => $device->id])
            ->assertStatus(200);
    }

    public function test_wan_manager_uses_serial_number_when_uuid_empty(): void
    {
        $requestedIds = [];

        Http::fake([
            '*/provisions*' => Http::response('', 200),
            '*/devices/*/tasks*' => Http::response(['_id' => 'taskEmptyUuid'], 200),
            '*/devices*' => function (\Illuminate\Http\Client\Request $request) use (&$requestedIds) {
                $requestedIds[] = $request->url();
                return Http::response([
                    '_id' => 'ZTEGEMPTYUUID1',
                    'InternetGatewayDevice' => [],
                ], 200);
            },
        ]);

        $reseller = $this->reseller();

        $device = ACSDevice::create([
            'device_id' => 'ZTEG-EMPTY-1',
            'uuid' => '',
            'serial_number' => 'ZTEGEMPTYUUID1',
            'manufacturer' => 'ZTE',
            'product_class' => 'F609',
            'status' => 'online',
        ]);

        $this->actingAs($reseller);

        Livewire::test(\App\Livewire\ACS\Device\WanManager::class, ['device' => $device])
            ->call('loadWans')
            ->assertSet('isLoading', false);

        $this->assertNotEmpty($requestedIds, 'GenieACS tidak dipanggil sama sekali.');
        foreach ($requestedIds as $url) {
            $this->assertStringNotContainsString('/devices//', $url, 'GenieACS dipanggil tanpa id perangkat: ' . $url);
        }
    }

    public function test_brand_new_device_with_no_relation_is_accessible(): void
    {
        Http::fake(fn () => Http::response([], 200));
        $reseller = $this->reseller();

        $device = ACSDevice::create([
            'device_id' => 'ZTEG-BRANDNEW-1',
            'uuid' => 'ZTEG-BRANDNEW-1',
            'serial_number' => 'ZTEGBRANDNEW1',
            'manufacturer' => 'ZTE',
            'product_class' => 'F609',
            'status' => 'offline',
        ]);

        $this->actingAs($reseller);
        Livewire::test(\App\Livewire\ResellerPortal\Network\AcsDevice\Show::class, ['id' => $device->id])
            ->assertStatus(200)
            ->assertSee('ZTEGBRANDNEW1');
    }

    public function test_reseller_can_open_and_save_new_wan(): void
    {
        Http::fake([
            '*/provisions/*' => Http::response('', 200),
            '*/devices/*/tasks*' => Http::response(['_id' => 'taskWan1'], 200),
            '*/devices/*' => Http::response([
                '_id' => 'ZTEG-WAN-1',
                'InternetGatewayDevice' => [],
            ], 200),
        ]);

        $reseller = $this->reseller();

        $device = ACSDevice::create([
            'device_id' => 'ZTEG-WAN-1',
            'uuid' => 'ZTEG-WAN-1',
            'serial_number' => 'ZTEGWANNEW01',
            'manufacturer' => 'ZTE',
            'product_class' => 'F609',
            'status' => 'online',
        ]);

        $this->actingAs($reseller);

        Livewire::test(\App\Livewire\ACS\Device\WanManager::class, ['device' => $device])
            ->call('openModal')
            ->assertSet('showWanModal', true)
            ->call('loadWans')
            ->call('createWan')
            ->set('formUsername', 'reseller_pppoe')
            ->set('formPassword', 'secret123')
            ->set('formVlanEnabled', true)
            ->set('formVlan', '200')
            ->call('saveNewWan')
            ->assertSet('isCreating', false);
    }
}
