<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\District;
use App\Models\Route as ManagedRoute;
use App\Models\State;
use App\Support\DepotAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RouteController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorizeStaff($request);
        $filters = $request->validate([
            'search_text' => ['nullable', 'string', 'max:255'],
            'state_id' => ['nullable', 'integer', 'exists:states,id'],
            'district_id' => ['nullable', 'integer', 'exists:districts,id'],
            'route_type' => ['nullable', Rule::in(array_keys(ManagedRoute::ROUTE_TYPES))],
            'route_category' => ['nullable', Rule::in(array_keys(ManagedRoute::ROUTE_CATEGORIES))],
            'status' => ['nullable', Rule::in(array_keys(ManagedRoute::STATUSES))],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $query = $this->accessibleRoutes($request)->with([
            'startPoint' => fn ($query) => $query->withoutGlobalScope('depot_access')->select('id', 'name', 'short_name'),
            'endPoint' => fn ($query) => $query->withoutGlobalScope('depot_access')->select('id', 'name', 'short_name'),
        ]);
        if (filled($filters['search_text'] ?? null)) {
            $search = trim($filters['search_text']);
            $query->where(fn (Builder $q) => $q->where('route_code', 'like', "%{$search}%")
                ->orWhere('route_name', 'like', "%{$search}%"));
        }
        foreach (['state_id', 'district_id', 'route_type', 'route_category', 'status'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }
        $page = $query->orderByDesc('created_at')->orderByDesc('id')->paginate($filters['per_page'] ?? 10);
        $page->through(fn (ManagedRoute $route) => $this->summary($route));

        return response()->json(['success' => true, 'data' => $page]);
    }

    public function filterOptions(Request $request): JsonResponse
    {
        $this->authorizeStaff($request);
        $query = $this->accessibleRoutes($request);

        return response()->json(['success' => true, 'data' => [
            'states' => State::query()->whereIn('id', (clone $query)->select('state_id'))
                ->orderBy('name')->get(['id', 'name']),
            'districts' => District::query()->whereIn('id', (clone $query)->select('district_id'))
                ->orderBy('name')->get(['id', 'state_id', 'name']),
            'route_types' => (clone $query)->whereNotNull('route_type')->distinct()
                ->orderBy('route_type')->pluck('route_type'),
            'route_categories' => (clone $query)->whereNotNull('route_category')->distinct()
                ->orderBy('route_category')->pluck('route_category'),
            'statuses' => (clone $query)->whereNotNull('status')->distinct()
                ->orderBy('status')->pluck('status'),
        ]]);
    }

    public function show(Request $request, ManagedRoute $route): JsonResponse
    {
        $this->authorizeStaff($request);
        $route = $this->accessibleRoutes($request)->findOrFail($route->id);
        $route->load([
            'state:id,name', 'district:id,state_id,name',
            'startPoint' => fn ($query) => $query->withoutGlobalScope('depot_access')->select('id', 'name', 'short_name'),
            'endPoint' => fn ($query) => $query->withoutGlobalScope('depot_access')->select('id', 'name', 'short_name'),
            'stops' => fn ($query) => $query->orderBy('position')->orderBy('id'),
        ]);

        $stops = collect();
        if ($route->startPoint) {
            $stops->push([
                'id' => null,
                'depot_id' => $route->startPoint->id,
                'type' => 'start',
                'name' => $route->startPoint->name,
                'short_name' => $route->startPoint->short_name,
                'position' => 0,
                'expected_reach_time' => null,
            ]);
        }
        foreach ($route->stops as $stop) {
            $stops->push([
                'id' => $stop->id,
                'depot_id' => null,
                'type' => 'stop',
                'name' => $stop->name,
                'short_name' => null,
                'position' => $stop->position,
                'expected_reach_time' => $stop->expected_reach_time,
            ]);
        }
        if ($route->endPoint) {
            $stops->push([
                'id' => null,
                'depot_id' => $route->endPoint->id,
                'type' => 'end',
                'name' => $route->endPoint->name,
                'short_name' => $route->endPoint->short_name,
                'position' => ((int) $route->stops->max('position')) + 1,
                'expected_reach_time' => null,
            ]);
        }

        return response()->json(['success' => true, 'data' => $this->summary($route) + [
            'state' => $route->state?->name,
            'district' => $route->district?->name,
            'start_depot' => $route->startPoint ? [
                'id' => $route->startPoint->id,
                'name' => $route->startPoint->name,
                'short_name' => $route->startPoint->short_name,
            ] : null,
            'end_depot' => $route->endPoint ? [
                'id' => $route->endPoint->id,
                'name' => $route->endPoint->name,
                'short_name' => $route->endPoint->short_name,
            ] : null,
            'stops' => $stops,
        ]]);
    }

    private function summary(ManagedRoute $route): array
    {
        return [
            'id' => $route->id,
            'route_code' => $route->route_code,
            'route_name' => $route->route_name,
            'state_id' => $route->state_id,
            'district_id' => $route->district_id,
            'route_type' => $route->route_type,
            'route_category' => $route->route_category,
            'status' => $route->status,
            'start_point' => $route->startPoint?->name,
            'end_point' => $route->endPoint?->name,
            'start_point_short_name' => $route->startPoint?->short_name,
            'end_point_short_name' => $route->endPoint?->short_name,
            'total_distance_km' => $route->total_distance_km,
        ];
    }

    private function accessibleRoutes(Request $request): Builder
    {
        $ids = app(DepotAccess::class)->ids($request->user()) ?? [];

        return ManagedRoute::query()->where(fn (Builder $query) => $query
            ->whereIn('start_point_id', $ids)->orWhereIn('end_point_id', $ids));
    }

    private function authorizeStaff(Request $request): void
    {
        abort_unless($request->user()->hasRole('Staff')
            && $request->user()->currentAccessToken()?->can('type:staff')
            && $request->user()->is_active && $request->user()->staff_api_enabled, 403);
    }
}
