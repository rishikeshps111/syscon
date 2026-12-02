<?php

namespace App\Services;

use App\Models\DriverProfile;
use App\Models\Roster;
use App\Models\TripSheetEntry;
use App\Models\User;
use App\Models\UserDeviceToken;
use App\Models\AppNotification;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Collection;
use Throwable;

class RosterReassignmentNotifier
{
    public function __construct(private FirebaseMessaging $firebase) {}

    public function sendTripVehicleChange(Roster $roster, TripSheetEntry $entry, ?int $oldVehicleId): array
    {
        $roster->load(['driverProfile.user.deviceTokens', 'vehicle']);
        $sent = 0;
        $failed = 0;
        $trip = $entry->code ?: (string) $entry->id;
        $date = $roster->duty_date->format('d M Y');
        $payload = $this->tripPayload($roster, $entry) + ['type' => 'trip_vehicle_change', 'old_vehicle_id' => $oldVehicleId];
        $vehicle = $roster->vehicle?->vehicle_no ?? 'Not assigned';
        $body = "Vehicle for trip {$trip} on {$date} changed to {$vehicle}.";
        foreach ($this->operationsUsers((int) $roster->depot_id) as $user) {
            $this->sendToUser($user, 'Trip Vehicle Changed', $body, 'operations', $roster, $sent, $failed, $payload);
        }
        if ($roster->driverProfile?->user) {
            $this->sendToUser($roster->driverProfile->user, 'Trip Vehicle Changed', $body, 'driver', $roster, $sent, $failed, $payload);
        }

        return compact('sent', 'failed');
    }

    public function sendTripDriverChange(Roster $roster, TripSheetEntry $entry, ?int $oldDriverId): array
    {
        $roster->load(['driverProfile.user.deviceTokens', 'vehicle']);
        $oldDriver = $oldDriverId ? DriverProfile::with('user.deviceTokens')->find($oldDriverId) : null;
        $sent = 0;
        $failed = 0;
        $trip = $entry->code ?: (string) $entry->id;
        $date = $roster->duty_date->format('d M Y');
        $payload = $this->tripPayload($roster, $entry) + ['type' => $oldDriverId ? 'trip_driver_change' : 'trip_allocated'];
        foreach ($this->operationsUsers((int) $roster->depot_id) as $user) {
            $this->sendToUser($user, 'Trip Driver Changed',
                "Driver for trip {$trip} on {$date} changed to {$roster->driverProfile->user->name}.",
                'operations', $roster, $sent, $failed, $payload);
        }
        $tripTime = $this->timeLabel($entry->departure_time);
        $reportTime = $this->timeLabel($roster->reporting_time)
            ?: ($entry->departure_time ? Carbon::parse($entry->departure_time)->subMinutes(20)->format('h:i a') : '-');
        $this->sendToUser($roster->driverProfile->user, $oldDriverId ? 'Trip Assignment Updated' : 'Trip Allocated',
            "Trip {$trip} on {$date} at {$tripTime}. Reporting time: {$reportTime}.", 'driver', $roster, $sent, $failed, $payload);
        if ($oldDriver?->user) {
            $this->sendToUser($oldDriver->user, 'Trip Assignment Changed',
                "You are no longer assigned to trip {$trip} on {$date}.", 'driver', $roster, $sent, $failed, $payload);
        }

        return compact('sent', 'failed');
    }

    public function send(
        Roster $roster,
        bool $driverChanged,
        bool $vehicleChanged,
        ?int $oldDriverProfileId = null,
    ): array {
        $roster->load([
            'depot:id,name',
            'driverProfile.user.deviceTokens',
            'vehicle:id,vehicle_no,vehicle_code',
        ]);

        $oldDriver = $oldDriverProfileId && $oldDriverProfileId !== $roster->driver_profile_id
            ? DriverProfile::with('user.deviceTokens')->find($oldDriverProfileId)
            : null;
        $operationsUsers = $this->operationsUsers((int) $roster->depot_id);
        $sent = 0;
        $failed = 0;

        foreach ($operationsUsers as $user) {
            $this->sendToUser(
                $user,
                'Roster Reassigned',
                $this->operationsMessage($roster, $driverChanged, $vehicleChanged, $oldDriver),
                'operations',
                $roster,
                $sent,
                $failed,
            );
        }

        if ($roster->driverProfile?->user) {
            $this->sendToUser(
                $roster->driverProfile->user,
                'Roster Assignment Updated',
                $this->currentDriverMessage($roster, $driverChanged, $vehicleChanged),
                'driver',
                $roster,
                $sent,
                $failed,
            );
        }

        if ($driverChanged && $oldDriver?->user) {
            $this->sendToUser(
                $oldDriver->user,
                'Roster Assignment Changed',
                $this->oldDriverMessage($roster),
                'driver',
                $roster,
                $sent,
                $failed,
            );
        }

        return compact('sent', 'failed');
    }

    private function operationsUsers(int $depotId): Collection
    {
        return User::query()
            ->role(['Controller', 'Supervisor'])
            ->where('is_active', true)
            ->where(function ($query) use ($depotId): void {
                $query->whereHas('controllerProfile', fn($profile) => $profile->where('depot_id', $depotId))
                    ->orWhereHas('supervisorProfile', fn($profile) => $profile->where('depot_id', $depotId));
            })
            ->with(['deviceTokens' => fn($query) => $query->where('app_type', 'operations')])
            ->get();
    }

    private function sendToUser(
        User $user,
        string $title,
        string $body,
        string $appType,
        Roster $roster,
        int &$sent,
        int &$failed,
        array $payload = [],
    ): void {
        $record = null;
        if (Schema::hasTable('app_notifications')) {
            $record = AppNotification::create([
                'user_id' => $user->id, 'type' => $payload['type'] ?? 'roster_reassignment',
                'title' => $title, 'body' => $body, 'priority' => 'high',
                'payload' => $payload + ['roster_id' => $roster->id, 'roster_code' => $roster->code],
                'dedupe_key' => 'roster:'.$roster->id.':user:'.$user->id.':'.bin2hex(random_bytes(12)),
            ]);
        }
        $tokens = $user->deviceTokens->where('app_type', $appType);

        if ($tokens->isEmpty()) {
            $failed++;
            $record?->update(['status' => 'failed', 'attempts' => 1, 'error' => 'No registered device token.']);
            return;
        }

        $delivered = false;
        foreach ($tokens as $device) {
            try {
                $response = $this->firebase->send($device->token, $title, $body, $payload + [
                    'type' => 'roster_reassignment',
                    'roster_id' => $roster->id,
                    'roster_code' => $roster->code,
                    'duty_date' => $roster->duty_date?->toDateString(),
                    'depot_id' => $roster->depot_id,
                    'driver_profile_id' => $roster->driver_profile_id,
                    'vehicle_id' => $roster->vehicle_id,
                ], $appType, ['user_id' => $user->id, 'user_name' => $user->name, 'user_code' => $user->code]);

                if ($response->successful()) {
                    $sent++;
                    $delivered = true;
                } else {
                    $failed++;
                    $this->deleteInvalidToken($device, $response->json());
                }
            } catch (Throwable) {
                $failed++;
            }
        }
        $record?->update(['status' => $delivered ? 'sent' : 'failed', 'attempts' => 1,
            'sent_at' => $delivered ? now() : null, 'error' => $delivered ? null : 'Firebase delivery failed.']);
    }

    private function timeLabel(?string $time): ?string
    {
        return $time ? Carbon::parse($time)->format('h:i a') : null;
    }

    private function tripPayload(Roster $roster, TripSheetEntry $entry): array
    {
        return [
            'trip_sheet_entry_id' => $entry->id,
            'trip_no' => $entry->code ?: (string) $entry->id,
            'trip_date' => $entry->sheet?->date?->toDateString() ?: $roster->duty_date?->toDateString(),
            'trip_time' => $entry->departure_time ? substr($entry->departure_time, 0, 5) : null,
            'reporting_time' => $roster->reporting_time ? substr($roster->reporting_time, 0, 5)
                : ($entry->departure_time ? Carbon::parse($entry->departure_time)->subMinutes(20)->format('H:i') : null),
        ];
    }

    private function operationsMessage(Roster $roster, bool $driverChanged, bool $vehicleChanged, ?DriverProfile $oldDriver): string
    {
        $changes = [];
        if ($driverChanged) {
            $changes[] = 'driver ' . ($oldDriver?->user?->name ?: '-') . ' to ' . ($roster->driverProfile?->user?->name ?: '-');
        }
        if ($vehicleChanged) {
            $changes[] = 'vehicle to ' . ($roster->vehicle?->vehicle_no ?: '-');
        }

        return "Roster {$roster->code} for {$roster->duty_date?->format('d M Y')} was reassigned: " . implode(', ', $changes) . '.';
    }

    private function currentDriverMessage(Roster $roster, bool $driverChanged, bool $vehicleChanged): string
    {
        if ($driverChanged) {
            return "You are assigned to roster {$roster->code} on {$roster->duty_date?->format('d M Y')} with vehicle " . ($roster->vehicle?->vehicle_no ?: '-') . '.';
        }

        return "Vehicle for roster {$roster->code} on {$roster->duty_date?->format('d M Y')} changed to " . ($roster->vehicle?->vehicle_no ?: '-') . '.';
    }

    private function oldDriverMessage(Roster $roster): string
    {
        return "You are no longer assigned to roster {$roster->code} on {$roster->duty_date?->format('d M Y')}.";
    }

    private function deleteInvalidToken(UserDeviceToken $device, array $response): void
    {
        $codes = collect(data_get($response, 'error.details', []))->pluck('errorCode')->filter()->all();

        if (array_intersect($codes, ['UNREGISTERED', 'INVALID_ARGUMENT'])) {
            $device->delete();
        }
    }
}
