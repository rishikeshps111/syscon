<?php

namespace App\Services;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

class TodayTripViews
{
    public function apply(Builder $query, ?string $view, CarbonInterface $now): Builder
    {
        $today = $now->toDateString();

        if ($view === 'yesterday_pending') {
            return $query
                ->whereHas('sheet', fn (Builder $sheet) => $sheet->whereDate('date', $now->copy()->subDay()->toDateString()))
                ->whereNotIn('status', ['verification_completed', 'cancelled']);
        }

        $query->whereHas('sheet', fn (Builder $sheet) => $sheet->whereDate('date', $today));

        if ($view === 'delayed') {
            $cutoff = $now->copy()->subHours(2);
            $query->whereNotIn('status', ['verification_completed', 'cancelled'])
                ->whereNull('actual_start_time')
                ->whereNotNull('departure_time');

            if ($cutoff->toDateString() !== $today) {
                return $query->whereRaw('1 = 0');
            }

            $query->where('departure_time', '<', $cutoff->format('H:i:s'));
        }

        return $query;
    }
}
