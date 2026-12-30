<?php

namespace App\Console\Commands;

use App\Models\TripSheetEntry;
use App\Models\User;
use App\Services\AppPush;
use App\Services\TodayTripViews;
use App\Support\DepotAccess;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

class NotifyDelayedTrips extends Command
{
    protected $signature = 'trips:notify-delayed';

    protected $description = 'Notify departure-depot controllers and supervisors about today\'s unstarted trips delayed by over two hours.';

    public function handle(TodayTripViews $views, DepotAccess $access, AppPush $push): int
    {
        $now = Carbon::now();
        $sent = 0;

        User::query()->role(['Controller', 'Supervisor'])->where('is_active', true)
            ->with('roles')->orderBy('id')->chunkById(100, function ($users) use ($views, $access, $push, $now, &$sent): void {
                foreach ($users as $user) {
                    $depotIds = $access->ids($user);
                    if (! $depotIds) {
                        continue;
                    }

                    $entries = $views->apply(TripSheetEntry::query(), 'delayed', $now)
                        ->whereHas('sheet.trip', fn (Builder $trip) => $trip
                            ->where(fn (Builder $scope) => $scope
                                ->where(fn (Builder $both) => $both->where('trip_side', 'both')->whereIn('depot_id', $depotIds))
                                ->orWhere(fn (Builder $oneWay) => $oneWay->where('trip_side', '!=', 'both')->whereIn('from_depot_id', $depotIds))))
                        ->with('sheet')
                        ->get();

                    foreach ($entries as $entry) {
                        $date = $entry->sheet->date->toDateString();
                        $code = $entry->service_code ?: ($entry->code ?: (string) $entry->id);
                        $push->send($user, 'trip_delayed', 'Trip delayed',
                            "Trip {$code} scheduled at ".substr($entry->departure_time, 0, 5)." has not started.",
                            ['trip_sheet_entry_id' => $entry->id, 'date' => $date, 'view' => 'delayed'],
                            "trip-delayed:{$entry->id}:{$user->id}", 'high');
                        $sent++;
                    }
                }
            });

        $this->info("Delayed trip notifications checked: {$sent} recipient-trip pairs.");

        return self::SUCCESS;
    }
}
