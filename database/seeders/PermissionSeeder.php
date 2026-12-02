<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class PermissionSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        // Example permissions (you can adjust later)
        $permissions = [
            'Prefix' => [
                'prefixes.create',
                'prefixes.edit',
                'prefixes.delete',
                'prefixes.view',
            ],
            'State' => [
                'states.create',
                'states.edit',
                'states.delete',
                'states.view',
            ],
            'District' => [
                'districts.create',
                'districts.edit',
                'districts.delete',
                'districts.view',
            ],
            'Location' => [
                'locations.create',
                'locations.edit',
                'locations.delete',
                'locations.view',
            ],
            'Service Type' => [
                'service-types.create',
                'service-types.edit',
                'service-types.delete',
                'service-types.view',
            ],
            'Vehicle Classification' => [
                'vehicle-classifications.create',
                'vehicle-classifications.edit',
                'vehicle-classifications.delete',
                'vehicle-classifications.view',
                'vehicle-classifications.export',
                'vehicle-classifications.status',
            ],
            'Trip Nature' => [
                'trip-natures.create',
                'trip-natures.edit',
                'trip-natures.delete',
                'trip-natures.view',
                'trip-natures.export',
                'trip-natures.status',
            ],
            'service-codes' => [
                'service-codes.create',
                'service-codes.edit',
                'service-codes.delete',
                'service-codes.view',
            ],
            'Document Type' => [
                'document-types.create',
                'document-types.edit',
                'document-types.delete',
                'document-types.view',
            ],
            'Complaint Category' => [
                'complaint-categories.create',
                'complaint-categories.edit',
                'complaint-categories.delete',
                'complaint-categories.view',
            ],
            'DOR Account Responsible' => [
                'dor-account-responsibles.create',
                'dor-account-responsibles.edit',
                'dor-account-responsibles.delete',
                'dor-account-responsibles.view',
            ],
            'DOR KM Loss Reasons' => [
                'dor-kilometer-loss-reasons.create',
                'dor-kilometer-loss-reasons.edit',
                'dor-kilometer-loss-reasons.delete',
                'dor-kilometer-loss-reasons.view',
            ],
            'Reason for Driver Change' => [
                'driver-change-reasons.create',
                'driver-change-reasons.edit',
                'driver-change-reasons.delete',
                'driver-change-reasons.view',
                'driver-change-reasons.export',
                'driver-change-reasons.status',
            ],
            'Depot' => [
                'depots.create',
                'depots.edit',
                'depots.delete',
                'depots.view',
            ],
            'Route' => [
                'routes.create',
                'routes.edit',
                'routes.delete',
                'routes.view',
            ],
            'Vehicle Management' => [
                'vehicles.create',
                'vehicles.edit',
                'vehicles.delete',
                'vehicles.view',
            ],
            'Trip' => [
                'trips.create',
                'trips.edit',
                'trips.delete',
                'trips.view',
                'trips.assign',
                'trips.sheet',
            ],
            'Roaster' => [
                'rosters.create',
                'rosters.edit',
                'rosters.delete',
                'rosters.view',
            ],
            'OEM Type' => [
                'oem-types.create',
                'oem-types.edit',
                'oem-types.delete',
                'oem-types.view',
            ],
            'OEM' => [
                'oems.create',
                'oems.edit',
                'oems.delete',
                'oems.view',
            ],
            'Branch Location' => [
                'branch-locations.create',
                'branch-locations.edit',
                'branch-locations.delete',
                'branch-locations.view',
            ],
            'Department' => [
                'departments.create',
                'departments.edit',
                'departments.delete',
                'departments.view',
            ],
            'Level' => [
                'levels.create',
                'levels.edit',
                'levels.delete',
                'levels.view',
            ],
            'Designation' => [
                'designations.create',
                'designations.edit',
                'designations.delete',
                'designations.view',
            ],
            'Salary Components' => [
                'salary-components.create',
                'salary-components.edit',
                'salary-components.delete',
                'salary-components.view',
            ],
            'HR Letter Templates' => [
                'hr-letter-templates.create',
                'hr-letter-templates.edit',
                'hr-letter-templates.delete',
                'hr-letter-templates.view',
            ],
            'HR Letters' => [
                'hr-letters.generate',
                'hr-letters.view',
            ],
            'Salary Processing' => [
                'salary-processing.create',
                'salary-processing.edit',
                'salary-processing.delete',
                'salary-processing.view',
                'salary-processing.approve',
            ],
            'Notifications' => [
                'notifications.view', 'notifications.create', 'notifications.publish',
            ],
            'Salary Revisions' => [
                'salary-revisions.view', 'salary-revisions.create', 'salary-revisions.publish',
            ],
            'Salary Reports' => [
                'salary-reports.view',
            ],
            'PF Files' => [
                'pf-files.view',
            ],
            'Salary Files' => [
                'salary-files.view',
            ],
            'Generate Pay Slip' => [
                'salary-slips.view',
            ],
            'Role Permissions' => [
                'role-permissions.edit',
                'role-permissions.view',
            ],
            'HRMS Document Type' => [
                'hrms-document-types.create',
                'hrms-document-types.edit',
                'hrms-document-types.delete',
                'hrms-document-types.view',
            ],
            'Leave Type' => [
                'leave-types.create',
                'leave-types.edit',
                'leave-types.delete',
                'leave-types.view',
            ],
            'Shift Setting' => [
                'shift-settings.create',
                'shift-settings.edit',
                'shift-settings.delete',
                'shift-settings.view',
            ],
            'Leave Management' => [
                'leaves.create',
                'leaves.edit',
                'leaves.delete',
                'leaves.view',
            ],
            'Attendance Management' => [
                'attendance-management.create',
                'attendance-management.edit',
                'attendance-management.delete',
                'attendance-management.view',
            ],
            'Holiday' => [
                'holidays.create',
                'holidays.edit',
                'holidays.delete',
                'holidays.view',
            ],
            'Staff Management' => [
                'staff-management.create',
                'staff-management.edit',
                'staff-management.delete',
                'staff-management.view',
                'staff-management.view-salary',
            ],
            'Issue Category Master' => [
                'issue-categories.view', 'issue-categories.create', 'issue-categories.edit', 'issue-categories.delete', 'issue-categories.export', 'issue-categories.status',
            ],
            'Issue Subcategory Master' => [
                'issue-subcategories.view', 'issue-subcategories.create', 'issue-subcategories.edit', 'issue-subcategories.delete', 'issue-subcategories.export', 'issue-subcategories.status',
            ],
            'Employee Incidents' => [
                'employee-incidents.view', 'employee-incidents.create', 'employee-incidents.edit', 'employee-incidents.delete', 'employee-incidents.export',
            ],
            'Controller Management' => [
                'controller-management.create',
                'controller-management.edit',
                'controller-management.delete',
                'controller-management.view',
            ],
            'Supervisor Management' => [
                'supervisor-management.create',
                'supervisor-management.edit',
                'supervisor-management.delete',
                'supervisor-management.view',
            ],
            'Driver Management' => [
                'driver-management.create',
                'driver-management.edit',
                'driver-management.delete',
                'driver-management.view',
                'driver-management.view-salary',
            ],
            'Housekeeping Management' => [
                'housekeeping-management.create',
                'housekeeping-management.edit',
                'housekeeping-management.delete',
                'housekeeping-management.view',
            ],
            'Complaints' => [
                'complaints.create',
                'complaints.edit',
                'complaints.delete',
                'complaints.view',
            ],
            'Reports' => [
                'dor-reports.view',
                'trip-entry-reports.view',
                'license-expiry-reports.view',
            ],
            'Settings' => [
                'settings.edit',
                'settings.view',
            ],
            'User Logs' => [
                'user-logs.view',
            ],
            'Activity Logs' => [
                'activity-logs.view',
            ],
        ];

        foreach ($permissions as $group => $perms) {
            foreach ($perms as $perm) {
                Permission::firstOrCreate(
                    ['name' => $perm, 'guard_name' => 'web'],
                    ['group_name' => $group]
                );
            }
        }

        Role::where('name', 'Super Admin')
            ->where('guard_name', 'web')
            ->first()
            ?->syncPermissions(Permission::all());
    }
}
