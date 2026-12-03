<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupportTicketRenderTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_can_render_support_ticket_page(): void
    {
        \App\Models\Role::firstOrCreate(['name' => UserRole::Manager->value], ['display_name' => 'Manager']);
        
        $manager = User::factory()->create([
            'email' => 'manager_test@example.com',
            'is_active' => true,
        ]);
        $manager->attachRole(UserRole::Manager->value);

        $response = $this->actingAs($manager)->get('/support/ticket');
        $response->assertStatus(200);

        \Livewire\Livewire::actingAs($manager)
            ->test(\App\Livewire\Support\Ticket\Index::class)
            ->set('showCreateForm', true)
            ->set('newTicket.is_manual_customer', true);
    }

    public function test_reseller_can_render_support_ticket_page(): void
    {
        \App\Models\Role::firstOrCreate(['name' => UserRole::Reseller->value], ['display_name' => 'Reseller']);
        
        $reseller = User::factory()->create([
            'email' => 'reseller_test@example.com',
            'is_active' => true,
        ]);
        $reseller->attachRole(UserRole::Reseller->value);

        // Reseller accessing /reseller-portal/tickets gets 200
        $response = $this->actingAs($reseller)->get('/reseller-portal/tickets');
        $response->assertStatus(200);

        // Reseller accessing /support/ticket gets redirected to reseller portal dashboard
        $responseRedirect = $this->actingAs($reseller)->get('/support/ticket');
        $responseRedirect->assertRedirect(route('reseller-portal.dashboard'));

        // Reseller rendering the Livewire component directly
        \Livewire\Livewire::actingAs($reseller)
            ->test(\App\Livewire\Support\Ticket\Index::class)
            ->set('showCreateForm', true)
            ->set('newTicket.is_manual_customer', true);
    }

    public function test_technician_can_render_support_ticket_page(): void
    {
        \App\Models\Role::firstOrCreate(['name' => 'technician'], ['display_name' => 'Technician']);
        
        $tech = User::factory()->create([
            'email' => 'tech_test@example.com',
            'job_function' => 'TECHNICIAN',
            'is_active' => true,
        ]);
        $tech->attachRole('technician');

        $response = $this->actingAs($tech)->get('/support/ticket');
        // Technician might be redirected or 200
        $this->assertTrue(in_array($response->status(), [200, 302]));
    }

    public function test_selecting_odp_auto_fills_coordinates_in_ticket_address(): void
    {
        \App\Models\Role::firstOrCreate(['name' => UserRole::Manager->value], ['display_name' => 'Manager']);
        $manager = User::factory()->create([
            'email' => 'mgr_odp@example.com',
            'is_active' => true,
        ]);
        $manager->attachRole(UserRole::Manager->value);

        $odp = \App\Models\ISP\Odp::create([
            'name' => 'ODP 3682',
            'code' => 'ODP-3682',
            'latitude' => -6.800387,
            'longitude' => 105.939215,
            'address' => 'Jl. Merdeka Binuangeun',
            'status' => 'active',
        ]);

        \Livewire\Livewire::actingAs($manager)
            ->test(\App\Livewire\Support\Ticket\Index::class)
            ->set('showCreateForm', true)
            ->set('newTicket.manual_type', 'network')
            ->set('newTicket.manual_network_odp_id', $odp->id)
            ->assertSet('newTicket.manual_customer_name', 'ODP: ODP 3682 (ODP-3682)')
            ->assertSet('newTicket.manual_customer_address', 'Jl. Merdeka Binuangeun | Koordinat: -6.800387, 105.939215');
    }

    public function test_ticket_selection_and_select_all_works_without_get_query_crash(): void
    {
        \App\Models\Role::firstOrCreate(['name' => UserRole::Manager->value], ['display_name' => 'Manager']);
        $manager = User::factory()->create([
            'email' => 'mgr_select@example.com',
            'is_active' => true,
        ]);
        $manager->attachRole(UserRole::Manager->value);

        $ticket = \App\Models\Support\Ticket::create([
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'title' => 'Redaman Tinggi Test',
            'description' => 'Test Deskripsi',
            'category' => 'internet',
            'priority' => 'medium',
            'status' => 'open',
        ]);

        $this->assertNotEmpty($ticket->ticket_code);
        $this->assertStringStartsWith('TKT-', $ticket->ticket_code);

        // Test Livewire table checkbox interaction that previously triggered getQuery() on Collection
        \Livewire\Livewire::actingAs($manager)
            ->test(\App\Livewire\Support\Ticket\Index::class)
            ->set('activeTab', 'table')
            ->set('selected', [(string) $ticket->id])
            ->set('selectAll', true)
            ->assertSet('selectAll', true)
            ->set('selectAll', false)
            ->assertSet('selected', []);
    }

    public function test_ticket_quick_modal_shows_real_assignee_hides_tugaskan_when_closed_and_guards_terminal_assign(): void
    {
        \App\Models\Role::firstOrCreate(['name' => UserRole::Manager->value], ['display_name' => 'Manager']);
        \App\Models\Role::firstOrCreate(['name' => 'technician'], ['display_name' => 'Teknisi']);

        $manager = User::factory()->create([
            'email' => 'mgr_modal@example.com',
            'is_active' => true,
        ]);
        $manager->attachRole(UserRole::Manager->value);

        $tech = User::factory()->create([
            'name' => 'Ahmad Gofur',
            'email' => 'gofur@example.com',
            'job_function' => 'TECHNICIAN',
            'is_active' => true,
        ]);
        $tech->attachRole('technician');

        $closedTicket = \App\Models\Support\Ticket::create([
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'title' => 'Perbaikan Kabel Jalur',
            'description' => 'Selesai',
            'category' => 'internet',
            'priority' => 'medium',
            'status' => 'closed',
            'assigned_to' => $tech->id,
        ]);

        $component = \Livewire\Livewire::actingAs($manager)
            ->test(\App\Livewire\Support\Ticket\Index::class)
            ->set('activeTab', 'table');

        $component
            ->assertSee('Ahmad Gofur')
            ->assertSeeHtml('!activeItem.has_assignee')
            ->assertSeeHtml('\u0022assignee\u0022:\u0022Ahmad Gofur\u0022')
            ->assertSeeHtml('\u0022has_assignee\u0022:true');

        // Backend rowAssign must refuse assigning closed/resolved tickets
        $component->call('rowAssign', $closedTicket->id)
            ->assertSet('showBulkAssign', false)
            ->assertNotSet('errorMessage', null);
    }

    public function test_resolving_psb_ticket_syncs_linked_installation_and_work_order(): void
    {
        \App\Models\Role::firstOrCreate(['name' => UserRole::Manager->value], ['display_name' => 'Manager']);
        $manager = User::factory()->create([
            'email' => 'mgr_sync_psb@example.com',
            'is_active' => true,
        ]);
        $manager->attachRole(UserRole::Manager->value);

        $tech = User::factory()->create([
            'name' => 'Teknisi Sync',
            'email' => 'tech_sync@example.com',
            'job_function' => 'TECHNICIAN',
            'is_active' => true,
        ]);

        $inst = \App\Models\CRM\Installation::create([
            'customer_name' => 'Calon Sync PSB',
            'technician_id' => $tech->id,
            'status' => 'scheduled',
            'priority' => 'medium',
            'scheduled_date' => now()->toDateString(),
        ]);

        $ticket = \App\Models\Support\Ticket::create([
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'installation_id' => $inst->id,
            'title' => 'PSB: Calon Sync PSB',
            'description' => 'Tiket PSB',
            'category' => 'psb',
            'priority' => 'medium',
            'status' => 'in_progress',
            'assigned_to' => $tech->id,
        ]);

        \Livewire\Livewire::actingAs($manager)
            ->test(\App\Livewire\Support\Ticket\Index::class)
            ->call('rowResolve', $ticket->id);

        $ticket->refresh();
        $inst->refresh();
        $this->assertEquals('resolved', $ticket->status);
        $this->assertEquals('completed', $inst->status);

        $wo = \App\Models\Workforce\WorkOrder::withoutGlobalScopes()
            ->where('installation_id', $inst->id)
            ->first();
        $this->assertNotNull($wo);
        $this->assertEquals('completed', $wo->status);
    }
}
