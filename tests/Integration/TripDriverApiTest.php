<?php

namespace Tests\Integration;

use App\Http\Controllers\Api\V1\TripController;
use App\Http\Middleware\TrackStaffUserLog;
use App\Models\Leave;
use App\Models\Roster;
use App\Models\TripAssignmentHistory;
use App\Models\Vehicle;
use App\Services\RosterReassignmentNotifier;
use Spatie\Permission\Models\Permission;
use Tests\Support\TripAssignmentTestCase;

class TripDriverApiTest extends TripAssignmentTestCase
{
    public function test_available_drivers_paginates_filtered_results_and_preserves_conflicts(): void
    {
        $this->oldDriver->user->update(['name' => 'Alex One', 'code' => 'DRV-100']);
        $this->freeDriver->user->update(['name' => 'Alex Two', 'code' => 'DRV-200']);
        $busy = $this->driver();
        $busy->user->update(['name' => 'Alex Three', 'code' => 'DRV-300']);
        $this->rosterFor($busy);

        $url = $this->url('/available-drivers').'?search=alex&per_page=1';
        $first = $this->getJson($url)->assertOk()->assertJsonPath('data.total', 3)
            ->assertJsonPath('data.current_page', 1)->assertJsonPath('data.last_page', 3)
            ->assertJsonCount(1, 'data.data');
        $second = $this->getJson($url.'&page=2')->assertOk()
            ->assertJsonPath('data.current_page', 2)->assertJsonCount(1, 'data.data');
        $third = $this->getJson($url.'&page=3')->assertOk()
            ->assertJsonCount(1, 'data.data');
        $this->assertSame([$this->oldDriver->id, $busy->id, $this->freeDriver->id], [
            $first->json('data.data.0.driver_profile_id'),
            $second->json('data.data.0.driver_profile_id'),
            $third->json('data.data.0.driver_profile_id'),
        ]);
        $this->assertNotEmpty($second->json('data.data.0.conflicts'));
        $this->getJson($url.'&page=4')->assertOk()->assertJsonCount(0, 'data.data')
            ->assertJsonPath('data.total', 3);
        $this->getJson($url.'&per_page=0')->assertUnprocessable()->assertJsonValidationErrors('per_page');
    }

    public function test_confirmed_takeover_clears_old_trip_and_records_actor_and_time(): void
    {
        $vehicle = Vehicle::create(['depot_id' => 1, 'vehicle_code' => 'VEH-1', 'vehicle_no' => 'BUS-1', 'status' => 'Active']);
        $other = $this->entry->replicate();
        $other->fill(['driver_profile_id' => $this->freeDriver->id, 'vehicle_id' => $vehicle->id,
            'is_vehicle_verified' => true])->save();
        $busyRoster = $this->rosterFor($this->freeDriver, ['vehicle_id' => $vehicle->id]);
        $busyRoster->tripSheetEntries()->attach($other);

        $listing = $this->getJson($this->url('/available-drivers'))->assertOk();
        $candidate = collect($listing->json('data.data'))->firstWhere('driver_profile_id', $this->freeDriver->id);
        $this->assertSame($other->id, $candidate['conflicts'][0]['trip_sheet_entry_id']);

        $warning = $this->patchJson($this->url('/driver'), ['driver_profile_id' => $this->freeDriver->id])
            ->assertStatus(409)->assertJsonPath('confirmation_required', true);
        $this->assertSame($this->freeDriver->id, (int) $other->fresh()->driver_profile_id);

        $this->patchJson($this->url('/driver'), ['driver_profile_id' => $this->freeDriver->id,
            'confirmation' => $warning->json('confirmation')])->assertOk();
        $this->assertNull($other->fresh()->driver_profile_id);
        $this->assertSame($vehicle->id, (int) $other->fresh()->vehicle_id);
        $this->assertTrue($other->fresh()->is_vehicle_verified);
        $this->assertSame($vehicle->id, (int) $busyRoster->fresh()->vehicle_id);
        $this->assertSame('assigned', $busyRoster->fresh()->status);
        $this->assertSame($this->freeDriver->id, (int) $this->entry->fresh()->driver_profile_id);
        $history = TripAssignmentHistory::orderBy('id')->get();
        $this->assertCount(2, $history);
        $this->assertSame($this->supervisor->id, (int) $history[0]->changed_by);
        $this->assertSame($vehicle->id, (int) $history[0]->old_vehicle_id);
        $this->assertSame($vehicle->id, (int) $history[0]->new_vehicle_id);
        $this->assertSame($history[0]->transfer_id, $history[1]->transfer_id);
        $this->assertSame(now()->format('Y-m-d H:i:s'), $history[0]->changed_at->format('Y-m-d H:i:s'));
    }

    public function test_roster_web_reassignment_requires_confirmation_for_busy_driver(): void
    {
        $this->mock(RosterReassignmentNotifier::class)->shouldReceive('send')->andReturn(['sent' => 0, 'failed' => 0]);
        $this->withoutMiddleware(TrackStaffUserLog::class);
        $this->supervisor->givePermissionTo(Permission::create(['name' => 'rosters.edit', 'guard_name' => 'web', 'group_name' => 'Roster']));
        $this->actingAs($this->supervisor, 'web');
        $vehicle = Vehicle::create(['depot_id' => 1, 'vehicle_code' => 'VEH-2', 'vehicle_no' => 'BUS-2', 'status' => 'Active']);
        $other = $this->entry->replicate();
        $other->fill(['driver_profile_id' => $this->freeDriver->id, 'vehicle_id' => $vehicle->id])->save();
        $busyRoster = $this->rosterFor($this->freeDriver, ['vehicle_id' => $vehicle->id]);
        $busyRoster->tripSheetEntries()->attach($other);

        $url = '/rosters/'.$this->roster->id.'/reassign-driver';
        $warning = $this->postJson($url, ['driver_profile_id' => $this->freeDriver->id])
            ->assertStatus(409)->assertJsonPath('confirmation_required', true);
        $this->postJson($url, ['driver_profile_id' => $this->freeDriver->id,
            'confirmation' => $warning->json('confirmation')])->assertOk();
        $this->assertNull($other->fresh()->driver_profile_id);
        $this->assertSame($vehicle->id, (int) $other->fresh()->vehicle_id);
        $this->assertSame('assigned', $busyRoster->fresh()->status);
        $this->assertSame($this->freeDriver->id, (int) $this->entry->fresh()->driver_profile_id);
    }

    public function test_driver_takeover_keeps_vehicle_on_conflicting_roster_without_a_trip(): void
    {
        $vehicle = Vehicle::create(['depot_id' => 1, 'vehicle_code' => 'VEH-3', 'vehicle_no' => 'BUS-3', 'status' => 'Active']);
        $busyRoster = $this->rosterFor($this->freeDriver, ['vehicle_id' => $vehicle->id]);

        $warning = $this->patchJson($this->url('/driver'), ['driver_profile_id' => $this->freeDriver->id])
            ->assertStatus(409)->assertJsonPath('conflicts.0.trip_sheet_entry_id', null);
        $this->patchJson($this->url('/driver'), ['driver_profile_id' => $this->freeDriver->id,
            'confirmation' => $warning->json('confirmation')])->assertOk();

        $this->assertNull($busyRoster->fresh()->driver_profile_id);
        $this->assertSame($vehicle->id, (int) $busyRoster->fresh()->vehicle_id);
        $this->assertSame('assigned', $busyRoster->fresh()->status);
    }

    public function test_takeover_clears_each_entry_on_a_shared_conflicting_roster(): void
    {
        $first = $this->entry->replicate();
        $first->fill(['driver_profile_id' => $this->freeDriver->id])->save();
        $second = $this->entry->replicate();
        $second->fill(['driver_profile_id' => $this->freeDriver->id])->save();
        $busyRoster = $this->rosterFor($this->freeDriver);
        $busyRoster->tripSheetEntries()->attach([$first->id, $second->id]);
        $warning = $this->patchJson($this->url('/driver'), ['driver_profile_id' => $this->freeDriver->id])
            ->assertStatus(409);
        $this->assertCount(2, $warning->json('conflicts'));
        $this->patchJson($this->url('/driver'), ['driver_profile_id' => $this->freeDriver->id,
            'confirmation' => $warning->json('confirmation')])->assertOk();
        foreach ([$first, $second] as $entry) {
            $this->assertNull($entry->fresh()->driver_profile_id);
            $this->assertSame('unassigned', $entry->fresh()->rosters->sole()->status);
        }
        $this->assertCount(3, \App\Models\TripAssignmentHistory::all());
    }

    public function test_nonoverlapping_trip_keeps_its_assignment(): void
    {
        $sheet = \App\Models\TripSheet::create(['trip_id' => $this->entry->sheet->trip_id,
            'date' => '2026-09-09', 'status' => 'pending']);
        $other = $this->entry->replicate();
        $other->fill(['trip_sheet_id' => $sheet->id, 'driver_profile_id' => $this->freeDriver->id])->save();
        $laterRoster = $this->rosterFor($this->freeDriver, ['duty_date' => '2026-09-09']);
        $laterRoster->tripSheetEntries()->attach($other);
        $this->patchJson($this->url('/driver'), ['driver_profile_id' => $this->freeDriver->id])->assertOk();
        $this->assertSame($this->freeDriver->id, (int) $other->fresh()->driver_profile_id);
        $this->assertSame('assigned', $laterRoster->fresh()->status);
        $this->assertCount(1, TripAssignmentHistory::all());
    }

    public function test_changed_conflicts_require_a_fresh_confirmation(): void
    {
        $first = $this->entry->replicate();
        $first->fill(['driver_profile_id' => $this->freeDriver->id])->save();
        $firstRoster = $this->rosterFor($this->freeDriver);
        $firstRoster->tripSheetEntries()->attach($first);
        $warning = $this->patchJson($this->url('/driver'), ['driver_profile_id' => $this->freeDriver->id])
            ->assertStatus(409);

        $second = $this->entry->replicate();
        $second->fill(['driver_profile_id' => $this->freeDriver->id])->save();
        $secondRoster = $this->rosterFor($this->freeDriver);
        $secondRoster->tripSheetEntries()->attach($second);

        $this->patchJson($this->url('/driver'), ['driver_profile_id' => $this->freeDriver->id,
            'confirmation' => $warning->json('confirmation')])->assertStatus(409)->assertJsonCount(2, 'conflicts');
        $this->assertSame($this->oldDriver->id, (int) $this->entry->fresh()->driver_profile_id);
        $this->assertSame($this->freeDriver->id, (int) $first->fresh()->driver_profile_id);
        $this->assertSame($this->freeDriver->id, (int) $second->fresh()->driver_profile_id);
        $this->assertSame(0, TripAssignmentHistory::count());
    }
    public function test_available_driver_search_matches_name_or_code_and_keeps_availability_rules(): void
    {
        $this->freeDriver->user->update(['name' => 'Ravi Kumar', 'code' => 'DRV-4821']);
        $busy = $this->driver();
        $busy->user->update(['name' => 'Ravi Busy', 'code' => 'DRV-4822']);
        $this->rosterFor($busy);

        foreach (['rAvI' => 2, '4821' => 1] as $search => $count) {
            $this->getJson($this->url('/available-drivers').'?search='.$search)->assertOk()
                ->assertJsonCount($count, 'data.data');
        }

        $this->getJson($this->url('/available-drivers').'?search=4822')->assertOk()->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.driver_profile_id', $busy->id);
        $this->getJson($this->url('/available-drivers').'?search=missing')->assertOk()->assertJsonCount(0, 'data.data');
        $this->getJson($this->url('/available-drivers').'?search=%20%20')->assertOk()
            ->assertJsonCount(3, 'data.data');
    }

    public function test_lists_only_other_eligible_depot_drivers(): void
    {
        $this->driver(['depot_id' => 2]);
        $this->driver(['expiry_date' => '2026-09-07']);
        $inactive = $this->driver();
        $inactive->user->update(['is_active' => false]);
        $busy = $this->driver();
        $this->rosterFor($busy);
        $leave = $this->driver();
        Leave::create(['user_id' => $leave->user_id, 'leave_for' => 'driver', 'status' => 'Approved',
            'from_date' => '2026-09-08', 'to_date' => '2026-09-08', 'shift' => 'Morning']);

        $listed = $this->getJson($this->url('/available-drivers'))->assertOk()->json('data.data');
        $this->assertEqualsCanonicalizing([$this->oldDriver->id, $this->freeDriver->id, $busy->id], array_column($listed, 'driver_profile_id'));
        $this->assertNotEmpty(collect($listed)->firstWhere('driver_profile_id', $busy->id)['conflicts']);
    }

    public function test_changes_driver_and_clears_verification(): void
    {
        $this->patchJson($this->url('/driver'), ['driver_profile_id' => $this->freeDriver->id])->assertOk()
            ->assertJsonPath('data.driver_profile_id', $this->freeDriver->id);
        $this->assertSame($this->freeDriver->id, (int) $this->roster->fresh()->driver_profile_id);
        $entry = $this->entry->fresh();
        $this->assertFalse($entry->is_driver_verified);
        $this->assertNull($entry->driver_verified_by);
        $this->assertNull($entry->driver_verified_at);
        $this->assertSame(1, Roster::count());
    }

    public function test_shared_roster_changes_only_selected_trip_even_when_another_trip_has_started(): void
    {
        $other = $this->entry->replicate();
        $other->fill(['status' => 'initial_verification_completed', 'actual_start_time' => '07:00'])->save();
        $this->roster->tripSheetEntries()->attach($other);
        $this->roster->update(['status' => 'in_progress']);
        $this->patchJson($this->url('/driver'), ['driver_profile_id' => $this->freeDriver->id])->assertOk();

        $this->assertSame($this->oldDriver->id, (int) $other->fresh()->driver_profile_id);
        $this->assertSame([$other->id], $this->roster->tripSheetEntries()->pluck('trip_sheet_entries.id')->all());
        $newRoster = $this->entry->fresh()->rosters->sole();
        $this->assertSame($this->freeDriver->id, (int) $newRoster->driver_profile_id);
        $this->assertSame('assigned', $newRoster->status);
        $this->assertSame($this->oldDriver->id, (int) $this->roster->fresh()->driver_profile_id);
    }

    public function test_rechecks_availability_after_listing(): void
    {
        $this->getJson($this->url('/available-drivers'))->assertOk()->assertJsonCount(2, 'data.data');
        $this->rosterFor($this->freeDriver);
        $this->patchJson($this->url('/driver'), ['driver_profile_id' => $this->freeDriver->id])->assertStatus(409);
        $this->assertSame($this->oldDriver->id, (int) $this->entry->fresh()->driver_profile_id);
    }

    public function test_started_trip_can_list_and_change_driver_without_losing_start_verification(): void
    {
        $this->entry->update(['status' => 'initial_verification_completed', 'actual_start_time' => '08:00',
            'is_initial_verified' => true]);
        $this->roster->update(['status' => 'in_progress']);
        $this->getJson($this->url('/available-drivers'))->assertOk()
            ->assertJsonCount(2, 'data.data');
        $this->patchJson($this->url('/driver'), ['driver_profile_id' => $this->freeDriver->id])->assertOk();
        $entry = $this->entry->fresh();
        $this->assertSame($this->freeDriver->id, (int) $entry->driver_profile_id);
        $this->assertSame('initial_verification_completed', $entry->status);
        $this->assertSame('08:00', substr($entry->actual_start_time, 0, 5));
        $this->assertTrue($entry->is_initial_verified);
        $this->assertFalse($entry->is_driver_verified);
        $this->assertSame('driver_api', TripAssignmentHistory::sole()->source);
    }

    public function test_rejects_completed_or_cancelled_trip_even_if_status_is_stale(): void
    {
        foreach ([['status' => 'verification_completed'], ['is_final_verified' => true],
            ['actual_reach_time' => '10:00'], ['status' => 'cancelled']] as $changes) {
            $this->entry->update(array_merge(['status' => 'pending', 'actual_start_time' => null, 'actual_reach_time' => null,
                'is_initial_verified' => false, 'is_final_verified' => false], $changes));
            $this->getJson($this->url('/available-drivers'))->assertUnprocessable();
            $this->patchJson($this->url('/driver'), ['driver_profile_id' => $this->freeDriver->id])->assertUnprocessable();
        }
    }

    public function test_started_trip_can_take_driver_from_another_started_trip_after_confirmation(): void
    {
        $this->entry->update(['status' => 'initial_verification_completed', 'actual_start_time' => '08:00']);
        $other = $this->entry->replicate();
        $other->fill(['driver_profile_id' => $this->freeDriver->id, 'actual_start_time' => '08:00'])->save();
        $busyRoster = $this->rosterFor($this->freeDriver, ['status' => 'in_progress']);
        $busyRoster->tripSheetEntries()->attach($other);
        $warning = $this->patchJson($this->url('/driver'), ['driver_profile_id' => $this->freeDriver->id])
            ->assertStatus(409)->assertJsonPath('conflicts.0.trip_sheet_entry_id', $other->id);
        $this->patchJson($this->url('/driver'), ['driver_profile_id' => $this->freeDriver->id,
            'confirmation' => $warning->json('confirmation')])->assertOk();
        $this->assertNull($other->fresh()->driver_profile_id);
        $this->assertSame('unassigned', $busyRoster->fresh()->status);
        $this->assertCount(2, TripAssignmentHistory::all());
    }

    public function test_rejects_wrong_role_and_destination_depot(): void
    {
        $this->supervisor->syncRoles(['Controller']);
        $this->getJson($this->url('/available-drivers'))->assertNotFound();
        $this->patchJson($this->url('/driver'), ['driver_profile_id' => $this->freeDriver->id])->assertNotFound();
        $this->supervisor->syncRoles(['Supervisor']);
        $this->entry->sheet->trip->update(['trip_side' => 'up']);
        $this->supervisor->supervisorProfile->update(['depot_id' => 2]);
        $this->getJson($this->url('/available-drivers'))->assertNotFound();
        $this->patchJson($this->url('/driver'), ['driver_profile_id' => $this->freeDriver->id])->assertNotFound();
    }

    public function test_rejects_same_driver_wrong_depot_and_invalid_payload(): void
    {
        $this->patchJson($this->url('/driver'), ['driver_profile_id' => $this->oldDriver->id])->assertUnprocessable();
        $wrongDepot = $this->driver(['depot_id' => 2]);
        $this->patchJson($this->url('/driver'), ['driver_profile_id' => $wrongDepot->id])->assertNotFound();
        $this->patchJson($this->url('/driver'), [])->assertUnprocessable();
        $this->patchJson($this->url('/driver'), ['driver_profile_id' => 99999])->assertUnprocessable();
    }

    public function test_overnight_overlap_blocks_but_touching_shifts_are_free(): void
    {
        $this->roster->update(['shift_start_time' => '01:00', 'shift_end_time' => '08:00', 'shift_type' => 'night']);
        $busy = $this->rosterFor($this->freeDriver, ['duty_date' => '2026-09-07', 'shift_start_time' => '22:00', 'shift_end_time' => '02:00']);
        $this->getJson($this->url('/available-drivers'))->assertOk()->assertJsonCount(2, 'data.data');
        $busy->update(['shift_end_time' => '01:00']);
        $this->getJson($this->url('/available-drivers'))->assertOk()->assertJsonCount(2, 'data.data');
    }

    public function test_completed_and_overdue_in_progress_rosters_are_free(): void
    {
        $busy = $this->rosterFor($this->freeDriver, ['status' => 'completed']);
        $this->getJson($this->url('/available-drivers'))->assertOk()->assertJsonCount(2, 'data.data');
        $busy->update(['status' => 'in_progress', 'duty_date' => '2026-09-05']);
        $this->getJson($this->url('/available-drivers'))->assertOk()->assertJsonCount(2, 'data.data');
    }

    public function test_missing_or_ambiguous_roster_is_rejected(): void
    {
        $this->roster->tripSheetEntries()->detach($this->entry);
        $this->getJson($this->url('/available-drivers'))->assertUnprocessable();
        $this->roster->tripSheetEntries()->attach($this->entry);
        $this->rosterFor($this->oldDriver)->tripSheetEntries()->attach($this->entry);
        $this->patchJson($this->url('/driver'), ['driver_profile_id' => $this->freeDriver->id])->assertUnprocessable();
    }

    public function test_expiry_is_checked_through_overnight_duty_end(): void
    {
        $this->roster->update(['shift_start_time' => '22:00', 'shift_end_time' => '06:00']);
        $this->freeDriver->update(['expiry_date' => '2026-09-08']);
        $this->getJson($this->url('/available-drivers'))->assertOk()->assertJsonCount(1, 'data.data');
    }

    public function test_old_driver_cannot_fall_back_to_original_assignment_for_verification(): void
    {
        $this->patchJson($this->url('/driver'), ['driver_profile_id' => $this->freeDriver->id])->assertOk();
        $method = new \ReflectionMethod(TripController::class, 'driverBelongsToTrip');
        $controller = app(TripController::class);
        $this->assertFalse($method->invoke($controller, $this->entry->fresh(), $this->oldDriver->id));
        $this->assertTrue($method->invoke($controller, $this->entry->fresh(), $this->freeDriver->id));
    }

    public function test_running_trip_blocks_driver_without_an_active_roster(): void
    {
        $running = $this->entry->replicate();
        $running->fill(['driver_profile_id' => $this->freeDriver->id, 'actual_start_time' => '07:00'])->save();
        $this->getJson($this->url('/available-drivers'))->assertOk()->assertJsonCount(2, 'data.data');
        $this->patchJson($this->url('/driver'), ['driver_profile_id' => $this->freeDriver->id])->assertStatus(409);
    }

    public function test_leave_on_another_shift_or_cancelled_leave_does_not_block(): void
    {
        $leave = Leave::create(['user_id' => $this->freeDriver->user_id, 'leave_for' => 'driver', 'status' => 'Approved',
            'from_date' => '2026-09-08', 'to_date' => '2026-09-08', 'shift' => 'Night']);
        $this->getJson($this->url('/available-drivers'))->assertOk()->assertJsonCount(2, 'data.data');
        $leave->update(['shift' => 'Morning', 'status' => 'Cancelled']);
        $this->getJson($this->url('/available-drivers'))->assertOk()->assertJsonCount(2, 'data.data');
        $leave->update(['status' => 'Auto Marked']);
        $this->patchJson($this->url('/driver'), ['driver_profile_id' => $this->freeDriver->id])->assertUnprocessable();
    }

    public function test_roster_web_reassignment_rejects_started_trip_and_rolls_back(): void
    {
        $this->withoutMiddleware(TrackStaffUserLog::class);
        $permission = Permission::create(['name' => 'rosters.edit', 'guard_name' => 'web', 'group_name' => 'Roster']);
        $this->supervisor->givePermissionTo($permission);
        $this->actingAs($this->supervisor, 'web');
        $this->entry->update(['actual_start_time' => '08:00']);
        $this->postJson('/rosters/'.$this->roster->id.'/reassign-driver', ['driver_profile_id' => $this->freeDriver->id])->assertUnprocessable();
        $this->assertSame($this->oldDriver->id, (int) $this->roster->fresh()->driver_profile_id);
    }

    public function test_invalid_licence_inactive_driver_and_missing_window_are_rejected(): void
    {
        $this->freeDriver->update(['expiry_date' => null]);
        $this->patchJson($this->url('/driver'), ['driver_profile_id' => $this->freeDriver->id])->assertUnprocessable();
        $this->freeDriver->update(['expiry_date' => '2027-01-01']);
        $this->freeDriver->user->update(['is_active' => false]);
        $this->patchJson($this->url('/driver'), ['driver_profile_id' => $this->freeDriver->id])->assertUnprocessable();
        $this->roster->update(['shift_start_time' => '']);
        $this->getJson($this->url('/available-drivers'))->assertUnprocessable();
    }

    public function test_notification_failure_does_not_undo_committed_assignment(): void
    {
        $this->mock(RosterReassignmentNotifier::class)->shouldReceive('sendTripDriverChange')->andThrow(new \RuntimeException('Notification unavailable'));
        $this->patchJson($this->url('/driver'), ['driver_profile_id' => $this->freeDriver->id])->assertOk()->assertJsonPath('notifications.failed', 1);
        $this->assertSame($this->freeDriver->id, (int) $this->entry->fresh()->driver_profile_id);
    }
}
