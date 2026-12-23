<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Leave;
use App\Models\LeaveType;
use App\Support\LeaveBalances;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class LeaveController extends Controller
{
    private const USER_RELATIONS = [
        'user.roles', 'user.staffProfile.designation', 'user.driverProfile.designation',
        'user.controllerProfile.designation', 'user.supervisorProfile.designation',
        'user.housekeepingProfile.designation', 'leaveType',
    ];

    public function types(Request $request): JsonResponse
    {
        $this->authorizeStaffToken($request);

        $types = LeaveType::query()->where('is_active', true)->orderBy('leave_name')->orderBy('id')
            ->get(['id', 'leave_name', 'short_name', 'applicable_for'])
            ->map(fn (LeaveType $type) => [
                'id' => $type->id,
                'name' => $type->leave_name,
                'short_name' => $type->short_name,
                'applicable_for' => $type->applicable_for,
            ]);

        return response()->json(['success' => true, 'data' => $types]);
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorizeStaffToken($request);

        $filters = $request->validate([
            'search_text' => ['nullable', 'string', 'max:255'],
            'user_type' => ['nullable', Rule::in(['Supervisor', 'Controller', 'Staff', 'Driver', 'Housekeeping'])],
            'leave_for' => ['nullable', Rule::in(['general', 'shift-based'])],
            'leave_type' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['Pending', 'Rejected', 'Approved'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = Leave::query()->with(self::USER_RELATIONS);

        if (filled($filters['leave_for'] ?? null)) {
            $query->where('leave_for', $filters['leave_for'] === 'shift-based' ? 'driver' : $filters['leave_for']);
        }

        if (filled($filters['user_type'] ?? null)) {
            $query->whereHas('user.roles', fn (Builder $roles) => $roles->where('name', $filters['user_type']));
        }
        if (filled($filters['status'] ?? null)) {
            $query->where('status', $filters['status']);
        }
        if (filled($filters['leave_type'] ?? null)) {
            $leaveType = $filters['leave_type'];
            $query->where(fn (Builder $leaves) => $leaves
                ->whereHas('leaveType', fn (Builder $types) => $types->where('leave_name', $leaveType)->orWhere('short_name', $leaveType))
                ->orWhere('driver_leave_type', $leaveType));
        }
        if (filled($filters['search_text'] ?? null)) {
            $search = trim($filters['search_text']);
            $query->where(fn (Builder $leaves) => $leaves
                ->where('code', 'like', "%{$search}%")
                ->orWhereHas('user', fn (Builder $users) => $users
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%"))
                ->orWhereHas('leaveType', fn (Builder $types) => $types
                    ->where('leave_name', 'like', "%{$search}%")
                    ->orWhere('short_name', 'like', "%{$search}%"))
                ->orWhere('driver_leave_type', 'like', "%{$search}%"));
        }

        $page = $query->orderByDesc('created_at')->orderByDesc('id')->paginate($filters['per_page'] ?? 10);
        $page->through(fn (Leave $leave) => $this->leaveData($leave));

        return response()->json(['success' => true, 'data' => $page]);
    }

    public function show(Request $request, Leave $leave): JsonResponse
    {
        $this->authorizeStaffToken($request);
        $leave = Leave::query()->with(self::USER_RELATIONS)->findOrFail($leave->id);

        $calculator = app(LeaveBalances::class);
        [$start, $end] = $calculator->financialYearRange();
        $balances = $calculator->activeLeaveTypesFor($leave->leave_for)->get()
            ->map(function (LeaveType $type) use ($calculator, $leave, $start, $end) {
                $balance = $calculator->leaveTypeBalance($leave->user_id, $type, $start, $end, null, $leave->leave_for);

                return [
                    'leave_type_id' => $balance['leave_type_id'],
                    'label' => $balance['label'],
                    'limit' => $balance['limit'],
                    'used' => $balance['used'],
                    'available' => $balance['remaining'],
                ];
            })->values();

        return response()->json(['success' => true, 'data' => $this->leaveData($leave) + [
            'financial_year_start' => $start->toDateString(),
            'financial_year_end' => $end->toDateString(),
            'balances' => $balances,
        ]]);
    }

    public function changeStatus(Request $request, Leave $leave): JsonResponse
    {
        $this->authorizeStaffToken($request);
        $validated = $request->validate([
            'status' => ['required', Rule::in(['Approved', 'Rejected'])],
            'remarks' => ['nullable', 'string'],
        ]);

        $leave = DB::transaction(function () use ($leave, $validated, $request): Leave {
            $record = Leave::query()->whereKey($leave->id)->lockForUpdate()->firstOrFail();
            if ($record->status !== 'Pending') {
                throw ValidationException::withMessages(['status' => ['Only pending leaves can be approved or rejected.']]);
            }

            $record->update([
                'status' => $validated['status'],
                'remarks' => $validated['remarks'] ?? $record->remarks,
                'updated_by' => $request->user()->id,
            ]);

            return $record;
        });

        return response()->json(['success' => true, 'message' => 'Leave status updated successfully.',
            'data' => $this->leaveData($leave->load(self::USER_RELATIONS))]);
    }

    private function authorizeStaffToken(Request $request): void
    {
        abort_unless($request->user()->hasRole('Staff')
            && $request->user()->currentAccessToken()?->can('type:staff')
            && $request->user()->is_active
            && $request->user()->staff_api_enabled, 403);
    }

    private function leaveData(Leave $leave): array
    {
        $user = $leave->user;
        $role = $user?->roles->first()?->name;
        $profile = match ($role) {
            'Staff' => $user->staffProfile,
            'Driver' => $user->driverProfile,
            'Controller' => $user->controllerProfile,
            'Supervisor' => $user->supervisorProfile,
            'Housekeeping' => $user->housekeepingProfile,
            default => null,
        };
        $designation = $profile?->designation;

        return [
            'id' => $leave->id,
            'code' => $leave->code,
            'leave_for' => $leave->leave_for,
            'leave_system' => Leave::TYPES[$leave->leave_for] ?? $leave->leave_for,
            'leave_type' => $leave->leaveType ? [
                'id' => $leave->leaveType->id,
                'name' => $leave->leaveType->leave_name,
                'short_name' => $leave->leaveType->short_name,
            ] : null,
            'driver_leave_type' => $leave->driver_leave_type,
            'from_date' => $leave->from_date?->toDateString(),
            'to_date' => $leave->to_date?->toDateString(),
            'leave_date' => $leave->leave_date?->toDateString(),
            'day_type' => $leave->day_type,
            'number_of_days' => $leave->number_of_days,
            'shift' => $leave->shift,
            'assigned_vehicle_route' => $leave->assigned_vehicle_route,
            'reason' => $leave->reason,
            'remarks' => $leave->remarks,
            'status' => $leave->status,
            'attachment_url' => $leave->attachment_path ? \Illuminate\Support\Facades\Storage::disk('public')->url($leave->attachment_path) : null,
            'user' => $user ? [
                'id' => $user->id,
                'code' => $user->code,
                'name' => $user->name,
                'role' => $role,
                'roles' => $user->roles->pluck('name')->values(),
                'designation' => $designation ? ['id' => $designation->id, 'name' => $designation->name] : null,
                'email' => $user->email,
                'phone' => $user->phone,
                'country_code' => $user->country_code,
            ] : null,
        ];
    }
}
