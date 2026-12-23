<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\JobTitle;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Ensure roles, departments and job titles exist before resolving them.
        $this->call(DefaultDataSeeder::class);

        $adminRole = Role::where('nama_role', 'admin')->firstOrFail();
        $hrRole = Role::where('nama_role', 'hr')->firstOrFail();
        $employeeRole = Role::where('nama_role', 'employee')->firstOrFail();

        $department = Department::where('nama_department', 'Information Technology')->first()
            ?? Department::firstOrFail();
        $jobTitle = JobTitle::where('nama_jabatan', 'Software Engineer')->first()
            ?? JobTitle::firstOrFail();

        $users = [
            [
                'email' => 'admin@example.com',
                'nama_lengkap' => 'Administrator',
                'no_hp' => '081234567890',
                'role_id' => $adminRole->id,
                'jumlah_gaji' => 15000000,
                'tanggal_masuk' => today()->subYears(2)->toDateString(),
            ],
            [
                'email' => 'hr@example.com',
                'nama_lengkap' => 'HR Manager',
                'no_hp' => '081234567891',
                'role_id' => $hrRole->id,
                'jumlah_gaji' => 12000000,
                'tanggal_masuk' => today()->subYear()->toDateString(),
            ],
            [
                'email' => 'employee@example.com',
                'nama_lengkap' => 'John Doe',
                'no_hp' => '081234567892',
                'role_id' => $employeeRole->id,
                'jumlah_gaji' => 8000000,
                'tanggal_masuk' => today()->subMonths(6)->toDateString(),
            ],
        ];

        foreach ($users as $data) {
            User::updateOrCreate(
                ['email' => $data['email']],
                [
                    'nama_lengkap' => $data['nama_lengkap'],
                    'password' => Hash::make('password'),
                    'no_hp' => $data['no_hp'],
                    'alamat' => 'Jakarta, Indonesia',
                    'job_title_id' => $jobTitle->id,
                    'department_id' => $department->id,
                    'role_id' => $data['role_id'],
                    'tipe_gaji' => 'monthly',
                    'jumlah_gaji' => $data['jumlah_gaji'],
                    'tanggal_masuk' => $data['tanggal_masuk'],
                    'status_akun' => 'active',
                ]
            );
        }
    }
}
