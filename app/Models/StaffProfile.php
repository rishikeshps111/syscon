<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'depot_id',
    'designation_id',
    'reporting_to',
    'category',
    'employment_type',
    'father_name',
    'date_of_birth',
    'address',
    'emergency_contact_name',
    'emergency_contact_no',
    'aadhaar_number',
    'pan_number',
    'date_of_joining',
    'uan',
    'esic_wc',
    'country',
    'state_id',
    'district_id',
    'location_id',
    'bank_account_number',
    'bank_name', 'bank_branch', 'gender', 'marital_status', 'spouse_name',
    'educational_qualification', 'identification_mark', 'blood_group', 'exit_date',
    'ifsc_code',
    'basic',
    'vda',
    'basic_vda',
    'hra',
    'special_allowance',
    'conveyance_allowance',
    'bonus',
    'gross_salary',
])]
#[Table('staff_profiles')]
class StaffProfile extends Model
{
    use \App\Models\Concerns\ScopedToDepot;
    use HasFactory;

    public const CATEGORIES = [
        'skilled' => 'Skilled',
        'unskilled' => 'Unskilled',
        'managerial' => 'Managerial',
    ];

    public const EMPLOYMENT_TYPES = [
        'full_time' => 'Full-time',
        'part_time' => 'Part-time',
        'contract' => 'Contract',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'date_of_joining' => 'date',
            'exit_date' => 'date',
            'designation_id' => 'integer',
            'reporting_to' => 'integer',
            'depot_id' => 'integer',
            'state_id' => 'integer',
            'district_id' => 'integer',
            'location_id' => 'integer',
            'basic' => 'decimal:2',
            'vda' => 'decimal:2',
            'basic_vda' => 'decimal:2',
            'hra' => 'decimal:2',
            'special_allowance' => 'decimal:2',
            'conveyance_allowance' => 'decimal:2',
            'bonus' => 'decimal:2',
            'gross_salary' => 'decimal:2',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function designation(): BelongsTo
    {
        return $this->belongsTo(Designation::class);
    }

    public function reportingTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporting_to');
    }

    public function depot(): BelongsTo
    {
        return $this->belongsTo(Depot::class);
    }

    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class);
    }

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function getCategoryLabelAttribute(): string
    {
        return self::CATEGORIES[$this->category] ?? '';
    }

    public function getEmploymentTypeLabelAttribute(): string
    {
        return self::EMPLOYMENT_TYPES[$this->employment_type] ?? '';
    }
}
