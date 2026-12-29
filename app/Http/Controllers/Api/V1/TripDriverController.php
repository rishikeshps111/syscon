<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\TripSheetEntry;
use App\Services\RosterReassignmentNotifier;
use App\Services\TripDriverAssignment;
use App\Services\TripAssignmentTransfer;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Throwable;

class TripDriverController extends Controller
{
    public function available(Request $request, TripSheetEntry $tripSheetEntry, TripDriverAssignment $assignments)
    {
        $roster = $assignments->context($request->user(), $tripSheetEntry);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $perPage = $filters['per_page'] ?? 10;
        $page = $filters['page'] ?? LengthAwarePaginator::resolveCurrentPage();
        $drivers = $assignments->available($roster, $tripSheetEntry, false,
            search: trim($filters['search'] ?? ''), allowBusy: true);
        $result = new LengthAwarePaginator(
            $drivers->forPage($page, $perPage)->values(), $drivers->count(), $perPage, $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );
        $result->through(fn ($driver) => [
            'driver_profile_id' => $driver->id,
            'name' => $driver->user->name,
            'code' => $driver->user->code,
            'depot_id' => $driver->depot_id,
            'conflicts' => app(TripAssignmentTransfer::class)->conflicts($roster, $driver->id, null),
        ]);

        return response()->json([
            'success' => true,
            'data' => $result,
        ]);
    }

    public function update(Request $request, TripSheetEntry $tripSheetEntry, TripDriverAssignment $assignments, RosterReassignmentNotifier $notifier)
    {
        $assignments->context($request->user(), $tripSheetEntry);
        $data = $request->validate(['driver_profile_id' => ['required', 'integer', 'exists:driver_profiles,id'],
            'confirmation' => ['nullable', 'string', 'size:64']]);
        $roster = $assignments->context($request->user(), $tripSheetEntry);
        $transfer = app(TripAssignmentTransfer::class);
        $conflicts = array_values(array_filter($transfer->conflicts($roster, (int) $data['driver_profile_id'], null),
            fn ($conflict) => $conflict['trip_sheet_entry_id'] !== $tripSheetEntry->id));
        if ($conflicts && ($data['confirmation'] ?? null) !== $transfer->fingerprint($conflicts)) {
            return response()->json(['success' => false, 'confirmation_required' => true,
                'conflicts' => $conflicts, 'confirmation' => $transfer->fingerprint($conflicts)], 409);
        }
        [$entry, $roster, $oldDriverId] = $assignments->change($request->user(), $tripSheetEntry->id, $data['driver_profile_id'], $data['confirmation'] ?? null);

        try {
            $notifications = $notifier->sendTripDriverChange($roster, $entry, $oldDriverId);
        } catch (Throwable $exception) {
            report($exception);
            $notifications = ['sent' => 0, 'failed' => 1];
        }

        return response()->json([
            'success' => true,
            'message' => 'Trip driver changed successfully.',
            'data' => ['trip_sheet_entry_id' => $entry->id, 'roster_id' => $roster->id, 'driver_profile_id' => $entry->driver_profile_id],
            'notifications' => $notifications,
        ]);
    }
}
