<?php

namespace Tests\Integration;

use App\Http\Middleware\TrackStaffUserLog;
use App\Models\Depot;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DepotStaffCreationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'activitylog.enabled' => false]);
        DB::purge('sqlite');
        $this->withoutMiddleware(TrackStaffUserLog::class);
        (require database_path('migrations/0001_01_01_000000_create_users_table.php'))->up();
        (require database_path('migrations/2026_05_12_031408_create_permission_tables.php'))->up();
        foreach (['states', 'districts', 'locations', 'depots', 'branch_locations'] as $tableName) {
            Schema::create($tableName, function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('state_id')->nullable();
                $table->unsignedBigInteger('district_id')->nullable();
                $table->unsignedBigInteger('location_id')->nullable();
                $table->string('code')->nullable();
                $table->string('name')->nullable();
                $table->string('short_name')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }
        Schema::create('staff_profiles', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('depot_id');
            $table->timestamps();
        });
        (require database_path('migrations/2026_12_28_000001_create_staff_additional_depots_table.php'))->up();
        (require database_path('migrations/2026_06_11_000002_create_depot_branch_location_table.php'))->up();
        Schema::create('prefixes', function (Blueprint $table): void {
            $table->id();
            $table->string('module');
            $table->string('prefix');
            $table->boolean('is_active');
        });
        Schema::create('general_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('financial_year')->nullable();
        });
        foreach (['depots.view', 'depots.create', 'depots.edit'] as $name) {
            Permission::create(['name' => $name, 'guard_name' => 'web', 'group_name' => 'Depot']);
        }
        foreach (['Staff', 'Super Admin'] as $name) {
            Role::create(['name' => $name, 'guard_name' => 'web']);
        }
        DB::table('states')->insert(['id' => 1, 'name' => 'State']);
        DB::table('districts')->insert(['id' => 1, 'state_id' => 1, 'name' => 'District']);
        DB::table('locations')->insert(['id' => 1, 'state_id' => 1, 'district_id' => 1, 'name' => 'Location']);
    }

    private function payload(string $name): array
    {
        return ['state_id' => 1, 'district_id' => 1, 'location_id' => 1, 'name' => $name,
            'short_name' => $name, 'is_active' => true];
    }

    private function staff(array $permissions = ['depots.view', 'depots.create', 'depots.edit']): User
    {
        $user = User::factory()->create();
        $user->assignRole('Staff');
        $user->givePermissionTo($permissions);
        $user->staffProfile()->create(['depot_id' => 1]);
        $this->actingAs($user);

        return $user;
    }

    public function test_staff_creates_a_depot_and_gains_access_without_losing_existing_depots(): void
    {
        $primary = Depot::create($this->payload('Primary'));
        $existing = Depot::create($this->payload('Existing'));
        $outside = Depot::create($this->payload('Outside'));
        $staff = $this->staff();
        $staff->additionalStaffDepots()->attach($existing->id);

        $this->getJson('/depots/create')->assertOk()->assertJsonPath('title', 'Add Depot');
        $newId = $this->postJson('/depots', $this->payload('New Depot'))->assertCreated()
            ->assertJsonPath('success', true)->json('data.id');

        $this->assertSame($primary->id, $staff->staffProfile->fresh()->depot_id);
        $this->assertEqualsCanonicalizing([$existing->id, $newId],
            $staff->additionalStaffDepots()->pluck('depots.id')->all());
        $this->assertEqualsCanonicalizing([$primary->id, $existing->id, $newId], Depot::query()->pluck('id')->all());
        $this->getJson('/depots/create?id='.$newId)->assertOk()->assertJsonPath('title', 'Update Depot');
        $this->getJson('/depots/create?id='.$outside->id)->assertNotFound();
    }

    public function test_staff_permissions_control_creation_and_edit_form(): void
    {
        Depot::create($this->payload('Primary'));
        $staff = $this->staff(['depots.view', 'depots.create']);

        $this->getJson('/depots/create')->assertOk();
        $this->getJson('/depots/create?id=1')->assertForbidden();
        $staff->revokePermissionTo('depots.create');
        $this->getJson('/depots/create')->assertForbidden();
        $this->postJson('/depots', $this->payload('Blocked'))->assertForbidden();
        $this->assertFalse(Depot::withoutGlobalScopes()->where('name', 'Blocked')->exists());
    }

    public function test_invalid_staff_creation_and_admin_creation_do_not_assign_sub_depots(): void
    {
        Depot::create($this->payload('Primary'));
        $staff = $this->staff();
        $this->postJson('/depots', array_replace($this->payload('Invalid'), ['short_name' => '']))
            ->assertUnprocessable()->assertJsonValidationErrors('short_name');
        $this->assertFalse(Depot::withoutGlobalScopes()->where('name', 'Invalid')->exists());
        $this->assertSame(0, $staff->additionalStaffDepots()->count());

        $admin = User::factory()->create();
        $admin->assignRole('Super Admin');
        $admin->givePermissionTo(['depots.create', 'depots.view']);
        $this->actingAs($admin);
        $this->getJson('/depots/create')->assertOk();
        $this->postJson('/depots', $this->payload('Admin Depot'))->assertCreated();
        $this->assertSame(0, DB::table('staff_additional_depots')->where('user_id', $admin->id)->count());
    }
}
