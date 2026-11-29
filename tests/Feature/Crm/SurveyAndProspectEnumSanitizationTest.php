<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Models\CRM\Prospect;
use App\Models\CRM\Survey;
use App\Models\ISP\OnlineSession;
use App\Models\Master\Branch;
use App\Models\User;
use App\Services\Jaringan\MonitoringService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class SurveyAndProspectEnumSanitizationTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;
    protected Prospect $prospect;

    protected function setUp(): void
    {
        parent::setUp();

        $branch = Branch::create([
            'name' => 'Cabang Pusat',
            'code' => 'PST01',
            'is_active' => true,
        ]);

        $this->adminUser = User::factory()->create([
            'name' => 'Admin CRM',
            'email' => 'admin.crm@dsbilling.test',
            'branch_id' => $branch->id,
            'job_function' => 'admin',
            'is_active' => true,
        ]);

        $this->prospect = Prospect::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Calon Pelanggan Baru',
            'phone' => '081234567890',
            'address' => 'Jl. Merdeka No. 10',
            'status' => 'new',
            'created_by' => $this->adminUser->id,
        ]);
    }

    public function test_survey_can_be_saved_with_canceled_and_cancelled_and_activated(): void
    {
        // 1. Simpan dengan status 'canceled' (1 huruf l)
        $survey1 = Survey::create([
            'uuid' => (string) Str::uuid(),
            'prospect_id' => $this->prospect->id,
            'status' => 'canceled',
            'address' => 'Jl. Test 1',
        ]);
        $this->assertDatabaseHas('surveys', ['id' => $survey1->id, 'status' => 'canceled']);

        // 2. Simpan dengan status 'cancelled' (2 huruf l)
        $survey2 = Survey::create([
            'uuid' => (string) Str::uuid(),
            'prospect_id' => $this->prospect->id,
            'status' => 'cancelled',
            'address' => 'Jl. Test 2',
        ]);
        $this->assertDatabaseHas('surveys', ['id' => $survey2->id, 'status' => 'cancelled']);

        // 3. Simpan dengan status 'activated'
        $survey3 = Survey::create([
            'uuid' => (string) Str::uuid(),
            'prospect_id' => $this->prospect->id,
            'status' => 'activated',
            'address' => 'Jl. Test 3',
        ]);
        $this->assertDatabaseHas('surveys', ['id' => $survey3->id, 'status' => 'activated']);
    }

    public function test_prospect_can_be_updated_with_activated_status(): void
    {
        // Update status prospect menjadi 'activated' (tidak error data truncated)
        $this->prospect->update(['status' => 'activated']);
        $this->assertDatabaseHas('prospects', [
            'id' => $this->prospect->id,
            'status' => 'activated',
        ]);
    }

    public function test_survey_livewire_create_and_edit_supports_cancellation(): void
    {
        $this->actingAs($this->adminUser);

        // Test Livewire Create with 'canceled'
        Livewire::test(\App\Livewire\Crm\Survey\Create::class)
            ->set('customer_name', 'Budi Santoso')
            ->set('address', 'Jl. Danau No. 5')
            ->set('survey_date', '2026-12-01')
            ->set('status', 'canceled')
            ->call('save')
            ->assertRedirect(route('crm.surveys.index'));

        // Test Livewire Edit with 'cancelled'
        $survey = Survey::create([
            'uuid' => (string) Str::uuid(),
            'prospect_id' => $this->prospect->id,
            'status' => 'scheduled',
            'address' => 'Jl. Flamboyan No. 12',
        ]);

        Livewire::test(\App\Livewire\Crm\Survey\Edit::class, ['id' => $survey->id])
            ->set('customer_name', 'Budi Santoso Update')
            ->set('address', 'Jl. Flamboyan No. 12')
            ->set('survey_date', '2026-12-02')
            ->set('status', 'cancelled')
            ->call('save')
            ->assertRedirect(route('crm.surveys.index'));

        $survey->refresh();
        $this->assertEquals('canceled', $survey->status);
    }

    public function test_survey_livewire_index_can_cancel_survey(): void
    {
        $this->actingAs($this->adminUser);

        $survey = Survey::create([
            'uuid' => (string) Str::uuid(),
            'prospect_id' => $this->prospect->id,
            'status' => 'scheduled',
            'address' => 'Jl. Mawar No. 1',
        ]);

        Livewire::test(\App\Livewire\Crm\Survey\Index::class)
            ->call('cancelSurvey', $survey->id, 'Pelanggan membatalkan permohonan survey');

        $survey->refresh();
        $this->assertEquals('canceled', $survey->status);
        $this->assertStringContainsString('Pelanggan membatalkan permohonan survey', (string) $survey->notes);
    }

    public function test_monitoring_service_realtime_counters_and_hotspot_queries_execute_without_column_type_error(): void
    {
        // Buat record session online
        OnlineSession::create([
            'session_key' => 'test-hotspot-key',
            'protocol' => 'hotspot',
            'username' => 'hotspot-user-1',
            'address' => '192.168.88.50',
            'bytes_in' => 1024,
            'bytes_out' => 2048,
        ]);

        $service = app(MonitoringService::class);

        // 1. realtimeCounters harus berjalan tanpa error 'Unknown column type'
        $counters = $service->realtimeCounters();
        $this->assertIsArray($counters);
        $this->assertEquals(1, $counters['hotspot_online']);

        // 2. hotspotOnline query harus berjalan tanpa error
        $result = $service->hotspotOnline([], '', 'id', 'desc', 10);
        $this->assertNotNull($result);
        $this->assertCount(1, $result);
    }
}
