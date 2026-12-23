<?php

namespace Tests\Feature;

use App\Mail\LeaveStatusMail;
use App\Models\Leave;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

class LeaveTest extends TestCase
{
    use RefreshDatabase;
    use InteractsWithRoles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    public function test_employee_can_view_leave_page(): void
    {
        $user = $this->createEmployee();

        $response = $this->actingAs($user)
            ->get(route('employee.leaves.index'));

        $response->assertStatus(200);
    }

    public function test_employee_can_request_leave(): void
    {
        $user = $this->createEmployee();

        $response = $this->actingAs($user)->post(route('employee.leaves.store'), [
            'jenis_cuti' => 'sick',
            'tanggal_mulai' => now()->addDays(2)->toDateString(),
            'tanggal_akhir' => now()->addDays(4)->toDateString(),
            'alasan' => 'Sakit flu dan perlu istirahat',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('leaves', [
            'user_id' => $user->id,
            'jenis_cuti' => 'sick',
            'status_pengajuan' => 'pending',
        ]);
    }

    public function test_employee_cannot_request_leave_with_past_date(): void
    {
        $user = $this->createEmployee();

        $response = $this->actingAs($user)->post(route('employee.leaves.store'), [
            'jenis_cuti' => 'sick',
            'tanggal_mulai' => now()->subDay()->toDateString(),
            'tanggal_selesai' => now()->subDay()->toDateString(),
            'alasan' => 'Sakit',
        ]);

        $response->assertSessionHasErrors('tanggal_mulai');
    }

    public function test_employee_can_view_their_leave_history(): void
    {
        $user = $this->createEmployee();
        Leave::factory()->count(3)->create([
            'user_id' => $user->id,
        ]);

        $response = $this->actingAs($user)
            ->get(route('employee.leaves.index'));

        $response->assertStatus(200);
    }

    public function test_unauthenticated_user_cannot_access_leave(): void
    {
        $response = $this->get(route('employee.leaves.index'));

        $response->assertRedirect(route('login'));
    }

    public function test_hr_can_approve_leave(): void
    {
        Mail::fake();

        $employee = $this->createEmployee();
        $hr = $this->createHR();
        $leave = Leave::factory()->create([
            'user_id' => $employee->id,
            'status_pengajuan' => 'pending',
        ]);

        $response = $this->actingAs($hr)->post(route('hr.leaves.approve', $leave));

        $response->assertRedirect();
        $leave->refresh();
        $this->assertEquals('approved', $leave->status_pengajuan);
        $this->assertEquals($hr->id, $leave->approved_by);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'leave.approved',
            'auditable_id' => $leave->id,
        ]);
        Mail::assertQueued(LeaveStatusMail::class);
    }

    public function test_hr_can_reject_leave(): void
    {
        Mail::fake();

        $employee = $this->createEmployee();
        $hr = $this->createHR();
        $leave = Leave::factory()->create([
            'user_id' => $employee->id,
            'status_pengajuan' => 'pending',
        ]);

        $response = $this->actingAs($hr)->post(route('hr.leaves.reject', $leave));

        $response->assertRedirect();
        $leave->refresh();
        $this->assertEquals('rejected', $leave->status_pengajuan);
        $this->assertEquals($hr->id, $leave->approved_by);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'leave.rejected',
            'auditable_id' => $leave->id,
        ]);
        Mail::assertQueued(LeaveStatusMail::class);
    }

    public function test_employee_cannot_approve_leave(): void
    {
        $employee = $this->createEmployee();
        $leave = Leave::factory()->create([
            'user_id' => $employee->id,
            'status_pengajuan' => 'pending',
        ]);

        $response = $this->actingAs($employee)->post(route('hr.leaves.approve', $leave));

        $response->assertStatus(302);
        $leave->refresh();
        $this->assertEquals('pending', $leave->status_pengajuan);
        $this->assertNull($leave->approved_by);
    }

    public function test_employee_cannot_reject_leave(): void
    {
        $employee = $this->createEmployee();
        $leave = Leave::factory()->create([
            'user_id' => $employee->id,
            'status_pengajuan' => 'pending',
        ]);

        $response = $this->actingAs($employee)->post(route('hr.leaves.reject', $leave));

        $response->assertStatus(302);
        $leave->refresh();
        $this->assertEquals('pending', $leave->status_pengajuan);
        $this->assertNull($leave->approved_by);
    }

    public function test_employee_cannot_access_hr_leave_page(): void
    {
        $employee = $this->createEmployee();

        $response = $this->actingAs($employee)->get(route('hr.leaves.index'));

        $response->assertRedirect(route('dashboard'));
    }

    public function test_employee_cannot_access_other_employee_leave_data(): void
    {
        $employee1 = $this->createEmployee();
        $employee2 = $this->createEmployee();
        $leave = Leave::factory()->create([
            'user_id' => $employee2->id,
            'status_pengajuan' => 'pending',
        ]);

        $response = $this->actingAs($employee1)->get(route('employee.leaves.show', $leave));

        $response->assertStatus(403);
    }

    public function test_hr_can_view_all_pending_leaves(): void
    {
        $hr = $this->createHR();
        $employee = $this->createEmployee();
        Leave::factory()->count(3)->create([
            'user_id' => $employee->id,
            'status_pengajuan' => 'pending',
        ]);

        $response = $this->actingAs($hr)->get(route('hr.leaves.index'));

        $response->assertStatus(200);
    }

    public function test_admin_can_approve_leave(): void
    {
        Mail::fake();

        $employee = $this->createEmployee();
        $admin = $this->createAdmin();
        $leave = Leave::factory()->create([
            'user_id' => $employee->id,
            'status_pengajuan' => 'pending',
        ]);

        $response = $this->actingAs($admin)->post(route('admin.leaves.approve', $leave));

        $response->assertRedirect(route('admin.leaves.index'));
        $leave->refresh();
        $this->assertEquals('approved', $leave->status_pengajuan);
        $this->assertEquals($admin->id, $leave->approved_by);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'leave.approved',
            'auditable_id' => $leave->id,
        ]);
        Mail::assertQueued(LeaveStatusMail::class);
    }

    public function test_employee_cannot_access_admin_leave_page(): void
    {
        $employee = $this->createEmployee();

        $response = $this->actingAs($employee)->get(route('admin.leaves.index'));

        $response->assertRedirect(route('dashboard'));
    }

    public function test_hr_cannot_approve_own_leave(): void
    {
        Mail::fake();

        $hr = $this->createHR();
        $leave = Leave::factory()->create([
            'user_id' => $hr->id,
            'jenis_cuti' => 'annual',
            'status_pengajuan' => 'pending',
        ]);

        $response = $this->actingAs($hr)->post(route('hr.leaves.approve', $leave));

        $response->assertRedirect();
        $response->assertSessionHasErrors('approval');

        $leave->refresh();
        $this->assertSame('pending', $leave->status_pengajuan);
        $this->assertNull($leave->approved_by);
        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'leave.approved',
            'auditable_id' => $leave->id,
        ]);
        Mail::assertNothingQueued();
    }

    public function test_admin_cannot_approve_own_leave_through_direct_update(): void
    {
        $admin = $this->createAdmin();
        $leave = Leave::factory()->create([
            'user_id' => $admin->id,
            'jenis_cuti' => 'annual',
            'status_pengajuan' => 'pending',
        ]);

        $response = $this->actingAs($admin)->put(route('admin.leaves.update', $leave), [
            'user_id' => $admin->id,
            'jenis_cuti' => 'annual',
            'tanggal_mulai' => now()->addDays(2)->toDateString(),
            'tanggal_selesai' => now()->addDays(3)->toDateString(),
            'alasan' => 'Attempting to approve my own leave request',
            'status_pengajuan' => 'approved',
        ]);

        $response->assertSessionHasErrors('status_pengajuan');
        $this->assertSame(1, Leave::count());

        $leave->refresh();
        $this->assertSame('pending', $leave->status_pengajuan);
        $this->assertNull($leave->approved_by);
        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'leave.approved',
            'auditable_id' => $leave->id,
        ]);
        $this->assertSame(1, Leave::count());
    }

    public function test_admin_can_approve_another_employees_leave_through_direct_update(): void
    {
        $admin = $this->createAdmin();
        $employee = $this->createEmployee();
        $leave = Leave::factory()->create([
            'user_id' => $employee->id,
            'jenis_cuti' => 'annual',
            'status_pengajuan' => 'pending',
        ]);

        $response = $this->actingAs($admin)->put(route('admin.leaves.update', $leave), [
            'user_id' => $employee->id,
            'jenis_cuti' => 'annual',
            'tanggal_mulai' => now()->addDays(2)->toDateString(),
            'tanggal_selesai' => now()->addDays(3)->toDateString(),
            'alasan' => 'Approved after checking team schedule',
            'status_pengajuan' => 'approved',
        ]);

        $response->assertRedirect(route('admin.leaves.index'));

        $leave->refresh();
        $this->assertSame('approved', $leave->status_pengajuan);
        $this->assertEquals($admin->id, $leave->approved_by);
        $this->assertSame(1, Leave::count());
    }

    public function test_employee_can_update_own_pending_leave(): void
    {
        $employee = $this->createEmployee();
        $leave = Leave::factory()->create([
            'user_id' => $employee->id,
            'jenis_cuti' => 'annual',
            'status_pengajuan' => 'pending',
        ]);

        $response = $this->actingAs($employee)->put(route('employee.leaves.update', $leave), [
            'jenis_cuti' => 'unpaid',
            'tanggal_mulai' => now()->addDays(5)->toDateString(),
            'tanggal_selesai' => now()->addDays(6)->toDateString(),
            'alasan' => 'Updated reason for unpaid leave request',
        ]);

        $response->assertRedirect(route('employee.leaves.index'));

        $leave->refresh();
        $this->assertSame('unpaid', $leave->jenis_cuti);
        $this->assertSame('Updated reason for unpaid leave request', $leave->alasan);
        $this->assertSame('pending', $leave->status_pengajuan);
        $this->assertSame(1, Leave::count());
    }
}
