<?php

namespace App\Models\Concerns;

use App\Support\DepotAccess;
use Illuminate\Database\Eloquent\Builder;

trait ScopedThroughTrip
{
    protected static function bootScopedThroughTrip(): void
    {
        static::addGlobalScope('depot_access', function (Builder $query): void {
            if (! app()->bound('request') || ! request()->user()) {
                return;
            }
            $ids = app(DepotAccess::class)->ids(request()->user());
            if ($ids !== null) {
                $query->whereHas($query->getModel()->depotTripRelation(),
                    fn (Builder $trip) => $trip->whereIn('trips.depot_id', $ids));
            }
        });
    }
}
