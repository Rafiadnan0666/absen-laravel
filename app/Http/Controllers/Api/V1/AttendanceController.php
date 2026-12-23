<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\AttendanceLog;
use App\Models\Location;
use App\Models\SalaryRule;
use App\Services\ShiftScheduleService;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;

class AttendanceController extends Controller
{
    public function __construct(
        private readonly ShiftScheduleService $shifts
    ) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $query = Attendance::query();

        if ($request->routeIs('api.admin.*')) {
            if (! $user->role?->hasPermission('attendances', 'view')) {
                abort(403);
            }

            $query->with('user', 'location');

            if ($request->filled('user_id')) {
                $query->where('user_id', $request->user_id);
            }
        } else {
            $query->where('user_id', $user->id);
        }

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

        return response()->json($attendances);
    }

    public function store(Request $request)
    {
        $user = $request->user();

        if (! $user->role?->hasPermission('attendances', 'create')) {
            abort(403);
        }

        $timeRule = ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/'];

        $validated = $request->validate([
            'user_id' => 'required|exists:users,id',
            'tanggal' => 'required|date',
            'check_in' => $timeRule,
            'check_out' => $timeRule,
            'status_hadir' => 'required|in:present,late,absent',
            'jam_kerja' => $timeRule,
            'jam_lembur' => $timeRule,
            'menit_telat' => 'nullable|integer|min:0',
            'menit_pulang_cepat' => 'nullable|integer|min:0',
            'location_id' => 'nullable|exists:locations,id',
            'face_verified' => 'nullable|boolean',
        ]);

        $validated['face_verified'] = (bool) ($validated['face_verified'] ?? false);

        try {
            $attendance = Attendance::create($validated);
        } catch (UniqueConstraintViolationException) {
            return response()->json([
                'message' => 'Attendance already exists for this employee and date',
            ], 409);
        }

        return response()->json([
            'message' => 'Attendance created',
            'attendance' => $attendance->load('user', 'location'),
        ], 201);
    }

    public function checkIn(Request $request)
    {
        $request->validate([
            'location_id' => 'required|exists:locations,id',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
        ]);

        $user = $request->user();
        $location = Location::findOrFail($request->location_id);

        $distance = $this->haversineDistance(
            $request->latitude, $request->longitude,
            $location->latitude, $location->longitude
        );

        if ($distance > $location->radius_meter) {
            return response()->json([
                'message' => 'You are outside the allowed radius for '.$location->nama_lokasi.
                    ' (Distance: '.round($distance).'m / Limit: '.$location->radius_meter.'m)'
            ], 422);
        }

        $now = Carbon::now();
        $userShift = $this->shifts->shiftForCheckIn($user->id, $now);
        $attendanceDate = $userShift?->tanggal_shift?->copy()->startOfDay() ?? today();

        $existing = Attendance::where('user_id', $user->id)
            ->whereDate('tanggal', $attendanceDate)
            ->first();

        if ($existing) {
            return response()->json([
                'message' => 'Already checked in for this shift/day',
                'attendance' => $existing
            ], 409);
        }

        $status = 'present';
        $menitTelat = 0;

        if ($userShift && $userShift->shift) {
            $shift = $userShift->shift;
            [$shiftStart] = $this->shifts->times($shift, $userShift->tanggal_shift);
            $tolerance = (int) ($shift->toleransi_telat_menit ?? 0);
            $graceEnd = $shiftStart->copy()->addMinutes($tolerance);

            if ($now->greaterThan($graceEnd)) {
                $status = 'late';
                $menitTelat = (int) round($shiftStart->diffInMinutes($now));
            }
        }

        $attendance = Attendance::create([
            'user_id' => $user->id,
            'tanggal' => $attendanceDate->toDateString(),
            'check_in' => $now->format('H:i:s'),
            'status_hadir' => $status,
            'menit_telat' => $menitTelat,
            'location_id' => $request->location_id,
            'face_verified' => false,
        ]);

        AttendanceLog::create([
            'user_id' => $user->id,
            'tipe_log' => 'check_in',
            'waktu_log' => $now,
            'latitude' => $request->latitude,
            'longitude' => $request->longitude,
            'jarak_meter' => round($distance),
            'device' => 'mobile',
        ]);

        return response()->json([
            'message' => 'Check-in successful!',
            'attendance' => $attendance,
            'distance' => round($distance).'m from office'
        ], 201);
    }

    public function checkOut(Request $request)
    {
        $request->validate([
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
        ]);

        $user = $request->user();
        $today = today();

        $attendance = Attendance::where('user_id', $user->id)
            ->whereDate('tanggal', $today)
            ->whereNull('check_out')
            ->first();

        if (! $attendance) {
            // Overnight shifts checked in yesterday may be checked out after midnight.
            $attendance = Attendance::where('user_id', $user->id)
                ->whereDate('tanggal', $today->copy()->subDay())
                ->whereNull('check_out')
                ->first();
        }

        if (! $attendance) {
            return response()->json([
                'message' => 'No check-in record found for today.'
            ], 404);
        }

        if ($attendance->location_id) {
            $location = Location::find($attendance->location_id);
            if ($location) {
                $distance = $this->haversineDistance(
                    $request->latitude, $request->longitude,
                    $location->latitude, $location->longitude
                );
                if ($distance > $location->radius_meter) {
                    return response()->json([
                        'message' => 'You must be at '.$location->nama_lokasi.
                            ' to check out (Distance: '.round($distance).'m / Limit: '.$location->radius_meter.'m)'
                    ], 422);
                }
            }
        }

        $now = Carbon::now();
        $attendanceDate = $attendance->tanggal->copy()->startOfDay();
        $userShift = $this->shifts->shiftForDate($user->id, $attendanceDate);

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
            $salaryRule = SalaryRule::where('tipe_gaji', $user->tipe_gaji)->first();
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
            'user_id' => $user->id,
            'tipe_log' => 'check_out',
            'waktu_log' => $now,
            'latitude' => $request->latitude,
            'longitude' => $request->longitude,
            'device' => 'mobile',
        ]);

        return response()->json([
            'message' => 'Check-out successful!',
            'attendance' => $attendance->fresh(),
            'work_hours' => $jamKerja,
            'overtime' => $jamLembur,
            'late_penalty' => $latePenalty > 0 ? $latePenalty : null
        ]);
    }

    public function show(Request $request, Attendance $attendance)
    {
        $user = $request->user();

        if ($request->routeIs('api.employee.*')) {
            if ((int) $user->id !== (int) $attendance->user_id) {
                abort(403);
            }
        } elseif ((int) $user->id !== (int) $attendance->user_id
            && ! $user->role?->hasPermission('attendances', 'view')) {
            abort(403);
        }

        return response()->json($attendance->load('location'));
    }

    public function update(Request $request, Attendance $attendance)
    {
        $user = $request->user();

        if (! $user->role?->hasPermission('attendances', 'update')) {
            abort(403);
        }

        $timeRule = ['sometimes', 'nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/'];

        $validated = $request->validate([
            'user_id' => 'sometimes|exists:users,id',
            'tanggal' => 'sometimes|date',
            'check_in' => $timeRule,
            'check_out' => $timeRule,
            'status_hadir' => 'sometimes|in:present,late,absent',
            'jam_kerja' => $timeRule,
            'jam_lembur' => $timeRule,
            'menit_telat' => 'sometimes|integer|min:0',
            'menit_pulang_cepat' => 'sometimes|integer|min:0',
            'location_id' => 'sometimes|nullable|exists:locations,id',
        ]);

        try {
            $attendance->update($validated);
        } catch (UniqueConstraintViolationException) {
            return response()->json([
                'message' => 'Attendance already exists for this employee and date',
            ], 409);
        }

        return response()->json($attendance->fresh());
    }

    public function destroy(Request $request, Attendance $attendance)
    {
        $user = $request->user();

        if (! $user->role?->hasPermission('attendances', 'delete')) {
            abort(403);
        }

        $attendance->delete();

        return response()->json(['message' => 'Attendance deleted']);
    }

    public function export(Request $request)
    {
        $user = $request->user();

        if (! $user->role?->hasPermission('attendances', 'view')) {
            abort(403);
        }

        $query = Attendance::with('user', 'location');

        if ($request->filled('date_from')) {
            $query->whereDate('tanggal', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('tanggal', '<=', $request->date_to);
        }
        if ($request->filled('user_id')) {
            $query->where('user_id', $request->user_id);
        }
        if ($request->filled('status')) {
            $query->where('status_hadir', $request->status);
        }

        $attendances = $query->latest('tanggal')->get();

        return response()->json($attendances);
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
}
