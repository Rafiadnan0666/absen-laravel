<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\JobTitle;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_seeder_resolves_roles_and_reference_data_by_name_and_is_idempotent(): void
    {
        $this->seed(UserSeeder::class);
        $this->seed(UserSeeder::class);

        $emails = ['admin@example.com', 'hr@example.com', 'employee@example.com'];
        $this->assertSame(3, User::whereIn('email', $emails)->count());

        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        $hr = User::where('email', 'hr@example.com')->firstOrFail();
        $employee = User::where('email', 'employee@example.com')->firstOrFail();

        $adminRole = Role::where('nama_role', 'admin')->firstOrFail();
        $hrRole = Role::where('nama_role', 'hr')->firstOrFail();
        $employeeRole = Role::where('nama_role', 'employee')->firstOrFail();
        $itDepartment = Department::where('nama_department', 'Information Technology')->firstOrFail();
        $engineer = JobTitle::where('nama_jabatan', 'Software Engineer')->firstOrFail();

        $this->assertSame($adminRole->id, $admin->role_id);
        $this->assertSame($hrRole->id, $hr->role_id);
        $this->assertSame($employeeRole->id, $employee->role_id);
        $this->assertNotSame($adminRole->id, $hr->role_id);
        $this->assertNotSame($adminRole->id, $employee->role_id);

        foreach ([$admin, $hr, $employee] as $user) {
            $this->assertSame($itDepartment->id, $user->department_id);
            $this->assertSame($engineer->id, $user->job_title_id);
            $this->assertSame('active', $user->status_akun);
            $this->assertTrue(Hash::check('password', $user->password));
        }
    }
}
