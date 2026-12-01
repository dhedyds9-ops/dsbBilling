<?php

namespace Tests\Feature;

use App\Livewire\Admin\Attendance\Index as AttendanceIndex;
use App\Livewire\Admin\Branch\Index as BranchIndex;
use App\Livewire\Admin\Employee\Index as EmployeeIndex;
use App\Livewire\Admin\Payroll\Index as PayrollIndex;
use App\Livewire\Admin\Role\Index as RoleIndex;
use App\Livewire\Admin\User\Index as UserIndex;
use App\Models\Employee;
use App\Models\Master\Branch;
use App\Models\Payroll;
use App\Models\Role;
use App\Models\User;
use App\Models\Workforce\Attendance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Src\Domain\Workforce\Enums\AttendanceStatus;
use Tests\TestCase;

class AdminActionColumnStandardizationTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected Employee $employee;
    protected Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();

        $adminRole = Role::firstOrCreate(
            ['name' => 'administrator'],
            ['display_name' => 'Administrator', 'guard_name' => 'web', 'is_system' => true]
        );

        $this->branch = Branch::firstOrCreate(
            ['code' => 'HQ-01'],
            ['name' => 'Cabang Pusat', 'city' => 'Ciamis', 'province' => 'Jawa Barat', 'is_active' => true]
        );

        $this->admin = User::factory()->create([
            'name' => 'Super Admin',
            'username' => 'superadmin_test',
            'email' => 'admin_std_' . uniqid() . '@example.com',
            'password' => Hash::make('Secret123!'),
            'branch_id' => $this->branch->id,
            'is_active' => true,
        ]);
        $this->admin->roles()->attach($adminRole->id);

        $staffUser = User::factory()->create([
            'name' => 'Budi Santoso',
            'username' => 'budisantoso',
            'email' => 'budi_' . uniqid() . '@example.com',
            'whatsapp' => '081234567890',
            'password' => Hash::make('Secret123!'),
            'branch_id' => $this->branch->id,
            'job_title' => 'Teknisi Lapangan',
            'is_active' => true,
        ]);

        $this->employee = Employee::create([
            'nik' => 'EMP-0001',
            'name' => 'Budi Santoso',
            'position' => 'Teknisi Lapangan',
            'department' => 'TECHNICIAN',
            'phone' => '081234567890',
            'email' => $staffUser->email,
            'join_date' => now()->subMonths(6)->format('Y-m-d'),
            'base_salary' => 3500000,
            'status' => 'active',
            'user_id' => $staffUser->id,
        ]);

        Attendance::create([
            'technician_id' => $staffUser->id,
            'date' => today(),
            'status' => AttendanceStatus::CHECKED_IN,
            'checked_in_at' => now()->subHours(2),
            'notes' => 'Hadir tepat waktu',
        ]);

        Payroll::create([
            'employee_id' => $this->employee->id,
            'period_month' => (int) date('m'),
            'period_year' => (int) date('Y'),
            'work_days' => 26,
            'present_days' => 25,
            'late_days' => 1,
            'sick_days' => 0,
            'permission_days' => 0,
            'absent_days' => 0,
            'base_salary' => 3500000,
            'allowances' => 500000,
            'deductions' => 100000,
            'net_salary' => 3900000,
            'status' => 'draft',
        ]);
    }

    public function test_employee_index_renders_standardized_action_column_and_quick_modal(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(EmployeeIndex::class)
            ->assertStatus(200)
            ->assertSee('btn-quick-action', false)
            ->assertSee('⚡ Kelola', false)
            ->assertSee('w-[95px]', false)
            ->assertSee('closeQuickModal()', false)
            ->assertSee('Kirim WA (Gateway)', false);
    }

    public function test_attendance_index_renders_standardized_action_column_and_quick_modal(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(AttendanceIndex::class)
            ->assertStatus(200)
            ->assertSee('btn-quick-action', false)
            ->assertSee('⚡ Kelola', false)
            ->assertSee('w-[95px]', false)
            ->assertSee('closeQuickModal()', false)
            ->assertSee('Simpan Perubahan', false);
    }

    public function test_payroll_index_renders_standardized_action_column_and_quick_modal(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(PayrollIndex::class)
            ->assertStatus(200)
            ->assertSee('btn-quick-action', false)
            ->assertSee('⚡ Kelola', false)
            ->assertSee('w-[95px]', false)
            ->assertSee('closeQuickModal()', false)
            ->assertSee('Tandai Sudah Dibayar (Lunas)', false);
    }

    public function test_user_index_renders_standardized_action_column_and_quick_modal(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(UserIndex::class)
            ->assertStatus(200)
            ->assertSee('btn-quick-action', false)
            ->assertSee('⚡ Kelola', false)
            ->assertSee('w-[95px]', false)
            ->assertSee('closeQuickModal()', false)
            ->assertSee('Lihat Ringkasan Laporan', false);
    }

    public function test_role_index_renders_standardized_action_column_and_quick_modal(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(RoleIndex::class)
            ->assertStatus(200)
            ->assertSee('btn-quick-action', false)
            ->assertSee('⚡ Kelola', false)
            ->assertSee('w-[95px]', false)
            ->assertSee('closeQuickModal()', false)
            ->assertSee('Atur Matriks Hak Akses (Permissions)', false);
    }

    public function test_branch_index_renders_standardized_action_column_and_quick_modal(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(BranchIndex::class)
            ->assertStatus(200)
            ->assertSee('btn-quick-action', false)
            ->assertSee('⚡ Kelola', false)
            ->assertSee('w-[95px]', false)
            ->assertSee('closeQuickModal()', false)
            ->assertSee('Edit Cabang', false);
    }
}
