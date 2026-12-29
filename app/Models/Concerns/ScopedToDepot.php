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
                if ($query->getModel()->getTable() === 'staff_profiles' && app(DepotAccess::class)->includesAdditionalStaffDepots()) {
                    $query->where(function (Builder $profiles) use ($ids): void {
                        $profiles->whereIn('staff_profiles.depot_id', $ids)
                            ->orWhereExists(function ($assigned) use ($ids): void {
                                $assigned->selectRaw('1')->from('staff_additional_depots')
                                    ->whereColumn('staff_additional_depots.user_id', 'staff_profiles.user_id')
                                    ->whereIn('staff_additional_depots.depot_id', $ids);
                            });
                    });
                } else {
                    $query->whereIn($query->getModel()->qualifyColumn($column), $ids);
                }
            }
        });
    }
}
