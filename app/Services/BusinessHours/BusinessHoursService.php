<?php

namespace App\Services\BusinessHours;

use App\Models\BusinessHour;
use App\Models\Setting;
use Carbon\CarbonInterface;

class BusinessHoursService
{
    public function isOpenAt(CarbonInterface $dateTime): bool
    {
        $dateTime = $dateTime->copy()->setTimezone(Setting::businessTimezone());
        $weekday = $dateTime->dayOfWeekIso;
        $bh = BusinessHour::where('weekday', $weekday)->first();

        if (! $bh || ! $bh->is_open) {
            return false;
        }

        if (! $bh->opens_at || ! $bh->closes_at) {
            return false;
        }

        $nowTime = $dateTime->format('H:i:s');
        $opens = $bh->opens_at;
        $closes = $bh->closes_at;

        return $nowTime >= $opens && $nowTime < $closes;
    }

    /** A Friday evening and the following weekend share the same closing time. */
    public function lastClosingAt(CarbonInterface $at): ?CarbonInterface
    {
        $local = $at->copy()->setTimezone(Setting::businessTimezone());
        $hours = BusinessHour::query()->where('is_open', true)
            ->whereNotNull('opens_at')->whereNotNull('closes_at')
            ->whereColumn('opens_at', '<', 'closes_at')
            ->pluck('closes_at', 'weekday');

        for ($offset = 0; $offset <= 7; $offset++) {
            $day = $local->copy()->subDays($offset);
            $time = $hours->get($day->dayOfWeekIso);
            if ($time !== null) {
                $closing = $day->setTimeFromTimeString($time);
                if ($closing->lessThanOrEqualTo($local)) {
                    return $closing;
                }
            }
        }

        return null;
    }

    public function nextBusinessOpeningAfter(CarbonInterface $dateTime): CarbonInterface
    {
        $dateTime = $dateTime->copy()->setTimezone(Setting::businessTimezone());
        $currentWeekday = $dateTime->dayOfWeekIso;
        $currentTime = $dateTime->format('H:i:s');

        for ($offset = 0; $offset < 8; $offset++) {
            $checkDay = ($currentWeekday + $offset) % 7;
            if ($checkDay === 0) {
                $checkDay = 7;
            }

            $bh = BusinessHour::where('weekday', $checkDay)->first();

            if ($bh && $bh->is_open && $bh->opens_at) {
                $nextDate = $dateTime->copy()->addDays($offset)->setTime(
                    (int) substr($bh->opens_at, 0, 2),
                    (int) substr($bh->opens_at, 3, 2),
                    0,
                );

                if ($offset === 0 && $currentTime >= $bh->opens_at) {
                    continue;
                }

                return $nextDate;
            }
        }

        return $dateTime->copy()->addDay()->setTime(9, 0, 0);
    }
}
