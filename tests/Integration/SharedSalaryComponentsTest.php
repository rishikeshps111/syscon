<?php

namespace Tests\Integration;

use App\Models\Designation;
use App\Models\SalaryComponent;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SharedSalaryComponentsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        $this->withoutMiddleware();
        Schema::create('roles', function (Blueprint $table) { $table->id(); $table->string('name'); $table->string('guard_name'); $table->timestamps(); });
        Schema::create('designations', function (Blueprint $table) { $table->id(); $table->string('name'); $table->string('role_type'); $table->timestamps(); });
        Schema::create('salary_components', function (Blueprint $table) {
            $table->id(); $table->string('code')->nullable(); $table->string('component_name'); $table->string('type');
            $table->boolean('is_applicable')->default(true); $table->string('calculation_type')->default('fixed');
            $table->decimal('default_value', 12, 2)->default(0); $table->boolean('is_editable_in_payroll')->default(true);
            $table->boolean('is_mandatory')->default(false); $table->timestamps();
        });
        Schema::create('salary_templates', function (Blueprint $table) { $table->id(); $table->string('code')->nullable(); $table->unsignedBigInteger('role_id'); $table->unsignedBigInteger('designation_id'); $table->timestamps(); });
        Schema::create('salary_template_items', function (Blueprint $table) { $table->id(); $table->unsignedBigInteger('salary_template_id'); $table->unsignedBigInteger('salary_component_id'); $table->decimal('amount', 12, 2); $table->timestamps(); });
        Schema::create('prefixes', function (Blueprint $table) { $table->id(); $table->string('module'); $table->string('prefix'); $table->boolean('is_active'); });
        Schema::create('general_settings', function (Blueprint $table) { $table->id(); $table->string('financial_year')->nullable(); });
    }

    public function test_component_creation_needs_no_role_or_designation_and_is_available_to_existing_designations(): void
    {
        $role = Role::create(['name' => 'Staff', 'guard_name' => 'web']);
        $first = Designation::create(['name' => 'Clerk', 'role_type' => 'Staff']);
        $second = Designation::create(['name' => 'Manager', 'role_type' => 'Staff']);
        $this->post('/salary-components', ['component_name' => 'Basic', 'type' => 'earning'])->assertRedirect();
        $component = SalaryComponent::sole();
        foreach ([$first, $second] as $designation) {
            $this->getJson('/salary-templates/components?role_id='.$role->id.'&designation_id='.$designation->id)
                ->assertOk()->assertJsonPath('0.id', $component->id);
        }
        $this->postJson('/salary-components', ['component_name' => 'Basic', 'type' => 'earning'])
            ->assertUnprocessable()->assertJsonValidationErrors('component_name');
    }

    public function test_template_saves_only_selected_shared_components_and_exposes_others_for_editing(): void
    {
        $role = Role::create(['name' => 'Staff', 'guard_name' => 'web']);
        $designation = Designation::create(['name' => 'Clerk', 'role_type' => 'Staff']);
        $basic = SalaryComponent::create(['component_name' => 'Basic', 'type' => 'earning']);
        $tax = SalaryComponent::create(['component_name' => 'Tax', 'type' => 'deduction']);
        $this->post('/salary-templates', ['role_id' => $role->id, 'designation_id' => $designation->id,
            'components' => [$basic->id => 1200]])->assertRedirect();
        $this->assertDatabaseHas('salary_template_items', ['salary_component_id' => $basic->id, 'amount' => 1200]);
        $this->assertDatabaseMissing('salary_template_items', ['salary_component_id' => $tax->id]);
        $templateId = DB::table('salary_templates')->value('id');
        $this->getJson('/salary-templates/components?role_id='.$role->id.'&designation_id='.$designation->id.'&template_id='.$templateId)
            ->assertOk()->assertJsonPath('0.selected', true)->assertJsonPath('1.selected', false);
        $new = SalaryComponent::create(['component_name' => 'Bonus', 'type' => 'earning']);
        $this->getJson('/salary-templates/components?role_id='.$role->id.'&designation_id='.$designation->id.'&template_id='.$templateId)
            ->assertOk()->assertJsonFragment(['id' => $new->id, 'name' => 'Bonus', 'type' => 'earning',
                'selected' => false, 'amount' => 0]);
    }

    public function test_migration_merges_duplicate_components_and_reports_amount_collisions(): void
    {
        Schema::create('salary_component_assignments', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('salary_component_id'); $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('designation_id'); $table->timestamps();
        });
        Schema::create('user_salary_component_values', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('user_id'); $table->unsignedBigInteger('salary_component_id');
            $table->decimal('amount', 12, 2); $table->timestamps();
        });
        Schema::create('salary_revision_items', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('salary_revision_id'); $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('salary_component_id'); $table->decimal('old_amount', 12, 2);
            $table->decimal('new_amount', 12, 2); $table->timestamps();
        });
        $keep = SalaryComponent::create(['component_name' => 'Basic', 'type' => 'earning']);
        $merge = SalaryComponent::create(['component_name' => 'Basic', 'type' => 'earning']);
        $template = DB::table('salary_templates')->insertGetId(['role_id' => 1, 'designation_id' => 1]);
        DB::table('salary_template_items')->insert([
            ['salary_template_id' => $template, 'salary_component_id' => $keep->id, 'amount' => 100],
            ['salary_template_id' => $template, 'salary_component_id' => $merge->id, 'amount' => 200],
        ]);
        DB::table('user_salary_component_values')->insert([
            ['user_id' => 1, 'salary_component_id' => $keep->id, 'amount' => 100],
            ['user_id' => 1, 'salary_component_id' => $merge->id, 'amount' => 200],
        ]);
        DB::table('salary_revision_items')->insert(['salary_revision_id' => 1, 'user_id' => 1,
            'salary_component_id' => $merge->id, 'old_amount' => 150, 'new_amount' => 200]);

        (require database_path('migrations/2026_12_05_000002_share_salary_components_across_designations.php'))->up();

        $this->assertDatabaseCount('salary_components', 1);
        $this->assertDatabaseHas('salary_template_items', ['salary_component_id' => $keep->id, 'amount' => 100]);
        $this->assertDatabaseHas('user_salary_component_values', ['salary_component_id' => $keep->id, 'amount' => 100]);
        $this->assertDatabaseHas('salary_revision_items', ['salary_component_id' => $keep->id]);
        $this->assertDatabaseCount('salary_component_merge_conflicts', 2);
        $this->assertFalse(Schema::hasTable('salary_component_assignments'));
    }
}
