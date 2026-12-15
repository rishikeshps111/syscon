<?php

namespace App\Models\Concerns;

use App\Support\DepotAccess;
use Illuminate\Database\Eloquent\Builder;

trait ScopedThroughEmployee
{
    protected static function bootScopedThroughEmployee(): void
    {
        static::addGlobalScope('depot_access', function (Builder $query): void {
            if (! app()->bound('request') || ! request()->user()) {
                return;
            }
            if (app(DepotAccess::class)->ids(request()->user()) === null) {
                return;
            }
            $owner = $query->getModel()->depotEmployeeRelation();
            $query->whereHas($owner, fn (Builder $users) => app(DepotAccess::class)->scopeUsers($users, request()->user()));
        });
    }
}
