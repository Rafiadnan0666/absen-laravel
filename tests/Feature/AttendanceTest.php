<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendanceLog;
use App\Models\Location;
use App\Models\Shift;
use App\Models\UserShift;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    use RefreshDatabase;
    use InteractsWithRoles;

    private const OFFICE_LATITUDE = -6.2088;

    private const OFFICE_LONGITUDE = 106.8456;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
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
            'latitude' => self::OFFICE_LATITUDE,
            'longitude' => self::OFFICE_LONGITUDE,
            'radius_meter' => $radiusMeter,
        ]);
    }

    public function test_employee_can_view_attendance_page(): void
    {
        $user = $this->createEmployee();

        $response = $this->actingAs($user)
            ->get(route('employee.attendances.index'));

        $response->assertStatus(200);
    }

    public function test_employee_can_view_check_in_page(): void
    {
        $user = $this->createEmployee();
        $this->createOffice();

        $response = $this->actingAs($user)
            ->get(route('employee.attendances.create'));

        $response->assertStatus(200);
    }

    public function test_employee_can_check_in_inside_geofence(): void
    {
        $user = $this->createEmployee();
        $location = $this->createOffice(100);

        $response = $this->actingAs($user)->post(route('employee.attendances.store'), [
            'location_id' => $location->id,
            'latitude' => self::OFFICE_LATITUDE,
            'longitude' => self::OFFICE_LONGITUDE,
        ]);

        $response->assertRedirect(route('employee.attendances.create'));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('attendances', [
            'user_id' => $user->id,
            'location_id' => $location->id,
        ]);

        $this->assertDatabaseHas('attendance_logs', [
            'user_id' => $user->id,
            'tipe_log' => 'check_in',
            'jarak_meter' => 0,
        ]);
    }

    public function test_employee_cannot_check_in_outside_geofence(): void
    {
        $user = $this->createEmployee();
        $location = $this->createOffice(100);

        $response = $this->actingAs($user)->post(route('employee.attendances.store'), [
            'location_id' => $location->id,
            'latitude' => -6.3000,
            'longitude' => 106.9000,
        ]);

        $response->assertRedirect(route('employee.attendances.create'));
        $response->assertSessionHas('error');

        $this->assertDatabaseMissing('attendances', [
            'user_id' => $user->id,
        ]);
        $this->assertDatabaseMissing('attendance_logs', [
            'user_id' => $user->id,
        ]);
    }

    public function test_check_in_requires_location_and_coordinates(): void
    {
        $user = $this->createEmployee();

        $response = $this->actingAs($user)->post(route('employee.attendances.store'), []);

        $response->assertSessionHasErrors(['location_id', 'latitude', 'longitude']);
        $this->assertSame(0, Attendance::count());
        $this->assertSame(0, AttendanceLog::count());
    }

    public function test_employee_can_view_their_attendance_history(): void
    {
        $user = $this->createEmployee();
        Attendance::factory()->count(5)->create([
            'user_id' => $user->id,
        ]);

        $response = $this->actingAs($user)
            ->get(route('employee.attendances.index'));

        $response->assertStatus(200);
    }

    public function test_unauthenticated_user_cannot_access_attendance(): void
    {
        $response = $this->get(route('employee.attendances.index'));

        $response->assertRedirect(route('login'));
    }

    public function test_admin_can_view_all_attendances(): void
    {
        $admin = $this->createAdmin();

        $response = $this->actingAs($admin)
            ->get(route('admin.attendances.index'));

        $response->assertStatus(200);
    }

    public function test_hr_can_view_all_attendances(): void
    {
        $hr = $this->createHR();

        $response = $this->actingAs($hr)
            ->get(route('hr.attendances.index'));

        $response->assertStatus(200);
    }

    public function test_employee_cannot_access_admin_attendance_page(): void
    {
        $employee = $this->createEmployee();

        $response = $this->actingAs($employee)
            ->get(route('admin.attendances.index'));

        $response->assertRedirect(route('dashboard'));
    }

    public function test_late_check_in_records_positive_late_minutes(): void
    {
        $user = $this->createEmployee();
        $location = $this->createOffice(100);
        $shift = Shift::where('nama_shift', 'Regular')->firstOrFail();

        UserShift::create([
            'user_id' => $user->id,
            'shift_id' => $shift->id,
            'tanggal_shift' => '2026-01-05',
        ]);

        Carbon::setTestNow(Carbon::parse('2026-01-05 08:20:00'));

        $response = $this->actingAs($user)->post(route('employee.attendances.store'), [
            'location_id' => $location->id,
            'latitude' => self::OFFICE_LATITUDE,
            'longitude' => self::OFFICE_LONGITUDE,
        ]);

        $response->assertRedirect(route('employee.attendances.create'));
        $response->assertSessionHas('success');

        $attendance = Attendance::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('late', $attendance->status_hadir);
        $this->assertSame(20, (int) $attendance->menit_telat);
    }

    public function test_check_out_calculates_work_hours_and_overtime(): void
    {
        $user = $this->createEmployee();
        $shift = Shift::where('nama_shift', 'Regular')->firstOrFail();

        UserShift::create([
            'user_id' => $user->id,
            'shift_id' => $shift->id,
            'tanggal_shift' => '2026-01-05',
        ]);

        Attendance::create([
            'user_id' => $user->id,
            'tanggal' => '2026-01-05',
            'check_in' => '08:00:00',
            'status_hadir' => 'present',
            'menit_telat' => 0,
            'menit_pulang_cepat' => 0,
            'face_verified' => false,
        ]);

        Carbon::setTestNow(Carbon::parse('2026-01-05 18:30:00'));

        $response = $this->actingAs($user)->post(route('employee.attendances.checkout'), [
            'latitude' => self::OFFICE_LATITUDE,
            'longitude' => self::OFFICE_LONGITUDE,
        ]);

        $response->assertRedirect(route('employee.attendances.create'));
        $response->assertSessionHas('success');

        $attendance = Attendance::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('18:30:00', $attendance->check_out->format('H:i:s'));
        $this->assertSame('10:30:00', $attendance->jam_kerja->format('H:i:s'));
        $this->assertSame('01:30:00', $attendance->jam_lembur->format('H:i:s'));
        $this->assertSame(0, (int) $attendance->menit_pulang_cepat);
    }

    public function test_overnight_shift_check_in_and_checkout_use_shift_date_and_overtime(): void
    {
        $user = $this->createEmployee();
        $location = $this->createOffice(100);
        $shift = Shift::create([
            'nama_shift' => 'Night',
            'jam_masuk' => '20:00',
            'jam_pulang' => '05:00',
            'toleransi_telat_menit' => 15,
            'is_default' => false,
        ]);

        UserShift::create([
            'user_id' => $user->id,
            'shift_id' => $shift->id,
            'tanggal_shift' => '2026-01-05',
        ]);

        Carbon::setTestNow(Carbon::parse('2026-01-05 20:05:00'));

        $this->actingAs($user)->post(route('employee.attendances.store'), [
            'location_id' => $location->id,
            'latitude' => self::OFFICE_LATITUDE,
            'longitude' => self::OFFICE_LONGITUDE,
        ])->assertSessionHas('success');

        $attendance = Attendance::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('2026-01-05', $attendance->tanggal->toDateString());
        $this->assertSame('present', $attendance->status_hadir);
        $this->assertSame(0, (int) $attendance->menit_telat);

        Carbon::setTestNow(Carbon::parse('2026-01-06 05:30:00'));

        $this->actingAs($user)->post(route('employee.attendances.checkout'), [
            'latitude' => self::OFFICE_LATITUDE,
            'longitude' => self::OFFICE_LONGITUDE,
        ])->assertSessionHas('success');

        $attendance->refresh();
        $this->assertSame('2026-01-05', $attendance->tanggal->toDateString());
        $this->assertSame('05:30:00', $attendance->check_out->format('H:i:s'));
        $this->assertSame('09:25:00', $attendance->jam_kerja->format('H:i:s'));
        $this->assertSame('00:30:00', $attendance->jam_lembur->format('H:i:s'));
    }
}
