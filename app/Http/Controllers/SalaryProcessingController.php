<?php

namespace App\Http\Controllers;

use App\Models\AttendanceConsolidateImport;
use App\Models\Depot;
use App\Models\Leave;
use App\Models\SalaryProcessing;
use App\Models\SalaryProcessingItem;
use App\Models\TripSheetEntryDor;
use App\Models\User;
use App\Support\SalaryComponents;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Yajra\DataTables\Facades\DataTables;

class SalaryProcessingController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            'auth',
            new Middleware(PermissionMiddleware::using('salary-processing.view'), ['index', 'show', 'users']),
            new Middleware(PermissionMiddleware::using('salary-processing.create'), ['create', 'store']),
            new Middleware(PermissionMiddleware::using('salary-processing.edit'), ['edit', 'update', 'editUsers']),
            new Middleware(PermissionMiddleware::using('salary-processing.delete'), ['destroy']),
            new Middleware(PermissionMiddleware::using('salary-processing.approve'), ['approve']),
        ];
    }

    public function index(Request $request)
    {
        if ($request->ajax()) {
            $query = SalaryProcessing::with(['depot', 'attendanceImport', 'creator', 'approver'])
                ->withCount('items')
                ->latest();

            foreach (['year', 'month', 'depot_id'] as $field) {
                if ($request->filled($field)) {
                    $query->where($field, $request->input($field));
                }
            }

            return DataTables::of($query)
                ->addIndexColumn()
                ->addColumn('checkbox', fn ($row) => '<input type="checkbox" class="row-check" value="'.$row->id.'">')
                ->addColumn('month_name', fn ($row) => Carbon::create($row->year, $row->month, 1)->format('F'))
                ->addColumn('depot_name', fn ($row) => $row->depot?->name ?? '-')
                ->addColumn('attendance_import', fn ($row) => $row->attendanceImport?->original_filename ?? '-')
                ->addColumn('created_by_name', fn ($row) => $row->creator?->name ?? '-')
                ->addColumn('created_date_time', fn ($row) => $row->created_at?->format('d-m-Y h:i A') ?? '-')
                ->addColumn('approved_by_name', fn ($row) => $row->approver ? $row->approver->name.'<br><small>'.$row->approved_at?->format('d-m-Y h:i A').'</small>' : '-')
                ->addColumn('approval_status_label', fn ($row) => $this->approvalStatusBadge($row))
                ->addColumn('action', fn ($row) => view('salary-processing.partials.action', compact('row'))->render())
                ->rawColumns(['checkbox', 'approved_by_name', 'approval_status_label', 'action'])
                ->make(true);
        }

        return view('salary-processing.index', $this->commonData());
    }

    public function create(Request $request)
    {
        $filters = $this->validatedFilters($request, false);
        return view('salary-processing.form', $this->commonData() + [
            'record' => null,
            'rows' => collect(),
            'filters' => $filters,
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validatedPayload($request);

        DB::transaction(function () use ($data) {
            $processing = SalaryProcessing::updateOrCreate(
                collect($data)->only(['year', 'month', 'depot_id'])->all(),
                collect($data)->only(['salary_date', 'payment_method', 'remarks'])->merge([
                    'attendance_consolidate_import_id' => $data['attendance_consolidate_import_id'],
                    'status' => 'Completed',
                    'created_by' => auth()->id(),
                    'updated_by' => auth()->id(),
                    'approved_by' => null,
                    'approved_at' => null,
                ])->all()
            );

            $this->syncItems($processing, $data);
        });

        return redirect()->route('salary-processing.index')->with('success', 'Salary processing saved successfully.');
    }

    public function edit(SalaryProcessing $salaryProcessing)
    {
        return view('salary-processing.form', $this->commonData() + [
            'record' => $salaryProcessing,
            'rows' => collect(),
            'filters' => [
                'year' => $salaryProcessing->year,
                'month' => $salaryProcessing->month,
                'depot_id' => $salaryProcessing->depot_id,
                'attendance_consolidate_import_id' => $salaryProcessing->attendance_consolidate_import_id,
            ],
        ]);
    }

    public function update(Request $request, SalaryProcessing $salaryProcessing)
    {
        $data = $this->validatedPayload($request);

        DB::transaction(function () use ($data, $salaryProcessing) {
            $salaryProcessing->update(collect($data)->only(['salary_date', 'payment_method', 'remarks'])->merge([
                'year' => $data['year'],
                'month' => $data['month'],
                'depot_id' => $data['depot_id'],
                'attendance_consolidate_import_id' => $data['attendance_consolidate_import_id'],
                'status' => $salaryProcessing->status === 'Approved' ? 'Completed' : $salaryProcessing->status,
                'updated_by' => auth()->id(),
                'approved_by' => null,
                'approved_at' => null,
            ])->all());

            $this->syncItems($salaryProcessing, $data);
        });

        return redirect()->route('salary-processing.index')->with('success', 'Salary processing updated successfully.');
    }

    public function destroy(SalaryProcessing $salaryProcessing)
    {
        $salaryProcessing->delete();

        return response()->json(['success' => true, 'message' => 'Salary processing deleted successfully.']);
    }

    public function approve(SalaryProcessing $salaryProcessing)
    {
        $salaryProcessing->update([
            'status' => 'Approved',
            'approved_by' => auth()->id(),
            'approved_at' => now(),
            'updated_by' => auth()->id(),
        ]);

        return response()->json(['success' => true, 'message' => 'Salary processing approved successfully.']);
    }

    public function users(Request $request)
    {
        $filters = $this->validatedFilters($request, true);
        $page = $request->validate(['page' => ['sometimes', 'integer', 'min:1']])['page'] ?? 1;
        $hasMore = false;
        $rows = $this->salaryRows($filters, (int) $page, $hasMore);

        return response()->json(['rows' => $rows, 'has_more' => $hasMore,
            'attendance_import_id' => $filters['attendance_consolidate_import_id']]);
    }

    public function editUsers(Request $request, SalaryProcessing $salaryProcessing)
    {
        $page = $request->validate(['page' => ['sometimes', 'integer', 'min:1']])['page'] ?? 1;
        $items = $salaryProcessing->items()->with(['user.roles', 'user.driverProfile.depot', 'user.driverProfile.designation',
            'user.housekeepingProfile.depot', 'user.housekeepingProfile.designation', 'user.staffProfile.depot',
            'user.staffProfile.designation', 'user.controllerProfile.depot', 'user.controllerProfile.designation',
            'user.supervisorProfile.depot', 'user.supervisorProfile.designation', 'salaryProcessing'])
            ->leftJoin('users', 'users.id', '=', 'salary_processing_items.user_id')
            ->orderBy('users.name')->orderBy('salary_processing_items.id')
            ->select('salary_processing_items.*')->simplePaginate(10, ['*'], 'page', (int) $page);

        return response()->json(['rows' => $items->getCollection()->map(fn ($item) => $this->storedRow($item))->values(),
            'has_more' => $items->hasMorePages(),
            'attendance_import_id' => $salaryProcessing->attendance_consolidate_import_id]);
    }

    private function validatedFilters(Request $request, bool $requireUserSelection): array
    {
        $rules = [
            'year' => ['nullable', 'integer', 'between:2000,2100'],
            'month' => ['nullable', 'integer', 'between:1,12'],
            'depot_id' => [$requireUserSelection ? 'required' : 'nullable', 'integer', 'exists:depots,id'],
        ];

        $validated = $request->validate($rules);

        return [
            'year' => (int) ($validated['year'] ?? date('Y')),
            'month' => (int) ($validated['month'] ?? date('n')),
            'depot_id' => isset($validated['depot_id']) ? (int) $validated['depot_id'] : null,
            'attendance_consolidate_import_id' => ($validated['depot_id'] ?? null)
                ? AttendanceConsolidateImport::where('year', (int) ($validated['year'] ?? date('Y')))
                    ->where('month', (int) ($validated['month'] ?? date('n')))
                    ->where('depot_id', (int) $validated['depot_id'])->latest('id')->value('id')
                : null,
        ];
    }

    private function validatedPayload(Request $request): array
    {
        if ($request->exists('items_json')) {
            $encodedItems = $request->input('items_json');
            try {
                $items = is_string($encodedItems)
                    ? json_decode($encodedItems, true, 512, JSON_THROW_ON_ERROR)
                    : null;
            } catch (\JsonException $exception) {
                throw ValidationException::withMessages(['items' => 'The employee items payload is invalid. Please reload the form and try again.']);
            }

            if (! is_array($items) || ! array_is_list($items) || ! str_starts_with(ltrim($encodedItems), '[')) {
                throw ValidationException::withMessages(['items' => 'The employee items payload must be a list.']);
            }

            $request->merge(['items' => $items]);
        }

        $data = $request->validate([
            'year' => ['required', 'integer', 'between:2000,2100'],
            'month' => ['required', 'integer', 'between:1,12'],
            'depot_id' => ['required', 'integer', 'exists:depots,id'],
            'attendance_consolidate_import_id' => ['required', 'integer', 'exists:attendance_consolidate_imports,id'],
            'salary_date' => ['nullable', 'date'],
            'payment_method' => ['required', Rule::in(array_keys(SalaryProcessing::PAYMENT_METHODS))],
            'remarks' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.user_id' => ['required', 'integer', 'exists:users,id'],
            'items.*.recalculate_esi' => ['nullable', 'boolean'],
            'items.*.recalculate_employer_esi' => ['nullable', 'boolean'],
            'items.*.employer_esi' => ['nullable', 'numeric', 'min:0', 'max:9999999999', 'decimal:0,2'],
            'items.*.esi' => ['nullable', 'numeric', 'min:0', 'max:9999999999', 'decimal:0,2'],
            'items.*.tds' => ['nullable', 'numeric', 'min:0', 'max:9999999999', 'decimal:0,2'],
            'items.*.salary_advance' => ['nullable', 'numeric', 'min:0', 'max:9999999999', 'decimal:0,2'],
            'items.*.lwf' => ['nullable', 'numeric', 'min:0', 'max:9999999999', 'decimal:0,2'],
            'items.*.penalty' => ['nullable', 'numeric', 'min:0', 'max:9999999999', 'decimal:0,2'],
            'items.*.deduction' => ['nullable', 'numeric', 'min:0'],
            'items.*.incentive' => ['nullable', 'numeric', 'min:0'],
            'items.*.unauthorized_leaves' => ['nullable', 'numeric', 'min:0'],
            'items.*.selected_components' => ['sometimes', 'array'],
            'items.*.selected_components.*' => ['integer'],
        ]);

        $import = AttendanceConsolidateImport::findOrFail($data['attendance_consolidate_import_id']);
        if ((int) $import->year !== (int) $data['year'] || (int) $import->month !== (int) $data['month'] || (int) $import->depot_id !== (int) $data['depot_id']) {
            throw ValidationException::withMessages(['attendance_consolidate_import_id' => 'The selected attendance import does not match the selected period and depot.']);
        }

        $data['attendance_consolidate_import_id'] = (int) $import->id;

        return $data;
    }

    private function syncItems(SalaryProcessing $processing, array $data): void
    {
        $filters = collect($data)->only(['year', 'month', 'depot_id', 'attendance_consolidate_import_id'])->all();
        $baseRows = $this->salaryRows($filters)->keyBy('user_id');
        $savedItems = $processing->items()->get()->keyBy('user_id');
        $keptIds = [];

        foreach ($data['items'] as $item) {
            $userId = (int) $item['user_id'];
            $row = $baseRows->get($userId);

            if (! $row) {
                continue;
            }

            // Recalculate existing payroll from its saved template snapshot.
            $savedSplit = $savedItems->get($userId)?->salary_split;
            if (is_array($savedSplit) && $savedSplit !== []) {
                $row['salary_split'] = $savedSplit;
            }

            foreach (['tds', 'salary_advance', 'lwf', 'penalty'] as $field) {
                $row[$field] = (float) ($item[$field] ?? 0);
            }

            if (! empty($item['recalculate_esi'])) {
                unset($row['esi_override']);
            } elseif (array_key_exists('esi', $item)) {
                $row['esi_override'] = (float) ($item['esi'] ?? 0);
            } elseif ($savedItems->has($userId)) {
                $row['esi_override'] = (float) ($savedItems->get($userId)->esi ?? 0);
            }

            $unauthorizedLeaves = (float) ($item['unauthorized_leaves'] ?? 0);
            if (! empty($item['recalculate_employer_esi'])) {
                unset($row['employer_esi_override']);
            } elseif (array_key_exists('employer_esi', $item)) {
                $row['employer_esi_override'] = (float) ($item['employer_esi'] ?? 0);
            } elseif ($savedItems->get($userId)?->employer_esi !== null) {
                $row['employer_esi_override'] = (float) $savedItems->get($userId)->employer_esi;
            }
            $row = $this->applySelectedComponents($row, $item['selected_components'] ?? []);
            $calculated = $this->applyUnauthorizedLeave($row, $unauthorizedLeaves);

            $salaryItem = SalaryProcessingItem::updateOrCreate(
                ['salary_processing_id' => $processing->id, 'user_id' => $userId],
                collect($calculated)->only([
                    'aadhaar_no',
                    'total_leave_taken',
                    'total_shifts_completed',
                    'total_working_days',
                    'lop',
                    'basic_salary',
                    'deduction',
                    'incentive',
                    'unauthorized_leaves',
                    'net_salary',
                    'present_days',
                    'week_off_days',
                    'absent_days',
                    'total_attendance_days',
                    'actual_worked_days',
                    'extra_days_worked',
                    'salary_day_rate',
                    'template_deduction',
                    'lop_deduction',
                    'gross_salary',
                    'earned_salary',
                    'extra_duty_incentive',
                    'total_earned',
                    'pf',
                    'professional_tax',
                    'esi',
                    'employer_esi',
                    'tds',
                    'salary_advance',
                    'lwf',
                    'penalty',
                    'total_deduction',
                    'net_total',
                    'salary_split',
                ])->all()
            );
            $keptIds[] = $salaryItem->id;
        }

        $processing->items()->whereNotIn('id', $keptIds)->delete();
    }

    private function salaryRows(array $filters, ?int $page = null, ?bool &$hasMore = null)
    {
        if (empty($filters['depot_id'])) {
            return collect();
        }

        $import = ! empty($filters['attendance_consolidate_import_id'])
            ? AttendanceConsolidateImport::with('rows')->find($filters['attendance_consolidate_import_id'])
            : AttendanceConsolidateImport::with('rows')
                ->where('year', $filters['year'])
                ->where('month', $filters['month'])
                ->where('depot_id', $filters['depot_id'])
                ->latest('id')
                ->first();

        if (! $import || (int) $import->depot_id !== (int) $filters['depot_id']
            || (int) $import->year !== (int) $filters['year']
            || (int) $import->month !== (int) $filters['month']) {
            return collect();
        }

        if ($page !== null) {
            $usersPage = $this->usersForDepot((int) $filters['depot_id'], $page);
            $hasMore = $usersPage->hasMorePages();
            $users = $usersPage->getCollection();
        } else {
            $users = $this->usersForDepot((int) $filters['depot_id']);
        }
        $attendanceRowsByUser = $import->rows->whereNotNull('user_id')->keyBy('user_id');
        $attendanceRowsByRef = $import->rows->keyBy('employee_ref_code');
        $start = Carbon::create((int) $filters['year'], (int) $filters['month'], 1)->startOfMonth();
        $end = $start->copy()->endOfMonth();
        $workingDays = $start->daysInMonth;

        return $users->map(function (User $user) use ($attendanceRowsByUser, $attendanceRowsByRef, $import, $start, $end, $workingDays) {
            $attendance = $attendanceRowsByUser->get($user->id)
                ?? $attendanceRowsByRef->get($user->ref_code);
            if (! $attendance) {
                return null;
            }
            $role = $user->roles->first(function ($role) {
                return in_array($role->name, ['Driver', 'Housekeeping', 'Controller', 'Supervisor', 'Staff'], true);
            }) ?? $user->roles->first();
            if (! $role) {
                return null;
            }
            $roleName = $role->name;
            $split = $this->salarySplit($user, $roleName);
            $earningSplit = collect($split)->where('type', 'earning')->values();
            $incentive = 0;
            $grossSalary = $this->grossSalary($user, $earningSplit->all());
            $componentDeduction = (float) collect($split)->where('type', 'deduction')
                ->reject(fn ($component) => $this->isDutyIncentive($component))->sum('amount');
            $leaveTaken = $this->leaveTaken($user->id, $start, $end);
            $lopDays = max((float) $attendance->absent_days - (float) $attendance->week_off_days, 0);
            $unpaidLeaveDays = $lopDays;
            $totalDays = (float) $attendance->total_days;
            $dailySalaryExact = $workingDays > 0 ? $grossSalary / $workingDays : 0;
            $dailySalary = round($dailySalaryExact, 2);
            $lopDeduction = round($dailySalaryExact * $lopDays, 2);
            $leaveDeduction = $totalDays > 0
                ? $lopDeduction
                : 0;
            $totalShifts = match ($roleName) {
                'Driver' => $this->completedDriverShifts($user, $start, $end),
                'Housekeeping' => (float) $attendance->total_days,
                default => 0,
            };
            $row = [
                'user_id' => $user->id,
                'name' => $user->name,
                'role_name' => $roleName,
                'pf_applicable' => $this->hasDigitOnlyUan($user, $roleName),
                'aadhaar_no' => $this->aadhaarNo($user, $roleName),
                'user_details' => $this->userDetails($user, $roleName),
                'present_days' => (float) $attendance->present_days,
                'week_off_days' => (float) $attendance->week_off_days,
                'absent_days' => (float) $attendance->absent_days,
                'total_attendance_days' => (float) $attendance->total_days,
                'actual_worked_days' => max((float) $attendance->present_days - $lopDays, 0),
                'extra_days_worked' => max((float) $attendance->total_days - $workingDays, 0),
                'attendance_import_id' => (int) $import->id,
                'total_leave_taken' => $leaveTaken,
                'unpaid_leave_days' => $unpaidLeaveDays,
                'total_shifts_completed' => $totalShifts,
                'total_working_days' => (float) $attendance->total_days,
                'basic_salary' => $grossSalary,
                'deduction' => $componentDeduction,
                'template_deduction' => $componentDeduction,
                'lop_deduction' => $lopDeduction,
                'salary_day_rate' => $dailySalary,
                'incentive' => $incentive,
                'salary_split' => collect($split)->values()->all(),
                'missing_salary_template' => $split === [],
                'calendar_days' => $workingDays,
            ];

            return $this->applyUnauthorizedLeave($row, $lopDays);
        })->filter()->values();
    }

    private function usersForDepot(int $depotId, ?int $page = null)
    {
        $query = User::query()
            ->with(['roles', 'driverProfile.depot', 'driverProfile.designation', 'housekeepingProfile.depot', 'housekeepingProfile.designation', 'staffProfile.depot', 'staffProfile.designation', 'controllerProfile.depot', 'controllerProfile.designation', 'supervisorProfile.depot', 'supervisorProfile.designation'])
            ->where(function ($query) use ($depotId) {
                foreach (['driverProfile', 'housekeepingProfile', 'controllerProfile', 'supervisorProfile', 'staffProfile'] as $profile) {
                    $query->orWhereHas($profile, fn ($profileQuery) => $profileQuery->where('depot_id', $depotId));
                }
            })
            ->orderBy('name')->orderBy('id');

        $columns = ['id', 'ref_code', 'code', 'name', 'email', 'phone', 'country_code', 'avatar', 'is_active'];

        return $page === null ? $query->get($columns) : $query->simplePaginate(10, $columns, 'page', $page);
    }

    private function salarySplit(User $user, string $roleName): array
    {
        $designationId = $this->employeeProfile($user, $roleName)?->designation_id;
        $components = SalaryComponents::forRole($roleName, $designationId);

        return $components
            ->map(fn ($component) => [
                'id' => $component->id,
                'name' => $component->component_name,
                'type' => $component->type,
                'amount' => (float) $component->template_default_amount,
                'selected' => true,
            ])
            ->values()
            ->all();
    }

    private function grossSalary(User $user, array $earningSplit): float
    {
        if ($earningSplit !== []) {
            return (float) collect($earningSplit)
                ->reject(fn ($component) => $this->isDutyIncentive($component))
                ->sum('amount');
        }

        return 0.0;
    }

    private function aadhaarNo(User $user, string $roleName): ?string
    {
        return match ($roleName) {
            'Driver' => $user->driverProfile?->aadhaar_number,
            'Housekeeping' => $user->housekeepingProfile?->aadhaar_number,
            'Controller' => $user->controllerProfile?->aadhaar_number,
            'Supervisor' => $user->supervisorProfile?->aadhaar_number,
            default => $user->staffProfile?->aadhaar_number,
        };
    }

    private function employeeProfile(User $user, string $roleName)
    {
        return match ($roleName) {
            'Driver' => $user->driverProfile,
            'Housekeeping' => $user->housekeepingProfile,
            'Controller' => $user->controllerProfile,
            'Supervisor' => $user->supervisorProfile,
            default => $user->staffProfile,
        };
    }

    private function hasDigitOnlyUan(User $user, string $roleName): bool
    {
        return ctype_digit(trim((string) $this->employeeProfile($user, $roleName)?->uan));
    }

    private function userDetails(User $user, string $roleName): array
    {
        $profile = $this->employeeProfile($user, $roleName);

        return [
            'name' => $user->name,
            'avatar_url' => $user->avatar_url,
            'code' => $user->code ?: '-',
            'role' => $roleName,
            'phone' => $user->full_phone ?: '-',
            'email' => $user->email ?: '-',
            'aadhaar_number' => $this->aadhaarNo($user, $roleName) ?: '-',
            'depot' => $profile?->depot?->name ?? '-',
            'designation' => $profile?->designation?->name ?? '-',
            'employment_type' => $profile?->employment_type_label ?: '-',
            'joining_date' => ($profile?->joining_date ?? $profile?->date_of_joining)?->format('d-m-Y') ?? '-',
        ];
    }

    private function applySelectedComponents(array $row, array $selectedIds): array
    {
        $selectedIds = collect($selectedIds)->map(fn ($id) => (int) $id)->all();
        $split = collect($row['salary_split'])->map(function (array $component) use ($selectedIds) {
            $component['selected'] = in_array((int) $component['id'], $selectedIds, true);

            return $component;
        });
        $selected = $split->where('selected', true);

        if ($split->isNotEmpty()) {
            $earnings = $selected->where('type', 'earning')
                ->reject(fn ($component) => $this->isDutyIncentive($component));
            $row['incentive'] = 0.0;
            $row['basic_salary'] = (float) $earnings->sum('amount');
            $row['deduction'] = (float) $selected->where('type', 'deduction')
                ->reject(fn ($component) => $this->isDutyIncentive($component))->sum('amount');
        }

        $row['salary_split'] = $split->values()->all();

        return $row;
    }

    private function leaveTaken(int $userId, Carbon $start, Carbon $end): float
    {
        return (float) Leave::where('user_id', $userId)
            ->where('status', 'Approved')
            ->where(function ($query) use ($start, $end) {
                $query->whereBetween('leave_date', [$start, $end])
                    ->orWhere(function ($subQuery) use ($start, $end) {
                        $subQuery->whereDate('from_date', '<=', $end)->whereDate('to_date', '>=', $start);
                    });
            })
            ->sum('number_of_days');
    }

    private function unpaidLeaveTaken(int $userId, Carbon $start, Carbon $end): float
    {
        return (float) Leave::where('user_id', $userId)
            ->whereIn('status', ['Pending', 'Approved', 'Auto Marked'])
            ->whereHas('leaveType', fn ($query) => $query->where('leave_category', 'Unpaid Leave'))
            ->where(function ($query) use ($start, $end) {
                $query->whereBetween('leave_date', [$start, $end])
                    ->orWhere(function ($subQuery) use ($start, $end) {
                        $subQuery->whereDate('from_date', '<=', $end)
                            ->whereDate('to_date', '>=', $start);
                    });
            })
            ->sum('number_of_days');
    }

    private function completedDriverShifts(User $user, Carbon $start, Carbon $end): int
    {
        $driverProfileId = $user->driverProfile?->id;

        if (! $driverProfileId) {
            return 0;
        }

        return TripSheetEntryDor::where('is_completed', true)
            ->whereBetween('dor_date', [$start, $end])
            ->whereHas('tripSheetEntry', fn ($query) => $query->where('driver_profile_id', $driverProfileId))
            ->count();
    }

    private function applyUnauthorizedLeave(array $row, float $unauthorizedLeaves): array
    {
        $perDay = ($row['calendar_days'] ?? 0) > 0 ? (float) $row['basic_salary'] / $row['calendar_days'] : 0;
        $row['salary_day_rate'] = round($perDay, 2);
        $lop = round($perDay * $unauthorizedLeaves, 2);
        $row['unauthorized_leaves'] = $unauthorizedLeaves;
        $row['lop'] = $lop;
        $row['deduction'] = (float) $row['deduction'] + $lop;
        $row = $this->calculatePayrollTotals($row);
        $row['net_salary'] = $row['net_total'];

        return $row;
    }

    private function isDutyIncentive(array $component): bool
    {
        return strtolower(trim((string) ($component['name'] ?? ''))) === 'duty incentive';
    }

    private function dutyIncentiveSplit(array $split, float $amount): array
    {
        return collect($split)->map(function (array $component) use ($amount) {
            if ($this->isDutyIncentive($component)) {
                $component['amount'] = $amount;
            }

            return $component;
        })->values()->all();
    }

    private function calculatePayrollTotals(array $row): array
    {
        $gross = (float) ($row['basic_salary'] ?? 0);
        $daysInMonth = (int) ($row['calendar_days'] ?? 0);
        $attendanceDays = max((float) ($row['total_attendance_days'] ?? 0), 0);
        $salaryPerDay = $daysInMonth > 0 ? $gross / $daysInMonth : 0;
        $extraDays = max($attendanceDays - $daysInMonth, 0);
        $regularDays = min($attendanceDays, $daysInMonth);
        $earnedSalary = $salaryPerDay * $regularDays;
        $incentive = $salaryPerDay * $extraDays;
        $split = \App\Support\SalaryCalculation::split($row['salary_split'] ?? [], $attendanceDays, $daysInMonth, $incentive);
        $basic = collect($split)
            ->where('selected', true)
            ->filter(fn ($component) => in_array(strtolower(trim((string) ($component['name'] ?? ''))), ['basic', 'vda'], true))
            ->sum('calculated_amount');
        $templateDeduction = collect($split)->where('selected', true)->where('type', 'deduction')
            ->reject(fn ($component) => $this->isDutyIncentive($component))->sum('calculated_amount');
        $deduction = $split !== [] ? $templateDeduction + (float) ($row['lop'] ?? 0) : (float) ($row['deduction'] ?? 0);
        $totalEarned = round($earnedSalary + $incentive, 2);
        $pf = ($row['pf_applicable'] ?? true) ? round($basic * 0.12, 2) : 0.0;
        $professionalTax = $totalEarned <= 15000 ? 0 : ($totalEarned <= 20000 ? 150 : 200);
        $esic = \App\Support\SalaryCalculation::esicContributions($gross, $totalEarned);
        $esi = array_key_exists('esi_override', $row)
            ? round((float) $row['esi_override'])
            : $esic['esi'];
        $manualDeductions = [];
        foreach (['tds', 'salary_advance', 'lwf', 'penalty'] as $field) {
            $manualDeductions[$field] = round((float) ($row[$field] ?? 0));
        }
        $totalDeduction = round($deduction + $pf + $professionalTax + $esi + array_sum($manualDeductions), 2);

        return array_merge($row, $manualDeductions, [
            'deduction' => round($deduction, 2),
            'template_deduction' => round($templateDeduction, 2),
            'salary_day_rate' => round($salaryPerDay, 2),
            'extra_days_worked' => $extraDays,
            'gross_salary' => $totalEarned,
            'earned_salary' => round($earnedSalary, 2),
            'extra_duty_incentive' => $incentive,
            'salary_split' => $this->dutyIncentiveSplit($split, $incentive),
            'total_earned' => round($totalEarned, 2),
            'pf' => round($pf, 2),
            'professional_tax' => round($professionalTax, 2),
            'esi' => round($esi, 2),
            'employer_esi' => round(array_key_exists('employer_esi_override', $row)
                ? (float) $row['employer_esi_override']
                : $esic['employer_esi'], 2),
            'total_deduction' => round($totalDeduction, 2),
            'net_total' => round($totalEarned - $totalDeduction, 2),
        ]);
    }

    private function approvalStatusBadge(SalaryProcessing $salaryProcessing): string
    {
        $isApproved = $salaryProcessing->status === 'Approved';
        $label = $isApproved ? 'Approved' : 'Pending';
        $class = $isApproved ? 'status-green' : 'status-orange';

        return '<span class="'.$class.'">'.e($label).'</span>';
    }

    private function storedRow(SalaryProcessingItem $item): array
    {
        $processing = $item->salaryProcessing;
        $start = $processing
            ? Carbon::create((int) $processing->year, (int) $processing->month, 1)->startOfMonth()
            : null;
        $unpaidLeaveDays = $start
            ? $this->unpaidLeaveTaken($item->user_id, $start, $start->copy()->endOfMonth())
            : 0;

        $roleName = $item->user?->roles?->sortBy(fn ($role) => array_search($role->name, ['Driver', 'Housekeeping', 'Controller', 'Supervisor', 'Staff'], true))->first()?->name ?? '';

        return [
            'pf_applicable' => $item->user && $this->hasDigitOnlyUan($item->user, $roleName),
            'user_id' => $item->user_id,
            'name' => $item->user?->name ?? '-',
            'role_name' => $item->user?->roles?->sortBy(fn ($role) => array_search($role->name, ['Driver', 'Housekeeping', 'Controller', 'Supervisor', 'Staff'], true))->first()?->name ?? '',
            'aadhaar_no' => $item->aadhaar_no,
            'user_details' => $this->userDetails($item->user, $item->user?->roles?->sortBy(fn ($role) => array_search($role->name, ['Driver', 'Housekeeping', 'Controller', 'Supervisor', 'Staff'], true))->first()?->name ?? ''),
            'total_leave_taken' => (float) $item->total_leave_taken,
            'calendar_days' => $start?->daysInMonth ?? 0,
            'present_days' => (float) ($item->present_days ?? 0),
            'week_off_days' => (float) ($item->week_off_days ?? 0),
            'absent_days' => (float) ($item->absent_days ?? 0),
            'week_off_days' => (float) ($item->week_off_days ?? 0),
            'absent_days' => (float) ($item->absent_days ?? 0),
            'total_attendance_days' => (float) ($item->total_attendance_days ?? $item->total_working_days),
            'actual_worked_days' => (float) ($item->actual_worked_days ?? 0),
            'extra_days_worked' => (float) ($item->extra_days_worked ?? 0),
            'salary_day_rate' => (float) ($item->salary_day_rate ?? 0),
            'template_deduction' => (float) ($item->template_deduction ?? 0),
            'lop_deduction' => (float) ($item->lop_deduction ?? 0),
            'unpaid_leave_days' => $unpaidLeaveDays,
            'total_shifts_completed' => (float) $item->total_shifts_completed,
            'total_working_days' => (float) $item->total_working_days,
            'lop' => (float) $item->lop,
            'basic_salary' => (float) $item->basic_salary,
            'gross_salary' => round(
                (float) ($item->earned_salary ?? $item->basic_salary)
                + (float) ($item->extra_duty_incentive ?? $item->incentive), 2
            ),
            'earned_salary' => (float) ($item->earned_salary ?? 0),
            'extra_duty_incentive' => (float) ($item->extra_duty_incentive ?? $item->incentive),
            'total_earned' => (float) ($item->total_earned ?? 0),
            'pf' => (float) ($item->pf ?? 0),
            'professional_tax' => (float) ($item->professional_tax ?? 0),
            'esi' => (float) ($item->esi ?? 0),
            'employer_esi' => $item->employer_esi === null
                ? \App\Support\SalaryCalculation::esicContributions((float) $item->basic_salary, (float) $item->total_earned)['employer_esi']
                : (float) $item->employer_esi,
            'tds' => (float) ($item->tds ?? 0),
            'salary_advance' => (float) ($item->salary_advance ?? 0),
            'lwf' => (float) ($item->lwf ?? 0),
            'penalty' => (float) ($item->penalty ?? 0),
            'total_deduction' => (float) ($item->total_deduction ?? $item->deduction),
            'net_total' => (float) ($item->net_total ?? $item->net_salary),
            'deduction' => (float) $item->deduction,
            'incentive' => (float) $item->incentive,
            'unauthorized_leaves' => (float) $item->unauthorized_leaves,
            'net_salary' => (float) $item->net_salary,
            'salary_split' => collect($this->dutyIncentiveSplit(
                \App\Support\SalaryCalculation::split($item->salary_split ?: [],
                    (float) ($item->total_attendance_days ?? $item->total_working_days ?? 0), $start?->daysInMonth ?? 0,
                    (float) ($item->extra_duty_incentive ?? $item->incentive)),
                (float) ($item->extra_duty_incentive ?? $item->incentive)
            ))->map(function ($component) {
                $component['selected'] = $component['selected'] ?? true;

                return $component;
            })->values()->all(),
        ];
    }

    private function commonData(): array
    {
        return [
            'months' => collect(range(1, 12))->mapWithKeys(fn ($month) => [$month => Carbon::create((int) date('Y'), $month, 1)->format('F')])->all(),
            'years' => range((int) date('Y') - 5, (int) date('Y') + 1),
            'depots' => Depot::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'paymentMethods' => SalaryProcessing::PAYMENT_METHODS,
        ];
    }
}
