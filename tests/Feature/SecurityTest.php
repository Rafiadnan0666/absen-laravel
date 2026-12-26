<?php

namespace Tests\Feature;

use App\Models\{Leave, Location, Role, Shift, User, UserShift, Attendance, Reimbursement};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        return User::factory()->create([
            'role_id' => Role::firstOrCreate(['nama_role' => $role])->id,
        ]);
    }

    public function test_web_registration_ignores_submitted_role_and_salary(): void
    {
        $admin = Role::firstOrCreate(['nama_role' => 'admin']);

        $this->post('/register', [
            'nama_lengkap' => 'X', 'email' => 'x@example.com',
            'password' => 'password', 'password_confirmation' => 'password',
            'role_id' => $admin->id, 'jumlah_gaji' => 999999999,
        ]);

        $user = User::where('email', 'x@example.com')->firstOrFail();
        $this->assertTrue($user->hasRole('employee'));
        $this->assertEquals(0, $user->jumlah_gaji);
    }

    public function test_api_registration_assigns_employee(): void
    {
        $this->postJson('/api/register', [
            'nama_lengkap' => 'Y', 'email' => 'y@example.com',
            'password' => 'password', 'password_confirmation' => 'password',
        ])->assertStatus(201);

        $this->assertTrue(User::where('email', 'y@example.com')->first()->hasRole('employee'));
    }

    public function test_employee_cannot_manage_users(): void
    {
        $admin = $this->user('admin');
        $me = $this->user('employee');
        $this->actingAs($me);

        $this->getJson('/api/users')->assertForbidden();
        $this->getJson("/api/users/{$admin->id}")->assertForbidden();
        $this->putJson("/api/users/{$me->id}", ['role_id' => $admin->role_id])->assertForbidden();
        $this->deleteJson("/api/users/{$admin->id}")->assertForbidden();
    }

    public function test_employee_cannot_touch_other_records_or_approve_own(): void
    {
        $me = $this->user('employee');
        $other = $this->user('employee');
        $mine = Leave::factory()->create(['user_id' => $me->id, 'status_pengajuan' => 'pending']);
        $theirs = Leave::factory()->create(['user_id' => $other->id, 'status_pengajuan' => 'pending']);
        $this->actingAs($me);

        $this->getJson("/api/leaves/{$theirs->id}")->assertForbidden();
        $this->deleteJson("/api/leaves/{$theirs->id}")->assertForbidden();
        $this->putJson("/api/leaves/{$mine->id}", ['status_pengajuan' => 'approved'])->assertForbidden();
        $this->assertCount(1, $this->getJson("/api/leaves?user_id={$me->id}")->json('data'));
        $this->assertCount(0, $this->getJson("/api/leaves?user_id={$other->id}")->json('data'));
    }

    public function test_late_minutes_are_positive(): void
    {
        Carbon::setTestNow('2026-12-23 09:00:00');
        $me = $this->user('employee');
        $shift = Shift::create(['nama_shift' => 'Pagi', 'jam_masuk' => '08:00', 'jam_pulang' => '17:00']);
        UserShift::create(['user_id' => $me->id, 'shift_id' => $shift->id, 'tanggal_shift' => today()]);
        $loc = Location::create(['nama_lokasi' => 'HQ', 'latitude' => -6.2, 'longitude' => 106.8, 'radius_meter' => 100]);

        $this->actingAs($me)->post('/employee/attendances', [
            'location_id' => $loc->id, 'latitude' => -6.2, 'longitude' => 106.8,
        ]);

        $this->assertSame(60, (int) Attendance::where('user_id', $me->id)->value('menit_telat'));
        Carbon::setTestNow();
    }

    public function test_hr_cannot_approve_or_reject_own_leave_on_web(): void
    {
        $hr = $this->user('hr');
        $leave = Leave::factory()->create([
            'user_id' => $hr->id,
            'status_pengajuan' => 'pending',
        ]);

        $this->actingAs($hr)->post(route('hr.leaves.approve', $leave))
            ->assertRedirect()
            ->assertSessionHasErrors('approval');
        $this->assertSame('pending', $leave->fresh()->status_pengajuan);
        $this->assertNull($leave->fresh()->approved_by);

        $this->actingAs($hr)->post(route('hr.leaves.reject', $leave))
            ->assertRedirect()
            ->assertSessionHasErrors('approval');
        $this->assertSame('pending', $leave->fresh()->status_pengajuan);
        $this->assertNull($leave->fresh()->approved_by);
    }

    public function test_hr_can_still_approve_another_employees_leave_on_web(): void
    {
        $hr = $this->user('hr');
        $employee = $this->user('employee');
        $leave = Leave::factory()->create([
            'user_id' => $employee->id,
            'status_pengajuan' => 'pending',
        ]);

        $this->actingAs($hr)->post(route('hr.leaves.approve', $leave))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $leave->refresh();
        $this->assertSame('approved', $leave->status_pengajuan);
        $this->assertEquals($hr->id, $leave->approved_by);
    }

    public function test_admin_cannot_approve_own_leave_on_web(): void
    {
        $admin = $this->user('admin');
        $leave = Leave::factory()->create([
            'user_id' => $admin->id,
            'jenis_cuti' => 'annual',
            'status_pengajuan' => 'pending',
        ]);

        $this->actingAs($admin)->post(route('admin.leaves.approve', $leave))
            ->assertSessionHasErrors('approval');
        $this->assertSame('pending', $leave->fresh()->status_pengajuan);
        $this->assertNull($leave->fresh()->approved_by);

        $this->actingAs($admin)->put(route('admin.leaves.update', $leave), [
            'user_id' => $admin->id,
            'jenis_cuti' => 'annual',
            'tanggal_mulai' => now()->addDays(2)->toDateString(),
            'tanggal_selesai' => now()->addDays(3)->toDateString(),
            'alasan' => 'Attempting to approve my own leave request',
            'status_pengajuan' => 'approved',
        ])->assertSessionHasErrors('status_pengajuan');
        $this->assertSame('pending', $leave->fresh()->status_pengajuan);
        $this->assertNull($leave->fresh()->approved_by);

        $this->actingAs($admin)->post(route('admin.leaves.bulkApprove'), [
            'ids' => [$leave->id],
        ])->assertSessionHasErrors('approval');
        $this->assertSame('pending', $leave->fresh()->status_pengajuan);
        $this->assertNull($leave->fresh()->approved_by);
    }

    public function test_hr_and_admin_cannot_approve_own_reimbursements_on_web(): void
    {
        $hr = $this->user('hr');
        $hrReimbursement = Reimbursement::factory()->create([
            'user_id' => $hr->id,
            'status' => 'pending',
        ]);

        $this->actingAs($hr)->post(route('hr.reimbursements.approve', $hrReimbursement))
            ->assertSessionHasErrors('approval');
        $this->assertSame('pending', $hrReimbursement->fresh()->status);

        $admin = $this->user('admin');
        $adminReimbursement = Reimbursement::factory()->create([
            'user_id' => $admin->id,
            'status' => 'pending',
        ]);

        $this->actingAs($admin)->post(route('admin.reimbursements.approve', $adminReimbursement))
            ->assertSessionHasErrors('approval');
        $this->assertSame('pending', $adminReimbursement->fresh()->status);

        $this->actingAs($admin)->put(route('admin.reimbursements.update', $adminReimbursement), [
            'user_id' => $admin->id,
            'kategori' => 'medical',
            'jumlah' => 100000,
            'deskripsi' => 'Attempting to approve my own reimbursement request',
            'status' => 'approved',
        ])->assertSessionHasErrors('status');
        $this->assertSame('pending', $adminReimbursement->fresh()->status);

        $this->actingAs($admin)->post(route('admin.reimbursements.bulkApprove'), [
            'ids' => [$adminReimbursement->id],
        ])->assertSessionHasErrors('approval');
        $this->assertSame('pending', $adminReimbursement->fresh()->status);
    }

    public function test_hr_and_admin_can_still_approve_other_employees_requests(): void
    {
        $hr = $this->user('hr');
        $employee = $this->user('employee');
        $reimbursement = Reimbursement::factory()->create([
            'user_id' => $employee->id,
            'status' => 'pending',
        ]);

        $this->actingAs($hr)->post(route('hr.reimbursements.approve', $reimbursement))
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $this->assertSame('approved', $reimbursement->fresh()->status);
        $this->assertEquals($hr->id, $reimbursement->fresh()->approved_by);

        $admin = $this->user('admin');
        $employeeLeave = Leave::factory()->create([
            'user_id' => $employee->id,
            'status_pengajuan' => 'pending',
        ]);

        $this->actingAs($admin)->post(route('admin.leaves.bulkApprove'), [
            'ids' => [$employeeLeave->id],
        ])->assertRedirect();
        $this->assertSame('approved', $employeeLeave->fresh()->status_pengajuan);
        $this->assertEquals($admin->id, $employeeLeave->fresh()->approved_by);
    }
}
