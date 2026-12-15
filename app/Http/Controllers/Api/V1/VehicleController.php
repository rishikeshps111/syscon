<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\VehicleResource;
use App\Models\TripSheetEntry;
use App\Models\Vehicle;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class VehicleController extends Controller
{
    public function detail(Request $request)
    {
        $vehicleCode = trim((string) ($request->input('vehicle_code') ?? $request->input('vehical_code') ?? ''));

        if ($vehicleCode === '') {
            $this->invalidVehicle();
        }

        $vehicle = Vehicle::with(['state', 'oem', 'depot', 'branch'])
            ->where('vehicle_code', $vehicleCode)
            ->first();

        if (! $vehicle) {
            $this->invalidVehicle();
        }

        $today = Carbon::today()->toDateString();
        $todayTrips = collect();
        $controllerUnverifiedCount = 0;
        $depotId = $this->userDepotId($request);

        if ($depotId) {
            $todayQuery = $this->todayTripsForVehicleQuery($vehicleCode, $today);
            $controllerUnverifiedCount = (clone $todayQuery)
                ->where(function (Builder $query): void {
                    $query->where('is_final_verified', false)
                        ->orWhereNull('is_final_verified');
                })
                ->count();
            $todayTrips = $todayQuery->latest()->get();
        }

        return (new VehicleResource($vehicle))->withTodayTrips($todayTrips, [
            'date' => Carbon::parse($today)->format('d M Y'),
            'total_count' => $todayTrips->count(),
            'is_final_verified_false_count' => $controllerUnverifiedCount,
        ]);
    }

    private function todayTripsForVehicleQuery(string $vehicleCode, string $today): Builder
    {
        return TripSheetEntry::query()
            ->with([
                'driverProfile.user',
                'vehicle',
                'sheet.trip.route.startPoint',
                'sheet.trip.route.endPoint',
                'sheet.trip.depot',
                'rosters',
            ])
            ->whereHas('sheet.trip')
            ->whereHas('sheet', fn(Builder $sheetQuery) => $sheetQuery->whereDate('date', $today))
            ->forVehicleCode($vehicleCode);
    }

    private function userDepotId(Request $request): ?int
    {
        $user = $request->user();
        if (! $user->hasAnyRole(['Controller', 'Supervisor'])) {
            return null;
        }
        return app(\App\Support\DepotAccess::class)->ids($user)[0] ?? null;
    }

    private function invalidVehicle(): never
    {
        throw ValidationException::withMessages([
            'vehicle_code' => 'invalid vehical',
        ]);
    }
}
