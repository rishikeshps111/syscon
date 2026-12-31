<?php

use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

it('loads joining date and account number from each staff profile in the shared edit form', function (string $role, string $relation, string $dateColumn, string $accountColumn) {
    $editor = User::factory()->create();
    $editor->givePermissionTo(Permission::findOrCreate('staff-management.edit', 'web'));

    $employee = User::factory()->create();
    $employee->assignRole(Role::findOrCreate($role, 'web'));
    $employee->{$relation}()->create([
        $dateColumn => '2025-06-17',
        $accountColumn => '001234567890',
        'date_of_birth' => '1990-01-01',
        'address' => '123 Example Street',
        'emergency_contact_name' => 'Family Member',
        'emergency_contact_no' => '9876543210',
    ]);

    $this->actingAs($editor)
        ->get(route('staff-management.edit', $employee))
        ->assertOk()
        ->assertSee('value="2025-06-17"', false)
        ->assertSee('value="001234567890"', false)
        ->assertSee('123 Example Street')
        ->assertSee('value="Family Member"', false)
        ->assertSee('value="9876543210"', false)
        ->assertDontSee('name="staff_api_module"', false)
        ->assertSee('id="age" type="number" class="form-control shadow-none" disabled', false);
})->with([
    ['Staff', 'staffProfile', 'date_of_joining', 'bank_account_number'],
    ['Housekeeping', 'housekeepingProfile', 'joining_date', 'account_number'],
    ['Controller', 'controllerProfile', 'date_of_joining', 'bank_account_number'],
    ['Supervisor', 'supervisorProfile', 'date_of_joining', 'bank_account_number'],
]);
