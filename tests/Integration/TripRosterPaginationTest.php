<?php

namespace Tests\Integration;

use App\Http\Middleware\TrackStaffUserLog;
use App\Models\{AppNotification, ControllerProfile, Route as RouteModel, SupervisorProfile, Trip, TripSheet, TripSheetEntry, User, UserDeviceToken, Vehicle};
use App\Services\FirebaseMessaging;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Tests\Support\TripAssignmentTestCase;

class TripRosterPaginationTest extends TripAssignmentTestCase
{
    private Trip $trip;

    protected function createSchema(): void
    {
        parent::createSchema();
        Schema::create('depots', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });
        Schema::create('routes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('district_id')->nullable();
            $table->string('route_name');
            $table->string('route_code')->nullable();
            $table->unsignedBigInteger('start_point_id');
            $table->unsignedBigInteger('end_point_id');
            $table->string('status');
            $table->timestamps();
        });
        Schema::create('route_stops', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('route_id');
            $table->unsignedBigInteger('location_id')->nullable();
            $table->string('name')->nullable();
            $table->integer('position');
            $table->timestamps();
        });
        Schema::create('trip_sheet_entry_stop_times', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_sheet_entry_id');
            $table->integer('sequence_no');
        });
        Schema::table('trips', function (Blueprint $table) {
            $table->string('code')->nullable();
            $table->unsignedBigInteger('vehicle_classification_id')->nullable();
            $table->unsignedBigInteger('route_id')->nullable();
        });
        Schema::create('trip_sheet_entry_dors', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('trip_sheet_entry_id');
        });
        Schema::table('trip_sheet_entries', function (Blueprint $table) {
            $table->string('code')->nullable();
            $table->string('service_code')->nullable();
            $table->integer('trip_order_sequence_no')->nullable();
            $table->time('departure_time')->nullable();
        });
        Schema::table('vehicles', fn (Blueprint $table) => $table->unsignedBigInteger('vehicle_classification_id')->nullable());
        Schema::create('controller_profiles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('depot_id');
            $table->timestamps();
        });
        Schema::create('user_device_tokens', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('app_type');
            $table->string('token');
            $table->timestamps();
        });
        Schema::create('app_notifications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('notification_batch_id')->nullable();
            $table->string('type');
            $table->string('title');
            $table->text('body');
            $table->string('priority');
            $table->text('payload')->nullable();
            $table->string('dedupe_key')->unique();
            $table->string('status')->default('pending');
            $table->integer('attempts')->default(0);
            $table->text('error')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(TrackStaffUserLog::class);
        $permission = Permission::create(['name' => 'rosters.create', 'guard_name' => 'web', 'group_name' => 'Roster']);
        $this->supervisor->givePermissionTo($permission);
        $this->actingAs($this->supervisor, 'web');
        $this->trip = $this->entry->sheet->trip;
        $this->trip->update(['code' => 'TRP2026#0056', 'vehicle_classification_id' => 3]);
        $this->entry->update(['code' => 'TRP2026#0056-0001', 'service_code' => 'ES01', 'trip_order_sequence_no' => null]);
    }

    private function urlFor(string $suffix = 'rows', array $query = [], ?Trip $trip = null): string
    {
        return '/trips/'.($trip ?? $this->trip)->id.'/roster/'.$suffix.($query ? '?'.http_build_query($query) : '');
    }

    private function entryOn(string $date, ?int $sequence, string $service = 'ES01', ?Trip $trip = null): TripSheetEntry
    {
        $trip ??= $this->trip;
        $sheet = $trip->sheets()->firstOrCreate(['date' => $date], ['status' => 'pending']);
        return TripSheetEntry::create(['trip_sheet_id' => $sheet->id, 'status' => 'pending',
            'code' => 'ENTRY-'.(TripSheetEntry::max('id') + 1), 'service_code' => $service, 'trip_order_sequence_no' => $sequence]);
    }

    public function test_today_trips_searches_service_code_without_changing_day_counts(): void
    {
        $matching = $this->entryOn('2026-09-08', 1, 'ES42');
        $this->entryOn('2026-09-08', 2, 'AB77');
        $this->entryOn('2026-09-09', 3, 'ES43');

        $url = '/api/v1/trips/today';
        $this->getJson($url.'?search=%20es4%20')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $matching->id)
            ->assertJsonPath('data.0.service_code', 'ES42')
            ->assertJsonPath('meta.total_count', 3);
        $this->getJson($url.'?search=missing')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($url.'?search=%20%20')->assertOk()->assertJsonCount(3, 'data');
    }

    public function test_today_views_show_yesterday_unfinished_and_only_today_overdue_unstarted_trips(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-09-09 12:00:00'));
        $yesterday = $this->entryOn('2026-09-08', 1, 'ES10');
        $yesterday->update(['status' => 'initial_verification_completed']);
        $completed = $this->entryOn('2026-09-08', 2, 'ES11');
        $completed->update(['status' => 'verification_completed']);
        $cancelled = $this->entryOn('2026-09-08', 3, 'ES12');
        $cancelled->update(['status' => 'cancelled']);
        $late = $this->entryOn('2026-09-09', 4, 'ES20');
        $late->update(['departure_time' => '09:59:00']);
        $boundary = $this->entryOn('2026-09-09', 5, 'ES21');
        $boundary->update(['departure_time' => '10:00:00']);
        $started = $this->entryOn('2026-09-09', 6, 'ES22');
        $started->update(['departure_time' => '08:00:00', 'actual_start_time' => '08:30:00']);
        $late->rosters()->attach($this->roster);
        $yesterday->rosters()->attach($this->roster);

        $this->getJson('/api/v1/trips/today')->assertOk()->assertJsonCount(3, 'data');
        $this->getJson('/api/v1/trips/today?view=yesterday_pending')->assertOk()
            ->assertJsonCount(2, 'data')->assertJsonPath('meta.total_count', 2)
            ->assertJsonPath('meta.date', '08 Sep 2026');
        $this->getJson('/api/v1/trips/today?view=delayed')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $late->id)
            ->assertJsonPath('meta.total_count', 1);
        \Laravel\Sanctum\Sanctum::actingAs($this->oldDriver->user);
        $this->getJson('/api/v1/driver/trips/today?view=yesterday_pending')->assertOk()
            ->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/driver/trips/today?view=delayed')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $late->id);
        $this->getJson('/api/v1/trips/today?view=invalid')->assertUnprocessable()->assertJsonValidationErrors('view');

        \Laravel\Sanctum\Sanctum::actingAs($this->supervisor);
        $this->travelTo(\Carbon\Carbon::parse('2026-09-10 00:05:00'));
        $newToday = $this->entryOn('2026-09-10', 7, 'ES30');
        $this->getJson('/api/v1/trips/today')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $newToday->id);
        $this->getJson('/api/v1/trips/today?view=yesterday_pending')->assertOk()
            ->assertJsonCount(3, 'data');
        $this->getJson('/api/v1/trips/today?view=delayed')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_trip_api_shows_destination_depot_outside_users_depot(): void
    {
        \Illuminate\Support\Facades\DB::table('depots')->insert([
            ['id' => 1, 'name' => 'Origin Depot'],
            ['id' => 2, 'name' => 'Destination Depot'],
        ]);
        $route = RouteModel::create([
            'district_id' => 1,
            'route_name' => 'Origin to Destination',
            'start_point_id' => 1,
            'end_point_id' => 2,
        ]);
        $this->trip->update(['route_id' => $route->id]);
        $otherTrip = Trip::create([
            'depot_id' => 2, 'from_depot_id' => 2, 'to_depot_id' => 1,
            'trip_side' => 'both', 'is_active' => true, 'route_id' => $route->id,
        ]);
        $otherSheet = TripSheet::create(['trip_id' => $otherTrip->id, 'date' => '2026-09-08', 'status' => 'pending']);
        $inaccessible = TripSheetEntry::create(['trip_sheet_id' => $otherSheet->id, 'status' => 'pending']);

        $this->getJson('/api/v1/trips/today')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.ending_point', 'Destination Depot');
        $this->getJson('/api/v1/trips/'.$this->entry->id)->assertOk()
            ->assertJsonPath('data.ending_point', 'Destination Depot');
        $this->getJson('/api/v1/trips/'.$inaccessible->id)->assertNotFound();

        \Laravel\Sanctum\Sanctum::actingAs($this->oldDriver->user);
        $this->getJson('/api/v1/driver/trips/today')->assertOk()
            ->assertJsonPath('data.0.ending_point', 'Destination Depot');
        $this->getJson('/api/v1/driver/trips/'.$this->entry->id)->assertOk()
            ->assertJsonPath('data.ending_point', 'Destination Depot');
        $this->getJson('/api/v1/driver/trips/'.$inaccessible->id)->assertNotFound();
    }

    public function test_delay_push_sends_every_overdue_trip_to_its_depot_on_each_web_run(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-09-09 12:15:00'));
        $late = $this->entryOn('2026-09-09', 1, 'ES20');
        $late->update(['departure_time' => '10:00:00']);
        $veryLate = $this->entryOn('2026-09-09', 2, 'ES21');
        $veryLate->update(['departure_time' => '05:00:00']);
        $this->entryOn('2026-09-09', 3, 'ES22')->update(['departure_time' => '10:15:00']);
        $this->entryOn('2026-09-09', 4, 'ES23')->update(['departure_time' => '09:00:00', 'actual_start_time' => '09:30:00']);
        $this->entryOn('2026-09-09', 5, 'ES24')->update(['departure_time' => '08:00:00', 'status' => 'verification_completed']);
        $this->entryOn('2026-09-09', 6, 'ES25')->update(['departure_time' => '08:00:00', 'status' => 'cancelled']);
        $otherTrip = Trip::create(['depot_id' => 2, 'from_depot_id' => 2, 'to_depot_id' => 1,
            'trip_side' => 'both', 'is_active' => true]);
        $otherSheet = TripSheet::create(['trip_id' => $otherTrip->id, 'date' => '2026-09-09', 'status' => 'pending']);
        $otherLate = TripSheetEntry::create(['trip_sheet_id' => $otherSheet->id, 'status' => 'pending',
            'service_code' => 'ES30', 'departure_time' => '08:00:00']);
        $otherDepot = User::factory()->create(['is_active' => true]);
        $otherDepot->assignRole('Supervisor');
        SupervisorProfile::create(['user_id' => $otherDepot->id, 'depot_id' => 2]);
        $controller = User::factory()->create(['is_active' => true]);
        $controller->assignRole('Controller');
        ControllerProfile::create(['user_id' => $controller->id, 'depot_id' => 1]);
        foreach ([$this->supervisor, $controller, $otherDepot] as $user) {
            UserDeviceToken::create(['user_id' => $user->id, 'app_type' => 'operations', 'token' => 'token-'.$user->id]);
        }

        $calls = [];
        $this->mock(FirebaseMessaging::class)->shouldReceive('send')
            ->andReturnUsing(function ($token, $title, $body, $data, $appType) use (&$calls) {
                $calls[] = ['token' => $token, 'trip_id' => $data['trip_sheet_entry_id'], 'app' => $appType];
                return new \Illuminate\Http\Client\Response(new \GuzzleHttp\Psr7\Response(200, [], '{"name":"projects/test/messages/accepted"}'));
            });

        $url = route('system.trip-delay-notifications');
        $response = $this->getJson($url.'?trace_user='.$controller->id)->assertOk()->assertJsonPath('success', true)
            ->assertJsonPath('exit_code', 0);
        $this->assertStringContainsString('3 delayed trips, 5 recipient-trip pairs, 5 accepted by Firebase, 0 failed', $response->json('output'));
        $this->assertStringContainsString("User {$controller->id}: 2 matching trips, 1 operations-app tokens, 2 accepted by Firebase, 0 failed", $response->json('output'));
        $this->assertStringContainsString("Trace user {$controller->id}, trip {$late->id}", $response->json('output'));
        $this->assertStringContainsString('message ID projects/test/messages/accepted', $response->json('output'));
        $this->assertStringNotContainsString('token-'.$controller->id, $response->json('output'));
        $this->assertCount(5, $calls);
        $this->assertEqualsCanonicalizing([$late->id, $veryLate->id], collect($calls)
            ->where('token', 'token-'.$controller->id)->pluck('trip_id')->all());
        $this->assertSame([$otherLate->id], collect($calls)->where('token', 'token-'.$otherDepot->id)->pluck('trip_id')->all());
        $this->assertSame(['operations'], collect($calls)->pluck('app')->unique()->all());

        $this->getJson($url)->assertOk()->assertJsonPath('exit_code', 0);
        $this->assertCount(10, $calls);
        $this->assertSame(0, AppNotification::count());

        $this->travelTo(\Carbon\Carbon::parse('2026-09-10 01:30:00'));
        $this->getJson($url)->assertOk()->assertJsonPath('exit_code', 0);
        $this->assertCount(10, $calls);
    }

    public function test_delay_push_reports_missing_tokens_and_firebase_failures(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-09-09 12:15:00'));
        $this->entryOn('2026-09-09', 1, 'ES20')->update(['departure_time' => '10:00:00']);
        $controller = User::factory()->create(['is_active' => true]);
        $controller->assignRole('Controller');
        ControllerProfile::create(['user_id' => $controller->id, 'depot_id' => 1]);
        UserDeviceToken::create(['user_id' => $controller->id, 'app_type' => 'operations', 'token' => 'controller-token']);
        $this->mock(FirebaseMessaging::class)->shouldReceive('send')->once()
            ->andReturn(new \Illuminate\Http\Client\Response(new \GuzzleHttp\Psr7\Response(503, [], '{}')));

        $response = $this->getJson(route('system.trip-delay-notifications').'?trace_user='.$controller->id)->assertStatus(422)
            ->assertJsonPath('success', false)->assertJsonPath('exit_code', 1);
        $this->assertStringContainsString('no operations-app device token', $response->json('output'));
        $this->assertStringContainsString('Firebase rejected the alert', $response->json('output'));
        $this->assertStringContainsString("Trace user {$controller->id}", $response->json('output'));
        $this->assertStringContainsString('FCM rejected; HTTP 503', $response->json('output'));
        $this->assertStringContainsString('1 delayed trips, 2 recipient-trip pairs, 0 accepted by Firebase, 2 failed', $response->json('output'));
        $this->getJson(route('system.trip-delay-notifications').'?trace_user=0')
            ->assertUnprocessable()->assertJsonValidationErrors('trace_user');
    }

    public function test_delay_trace_reports_all_92_matches_and_counts_each_device_acceptance(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-09-09 12:15:00'));
        for ($index = 1; $index <= 92; $index++) {
            $this->entryOn('2026-09-09', $index, 'ES'.str_pad((string) $index, 2, '0', STR_PAD_LEFT))
                ->update(['departure_time' => '08:00:00']);
        }
        foreach (['first', 'second'] as $token) {
            UserDeviceToken::create(['user_id' => $this->supervisor->id, 'app_type' => 'operations', 'token' => $token]);
        }
        $this->mock(FirebaseMessaging::class)->shouldReceive('send')->times(184)
            ->andReturn(new \Illuminate\Http\Client\Response(new \GuzzleHttp\Psr7\Response(200, [], '{"name":"projects/test/messages/accepted"}')));

        $response = $this->getJson(route('system.trip-delay-notifications').'?trace_user='.$this->supervisor->id)
            ->assertOk()->assertJsonPath('exit_code', 0);
        $output = $response->json('output');
        $this->assertStringContainsString('92 delayed trips, 92 recipient-trip pairs, 184 accepted by Firebase, 0 failed', $output);
        $this->assertStringContainsString("User {$this->supervisor->id}: 92 matching trips, 2 operations-app tokens, 184 accepted by Firebase, 0 failed", $output);
        $this->assertSame(184, substr_count($output, "Trace user {$this->supervisor->id}, trip "));
    }

    public function test_today_trips_paginates_in_existing_order_and_keeps_day_counts(): void
    {
        $firstEntry = $this->entryOn('2026-09-08', 1, 'ES42');
        $secondEntry = $this->entryOn('2026-09-08', 2, 'ES43');
        $url = '/api/v1/trips/today?per_page=1';

        $first = $this->getJson($url)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 3)->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.total_count', 3);
        $second = $this->getJson($url.'&page=2')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.current_page', 2)->assertJsonPath('meta.total_count', 3);
        $third = $this->getJson($url.'&page=3')->assertOk()->assertJsonCount(1, 'data');
        $this->assertSame([$this->entry->id, $firstEntry->id, $secondEntry->id], [
            $first->json('data.0.id'), $second->json('data.0.id'), $third->json('data.0.id'),
        ]);
        $this->getJson($url.'&page=4')->assertOk()->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.total_count', 3);
        $this->getJson($url.'&per_page=101')->assertUnprocessable()->assertJsonValidationErrors('per_page');
    }

    public function test_today_trips_searches_vehicle_number_within_today_and_depot(): void
    {
        $vehicle = Vehicle::create(['depot_id' => 1, 'vehicle_no' => 'BUS-4721',
            'vehicle_code' => 'VEH-9021', 'status' => 'Active']);
        $matching = $this->entryOn('2026-09-08', 1, 'AB77');
        $matching->update(['vehicle_id' => $vehicle->id]);
        $tomorrow = $this->entryOn('2026-09-09', 2, 'AB78');
        $tomorrow->update(['vehicle_id' => $vehicle->id]);

        $this->getJson('/api/v1/trips/today?search=bUs-47')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $matching->id)
            ->assertJsonPath('data.0.vehicle_number', 'BUS-4721')
            ->assertJsonPath('meta.total_count', 2);
        $this->getJson('/api/v1/trips/today?search=9021')->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_rows_keyset_pagination_preserves_null_sequence_ties_and_trip_scope(): void
    {
        $expected = [['id' => $this->entry->id, 'date' => '2026-09-08', 'sequence' => 0]];
        for ($index = 0; $index < 62; $index++) {
            $date = $index < 31 ? '2026-09-09' : '2026-09-08';
            $sequence = $index % 3 === 0 ? null : $index % 4;
            $entry = $this->entryOn($date, $sequence);
            $expected[] = ['id' => $entry->id, 'date' => $date, 'sequence' => $sequence ?? 0];
        }
        $otherTrip = $this->trip->replicate();
        $otherTrip->save();
        $this->entryOn('2026-09-10', null, 'ES01', $otherTrip);
        usort($expected, fn ($left, $right) => strcmp($right['date'], $left['date'])
            ?: ($left['sequence'] <=> $right['sequence']) ?: ($left['id'] <=> $right['id']));
        $ids = [];
        $cursor = null;
        $sizes = [];
        $seenCursors = [];
        do {
            $data = $this->getJson($this->urlFor(query: $cursor ? ['cursor' => $cursor] : []))->assertOk()->json();
            $sizes[] = count($data['rows']);
            $ids = array_merge($ids, array_column($data['rows'], 'id'));
            $cursor = $data['next_cursor'];
            $this->assertLessThanOrEqual(count($expected), count($ids));
            if ($cursor) {
                $this->assertNotContains($cursor, $seenCursors);
                $seenCursors[] = $cursor;
            }
        } while ($cursor);
        $this->assertSame([25, 25, 13], $sizes);
        $this->assertSame(array_column($expected, 'id'), $ids);
        $this->assertSame(count($ids), count(array_unique($ids)));
    }

    public function test_rows_cursor_reaches_newly_added_backdated_duties_without_repeating_prior_rows(): void
    {
        for ($index = 0; $index < 30; $index++) $this->entryOn('2026-09-10', $index);
        $first = $this->getJson($this->urlFor())->assertOk()->json();
        $added = $this->entryOn('2026-09-01', null);
        $second = $this->getJson($this->urlFor(query: ['cursor' => $first['next_cursor']]))->assertOk()->json();
        $this->assertContains($added->id, array_column($second['rows'], 'id'));
        $this->assertSame([], array_values(array_intersect(array_column($first['rows'], 'id'), array_column($second['rows'], 'id'))));
    }

    public function test_rows_filters_bind_cursor_to_trip_and_filter_values(): void
    {
        for ($index = 0; $index < 30; $index++) $this->entryOn('2026-09-10', $index, 'EX02');
        $this->entryOn('2026-09-11', 1, 'EX02');
        $this->entryOn('2026-09-10', 1, 'ES01');
        $filter = ['date_from' => '2026-09-10', 'date_to' => '2026-09-10', 'ser' => 'EX'];
        $data = $this->getJson($this->urlFor(query: $filter))->assertOk()->json();
        $this->assertCount(25, $data['rows']);
        $next = $this->getJson($this->urlFor(query: $filter + ['cursor' => $data['next_cursor']]))->assertOk()->json();
        $this->assertCount(5, $next['rows']);
        $this->assertNull($next['next_cursor']);
        $this->getJson($this->urlFor(query: ['cursor' => $data['next_cursor'], 'ser' => 'ES']))->assertUnprocessable();
        $otherTrip = $this->trip->replicate();
        $otherTrip->save();
        $this->getJson($this->urlFor(query: $filter + ['cursor' => $data['next_cursor']], trip: $otherTrip))->assertUnprocessable();
        $this->getJson($this->urlFor(query: ['cursor' => 'not-a-valid-cursor']))->assertUnprocessable();
    }

    public function test_row_and_lookup_endpoints_require_permission_and_active_user(): void
    {
        $this->supervisor->revokePermissionTo('rosters.create');
        foreach (['rows', 'drivers', 'vehicles'] as $suffix) $this->getJson($this->urlFor($suffix))->assertForbidden();
        $this->supervisor->givePermissionTo('rosters.create');
        $this->supervisor->update(['is_active' => false]);
        foreach (['rows', 'drivers', 'vehicles'] as $suffix) $this->getJson($this->urlFor($suffix))->assertForbidden();
    }

    public function test_driver_lookup_pages_searches_and_excludes_other_depots_and_inactive_users(): void
    {
        $ids = [];
        for ($index = 1; $index <= 53; $index++) {
            $driver = $this->driver();
            $driver->user->update(['name' => 'Eligible Driver '.$index, 'code' => 'DR'.str_pad((string) $index, 3, '0', STR_PAD_LEFT)]);
            $ids[] = $driver->id;
        }
        $outside = $this->driver(['depot_id' => 2]);
        $outside->user->update(['name' => 'Eligible Other depot']);
        $inactive = $this->driver();
        $inactive->user->update(['name' => 'Eligible Inactive', 'is_active' => false]);
        $actual = [];
        for ($page = 1; $page <= 3; $page++) {
            $data = $this->getJson($this->urlFor('drivers', ['q' => 'Eligible', 'page' => $page]))->assertOk()->json();
            $this->assertSame($page < 3, $data['pagination']['more']);
            $this->assertCount($page < 3 ? 25 : 3, $data['results']);
            $actual = array_merge($actual, array_map('intval', array_column($data['results'], 'id')));
        }
        $this->assertSame($ids, $actual);
        $searched = $this->getJson($this->urlFor('drivers', ['q' => 'DR053']))->assertOk()->json('results');
        $this->assertSame([$ids[52]], array_map('intval', array_column($searched, 'id')));
        $this->assertStringContainsString('DR053', $searched[0]['text']);
        $this->assertStringContainsString('Eligible Driver 53', $searched[0]['text']);
    }

    public function test_vehicle_lookup_pages_in_vehicle_number_order_and_filters_depot_class_and_status(): void
    {
        $ids = [];
        for ($index = 53; $index >= 1; $index--) {
            $vehicle = Vehicle::create(['vehicle_code' => 'V'.$index, 'vehicle_no' => 'BUS'.str_pad((string) $index, 3, '0', STR_PAD_LEFT),
                'depot_id' => 1, 'vehicle_classification_id' => 3, 'status' => 'Active']);
            array_unshift($ids, $vehicle->id);
        }
        foreach ([['depot_id' => 2], ['vehicle_classification_id' => 4], ['status' => 'Inactive']] as $index => $attributes) {
            Vehicle::create($attributes + ['vehicle_code' => 'OUT'.$index, 'vehicle_no' => 'BUS000',
                'depot_id' => 1, 'vehicle_classification_id' => 3, 'status' => 'Active']);
        }
        $actual = [];
        for ($page = 1; $page <= 3; $page++) {
            $data = $this->getJson($this->urlFor('vehicles', ['q' => 'BUS', 'page' => $page]))->assertOk()->json();
            $this->assertSame($page < 3, $data['pagination']['more']);
            $this->assertCount($page < 3 ? 25 : 3, $data['results']);
            $actual = array_merge($actual, array_map('intval', array_column($data['results'], 'id')));
        }
        $this->assertSame($ids, $actual);
        $this->getJson($this->urlFor('vehicles', ['q' => 'BUS053']))->assertOk()->assertJsonPath('results.0.text', 'BUS053')->assertJsonCount(1, 'results');
    }

    public function test_rows_show_entry_assignments_before_roster_fallback_without_catalogs(): void
    {
        $this->oldDriver->user->update(['code' => 'D1', 'name' => 'Roster Driver']);
        $this->freeDriver->user->update(['code' => 'D2', 'name' => 'Entry Driver']);
        $rosterVehicle = Vehicle::create(['vehicle_code' => 'VR', 'vehicle_no' => 'ROSTER BUS', 'depot_id' => 1,
            'vehicle_classification_id' => 3, 'status' => 'Active']);
        $entryVehicle = Vehicle::create(['vehicle_code' => 'VE', 'vehicle_no' => 'ENTRY BUS', 'depot_id' => 1,
            'vehicle_classification_id' => 3, 'status' => 'Active']);
        $this->roster->update(['vehicle_id' => $rosterVehicle->id]);
        $this->entry->update(['driver_profile_id' => $this->freeDriver->id, 'vehicle_id' => $entryVehicle->id]);
        $row = $this->getJson($this->urlFor())->assertOk()->json('rows.0');
        $this->assertSame(['id' => $this->freeDriver->id, 'text' => 'D2 - Entry Driver'], $row['driver']);
        $this->assertSame(['id' => $entryVehicle->id, 'text' => 'ENTRY BUS'], $row['vehicle']);
        $this->assertArrayNotHasKey('drivers', $row);
        $this->assertArrayNotHasKey('vehicles', $row);
        $this->entry->update(['driver_profile_id' => null, 'vehicle_id' => null]);
        $fallback = $this->getJson($this->urlFor())->assertOk()->json('rows.0');
        $this->assertSame(['id' => $this->oldDriver->id, 'text' => 'D1 - Roster Driver'], $fallback['driver']);
        $this->assertSame(['id' => $rosterVehicle->id, 'text' => 'ROSTER BUS'], $fallback['vehicle']);
    }

    public function test_vehicle_lookup_uses_id_to_break_duplicate_vehicle_number_ties(): void
    {
        $expected = [];
        for ($index = 1; $index <= 28; $index++) {
            $expected[] = Vehicle::create(['vehicle_code' => 'DUP'.$index, 'vehicle_no' => 'SAME BUS',
                'depot_id' => 1, 'vehicle_classification_id' => 3, 'status' => 'Active'])->id;
        }
        $first = $this->getJson($this->urlFor('vehicles', ['q' => 'SAME', 'page' => 1]))->assertOk()->json();
        $second = $this->getJson($this->urlFor('vehicles', ['q' => 'SAME', 'page' => 2]))->assertOk()->json();
        $this->assertTrue($first['pagination']['more']);
        $this->assertFalse($second['pagination']['more']);
        $this->assertSame($expected, array_map('intval', array_merge(array_column($first['results'], 'id'), array_column($second['results'], 'id'))));
    }

    public function test_rows_support_single_ended_date_filters_and_reject_reversed_range(): void
    {
        $newer = $this->entryOn('2026-09-10', 1);
        $older = $this->entryOn('2026-09-01', 1);
        $this->getJson($this->urlFor(query: ['date_from' => '2026-09-10']))->assertOk()->assertJsonPath('rows.0.id', $newer->id)->assertJsonCount(1, 'rows');
        $this->getJson($this->urlFor(query: ['date_to' => '2026-09-01']))->assertOk()->assertJsonPath('rows.0.id', $older->id)->assertJsonCount(1, 'rows');
        $this->getJson($this->urlFor(query: ['date_from' => '2026-09-10', 'date_to' => '2026-09-01']))->assertUnprocessable()->assertJsonValidationErrors('date_to');
    }

    public function test_lookup_query_and_page_validation_are_bounded(): void
    {
        foreach (['drivers', 'vehicles'] as $suffix) {
            $this->getJson($this->urlFor($suffix, ['page' => 0]))->assertUnprocessable();
            $this->getJson($this->urlFor($suffix, ['q' => str_repeat('x', 101)]))->assertUnprocessable();
        }
    }
}
