<?php

namespace App\Support;

use App\Models\GeneralSetting;
use App\Models\Leave;
use App\Models\LeaveType;
use Carbon\Carbon;

class LeaveBalances
{
    public function financialYearRange(): array
    {
        $setting = GeneralSetting::query()->first();
        $fromYear = (int) ($setting?->financial_year ?: now()->year);
        $fromMonth = (int) ($setting?->financial_year_from_month ?: 4);
        $toYear = (int) ($setting?->financial_year_to_year ?: $fromYear + 1);
        $toMonth = (int) ($setting?->financial_year_to_month ?: 3);

        return [
            Carbon::create($fromYear, $fromMonth, 1)->startOfDay(),
            Carbon::create($toYear, $toMonth, 1)->endOfMonth()->startOfDay(),
        ];
    }

    public function activeLeaveTypesFor(string $leaveFor)
    {
        $applicable = $leaveFor === 'driver'
            ? ['all_employees', 'drivers', 'housekeeping']
            : ['all_employees', 'controllers', 'supervisors', 'staff', 'housekeeping'];

        return LeaveType::query()->where('is_active', true)->whereIn('applicable_for', $applicable)->orderBy('leave_name');
    }

    public function leaveTypeBalance(
        int $userId,
        LeaveType $leaveType,
        Carbon $financialYearStart,
        Carbon $financialYearEnd,
        ?int $excludeLeaveId = null,
        string $leaveFor = 'general',
        float $requestedDays = 0
    ): array {
        $used = Leave::query()
            ->where('user_id', $userId)
            ->where('leave_for', $leaveFor)
            ->where('leave_type_id', $leaveType->id)
            ->whereRaw("LOWER(status) IN ('pending', 'approved', 'auto marked')")
            ->when($excludeLeaveId, fn ($query) => $query->whereKeyNot($excludeLeaveId))
            ->where(function ($query) use ($financialYearStart, $financialYearEnd) {
                $query->whereBetween('from_date', [$financialYearStart->toDateString(), $financialYearEnd->toDateString()])
                    ->orWhereBetween('to_date', [$financialYearStart->toDateString(), $financialYearEnd->toDateString()])
                    ->orWhere(function ($rangeQuery) use ($financialYearStart, $financialYearEnd) {
                        $rangeQuery->whereDate('from_date', '<=', $financialYearStart->toDateString())
                            ->whereDate('to_date', '>=', $financialYearEnd->toDateString());
                    })
                    ->orWhereBetween('leave_date', [$financialYearStart->toDateString(), $financialYearEnd->toDateString()]);
            })
            ->sum('number_of_days');

        $limit = $leaveType->max_leaves_per_year !== null ? (float) $leaveType->max_leaves_per_year : null;

        return [
            'leave_type_id' => $leaveType->id,
            'label' => $leaveType->short_name ?: $leaveType->leave_name,
            'limit' => $limit,
            'used' => (float) $used,
            'requested' => $requestedDays,
            'remaining' => $limit === null ? null : max(0, $limit - (float) $used),
            'remaining_after_request' => $limit === null ? null : max(0, $limit - (float) $used - $requestedDays),
        ];
    }
}
