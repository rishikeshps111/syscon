<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\VehicleResource;
use App\Models\Oem;
use App\Models\State;
use App\Models\TripSheet;
use App\Models\TripSheetEntry;
use App\Models\Vehicle;
use App\Models\VehicleDocument;
use App\Support\DepotAccess;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class VehicleController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorizeStaff($request);
        $filters = $request->validate([
            'search_text' => ['nullable', 'string', 'max:255'],
            'state_id' => ['nullable', 'integer', 'exists:states,id'],
            'oem_id' => ['nullable', 'integer', 'exists:oems,id'],
            'vehicle_type' => ['nullable', Rule::in(array_keys(Vehicle::TYPES))],
            'fuel_type' => ['nullable', Rule::in(array_keys(Vehicle::FUEL_TYPES))],
            'status' => ['nullable', Rule::in(array_keys(Vehicle::STATUSES))],
            'gps_enabled' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = $this->accessibleVehicles($request)->with('oem:id,oem_name');
        if (filled($filters['search_text'] ?? null)) {
            $search = trim($filters['search_text']);
            $query->where(fn (Builder $q) => $q->where('vehicle_no', 'like', "%{$search}%")
                ->orWhere('vehicle_code', 'like', "%{$search}%"));
        }
        foreach (['state_id', 'oem_id', 'vehicle_type', 'fuel_type', 'status', 'gps_enabled'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        $page = $query->orderByDesc('updated_at')->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 10);
        $page->through(fn (Vehicle $vehicle) => [
            'id' => $vehicle->id,
            'vehicle_code' => $vehicle->vehicle_code,
            'vehicle_no' => $vehicle->vehicle_no,
            'oem_id' => $vehicle->oem_id,
            'oem_name' => $vehicle->oem?->oem_name,
            'vehicle_type' => $vehicle->vehicle_type,
            'vehicle_type_name' => Vehicle::TYPES[$vehicle->vehicle_type] ?? $vehicle->vehicle_type,
            'fuel_type' => $vehicle->fuel_type,
            'fuel_type_name' => Vehicle::FUEL_TYPES[$vehicle->fuel_type] ?? $vehicle->fuel_type,
            'capacity_seating' => $vehicle->capacity_seating,
            'gps_enabled' => $vehicle->gps_enabled,
            'status' => $vehicle->status,
        ]);

        return response()->json(['success' => true, 'data' => $page]);
    }

    public function filterOptions(Request $request): JsonResponse
    {
        $this->authorizeStaff($request);
        $query = $this->accessibleVehicles($request);
        $types = (clone $query)->whereNotNull('vehicle_type')->distinct()->pluck('vehicle_type');
        $fuels = (clone $query)->whereNotNull('fuel_type')->distinct()->pluck('fuel_type');
        $statuses = (clone $query)->whereNotNull('status')->distinct()->pluck('status');
        $gpsValues = (clone $query)->distinct()->pluck('gps_enabled');

        return response()->json(['success' => true, 'data' => [
            'states' => State::query()->whereIn('id', (clone $query)->select('state_id'))
                ->orderBy('name')->get(['id', 'name']),
            'oems' => Oem::query()->whereIn('id', (clone $query)->select('oem_id'))
                ->orderBy('oem_name')->get(['id', 'oem_name']),
            'vehicle_types' => $types->sort()->values()->map(fn ($value) => [
                'value' => $value, 'label' => Vehicle::TYPES[$value] ?? $value,
            ]),
            'fuel_types' => $fuels->sort()->values()->map(fn ($value) => [
                'value' => $value, 'label' => Vehicle::FUEL_TYPES[$value] ?? $value,
            ]),
            'statuses' => $statuses->sort()->values(),
            'gps_enabled' => $gpsValues->map(fn ($value) => (bool) $value)->unique()->sort()->values(),
        ]]);
    }

    public function show(Request $request, Vehicle $vehicle): JsonResponse
    {
        $this->authorizeStaff($request);
        $vehicle = $this->accessibleVehicles($request)->with([
            'state:id,name', 'oem:id,oem_name', 'depot:id,name',
            'branch:id,name', 'vehicleClassification:id,title',
        ])->withCount(['maintenanceLogs', 'fuelLogs', 'documents'])
            ->findOrFail($vehicle->id);

        $documents = $vehicle->documents()->with('documentType:id,name')->latest('id')->get()
            ->map(fn (VehicleDocument $document) => [
                'id' => $document->id,
                'document_type' => $document->documentType?->name,
                'original_name' => $document->original_name,
                'is_verified' => $document->is_verified,
                'expiry_date' => $document->expiry_date?->toDateString(),
                'preview_url' => $document->file_path ? Storage::disk('public')->url($document->file_path) : null,
            ]);
        $assignmentQuery = TripSheetEntry::withoutGlobalScope('depot_access')
            ->whereHas('rosters', fn (Builder $query) => $query->where('vehicle_id', $vehicle->id));
        $assignmentCount = (clone $assignmentQuery)->count();
        $assignments = $assignmentQuery->with([
            'sheet' => fn ($query) => $query->withoutGlobalScope('depot_access')->select('id', 'code', 'date', 'status'),
            'rosters' => fn ($query) => $query->where('vehicle_id', $vehicle->id)
                ->with(['driverProfile' => fn ($profile) => $profile
                    ->withoutGlobalScope('depot_access')->with('user:id,code,name')])
                ->latest('rosters.id'),
        ])->orderByDesc(
            TripSheet::withoutGlobalScope('depot_access')->select('date')
                ->whereColumn('trip_sheets.id', 'trip_sheet_entries.trip_sheet_id')->limit(1)
        )->orderByDesc('trip_sheet_entries.id')->limit(5)->get()->map(function (TripSheetEntry $entry) {
            $roster = $entry->rosters->first();

            return [
                'id' => $entry->id,
                'roster_code' => $roster?->code,
                'trip_code' => $entry->sheet?->code,
                'driver_name' => $roster?->driverProfile?->user?->name,
                'trip_date' => $entry->sheet?->date?->toDateString(),
                'actual_start_time' => $entry->actual_start_time,
                'actual_reach_time' => $entry->actual_reach_time,
                'starting_km' => $entry->starting_km,
                'ending_km' => $entry->ending_km,
                'trip_status' => $entry->sheet?->status,
                'status' => $entry->sheet?->status,
            ];
        });
        $maintenance = $vehicle->maintenanceLogs()->latest('id')->limit(5)->get()
            ->map(fn ($log) => [
                'id' => $log->id,
                'maintenance_type' => $log->maintenance_type,
                'service_date' => $log->service_date?->toDateString(),
                'status' => $log->status,
            ]);
        $fuel = $vehicle->fuelLogs()->latest('id')->limit(5)->get()
            ->map(fn ($log) => [
                'id' => $log->id,
                'fuel_type' => $log->fuel_type,
                'quantity' => $log->quantity,
                'cost' => $log->cost,
                'date' => $log->date?->toDateString(),
            ]);

        return response()->json(['success' => true, 'data' => (new VehicleResource($vehicle))->resolve($request) + [
            'state_id' => $vehicle->state_id,
            'oem_id' => $vehicle->oem_id,
            'depot_id' => $vehicle->depot_id,
            'branch_id' => $vehicle->branch_id,
            'vehicle_classification_id' => $vehicle->vehicle_classification_id,
            'vehicle_classification' => $vehicle->vehicleClassification?->title,
            'vehicle_type_name' => Vehicle::TYPES[$vehicle->vehicle_type] ?? $vehicle->vehicle_type,
            'fuel_type_name' => Vehicle::FUEL_TYPES[$vehicle->fuel_type] ?? $vehicle->fuel_type,
            'summary' => [
                'assignments' => $assignmentCount,
                'maintenance_logs' => $vehicle->maintenance_logs_count,
                'fuel_logs' => $vehicle->fuel_logs_count,
                'documents' => $vehicle->documents_count,
            ],
            'documents' => $documents,
            'recent_assignments' => $assignments,
            'recent_maintenance' => $maintenance,
            'recent_fuel_logs' => $fuel,
        ]]);
    }

    public function previewDocument(Request $request, Vehicle $vehicle, VehicleDocument $document)
    {
        $this->authorizeStaff($request);
        $this->accessibleVehicles($request)->findOrFail($vehicle->id);
        abort_unless($document->vehicle_id === $vehicle->id, 404);
        abort_unless($document->file_path && Storage::disk('public')->exists($document->file_path), 404);

        return response()->file(Storage::disk('public')->path($document->file_path));
    }

    private function accessibleVehicles(Request $request): Builder
    {
        $depotIds = app(DepotAccess::class)->ids($request->user()) ?? [];

        return Vehicle::query()->whereIn('depot_id', $depotIds);
    }

    private function authorizeStaff(Request $request): void
    {
        abort_unless($request->user()->hasRole('Staff')
            && $request->user()->currentAccessToken()?->can('type:staff')
            && $request->user()->is_active && $request->user()->staff_api_enabled, 403);
    }

    public function detail(Request $request)
    {
        if ($request->user()->currentAccessToken()?->can('type:staff')) {
            $this->authorizeStaff($request);
            abort_unless($request->user()->staff_api_module === 'operations', 403);
        }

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
