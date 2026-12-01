<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Workforce\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class MobileWorkforceApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_mobile_login_success(): void
    {
        $user = User::create([
            'name' => 'Teknisi Alpha',
            'email' => 'teknisi.alpha@test.com',
            'username' => 'tekalpha',
            'password' => Hash::make('secret123'),
            'job_function' => 'TECHNICIAN',
            'uuid' => (string) Str::uuid(),
            'is_active' => true,
        ]);

        $response = $this->postJson('/api/mobile/login', [
            'email' => 'tekalpha',
            'password' => 'secret123',
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'user' => [
                    'id' => $user->id,
                    'name' => 'Teknisi Alpha',
                ],
            ]);

        $this->assertNotEmpty($response->json('token'));
        $this->assertNotNull($response->json('acs_config.url'));

        // Cleanup
        $user->tokens()->delete();
        $user->delete();
    }

    public function test_mobile_login_invalid_password(): void
    {
        $response = $this->postJson('/api/mobile/login', [
            'email' => 'nobody@test.com',
            'password' => 'wrong',
        ]);

        $response->assertStatus(401)
            ->assertJson([
                'success' => false,
            ]);
    }

    public function test_mobile_work_orders_and_lifecycle(): void
    {
        $user = User::create([
            'name' => 'Teknisi Beta',
            'email' => 'teknisi.beta@test.com',
            'username' => 'tekbeta',
            'password' => Hash::make('secret123'),
            'job_function' => 'TECHNICIAN',
            'uuid' => (string) Str::uuid(),
            'is_active' => true,
        ]);

        $token = $user->createToken('test')->plainTextToken;

        \App\Models\Workforce\Attendance::create([
            'technician_id' => $user->id,
            'date' => \Carbon\Carbon::today(),
            'checked_in_at' => \Carbon\Carbon::now()->subHour(),
            'checked_out_at' => null,
            'status' => \Src\Domain\Workforce\Enums\AttendanceStatus::CHECKED_IN,
        ]);

        $wo = WorkOrder::create([
            'uuid' => (string) Str::uuid(),
            'type' => 'installation',
            'title' => 'Pasang Baru Pelanggan Budi',
            'description' => 'Tarik dropcore 150m ke ODP-02',
            'status' => 'pending',
            'priority' => 'high',
            'assigned_to' => $user->id,
        ]);

        // 1. Get Work Orders
        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/mobile/workforce/work-orders');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertTrue(collect($response->json('data'))->contains('id', $wo->id));

        // 2. Start Work Order
        $startRes = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson("/api/mobile/workforce/work-orders/{$wo->id}/start");

        $startRes->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertEquals('in_progress', $wo->fresh()->status);

        // 3. Add Material Usage
        \App\Models\Inventory\InventoryCustody::create([
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'item_id' => 1,
            'holder_id' => $user->id,
            'holder_type' => 'technician',
            'quantity' => 10,
            'used_quantity' => 0,
            'returned_quantity' => 0,
            'status' => 'in_custody',
        ]);

        $matRes = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson("/api/mobile/workforce/work-orders/{$wo->id}/materials", [
                'material_id' => '1',
                'material_name' => 'Dropcore 1 Core 100m',
                'quantity' => 1,
                'serial_number' => 'DC-001',
            ]);

        $matRes->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('material_usages', [
            'work_order_id' => $wo->id,
            'quantity' => 1,
        ]);

        // 4. Complete Work Order (Attach required evidence photos adhering to Phase 12 Documentation Gate)
        $wo->update([
            'evidence_photos' => [
                ['uuid' => (string) \Illuminate\Support\Str::uuid(), 'url' => 'evidence/before.jpg', 'category' => 'before'],
                ['uuid' => (string) \Illuminate\Support\Str::uuid(), 'url' => 'evidence/after.jpg', 'category' => 'after'],
            ],
        ]);

        $compRes = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson("/api/mobile/workforce/work-orders/{$wo->id}/complete");

        $compRes->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertEquals('pending_approval', $wo->fresh()->status);

        // 5. Log GPS
        $gpsRes = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/mobile/workforce/gps/log', [
                'latitude' => -6.2088,
                'longitude' => 106.8456,
            ]);

        $gpsRes->assertStatus(200)
            ->assertJson(['success' => true]);

        // Cleanup
        $wo->materialUsages()->delete();
        $wo->delete();
        $user->tokens()->delete();
        $user->delete();
    }

    public function test_newly_created_tickets_appear_in_mobile_work_orders_for_technician(): void
    {
        $branch = \App\Models\Master\Branch::create([
            'name' => 'Cabang Tiket Mobile',
            'code' => 'BR-TKT-' . strtoupper(Str::random(4)),
            'is_active' => true,
        ]);

        $tech = User::create([
            'name' => 'Teknisi Tiket Lapangan',
            'email' => 'tech.ticket@test.com',
            'username' => 'techticket' . rand(100, 999),
            'password' => Hash::make('secret123'),
            'job_function' => 'TECHNICIAN',
            'branch_id' => $branch->id,
            'uuid' => (string) Str::uuid(),
            'is_active' => true,
        ]);

        \App\Models\Workforce\Attendance::create([
            'technician_id' => $tech->id,
            'date' => \Carbon\Carbon::today(),
            'checked_in_at' => now()->subMinutes(10),
            'status' => \Src\Domain\Workforce\Enums\AttendanceStatus::CHECKED_IN,
        ]);

        $customerNoBranch = \App\Models\CRM\Customer::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Pelanggan Tanpa Cabang',
            'code' => 'CUST-NB-' . rand(100, 999),
            'phone' => '081200001111',
            'branch_id' => null,
            'status' => 'active',
        ]);

        $ticketService = app(\App\Services\Support\TicketService::class);

        // 1. Tiket baru belum ada teknisi & branch_id null
        $openTicket = $ticketService->create([
            'customer_id' => $customerNoBranch->id,
            'title' => 'Gangguan Internet Putus Nyambung',
            'description' => 'Indikator LOS berkedip',
            'category' => 'internet',
            'priority' => 'high',
        ], $tech->id);

        // 2. Tiket baru di-assign via technician_ids (string array edge case juga didukung)
        $assignedTicket = $ticketService->create([
            'customer_id' => $customerNoBranch->id,
            'title' => 'Kabel FO Putus Tertarik Truk',
            'description' => 'Kabel depan ruko',
            'category' => 'gangguan',
            'priority' => 'urgent',
            'technician_ids' => [$tech->id],
        ], $tech->id);

        $token = $tech->createToken('test-token')->plainTextToken;

        $res = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/mobile/workforce/work-orders');

        $res->assertStatus(200)->assertJson(['success' => true]);

        $returnedTicketIds = collect($res->json('data'))->pluck('ticket_id')->filter()->all();
        $this->assertContains($openTicket->id, $returnedTicketIds);
        $this->assertContains($assignedTicket->id, $returnedTicketIds);
    }
}
