<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class EmployeeIncident extends Model
{
    use SoftDeletes, \App\Models\Concerns\ScopedThroughEmployee;

    protected function depotEmployeeRelation(): string { return 'employee'; }

    protected $fillable = [
        'user_id',
        'incident_date',
        'title',
        'priority',
        'is_trip_related',
        'trip_sheet_entry_id',
        'issue_category_id',
        'issue_subcategory_id',
        'issue_label',
        'sub_issue_label',
        'custom_issue',
        'remarks',
        'created_by',
        'updated_by',
        'deleted_by',
    ];

    protected function casts(): array
    {
        return ['incident_date' => 'date', 'is_trip_related' => 'boolean'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function tripEntry(): BelongsTo
    {
        return $this->belongsTo(TripSheetEntry::class, 'trip_sheet_entry_id');
    }

    public function issueSubcategory(): BelongsTo
    {
        return $this->belongsTo(IssueSubcategory::class, 'issue_subcategory_id');
    }
}
