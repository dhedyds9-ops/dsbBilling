<?php

namespace Tests\Feature;

use App\Livewire\Support\Installation\Index;
use App\Models\CRM\Customer;
use App\Models\CRM\Installation;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SupportInstallationIndexTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $technician;
    protected Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $adminRole = Role::firstOrCreate(['name' => 'administrator'], ['display_name' => 'Administrator', 'guard_name' => 'web']);
        $techRole = Role::firstOrCreate(['name' => 'technician'], ['display_name' => 'Teknisi', 'guard_name' => 'web']);

        $this->admin = User::factory()->create([
            'email' => 'admin_install@dsbilling.test',
            'job_function' => 'ADMINISTRATOR',
            'is_active' => true,
        ]);
        $this->admin->roles()->attach($adminRole->id);

        $this->technician = User::factory()->create([
            'email' => 'tech_install@dsbilling.test',
            'job_function' => 'TECHNICIAN',
            'is_active' => true,
        ]);
        $this->technician->roles()->attach($techRole->id);

        $this->customer = Customer::create([
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'name' => 'Pelanggan Uji Coba',
            'code' => 'CUST-TEST-001',
            'phone' => '08123456789',
            'status' => 'active',
        ]);
    }

    public function test_installation_page_accessible_by_admin(): void
    {
        $response = $this->actingAs($this->admin)->get('/support/installation');
        $response->assertStatus(200);
    }

    public function test_installation_livewire_component_renders(): void
    {
        Installation::create([
            'customer_id' => $this->customer->id,
            'customer_name' => $this->customer->name,
            'technician_id' => $this->technician->id,
            'status' => 'scheduled',
            'priority' => 'high',
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '10:00',
            'notes' => 'Pemasangan baru drop core 50m',
        ]);

        Livewire::actingAs($this->admin)
            ->test(Index::class)
            ->assertStatus(200)
            ->assertSee('Support Instalasi')
            ->assertSee('Pelanggan Uji Coba')
            ->assertSet('activeTab', 'workorder');
    }

    public function test_create_work_order_modal_renders_cleanly_without_extra_disclaimer(): void
    {
        Livewire::actingAs($this->admin)
            ->test(Index::class)
            ->call('openCreateWo')
            ->assertSet('showCreateWo', true)
            ->assertSee('Buat Work Order Instalasi Baru')
            ->assertSee('Teknisi Lapangan Ditugaskan')
            ->assertDontSee('(Bisa pilih > 1 teknisi, maks 2 tugas/teknisi)')
            ->call('closeCreateWo')
            ->assertSet('showCreateWo', false);
    }

    public function test_manual_work_order_form_renders_package_dropdown_and_saves_package_id_and_name(): void
    {
        $profileType = \App\Models\ISP\ServiceProfileType::firstOrCreate(
            ['code' => 'PPPOE'],
            ['name' => 'PPPoE Profile', 'status' => 'active']
        );

        $profile = \App\Models\ISP\ServiceProfile::create([
            'code' => 'HOME-20M',
            'name' => 'Home Fiber 20M',
            'service_profile_type_id' => $profileType->id,
            'service_type' => 'pppoe',
            'download_speed' => 20,
            'base_price' => 175000,
            'price' => 175000,
            'status' => 'active',
        ]);

        Livewire::actingAs($this->admin)
            ->test(Index::class)
            ->call('openCreateWo')
            ->set('newWo.source', 'manual')
            ->assertSee('Pilih Paket Layanan', false)
            ->assertSee('newWo.package_id', false)
            ->assertSee('Home Fiber 20M [PPPOE]', false)
            ->set('newWo.manual_name', 'Medi')
            ->set('newWo.manual_phone', '081234567890')
            ->set('newWo.package_id', (string) $profile->id)
            ->set('newWo.manual_address', 'Jl. Merdeka No. 10')
            ->call('submitCreateWo')
            ->assertSet('errorMessage', null)
            ->assertSet('showCreateWo', false);

        $wo = Installation::where('customer_name', 'Medi')->first();
        $this->assertNotNull($wo);
        $this->assertEquals($profile->id, $wo->package_id);
        $this->assertEquals('Home Fiber 20M', $wo->package_name);
        $this->assertStringContainsString('Paket: Home Fiber 20M', (string) $wo->notes);
    }

    public function test_psb_wizard_preselects_package_from_manual_installation_package_id(): void
    {
        $profileType = \App\Models\ISP\ServiceProfileType::firstOrCreate(
            ['code' => 'PPPOE'],
            ['name' => 'PPPoE Profile', 'status' => 'active']
        );

        $profile = \App\Models\ISP\ServiceProfile::create([
            'code' => 'HOME-30M',
            'name' => 'Paket Spesial 30M',
            'service_profile_type_id' => $profileType->id,
            'service_type' => 'pppoe',
            'download_speed' => 30,
            'base_price' => 225000,
            'price' => 225000,
            'status' => 'active',
        ]);

        $inst = Installation::create([
            'customer_name' => 'Medi',
            'customer_phone' => '6281234567890',
            'installation_address' => 'Jl. Merdeka No. 10',
            'package_id' => $profile->id,
            'package_name' => $profile->name,
            'technician_id' => $this->technician->id,
            'status' => 'scheduled',
            'priority' => 'medium',
            'scheduled_date' => now()->addDay()->toDateString(),
            'scheduled_time' => '09:00',
        ]);

        Livewire::actingAs($this->admin)
            ->withQueryParams(['installation_id' => $inst->id])
            ->test(\App\Livewire\Isp\Technician\Installation\Wizard::class)
            ->assertSet('service_profile_id', (string) $profile->id);
    }
}
