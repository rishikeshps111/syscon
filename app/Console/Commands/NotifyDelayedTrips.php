<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\FirebaseMessaging;
use App\Services\TodayTripViews;
use App\Support\DepotAccess;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Throwable;

class NotifyDelayedTrips extends Command
{
    protected $signature = 'trips:notify-delayed {--trace-user= : Print per-trip Firebase results for this user ID}';

    protected $description = 'Send Firebase alerts for today\'s unstarted trips delayed by over two hours.';

    public function handle(TodayTripViews $views, DepotAccess $access, FirebaseMessaging $firebase): int
    {
        $now = Carbon::now();
        $cutoff = $views->delayedCutoff($now);
        $traceUserId = $this->option('trace-user');
        if ($traceUserId !== null && (! ctype_digit((string) $traceUserId) || (int) $traceUserId < 1)) {
            $this->error('The trace user must be a positive user ID.');

            return self::FAILURE;
        }
        $traceUserId = $traceUserId === null ? null : (int) $traceUserId;
        $traceUserFound = false;
        $matched = 0;
        $accepted = 0;
        $failed = 0;

        if ($cutoff === null) {
            $this->line('Delayed trip alerts: 0 delayed trips, 0 recipient-trip pairs, 0 accepted by Firebase, 0 failed.');

            return self::SUCCESS;
        }

        $delayedTrips = $this->delayedEntries($now, $cutoff)->count();
        User::query()->role(['Controller', 'Supervisor'])->where('is_active', true)
            ->with('roles')->orderBy('id')->chunkById(100, function ($users) use ($access, $firebase, $now, $cutoff, $traceUserId, &$traceUserFound, &$matched, &$accepted, &$failed): void {
                foreach ($users as $user) {
                    if ($traceUserId === $user->id) {
                        $traceUserFound = true;
                    }
                    $depotIds = $access->ids($user);
                    if (! $depotIds) {
                        if ($traceUserId === $user->id) {
                            $this->line("User {$user->id}: no assigned depot, 0 matching trips.");
                        }
                        continue;
                    }

                    // A web caller's depot scope must not hide delayed trips at other depots.
                    $entries = $this->delayedEntries($now, $cutoff)
                        ->where(function ($query) use ($depotIds): void {
                            $query->where(function ($both) use ($depotIds): void {
                                $both->where('trips.trip_side', 'both')->whereIn('trips.depot_id', $depotIds);
                            })->orWhere(function ($oneWay) use ($depotIds): void {
                                $oneWay->where('trips.trip_side', '!=', 'both')->whereIn('trips.from_depot_id', $depotIds);
                            });
                        })
                        ->select('entries.id', 'entries.code', 'entries.service_code', 'entries.departure_time', 'sheets.date')
                        ->orderBy('entries.id')
                        ->get();

                    if ($entries->isEmpty()) {
                        if ($traceUserId === $user->id) {
                            $tokenCount = $user->deviceTokens()->where('app_type', 'operations')->distinct()->count('token');
                            $this->line("User {$user->id}: 0 matching trips, {$tokenCount} operations-app tokens, 0 accepted by Firebase, 0 failed.");
                        }
                        continue;
                    }

                    $tokens = $user->deviceTokens()->where('app_type', 'operations')->get()->unique('token');
                    $userAccepted = 0;
                    $userFailed = 0;
                    foreach ($entries as $entry) {
                        $matched++;
                        if ($tokens->isEmpty()) {
                            $failed++;
                            $userFailed++;
                            $this->warn("Trip {$entry->id}, user {$user->id}: no operations-app device token.");
                            if ($traceUserId === $user->id) {
                                $this->line("Trace user {$user->id}, trip {$entry->id}: no operations-app device token.");
                            }
                            continue;
                        }

                        $code = $entry->service_code ?: ($entry->code ?: (string) $entry->id);
                        foreach ($tokens as $device) {
                            try {
                                $response = $firebase->send(
                                    $device->token,
                                    'Trip delayed',
                                    "Trip {$code} scheduled at ".substr($entry->departure_time, 0, 5).' has not started.',
                                    ['type' => 'trip_delayed', 'trip_sheet_entry_id' => $entry->id,
                                        'date' => $entry->date, 'view' => 'delayed'],
                                    'operations',
                                    ['user_id' => $user->id, 'user_name' => $user->name, 'user_code' => $user->code]
                                );
                                if ($response->successful()) {
                                    $accepted++;
                                    $userAccepted++;
                                    if ($traceUserId === $user->id) {
                                        $messageId = $response->json('name') ?: '-';
                                        $this->line("Trace user {$user->id}, trip {$entry->id}, device {$device->id}: FCM accepted; message ID {$messageId}.");
                                    }
                                } else {
                                    $failed++;
                                    $userFailed++;
                                    $this->warn("Trip {$entry->id}, user {$user->id}: Firebase rejected the alert.");
                                    $errorCodes = collect(data_get($response->json(), 'error.details', []))->pluck('errorCode')->all();
                                    if ($traceUserId === $user->id) {
                                        $errorCode = $response->json('error.status') ?: ($errorCodes[0] ?? 'HTTP '.$response->status());
                                        $this->line("Trace user {$user->id}, trip {$entry->id}, device {$device->id}: FCM rejected; {$errorCode}.");
                                    }
                                    if (array_intersect($errorCodes, ['UNREGISTERED', 'INVALID_ARGUMENT'])) {
                                        $device->delete();
                                    }
                                }
                            } catch (Throwable $exception) {
                                $failed++;
                                $userFailed++;
                                $this->warn("Trip {$entry->id}, user {$user->id}: Firebase send error (".$exception::class.').');
                                if ($traceUserId === $user->id) {
                                    $this->line("Trace user {$user->id}, trip {$entry->id}, device {$device->id}: send error; ".$exception::class.'.');
                                }
                            }
                        }
                    }
                    $this->line("User {$user->id}: {$entries->count()} matching trips, {$tokens->count()} operations-app tokens, {$userAccepted} accepted by Firebase, {$userFailed} failed.");
                }
            });

        if ($traceUserId !== null && ! $traceUserFound) {
            $this->line("Trace user {$traceUserId}: no active Controller/Supervisor recipient found.");
        }
        $this->line("Delayed trip alerts: {$delayedTrips} delayed trips, {$matched} recipient-trip pairs, {$accepted} accepted by Firebase, {$failed} failed.");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function delayedEntries(Carbon $now, string $cutoff): QueryBuilder
    {
        return DB::table('trip_sheet_entries as entries')
            ->join('trip_sheets as sheets', 'sheets.id', '=', 'entries.trip_sheet_id')
            ->join('trips', 'trips.id', '=', 'sheets.trip_id')
            ->whereDate('sheets.date', $now->toDateString())
            ->whereNotIn('entries.status', ['verification_completed', 'cancelled'])
            ->whereNull('entries.actual_start_time')
            ->whereNotNull('entries.departure_time')
            ->where('entries.departure_time', '<', $cutoff);
    }
}
