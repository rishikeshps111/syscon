<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DepotAccess
{
    public function includesAdditionalStaffDepots(): bool
    {
        return app()->bound('request') && request()->route() !== null
            && ! request()->is('api/*') && Schema::hasTable('staff_additional_depots');
    }

    public function ids(?User $user): ?array
    {
        if (! $user) {
            return null;
        }
        if ($user->hasRole('Super Admin')) {
            return null;
        }

        $profiles = [
            'Driver' => 'driver_profiles', 'Controller' => 'controller_profiles',
            'Supervisor' => 'supervisor_profiles', 'Staff' => 'staff_profiles',
            'Housekeeping' => 'housekeeping_profiles',
        ];
        $ids = [];
        $hasRoles = $user->roles()->exists();
        foreach ($profiles as $role => $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            if ($hasRoles && ! $user->hasRole($role)) {
                continue;
            }
            $profileId = DB::table($table)->where('user_id', $user->id)->value('depot_id');
            if ($profileId) {
                $ids[] = (int) $profileId;
            }
            if ($role === 'Staff' && $this->includesAdditionalStaffDepots()) {
                array_push($ids, ...DB::table('staff_additional_depots')
                    ->where('user_id', $user->id)->pluck('depot_id')->map(fn ($id) => (int) $id)->all());
            }
            if (in_array($role, ['Driver', 'Controller', 'Supervisor'], true) && Schema::hasTable('depot_assignments')) {
                $assigned = DB::table('depot_assignments')
                    ->where('assignable_type', strtolower($role))
                    ->where('assignable_id', $user->id)
                    ->whereDate('from_date', '<=', today())
                    ->whereDate('to_date', '>=', today())
                    ->pluck('depot_id')->map(fn ($id) => (int) $id)->all();
                if ($assigned) {
                    $ids = array_diff($ids, $profileId ? [(int) $profileId] : []);
                    array_push($ids, ...$assigned);
                }
            }
        }

        return array_values(array_unique($ids));
    }

    public function allows(?User $user, ?int $depotId): bool
    {
        $ids = $this->ids($user);
        return $ids === null || ($depotId !== null && in_array($depotId, $ids, true));
    }

    public function scopeUsers(Builder $query, ?User $actor, array $profiles = ['driverProfile', 'staffProfile', 'controllerProfile', 'supervisorProfile', 'housekeepingProfile']): Builder
    {
        $ids = $this->ids($actor);
        if ($ids === null) {
            return $query;
        }
        $tables = [
            'driverProfile' => ['driver_profiles', 'driver'],
            'staffProfile' => ['staff_profiles', 'staff'],
            'controllerProfile' => ['controller_profiles', 'controller'],
            'supervisorProfile' => ['supervisor_profiles', 'supervisor'],
            'housekeepingProfile' => ['housekeeping_profiles', null],
        ];
        return $query->where(function (Builder $users) use ($profiles, $ids, $tables): void {
            foreach ($profiles as $profile) {
                if (! isset($tables[$profile]) || ! Schema::hasTable($tables[$profile][0])) {
                    continue;
                }
                [$table, $type] = $tables[$profile];
                $users->orWhereExists(function ($owned) use ($table, $type, $ids): void {
                    $owned->selectRaw('1')->from($table)->whereColumn($table.'.user_id', 'users.id')
                        ->whereIn($table.'.depot_id', $ids);
                    if ($type && $type !== 'staff' && Schema::hasTable('depot_assignments')) {
                        $owned->whereNotExists(function ($active) use ($type): void {
                            $active->selectRaw('1')->from('depot_assignments')
                                ->whereColumn('depot_assignments.assignable_id', 'users.id')
                                ->where('depot_assignments.assignable_type', $type)
                                ->whereDate('depot_assignments.from_date', '<=', today())
                                ->whereDate('depot_assignments.to_date', '>=', today());
                        });
                    }
                });
                if ($type === 'staff' && $this->includesAdditionalStaffDepots()) {
                    $users->orWhereExists(function ($assigned) use ($ids): void {
                        $assigned->selectRaw('1')->from('staff_additional_depots')
                            ->whereColumn('staff_additional_depots.user_id', 'users.id')
                            ->whereIn('staff_additional_depots.depot_id', $ids);
                    });
                }
                if ($type && $type !== 'staff' && Schema::hasTable('depot_assignments')) {
                    $users->orWhereExists(function ($active) use ($type, $ids): void {
                        $active->selectRaw('1')->from('depot_assignments')
                            ->whereColumn('depot_assignments.assignable_id', 'users.id')
                            ->where('depot_assignments.assignable_type', $type)
                            ->whereDate('depot_assignments.from_date', '<=', today())
                            ->whereDate('depot_assignments.to_date', '>=', today())
                            ->whereIn('depot_assignments.depot_id', $ids);
                    });
                }
            }
        });
    }
}
