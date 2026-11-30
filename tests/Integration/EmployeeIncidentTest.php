<?php

namespace Tests\Integration;

use App\Http\Middleware\TrackStaffUserLog;
use App\Models\EmployeeIncident;
use App\Models\IssueCategory;
use App\Models\IssueSubcategory;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class EmployeeIncidentTest extends TestCase
{
    private User $actor;

    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'activitylog.enabled' => false]);
        DB::purge('sqlite');
        (require database_path('migrations/0001_01_01_000000_create_users_table.php'))->up();
        (require database_path('migrations/2026_05_12_031408_create_permission_tables.php'))->up();
        Schema::create('prefixes', function (Blueprint $table) {
            $table->id();
            $table->string('module');
            $table->string('prefix');
            $table->boolean('is_active');
            $table->timestamps();
        });
        Schema::create('general_settings', function (Blueprint $table) {
            $table->id();
            $table->string('financial_year')->nullable();
        });
        Schema::create('driver_profiles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('depot_id')->nullable();
        });
        foreach (['staff_profiles', 'supervisor_profiles'] as $tableName) {
            Schema::create($tableName, function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('depot_id')->nullable();
            });
        }
        Schema::create('driver_license_expiry_alerts', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('driver_profile_id')->nullable(); $table->timestamp('notified_at')->nullable();
        });
        Schema::create('trip_sheet_entries', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->unsignedBigInteger('driver_profile_id')->nullable();
            $table->unsignedBigInteger('trip_sheet_id')->nullable();
        });
        Schema::create('trips', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('depot_id')->nullable();
            $table->unsignedBigInteger('from_depot_id')->nullable();
            $table->unsignedBigInteger('to_depot_id')->nullable();
        });
        Schema::create('trip_sheets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('trip_id');
        });
        (require database_path('migrations/2026_11_27_000001_create_employee_incidents_tables.php'))->up();
        (require database_path('migrations/2026_11_30_000001_add_priority_to_employee_incidents.php'))->up();
        (require database_path('migrations/2026_11_27_000002_register_employee_incident_permissions.php'))->up();
        $this->withoutMiddleware([TrackStaffUserLog::class]);
        foreach (['employee-incidents.view', 'employee-incidents.create', 'employee-incidents.edit',
            'employee-incidents.delete', 'staff-management.view', 'driver-management.view',
            'issue-categories.create', 'issue-subcategories.create'] as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web'], ['group_name' => 'Employee Incidents']);
        }
        Role::findOrCreate('Staff', 'web');
        Role::findOrCreate('Driver', 'web');
        $this->actor = User::factory()->create();
        $this->actor->givePermissionTo(['employee-incidents.view', 'employee-incidents.create',
            'employee-incidents.edit', 'employee-incidents.delete', 'staff-management.view',
            'issue-categories.create', 'issue-subcategories.create']);
        $this->employee = User::factory()->create();
        $this->employee->assignRole('Staff');
        $this->actingAs($this->actor);
    }

    public function test_other_issue_records_creator_and_can_be_soft_deleted(): void
    {
        $url = '/employee-incidents/'.$this->employee->id;
        $this->post($url, ['incident_date' => '2026-11-27', 'title' => 'Concern',
            'priority' => 'high',
            'is_trip_related' => 0, 'issue_category_id' => 'other', 'custom_issue' => 'Late reporting',
            'remarks' => 'Observed at depot.'])->assertCreated();
        $incident = EmployeeIncident::firstOrFail();
        $this->assertSame($this->actor->id, $incident->created_by);
        $this->assertSame($this->employee->id, $incident->user_id);
        $this->assertSame('Other', $incident->issue_label);
        $this->assertSame('high', $incident->priority);
        $this->assertNull($incident->issue_subcategory_id);

        $this->delete($url.'/'.$incident->id)->assertOk();
        $this->assertSoftDeleted($incident);
        $this->assertSame($this->actor->id, $incident->fresh()->deleted_by);
    }

    public function test_sub_issue_must_belong_to_selected_issue(): void
    {
        $one = IssueCategory::create(['name' => 'Behaviour', 'is_active' => true]);
        $two = IssueCategory::create(['name' => 'Safety', 'is_active' => true]);
        $sub = IssueSubcategory::create(['issue_category_id' => $two->id, 'name' => 'Damage', 'is_active' => true]);
        $this->post('/employee-incidents/'.$this->employee->id, ['incident_date' => '2026-11-27',
            'title' => 'Concern', 'priority' => 'medium', 'is_trip_related' => 0, 'issue_category_id' => $one->id,
            'issue_subcategory_id' => $sub->id, 'remarks' => 'Observed.'])
            ->assertSessionHasErrors('issue_subcategory_id');
        $this->assertDatabaseCount('employee_incidents', 0);
    }

    public function test_issue_masters_generate_codes_from_prefixes(): void
    {
        $this->post('/issue-masters/categories', ['name' => 'New Category', 'is_active' => 1])
            ->assertCreated();
        $category = IssueCategory::where('name', 'New Category')->firstOrFail();
        $this->assertStringStartsWith('ISC', $category->code);
        $this->post('/issue-masters/subcategories', ['issue_category_id' => $category->id,
            'name' => 'New Subcategory', 'is_active' => 1])->assertCreated();
        $sub = IssueSubcategory::where('name', 'New Subcategory')->firstOrFail();
        $this->assertStringStartsWith('ISS', $sub->code);
        $this->assertSame($category->id, $sub->issue_category_id);
    }

    public function test_issue_master_datatable_modal_status_and_export(): void
    {
        $this->actor->givePermissionTo(['issue-categories.view', 'issue-categories.edit',
            'issue-categories.status', 'issue-categories.export']);
        $category = IssueCategory::where('name', 'Driver Behaviour')->firstOrFail();
        $this->getJson('/issue-masters/categories?draw=1&start=0&length=10&status=1',
            ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()
            ->assertJsonPath('recordsFiltered', 4)
            ->assertJsonFragment(['name' => 'Driver Behaviour']);
        $this->getJson('/issue-masters/categories/form?id='.$category->id)->assertOk()
            ->assertJsonPath('title', 'Update Issue Category')
            ->assertJsonPath('html', fn ($html) => str_contains($html, 'id="is_active"'));
        $this->postJson('/issue-masters/categories/status', ['id' => $category->id, 'status' => 0])
            ->assertOk();
        $this->assertFalse($category->fresh()->is_active);
        $this->post('/issue-masters/categories/export', ['ids' => [$category->id]])
            ->assertOk()->assertDownload('issue-categories.xlsx');
    }

    public function test_subcategory_master_lists_parent_and_exports_selected_rows(): void
    {
        $this->actor->givePermissionTo(['issue-subcategories.view', 'issue-subcategories.export']);
        $sub = IssueSubcategory::where('name', 'Misconduct')->firstOrFail();
        $this->getJson('/issue-masters/subcategories?draw=1&start=0&length=10',
            ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()
            ->assertJsonFragment(['category_name' => 'Driver Behaviour']);
        $this->getJson('/issue-masters/subcategories/form')->assertOk()
            ->assertJsonPath('html', fn ($html) => str_contains($html, 'name="issue_category_id"'));
        $this->post('/issue-masters/subcategories/export', ['ids' => [$sub->id]])
            ->assertOk()->assertDownload('issue-subcategories.xlsx');
    }

    public function test_master_status_and_export_require_their_own_permissions(): void
    {
        $category = IssueCategory::firstOrFail();
        $this->postJson('/issue-masters/categories/status', ['id' => $category->id, 'status' => 0])->assertForbidden();
        $this->post('/issue-masters/categories/export', ['ids' => [$category->id]])->assertForbidden();
        $this->assertTrue($category->fresh()->is_active);
    }

    public function test_sub_issue_is_required_when_category_has_active_choices(): void
    {
        $category = IssueCategory::where('name', 'Driver Behaviour')->firstOrFail();
        $this->post('/employee-incidents/'.$this->employee->id, ['incident_date' => '2026-11-27',
            'title' => 'Concern', 'priority' => 'medium', 'is_trip_related' => 0, 'issue_category_id' => $category->id,
            'remarks' => 'Observed.'])->assertSessionHasErrors('issue_subcategory_id');
        $this->assertDatabaseCount('employee_incidents', 0);
    }

    public function test_incident_permission_and_employee_module_access_are_both_required(): void
    {
        $this->actor->revokePermissionTo('staff-management.view');
        $this->get('/employee-incidents/'.$this->employee->id)->assertForbidden();
        $this->actor->givePermissionTo('staff-management.view');
        $this->actor->revokePermissionTo('employee-incidents.view');
        $this->get('/employee-incidents/'.$this->employee->id)->assertForbidden();
    }

    public function test_driver_can_link_only_own_trip_entries(): void
    {
        Role::findOrCreate('Driver', 'web');
        $driver = User::factory()->create();
        $driver->assignRole('Driver');
        $this->actor->givePermissionTo('driver-management.view');
        $profileId = DB::table('driver_profiles')->insertGetId(['user_id' => $driver->id]);
        $allowed = DB::table('trip_sheet_entries')->insertGetId(['code' => 'TRIP-OWN', 'driver_profile_id' => $profileId]);
        $other = DB::table('trip_sheet_entries')->insertGetId(['code' => 'TRIP-OTHER', 'driver_profile_id' => $profileId + 1]);
        $url = '/employee-incidents/'.$driver->id;
        $behaviour = IssueCategory::where('name', 'Driver Behaviour')->firstOrFail();
        $this->getJson($url.'/subcategories?issue_category_id='.$behaviour->id)->assertOk()
            ->assertJsonFragment(['name' => 'Misconduct']);
        $this->getJson($url.'/trip-search?q=TRIP')->assertOk()
            ->assertJsonCount(1)->assertJsonFragment(['text' => 'TRIP-OWN']);
        $base = ['incident_date' => '2026-11-27', 'title' => 'Trip concern', 'priority' => 'medium', 'is_trip_related' => 1,
            'issue_category_id' => 'other', 'custom_issue' => 'Concern', 'remarks' => 'Observed.'];
        $this->post($url, $base + ['trip_sheet_entry_id' => $other])->assertSessionHasErrors('trip_sheet_entry_id');
        $this->post($url, $base + ['trip_sheet_entry_id' => $allowed])->assertCreated();
        $this->assertSame($allowed, EmployeeIncident::firstOrFail()->trip_sheet_entry_id);
    }

    public function test_incident_datatable_filters_and_isolates_employee_history(): void
    {
        $category = IssueCategory::where('name', 'Driver Behaviour')->firstOrFail();
        $otherEmployee = User::factory()->create();
        $otherEmployee->assignRole('Staff');
        EmployeeIncident::create(['user_id' => $this->employee->id, 'incident_date' => '2026-11-25',
            'title' => 'Older', 'is_trip_related' => false, 'issue_category_id' => $category->id,
            'issue_label' => $category->name, 'remarks' => 'First', 'created_by' => $this->actor->id]);
        EmployeeIncident::create(['user_id' => $this->employee->id, 'incident_date' => '2026-11-27',
            'title' => 'Newer', 'is_trip_related' => false, 'issue_label' => 'Other',
            'custom_issue' => 'Concern', 'remarks' => 'Second', 'created_by' => $this->actor->id]);
        EmployeeIncident::create(['user_id' => $otherEmployee->id, 'incident_date' => '2026-11-28',
            'title' => 'Private', 'is_trip_related' => false, 'issue_label' => 'Other',
            'custom_issue' => 'Concern', 'remarks' => 'Other employee', 'created_by' => $this->actor->id]);
        $url = '/employee-incidents/'.$this->employee->id.'?draw=1&start=0&length=10';
        $this->getJson($url, ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()
            ->assertJsonPath('recordsFiltered', 2)->assertJsonPath('data.0.title', 'Newer')
            ->assertJsonPath('data.0.priority', 'Medium')
            ->assertDontSee('Private');
        $this->getJson($url.'&issue_category_id='.$category->id.'&trip_related=0',
            ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()
            ->assertJsonPath('recordsFiltered', 1)->assertJsonPath('data.0.title', 'Older');
    }

    public function test_incident_modal_preserves_historical_selection_and_ajax_update(): void
    {
        $category = IssueCategory::where('name', 'Driver Behaviour')->firstOrFail();
        $sub = IssueSubcategory::where('issue_category_id', $category->id)->firstOrFail();
        $incident = EmployeeIncident::create(['user_id' => $this->employee->id, 'incident_date' => '2026-11-27',
            'title' => 'Original', 'is_trip_related' => false, 'issue_category_id' => $category->id,
            'issue_subcategory_id' => $sub->id, 'issue_label' => $category->name,
            'sub_issue_label' => $sub->name, 'remarks' => 'Original note', 'created_by' => $this->actor->id]);
        $category->update(['is_active' => false]);
        $sub->update(['is_active' => false]);
        $url = '/employee-incidents/'.$this->employee->id;
        $this->getJson($url.'/create')->assertOk()->assertJsonPath('title', 'Add Remark / Incident')
            ->assertJsonPath('html', fn ($html) => str_contains($html, 'name="priority"')
                && str_contains($html, 'value="medium" selected'));
        $this->getJson($url.'/'.$incident->id.'/edit')->assertOk()
            ->assertJsonPath('title', 'Edit Remark / Incident')
            ->assertJsonPath('html', fn ($html) => str_contains($html, 'value="'.$sub->id.'" selected')
                && str_contains($html, 'value="medium" selected')
                && ! str_contains($html, 'data-category='));
        $this->putJson($url.'/'.$incident->id, ['incident_date' => '2026-11-27', 'title' => 'Corrected',
            'priority' => 'low',
            'is_trip_related' => 0, 'issue_category_id' => $category->id,
            'issue_subcategory_id' => $sub->id, 'remarks' => 'Corrected note'])->assertOk();
        $this->assertSame('Corrected', $incident->fresh()->title);
        $this->assertSame('low', $incident->fresh()->priority);
        $this->assertSame($this->actor->id, $incident->fresh()->updated_by);
    }

    public function test_incident_subcategories_endpoint_returns_only_selected_active_choices(): void
    {
        $behaviour = IssueCategory::where('name', 'Driver Behaviour')->firstOrFail();
        $safety = IssueCategory::where('name', 'Accidents & Safety')->firstOrFail();
        $inactive = IssueSubcategory::where('issue_category_id', $behaviour->id)->firstOrFail();
        $inactive->update(['is_active' => false]);
        $url = '/employee-incidents/'.$this->employee->id.'/subcategories?issue_category_id='.$behaviour->id;
        $response = $this->getJson($url)->assertOk();
        $this->assertNotEmpty($response->json());
        $this->assertNotContains($inactive->id, array_column($response->json(), 'id'));
        $this->assertNotContains(IssueSubcategory::where('issue_category_id', $safety->id)->value('id'),
            array_column($response->json(), 'id'));
        $this->actor->revokePermissionTo('employee-incidents.create');
        $this->actor->revokePermissionTo('employee-incidents.edit');
        $this->getJson($url)->assertForbidden();
    }

    public function test_incident_ajax_validation_returns_field_errors(): void
    {
        $this->postJson('/employee-incidents/'.$this->employee->id, [
            'incident_date' => '2026-11-27', 'title' => 'Concern', 'priority' => 'medium', 'is_trip_related' => 0,
            'issue_category_id' => 'other', 'remarks' => 'Observed.',
        ])->assertUnprocessable()->assertJsonValidationErrors('custom_issue');
        $this->assertDatabaseCount('employee_incidents', 0);
    }

    public function test_priority_is_required_and_limited_to_supported_values(): void
    {
        $url = '/employee-incidents/'.$this->employee->id;
        $payload = ['incident_date' => '2026-11-27', 'title' => 'Concern',
            'is_trip_related' => 0, 'issue_category_id' => 'other',
            'custom_issue' => 'Late report', 'remarks' => 'Observed.'];

        $this->postJson($url, $payload)->assertUnprocessable()->assertJsonValidationErrors('priority');
        $this->postJson($url, $payload + ['priority' => 'urgent'])
            ->assertUnprocessable()->assertJsonValidationErrors('priority');
        $this->assertDatabaseCount('employee_incidents', 0);
    }

    public function test_incident_view_modal_and_export_use_formatted_date_and_employee_scope(): void
    {
        $this->actor->givePermissionTo('employee-incidents.export');
        $incident = EmployeeIncident::create(['user_id' => $this->employee->id,
            'incident_date' => '2034-10-27', 'title' => 'Selected concern', 'is_trip_related' => false,
            'issue_label' => 'Other', 'custom_issue' => 'Late report', 'remarks' => 'Observed.',
            'created_by' => $this->actor->id]);
        $otherEmployee = User::factory()->create();
        $otherEmployee->assignRole('Staff');
        $other = EmployeeIncident::create(['user_id' => $otherEmployee->id,
            'incident_date' => '2034-10-28', 'title' => 'Other employee concern', 'is_trip_related' => false,
            'issue_label' => 'Other', 'custom_issue' => 'Private', 'remarks' => 'Other employee.',
            'created_by' => $this->actor->id]);
        $url = '/employee-incidents/'.$this->employee->id;
        $this->getJson($url.'?draw=1&start=0&length=10', ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertJsonPath('data.0.incident_date', '27 Oct 2034');
        $this->getJson($url.'/'.$incident->id)->assertOk()->assertJsonPath('title', 'View Remark / Incident')
            ->assertJsonPath('html', fn ($html) => str_contains($html, '27 Oct 2034')
                && str_contains($html, 'Selected concern') && str_contains($html, 'incident-detail-grid')
                && str_contains($html, 'Priority') && str_contains($html, 'Medium'));
        $this->getJson($url.'/'.$other->id)->assertNotFound();

        $response = $this->post($url.'/export', ['ids' => [$incident->id, $other->id]])
            ->assertOk()->assertDownload('employee-incidents.xlsx');
        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet();
        $this->assertSame('27 Oct 2034', $sheet->getCell('A2')->getValue());
        $this->assertSame('Selected concern', $sheet->getCell('B2')->getValue());
        $this->assertSame('Priority', $sheet->getCell('C1')->getValue());
        $this->assertSame('Medium', $sheet->getCell('C2')->getValue());
        $this->assertSame(2, $sheet->getHighestRow());
    }

    public function test_incident_export_requires_its_own_permission(): void
    {
        $this->post('/employee-incidents/'.$this->employee->id.'/export', ['ids' => [1]])->assertForbidden();
    }

    public function test_staff_incident_page_keeps_staff_sidebar_active(): void
    {
        $html = $this->get('/employee-incidents/'.$this->employee->id)->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/href="[^"]*staff-management"\s+class="sub-active"/', $html);
    }

    public function test_driver_incident_page_keeps_driver_sidebar_active(): void
    {
        Role::findOrCreate('Driver', 'web');
        $driver = User::factory()->create();
        $driver->assignRole('Driver');
        $this->actor->givePermissionTo('driver-management.view');
        $html = $this->get('/employee-incidents/'.$driver->id)->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/href="[^"]*driver-management"\s+class="sub-active"/', $html);
    }

    private function supervisorApi(int $depotId = 1): User
    {
        Role::findOrCreate('Supervisor', 'web');
        $supervisor = User::factory()->create(['is_active' => true]);
        $supervisor->assignRole('Supervisor');
        DB::table('supervisor_profiles')->insert(['user_id' => $supervisor->id, 'depot_id' => $depotId]);
        Sanctum::actingAs($supervisor, ['type:supervisor']);

        return $supervisor;
    }

    public function test_supervisor_api_searches_staff_and_drivers_only_in_own_depot(): void
    {
        DB::table('staff_profiles')->insert(['user_id' => $this->employee->id, 'depot_id' => 1]);
        Role::findOrCreate('Driver', 'web');
        $driver = User::factory()->create(['name' => 'Depot Driver']);
        $driver->assignRole('Driver');
        DB::table('driver_profiles')->insert(['user_id' => $driver->id, 'depot_id' => 1]);
        $outside = User::factory()->create(['name' => 'Outside Staff']);
        $outside->assignRole('Staff');
        DB::table('staff_profiles')->insert(['user_id' => $outside->id, 'depot_id' => 2]);
        $this->supervisorApi();

        $this->getJson('/api/v1/incidents/people?per_page=10')->assertOk()
            ->assertJsonPath('data.total', 2)->assertJsonCount(2, 'data.data');
        $this->getJson('/api/v1/incidents/people?type=driver&search_text=Depot')->assertOk()
            ->assertJsonPath('data.total', 1)->assertJsonPath('data.data.0.id', $driver->id);
        $this->getJson('/api/v1/incidents/people/'.$outside->id)->assertNotFound();
    }

    public function test_supervisor_api_creates_lists_views_edits_and_deletes_depot_incidents(): void
    {
        DB::table('staff_profiles')->insert(['user_id' => $this->employee->id, 'depot_id' => 1]);
        $supervisor = $this->supervisorApi();
        $url = '/api/v1/incidents/people/'.$this->employee->id;
        $payload = ['incident_date' => '2034-10-27', 'title' => 'Concern', 'priority' => 'high',
            'is_trip_related' => false, 'issue_category_id' => 'other',
            'custom_issue' => 'Late report', 'remarks' => 'Observed.'];

        $this->getJson('/api/v1/incidents/categories')->assertOk()->assertJsonCount(4, 'data');
        $this->postJson($url, $payload)->assertCreated()->assertJsonPath('data.priority', 'high');
        $incident = EmployeeIncident::firstOrFail();
        $this->assertSame($supervisor->id, $incident->created_by);
        $incident->timestamps = false;
        $incident->forceFill(['created_at' => '2035-12-23 00:30:00',
            'updated_at' => '2035-12-23 12:30:00'])->save();
        $this->getJson($url)->assertOk()->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.incident_date_display', '27 Oct 2034')
            ->assertJsonPath('data.data.0.created_at', '23 Dec 2035 12:30 am')
            ->assertJsonPath('data.data.0.updated_at', '23 Dec 2035 12:30 pm')
            ->assertJsonStructure(['data' => ['data' => [['created_at_iso', 'updated_at_iso']]]]);
        $this->getJson($url.'/'.$incident->id)->assertOk()->assertJsonPath('data.creator_name', $supervisor->name);
        $this->putJson($url.'/'.$incident->id, array_merge($payload, ['priority' => 'low']))
            ->assertOk()->assertJsonPath('data.priority', 'low');
        $this->deleteJson($url.'/'.$incident->id)->assertOk();
        $this->assertSoftDeleted($incident);
        $this->assertSame($supervisor->id, $incident->fresh()->deleted_by);
    }

    public function test_supervisor_api_rejects_invalid_priority_wrong_depot_and_token(): void
    {
        DB::table('staff_profiles')->insert(['user_id' => $this->employee->id, 'depot_id' => 2]);
        $supervisor = $this->supervisorApi();
        $url = '/api/v1/incidents/people/'.$this->employee->id;
        $this->getJson($url)->assertNotFound();
        DB::table('staff_profiles')->where('user_id', $this->employee->id)->update(['depot_id' => 1]);
        $this->postJson($url, ['incident_date' => '2034-10-27', 'title' => 'Concern',
            'priority' => 'urgent', 'is_trip_related' => false, 'issue_category_id' => 'other',
            'custom_issue' => 'Concern', 'remarks' => 'Observed.'])
            ->assertUnprocessable()->assertJsonValidationErrors('priority');
        Sanctum::actingAs($supervisor, ['type:staff']);
        $this->getJson($url)->assertForbidden();
    }

    public function test_supervisor_api_limits_driver_trip_choices_and_incident_access(): void
    {
        $driver = User::factory()->create();
        $driver->assignRole('Driver');
        $profileId = DB::table('driver_profiles')->insertGetId(['user_id' => $driver->id, 'depot_id' => 1]);
        $otherDriver = User::factory()->create();
        $otherDriver->assignRole('Driver');
        $otherProfileId = DB::table('driver_profiles')->insertGetId(['user_id' => $otherDriver->id, 'depot_id' => 1]);
        $ownTrip = DB::table('trips')->insertGetId(['depot_id' => 1]);
        $outsideTrip = DB::table('trips')->insertGetId(['depot_id' => 2]);
        $ownSheet = DB::table('trip_sheets')->insertGetId(['trip_id' => $ownTrip]);
        $outsideSheet = DB::table('trip_sheets')->insertGetId(['trip_id' => $outsideTrip]);
        $allowed = DB::table('trip_sheet_entries')->insertGetId(['code' => 'OWN-TRIP',
            'driver_profile_id' => $profileId, 'trip_sheet_id' => $ownSheet]);
        $other = DB::table('trip_sheet_entries')->insertGetId(['code' => 'OTHER-DRIVER',
            'driver_profile_id' => $otherProfileId, 'trip_sheet_id' => $ownSheet]);
        $outside = DB::table('trip_sheet_entries')->insertGetId(['code' => 'OTHER-DEPOT',
            'driver_profile_id' => $profileId, 'trip_sheet_id' => $outsideSheet]);
        $this->supervisorApi();
        $url = '/api/v1/incidents/people/'.$driver->id;
        $this->getJson($url.'/trips?q=TRIP')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $allowed);
        $category = IssueCategory::where('name', 'Driver Behaviour')->firstOrFail();
        $this->getJson('/api/v1/incidents/categories/'.$category->id.'/subcategories')
            ->assertOk()->assertJsonPath('data.0.name', 'Arguments with passengers or staff');

        $payload = ['incident_date' => '2034-10-27', 'title' => 'Trip concern', 'priority' => 'medium',
            'is_trip_related' => true, 'issue_category_id' => 'other',
            'custom_issue' => 'Concern', 'remarks' => 'Observed.'];
        foreach ([$other, $outside] as $invalidTrip) {
            $this->postJson($url, $payload + ['trip_sheet_entry_id' => $invalidTrip])
                ->assertUnprocessable()->assertJsonValidationErrors('trip_sheet_entry_id');
        }
        $this->postJson($url, $payload + ['trip_sheet_entry_id' => $allowed])
            ->assertCreated()->assertJsonPath('data.trip_sheet_entry_code', 'OWN-TRIP');
        $incident = EmployeeIncident::firstOrFail();
        $this->getJson('/api/v1/incidents/people/'.$otherDriver->id.'/'.$incident->id)->assertNotFound();
        $this->deleteJson('/api/v1/incidents/people/'.$otherDriver->id.'/'.$incident->id)->assertNotFound();
        $this->assertNotSoftDeleted($incident);
    }

    public function test_supervisor_api_requires_active_supervisor_with_depot(): void
    {
        DB::table('staff_profiles')->insert(['user_id' => $this->employee->id, 'depot_id' => 1]);
        $supervisor = $this->supervisorApi();
        DB::table('supervisor_profiles')->where('user_id', $supervisor->id)->update(['depot_id' => null]);
        $this->getJson('/api/v1/incidents/people')->assertForbidden();
        DB::table('supervisor_profiles')->where('user_id', $supervisor->id)->update(['depot_id' => 1]);
        $supervisor->update(['is_active' => false]);
        $this->getJson('/api/v1/incidents/people')->assertForbidden();
    }
}
