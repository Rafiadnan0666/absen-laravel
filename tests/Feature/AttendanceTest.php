<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Attendance;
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

    public function test_employee_can_view_attendance_page(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->get(route('employee.attendances.index'));

        $response->assertStatus(200);
    }

    public function test_employee_can_create_check_in(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('employee.attendances.store'), [
            'type' => 'check_in',
            'latitude' => -6.2088,
            'longitude' => 106.8456,
        ]);

        $response->assertRedirect();
    }

    public function test_employee_can_view_their_attendance_history(): void
    {
        $user = User::factory()->create();
        Attendance::factory()->count(5)->create([
            'user_id' => $user->id,
        ]);

        $response = $this->actingAs($user)
            ->get(route('employee.attendances.index'));

        $response->assertStatus(200);
        $response->assertSee('attendance');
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

    public function test_checkout_calculates_overtime_after_shift_end(): void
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
            'latitude' => -6.2088,
            'longitude' => 106.8456,
        ]);

        $response->assertRedirect(route('employee.attendances.create'));
        $response->assertSessionHas('success');

        $attendance = Attendance::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('18:30:00', $attendance->check_out->format('H:i:s'));
        $this->assertSame('10:30:00', $attendance->jam_kerja->format('H:i:s'));
        $this->assertSame('01:30:00', $attendance->jam_lembur->format('H:i:s'));
        $this->assertSame(0, (int) $attendance->menit_pulang_cepat);
    }

    public function test_checkout_before_shift_end_records_early_leave_without_overtime(): void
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

        Carbon::setTestNow(Carbon::parse('2026-01-05 16:00:00'));

        $this->actingAs($user)->post(route('employee.attendances.checkout'), [
            'latitude' => -6.2088,
            'longitude' => 106.8456,
        ])->assertSessionHas('success');

        $attendance = Attendance::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('08:00:00', $attendance->jam_kerja->format('H:i:s'));
        $this->assertNull($attendance->jam_lembur);
        $this->assertSame(60, (int) $attendance->menit_pulang_cepat);
    }

    public function test_checkout_after_overnight_shift_calculates_overtime(): void
    {
        $user = $this->createEmployee();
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

        Attendance::create([
            'user_id' => $user->id,
            'tanggal' => '2026-01-05',
            'check_in' => '20:00:00',
            'status_hadir' => 'present',
            'menit_telat' => 0,
            'menit_pulang_cepat' => 0,
            'face_verified' => false,
        ]);

        Carbon::setTestNow(Carbon::parse('2026-01-06 05:30:00'));

        $this->actingAs($user)->post(route('employee.attendances.checkout'), [
            'latitude' => -6.2088,
            'longitude' => 106.8456,
        ])->assertSessionHas('success');

        $attendance = Attendance::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('2026-01-05', $attendance->tanggal->toDateString());
        $this->assertSame('05:30:00', $attendance->check_out->format('H:i:s'));
        $this->assertSame('09:30:00', $attendance->jam_kerja->format('H:i:s'));
        $this->assertSame('00:30:00', $attendance->jam_lembur->format('H:i:s'));
    }
}