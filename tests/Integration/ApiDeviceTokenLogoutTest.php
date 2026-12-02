<?php

namespace Tests\Integration;

use App\Models\User;
use App\Models\UserDeviceToken;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ApiDeviceTokenLogoutTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'activitylog.enabled' => false]);
        DB::purge('sqlite');
        (require database_path('migrations/0001_01_01_000000_create_users_table.php'))->up();
        (require database_path('migrations/2026_05_12_031408_create_permission_tables.php'))->up();
        (require database_path('migrations/2026_06_06_000001_create_personal_access_tokens_table.php'))->up();
        (require database_path('migrations/2026_07_10_000001_create_user_device_tokens_table.php'))->up();
        (require database_path('migrations/2026_07_31_000004_add_app_type_to_user_device_tokens.php'))->up();
        (require database_path('migrations/2026_12_02_000003_link_device_tokens_to_api_sessions.php'))->up();
        foreach (['driver_profiles', 'controller_profiles', 'supervisor_profiles', 'staff_profiles',
            'driver_documents', 'controller_documents', 'supervisor_documents'] as $table) {
            Schema::create($table, function (Blueprint $blueprint) {
                $blueprint->id();
                $blueprint->unsignedBigInteger('user_id');
            });
        }
        Role::findOrCreate('Driver', 'web');
        Role::findOrCreate('Supervisor', 'web');
    }

    public function test_logout_removes_only_current_app_session_token_without_fcm_parameter(): void
    {
        $driver = User::factory()->create(['is_active' => true]);
        $driver->assignRole('Driver');
        $supervisor = User::factory()->create(['is_active' => true]);
        $supervisor->assignRole('Supervisor');
        $driverAccess = $driver->createToken('Driver App', ['type:driver']);
        $operationsAccess = $supervisor->createToken('Operations App', ['type:supervisor']);
        $this->device($driver, 'driver-fcm', 'driver', $driverAccess->accessToken->id);
        $this->device($supervisor, 'operations-fcm', 'operations', $operationsAccess->accessToken->id);

        $this->withToken($driverAccess->plainTextToken)->postJson('/api/v1/logout')->assertOk();

        $this->assertFalse(UserDeviceToken::where('token', 'driver-fcm')->exists());
        $this->assertTrue(UserDeviceToken::where('token', 'operations-fcm')->exists());
        $this->assertFalse($driver->tokens()->whereKey($driverAccess->accessToken->id)->exists());
        $this->assertTrue($supervisor->tokens()->whereKey($operationsAccess->accessToken->id)->exists());
    }

    public function test_login_links_fcm_token_to_session_for_logout_cleanup(): void
    {
        $driver = User::factory()->create(['code' => 'DRV-LOGIN', 'password' => '123456', 'is_active' => true]);
        $driver->assignRole('Driver');

        $accessToken = $this->postJson('/api/v1/login', ['phone' => 'DRV-LOGIN', 'passcode' => '123456',
            'type' => 'driver', 'fcm_token' => 'login-fcm', 'platform' => 'android'])
            ->assertOk()->json('data.access_token');
        $this->assertSame($driver->tokens()->sole()->id,
            UserDeviceToken::where('token', 'login-fcm')->value('personal_access_token_id'));

        $this->withToken($accessToken)->postJson('/api/v1/logout')->assertOk();
        $this->assertFalse(UserDeviceToken::where('token', 'login-fcm')->exists());
    }

    public function test_device_token_registered_after_login_is_removed_on_logout(): void
    {
        $driver = User::factory()->create(['is_active' => true]);
        $driver->assignRole('Driver');
        $access = $driver->createToken('Driver App', ['type:driver']);

        $this->withToken($access->plainTextToken)->putJson('/api/v1/device-token',
            ['fcm_token' => 'refreshed-fcm', 'platform' => 'android'])->assertOk();
        $this->assertSame($access->accessToken->id,
            UserDeviceToken::where('token', 'refreshed-fcm')->value('personal_access_token_id'));

        $this->postJson('/api/v1/logout')->assertOk();
        $this->assertFalse(UserDeviceToken::where('token', 'refreshed-fcm')->exists());
    }

    public function test_explicit_fcm_token_removes_legacy_registration_only_for_current_app(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('Supervisor');
        $access = $user->createToken('Operations App', ['type:supervisor']);
        $this->device($user, 'legacy-operations-fcm', 'operations', null);
        $this->device($user, 'driver-fcm', 'driver', null);

        $this->withToken($access->plainTextToken)->postJson('/api/v1/logout',
            ['fcm_token' => 'legacy-operations-fcm'])->assertOk();

        $this->assertFalse(UserDeviceToken::where('token', 'legacy-operations-fcm')->exists());
        $this->assertTrue(UserDeviceToken::where('token', 'driver-fcm')->exists());
    }

    public function test_dual_role_user_logout_keeps_other_app_registration(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole(['Driver', 'Supervisor']);
        $driverAccess = $user->createToken('Driver App', ['type:driver']);
        $operationsAccess = $user->createToken('Operations App', ['type:supervisor']);
        $this->device($user, 'dual-driver-fcm', 'driver', $driverAccess->accessToken->id);
        $this->device($user, 'dual-operations-fcm', 'operations', $operationsAccess->accessToken->id);

        $this->withToken($operationsAccess->plainTextToken)->postJson('/api/v1/logout',
            ['fcm_token' => 'dual-driver-fcm'])->assertOk();

        $this->assertTrue(UserDeviceToken::where('token', 'dual-driver-fcm')->exists());
        $this->assertFalse(UserDeviceToken::where('token', 'dual-operations-fcm')->exists());
    }

    private function device(User $user, string $token, string $appType, ?int $accessTokenId): void
    {
        UserDeviceToken::create(['user_id' => $user->id, 'token' => $token,
            'token_hash' => hash('sha256', $token), 'app_type' => $appType,
            'personal_access_token_id' => $accessTokenId]);
    }
}
