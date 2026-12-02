<?php

namespace Tests\Feature;

use App\Livewire\Support\Installation\Index as SupportInstallationIndex;
use App\Livewire\Support\Ticket\Index as SupportTicketIndex;
use App\Models\Master\Branch;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class EnterpriseConfirmModalCloakTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $branch = Branch::create([
            'name' => 'Cabang Test Support',
            'code' => 'BR-SUP-01',
            'city' => 'Ciamis',
            'province' => 'Jawa Barat',
            'is_active' => true,
        ]);

        $adminRole = Role::firstOrCreate(
            ['name' => 'administrator'],
            ['display_name' => 'Administrator', 'guard_name' => 'web', 'is_system' => true]
        );

        $this->admin = User::factory()->create([
            'email' => 'admin_support_modal@test.local',
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);
        $this->admin->roles()->sync([$adminRole->id]);
    }

    public function test_support_installation_renders_confirm_modal_hidden_initially_without_open_dispatch(): void
    {
        Livewire::actingAs($this->admin)
            ->test(SupportInstallationIndex::class)
            ->assertStatus(200)
            ->assertNotDispatched('open-modal')
            ->assertSee('x-cloak', false)
            ->assertSee('style="display: none;"', false);
    }

    public function test_support_ticket_renders_confirm_modal_hidden_initially_without_open_dispatch(): void
    {
        Livewire::actingAs($this->admin)
            ->test(SupportTicketIndex::class)
            ->assertStatus(200)
            ->assertNotDispatched('open-modal')
            ->assertSee('x-cloak', false)
            ->assertSee('style="display: none;"', false);
    }

    public function test_enterprise_confirm_modal_view_includes_x_cloak_and_display_none(): void
    {
        $html = view('partials.enterprise.confirm-modal', [
            'confirmTitle' => 'Konfirmasi',
            'confirmMessage' => 'Apakah Anda yakin?',
            'confirmBtnText' => 'Ya',
        ])->render();

        $this->assertStringContainsString('x-cloak', $html);
        $this->assertStringContainsString('style="display: none;"', $html);
        $this->assertStringContainsString('x-data="{ show: false }"', $html);
    }
}
