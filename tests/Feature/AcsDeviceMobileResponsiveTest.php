<?php

namespace Tests\Feature;

use App\Livewire\ACS\Device\Index as AcsDeviceIndex;
use App\Livewire\ACS\Device\Show as AcsDeviceShow;
use App\Livewire\ResellerPortal\Network\AcsDevice\Index as ResellerAcsDeviceIndex;
use App\Livewire\ResellerPortal\Network\AcsDevice\Show as ResellerAcsDeviceShow;
use App\Models\ACS\ACSDevice;
use App\Models\Master\Branch;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class AcsDeviceMobileResponsiveTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $reseller;
    protected ACSDevice $device;

    protected function setUp(): void
    {
        parent::setUp();

        $branch = Branch::create([
            'name' => 'Cabang Test ACS',
            'code' => 'BR-ACS-01',
            'city' => 'Ciamis',
            'province' => 'Jawa Barat',
            'is_active' => true,
        ]);

        $adminRole = Role::firstOrCreate(
            ['name' => 'administrator'],
            ['display_name' => 'Administrator', 'guard_name' => 'web', 'is_system' => true]
        );
        $this->admin = User::factory()->create([
            'email' => 'admin_acs_mobile@test.local',
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);
        $this->admin->roles()->sync([$adminRole->id]);

        $resellerRole = Role::firstOrCreate(
            ['name' => 'reseller'],
            ['display_name' => 'Reseller', 'guard_name' => 'web', 'is_system' => true]
        );
        $this->reseller = User::factory()->create([
            'email' => 'reseller_acs_mobile@test.local',
            'job_function' => 'RESELLER',
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);
        $this->reseller->roles()->sync([$resellerRole->id]);

        $this->device = ACSDevice::create([
            'uuid' => (string) Str::uuid(),
            'device_id' => '00259E-HG8245H-HWTC7B10609A',
            'serial_number' => 'HWTC7B10609A',
            'mac_address' => 'A0:A3:3B:B1:88:CF',
            'manufacturer' => 'Huawei',
            'product_class' => 'HG8245H',
            'ip_address' => '192.168.127.148',
            'software_version' => 'V3R017C10S105',
            'status' => 'offline',
            'rx_power' => -19.00,
        ]);
    }

    public function test_admin_acs_index_quick_modal_uses_concise_summon_and_reboot_labels(): void
    {
        Http::fake([
            '*' => Http::response([], 200),
        ]);

        Livewire::actingAs($this->admin)
            ->test(AcsDeviceIndex::class)
            ->assertStatus(200)
            ->assertSee('overflow-x-hidden', false)
            ->assertSee('Summon')
            ->assertSee('Reboot')
            ->assertDontSee('Summon / Refresh')
            ->assertDontSee('Reboot Modem');
    }

    public function test_admin_acs_detail_page_is_mobile_responsive_and_uses_concise_labels(): void
    {
        Http::fake([
            '*' => Http::response([], 200),
        ]);

        Livewire::actingAs($this->admin)
            ->test(AcsDeviceShow::class, ['id' => $this->device->id])
            ->assertStatus(200)
            ->assertSee('overflow-x-hidden', false)
            ->assertSee('flex-wrap items-center gap-1.5', false)
            ->assertSee('Summon')
            ->assertSee('WiFi')
            ->assertSee('WAN')
            ->assertSee('Reboot')
            ->assertSee('Reset')
            ->assertDontSee('Konfigurasi WAN')
            ->assertDontSee('WAN Configuration')
            ->assertDontSee('Hardware Monitoring')
            ->assertDontSee('Optical Diagnostics');
    }

    public function test_reseller_acs_quick_modal_uses_concise_summon_and_reboot_labels(): void
    {
        Http::fake([
            '*' => Http::response([], 200),
        ]);

        Livewire::actingAs($this->reseller)
            ->test(ResellerAcsDeviceIndex::class)
            ->assertStatus(200)
            ->assertSee('Summon')
            ->assertSee('Reboot')
            ->assertDontSee('Summon / Refresh')
            ->assertDontSee('Reboot Modem');

        Livewire::actingAs($this->reseller)
            ->test(ResellerAcsDeviceShow::class, ['id' => $this->device->id])
            ->assertStatus(200)
            ->assertSee('Atur WAN')
            ->assertSee('Summon')
            ->assertSee('Reboot')
            ->assertDontSee('Pengaturan Lanjutan')
            ->assertDontSee('Ganti WiFi');
    }
}
