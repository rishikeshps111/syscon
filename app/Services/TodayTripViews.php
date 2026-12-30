<?php

namespace App\Services;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

class TodayTripViews
{
    public function delayedCutoff(CarbonInterface $now): ?string
    {
        $cutoff = $now->copy()->subHours(2);

        return $cutoff->toDateString() === $now->toDateString()
            ? $cutoff->format('H:i:s')
            : null;
    }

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
            $cutoff = $this->delayedCutoff($now);
            $query->whereNotIn('status', ['verification_completed', 'cancelled'])
                ->whereNull('actual_start_time')
                ->whereNotNull('departure_time');

            if ($cutoff === null) {
                return $query->whereRaw('1 = 0');
            }

            $query->where('departure_time', '<', $cutoff);
        }

        return $query;
    }
}
