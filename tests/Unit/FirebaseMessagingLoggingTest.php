<?php

namespace Tests\Unit;

use App\Services\FirebaseMessaging;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class FirebaseMessagingLoggingTest extends TestCase
{
    private ?string $credentialsFile = null;

    protected function tearDown(): void
    {
        if ($this->credentialsFile) unlink($this->credentialsFile);
        parent::tearDown();
    }

    public function test_success_logs_recipient_name_and_code_without_exposing_them_in_push_data(): void
    {
        $this->configureFirebase();
        Http::fake(['fcm.googleapis.com/*' => Http::response(['name' => 'projects/test/messages/123'], 200)]);
        Log::spy();

        $response = app(FirebaseMessaging::class)->send('private-device-token', 'Roster updated', 'Duty changed',
            ['type' => 'trip_driver_change', 'roster_id' => 42], 'driver',
            ['user_id' => 1467, 'user_name' => 'Driver One', 'user_code' => 'DRV1467']);

        $this->assertTrue($response->successful());
        Http::assertSent(fn ($request) => ! array_key_exists('user_name', $request['message']['data'])
            && ! array_key_exists('user_code', $request['message']['data']));
        Log::shouldHaveReceived('info')->with('Firebase notification send started.', Mockery::on(fn ($context) =>
            $this->safeContext($context) && $this->recipientContext($context)))->once();
        Log::shouldHaveReceived('info')->with('Firebase notification accepted.', Mockery::on(fn ($context) =>
            $this->safeContext($context) && $this->recipientContext($context) && $context['http_status'] === 200
                && $context['message_id'] === 'projects/test/messages/123'))->once();
    }

    public function test_firebase_rejection_logs_status_without_device_token(): void
    {
        $this->configureFirebase();
        Http::fake(['fcm.googleapis.com/*' => Http::response(['error' => ['status' => 'NOT_FOUND']], 404)]);
        Log::spy();

        $response = app(FirebaseMessaging::class)->send('private-device-token', 'Roster updated', 'Duty changed', [], 'driver',
            ['user_id' => 1467, 'user_name' => 'Driver One', 'user_code' => 'DRV1467']);

        $this->assertFalse($response->successful());
        Log::shouldHaveReceived('warning')->with('Firebase notification rejected.', Mockery::on(fn ($context) =>
            $this->safeContext($context) && $this->recipientContext($context) && $context['http_status'] === 404
                && $context['firebase_status'] === 'NOT_FOUND'))->once();
    }

    public function test_configuration_exception_is_logged_and_rethrown(): void
    {
        config(['services.firebase.apps.driver.credentials' => 'missing-credentials.json']);
        Log::spy();

        try {
            app(FirebaseMessaging::class)->send('private-device-token', 'Roster updated', 'Duty changed', [], 'driver',
                ['user_id' => 1467, 'user_name' => 'Driver One', 'user_code' => 'DRV1467']);
            $this->fail('Expected missing Firebase credentials to throw.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('credentials', $exception->getMessage());
        }
        Log::shouldHaveReceived('error')->with('Firebase notification send failed.', Mockery::on(fn ($context) =>
            $this->safeContext($context) && $this->recipientContext($context)
                && $context['exception'] === RuntimeException::class
                && $context['reason'] === 'credentials_unreadable'))->once();
    }

    public function test_relative_credentials_path_resolves_from_project_root_when_web_working_directory_differs(): void
    {
        $this->credentialsFile = tempnam(base_path(), 'firebase-test-');
        file_put_contents($this->credentialsFile, json_encode(['client_email' => 'test@example.com', 'private_key' => 'unused']));
        config(['services.firebase.apps.driver.credentials' => basename($this->credentialsFile),
            'services.firebase.apps.driver.project_id' => 'test']);
        Cache::put('firebase_access_token_'.sha1('driver|test|test@example.com'), 'test-access-token', 60);
        Http::fake(['fcm.googleapis.com/*' => Http::response(['name' => 'projects/test/messages/123'], 200)]);
        $originalDirectory = getcwd();

        try {
            chdir(public_path());
            $response = app(FirebaseMessaging::class)->send('private-device-token', 'Roster updated', 'Duty changed', [], 'driver');
            $this->assertTrue($response->successful());
        } finally {
            chdir($originalDirectory);
        }
    }

    private function configureFirebase(): void
    {
        $this->credentialsFile = tempnam(sys_get_temp_dir(), 'firebase-test-');
        file_put_contents($this->credentialsFile, json_encode(['client_email' => 'test@example.com', 'private_key' => 'unused']));
        config(['services.firebase.apps.driver.credentials' => $this->credentialsFile,
            'services.firebase.apps.driver.project_id' => 'test']);
        Cache::put('firebase_access_token_'.sha1('driver|test|test@example.com'), 'test-access-token', 60);
    }

    private function safeContext(array $context): bool
    {
        return $context['app_type'] === 'driver'
            && $context['token_fingerprint'] === substr(hash('sha256', 'private-device-token'), 0, 12)
            && ! str_contains(json_encode($context), 'private-device-token');
    }

    private function recipientContext(array $context): bool
    {
        return $context['user_id'] === 1467 && $context['user_name'] === 'Driver One'
            && $context['user_code'] === 'DRV1467';
    }
}
