<?php

namespace Tests\Feature;

use App\Livewire\Isp\Technician\Attendance\Index;
use App\Models\Master\Branch;
use App\Models\Role;
use App\Models\User;
use App\Models\Workforce\Attendance;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Src\Domain\Workforce\Enums\AttendanceStatus;
use Tests\TestCase;

class TechnicianAttendanceWebTest extends TestCase
{
    use RefreshDatabase;

    public function test_attendance_component_mounts_and_renders()
    {
        $branch = Branch::create([
            'name' => 'Kantor Pusat',
            'code' => 'KP',
            'latitude' => -6.200000,
            'longitude' => 106.816666,
            'is_active' => true,
        ]);

        $user = User::factory()->create([
            'branch_id' => $branch->id,
        ]);

        $this->actingAs($user);

        $test = Livewire::test(Index::class);
        $test->assertStatus(200);
        $test->assertSee('ABSEN MASUK');
    }

    public function test_attendance_view_has_single_root_element_and_fingerprint_sensor()
    {
        $branch = Branch::create([
            'name' => 'Kantor Pusat',
            'code' => 'KP',
            'latitude' => -6.200000,
            'longitude' => 106.816666,
            'is_active' => true,
        ]);

        $user = User::factory()->create([
            'branch_id' => $branch->id,
        ]);

        $this->actingAs($user);

        $test = Livewire::test(Index::class);
        $html = ltrim($test->html());

        // Ensure Livewire 3 single root element is preserved (must not start with <style> or multiple roots)
        $this->assertStringStartsWith('<div', $html);
        $test->assertSeeHtml("triggerFingerScan('checkIn')");
        $test->assertSeeHtml('finger-sensor-btn');
        $test->assertSee('ABSEN MASUK');
    }

    public function test_check_in_without_gps_and_not_field_assignment_fails_with_error()
    {
        $branch = Branch::create([
            'name' => 'Kantor Pusat',
            'code' => 'KP',
            'latitude' => -6.200000,
            'longitude' => 106.816666,
            'is_active' => true,
        ]);

        $user = User::factory()->create([
            'branch_id' => $branch->id,
        ]);

        $this->actingAs($user);

        $test = Livewire::test(Index::class);
        $test->call('checkIn');
        $this->assertNotEmpty($test->get('errorMessage'));
        $this->assertDatabaseMissing('attendances', ['technician_id' => $user->id]);
    }

    public function test_use_office_location_populates_coordinates()
    {
        $branch = Branch::create([
            'name' => 'Kantor Pusat',
            'code' => 'KP',
            'latitude' => -6.200000,
            'longitude' => 106.816666,
            'is_active' => true,
        ]);

        $user = User::factory()->create([
            'branch_id' => $branch->id,
        ]);

        $this->actingAs($user);

        $test = Livewire::test(Index::class);
        $test->call('useOfficeLocation');
        $test->assertSet('latitude', -6.200000);
        $test->assertSet('longitude', 106.816666);
        $test->assertDispatched('office-location-set');
    }

    public function test_check_in_with_field_assignment_and_notes_succeeds()
    {
        $branch = Branch::create([
            'name' => 'Kantor Pusat',
            'code' => 'KP',
            'latitude' => -6.200000,
            'longitude' => 106.816666,
            'is_active' => true,
        ]);

        $user = User::factory()->create([
            'branch_id' => $branch->id,
        ]);

        $this->actingAs($user);

        $test = Livewire::test(Index::class);
        $test->set('isFieldAssignment', true);
        $test->set('notes', 'Tugas perbaikan ODP Gandasoli');
        $test->call('checkIn');
        $test->assertSet('errorMessage', '');
        $this->assertDatabaseHas('attendances', [
            'technician_id' => $user->id,
        ]);
    }

    public function test_check_in_accepts_direct_coordinates_from_fingerprint_trigger()
    {
        $branch = Branch::create([
            'name' => 'Kantor Pusat',
            'code' => 'KP',
            'latitude' => -6.200000,
            'longitude' => 106.816666,
            'is_active' => true,
        ]);

        $user = User::factory()->create([
            'branch_id' => $branch->id,
        ]);

        $this->actingAs($user);

        $test = Livewire::test(Index::class);
        $test->call('checkIn', -6.200000, 106.816666);
        $test->assertSet('errorMessage', '');
        $test->assertSet('latitude', -6.200000);
        $test->assertSet('longitude', 106.816666);
        $test->assertSee('SUDAH ABSEN MASUK');
        $test->assertSee('ABSEN PULANG');

        $attendance = Attendance::where('technician_id', $user->id)->first();
        $this->assertNotNull($attendance);
        $this->assertNotNull($attendance->checked_in_at);
    }

    public function test_check_in_updates_existing_placeholder_attendance_without_checked_in_at()
    {
        $branch = Branch::create([
            'name' => 'Kantor Pusat',
            'code' => 'KP',
            'latitude' => -6.200000,
            'longitude' => 106.816666,
            'is_active' => true,
        ]);

        $user = User::factory()->create([
            'branch_id' => $branch->id,
        ]);

        Attendance::create([
            'technician_id' => $user->id,
            'date' => Carbon::today(),
            'status' => AttendanceStatus::ABSENT->value,
            'checked_in_at' => null,
        ]);

        $this->actingAs($user);

        $test = Livewire::test(Index::class);
        $test->assertSee('ABSEN MASUK');

        $test->call('checkIn', -6.200000, 106.816666);
        $test->assertSet('errorMessage', '');

        $attendance = Attendance::where('technician_id', $user->id)->first();
        $this->assertNotNull($attendance->checked_in_at);
    }

    public function test_check_out_enforces_15_minute_safeguard_for_technician_and_succeeds_afterwards()
    {
        $branch = Branch::create([
            'name' => 'Kantor Pusat',
            'code' => 'KP',
            'latitude' => -6.200000,
            'longitude' => 106.816666,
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

        $attendance = Attendance::create([
            'technician_id' => $user->id,
            'date' => Carbon::today(),
            'status' => AttendanceStatus::CHECKED_IN->value,
            'checked_in_at' => Carbon::now()->subMinutes(5),
        ]);

        $this->actingAs($user);

        $test = Livewire::test(Index::class);
        $test->call('checkOut', -6.200000, 106.816666);
        $this->assertNotEmpty($test->get('errorMessage'));
        $this->assertNull($attendance->fresh()->checked_out_at);

        $attendance->update([
            'checked_in_at' => Carbon::now()->subMinutes(20),
        ]);

        $test = Livewire::test(Index::class);
        $test->call('checkOut', -6.200000, 106.816666);
        $test->assertSet('errorMessage', '');
        $test->assertSee('SUDAH ABSEN PULANG');
        $this->assertNotNull($attendance->fresh()->checked_out_at);
    }

    public function test_full_page_attendance_route_injects_map_factory_in_head_before_x_data()
    {
        $branch = Branch::create([
            'name' => 'Kantor Pusat',
            'code' => 'KP',
            'latitude' => -6.200000,
            'longitude' => 106.816666,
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

        $response = $this->actingAs($user)->get('/technician-portal/attendance');
        $response->assertStatus(200);
        $response->assertSee('ABSEN MASUK');
        $response->assertSee('window.technicianAttendanceMap = function', false);

        $content = $response->getContent();
        $headScriptPos = strpos($content, 'window.technicianAttendanceMap = function');
        $xDataPos = strpos($content, 'x-data="technicianAttendanceMap(');
        $this->assertNotFalse($headScriptPos);
        $this->assertNotFalse($xDataPos);
        $this->assertLessThan($xDataPos, $headScriptPos, 'technicianAttendanceMap must be defined in <head> before x-data initializes.');
    }
}
