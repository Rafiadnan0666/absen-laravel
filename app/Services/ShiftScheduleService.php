<?php

namespace App\Services;

use App\Models\Shift;
use App\Models\UserShift;
use Carbon\Carbon;

class ShiftScheduleService
{
    /**
     * Resolve the shift assignment that applies to a check-in at the given moment.
     * Today's assignment wins when it covers the current time; otherwise an
     * overnight shift assigned yesterday that is still running is used.
     */
    public function shiftForCheckIn(int $userId, Carbon $now): ?UserShift
    {
        $now = $now->copy();
        $today = $now->toDateString();
        $yesterday = $now->copy()->subDay()->toDateString();

        $assignments = UserShift::where('user_id', $userId)
            ->whereDate('tanggal_shift', '>=', $yesterday)
            ->whereDate('tanggal_shift', '<=', $today)
            ->with('shift')
            ->get();

        $todays = $assignments->first(
            fn (UserShift $assignment) => $assignment->tanggal_shift->toDateString() === $today
        );
        $yesterdays = $assignments->first(
            fn (UserShift $assignment) => $assignment->tanggal_shift->toDateString() === $yesterday
        );

        foreach ([$todays, $yesterdays] as $assignment) {
            if (! $assignment || ! $assignment->shift) {
                continue;
            }

            [$start, $end] = $this->times($assignment->shift, $assignment->tanggal_shift);
            if ($now->between($start, $end)) {
                return $assignment;
            }
        }

        return $todays;
    }

    public function shiftForDate(int $userId, Carbon $date): ?UserShift
    {
        return UserShift::where('user_id', $userId)
            ->whereDate('tanggal_shift', $date->toDateString())
            ->with('shift')
            ->first();
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    public function times(Shift $shift, Carbon $date): array
    {
        $day = $date->format('Y-m-d');
        $start = Carbon::parse($day.' '.$shift->jam_masuk);
        $end = Carbon::parse($day.' '.$shift->jam_pulang);

        if ($end->lessThanOrEqualTo($start)) {
            $end->addDay();
        }

        return [$start, $end];
    }
}
