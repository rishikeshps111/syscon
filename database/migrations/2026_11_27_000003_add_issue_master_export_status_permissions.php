<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['Issue Category Master' => 'issue-categories', 'Issue Subcategory Master' => 'issue-subcategories'] as $group => $prefix) {
            foreach (['export', 'status'] as $action) {
                DB::table('permissions')->updateOrInsert(['name' => $prefix.'.'.$action, 'guard_name' => 'web'],
                    ['group_name' => $group, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        $roleIds = DB::table('roles')->where('name', 'Super Admin')->where('guard_name', 'web')->pluck('id');
        $permissionIds = DB::table('permissions')->whereIn('name', [
            'issue-categories.export', 'issue-categories.status',
            'issue-subcategories.export', 'issue-subcategories.status',
        ])->pluck('id');
        foreach ($roleIds as $roleId) {
            foreach ($permissionIds as $permissionId) {
                DB::table('role_has_permissions')->updateOrInsert(['permission_id' => $permissionId, 'role_id' => $roleId]);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $ids = DB::table('permissions')->whereIn('name', [
            'issue-categories.export', 'issue-categories.status',
            'issue-subcategories.export', 'issue-subcategories.status',
        ])->pluck('id');
        DB::table('role_has_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('model_has_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
