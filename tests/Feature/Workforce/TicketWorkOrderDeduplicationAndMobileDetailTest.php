<?php

namespace Tests\Feature\Workforce;

use App\Enums\UserRole;
use App\Livewire\Isp\Technician\MyJobs\Index as MyJobsIndex;
use App\Livewire\Isp\Technician\MyJobs\Psb as MyJobsPsb;
use App\Livewire\Isp\Technician\MyJobs\Show as MyJobsShow;
use App\Livewire\Support\Ticket\Index as SupportTicketIndex;
use App\Models\CRM\Installation;
use App\Models\Master\Branch;
use App\Models\Role;
use App\Models\Support\SupportMaintenance;
use App\Models\Support\Ticket;
use App\Models\User;
use App\Models\Workforce\Attendance;
use App\Models\Workforce\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

class TicketWorkOrderDeduplicationAndMobileDetailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => UserRole::Manager->value], ['display_name' => 'Manager']);
        Role::firstOrCreate(['name' => 'technician'], ['display_name' => 'Technician']);
    }

    public function test_psb_installation_flows_to_web_and_mobile_as_single_work_order_with_address(): void
    {
        $branch = Branch::create(['name' => 'Pusat', 'code' => 'PST', 'is_active' => true]);

        $manager = User::factory()->create([
            'name' => 'NOC Manager',
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);
        $manager->attachRole(UserRole::Manager->value);

        $tech = User::factory()->create([
            'name' => 'Teknisi Lapangan',
            'job_function' => 'TECHNICIAN',
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);
        $tech->attachRole('technician');

        Attendance::create([
            'technician_id' => $tech->id,
            'date' => now()->toDateString(),
            'status' => 'checked_in',
            'checked_in_at' => now(),
        ]);

        // PSB dibuat dari modul Instalasi (SSOT), bukan dari form tiket.
        $installation = Installation::create([
            'customer_name' => 'Medi',
            'customer_phone' => '081234567890',
            'installation_address' => 'Kp. Kampung Baru',
            'branch_id' => $branch->id,
            'assigned_to' => $tech->id,
            'technician_id' => $tech->id,
            'status' => 'scheduled',
            'priority' => 'medium',
            'scheduled_date' => now()->toDateString(),
        ]);

        // Tiket pengantar yang bertaut ke Instalasi — tidak boleh melahirkan SPK kedua.
        $ticket = Ticket::create([
            'uuid' => (string) Str::uuid(),
            'title' => 'Medi',
            'category' => 'psb',
            'installation_id' => $installation->id,
            'assigned_to' => $tech->id,
            'status' => 'open',
            'priority' => 'medium',
        ]);
        $this->assertNotNull($ticket->installation_id);

        // Harus tepat 1 WorkOrder (installation), tanpa SPK tiket duplikat.
        $workOrders = WorkOrder::withoutGlobalScopes()->get();
        $this->assertCount(1, $workOrders);
        $wo = $workOrders->first();
        $this->assertEquals('installation', $wo->source_type);
        $this->assertEquals($installation->id, $wo->installation_id);

        // Mobile API mengembalikan tepat 1 WorkOrder lengkap dengan alamat.
        Sanctum::actingAs($tech);
        $listResp = $this->getJson('/api/mobile/workforce/work-orders');
        $listResp->assertOk()->assertJsonPath('success', true);
        $this->assertCount(1, $listResp->json('data'));
        $this->assertSame('Kp. Kampung Baru', $listResp->json('data.0.customer.address'));

        // Portal Teknisi MyJobs (all & ticket) hanya menampilkan 1 item PSB.
        $this->actingAs($tech);
        $allComponent = Livewire::test(MyJobsIndex::class);
        $this->assertCount(1, $allComponent->get('jobs'));
        $this->assertEquals(1, $allComponent->get('stats')['active']);

        $ticketOnlyComponent = Livewire::test(MyJobsIndex::class)->set('jobType', 'ticket');
        $this->assertCount(0, $ticketOnlyComponent->get('jobs'));

        // Portal Teknisi MyJobs/Psb menampilkan tepat 1 item.
        Livewire::test(MyJobsPsb::class)
            ->assertViewHas('jobs', fn ($jobs) => $jobs->count() === 1);
    }

    public function test_ticket_form_no_longer_creates_installation_for_psb_category(): void
    {
        $branch = Branch::create(['name' => 'Pusat', 'code' => 'PST', 'is_active' => true]);

        $manager = User::factory()->create([
            'name' => 'NOC Manager',
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);
        $manager->attachRole(UserRole::Manager->value);

        Livewire::actingAs($manager)
            ->test(SupportTicketIndex::class)
            ->set('newTicket.is_manual_customer', true)
            ->set('newTicket.manual_type', 'customer')
            ->set('newTicket.manual_customer_name', 'Medi')
            ->set('newTicket.manual_customer_phone', '081234567890')
            ->set('newTicket.manual_customer_address', 'Kp. Kampung Baru')
            ->set('newTicket.title', 'Medi')
            ->set('newTicket.category', 'installation')
            ->set('newTicket.priority', 'medium')
            ->set('newTicket.description', 'Pasang baru rumah pak Medi')
            ->call('submitCreate')
            ->assertHasNoErrors();

        // Form tiket tidak lagi menerbitkan SPK Instalasi.
        $this->assertEquals(0, Installation::withoutGlobalScopes()->count());

        $ticket = Ticket::withoutGlobalScopes()->where('title', 'Medi')->first();
        $this->assertNotNull($ticket);
        $this->assertNull($ticket->installation_id);
    }

    public function test_ticket_form_redirects_psb_intake_to_installation_with_prefill(): void
    {
        $branch = Branch::create(['name' => 'Pusat', 'code' => 'PST', 'is_active' => true]);

        $manager = User::factory()->create([
            'name' => 'NOC Manager',
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);
        $manager->attachRole(UserRole::Manager->value);

        Livewire::actingAs($manager)
            ->test(SupportTicketIndex::class)
            ->set('newTicket.manual_customer_name', 'Medi')
            ->set('newTicket.manual_customer_phone', '081234567890')
            ->set('newTicket.manual_customer_address', 'Kp. Kampung Baru')
            ->call('openInstallationIntake')
            ->assertRedirect(route('support.installation', [
                'psb_name' => 'Medi',
                'psb_phone' => '081234567890',
                'psb_address' => 'Kp. Kampung Baru',
            ]));
    }

    public function test_mobile_work_orders_list_deduplicates_legacy_psb_and_ticket_maintenance_rows(): void
    {
        $tech = User::factory()->create([
            'job_function' => 'TECHNICIAN',
            'is_active' => true,
        ]);
        $tech->attachRole('technician');

        Attendance::create([
            'technician_id' => $tech->id,
            'date' => now()->toDateString(),
            'status' => 'checked_in',
            'checked_in_at' => now(),
        ]);

        $inst = Installation::create([
            'customer_name' => 'Calon B',
            'customer_phone' => '081111222333',
            'installation_address' => 'Jl. Mawar No. 5',
            'assigned_to' => $tech->id,
            'status' => 'scheduled',
        ]);

        $psbTicket = Ticket::create([
            'uuid' => (string) Str::uuid(),
            'title' => 'Calon B',
            'category' => 'installation',
            'installation_id' => $inst->id,
            'assigned_to' => $tech->id,
            'status' => 'open',
            'priority' => 'medium',
        ]);

        // Legacy duplicate ticket WO
        WorkOrder::create([
            'uuid' => (string) Str::uuid(),
            'source_type' => 'ticket',
            'source_id' => $psbTicket->id,
            'ticket_id' => $psbTicket->id,
            'assigned_to' => $tech->id,
            'type' => 'installation',
            'title' => 'Calon B',
            'status' => 'assigned',
            'priority' => 'medium',
        ]);

        // Normal troubleshooting ticket + legacy duplicate maintenance WO
        $gangguanTicket = Ticket::create([
            'uuid' => (string) Str::uuid(),
            'title' => 'Los Merah Blok A',
            'category' => 'internet',
            'assigned_to' => $tech->id,
            'status' => 'open',
            'priority' => 'high',
        ]);

        WorkOrder::create([
            'uuid' => (string) Str::uuid(),
            'source_type' => 'maintenance',
            'source_id' => 999,
            'ticket_id' => $gangguanTicket->id,
            'assigned_to' => $tech->id,
            'type' => 'maintenance',
            'title' => 'Pemeliharaan: Perbaikan Gangguan: Los Merah Blok A',
            'status' => 'assigned',
            'priority' => 'high',
        ]);

        Sanctum::actingAs($tech);
        $resp = $this->getJson('/api/mobile/workforce/work-orders');
        $resp->assertOk()->assertJsonPath('success', true);

        $titles = collect($resp->json('data'))->pluck('title')->all();
        $this->assertCount(2, $titles);
        $this->assertContains('PSB: Calon B', $titles);
        $this->assertContains('Los Merah Blok A', $titles);
    }

    public function test_mobile_work_order_detail_and_actions_succeed_across_branches(): void
    {
        $branchA = Branch::create(['name' => 'Cabang A', 'code' => 'CBA', 'is_active' => true]);
        $branchB = Branch::create(['name' => 'Cabang B', 'code' => 'CBB', 'is_active' => true]);

        $tech = User::factory()->create([
            'job_function' => 'TECHNICIAN',
            'branch_id' => $branchA->id,
            'is_active' => true,
        ]);
        $tech->attachRole('technician');

        Attendance::create([
            'technician_id' => $tech->id,
            'date' => now()->toDateString(),
            'status' => 'checked_in',
            'checked_in_at' => now(),
        ]);

        $wo = WorkOrder::create([
            'uuid' => (string) Str::uuid(),
            'branch_id' => $branchB->id,
            'assigned_to' => $tech->id,
            'type' => 'troubleshooting',
            'title' => 'Cek Modem Cross-Branch',
            'status' => 'assigned',
            'priority' => 'high',
        ]);

        Sanctum::actingAs($tech);
        $showResp = $this->getJson("/api/mobile/workforce/work-orders/{$wo->id}");
        $showResp->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', $wo->id);

        $acceptResp = $this->postJson("/api/mobile/workforce/work-orders/{$wo->id}/accept");
        $acceptResp->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('status', 'accepted');
    }

    public function test_technician_portal_my_jobs_routes_and_maintenance_start_job_do_not_error(): void
    {
        $branch = Branch::create(['name' => 'Cabang Utama', 'code' => 'UTAMA', 'is_active' => true]);

        $tech = User::factory()->create([
            'job_function' => 'TECHNICIAN',
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);
        $tech->attachRole('technician');

        Attendance::create([
            'technician_id' => $tech->id,
            'date' => now()->toDateString(),
            'status' => 'checked_in',
            'checked_in_at' => now(),
        ]);

        // Static /my-jobs/psb & /my-jobs/maintenance must not hit wildcard /my-jobs/{job}
        $this->actingAs($tech)
            ->get(route('technician.my-jobs.psb'))
            ->assertOk();

        $this->actingAs($tech)
            ->get(route('technician.my-jobs.maintenance'))
            ->assertOk();

        // Starting a SupportMaintenance job in MyJobs\Show must update assigned_to without technician_id SQL error
        $maint = SupportMaintenance::create([
            'branch_id' => $branch->id,
            'assigned_to' => $tech->id,
            'title' => 'Cek ODP Melati',
            'location_name' => 'Jl. Melati No. 10',
            'notes' => 'Periksa redaman splitter',
            'scheduled_date' => now()->toDateString(),
            'status' => 'scheduled',
            'priority' => 'medium',
        ]);

        Livewire::actingAs($tech)
            ->test(MyJobsShow::class, ['job' => 'maint_' . $maint->id])
            ->assertSet('jobData.customer_address', 'Jl. Melati No. 10')
            ->call('startJob')
            ->assertSet('jobData.status', 'in_progress');

        $this->assertEquals('in_progress', $maint->fresh()->status);
    }
}
