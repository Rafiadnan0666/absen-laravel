<?php

namespace App\Http\Controllers\Employee;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\AttendanceLog;
use App\Models\Holiday;
use App\Models\Location;
use App\Models\SalaryRule;
use App\Models\UserShift;
use App\Services\ShiftScheduleService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class AttendanceController extends Controller
{
    public function __construct(
        private readonly ShiftScheduleService $shifts
    ) {}

    public function index(Request $request)
    {
        $query = Attendance::where('user_id', auth()->id());

        if ($request->filled('date_from')) {
            $query->whereDate('tanggal', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('tanggal', '<=', $request->date_to);
        }
        if ($request->filled('status')) {
            $query->where('status_hadir', $request->status);
        }
        if ($request->filled('month')) {
            $query->whereMonth('tanggal', $request->month);
        }

        $attendances = $query->latest('tanggal')->paginate(15)->withQueryString();

        return view('employee.attendances.index', compact('attendances'));
    }

    public function create()
    {
        $todayAttendance = Attendance::where('user_id', auth()->id())
            ->whereDate('tanggal', today())
            ->first();

        if (! $todayAttendance) {
            // Show an open overnight attendance from yesterday so it can be checked out.
            $todayAttendance = Attendance::where('user_id', auth()->id())
                ->whereDate('tanggal', today()->subDay())
                ->whereNull('check_out')
                ->latest('tanggal')
                ->first();
        }

        $userShift = UserShift::where('user_id', auth()->id())
            ->whereDate('tanggal_shift', today())
            ->with('shift')
            ->first();

        $locations = Location::all();

        $upcomingHolidays = Holiday::where('tanggal', '>=', today())
            ->orderBy('tanggal')
            ->take(5)
            ->get();

        $stats = $this->getMonthlyStats();

        return view('employee.attendances.create', compact(
            'todayAttendance', 'userShift', 'locations',
            'upcomingHolidays', 'stats'
        ));
    }

    private function haversineDistance($lat1, $lng1, $lat2, $lng2)
    {
        $earthRadius = 6371000;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) * sin($dLat / 2) +
             cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
             sin($dLng / 2) * sin($dLng / 2);
        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
        return $earthRadius * $c;
    }

    public function getLocationData(Location $location)
    {
        return response()->json([
            'id' => $location->id,
            'nama_lokasi' => $location->nama_lokasi,
            'latitude' => (float) $location->latitude,
            'longitude' => (float) $location->longitude,
            'radius_meter' => $location->radius_meter,
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'location_id' => 'required|exists:locations,id',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
        ]);

        $location = Location::findOrFail($request->location_id);
        $distance = $this->haversineDistance(
            $request->latitude, $request->longitude,
            $location->latitude, $location->longitude
        );

        if ($distance > $location->radius_meter) {
            return redirect()->route('employee.attendances.create')
                ->with('error', 'You are outside the allowed radius for '.$location->nama_lokasi.
                    ' (Distance: '.round($distance).'m / Limit: '.$location->radius_meter.'m)');
        }

        $now = Carbon::now();
        $userShift = $this->shifts->shiftForCheckIn(auth()->id(), $now);
        $attendanceDate = $userShift?->tanggal_shift?->copy()->startOfDay() ?? today();

        $existing = Attendance::where('user_id', auth()->id())
            ->whereDate('tanggal', $attendanceDate)
            ->first();

        if ($existing) {
            return redirect()->route('employee.attendances.create')
                ->with('error', 'Already checked in for this shift/day.');
        }

        $status = 'present';
        $menitTelat = 0;

        if ($userShift && $userShift->shift) {
            [$shiftStart] = $this->shifts->times($userShift->shift, $userShift->tanggal_shift);
            $tolerance = (int) ($userShift->shift->toleransi_telat_menit ?? 0);
            $graceEnd = $shiftStart->copy()->addMinutes($tolerance);

            if ($now->greaterThan($graceEnd)) {
                $status = 'late';
                $menitTelat = (int) round($shiftStart->diffInMinutes($now));
            }
        }

        Attendance::create([
            'user_id' => auth()->id(),
            'tanggal' => $attendanceDate->toDateString(),
            'check_in' => $now->format('H:i:s'),
            'status_hadir' => $status,
            'menit_telat' => $menitTelat,
            'location_id' => $request->location_id,
            'face_verified' => false,
        ]);

        AttendanceLog::create([
            'user_id' => auth()->id(),
            'tipe_log' => 'check_in',
            'waktu_log' => $now,
            'latitude' => $request->latitude,
            'longitude' => $request->longitude,
            'jarak_meter' => round($distance),
            'device' => 'web',
        ]);

        $this->forgetMonthlyStatsCache();

        $distanceMsg = round($distance).'m from office';

        return redirect()->route('employee.attendances.create')
            ->with('success', "Check-in successful! ({$distanceMsg})");
    }

    public function checkout(Request $request)
    {
        $request->validate([
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
        ]);

        $attendance = Attendance::where('user_id', auth()->id())
            ->whereDate('tanggal', today())
            ->whereNull('check_out')
            ->first();

        if (! $attendance) {
            $attendance = Attendance::where('user_id', auth()->id())
                ->whereDate('tanggal', today()->subDay())
                ->whereNull('check_out')
                ->first();
        }

        if (! $attendance) {
            return redirect()->route('employee.attendances.create')
                ->with('error', 'No check-in record found for today.');
        }

        if ($attendance->location_id) {
            $location = Location::find($attendance->location_id);
            if ($location) {
                $distance = $this->haversineDistance(
                    $request->latitude, $request->longitude,
                    $location->latitude, $location->longitude
                );
                if ($distance > $location->radius_meter) {
                    return redirect()->route('employee.attendances.create')
                        ->with('error', 'You must be at '.$location->nama_lokasi.
                            ' to check out (Distance: '.round($distance).'m / Limit: '.$location->radius_meter.'m)');
                }
            }
        }

        $now = Carbon::now();
        $attendanceDate = $attendance->tanggal->copy()->startOfDay();
        $userShift = $this->shifts->shiftForDate(auth()->id(), $attendanceDate);

        $menitPulangCepat = 0;
        $jamLembur = null;

        if ($userShift && $userShift->shift) {
            [, $shiftEnd] = $this->shifts->times($userShift->shift, $attendanceDate);

            if ($now->lessThan($shiftEnd)) {
                $menitPulangCepat = (int) round($now->diffInMinutes($shiftEnd));
            } elseif ($now->greaterThan($shiftEnd)) {
                $overtimeMinutes = (int) round($shiftEnd->diffInMinutes($now));
                if ($overtimeMinutes > 0) {
                    $jamLembur = sprintf(
                        '%02d:%02d:%02d',
                        intdiv($overtimeMinutes, 60),
                        $overtimeMinutes % 60,
                        0
                    );
                }
            }
        }

        $checkIn = Carbon::parse(
            $attendanceDate->format('Y-m-d').' '.$attendance->check_in->format('H:i:s')
        );
        $totalSeconds = max(0, (int) round($checkIn->diffInSeconds($now)));
        $hours = intdiv($totalSeconds, 3600);
        $minutes = intdiv($totalSeconds % 3600, 60);
        $seconds = $totalSeconds % 60;
        $jamKerja = sprintf('%02d:%02d:%02d', $hours, $minutes, $seconds);

        $latePenalty = 0;
        if ($attendance->menit_telat > 0) {
            $salaryRule = SalaryRule::where('tipe_gaji', auth()->user()->tipe_gaji)->first();
            if ($salaryRule && $salaryRule->penalti_telat_per_menit > 0) {
                $latePenalty = $attendance->menit_telat * $salaryRule->penalti_telat_per_menit;
            }
        }

        $attendance->update([
            'check_out' => $now->format('H:i:s'),
            'jam_kerja' => $jamKerja,
            'jam_lembur' => $jamLembur,
            'menit_pulang_cepat' => $menitPulangCepat,
        ]);

        AttendanceLog::create([
            'user_id' => auth()->id(),
            'tipe_log' => 'check_out',
            'waktu_log' => $now,
            'latitude' => $request->latitude,
            'longitude' => $request->longitude,
            'device' => 'web',
        ]);

        $this->forgetMonthlyStatsCache();

        $overtimeMsg = $jamLembur ? " Overtime: {$jamLembur}" : '';
        $penaltyMsg = $latePenalty > 0 ? ' Late penalty: Rp '.number_format($latePenalty, 0, ',', '.') : '';

        return redirect()->route('employee.attendances.create')
            ->with('success', "Check-out successful! Work hours: {$jamKerja}{$overtimeMsg}{$penaltyMsg}");
    }

    public function logs()
    {
        $logs = AttendanceLog::where('user_id', auth()->id())
            ->latest('waktu_log')
            ->paginate(20);

        return view('employee.attendances.logs', compact('logs'));
    }

    private function forgetMonthlyStatsCache(): void
    {
        $userId = auth()->id();
        $now = Carbon::now();

        Cache::forget('monthly_stats_'.$userId.'_'.$now->format('Y_m'));
        Cache::forget('monthly_stats_'.$userId.'_'.$now->copy()->subDay()->format('Y_m'));
    }

    private function getMonthlyStats()
    {
        $userId = auth()->id();
        $now = Carbon::now();

        $cacheKey = 'monthly_stats_'.$userId.'_'.$now->format('Y_m');

        return Cache::remember($cacheKey, 600, function () use ($userId, $now) {
            $attendances = Attendance::where('user_id', $userId)
                ->whereMonth('tanggal', $now->month)
                ->whereYear('tanggal', $now->year)
                ->with('user')
                ->get();

            $totalDays = $attendances->count();
            $presentDays = $attendances->whereIn('status_hadir', ['present', 'late'])->count();
            $lateDays = $attendances->where('status_hadir', 'late')->count();
            $absentDays = $attendances->where('status_hadir', 'absent')->count();

            $totalWorkMinutes = $attendances->whereNotNull('jam_kerja')->sum(function ($a) {
                if (! $a->jam_kerja) {
                    return 0;
                }
                return $a->jam_kerja->hour * 60 + $a->jam_kerja->minute;
            });

            $totalOvertimeMinutes = $attendances->whereNotNull('jam_lembur')->sum(function ($a) {
                if (! $a->jam_lembur) {
                    return 0;
                }
                return $a->jam_lembur->hour * 60 + $a->jam_lembur->minute;
            });

            $weeklyData = [];
            for ($i = 6; $i >= 0; $i--) {
                $day = $now->copy()->subDays($i);
                $dayAttendance = $attendances->first(
                    fn ($attendance) => $attendance->tanggal->toDateString() === $day->toDateString()
                );
                $jamKerja = $dayAttendance ? $dayAttendance->jam_kerja : null;

                $weeklyData[] = [
                    'date' => $day->format('D'),
                    'status' => $dayAttendance ? $dayAttendance->status_hadir : 'none',
                    'hours' => $jamKerja ? $jamKerja->format('H:i') : '-',
                    'hours_numeric' => $jamKerja ? round($jamKerja->hour + $jamKerja->minute / 60, 1) : 0,
                ];
            }

            return [
                'total_days' => $totalDays,
                'present_days' => $presentDays,
                'late_days' => $lateDays,
                'absent_days' => $absentDays,
                'attendance_rate' => $totalDays > 0 ? round(($presentDays / $totalDays) * 100) : 0,
                'total_work_hours' => $totalWorkMinutes > 0 ? floor($totalWorkMinutes / 60).'h '.($totalWorkMinutes % 60).'m' : '0h 0m',
                'total_overtime' => $totalOvertimeMinutes > 0 ? floor($totalOvertimeMinutes / 60).'h '.($totalOvertimeMinutes % 60).'m' : '0h 0m',
                'weekly' => $weeklyData,
            ];
        });
    }
}
