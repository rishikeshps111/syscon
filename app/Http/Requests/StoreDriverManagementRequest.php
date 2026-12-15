<?php

namespace App\Http\Requests;

use App\Models\DriverProfile;
use App\Support\DriverMedicalFitness;
use App\Support\PeopleProfileDetails;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDriverManagementRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $uan = $this->input('uan');
        $this->merge(['uan' => is_string($uan) ? (trim($uan) === '' ? null : trim($uan)) : $uan]);
        if (! $this->filled('passcode') && $this->filled('password')) {
            $this->merge(['passcode' => $this->input('password')]);
        }
        if ($this->input('marital_status') !== 'married') {
            $this->merge(['spouse_name' => null]);
        }
        if ($this->filled('date_of_birth') && $this->filled('medical_fitness_date')) {
            try {
                $this->merge(['medical_fitness_expiry' => DriverMedicalFitness::expiry(
                    (string) $this->input('date_of_birth'), (string) $this->input('medical_fitness_date')
                )]);
            } catch (\Throwable) {
                // Date validation reports malformed input.
            }
        }
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'ref_code' => ['nullable', 'string', 'max:100'],
            'country_code' => ['required', 'string', 'max:10'],
            'phone' => ['required', 'string', 'max:30'],
            'alternate_country_code' => ['nullable', 'string', 'max:10'],
            'alternate_phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255', 'unique:users,email'],
            'passcode' => ['nullable', 'digits:6'],
            'avatar' => ['nullable', 'image', 'max:2048'],
            'is_active' => ['required', 'boolean'],

            'date_of_birth' => ['required', 'date', 'before_or_equal:medical_fitness_date'],
            'father_name' => ['nullable', 'string', 'max:255'],
            'aadhaar_number' => ['required', 'string', 'max:20', 'unique:driver_profiles,aadhaar_number'],
            'country' => ['required', 'string', 'max:100'],
            'state_id' => ['required', 'integer', 'exists:states,id'],
            'district_id' => [
                'required',
                'integer',
                Rule::exists('districts', 'id')->where(fn ($query) => $query->where('state_id', $this->input('state_id'))),
            ],
            'location_id' => [
                'required',
                'integer',
                Rule::exists('locations', 'id')->where(fn ($query) => $query
                    ->where('state_id', $this->input('state_id'))
                    ->where('district_id', $this->input('district_id'))),
            ],
            'pincode' => ['required', 'string', 'max:10'],
            'address' => ['required', 'string', 'max:1000'],

            'license_number' => ['required', 'string', 'max:50', 'unique:driver_profiles,license_number'],
            'license_type' => ['required', Rule::in(array_keys(DriverProfile::LICENSE_TYPES))],
            'issue_date' => ['required', 'date'],
            'expiry_date' => ['required', 'date', 'after_or_equal:issue_date'],
            'badge_number' => ['required', 'string', 'max:50'],
            'badge_issue_date' => ['nullable', 'date'],

            'employment_type' => ['required', Rule::in(array_keys(DriverProfile::EMPLOYMENT_TYPES))],
            'joining_date' => ['required', 'date'],
            'batch' => ['nullable', 'string', 'max:100'],
            'uan' => ['nullable', 'string', 'max:50'],
            'wc_policy' => ['required', 'string', 'max:100'],
            'pan_number' => ['required', 'string', 'max:20'],
            'salary_components' => ['nullable', 'array'],
            'salary_components.*' => ['nullable', 'numeric', 'min:0'],
            'depot_id' => ['required', 'integer', 'exists:depots,id'],
            'designation_id' => ['required', 'integer', Rule::exists('designations', 'id')->where(fn ($query) => $query->where('is_active', true)->where('role_type', 'Driver'))],
            'branch_location_id' => ['required', 'integer', 'exists:branch_locations,id'],

            'account_number' => ['required', 'string', 'max:50'],
            'ifsc_code' => ['required', 'string', 'max:20'],

            'emergency_contact_name' => ['nullable', 'string', 'max:255'],
            'emergency_country_code' => ['nullable', 'string', 'max:10'],
            'emergency_contact_no' => ['nullable', 'string', 'max:30'],
            'medical_fitness_date' => ['required', 'date'],
            'medical_fitness_expiry' => ['required', 'date'],

            'police_verification_status' => ['required', Rule::in(array_keys(DriverProfile::VERIFICATION_STATUSES))],
            'verification_status' => ['required', Rule::in(array_keys(DriverProfile::VERIFICATION_STATUSES))],
        ] + PeopleProfileDetails::rules('joining_date');
    }
}
