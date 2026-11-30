<?php

use Database\Seeders\IssueMasterSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        foreach (['Issue Category Master' => 'issue-categories', 'Issue Subcategory Master' => 'issue-subcategories',
            'Employee Incidents' => 'employee-incidents'] as $group => $prefix) {
            foreach ($prefix === 'employee-incidents' ? ['view', 'create', 'edit', 'delete', 'export'] : ['view', 'create', 'edit', 'delete', 'export', 'status'] as $action) {
                DB::table('permissions')->updateOrInsert(['name' => $prefix.'.'.$action, 'guard_name' => 'web'],
                    ['group_name' => $group, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
        foreach (['Issue Category Module' => 'ISC', 'Issue Subcategory Module' => 'ISS'] as $module => $prefix) {
            DB::table('prefixes')->updateOrInsert(['module' => $module],
                ['prefix' => $prefix, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        }
        (new IssueMasterSeeder)->run();
        $adminIds = DB::table('roles')->where('name', 'Super Admin')->where('guard_name', 'web')->pluck('id');
        $permissionIds = DB::table('permissions')->whereIn('name', collect(['issue-categories', 'issue-subcategories', 'employee-incidents'])
            ->flatMap(fn ($prefix) => collect($prefix === 'employee-incidents' ? ['view', 'create', 'edit', 'delete', 'export'] : ['view', 'create', 'edit', 'delete', 'export', 'status'])->map(fn ($action) => $prefix.'.'.$action))->all())->pluck('id');
        foreach ($adminIds as $roleId) {
            foreach ($permissionIds as $permissionId) {
                DB::table('role_has_permissions')->updateOrInsert(['permission_id' => $permissionId, 'role_id' => $roleId]);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $names = collect(['issue-categories', 'issue-subcategories', 'employee-incidents'])
            ->flatMap(fn ($prefix) => collect($prefix === 'employee-incidents' ? ['view', 'create', 'edit', 'delete', 'export'] : ['view', 'create', 'edit', 'delete', 'export', 'status'])->map(fn ($action) => $prefix.'.'.$action))->all();
        $ids = DB::table('permissions')->whereIn('name', $names)->pluck('id');
        DB::table('role_has_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('model_has_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
        DB::table('prefixes')->whereIn('module', ['Issue Category Module', 'Issue Subcategory Module'])->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
