<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Holiday;
use App\Models\Leave;
use App\Models\Reimbursement;
use App\Models\SalaryRule;
use App\Services\PayrollCalculationService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

class PayrollCalculationTest extends TestCase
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

    public function test_calculation_creates_absent_records_and_applies_absent_penalty(): void
    {
        // Monday 12 Jan 2026: days after this are future days for the period.
        Carbon::setTestNow(Carbon::parse('2026-01-12 10:00:00'));

        $employee = $this->createEmployee();
        $employee->update([
            'tipe_gaji' => 'monthly',
            'jumlah_gaji' => 5000000,
            'tanggal_masuk' => '2026-01-05',
        ]);

        SalaryRule::where('tipe_gaji', 'monthly')->update([
            'penalti_tidak_hadir' => 150000,
            'penalti_alfa_per_hari' => 999999,
            'penalti_telat_per_menit' => 1000,
            'penalti_pulang_cepat_per_menit' => 500,
        ]);

        Holiday::create(['nama_hari_libur' => 'Company Holiday', 'tanggal' => '2026-01-07']);

        Leave::factory()->create([
            'user_id' => $employee->id,
            'tanggal_mulai' => '2026-01-08',
            'tanggal_selesai' => '2026-01-08',
            'status_pengajuan' => 'approved',
        ]);

        // Pending leave must not be treated as approved leave.
        Leave::factory()->create([
            'user_id' => $employee->id,
            'tanggal_mulai' => '2026-01-06',
            'tanggal_selesai' => '2026-01-06',
            'status_pengajuan' => 'pending',
        ]);

        // Existing attendance on the join date.
        Attendance::create([
            'user_id' => $employee->id,
            'tanggal' => '2026-01-05',
            'check_in' => '08:00:00',
            'check_out' => '17:00:00',
            'status_hadir' => 'present',
            'jam_kerja' => '09:00:00',
            'menit_telat' => 0,
            'menit_pulang_cepat' => 0,
            'face_verified' => false,
        ]);

        Reimbursement::factory()->create([
            'user_id' => $employee->id,
            'jumlah' => 250000,
            'status' => 'approved',
        ]);
        Reimbursement::factory()->create([
            'user_id' => $employee->id,
            'jumlah' => 100000,
            'status' => 'pending',
        ]);
        Reimbursement::factory()->create([
            'user_id' => $employee->id,
            'jumlah' => 150000,
            'status' => 'rejected',
        ]);
        $outside = Reimbursement::factory()->create([
            'user_id' => $employee->id,
            'jumlah' => 500000,
            'status' => 'approved',
        ]);
        $outside->forceFill(['created_at' => '2025-12-30 10:00:00'])->save();

        $service = app(PayrollCalculationService::class);
        $calculation = $service->calculate($employee->fresh(), '2026-01-01', '2026-01-18');

        // Weekends, holidays, approved leave, pre-join dates and future dates
        // are excluded; the pending leave day remains absent.
        $absentDates = Attendance::where('user_id', $employee->id)
            ->where('status_hadir', 'absent')
            ->get()
            ->map(fn (Attendance $attendance) => $attendance->tanggal->toDateString())
            ->sort()
            ->values()
            ->all();

        $this->assertSame(['2026-01-06', '2026-01-09', '2026-01-12'], $absentDates);
        $this->assertSame(3, Attendance::where('user_id', $employee->id)->where('status_hadir', 'absent')->count());

        // Uses penalti_tidak_hadir (150k x 3), not the legacy 999,999 value.
        $this->assertEquals(450000, $calculation['total_potongan']);
        $this->assertEquals(250000, $calculation['reimbursements']);
        $this->assertEquals(4800000, $calculation['total_gaji']);
        $this->assertEquals(5000000, $calculation['gaji_pokok']);
        $this->assertEquals(0, $calculation['total_lembur']);

        // Re-running the calculation is idempotent and does not duplicate absences.
        $second = $service->calculate($employee->fresh(), '2026-01-01', '2026-01-18');
        $this->assertSame($calculation, $second);
        $this->assertSame(4, Attendance::where('user_id', $employee->id)->count());
    }

    public function test_salary_rule_saves_attendance_penalty_and_rate_fields(): void
    {
        $admin = $this->createAdmin();
        $rule = SalaryRule::where('tipe_gaji', 'monthly')->firstOrFail();

        $response = $this->actingAs($admin)->put(route('admin.salary-rules.update', $rule), [
            'tipe_gaji' => 'monthly',
            'rate_lembur' => 60000,
            'gaji_per_hari' => 350000,
            'gaji_per_jam' => 45000,
            'penalti_telat_per_menit' => 1250,
            'penalti_tidak_hadir' => 175000,
            'penalti_pulang_cepat_per_menit' => 600,
        ]);

        $response->assertRedirect(route('admin.salary-rules.index'));

        $rule->refresh();
        $this->assertEquals(350000, (float) $rule->gaji_per_hari);
        $this->assertEquals(45000, (float) $rule->gaji_per_jam);
        $this->assertEquals(175000, (float) $rule->penalti_tidak_hadir);
        $this->assertEquals(175000, (float) $rule->penalti_alfa_per_hari);
        $this->assertEquals(600, (float) $rule->penalti_pulang_cepat_per_menit);
    }
}
