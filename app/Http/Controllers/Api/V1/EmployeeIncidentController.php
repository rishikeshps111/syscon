<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\EmployeeIncident;
use App\Models\IssueCategory;
use App\Models\IssueSubcategory;
use App\Models\TripSheetEntry;
use App\Models\User;
use App\Services\EmployeeIncidentInput;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class EmployeeIncidentController extends Controller
{
    private function depotIds(Request $request): array
    {
        $actor = $request->user();
        abort_unless($actor->hasRole('Supervisor') && $actor->currentAccessToken()?->can('type:supervisor')
            && $actor->is_active, 403);
        $depotIds = app(\App\Support\DepotAccess::class)->ids($actor) ?? [];
        abort_unless($depotIds, 403);

        return $depotIds;
    }

    private function people(array $depotIds): Builder
    {
        return User::query()->where(function (Builder $query) use ($depotIds): void {
            $query->where(fn (Builder $staff) => $staff->role('Staff')
                ->whereHas('staffProfile', fn (Builder $profile) => $profile->whereIn('depot_id', $depotIds)))
                ->orWhere(fn (Builder $drivers) => $drivers->role('Driver')
                    ->whereHas('driverProfile', fn (Builder $profile) => $profile->whereIn('depot_id', $depotIds)));
        });
    }

    private function person(Request $request, User $user): User
    {
        return $this->people($this->depotIds($request))->findOrFail($user->id);
    }

    private function incident(User $user, EmployeeIncident $incident): EmployeeIncident
    {
        abort_unless($incident->user_id === $user->id, 404);

        return $incident;
    }

    private function trips(User $user, array $depotIds): Builder
    {
        $query = TripSheetEntry::query()->whereHas('sheet.trip', fn (Builder $trip) => $trip->whereIn('trips.depot_id', $depotIds));
        if ($user->hasRole('Driver')) {
            $query->where('driver_profile_id', $user->driverProfile?->id ?? 0);
        }

        return $query;
    }

    public static function incidentData(EmployeeIncident $incident): array
    {
        return [
            'id' => $incident->id,
            'user_id' => $incident->user_id,
            'incident_date' => $incident->incident_date?->format('Y-m-d'),
            'incident_date_display' => $incident->incident_date?->format('d M Y'),
            'title' => $incident->title,
            'priority' => $incident->priority,
            'is_trip_related' => $incident->is_trip_related,
            'trip_sheet_entry_id' => $incident->trip_sheet_entry_id,
            'trip_sheet_entry_code' => $incident->tripEntry?->code,
            'issue_category_id' => $incident->issue_category_id,
            'issue_subcategory_id' => $incident->issue_subcategory_id,
            'issue_label' => $incident->issue_label,
            'sub_issue_label' => $incident->sub_issue_label,
            'custom_issue' => $incident->custom_issue,
            'remarks' => $incident->remarks,
            'created_by' => $incident->created_by,
            'creator_name' => $incident->creator?->name,
            'updated_by' => $incident->updated_by,
            'created_at' => $incident->created_at?->format('d M Y h:i a'),
            'updated_at' => $incident->updated_at?->format('d M Y h:i a'),
            'created_at_iso' => $incident->created_at?->toIso8601String(),
            'updated_at_iso' => $incident->updated_at?->toIso8601String(),
        ];
    }

    public function peopleSearch(Request $request): JsonResponse
    {
        $depotIds = $this->depotIds($request);
        $filters = $request->validate([
            'search_text' => ['nullable', 'string', 'max:255'],
            'type' => ['nullable', Rule::in(['staff', 'driver'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $query = $this->people($depotIds);
        if (filled($filters['type'] ?? null)) {
            $query->role(ucfirst($filters['type']));
        }
        if (filled($filters['search_text'] ?? null)) {
            $search = trim($filters['search_text']);
            $query->where(fn (Builder $users) => $users->where('name', 'like', "%{$search}%")
                ->orWhere('code', 'like', "%{$search}%")
                ->orWhere('ref_code', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%"));
        }
        $page = $query->orderBy('name')->orderBy('id')->paginate($filters['per_page'] ?? 10);
        $page->through(fn (User $user) => [
            'id' => $user->id, 'type' => $user->hasRole('Driver') ? 'driver' : 'staff',
            'name' => $user->name, 'code' => $user->code, 'ref_code' => $user->ref_code,
            'phone' => $user->phone, 'depot_id' => $user->driverProfile?->depot_id ?? $user->staffProfile?->depot_id,
        ]);

        return response()->json(['success' => true, 'data' => $page]);
    }

    public function index(Request $request, User $user): JsonResponse
    {
        $this->person($request, $user);
        $filters = $request->validate(['per_page' => ['nullable', 'integer', 'min:1', 'max:100']]);
        $page = EmployeeIncident::query()->where('user_id', $user->id)
            ->with(['tripEntry:id,code', 'creator:id,name'])
            ->orderByDesc('incident_date')->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 10);
        $page->through(fn (EmployeeIncident $incident) => $this->incidentData($incident));

        return response()->json(['success' => true, 'data' => $page]);
    }

    public function show(Request $request, User $user, EmployeeIncident $incident): JsonResponse
    {
        $this->person($request, $user);
        $this->incident($user, $incident)->load(['tripEntry:id,code', 'creator:id,name']);

        return response()->json(['success' => true, 'data' => $this->incidentData($incident)]);
    }

    public function store(Request $request, User $user, EmployeeIncidentInput $input): JsonResponse
    {
        $this->person($request, $user);
        $data = $input->validate($request, $this->trips($user, $this->depotIds($request)));
        $incident = EmployeeIncident::create($data + ['user_id' => $user->id, 'created_by' => $request->user()->id]);
        $incident->load(['tripEntry:id,code', 'creator:id,name']);

        return response()->json(['success' => true, 'message' => 'Incident added successfully.',
            'data' => $this->incidentData($incident)], 201);
    }

    public function update(Request $request, User $user, EmployeeIncident $incident, EmployeeIncidentInput $input): JsonResponse
    {
        $this->person($request, $user);
        $this->incident($user, $incident);
        $data = $input->validate($request, $this->trips($user, $this->depotIds($request)), $incident);
        $incident->update($data + ['updated_by' => $request->user()->id]);
        $incident->load(['tripEntry:id,code', 'creator:id,name']);

        return response()->json(['success' => true, 'message' => 'Incident updated successfully.',
            'data' => $this->incidentData($incident)]);
    }

    public function destroy(Request $request, User $user, EmployeeIncident $incident): JsonResponse
    {
        $this->person($request, $user);
        $this->incident($user, $incident);
        $incident->update(['deleted_by' => $request->user()->id]);
        $incident->delete();

        return response()->json(['success' => true, 'message' => 'Incident deleted successfully.']);
    }

    public function categories(Request $request): JsonResponse
    {
        $this->depotIds($request);

        return response()->json(['success' => true, 'data' => IssueCategory::query()->where('is_active', true)
            ->orderBy('name')->get(['id', 'code', 'name'])]);
    }

    public function subcategories(Request $request, IssueCategory $category): JsonResponse
    {
        $this->depotIds($request);
        abort_unless($category->is_active, 404);

        return response()->json(['success' => true, 'data' => IssueSubcategory::query()
            ->where('issue_category_id', $category->id)->where('is_active', true)
            ->orderBy('name')->get(['id', 'code', 'name'])]);
    }

    public function tripSearch(Request $request, User $user): JsonResponse
    {
        $this->person($request, $user);
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:255']]);
        $query = $this->trips($user, $this->depotIds($request))->whereNotNull('code');
        if (filled($filters['q'] ?? null)) {
            $search = trim($filters['q']);
            $query->where('code', 'like', "%{$search}%");
        }

        return response()->json(['success' => true, 'data' => $query->orderByDesc('id')->limit(20)
            ->get(['id', 'code'])]);
    }
}
