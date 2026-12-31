<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Oem;
use App\Models\OemDocument;
use App\Models\State;
use App\Models\TripSheetEntry;
use App\Models\Vehicle;
use App\Support\DepotAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class OemController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorizeStaff($request);
        $filters = $request->validate([
            'search_text' => ['nullable', 'string', 'max:255'],
            'state_id' => ['nullable', 'integer', 'exists:states,id'],
            'oem_type' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', Rule::in(array_keys(Oem::STATUSES))],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = $this->accessibleOems($request)->with('state:id,name');
        if (filled($filters['search_text'] ?? null)) {
            $search = trim($filters['search_text']);
            $query->where(fn (Builder $q) => $q->where('oem_code', 'like', "%{$search}%")
                ->orWhere('oem_name', 'like', "%{$search}%")
                ->orWhere('short_name', 'like', "%{$search}%"));
        }
        foreach (['state_id', 'oem_type', 'status'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        $page = $query->orderByDesc('updated_at')->orderByDesc('id')->paginate($filters['per_page'] ?? 10);
        $page->through(fn (Oem $oem) => $this->summary($oem));

        return response()->json(['success' => true, 'data' => $page]);
    }

    public function filterOptions(Request $request): JsonResponse
    {
        $this->authorizeStaff($request);
        $query = $this->accessibleOems($request);

        return response()->json(['success' => true, 'data' => [
            'states' => State::query()->whereIn('id', (clone $query)->select('state_id'))->orderBy('name')->get(['id', 'name']),
            'oem_types' => (clone $query)->whereNotNull('oem_type')->distinct()->orderBy('oem_type')->pluck('oem_type'),
            'statuses' => Oem::STATUSES,
        ]]);
    }

    public function show(Request $request, Oem $oem): JsonResponse
    {
        $oem = $this->accessibleOem($request, $oem)->load(['state:id,name', 'verifiedBy:id,name']);

        return response()->json(['success' => true, 'data' => $this->summary($oem) + [
            'short_name' => $oem->short_name,
            'registration_type' => $oem->registration_type,
            'is_verified' => $oem->is_verified,
            'verification_status' => $oem->is_verified ? 'Verified' : 'Pending',
            'verified_by' => $oem->verifiedBy?->name,
            'verified_at' => $oem->verified_at?->toDateString(),
            'gst_number' => $oem->gst_number,
            'pan_number' => $oem->pan_number,
            'cin_number' => $oem->cin_number,
            'remarks' => $oem->remarks,
        ]]);
    }

    public function documents(Request $request, Oem $oem): JsonResponse
    {
        $this->accessibleOem($request, $oem);
        $documents = $oem->documents()->with('documentType:id,name')->latest('id')->get()
            ->map(fn (OemDocument $document) => [
                'id' => $document->id,
                'document_type' => $document->documentType?->name,
                'original_name' => $document->original_name,
                'is_verified' => $document->is_verified,
                'expiry_date' => $document->expiry_date?->toDateString(),
                'preview_url' => Storage::disk('public')->url($document->file_path),
            ]);

        return response()->json(['success' => true, 'data' => $documents]);
    }

    public function previewDocument(Request $request, Oem $oem, OemDocument $document)
    {
        $this->accessibleOem($request, $oem);
        abort_unless($document->oem_id === $oem->id, 404);
        abort_unless(Storage::disk('public')->exists($document->file_path), 404);

        return response()->file(Storage::disk('public')->path($document->file_path));
    }

    public function tripSheets(Request $request, Oem $oem): JsonResponse
    {
        $this->accessibleOem($request, $oem);
        $filters = $request->validate([
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'vehicle_id' => ['nullable', 'integer'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $ids = $this->depotIds($request);
        $vehicleIds = Vehicle::query()->where('oem_id', $oem->id)->whereIn('depot_id', $ids)->select('id');
        if (isset($filters['vehicle_id'])) {
            abort_unless((clone $vehicleIds)->whereKey($filters['vehicle_id'])->exists(), 404);
            $vehicleIds->whereKey($filters['vehicle_id']);
        }
        $query = TripSheetEntry::query()->with([
            'sheet.trip.route.startPoint', 'sheet.trip.route.endPoint',
            'sheet.trip.assignments.driverProfile.user', 'sheet.trip.assignments.vehicle',
            'driverProfile.user', 'vehicle',
        ])->join('trip_sheets', 'trip_sheet_entries.trip_sheet_id', '=', 'trip_sheets.id')
            ->whereHas('sheet.trip', fn (Builder $q) => $q->whereIn('depot_id', $ids))
            ->where(fn (Builder $q) => $q->whereIn('trip_sheet_entries.vehicle_id', (clone $vehicleIds)->select('id'))
                ->orWhereHas('sheet.trip.assignments', fn (Builder $assignment) => $assignment
                    ->whereIn('vehicle_id', (clone $vehicleIds)->select('id'))
                    ->whereColumn('from_date', '<=', 'trip_sheets.date')
                    ->whereColumn('to_date', '>=', 'trip_sheets.date')))
            ->when(isset($filters['date_from']), fn (Builder $q) => $q->whereDate('trip_sheets.date', '>=', $filters['date_from']))
            ->when(isset($filters['date_to']), fn (Builder $q) => $q->whereDate('trip_sheets.date', '<=', $filters['date_to']))
            ->select('trip_sheet_entries.*')->orderByDesc('trip_sheets.date')->orderByDesc('trip_sheet_entries.id');
        $page = $query->paginate($filters['per_page'] ?? 10);
        $allowedVehicleIds = (clone $vehicleIds)->pluck('id')->all();
        $page->through(function (TripSheetEntry $entry) use ($allowedVehicleIds) {
            $trip = $entry->sheet?->trip;
            $route = $trip?->route;
            $assignment = $trip?->assignments?->first(fn ($a) => $a->from_date?->lte($entry->sheet->date)
                && $a->to_date?->gte($entry->sheet->date) && in_array($a->vehicle_id, $allowedVehicleIds));
            $down = $entry->side === 'down';

            return [
                'id' => $entry->id, 'date' => $entry->sheet?->date?->toDateString(),
                'code' => $entry->code ?: $entry->sheet?->code, 'status' => $entry->status,
                'from' => $down ? $route?->endPoint?->name : $route?->startPoint?->name,
                'to' => $down ? $route?->startPoint?->name : $route?->endPoint?->name,
                'departure_time' => $entry->departure_time, 'arrival_time' => $entry->arrival_time,
                'actual_start_time' => $entry->actual_start_time, 'actual_reach_time' => $entry->actual_reach_time,
                'driver' => $entry->driverProfile?->user?->name ?: $assignment?->driverProfile?->user?->name,
                'vehicle' => $entry->vehicle?->vehicle_no ?: $assignment?->vehicle?->vehicle_no,
                'shift' => $entry->side,
                'delay_minutes' => $entry->departure_time && $entry->actual_start_time
                    ? (int) round(\Carbon\Carbon::parse($entry->departure_time)->diffInMinutes(
                        \Carbon\Carbon::parse($entry->actual_start_time), false)) : null,
            ];
        });

        return response()->json(['success' => true, 'data' => $page]);
    }

    private function summary(Oem $oem): array
    {
        return [
            'id' => $oem->id, 'oem_code' => $oem->oem_code, 'oem_name' => $oem->oem_name,
            'status' => $oem->status, 'oem_type' => $oem->oem_type,
            'state_id' => $oem->state_id, 'state' => $oem->state?->name,
            'updated_at' => $oem->updated_at?->toDateString(),
        ];
    }

    private function accessibleOem(Request $request, Oem $oem): Oem
    {
        $this->authorizeStaff($request);

        return $this->accessibleOems($request)->findOrFail($oem->id);
    }

    private function accessibleOems(Request $request): Builder
    {
        $ids = $this->depotIds($request);

        return Oem::query()->where(fn (Builder $q) => $q
            ->whereHas('depots', fn (Builder $d) => $d->whereIn('depot_id', $ids))
            ->orWhereHas('vehicles', fn (Builder $v) => $v->whereIn('depot_id', $ids)));
    }

    private function depotIds(Request $request): array
    {
        return app(DepotAccess::class)->ids($request->user()) ?? [];
    }

    private function authorizeStaff(Request $request): void
    {
        abort_unless($request->user()->hasRole('Staff')
            && $request->user()->currentAccessToken()?->can('type:staff')
            && $request->user()->is_active && $request->user()->staff_api_enabled, 403);
    }
}
