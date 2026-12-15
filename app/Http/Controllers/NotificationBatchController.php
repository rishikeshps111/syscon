<?php

namespace App\Http\Controllers;

use App\Models\Designation;
use App\Jobs\DeliverAppNotification;
use App\Models\AppNotification;
use App\Models\Depot;
use App\Models\NotificationBatch;
use App\Models\User;
use App\Services\AppPush;
use App\Services\FirebaseMessaging;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Yajra\DataTables\Facades\DataTables;

class NotificationBatchController extends Controller
{
    private function authorized(Request $request, string $action): void
    {
        abort_unless($request->user()?->can('notifications.'.$action), 403);
    }

    private function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'], 'message' => ['required', 'string', 'max:5000'],
            'priority' => ['required', Rule::in(['low', 'medium', 'high'])],
            'depot_ids' => ['nullable', 'array'], 'depot_ids.*' => ['integer', 'distinct', 'exists:depots,id'],
            'role_ids' => ['nullable', 'array'], 'role_ids.*' => ['integer', 'distinct', 'exists:roles,id'],
            'designation_ids' => ['nullable', 'array'], 'designation_ids.*' => ['integer', 'distinct', 'exists:designations,id'],
            'user_ids' => ['nullable', 'array'], 'user_ids.*' => ['integer', 'distinct', 'exists:users,id'],
        ];
    }

    private function recipients(array $targeting): Builder
    {
        $roles = $targeting['role_ids'] ?? [];
        $designations = $targeting['designation_ids'] ?? [];
        $depots = $targeting['depot_ids'] ?? [];
        $users = $targeting['user_ids'] ?? [];
        $profiles = ['driverProfile', 'staffProfile', 'controllerProfile', 'supervisorProfile'];

        return User::query()->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereHas('driverProfile')->orWhereHas('staffProfile')
                ->orWhereHas('controllerProfile')->orWhereHas('supervisorProfile')->orWhereHas('housekeepingProfile'))
            ->whereHas('deviceTokens', fn (Builder $query) => $query->whereIn('app_type', ['driver', 'operations']))
            ->where(function (Builder $query) use ($roles, $designations, $depots, $users, $profiles) {
            if ($roles) {
                $query->where(function (Builder $group) use ($roles, $designations, $depots, $profiles) {
                    $group->whereHas('roles', fn (Builder $role) => $role->whereIn('roles.id', $roles));
                    if ($designations || $depots) {
                        $group->where(function (Builder $profilesQuery) use ($designations, $depots, $profiles) {
                            foreach ($profiles as $relation) {
                                $profilesQuery->orWhereHas($relation, function (Builder $profile) use ($designations, $depots) {
                                    if ($designations) $profile->whereIn('designation_id', $designations);
                                    if ($depots) $profile->whereIn('depot_id', $depots);
                                });
                            }
                        });
                    }
                });
            }
            if ($users) $query->orWhereIn('users.id', $users);
        });
    }

    public function index(Request $request)
    {
        $this->authorized($request, 'view');
        if ($request->ajax()) {
            return DataTables::of(NotificationBatch::query()
                ->when(! $request->user()->hasRole('Super Admin'), fn ($q) => $q->where('created_by', $request->user()->id))
                ->orderByDesc('id'))
                ->addIndexColumn()
                ->editColumn('created_at', fn ($row) => $row->created_at?->format('d M Y h:i a'))
                ->addColumn('action', fn ($row) => view('notification-batches.action', compact('row'))->render())
                ->rawColumns(['action'])->make(true);
        }

        return view('notification-batches.index', [
            'roles' => \Spatie\Permission\Models\Role::whereIn('name', ['Driver', 'Staff', 'Controller', 'Supervisor'])->orderBy('name')->get(),
            'designations' => Designation::where('is_active', true)->orderBy('name')->get(),
            'depots' => Depot::orderBy('name')->get(),
        ]);
    }

    public function userSearch(Request $request)
    {
        $this->authorized($request, 'create');
        $data = $request->validate(['q' => ['nullable', 'string', 'max:255']]);
        $search = trim($data['q'] ?? '');
        return response()->json(User::query()->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereHas('driverProfile')->orWhereHas('staffProfile')
                ->orWhereHas('controllerProfile')->orWhereHas('supervisorProfile')->orWhereHas('housekeepingProfile'))
            ->whereHas('deviceTokens', fn (Builder $query) => $query->whereIn('app_type', ['driver', 'operations']))
            ->when($search, fn ($query) => $query->where(fn ($q) => $q->where('name', 'like', "%{$search}%")
                ->orWhere('code', 'like', "%{$search}%")
                ->orWhere('ref_code', 'like', "%{$search}%")))
            ->orderBy('name')->limit(20)->get(['id', 'name', 'code'])
            ->map(fn ($user) => ['id' => $user->id, 'text' => $user->name.' ('.($user->code ?: $user->id).')']));
    }

    public function preview(Request $request)
    {
        $this->authorized($request, 'create');
        $data = $request->validate($this->rules());
        abort_unless(($data['role_ids'] ?? []) || ($data['user_ids'] ?? []), 422);
        return response()->json(['success' => true, 'recipient_count' => $this->recipients($data)->count()]);
    }

    public function store(Request $request)
    {
        $this->authorized($request, 'create');
        $data = $request->validate($this->rules());
        abort_unless(($data['role_ids'] ?? []) || ($data['user_ids'] ?? []), 422);
        $batch = NotificationBatch::create([
            'title' => $data['title'], 'message' => $data['message'], 'priority' => $data['priority'],
            'targeting' => collect($data)->only(['depot_ids', 'role_ids', 'designation_ids', 'user_ids'])->all(),
            'recipient_count' => $this->recipients($data)->count(), 'created_by' => $request->user()->id,
        ]);
        return response()->json(['success' => true, 'id' => $batch->id, 'message' => 'Notification draft saved.'], 201);
    }

    public function show(Request $request, NotificationBatch $batch)
    {
        $this->authorized($request, 'view');
        $this->authorizeBatch($request, $batch);
        $targeting = $batch->targeting ?? [];
        return response()->json(['success' => true, 'data' => $batch,
            'created_by_name' => User::find($batch->created_by)?->name,
            'published_by_name' => User::find($batch->published_by)?->name,
            'created_at_display' => $batch->created_at?->format('d M Y h:i a'),
            'published_at_display' => $batch->published_at?->format('d M Y h:i a'),
            'targeting_labels' => [
                'depots' => Depot::whereKey($targeting['depot_ids'] ?? [])->orderBy('name')->pluck('name'),
                'roles' => \Spatie\Permission\Models\Role::whereKey($targeting['role_ids'] ?? [])->orderBy('name')->pluck('name'),
                'designations' => Designation::whereKey($targeting['designation_ids'] ?? [])->orderBy('name')->pluck('name'),
                'users' => User::whereKey($targeting['user_ids'] ?? [])->orderBy('name')->pluck('name'),
            ],
            'delivery' => DB::table('app_notifications')->where('notification_batch_id', $batch->id)
                ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')]);
    }

    public function publish(Request $request, NotificationBatch $batch, FirebaseMessaging $firebase)
    {
        $this->authorized($request, 'publish');
        $this->authorizeBatch($request, $batch);
        abort_unless($batch->status === 'draft', 422);
        DB::transaction(function () use ($request, $batch) {
            $batch = NotificationBatch::whereKey($batch->id)->lockForUpdate()->firstOrFail();
            abort_unless($batch->status === 'draft', 422);
            $batch->update(['status' => 'published', 'published_by' => $request->user()->id, 'published_at' => now()]);
            $batch->update(['recipient_count' => $this->recipients($batch->targeting ?? [])->count()]);
        });
        $this->recipients($batch->targeting ?? [])->with(['deviceTokens' => fn ($query) =>
            $query->whereIn('app_type', ['driver', 'operations'])])->orderBy('users.id')
            ->chunkById(100, function ($users) use ($batch, $firebase) {
                foreach ($users as $user) {
                    foreach ($user->deviceTokens->pluck('app_type')->unique() as $appType) {
                        $notification = AppNotification::firstOrCreate([
                            'dedupe_key' => "batch:{$batch->id}:user:{$user->id}:app:{$appType}",
                        ], [
                            'user_id' => $user->id, 'notification_batch_id' => $batch->id,
                            'type' => 'custom_message', 'title' => $batch->title, 'body' => $batch->message,
                            'priority' => $batch->priority,
                            'payload' => ['batch_id' => $batch->id, 'app_type' => $appType],
                        ]);
                        if ($notification->wasRecentlyCreated) {
                            (new DeliverAppNotification($notification->id))->handle($firebase);
                        }
                    }
                }
            });
        return response()->json(['success' => true, 'message' => 'Notification published.']);
    }

    public function retry(Request $request, NotificationBatch $batch)
    {
        $this->authorized($request, 'publish');
        $this->authorizeBatch($request, $batch);
        abort_unless($batch->status === 'published', 422);
        AppNotification::where('notification_batch_id', $batch->id)->where('status', 'failed')
            ->select('id')->chunkById(100, fn ($rows) => $rows->each(function ($row) {
                AppNotification::whereKey($row->id)->where('status', 'failed')->update(['status' => 'pending']);
                DeliverAppNotification::dispatch($row->id);
            }));
        return response()->json(['success' => true, 'message' => 'Failed deliveries queued for retry.']);
    }

    private function authorizeBatch(Request $request, NotificationBatch $batch): void
    {
        abort_unless($request->user()->hasRole('Super Admin') || (int) $batch->created_by === (int) $request->user()->id, 404);
    }
}
