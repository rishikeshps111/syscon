<?php

namespace App\Models\Concerns;

use App\Support\DepotAccess;
use Illuminate\Database\Eloquent\Builder;

trait ScopedThroughPerson
{
    protected static function bootScopedThroughPerson(): void
    {
        static::addGlobalScope('depot_access', function (Builder $query): void {
            if (! app()->bound('request') || ! request()->user()) {
                return;
            }
            if (app(DepotAccess::class)->ids(request()->user()) !== null) {
                $query->whereHas($query->getModel()->depotPersonRelation());
            }
        });
    }
}
