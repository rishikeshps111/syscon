<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration {
    public function up(): void
    {
        foreach (['notifications' => ['view', 'create', 'publish'],
            'salary-revisions' => ['view', 'create', 'publish']] as $group => $actions) {
            foreach ($actions as $action) {
                $permission = Permission::firstOrCreate(['name' => $group.'.'.$action, 'guard_name' => 'web'],
                    ['group_name' => $group === 'notifications' ? 'Notifications' : 'Salary Revisions']);
                Role::where('name', 'Super Admin')->where('guard_name', 'web')->first()?->givePermissionTo($permission);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::whereIn('name', ['notifications.view', 'notifications.create', 'notifications.publish',
            'salary-revisions.view', 'salary-revisions.create', 'salary-revisions.publish'])->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
