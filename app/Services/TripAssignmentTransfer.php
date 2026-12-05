<?php

namespace App\Services;

use App\Models\{Roster, TripAssignmentHistory, TripSheetEntry, User};
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TripAssignmentTransfer
{
    public function __construct(private TripAssignmentContext $context) {}

    /** Conflicts are identified by trip entry, since a roster can cover several entries. */
    public function conflicts(Roster $target, ?int $driverId, ?int $vehicleId, bool $lock = false): array
    {
        $matches = collect();
        $orphanConflicts = [];
        foreach (['driver_profile_id' => $driverId, 'vehicle_id' => $vehicleId] as $field => $id) {
            if (! $id) continue;
            [$start, $end] = $this->context->window($target, $field);
            $rosters = Roster::query()->where($field, $id)
                ->when($target->id, fn ($q) => $q->whereKeyNot($target->id))
                ->whereIn('status', ['assigned', 'in_progress'])
                ->whereDate('duty_date', '>=', $start->copy()->subDay()->toDateString())
                ->whereDate('duty_date', '<=', $end->toDateString())
                ->with('tripSheetEntries.sheet.trip')
                ->when($lock, fn ($q) => $q->lockForUpdate())->get();
            foreach ($rosters as $roster) {
                [$otherStart, $otherEnd] = $this->context->window($roster, $field);
                if (! $otherStart->lt($end) || ! $otherEnd->gt($start)) continue;
                if ($roster->tripSheetEntries->isEmpty()) {
                    $orphanConflicts[$roster->id] = [
                        'trip_sheet_entry_id' => null, 'roster_id' => $roster->id,
                        'trip_code' => $roster->code ?: 'Roster #'.$roster->id,
                        'service_code' => null, 'date' => $roster->duty_date?->format('d-m-Y'),
                        'start_time' => substr((string) $roster->shift_start_time, 0, 5),
                        'end_time' => substr((string) $roster->shift_end_time, 0, 5),
                        'status' => $roster->status,
                        'driver_profile_id' => $roster->driver_profile_id,
                        'vehicle_id' => $roster->vehicle_id,
                    ];
                    continue;
                }
                foreach ($roster->tripSheetEntries as $entry) {
                    if (in_array($entry->status, ['cancelled', 'verification_completed'], true) || $entry->actual_reach_time || $entry->is_final_verified) continue;
                    if ($entry->sheet?->date && $entry->departure_time && $entry->arrival_time) {
                        $entryStart = Carbon::parse($entry->sheet->date->toDateString().' '.$entry->departure_time);
                        $entryEnd = Carbon::parse($entry->sheet->date->toDateString().' '.$entry->arrival_time);
                        if ($entryEnd->lte($entryStart)) $entryEnd->addDay();
                        if (! $entryStart->lt($end) || ! $entryEnd->gt($start)) continue;
                    }
                    $matches->put($entry->id, $entry);
                }
            }
            foreach ($this->context->runningEntries($target, $field, [$id], $lock) as $entry) {
                $matches->put($entry->id, $entry);
            }
        }
        $entryConflicts = $matches->sortKeys()->map(fn ($entry) => [
            'trip_sheet_entry_id' => $entry->id,
            'roster_id' => null,
            'trip_code' => $entry->code ?: $entry->sheet?->trip?->code,
            'service_code' => $entry->service_code,
            'date' => $entry->sheet?->date?->format('d-m-Y'),
            'start_time' => substr((string) $entry->departure_time, 0, 5),
            'end_time' => substr((string) $entry->arrival_time, 0, 5),
            'status' => ($entry->actual_start_time || $entry->status === 'initial_verification_completed') ? 'in_progress' : $entry->status,
            'driver_profile_id' => $entry->driver_profile_id,
            'vehicle_id' => $entry->vehicle_id,
        ])->values()->all();
        ksort($orphanConflicts);
        return array_merge($entryConflicts, array_values($orphanConflicts));
    }

    public function fingerprint(array $conflicts): string
    {
        return hash('sha256', json_encode($conflicts, JSON_THROW_ON_ERROR));
    }

    public function requireConfirmation(array $conflicts, ?string $confirmedFingerprint): void
    {
        if ($conflicts && ! hash_equals($this->fingerprint($conflicts), (string) $confirmedFingerprint)) {
            throw ValidationException::withMessages(['confirmation' => 'Review and confirm the trips that will lose their assignments.']);
        }
    }

    /** Call inside the transaction, after locking and rechecking conflicts. */
    public function displace(array $conflicts, User $actor, string $source, string $transferId, string $resource = 'both'): void
    {
        $clearDriver = $resource !== 'vehicle';
        $clearVehicle = $resource !== 'driver';
        foreach ($conflicts as $conflict) {
            if ($conflict['trip_sheet_entry_id'] === null) {
                $roster = Roster::query()->lockForUpdate()->findOrFail($conflict['roster_id']);
                $oldDriver = $roster->driver_profile_id;
                $oldVehicle = $roster->vehicle_id;
                $newDriver = $clearDriver ? null : $oldDriver;
                $newVehicle = $clearVehicle ? null : $oldVehicle;
                $roster->update(['driver_profile_id' => $newDriver, 'vehicle_id' => $newVehicle, 'trip_assignment_id' => null,
                    'inherit_trip_assignment' => false, 'status' => ($newDriver || $newVehicle) ? 'assigned' : 'unassigned', 'updated_by' => $actor->id]);
                DB::afterCommit(function () use ($roster, $oldDriver, $oldVehicle, $clearDriver, $clearVehicle): void {
                    try {
                        app(RosterReassignmentNotifier::class)->send($roster->fresh(), $clearDriver && (bool) $oldDriver, $clearVehicle && (bool) $oldVehicle, $oldDriver);
                    } catch (\Throwable $exception) { report($exception); }
                });
                continue;
            }
            $entry = TripSheetEntry::query()->lockForUpdate()->findOrFail($conflict['trip_sheet_entry_id']);
            if (in_array($entry->status, ['cancelled', 'verification_completed'], true) || $entry->actual_reach_time || $entry->is_final_verified) {
                throw ValidationException::withMessages(['assignment' => 'A conflicting trip has completed or been cancelled. Review assignments again.']);
            }
            $oldDriver = $entry->driver_profile_id;
            $oldVehicle = $entry->vehicle_id;
            $newDriver = $clearDriver ? null : $oldDriver;
            $newVehicle = $clearVehicle ? null : $oldVehicle;
            $linkedRosters = $entry->rosters()->lockForUpdate()->get();
            foreach ($linkedRosters as $roster) {
                if ($roster->tripSheetEntries()->count() > 1) {
                    $roster->tripSheetEntries()->detach($entry->id);
                    $replacement = $roster->replicate(['code', 'created_by', 'updated_by']);
                    $replacement->fill(['driver_profile_id' => $newDriver, 'vehicle_id' => $newVehicle, 'trip_assignment_id' => null,
                        'inherit_trip_assignment' => false, 'status' => ($newDriver || $newVehicle) ? 'assigned' : 'unassigned', 'created_by' => $actor->id, 'updated_by' => $actor->id]);
                    $replacement->save();
                    $replacement->update(['code' => generate_code(Roster::PREFIX_MODULE, $replacement->id, 4, 'RST')]);
                    $replacement->tripSheetEntries()->attach($entry->id);
                    $roster = $replacement;
                } else {
                    $roster->update(['driver_profile_id' => $newDriver, 'vehicle_id' => $newVehicle, 'trip_assignment_id' => null,
                        'inherit_trip_assignment' => false, 'status' => ($newDriver || $newVehicle) ? 'assigned' : 'unassigned', 'updated_by' => $actor->id]);
                }
                $rosterId = $roster->id;
            }
            if ($linkedRosters->isEmpty()) {
                $trip = $entry->sheet?->trip;
                $hour = (int) substr((string) $entry->departure_time, 0, 2);
                $roster = Roster::create([
                    'state_id' => $trip->state_id, 'depot_id' => $trip->depot_id, 'oem_id' => null,
                    'duty_date' => $entry->sheet->date, 'shift_type' => $hour >= 5 && $hour < 12 ? 'morning' : ($hour >= 12 && $hour < 20 ? 'evening' : 'night'),
                    'shift_start_time' => $entry->departure_time, 'shift_end_time' => $entry->arrival_time,
                    'driver_profile_id' => $newDriver, 'vehicle_id' => $newVehicle, 'trip_assignment_id' => null,
                    'inherit_trip_assignment' => false, 'status' => ($newDriver || $newVehicle) ? 'assigned' : 'unassigned',
                    'created_by' => $actor->id, 'updated_by' => $actor->id,
                ]);
                $roster->update(['code' => generate_code(Roster::PREFIX_MODULE, $roster->id, 4, 'RST')]);
                $roster->tripSheetEntries()->attach($entry->id);
                $rosterId = $roster->id;
            }
            $entry->update(array_merge(
                ['driver_profile_id' => $newDriver, 'vehicle_id' => $newVehicle],
                $clearDriver ? ['is_driver_verified' => false, 'driver_verified_by' => null, 'driver_verified_at' => null] : [],
                $clearVehicle ? ['is_vehicle_verified' => false, 'vehicle_verified_by' => null, 'vehicle_verified_at' => null] : [],
            ));
            $this->record($entry, $rosterId ?? null, $actor, $source, $transferId, $oldDriver, $oldVehicle);
            if (isset($rosterId)) {
                $notifyRosterId = $rosterId;
                DB::afterCommit(function () use ($notifyRosterId, $oldDriver, $oldVehicle, $clearDriver, $clearVehicle): void {
                    try {
                        $roster = Roster::find($notifyRosterId);
                        if ($roster) app(RosterReassignmentNotifier::class)->send($roster, $clearDriver && (bool) $oldDriver, $clearVehicle && (bool) $oldVehicle, $oldDriver);
                    } catch (\Throwable $exception) {
                        report($exception);
                    }
                });
            }
            unset($rosterId);
        }
    }

    public function record(TripSheetEntry $entry, ?int $rosterId, User $actor, string $source, ?string $transferId, ?int $oldDriver, ?int $oldVehicle): void
    {
        if ((int) $oldDriver === (int) $entry->driver_profile_id && (int) $oldVehicle === (int) $entry->vehicle_id) return;
        TripAssignmentHistory::create([
            'trip_id' => $entry->sheet?->trip_id, 'trip_sheet_entry_id' => $entry->id,
            'trip_code' => $entry->code, 'roster_id' => $rosterId, 'changed_by' => $actor->id,
            'transfer_id' => $transferId ?: (string) Str::uuid(), 'source' => $source,
            'old_driver_profile_id' => $oldDriver, 'new_driver_profile_id' => $entry->driver_profile_id,
            'old_vehicle_id' => $oldVehicle, 'new_vehicle_id' => $entry->vehicle_id,
            'changed_at' => now(),
        ]);
    }
}
