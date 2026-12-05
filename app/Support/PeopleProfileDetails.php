<?php

namespace App\Support;

use Illuminate\Validation\Rule;

class PeopleProfileDetails
{
    public const FIELDS = [
        'bank_name', 'bank_branch', 'gender', 'marital_status', 'spouse_name',
        'educational_qualification', 'identification_mark', 'blood_group', 'exit_date',
    ];

    public static function rules(string $joiningField): array
    {
        return [
            'bank_name' => ['required', 'string', 'max:255'],
            'bank_branch' => ['required', 'string', 'max:255'],
            'gender' => ['required', Rule::in(['male', 'female', 'other'])],
            'marital_status' => ['required', Rule::in(['single', 'married', 'divorced', 'widowed'])],
            'spouse_name' => ['required_if:marital_status,married', 'nullable', 'string', 'max:255'],
            'educational_qualification' => ['nullable', 'string', 'max:255'],
            'identification_mark' => ['required', 'string', 'max:255'],
            'blood_group' => ['nullable', Rule::in(['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'])],
            'exit_date' => ['nullable', 'date', 'after_or_equal:'.$joiningField],
        ];
    }
}
