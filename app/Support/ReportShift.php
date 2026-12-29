<?php

namespace App\Support;

use App\Models\TripSheetEntry;
use App\Models\TripSheetEntryDor;

class ReportShift
{
    public static function for(TripSheetEntry $entry, ?TripSheetEntryDor $dor = null): string
    {
        foreach ([$entry->actual_start_time, $dor?->actual_start_time,
            $entry->departure_time, $dor?->schedule_start_time] as $time) {
            if (! is_string($time) || ! preg_match('/^([01]\d|2[0-3]):([0-5]\d)(?::[0-5]\d)?$/', $time, $matches)) {
                continue;
            }

            $minutes = (int) $matches[1] * 60 + (int) $matches[2];

            return match (true) {
                $minutes >= 360 && $minutes < 720 => 'Morning',
                $minutes >= 720 && $minutes < 1020 => 'Afternoon',
                $minutes >= 1020 && $minutes < 1260 => 'Evening',
                default => 'Night',
            };
        }

        return '-';
    }
}
