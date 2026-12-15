<?php

namespace App\Support;

use App\Models\TripSheetEntry;
use App\Models\TripSheetEntryDor;
use Carbon\Carbon;

class DorReportValues
{
    public static function for(TripSheetEntryDor $dor, ?TripSheetEntry $entry = null): array
    {
        $entry ??= $dor->tripSheetEntry;
        $trip = $entry?->sheet?->trip;
        $schedule = $entry?->schedule_km !== null
            ? (float) $entry->schedule_km
            : ($trip?->schedule_km !== null
                ? round((float) $trip->schedule_km / max(1, (int) $trip->rounds_per_trip), 2)
                : ($dor->schedule_km !== null ? (float) $dor->schedule_km : null));
        $odo = $dor->odometer_diff_km !== null
            ? (float) $dor->odometer_diff_km
            : ($dor->odometer_start_reading !== null && $dor->odometer_end_reading !== null
                ? max(0, (float) $dor->odometer_end_reading - (float) $dor->odometer_start_reading)
                : null);
        $loss = max(0, (float) ($dor->route_km_loss ?? 0));
        $actual = $schedule === null && $odo === null ? null
            : max(0, min($schedule ?? $odo, $odo ?? $schedule) - $loss);

        return [
            'shift' => $dor->shift ?: ($entry?->side ? ucfirst((string) $entry->side) : 'Morning'),
            'schedule_start_time' => self::time($dor->schedule_start_time ?: $entry?->departure_time),
            'schedule_end_time' => self::time($dor->schedule_end_time ?: $entry?->arrival_time),
            'actual_start_time' => self::time($dor->actual_start_time ?: $entry?->actual_start_time),
            'actual_end_time' => self::time($dor->actual_end_time ?: $entry?->actual_reach_time),
            'route_completion_time' => self::time($dor->route_completion_time ?: ($entry?->actual_reach_time ?: $entry?->arrival_time)),
            'start_punc' => self::startPunch($dor, $entry),
            'schedule_km' => $schedule,
            'route_km_loss' => $dor->route_km_loss,
            'actual_route_km' => $actual,
            'odometer_start_reading' => self::whole($dor->odometer_start_reading),
            'odometer_end_reading' => self::whole($dor->odometer_end_reading),
            'odometer_diff_km' => $odo,
            'difference' => $actual !== null && $odo !== null ? round($actual - $odo, 2) : null,
            'model_9m_12m' => '12M',
        ];
    }

    private static function time(?string $value): ?string
    {
        return $value ? substr($value, 0, 5) : null;
    }

    private static function whole(mixed $value): ?int
    {
        return $value === null || $value === '' ? null : (int) round((float) $value);
    }

    private static function startPunch(TripSheetEntryDor $dor, ?TripSheetEntry $entry): ?int
    {
        $scheduled = self::time($dor->schedule_start_time ?: $entry?->departure_time);
        $actual = self::time($dor->actual_start_time ?: $entry?->actual_start_time);
        if ($scheduled && $actual) {
            try {
                $start = Carbon::createFromFormat('!H:i', $scheduled);
                $end = Carbon::createFromFormat('!H:i', $actual);
                $minutes = (int) $start->diffInMinutes($end, false);
                return $minutes < -720 ? $minutes + 1440 : ($minutes > 720 ? $minutes - 1440 : $minutes);
            } catch (\Throwable) {
                // Fall back to the saved start punch below.
            }
        }

        $value = trim((string) $dor->start_punc);
        if (preg_match('/^(\d+)\s*min(?:s|utes)?\s*early$/i', $value, $matches)) return -(int) $matches[1];
        if (preg_match('/^([+-]?\d+)/', $value, $matches)) return (int) $matches[1];
        return null;
    }
}
