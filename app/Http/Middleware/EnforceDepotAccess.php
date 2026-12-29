<?php

namespace App\Http\Middleware;

use App\Models\DepotAssignment;
use App\Models\Roster;
use App\Models\User;
use App\Support\DepotAccess;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class EnforceDepotAccess
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if (! $user || $user->hasRole('Super Admin')) {
            return $next($request);
        }
        $access = app(DepotAccess::class);
        $this->checkDepotInputs($request->all(), $user, $access);
        foreach ($request->route()?->parameters() ?? [] as $parameter) {
            if ($parameter instanceof User && $parameter->id !== $user->id) {
                $ownerDepots = $access->ids($parameter) ?? [];
                abort_unless((bool) array_intersect($access->ids($user) ?? [], $ownerDepots), 404);
            } elseif ($parameter instanceof DepotAssignment) {
                abort_unless($access->allows($user, $parameter->depot_id), 404);
            } elseif ($parameter instanceof Roster) {
                abort_unless($access->allows($user, $parameter->depot_id), 404);
            }
        }
        if ($request->routeIs('driver-management.status', 'staff-management.status',
            'controller-management.status', 'supervisor-management.status', 'housekeeping-management.status')
            && $request->filled('id')) {
            $subject = User::find((int) $request->input('id'));
            if ($subject) {
                $ownerDepots = $access->ids($subject) ?? [];
                abort_unless((bool) array_intersect($access->ids($user) ?? [], $ownerDepots), 404);
            }
        }
        if ($request->routeIs('rosters.status', 'rosters.attendance') && $request->filled('id')) {
            $roster = Roster::find((int) $request->input('id'));
            if ($roster) {
                abort_unless($access->allows($user, $roster->depot_id), 404);
            }
        }
        return $next($request);
    }

    private function checkDepotInputs(array $input, User $user, DepotAccess $access): void
    {
        foreach ($input as $key => $value) {
            if (in_array($key, ['depot_id', 'from_depot_id', 'to_depot_id'], true) && $value !== null && $value !== '') {
                abort_unless($access->allows($user, (int) $value), 403);
            } elseif (in_array($key, ['depot_ids', 'additional_depot_ids'], true) && is_array($value)) {
                foreach ($value as $id) {
                    abort_unless($access->allows($user, (int) $id), 403);
                }
            } elseif ($key === 'user_ids' && is_array($value)) {
                foreach ($value as $id) {
                    $subject = User::find((int) $id);
                    if ($subject) {
                        abort_unless((bool) array_intersect($access->ids($user) ?? [], $access->ids($subject) ?? []), 403);
                    }
                }
            } elseif ($key === 'user_id' && $value !== null && $value !== '' && ! is_array($value)) {
                $subject = User::find((int) $value);
                if ($subject && (int) $subject->id !== (int) $user->id) {
                    abort_unless((bool) array_intersect($access->ids($user) ?? [], $access->ids($subject) ?? []), 404);
                }
            } elseif (in_array($key, ['driver_profile_id', 'vehicle_id', 'trip_id', 'roster_id'], true)
                && $value !== null && $value !== '' && ! is_array($value)) {
                [$table, $field] = match ($key) {
                    'driver_profile_id' => ['driver_profiles', 'depot_id'],
                    'vehicle_id' => ['vehicles', 'depot_id'],
                    'trip_id' => ['trips', 'depot_id'],
                    'roster_id' => ['rosters', 'depot_id'],
                };
                if (Schema::hasTable($table)) {
                    $depotId = DB::table($table)->where('id', (int) $value)->value($field);
                    if ($depotId !== null) {
                        abort_unless($access->allows($user, (int) $depotId), 404);
                    }
                }
            } elseif (is_array($value)) {
                $this->checkDepotInputs($value, $user, $access);
            }
        }
    }
}
