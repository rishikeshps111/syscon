<?php

namespace App\Http\Controllers;

use App\Models\Depot;
use App\Models\SalaryComponent;
use App\Models\SalaryRevision;
use App\Models\User;
use App\Services\AppPush;
use App\Support\SalaryComponents;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Yajra\DataTables\Facades\DataTables;

class SalaryRevisionController extends Controller
{
    private function authorizeAction(Request $request, string $action): void
    {
        abort_unless($request->user()?->can('salary-revisions.'.$action), 403);
    }

    public function index(Request $request)
    {
        $this->authorizeAction($request, 'view');
        if ($request->ajax()) {
            return DataTables::of(SalaryRevision::query()->withCount('items')->orderByDesc('id'))
                ->addIndexColumn()->editColumn('effective_month', fn ($row) => $row->effective_month?->format('M Y'))
                ->addColumn('action', fn ($row) => '<button class="btn btn-sm btn-outline-primary view-revision" data-id="'.$row->id.'">View</button>'
                    .($row->status === 'draft' && $request->user()->can('salary-revisions.publish')
                        ? ' <button class="btn btn-sm btn-success publish-revision" data-id="'.$row->id.'">Publish</button>' : ''))
                ->rawColumns(['action'])->make(true);
        }
        return view('salary-revisions.index', ['depots' => Depot::orderBy('name')->get()]);
    }

    public function userSearch(Request $request)
    {
        $this->authorizeAction($request, 'create');
        $data = $request->validate(['q' => ['nullable', 'string', 'max:255'],
            'type' => ['nullable', Rule::in(['individual', 'depot_staff'])],
            'depot_id' => ['nullable', 'integer', 'exists:depots,id']]);
        $search = trim($data['q'] ?? '');
        $query = User::query()->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereHas('driverProfile')->orWhereHas('staffProfile'));
        if (($data['type'] ?? '') === 'depot_staff') {
            $query->role('Staff')->where(function (Builder $staff) use ($data): void {
                $depotId = $data['depot_id'] ?? 0;
                $staff->whereHas('staffProfile', fn (Builder $profile) => $profile->where('depot_id', $depotId))
                    ->orWhereHas('additionalStaffDepots', fn (Builder $depots) => $depots->where('depots.id', $depotId));
            });
        } else {
            $query->role(['Driver', 'Staff']);
        }
        return response()->json($query->when($search, fn ($q) => $q->where(fn ($name) => $name
            ->where('users.name', 'like', "%{$search}%")->orWhere('users.code', 'like', "%{$search}%")))
            ->orderBy('users.name')->limit(20)->get(['users.id', 'users.name', 'users.code'])
            ->map(fn ($user) => ['id' => $user->id, 'text' => $user->name.' ('.($user->code ?: $user->id).')']));
    }

    private function basicComponent(User $user): SalaryComponent
    {
        $role = $user->hasRole('Driver') ? 'Driver' : 'Staff';
        $designationId = $role === 'Driver' ? $user->driverProfile?->designation_id : $user->staffProfile?->designation_id;
        $component = SalaryComponents::forRole($role, $designationId)
            ->first(fn ($item) => $item->type === 'earning' && strcasecmp(trim($item->component_name), 'Basic') === 0);
        if (! $component) throw ValidationException::withMessages(['user_ids' => "Basic earning component is missing for {$user->name}."]);
        return $component;
    }

    public function store(Request $request)
    {
        $this->authorizeAction($request, 'create');
        $data = $request->validate([
            'type' => ['required', Rule::in(['individual', 'depot_staff'])],
            'effective_month' => ['required', 'date_format:Y-m-d'],
            'depot_id' => ['required_if:type,depot_staff', 'nullable', 'integer', 'exists:depots,id'],
            'user_ids' => ['required', 'array', 'min:1'], 'user_ids.*' => ['integer', 'distinct', 'exists:users,id'],
            'percentage' => ['required_if:type,depot_staff', 'nullable', 'numeric', 'gt:0', 'max:1000'],
            'new_basic_amount' => ['required_if:type,individual', 'nullable', 'numeric', 'gt:0', 'max:9999999999'],
        ]);
        $effective = \Carbon\Carbon::parse($data['effective_month']);
        if ($effective->day !== 1 || $effective->lt(today()->startOfMonth())) {
            throw ValidationException::withMessages(['effective_month' => 'Choose the first day of the current or a future month.']);
        }
        if ($data['type'] === 'individual' && count($data['user_ids']) !== 1) {
            throw ValidationException::withMessages(['user_ids' => 'Select exactly one person.']);
        }
        $users = User::whereKey($data['user_ids'])->where('is_active', true)->get();
        if ($users->count() !== count($data['user_ids'])) throw ValidationException::withMessages(['user_ids' => 'Select active people.']);
        foreach ($users as $user) {
            $ownerDepots = app(\App\Support\DepotAccess::class)->ids($user) ?? [];
            $actorDepots = app(\App\Support\DepotAccess::class)->ids($request->user());
            abort_unless($actorDepots === null || (bool) array_intersect($actorDepots, $ownerDepots), 403);
        }
        foreach ($users as $user) {
            if ($data['type'] === 'depot_staff') {
                if (! $user->hasRole('Staff') || ! in_array((int) $data['depot_id'], app(\App\Support\DepotAccess::class)->ids($user) ?? [], true)) {
                    throw ValidationException::withMessages(['user_ids' => 'Select Staff from the chosen depot only.']);
                }
            } elseif (! $user->hasAnyRole(['Driver', 'Staff'])) {
                throw ValidationException::withMessages(['user_ids' => 'Select a Driver or Staff member.']);
            }
        }
        $revision = DB::transaction(function () use ($request, $data, $users) {
            $revision = SalaryRevision::create([
                'type' => $data['type'], 'depot_id' => $data['depot_id']
                    ?? ($users->first()?->driverProfile?->depot_id ?: $users->first()?->staffProfile?->depot_id),
                'effective_month' => $data['effective_month'], 'percentage' => $data['percentage'] ?? null,
                'created_by' => $request->user()->id,
            ]);
            foreach ($users as $user) {
                $component = $this->basicComponent($user);
                $old = (float) (SalaryComponents::valuesForPeriod($user, $data['effective_month'])->get($component->id)
                    ?? $component->template_default_amount ?? 0);
                $new = $data['type'] === 'depot_staff'
                    ? round($old * (1 + (float) $data['percentage'] / 100), 2)
                    : round((float) $data['new_basic_amount'], 2);
                if ($new <= $old) throw ValidationException::withMessages(['new_basic_amount' => 'A salary hike must increase Basic.']);
                $revision->items()->create(['user_id' => $user->id, 'salary_component_id' => $component->id,
                    'old_amount' => $old, 'new_amount' => $new]);
            }
            return $revision;
        });
        return response()->json(['success' => true, 'id' => $revision->id, 'message' => 'Salary revision draft saved.'], 201);
    }

    public function show(Request $request, SalaryRevision $revision)
    {
        $this->authorizeAction($request, 'view');
        $items = $revision->items()->join('users', 'users.id', '=', 'salary_revision_items.user_id')
            ->select('salary_revision_items.*', 'users.name as user_name')->get();
        return response()->json(['success' => true, 'data' => $revision, 'items' => $items]);
    }

    public function publish(Request $request, SalaryRevision $revision, AppPush $push)
    {
        $this->authorizeAction($request, 'publish');
        DB::transaction(function () use ($request, $revision, $push) {
            $revision = SalaryRevision::whereKey($revision->id)->lockForUpdate()->firstOrFail();
            abort_unless($revision->status === 'draft', 422);
            if ($revision->effective_month->lt(today()->startOfMonth())) {
                throw ValidationException::withMessages(['effective_month' => 'The effective month has passed. Create a new revision.']);
            }
            foreach ($revision->items as $item) {
                $user = User::findOrFail($item->user_id);
                $current = (float) (SalaryComponents::valuesForPeriod($user,
                    $revision->effective_month->toDateString())->get($item->salary_component_id)
                    ?? $this->basicComponent($user)->template_default_amount ?? 0);
                if (round($current, 2) !== round((float) $item->old_amount, 2)) {
                    throw ValidationException::withMessages(['user_ids' => 'Salary values changed since this draft. Create a new revision.']);
                }
            }
            $revision->update(['status' => 'published', 'published_by' => $request->user()->id, 'published_at' => now()]);
            foreach ($revision->items as $item) {
                $user = User::find($item->user_id);
                if ($user) $push->send($user, 'salary_revision', 'Salary Revised',
                    'Your salary has been revised. Please view your details in the app.',
                    ['salary_revision_id' => $revision->id, 'effective_month' => $revision->effective_month->toDateString()],
                    "salary-revision:{$revision->id}:user:{$user->id}");
            }
        });
        return response()->json(['success' => true, 'message' => 'Salary revision published.']);
    }
}
