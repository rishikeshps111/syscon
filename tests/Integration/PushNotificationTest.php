<?php

namespace Tests\Integration;

use App\Http\Middleware\TrackStaffUserLog;
use App\Jobs\DeliverAppNotification;
use App\Models\AppNotification;
use App\Models\SalaryRevision;
use App\Models\SalaryTemplate;
use App\Http\Controllers\SalaryProcessingController;
use App\Models\User;
use App\Services\SalaryTemplateChangeNotifier;
use App\Support\SalaryComponents;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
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

    public function test_new_payroll_uses_template_amount_instead_of_employee_value_or_published_revision(): void
    {
        DB::table('salary_template_items')->where('salary_template_id', 1)->update(['amount' => 12000]);
        DB::table('user_salary_component_values')->where('user_id', $this->staff->id)->update(['amount' => 11000]);
        $revision = SalaryRevision::create(['type' => 'percentage', 'effective_month' => '2026-12-01',
            'status' => 'published', 'created_by' => $this->actor->id, 'published_at' => now()]);
        $revision->items()->create(['user_id' => $this->staff->id, 'salary_component_id' => 1,
            'old_amount' => 11000, 'new_amount' => 13000]);

        $method = new \ReflectionMethod(SalaryProcessingController::class, 'salarySplit');
        $split = $method->invoke(new SalaryProcessingController(), $this->staff, 'Staff');

        $this->assertCount(1, $split);
        $this->assertSame(12000.0, $split[0]['amount']);
    }

    public function test_new_payroll_uses_matching_designation_template_for_shared_component(): void
    {
        DB::table('designations')->insert(['id' => 2, 'name' => 'Manager']);
        DB::table('salary_templates')->insert(['id' => 2, 'role_id' => Role::findByName('Staff', 'web')->id,
            'designation_id' => 2]);
        DB::table('salary_template_items')->insert(['salary_template_id' => 2, 'salary_component_id' => 1,
            'amount' => 18000]);
        $other = User::factory()->create();
        $other->assignRole('Staff');
        DB::table('staff_profiles')->insert(['user_id' => $other->id, 'depot_id' => 1, 'designation_id' => 2]);

        $method = new \ReflectionMethod(SalaryProcessingController::class, 'salarySplit');

        $this->assertSame(10000.0, $method->invoke(new SalaryProcessingController(), $this->staff, 'Staff')[0]['amount']);
        $this->assertSame(18000.0, $method->invoke(new SalaryProcessingController(), $other, 'Staff')[0]['amount']);
        DB::table('staff_profiles')->where('user_id', $other->id)->update(['designation_id' => 999]);
        $this->assertSame([], $method->invoke(new SalaryProcessingController(), $other->fresh(), 'Staff'));
    }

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

    public function test_manual_notification_deduplicates_group_and_specific_user_and_sends_immediately(): void
    {
        $staffRole = Role::findByName('Staff', 'web');
        $payload = ['title' => 'Update', 'message' => 'Please read this notice.', 'priority' => 'high',
            'role_ids' => [$staffRole->id], 'designation_ids' => [1], 'depot_ids' => [1],
            'user_ids' => [$this->staff->id]];
        \App\Models\UserDeviceToken::create(['user_id' => $this->staff->id,
            'app_type' => 'operations', 'token' => 'staff-token']);
        $this->mock(\App\Services\FirebaseMessaging::class)->shouldReceive('send')->once()
            ->withArgs(fn ($token, $title, $body, $data, $appType) =>
                $token === 'staff-token' && $title === 'Update'
                && $body === 'Please read this notice.' && $appType === 'operations')
            ->andReturn(new \Illuminate\Http\Client\Response(new \GuzzleHttp\Psr7\Response(200, [], '{}')));
        $this->postJson('/notifications/manage/preview', $payload)->assertOk()->assertJsonPath('recipient_count', 1);
        $id = $this->postJson('/notifications/manage', $payload)->assertCreated()->json('id');
        $this->postJson('/notifications/manage/'.$id.'/publish')->assertOk();
        $this->assertDatabaseCount('app_notifications', 1);
        $this->assertSame('high', AppNotification::firstOrFail()->priority);
        $this->assertSame('sent', AppNotification::sole()->status);
        Queue::assertNothingPushed();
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
        foreach ([[$this->staff, 'staff-token'], [$other, 'other-token']] as [$user, $token]) {
            \App\Models\UserDeviceToken::create(['user_id' => $user->id,
                'app_type' => 'operations', 'token' => $token]);
        }
        $this->mock(\App\Services\FirebaseMessaging::class)->shouldReceive('send')->twice()
            ->andReturn(new \Illuminate\Http\Client\Response(new \GuzzleHttp\Psr7\Response(200, [], '{}')));
        $this->postJson('/notifications/manage/preview', $payload)->assertOk()->assertJsonPath('recipient_count', 2);
        $id = $this->postJson('/notifications/manage', $payload)->assertCreated()->json('id');
        $this->actor->revokePermissionTo('notifications.publish');
        $this->postJson('/notifications/manage/'.$id.'/publish')->assertForbidden();
        $this->assertDatabaseCount('app_notifications', 0);
        $this->actor->givePermissionTo('notifications.publish');
        $this->postJson('/notifications/manage/'.$id.'/publish')->assertOk();
        $this->assertEqualsCanonicalizing([$this->staff->id, $other->id], AppNotification::pluck('user_id')->all());
    }

    public function test_manual_notification_targets_only_active_token_users_and_sends_to_both_apps(): void
    {
        $inactive = User::factory()->create(['is_active' => false]);
        $withoutToken = User::factory()->create(['is_active' => true]);
        foreach ([[$this->staff, 'staff-driver', 'driver'], [$this->staff, 'staff-operations', 'operations'],
            [$inactive, 'inactive-token', 'operations']] as [$user, $token, $appType]) {
            \App\Models\UserDeviceToken::create(['user_id' => $user->id, 'app_type' => $appType, 'token' => $token]);
        }
        $this->mock(\App\Services\FirebaseMessaging::class)->shouldReceive('send')->twice()
            ->withArgs(fn ($token, $title, $body, $data, $appType) =>
                in_array($token, ['staff-driver', 'staff-operations'], true)
                && $appType === ($token === 'staff-driver' ? 'driver' : 'operations'))
            ->andReturn(new \Illuminate\Http\Client\Response(new \GuzzleHttp\Psr7\Response(200, [], '{}')));
        $payload = ['title' => 'Update', 'message' => 'Read this notice.', 'priority' => 'high',
            'user_ids' => [$this->staff->id, $inactive->id, $withoutToken->id]];

        $this->postJson('/notifications/manage/preview', $payload)->assertOk()->assertJsonPath('recipient_count', 1);
        $id = $this->postJson('/notifications/manage', $payload)->assertCreated()->json('id');
        $this->postJson('/notifications/manage/'.$id.'/publish')->assertOk();

        $this->assertDatabaseCount('app_notifications', 2);
        $this->assertSame(1, (int) DB::table('notification_batches')->where('id', $id)->value('recipient_count'));
        $this->assertEqualsCanonicalizing(['driver', 'operations'],
            AppNotification::all()->pluck('payload')->map(fn ($payload) => $payload['app_type'])->all());
        $this->assertTrue(AppNotification::get()->every(fn ($notification) =>
            $notification->user_id === $this->staff->id && $notification->status === 'sent'));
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
        \App\Models\UserDeviceToken::create(['user_id' => $this->staff->id,
            'app_type' => 'operations', 'token' => 'staff-token']);
        $this->mock(\App\Services\FirebaseMessaging::class)->shouldReceive('send')->once()
            ->andReturn(new \Illuminate\Http\Client\Response(new \GuzzleHttp\Psr7\Response(503, [], '{}')));
        $staffRole = Role::findByName('Staff', 'web');
        $payload = ['title' => 'Update', 'message' => 'Read this notice.', 'priority' => 'low',
            'role_ids' => [$staffRole->id], 'depot_ids' => [1]];
        $id = $this->postJson('/notifications/manage', $payload)->assertCreated()->json('id');
        $this->postJson('/notifications/manage/'.$id.'/publish')->assertOk();
        $message = AppNotification::firstOrFail();
        $this->assertSame('failed', $message->status);
        Queue::fake();
        $this->postJson('/notifications/manage/'.$id.'/retry')->assertOk();
        $this->assertDatabaseCount('app_notifications', 1);
        $this->assertSame('pending', $message->fresh()->status);
        Queue::assertPushed(DeliverAppNotification::class, 1);
    }

    public function test_template_increase_sends_same_amount_to_all_active_token_users_in_both_apps(): void
    {
        $matching = User::factory()->create(['is_active' => true]);
        $matching->assignRole('Staff');
        DB::table('staff_profiles')->insert(['user_id' => $matching->id, 'depot_id' => 1, 'designation_id' => 1]);
        $driver = User::factory()->create(['is_active' => true]);
        $driver->assignRole('Driver');
        $inactive = User::factory()->create(['is_active' => false]);
        $withoutToken = User::factory()->create(['is_active' => true]);
        foreach ([[$matching, 'staff-driver-token', 'driver'], [$matching, 'staff-operations-token', 'operations'],
            [$this->staff, 'overridden-token', 'operations'], [$driver, 'unrelated-token', 'driver'],
            [$inactive, 'inactive-token', 'operations']] as [$user, $token, $app]) {
            \App\Models\UserDeviceToken::create(['user_id' => $user->id, 'app_type' => $app, 'token' => $token]);
        }
        $firebase = $this->mock(\App\Services\FirebaseMessaging::class);
        $firebase->shouldReceive('send')->times(4)->withArgs(fn ($token, $title, $body, $data, $appType) =>
            in_array($token, ['staff-driver-token', 'staff-operations-token', 'overridden-token', 'unrelated-token'], true)
            && $title === 'SalaryUpdate' && $body === 'You have increment of ₹1,000.00'
            && $data['type'] === 'salary_template_change'
            && (in_array($token, ['staff-driver-token', 'unrelated-token'], true) ? $appType === 'driver' : $appType === 'operations'))
            ->andReturn(new \Illuminate\Http\Client\Response(new \GuzzleHttp\Psr7\Response(200, [], '{}')));

        $template = SalaryTemplate::with('items')->findOrFail(1);
        $notifier = app(SalaryTemplateChangeNotifier::class);
        $notifier->send($template, $notifier->earningIncrease($template, [1 => 11000]));

        $this->assertDatabaseCount('app_notifications', 4);
        $this->assertEqualsCanonicalizing([$matching->id, $matching->id, $this->staff->id, $driver->id], AppNotification::pluck('user_id')->all());
        $this->assertEqualsCanonicalizing(['driver', 'operations', 'driver', 'operations'],
            AppNotification::all()->pluck('payload')->map(fn ($payload) => $payload['app_type'])->all());
        $this->assertFalse(AppNotification::where('user_id', $inactive->id)->exists());
        $this->assertFalse(AppNotification::where('user_id', $withoutToken->id)->exists());
        Queue::assertNothingPushed();
    }

    public function test_template_change_records_failed_delivery_without_undoing_notification(): void
    {
        $matching = User::factory()->create(['is_active' => true]);
        $matching->assignRole('Staff');
        DB::table('staff_profiles')->insert(['user_id' => $matching->id, 'depot_id' => 1, 'designation_id' => 1]);
        \App\Models\UserDeviceToken::create(['user_id' => $matching->id, 'app_type' => 'operations', 'token' => 'staff-token']);
        $this->mock(\App\Services\FirebaseMessaging::class)->shouldReceive('send')->once()
            ->andReturn(new \Illuminate\Http\Client\Response(new \GuzzleHttp\Psr7\Response(503, [], '{}')));

        $template = SalaryTemplate::with('items')->findOrFail(1);
        $notifier = app(SalaryTemplateChangeNotifier::class);
        $notifier->send($template, $notifier->earningIncrease($template, [1 => 11000]));

        $this->assertSame('failed', AppNotification::sole()->status);
        $this->assertSame(1, AppNotification::sole()->attempts);
    }

    public function test_updating_salary_template_saves_amount_and_sends_push_after_commit(): void
    {
        Schema::table('designations', fn (Blueprint $table) => $table->string('role_type')->nullable());
        DB::table('designations')->where('id', 1)->update(['role_type' => 'Staff']);
        Schema::create('salary_component_assignments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('salary_component_id');
            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('designation_id');
            $table->timestamps();
        });
        DB::table('salary_component_assignments')->insert(['salary_component_id' => 1,
            'role_id' => Role::findByName('Staff')->id, 'designation_id' => 1]);
        $this->actor->givePermissionTo(Permission::create(['name' => 'salary-templates.edit',
            'guard_name' => 'web', 'group_name' => 'Salary Templates']));
        $matching = User::factory()->create(['is_active' => true]);
        $matching->assignRole('Staff');
        DB::table('staff_profiles')->insert(['user_id' => $matching->id, 'depot_id' => 1, 'designation_id' => 1]);
        \App\Models\UserDeviceToken::create(['user_id' => $matching->id, 'app_type' => 'operations', 'token' => 'staff-token']);
        $firebase = $this->mock(\App\Services\FirebaseMessaging::class);
        $firebase->shouldReceive('send')->once()->andReturn(new \Illuminate\Http\Client\Response(
            new \GuzzleHttp\Psr7\Response(200, [], '{"name":"sent"}')));
        Log::spy();

        $this->putJson('/salary-templates/1', ['role_id' => Role::findByName('Staff')->id,
            'designation_id' => 1, 'components' => [1 => 11000]])->assertRedirect();
        $this->putJson('/salary-templates/1', ['role_id' => Role::findByName('Staff')->id,
            'designation_id' => 1, 'components' => [1 => 11000]])->assertRedirect();

        $this->assertSame(11000.0, (float) DB::table('salary_template_items')->where('salary_template_id', 1)->value('amount'));
        $this->assertSame('sent', AppNotification::sole()->status);
        $this->assertSame($matching->id, AppNotification::sole()->user_id);
        $this->assertSame('SalaryUpdate', AppNotification::sole()->title);
        $this->assertSame('You have increment of ₹1,000.00', AppNotification::sole()->body);
        Queue::assertNothingPushed();
        Log::shouldHaveReceived('info')->with('Salary template notification finished.',
            \Mockery::on(fn ($context) => $context['user_id'] === $matching->id
                && $context['user_name'] === $matching->name && $context['user_code'] === $matching->code
                && $context['app_type'] === 'operations' && $context['status'] === 'sent'))->once();
    }

    public function test_template_change_detection_ignores_identical_values_but_detects_amounts_and_designation(): void
    {
        $template = SalaryTemplate::with('items')->findOrFail(1);
        $notifier = app(SalaryTemplateChangeNotifier::class);

        $this->assertFalse($notifier->hasChanged($template, $template->role_id, 1, [1 => '10000.00']));
        $this->assertTrue($notifier->hasChanged($template, $template->role_id, 1, [1 => 11000]));
        $this->assertTrue($notifier->hasChanged($template, $template->role_id, 2, [1 => 10000]));
    }

    public function test_template_decrease_and_deduction_change_use_general_message(): void
    {
        $matching = User::factory()->create(['is_active' => true]);
        $matching->assignRole('Staff');
        DB::table('staff_profiles')->insert(['user_id' => $matching->id, 'depot_id' => 1, 'designation_id' => 1]);
        \App\Models\UserDeviceToken::create(['user_id' => $matching->id, 'app_type' => 'operations', 'token' => 'staff-token']);
        DB::table('salary_components')->insert(['id' => 2, 'component_name' => 'Tax', 'type' => 'deduction']);
        DB::table('salary_template_items')->insert(['salary_template_id' => 1, 'salary_component_id' => 2, 'amount' => 100]);
        $template = SalaryTemplate::with('items')->findOrFail(1);
        $notifier = app(SalaryTemplateChangeNotifier::class);

        $this->assertSame(0.0, $notifier->earningIncrease($template, [1 => 9000, 2 => 100]));
        $this->assertSame(0.0, $notifier->earningIncrease($template, [1 => 10000, 2 => 200]));
        $this->assertSame(1000.0, $notifier->earningIncrease($template, [1 => 11000, 2 => 200]));
        $this->mock(\App\Services\FirebaseMessaging::class)->shouldReceive('send')->once()
            ->andReturn(new \Illuminate\Http\Client\Response(new \GuzzleHttp\Psr7\Response(200, [], '{}')));
        $notifier->send($template, $notifier->earningIncrease($template, [1 => 10000, 2 => 200]));
        $this->assertSame('Your salary template was updated.', AppNotification::sole()->body);
    }

    public function test_template_increase_uses_template_amount_even_with_individual_revision(): void
    {
        $template = SalaryTemplate::with('items')->findOrFail(1);
        $this->assertSame(1000.0, app(SalaryTemplateChangeNotifier::class)->earningIncrease(
            $template, [1 => 11000]));
    }
}
