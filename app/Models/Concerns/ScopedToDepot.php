<?php

namespace App\Models\Concerns;

use App\Support\DepotAccess;
use Illuminate\Database\Eloquent\Builder;

trait ScopedToDepot
{
    protected static function bootScopedToDepot(): void
    {
        static::addGlobalScope('depot_access', function (Builder $query): void {
            if (! app()->bound('request') || ! request()->user()) {
                return;
            }
            $ids = app(DepotAccess::class)->ids(request()->user());
            if ($ids !== null) {
                $column = $query->getModel()->getTable() === 'depots' ? 'id' : 'depot_id';
                $query->whereIn($query->getModel()->qualifyColumn($column), $ids);
            }
        });
    }
}
