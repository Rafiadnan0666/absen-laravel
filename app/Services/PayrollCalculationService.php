<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Holiday;
use App\Models\Leave;
use App\Models\OvertimeRule;
use App\Models\Reimbursement;
use App\Models\SalaryRule;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class PayrollCalculationService
{
    public function calculate(User $user, string $periodeMulai, string $periodeSelesai): array
    {
        $startDate = Carbon::parse($periodeMulai)->startOfDay();
        $endDate = Carbon::parse($periodeSelesai)->startOfDay();

        $salaryRule = SalaryRule::where('tipe_gaji', $user->tipe_gaji)->first();

        // Materialize absent attendance records for elapsed working days so
        // penalties and reports use real `absent` records rather than an
        // inferred "alfa" count.
        $this->ensureAbsentRecords($user, $startDate, $endDate);

        $gajiPokok = $this->calculateBaseSalary($user, $startDate, $endDate, $salaryRule);
        $totalLembur = $this->calculateOvertime($user, $startDate, $endDate);
        $totalPotongan = $this->calculateDeductions($user, $startDate, $endDate, $salaryRule);
        $bonus = $this->calculateBonus($user, $startDate, $endDate);
        $reimbursements = $this->calculateReimbursements($user, $startDate, $endDate);

        $totalGaji = $gajiPokok + $totalLembur + $bonus + $reimbursements - $totalPotongan;

        return [
            'gaji_pokok' => $gajiPokok,
            'total_lembur' => $totalLembur,
            'total_potongan' => $totalPotongan,
            'bonus' => $bonus,
            'reimbursements' => $reimbursements,
            'total_gaji' => $totalGaji,
            'breakdown' => [
                'base_salary' => $gajiPokok,
                'overtime' => $totalLembur,
                'deductions' => $totalPotongan,
                'bonus' => $bonus,
                'reimbursements' => $reimbursements,
            ],
        ];
    }

    public function calculateForMultipleUsers(Collection $users, string $periodeMulai, string $periodeSelesai): array
    {
        $results = [];
        foreach ($users as $user) {
            $results[$user->id] = $this->calculate($user, $periodeMulai, $periodeSelesai);
        }
        return $results;
    }

    private function calculateBaseSalary(User $user, Carbon $startDate, Carbon $endDate, ?SalaryRule $salaryRule): float
    {
        if ($user->tipe_gaji === 'monthly') {
            return (float) $user->jumlah_gaji;
        }

        $workingDays = $this->getWorkingDaysInPeriod($startDate, $endDate);

        if ($user->tipe_gaji === 'daily') {
            $dailyRate = $salaryRule?->gaji_per_hari ?? ($user->jumlah_gaji / max($workingDays, 1));
            $presentDays = $this->getPresentDays($user, $startDate, $endDate);
            return (float) ($dailyRate * $presentDays);
        }

        if ($user->tipe_gaji === 'hourly') {
            $hourlyRate = $salaryRule?->gaji_per_jam ?? ($user->jumlah_gaji / (max($workingDays, 1) * 8));
            $workMinutes = $this->getWorkMinutes($user, $startDate, $endDate);
            return (float) ($hourlyRate * ($workMinutes / 60));
        }

        return (float) $user->jumlah_gaji;
    }

    private function calculateOvertime(User $user, Carbon $startDate, Carbon $endDate): float
    {
        $totalMinutes = Attendance::where('user_id', $user->id)
            ->whereDate('tanggal', '>=', $startDate->toDateString())
            ->whereDate('tanggal', '<=', $endDate->toDateString())
            ->whereNotNull('jam_lembur')
            ->get()
            ->sum(function ($attendance) {
                if (! $attendance->jam_lembur) {
                    return 0;
                }

                return $attendance->jam_lembur->hour * 60 + $attendance->jam_lembur->minute;
            });

        if ($totalMinutes <= 0) {
            return 0.0;
        }

        $salaryRule = SalaryRule::where('tipe_gaji', $user->tipe_gaji)->first();
        $hourlyRate = (float) ($salaryRule?->rate_lembur ?? 0);

        if ($hourlyRate <= 0) {
            return 0.0;
        }

        $totalHours = $totalMinutes / 60;
        $overtimeRules = OvertimeRule::orderBy('minimal_jam')->get();

        $multiplier = 1.0;

        if ($overtimeRules->isNotEmpty()) {
            $applicableRule = $overtimeRules
                ->filter(fn ($rule) => $totalHours >= (float) $rule->minimal_jam)
                ->last();

            $multiplier = (float) ($applicableRule ?? $overtimeRules->first())->multiplier;
        }

        return $totalHours * $hourlyRate * $multiplier;
    }

    private function calculateDeductions(User $user, Carbon $startDate, Carbon $endDate, ?SalaryRule $salaryRule): float
    {
        $deductions = 0;

        $lateMinutes = Attendance::where('user_id', $user->id)
            ->whereDate('tanggal', '>=', $startDate->toDateString())
            ->whereDate('tanggal', '<=', $endDate->toDateString())
            ->sum('menit_telat');

        if ($lateMinutes > 0 && $salaryRule && $salaryRule->penalti_telat_per_menit > 0) {
            $deductions += $lateMinutes * $salaryRule->penalti_telat_per_menit;
        }

        $absentDays = $this->getAbsentDays($user, $startDate, $endDate);
        $absentPenaltyPerDay = $this->absentPenaltyPerDay($salaryRule);
        if ($absentDays > 0 && $absentPenaltyPerDay > 0) {
            $deductions += $absentDays * $absentPenaltyPerDay;
        }

        $earlyLeaveMinutes = Attendance::where('user_id', $user->id)
            ->whereDate('tanggal', '>=', $startDate->toDateString())
            ->whereDate('tanggal', '<=', $endDate->toDateString())
            ->sum('menit_pulang_cepat');

        if ($earlyLeaveMinutes > 0 && $salaryRule && $salaryRule->penalti_pulang_cepat_per_menit > 0) {
            $deductions += $earlyLeaveMinutes * $salaryRule->penalti_pulang_cepat_per_menit;
        }

        return (float) $deductions;
    }

    private function absentPenaltyPerDay(?SalaryRule $salaryRule): float
    {
        if (! $salaryRule) {
            return 0.0;
        }

        $penalty = (float) ($salaryRule->penalti_tidak_hadir ?? 0);

        if ($penalty <= 0) {
            $penalty = (float) ($salaryRule->penalti_alfa_per_hari ?? 0);
        }

        return $penalty;
    }

    private function calculateBonus(User $user, Carbon $startDate, Carbon $endDate): float
    {
        return 0;
    }

    private function calculateReimbursements(User $user, Carbon $startDate, Carbon $endDate): float
    {
        return (float) Reimbursement::where('user_id', $user->id)
            ->where('status', 'approved')
            ->whereDate('created_at', '>=', $startDate->toDateString())
            ->whereDate('created_at', '<=', $endDate->toDateString())
            ->sum('jumlah');
    }

    private function ensureAbsentRecords(User $user, Carbon $startDate, Carbon $endDate): void
    {
        $today = today()->startOfDay();
        $rangeStart = $startDate->copy()->startOfDay();
        $rangeEnd = $endDate->copy()->startOfDay();

        if ($rangeStart->greaterThan($today)) {
            return;
        }

        if ($user->tanggal_masuk) {
            $joinDate = Carbon::parse($user->tanggal_masuk)->startOfDay();
            if ($joinDate->greaterThan($rangeStart)) {
                $rangeStart = $joinDate;
            }
        }

        $effectiveEnd = $rangeEnd->greaterThan($today) ? $today->copy() : $rangeEnd->copy();

        if ($rangeStart->greaterThan($effectiveEnd)) {
            return;
        }

        $start = $rangeStart->toDateString();
        $end = $effectiveEnd->toDateString();

        $holidayDates = Holiday::whereDate('tanggal', '>=', $start)
            ->whereDate('tanggal', '<=', $end)
            ->pluck('tanggal')
            ->map(fn ($date) => Carbon::parse($date)->toDateString())
            ->flip();

        $leaveDates = collect();
        $leaves = Leave::where('user_id', $user->id)
            ->where('status_pengajuan', 'approved')
            ->whereDate('tanggal_mulai', '<=', $end)
            ->whereDate('tanggal_selesai', '>=', $start)
            ->get();

        foreach ($leaves as $leave) {
            $cursor = Carbon::parse($leave->tanggal_mulai)->startOfDay();
            $leaveEnd = Carbon::parse($leave->tanggal_selesai)->startOfDay();
            if ($cursor->lessThan($rangeStart)) {
                $cursor = $rangeStart->copy();
            }
            $clampedEnd = $leaveEnd->greaterThan($effectiveEnd) ? $effectiveEnd->copy() : $leaveEnd->copy();
            while ($cursor->lessThanOrEqualTo($clampedEnd)) {
                $leaveDates->put($cursor->toDateString(), true);
                $cursor->addDay();
            }
        }

        $existingDates = Attendance::where('user_id', $user->id)
            ->whereDate('tanggal', '>=', $start)
            ->whereDate('tanggal', '<=', $end)
            ->pluck('tanggal')
            ->map(fn ($date) => Carbon::parse($date)->toDateString())
            ->flip();

        $cursor = $rangeStart->copy();
        while ($cursor->lessThanOrEqualTo($effectiveEnd)) {
            $date = $cursor->toDateString();

            if (
                ! $cursor->isWeekend()
                && ! $holidayDates->has($date)
                && ! $leaveDates->has($date)
                && ! $existingDates->has($date)
            ) {
                // `$existingDates` was built with whereDate() so it matches
                // stored dates consistently; avoid an exact string lookup here.
                Attendance::create([
                    'user_id' => $user->id,
                    'tanggal' => $date,
                    'status_hadir' => 'absent',
                    'menit_telat' => 0,
                    'menit_pulang_cepat' => 0,
                    'face_verified' => false,
                ]);
            }

            $cursor->addDay();
        }
    }

    private function getWorkingDaysInPeriod(Carbon $startDate, Carbon $endDate): int
    {
        $holidayDates = Holiday::whereDate('tanggal', '>=', $startDate->toDateString())
            ->whereDate('tanggal', '<=', $endDate->toDateString())
            ->pluck('tanggal')
            ->map(fn ($date) => Carbon::parse($date)->toDateString())
            ->flip();

        $days = 0;
        $current = $startDate->copy();
        while ($current->lte($endDate)) {
            if (! $current->isWeekend() && ! $holidayDates->has($current->toDateString())) {
                $days++;
            }
            $current->addDay();
        }
        return $days;
    }

    private function getPresentDays(User $user, Carbon $startDate, Carbon $endDate): int
    {
        return Attendance::where('user_id', $user->id)
            ->whereDate('tanggal', '>=', $startDate->toDateString())
            ->whereDate('tanggal', '<=', $endDate->toDateString())
            ->whereIn('status_hadir', ['present', 'late'])
            ->count();
    }

    private function getAbsentDays(User $user, Carbon $startDate, Carbon $endDate): int
    {
        $today = today()->startOfDay();
        $holidayDates = Holiday::whereDate('tanggal', '>=', $startDate->toDateString())
            ->whereDate('tanggal', '<=', $endDate->toDateString())
            ->pluck('tanggal')
            ->map(fn ($date) => Carbon::parse($date)->toDateString())
            ->flip();

        $joinDate = $user->tanggal_masuk ? Carbon::parse($user->tanggal_masuk)->startOfDay() : null;

        return Attendance::where('user_id', $user->id)
            ->whereDate('tanggal', '>=', $startDate->toDateString())
            ->whereDate('tanggal', '<=', $endDate->toDateString())
            ->where('status_hadir', 'absent')
            ->get()
            ->filter(function ($attendance) use ($today, $holidayDates, $joinDate) {
                $date = $attendance->tanggal->copy()->startOfDay();

                if ($date->greaterThan($today) || $date->isWeekend() || $holidayDates->has($date->toDateString())) {
                    return false;
                }

                if ($joinDate && $date->lessThan($joinDate)) {
                    return false;
                }

                return true;
            })
            ->count();
    }

    private function getWorkMinutes(User $user, Carbon $startDate, Carbon $endDate): int
    {
        return (int) Attendance::where('user_id', $user->id)
            ->whereDate('tanggal', '>=', $startDate->toDateString())
            ->whereDate('tanggal', '<=', $endDate->toDateString())
            ->whereNotNull('jam_kerja')
            ->get()
            ->sum(function ($attendance) {
                if (! $attendance->jam_kerja) {
                    return 0;
                }
                return $attendance->jam_kerja->hour * 60 + $attendance->jam_kerja->minute;
            });
    }
}
