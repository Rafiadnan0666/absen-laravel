<?php

namespace Tests\Feature\Api;

use App\Models\Attendance;
use App\Models\Location;
use App\Models\Payroll;
use App\Models\Reimbursement;
use App\Models\Shift;
use App\Models\User;
use App\Models\UserShift;
use App\Services\PayrollCalculationService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

class ApiAuthorizationTest extends TestCase
{
    use RefreshDatabase, InteractsWithRoles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->createOffice();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function createOffice(int $radiusMeter = 100): Location
    {
        return Location::create([
            'nama_lokasi' => 'Kantor Pusat',
            'latitude' => -6.2088,
            'longitude' => 106.8456,
            'radius_meter' => $radiusMeter,
        ]);
    }

    private function getAuthHeaders(User $user): array
    {
        // Bearer-token auth resolves once per guard instance; clear cached
        // guard state so tests can switch between users in one test method.
        $this->app['auth']->forgetGuards();

        $token = $user->createToken('api-token')->plainTextToken;
        return ['Authorization' => 'Bearer ' . $token];
    }

    public function test_unauthenticated_cannot_access_api(): void
    {
        $response = $this->getJson('/api/employee/attendances');
        $response->assertStatus(401);
    }

    public function test_employee_can_only_access_own_attendance(): void
    {
        $employee1 = $this->createEmployee();
        $employee2 = $this->createEmployee();

        Attendance::factory()->create(['user_id' => $employee1->id]);
        Attendance::factory()->create(['user_id' => $employee2->id]);

        $response = $this->withHeaders($this->getAuthHeaders($employee1))
            ->getJson('/api/employee/attendances');

        $response->assertStatus(200);
        $data = $response->json('data');
        foreach ($data as $attendance) {
            $this->assertEquals($employee1->id, $attendance['user_id']);
        }
    }

    public function test_employee_cannot_access_other_employee_attendance_via_id(): void
    {
        $employee1 = $this->createEmployee();
        $employee2 = $this->createEmployee();
        $attendance = Attendance::factory()->create(['user_id' => $employee2->id]);

        $response = $this->withHeaders($this->getAuthHeaders($employee1))
            ->getJson("/api/employee/attendances/{$attendance->id}");

        $response->assertStatus(403);
    }

    public function test_admin_can_access_all_attendances(): void
    {
        $admin = $this->createAdmin();
        $employee = $this->createEmployee();

        Attendance::factory()->create(['user_id' => $employee->id]);

        $response = $this->withHeaders($this->getAuthHeaders($admin))
            ->getJson('/api/admin/attendances');

        $response->assertStatus(200);
    }

    public function test_hr_can_access_all_attendances(): void
    {
        $hr = $this->createHR();
        $employee = $this->createEmployee();

        Attendance::factory()->create(['user_id' => $employee->id]);

        $response = $this->withHeaders($this->getAuthHeaders($hr))
            ->getJson('/api/admin/attendances');

        $response->assertStatus(200);
    }

    public function test_employee_cannot_access_admin_attendance_endpoint(): void
    {
        $employee = $this->createEmployee();

        $response = $this->withHeaders($this->getAuthHeaders($employee))
            ->getJson('/api/admin/attendances');

        $response->assertStatus(403);
    }

    public function test_employee_can_check_in_and_out(): void
    {
        $employee = $this->createEmployee();
        $location = $this->createOffice();

        $checkInResponse = $this->withHeaders($this->getAuthHeaders($employee))
            ->postJson('/api/employee/attendances/check-in', [
                'location_id' => $location->id,
                'latitude' => -6.2088,
                'longitude' => 106.8456,
            ]);

        $checkInResponse->assertStatus(201);

        $checkOutResponse = $this->withHeaders($this->getAuthHeaders($employee))
            ->postJson('/api/employee/attendances/check-out', [
                'latitude' => -6.2088,
                'longitude' => 106.8456,
            ]);

        $checkOutResponse->assertStatus(200);
    }

    public function test_duplicate_check_in_prevented(): void
    {
        $employee = $this->createEmployee();
        $location = $this->createOffice();

        $this->withHeaders($this->getAuthHeaders($employee))
            ->postJson('/api/employee/attendances/check-in', [
                'location_id' => $location->id,
                'latitude' => -6.2088,
                'longitude' => 106.8456,
            ])
            ->assertStatus(201);

        $response = $this->withHeaders($this->getAuthHeaders($employee))
            ->postJson('/api/employee/attendances/check-in', [
                'location_id' => $location->id,
                'latitude' => -6.2088,
                'longitude' => 106.8456,
            ]);

        $response->assertStatus(409);
    }

    public function test_employee_can_only_access_own_payroll(): void
    {
        $employee1 = $this->createEmployee();
        $employee2 = $this->createEmployee();

        Payroll::factory()->create(['user_id' => $employee1->id]);
        Payroll::factory()->create(['user_id' => $employee2->id]);

        $response = $this->withHeaders($this->getAuthHeaders($employee1))
            ->getJson('/api/employee/payrolls');

        $response->assertStatus(200);
        $data = $response->json('data');
        foreach ($data as $payroll) {
            $this->assertEquals($employee1->id, $payroll['user_id']);
        }
    }

    public function test_admin_can_calculate_payroll_for_any_user(): void
    {
        $admin = $this->createAdmin();
        $employee = $this->createEmployee();

        $response = $this->withHeaders($this->getAuthHeaders($admin))
            ->postJson('/api/admin/payrolls/calculate', [
                'user_id' => $employee->id,
                'periode_mulai' => now()->startOfMonth()->toDateString(),
                'periode_selesai' => now()->endOfMonth()->toDateString(),
            ]);

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'user',
            'period',
            'calculation' => [
                'gaji_pokok',
                'total_lembur',
                'total_potongan',
                'bonus',
                'reimbursements',
                'total_gaji',
                'breakdown',
            ],
        ]);
    }

    public function test_employee_cannot_calculate_payroll_for_other_users(): void
    {
        $employee1 = $this->createEmployee();
        $employee2 = $this->createEmployee();

        $response = $this->withHeaders($this->getAuthHeaders($employee1))
            ->postJson('/api/admin/payrolls/calculate', [
                'user_id' => $employee2->id,
                'periode_mulai' => now()->startOfMonth()->toDateString(),
                'periode_selesai' => now()->endOfMonth()->toDateString(),
            ]);

        $response->assertStatus(403);
    }

    public function test_employee_can_calculate_own_payroll(): void
    {
        $employee = $this->createEmployee();

        $response = $this->withHeaders($this->getAuthHeaders($employee))
            ->getJson('/api/employee/payrolls/calculate?periode_mulai=' . now()->startOfMonth()->toDateString() . '&periode_selesai=' . now()->endOfMonth()->toDateString());

        $response->assertStatus(200);
    }

    public function test_inactive_user_cannot_authenticate(): void
    {
        $employee = $this->createEmployee();
        $employee->update(['status_akun' => 'inactive']);

        $response = $this->withHeaders($this->getAuthHeaders($employee))
            ->getJson('/api/employee/attendances');

        $response->assertStatus(401);
    }

    public function test_duplicate_payroll_prevented(): void
    {
        $admin = $this->createAdmin();
        $employee = $this->createEmployee();

        $periodeMulai = now()->startOfMonth()->toDateString();
        $periodeSelesai = now()->endOfMonth()->toDateString();

        $this->withHeaders($this->getAuthHeaders($admin))
            ->postJson('/api/admin/payrolls/generate-from-calculation', [
                'user_id' => $employee->id,
                'periode_mulai' => $periodeMulai,
                'periode_selesai' => $periodeSelesai,
                'gaji_pokok' => 5000000,
                'total_lembur' => 0,
                'total_potongan' => 0,
                'bonus' => 0,
                'total_gaji' => 5000000,
            ])
            ->assertStatus(201);

        $response = $this->withHeaders($this->getAuthHeaders($admin))
            ->postJson('/api/admin/payrolls/generate-from-calculation', [
                'user_id' => $employee->id,
                'periode_mulai' => $periodeMulai,
                'periode_selesai' => $periodeSelesai,
                'gaji_pokok' => 5000000,
                'total_lembur' => 0,
                'total_potongan' => 0,
                'bonus' => 0,
                'total_gaji' => 5000000,
            ]);

        $response->assertStatus(409);
    }

    public function test_admin_and_hr_cannot_access_employee_api_routes(): void
    {
        foreach ([$this->createAdmin(), $this->createHR()] as $user) {
            $this->withHeaders($this->getAuthHeaders($user))
                ->getJson('/api/employee/attendances')
                ->assertStatus(403);

            $this->withHeaders($this->getAuthHeaders($user))
                ->getJson('/api/employee/payrolls')
                ->assertStatus(403);
        }
    }

    public function test_admin_can_manage_attendance_via_api_and_employee_cannot(): void
    {
        $admin = $this->createAdmin();
        $hr = $this->createHR();
        $employee = $this->createEmployee();

        $payload = [
            'user_id' => $employee->id,
            'tanggal' => '2026-01-05',
            'check_in' => '08:00',
            'check_out' => '17:00',
            'status_hadir' => 'present',
            'jam_kerja' => '09:00:00',
            'menit_telat' => 0,
            'menit_pulang_cepat' => 0,
            'face_verified' => true,
        ];

        $create = $this->withHeaders($this->getAuthHeaders($admin))
            ->postJson('/api/admin/attendances', $payload);
        $create->assertStatus(201);
        $attendanceId = $create->json('attendance.id');

        // Duplicate employee/date combination is rejected cleanly.
        $this->withHeaders($this->getAuthHeaders($admin))
            ->postJson('/api/admin/attendances', $payload)
            ->assertStatus(409);

        // HR has attendances.create but not attendances.delete.
        $this->withHeaders($this->getAuthHeaders($hr))
            ->postJson('/api/admin/attendances', array_merge($payload, ['tanggal' => '2026-01-06']))
            ->assertStatus(201);

        $this->withHeaders($this->getAuthHeaders($hr))
            ->deleteJson("/api/admin/attendances/{$attendanceId}")
            ->assertStatus(403);

        $this->withHeaders($this->getAuthHeaders($admin))
            ->putJson("/api/admin/attendances/{$attendanceId}", [
                'status_hadir' => 'late',
                'menit_telat' => 15,
            ])
            ->assertStatus(200)
            ->assertJsonPath('status_hadir', 'late');

        $this->withHeaders($this->getAuthHeaders($employee))
            ->postJson('/api/admin/attendances', array_merge($payload, ['tanggal' => '2026-01-07']))
            ->assertStatus(403);

        $this->withHeaders($this->getAuthHeaders($admin))
            ->deleteJson("/api/admin/attendances/{$attendanceId}")
            ->assertStatus(200);
    }

    public function test_attendance_export_route_is_accessible_to_admin_and_hr_only(): void
    {
        $admin = $this->createAdmin();
        $hr = $this->createHR();
        $employee = $this->createEmployee();

        Attendance::factory()->create([
            'user_id' => $employee->id,
            'tanggal' => '2026-01-05',
        ]);

        $adminResponse = $this->withHeaders($this->getAuthHeaders($admin))
            ->getJson('/api/admin/attendances/export');
        $adminResponse->assertStatus(200);
        $this->assertCount(1, $adminResponse->json());

        $this->withHeaders($this->getAuthHeaders($hr))
            ->getJson('/api/admin/attendances/export')
            ->assertStatus(200);

        $this->withHeaders($this->getAuthHeaders($employee))
            ->getJson('/api/admin/attendances/export')
            ->assertStatus(403);
    }

    public function test_hr_can_calculate_payroll_but_cannot_generate_payroll_via_api(): void
    {
        $hr = $this->createHR();
        $employee = $this->createEmployee();
        $employee->update(['tipe_gaji' => 'monthly', 'jumlah_gaji' => 5000000]);

        $payload = [
            'user_id' => $employee->id,
            'periode_mulai' => now()->startOfMonth()->toDateString(),
            'periode_selesai' => now()->endOfMonth()->toDateString(),
        ];

        $this->withHeaders($this->getAuthHeaders($hr))
            ->postJson('/api/admin/payrolls/calculate', $payload)
            ->assertStatus(200);

        $this->withHeaders($this->getAuthHeaders($hr))
            ->postJson('/api/admin/payrolls/generate-from-calculation', $payload)
            ->assertStatus(403);

        $this->assertSame(0, Payroll::count());
    }

    public function test_api_check_in_records_positive_late_minutes_and_checkout_overtime(): void
    {
        $employee = $this->createEmployee();
        $employee->update(['tipe_gaji' => 'monthly']);
        $location = Location::firstOrFail();
        $shift = Shift::where('nama_shift', 'Regular')->firstOrFail();

        UserShift::create([
            'user_id' => $employee->id,
            'shift_id' => $shift->id,
            'tanggal_shift' => '2026-01-05',
        ]);

        Carbon::setTestNow(Carbon::parse('2026-01-05 08:20:00'));

        $checkIn = $this->withHeaders($this->getAuthHeaders($employee))
            ->postJson('/api/employee/attendances/check-in', [
                'location_id' => $location->id,
                'latitude' => -6.2088,
                'longitude' => 106.8456,
            ]);

        $checkIn->assertStatus(201)
            ->assertJsonPath('attendance.status_hadir', 'late')
            ->assertJsonPath('attendance.menit_telat', 20);

        Carbon::setTestNow(Carbon::parse('2026-01-05 18:30:00'));

        $checkOut = $this->withHeaders($this->getAuthHeaders($employee))
            ->postJson('/api/employee/attendances/check-out', [
                'latitude' => -6.2088,
                'longitude' => 106.8456,
            ]);

        $checkOut->assertStatus(200)
            ->assertJsonPath('work_hours', '10:10:00')
            ->assertJsonPath('overtime', '01:30:00')
            ->assertJsonPath('late_penalty', 20000);

        $attendance = Attendance::where('user_id', $employee->id)->firstOrFail();
        $this->assertSame('01:30:00', $attendance->jam_lembur->format('H:i:s'));
        $this->assertSame('10:10:00', $attendance->jam_kerja->format('H:i:s'));
        $this->assertSame(20, (int) $attendance->menit_telat);
    }

    public function test_generate_payroll_ignores_client_amounts_and_includes_approved_reimbursements(): void
    {
        $admin = $this->createAdmin();
        $employee = $this->createEmployee();
        $employee->update([
            'tipe_gaji' => 'monthly',
            'jumlah_gaji' => 5000000,
            'tanggal_masuk' => now()->startOfMonth()->toDateString(),
        ]);

        Reimbursement::factory()->create([
            'user_id' => $employee->id,
            'jumlah' => 275000,
            'status' => 'approved',
        ]);

        $periodStart = now()->startOfMonth()->toDateString();
        $periodEnd = now()->endOfMonth()->toDateString();

        $response = $this->withHeaders($this->getAuthHeaders($admin))
            ->postJson('/api/admin/payrolls/generate-from-calculation', [
                'user_id' => $employee->id,
                'periode_mulai' => $periodStart,
                'periode_selesai' => $periodEnd,
                'gaji_pokok' => 1,
                'total_lembur' => 2,
                'total_potongan' => 3,
                'bonus' => 4,
                'reimbursements' => 5,
                'total_gaji' => 99999999,
            ]);

        $response->assertStatus(201);

        $payroll = Payroll::where('user_id', $employee->id)->firstOrFail();
        $expected = app(PayrollCalculationService::class)
            ->calculate($employee->fresh(), $periodStart, $periodEnd);

        $this->assertEquals(5000000, (float) $payroll->gaji_pokok);
        $this->assertEquals(275000, (float) $payroll->reimbursements);
        $this->assertEquals($expected['total_gaji'], (float) $payroll->total_gaji);
        $this->assertNotEquals(99999999, (float) $payroll->total_gaji);
        $this->assertDatabaseHas('payroll_details', [
            'payroll_id' => $payroll->id,
            'tipe' => 'reimbursement',
            'jumlah' => 275000,
        ]);
    }
}