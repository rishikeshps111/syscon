<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Route as ManagedRoute;
use App\Support\DepotAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RouteController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasRole('Staff')
            && $request->user()->currentAccessToken()?->can('type:staff')
            && $request->user()->is_active && $request->user()->staff_api_enabled, 403);
        $filters = $request->validate([
            'search_text' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', Rule::in(array_keys(ManagedRoute::STATUSES))],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $ids = app(DepotAccess::class)->ids($request->user()) ?? [];
        $query = ManagedRoute::query()->with(['startPoint:id,name', 'endPoint:id,name'])
            ->where(fn (Builder $q) => $q->whereIn('start_point_id', $ids)->orWhereIn('end_point_id', $ids));
        if (filled($filters['search_text'] ?? null)) {
            $search = trim($filters['search_text']);
            $query->where(fn (Builder $q) => $q->where('route_code', 'like', "%{$search}%")
                ->orWhere('route_name', 'like', "%{$search}%"));
        }
        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        $page = $query->orderByDesc('created_at')->orderByDesc('id')->paginate($filters['per_page'] ?? 10);
        $page->through(fn (ManagedRoute $route) => [
            'id' => $route->id, 'route_code' => $route->route_code,
            'route_name' => $route->route_name, 'status' => $route->status,
            'start_point' => $route->startPoint?->name, 'end_point' => $route->endPoint?->name,
            'total_distance_km' => $route->total_distance_km,
        ]);

        return response()->json(['success' => true, 'data' => $page]);
    }
}
