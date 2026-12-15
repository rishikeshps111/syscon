<?php

namespace App\Models\Concerns;

use App\Support\DepotAccess;
use Illuminate\Database\Eloquent\Builder;

trait ScopedThroughOwner
{
    protected static function bootScopedThroughOwner(): void
    {
        static::addGlobalScope('depot_access', function (Builder $query): void {
            if (! app()->bound('request') || ! request()->user()) {
                return;
            }
            if (app(DepotAccess::class)->ids(request()->user()) !== null) {
                $query->whereHas($query->getModel()->depotOwnerRelation());
            }
        });
    }
}
