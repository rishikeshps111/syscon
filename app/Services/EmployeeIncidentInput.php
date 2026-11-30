<?php

namespace App\Services;

use App\Models\EmployeeIncident;
use App\Models\IssueCategory;
use App\Models\IssueSubcategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EmployeeIncidentInput
{
    public function validate(Request $request, Builder $allowedTrips, ?EmployeeIncident $existing = null): array
    {
        $data = $request->validate([
            'incident_date' => ['required', 'date'], 'title' => ['required', 'string', 'max:255'],
            'priority' => ['required', Rule::in(['low', 'medium', 'high'])],
            'is_trip_related' => ['required', 'boolean'],
            'trip_sheet_entry_id' => ['nullable', 'integer', 'exists:trip_sheet_entries,id'],
            'issue_category_id' => ['nullable', 'regex:/^(other|[0-9]+)$/'],
            'issue_subcategory_id' => ['nullable', 'integer', 'exists:issue_subcategories,id'],
            'custom_issue' => ['nullable', 'string', 'max:255'], 'remarks' => ['required', 'string'],
        ]);

        if ($request->boolean('is_trip_related')) {
            if (empty($data['trip_sheet_entry_id']) || ! (clone $allowedTrips)->whereKey($data['trip_sheet_entry_id'])->exists()) {
                throw ValidationException::withMessages(['trip_sheet_entry_id' => 'Select an allowed trip sheet entry.']);
            }
        } else {
            $data['trip_sheet_entry_id'] = null;
        }

        if ($request->input('issue_category_id') === 'other') {
            if (blank($data['custom_issue'] ?? null)) {
                throw ValidationException::withMessages(['custom_issue' => 'Enter the other issue.']);
            }
            $data['issue_label'] = 'Other';
            $data['issue_category_id'] = null;
            $data['issue_subcategory_id'] = null;
            $data['sub_issue_label'] = null;
        } else {
            $category = IssueCategory::find($data['issue_category_id'] ?? null);
            if (! $category || (! $category->is_active && $category->id !== $existing?->issue_category_id)) {
                throw ValidationException::withMessages(['issue_category_id' => 'Select an active issue.']);
            }
            $subcategories = IssueSubcategory::where('issue_category_id', $category->id)->where('is_active', true);
            $subcategory = IssueSubcategory::find($data['issue_subcategory_id'] ?? null);
            if ($subcategories->exists() && (! $subcategory || (! $subcategory->is_active && $subcategory->id !== $existing?->issue_subcategory_id) || $subcategory->issue_category_id !== $category->id)) {
                throw ValidationException::withMessages(['issue_subcategory_id' => 'Select a sub issue for this issue.']);
            }
            if ($subcategory && ! $subcategory->is_active && $subcategory->id !== $existing?->issue_subcategory_id) {
                throw ValidationException::withMessages(['issue_subcategory_id' => 'Select an active sub issue.']);
            }
            if ($subcategory && $subcategory->issue_category_id !== $category->id) {
                throw ValidationException::withMessages(['issue_subcategory_id' => 'The sub issue does not belong to the selected issue.']);
            }
            $data['issue_label'] = $category->name;
            $data['sub_issue_label'] = $subcategory?->name;
            $data['custom_issue'] = null;
        }

        return $data;
    }
}
