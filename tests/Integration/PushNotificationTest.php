<?php

namespace Tests\Integration;

use App\Http\Middleware\TrackStaffUserLog;
use App\Jobs\DeliverAppNotification;
use App\Models\AppNotification;
use App\Models\SalaryRevision;
use App\Models\User;
use App\Support\SalaryComponents;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PushNotificationTest extends TestCase
{
    private User $actor;
    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'activitylog.enabled' => false]);
        DB::purge('sqlite');
        (require database_path('migrations/0001_01_01_000000_create_users_table.php'))->up();
        (require database_path('migrations/2026_05_12_031408_create_permission_tables.php'))->up();
        foreach (['depots', 'designations'] as $name) {
            Schema::create($name, function (Blueprint $table) { $table->id(); $table->string('name'); $table->boolean('is_active')->default(true); });
        }
        Schema::create('staff_profiles', function (Blueprint $table) { $table->id(); $table->unsignedBigInteger('user_id'); $table->unsignedBigInteger('depot_id'); $table->unsignedBigInteger('designation_id'); });
        Schema::create('driver_profiles', function (Blueprint $table) { $table->id(); $table->unsignedBigInteger('user_id'); $table->unsignedBigInteger('depot_id'); $table->unsignedBigInteger('designation_id'); });
        Schema::create('controller_profiles', function (Blueprint $table) { $table->id(); $table->unsignedBigInteger('user_id'); $table->unsignedBigInteger('depot_id'); $table->unsignedBigInteger('designation_id'); });
        Schema::create('supervisor_profiles', function (Blueprint $table) { $table->id(); $table->unsignedBigInteger('user_id'); $table->unsignedBigInteger('depot_id'); $table->unsignedBigInteger('designation_id'); });
        Schema::create('salary_components', function (Blueprint $table) { $table->id(); $table->string('component_name'); $table->string('type'); $table->timestamps(); });
        Schema::create('salary_templates', function (Blueprint $table) { $table->id(); $table->unsignedBigInteger('role_id'); $table->unsignedBigInteger('designation_id')->nullable(); $table->timestamps(); });
        Schema::create('salary_template_items', function (Blueprint $table) { $table->id(); $table->unsignedBigInteger('salary_template_id'); $table->unsignedBigInteger('salary_component_id'); $table->decimal('amount', 12, 2); $table->timestamps(); });
        Schema::create('user_salary_component_values', function (Blueprint $table) { $table->id(); $table->unsignedBigInteger('user_id'); $table->unsignedBigInteger('salary_component_id'); $table->decimal('amount', 12, 2); $table->timestamps(); });
        Schema::create('user_device_tokens', function (Blueprint $table) { $table->id(); $table->unsignedBigInteger('user_id'); $table->string('app_type'); $table->string('token'); $table->timestamps(); });
        (require database_path('migrations/2026_12_01_000001_create_app_notification_and_salary_revision_tables.php'))->up();
        DB::table('depots')->insert([['id' => 1, 'name' => 'Main'], ['id' => 2, 'name' => 'Other']]);
        DB::table('designations')->insert(['id' => 1, 'name' => 'Operator']);
        $admin = Role::findOrCreate('Super Admin', 'web');
        $staffRole = Role::findOrCreate('Staff', 'web');
        Role::findOrCreate('Driver', 'web');
        (require database_path('migrations/2026_12_01_000002_register_push_notification_permissions.php'))->up();
        DB::table('salary_components')->insert(['id' => 1, 'component_name' => 'Basic', 'type' => 'earning']);
        DB::table('salary_templates')->insert(['id' => 1, 'role_id' => $staffRole->id, 'designation_id' => 1]);
        DB::table('salary_template_items')->insert(['salary_template_id' => 1, 'salary_component_id' => 1, 'amount' => 10000]);
        $this->actor = User::factory()->create(['is_active' => true]);
        $this->actor->assignRole(Role::findOrCreate('Operations', 'web'));
        $this->actor->givePermissionTo(Permission::whereIn('name', ['notifications.view', 'notifications.create',
            'notifications.publish', 'salary-revisions.view', 'salary-revisions.create',
            'salary-revisions.publish'])->get());
        $this->staff = User::factory()->create(['is_active' => true]);
        $this->staff->assignRole($staffRole);
        DB::table('staff_profiles')->insert(['user_id' => $this->staff->id, 'depot_id' => 1, 'designation_id' => 1]);
        DB::table('user_salary_component_values')->insert(['user_id' => $this->staff->id,
            'salary_component_id' => 1, 'amount' => 10000]);
        $this->withoutMiddleware(TrackStaffUserLog::class);
        $this->actingAs($this->actor);
        Queue::fake();
    }

    public function test_manual_notification_deduplicates_group_and_specific_user_and_queues_delivery(): void
    {
        $staffRole = Role::findByName('Staff', 'web');
        $payload = ['title' => 'Update', 'message' => 'Please read this notice.', 'priority' => 'high',
            'role_ids' => [$staffRole->id], 'designation_ids' => [1], 'depot_ids' => [1],
            'user_ids' => [$this->staff->id]];
        $this->postJson('/notifications/manage/preview', $payload)->assertOk()->assertJsonPath('recipient_count', 1);
        $id = $this->postJson('/notifications/manage', $payload)->assertCreated()->json('id');
        $this->postJson('/notifications/manage/'.$id.'/publish')->assertOk();
        $this->assertDatabaseCount('app_notifications', 1);
        $this->assertSame('high', AppNotification::firstOrFail()->priority);
        Queue::assertPushed(DeliverAppNotification::class, 1);
        $this->postJson('/notifications/manage/'.$id.'/publish')->assertStatus(422);
    }

    public function test_manual_notification_adds_specific_user_outside_group_and_requires_permissions(): void
    {
        $other = User::factory()->create(['is_active' => true]);
        $other->assignRole('Staff');
        DB::table('staff_profiles')->insert(['user_id' => $other->id, 'depot_id' => 2, 'designation_id' => 1]);
        $staffRole = Role::findByName('Staff', 'web');
        $payload = ['title' => 'Update', 'message' => 'Please read this notice.', 'priority' => 'medium',
            'role_ids' => [$staffRole->id], 'depot_ids' => [1], 'user_ids' => [$other->id]];
        $this->postJson('/notifications/manage/preview', $payload)->assertOk()->assertJsonPath('recipient_count', 2);
        $id = $this->postJson('/notifications/manage', $payload)->assertCreated()->json('id');
        $this->actor->revokePermissionTo('notifications.publish');
        $this->postJson('/notifications/manage/'.$id.'/publish')->assertForbidden();
        $this->assertDatabaseCount('app_notifications', 0);
        $this->actor->givePermissionTo('notifications.publish');
        $this->postJson('/notifications/manage/'.$id.'/publish')->assertOk();
        $this->assertEqualsCanonicalizing([$this->staff->id, $other->id], AppNotification::pluck('user_id')->all());
    }

    public function test_salary_revision_changes_future_basic_only_and_queues_private_alert(): void
    {
        $month = today()->startOfMonth()->toDateString();
        $payload = ['type' => 'depot_staff', 'depot_id' => 1, 'effective_month' => $month,
            'user_ids' => [$this->staff->id], 'percentage' => 10];
        $id = $this->postJson('/salary-revisions', $payload)->assertCreated()->json('id');
        $this->assertSame('draft', SalaryRevision::findOrFail($id)->status);
        $this->postJson('/salary-revisions/'.$id.'/publish')->assertOk();
        $this->assertSame(11000.0, (float) SalaryComponents::valuesForPeriod($this->staff, $month)->get(1));
        $this->assertSame(11000.0, (float) SalaryComponents::valuesFor($this->staff)->get(1));
        $this->assertSame(10000.0, (float) SalaryComponents::valuesForPeriod($this->staff,
            today()->startOfMonth()->subMonth()->toDateString())->get(1));
        $message = AppNotification::firstOrFail();
        $this->assertSame('salary_revision', $message->type);
        $this->assertStringNotContainsString('11000', $message->body);
        Queue::assertPushed(DeliverAppNotification::class, 1);
        $salarySplit = new \ReflectionMethod(\App\Http\Controllers\SalaryProcessingController::class, 'salarySplit');
        $controller = app(\App\Http\Controllers\SalaryProcessingController::class);
        $this->assertSame(11000.0, $salarySplit->invoke($controller, $this->staff, 'Staff', $month)[0]['amount']);
        $this->assertSame(10000.0, $salarySplit->invoke($controller, $this->staff, 'Staff',
            today()->startOfMonth()->subMonth()->toDateString())[0]['amount']);
    }

    public function test_salary_revision_rejects_wrong_depot_and_midmonth_and_accepts_individual_hike(): void
    {
        $month = today()->startOfMonth()->toDateString();
        $payload = ['type' => 'depot_staff', 'depot_id' => 2, 'effective_month' => $month,
            'user_ids' => [$this->staff->id], 'percentage' => 10];
        $this->postJson('/salary-revisions', $payload)->assertUnprocessable()->assertJsonValidationErrors('user_ids');
        $this->postJson('/salary-revisions', array_merge($payload, ['depot_id' => 1,
            'effective_month' => today()->startOfMonth()->addDay()->toDateString()]))
            ->assertUnprocessable()->assertJsonValidationErrors('effective_month');
        $id = $this->postJson('/salary-revisions', ['type' => 'individual', 'effective_month' => $month,
            'user_ids' => [$this->staff->id], 'new_basic_amount' => 12500])->assertCreated()->json('id');
        $this->postJson('/salary-revisions/'.$id.'/publish')->assertOk();
        $this->assertSame(12500.0, (float) SalaryComponents::valuesForPeriod($this->staff, $month)->get(1));
    }

    public function test_salary_revision_rejects_stale_draft_after_another_revision_is_published(): void
    {
        $payload = ['type' => 'individual', 'effective_month' => today()->startOfMonth()->toDateString(),
            'user_ids' => [$this->staff->id], 'new_basic_amount' => 12000];
        $first = $this->postJson('/salary-revisions', $payload)->assertCreated()->json('id');
        $second = $this->postJson('/salary-revisions', array_merge($payload, ['new_basic_amount' => 13000]))
            ->assertCreated()->json('id');
        $this->postJson('/salary-revisions/'.$first.'/publish')->assertOk();
        $this->postJson('/salary-revisions/'.$second.'/publish')
            ->assertUnprocessable()->assertJsonValidationErrors('user_ids');
        $this->assertSame('draft', SalaryRevision::findOrFail($second)->status);
    }

    public function test_inbox_is_private_and_marks_only_own_message_read(): void
    {
        $message = AppNotification::create(['user_id' => $this->staff->id, 'type' => 'custom_message',
            'title' => 'Notice', 'body' => 'Hello', 'priority' => 'low', 'dedupe_key' => 'test:1']);
        Sanctum::actingAs($this->staff, ['type:staff']);
        $this->getJson('/api/v1/notifications/messages')->assertOk()->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.title', 'Notice');
        $this->patchJson('/api/v1/notifications/messages/'.$message->id.'/read')->assertOk();
        $this->assertNotNull($message->fresh()->read_at);
        Sanctum::actingAs($this->actor, ['type:supervisor']);
        $this->patchJson('/api/v1/notifications/messages/'.$message->id.'/read')->assertNotFound();
    }

    public function test_delivery_uses_operations_app_for_staff_and_records_success(): void
    {
        $message = AppNotification::create(['user_id' => $this->staff->id, 'type' => 'custom_message',
            'title' => 'Notice', 'body' => 'Hello', 'priority' => 'high', 'dedupe_key' => 'delivery:1']);
        \App\Models\UserDeviceToken::create(['user_id' => $this->staff->id, 'app_type' => 'operations', 'token' => 'staff-token']);
        $firebase = \Mockery::mock(\App\Services\FirebaseMessaging::class);
        $firebase->shouldReceive('send')->once()->withArgs(fn ($token, $title, $body, $data, $appType) =>
            $token === 'staff-token' && $title === 'Notice' && $body === 'Hello'
            && $data['notification_id'] === $message->id && $data['priority'] === 'high'
            && $appType === 'operations')
            ->andReturn(new \Illuminate\Http\Client\Response(new \GuzzleHttp\Psr7\Response(200, [], '{}')));
        (new DeliverAppNotification($message->id))->handle($firebase);
        $this->assertSame('sent', $message->fresh()->status);
        $this->assertNotNull($message->fresh()->sent_at);
    }

    public function test_failed_delivery_can_be_requeued_without_creating_another_inbox_record(): void
    {
        $staffRole = Role::findByName('Staff', 'web');
        $payload = ['title' => 'Update', 'message' => 'Read this notice.', 'priority' => 'low',
            'role_ids' => [$staffRole->id], 'depot_ids' => [1]];
        $id = $this->postJson('/notifications/manage', $payload)->assertCreated()->json('id');
        $this->postJson('/notifications/manage/'.$id.'/publish')->assertOk();
        $message = AppNotification::firstOrFail();
        $message->update(['status' => 'failed', 'attempts' => 1, 'error' => 'No token']);
        Queue::fake();
        $this->postJson('/notifications/manage/'.$id.'/retry')->assertOk();
        $this->assertDatabaseCount('app_notifications', 1);
        $this->assertSame('pending', $message->fresh()->status);
        Queue::assertPushed(DeliverAppNotification::class, 1);
    }
}
