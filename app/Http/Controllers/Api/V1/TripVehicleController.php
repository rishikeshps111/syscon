<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\TripSheetEntry;
use App\Services\RosterReassignmentNotifier;
use App\Services\TripVehicleAssignment;
use App\Services\TripAssignmentTransfer;
use Illuminate\Http\Request;
use Throwable;

class TripVehicleController extends Controller
{
    public function available(Request $request, TripSheetEntry $tripSheetEntry, TripVehicleAssignment $assignments)
    {
        $roster = $assignments->context($request->user(), $tripSheetEntry);

        return response()->json([
            'success' => true,
            'data' => $assignments->available($roster, $tripSheetEntry, false, search: trim((string) $request->query('search', '')), allowBusy: true)->map(fn ($vehicle) => [
                'vehicle_id' => $vehicle->id,
                'vehicle_no' => $vehicle->vehicle_no,
                'vehicle_code' => $vehicle->vehicle_code,
                'depot_id' => $vehicle->depot_id,
                'conflicts' => app(TripAssignmentTransfer::class)->conflicts($roster, null, $vehicle->id),
            ]),
        ]);
    }

    public function update(Request $request, TripSheetEntry $tripSheetEntry, TripVehicleAssignment $assignments, RosterReassignmentNotifier $notifier)
    {
        $assignments->context($request->user(), $tripSheetEntry);
        $data = $request->validate(['vehicle_id' => ['required', 'integer', 'exists:vehicles,id'],
            'confirmation' => ['nullable', 'string', 'size:64']]);
        $roster = $assignments->context($request->user(), $tripSheetEntry);
        $transfer = app(TripAssignmentTransfer::class);
        $conflicts = array_values(array_filter($transfer->conflicts($roster, null, (int) $data['vehicle_id']),
            fn ($conflict) => $conflict['trip_sheet_entry_id'] !== $tripSheetEntry->id));
        if ($conflicts && ($data['confirmation'] ?? null) !== $transfer->fingerprint($conflicts)) {
            return response()->json(['success' => false, 'confirmation_required' => true,
                'conflicts' => $conflicts, 'confirmation' => $transfer->fingerprint($conflicts)], 409);
        }
        [$entry, $roster, $oldVehicleId] = $assignments->change($request->user(), $tripSheetEntry->id, $data['vehicle_id'], $data['confirmation'] ?? null);

        try {
            $notifications = $notifier->sendTripVehicleChange($roster, $entry, $oldVehicleId);
        } catch (Throwable $exception) {
            report($exception);
            $notifications = ['sent' => 0, 'failed' => 1];
        }

        return response()->json([
            'success' => true,
            'message' => 'Trip vehicle changed successfully.',
            'data' => ['trip_sheet_entry_id' => $entry->id, 'roster_id' => $roster->id, 'vehicle_id' => $entry->vehicle_id],
            'notifications' => $notifications,
        ]);
    }
}
