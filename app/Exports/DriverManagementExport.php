<?php

namespace App\Exports;

use App\Models\User;
use App\Support\PeopleImportColumns;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;

class DriverManagementExport implements FromCollection, WithHeadings
{
    public function __construct(private $query = null)
    {
        $this->query ??= User::role('Driver')->with([
            'driverProfile.designation', 'driverProfile.state', 'driverProfile.district',
            'driverProfile.location', 'driverProfile.depot', 'driverProfile.branchLocation',
        ]);
    }

    public function collection()
    {
        return $this->query->get()->map(function ($user) {
            $profile = $user->driverProfile;
            $values = [
                'ref_code' => $user->ref_code,
                'name' => $user->name,
                'country_code' => $user->country_code,
                'phone' => $user->phone,
                'designation' => $profile?->designation?->name,
                'alternate_country_code' => $profile?->alternate_country_code,
                'alternate_phone' => $profile?->alternate_phone,
                'email' => $user->email,
                'passcode' => null,
                'is_active' => $user->is_active ? 'yes' : 'no',
                'aadhaar_number' => $profile?->aadhaar_number,
                'country' => $profile?->country,
                'state' => $profile?->state?->name,
                'district' => $profile?->district?->name,
                'location' => $profile?->location?->name,
                'pincode' => $profile?->pincode,
                'address' => $profile?->address,
                'license_number' => $profile?->license_number,
                'license_type' => $profile?->license_type,
                'issue_date' => $profile?->issue_date?->format('d-m-Y'),
                'expiry_date' => $profile?->expiry_date?->format('d-m-Y'),
                'badge_number' => $profile?->badge_number,
                'badge_issue_date' => $profile?->badge_issue_date?->format('d-m-Y'),
                'employment_type' => $profile?->employment_type,
                'joining_date' => $profile?->joining_date?->format('d-m-Y'),
                'batch' => $profile?->batch,
                'depot' => $profile?->depot?->name,
                'branch' => $profile?->branchLocation?->name,
                'account_number' => $profile?->account_number,
                'ifsc_code' => $profile?->ifsc_code,
                'emergency_contact_name' => $profile?->emergency_contact_name,
                'emergency_country_code' => $profile?->emergency_country_code,
                'emergency_contact_no' => $profile?->emergency_contact_no,
                'medical_fitness_expiry' => $profile?->medical_fitness_expiry?->format('d-m-Y'),
                'medical_fitness_date' => $profile?->medical_fitness_date?->format('d-m-Y'),
                'police_verification_status' => $profile?->police_verification_status,
                'verification_status' => $profile?->verification_status,
                'uan' => $profile?->uan,
                'wc_policy' => $profile?->wc_policy,
                'pan_number' => $profile?->pan_number,
                'date_of_birth' => $profile?->date_of_birth?->format('d-m-Y'),
                'age' => $profile?->date_of_birth?->age,
                'father_name' => $profile?->father_name,
                'bank_name' => $profile?->bank_name,
                'bank_branch' => $profile?->bank_branch,
                'gender' => $profile?->gender,
                'marital_status' => $profile?->marital_status,
                'spouse_name' => $profile?->spouse_name,
                'educational_qualification' => $profile?->educational_qualification,
                'identification_mark' => $profile?->identification_mark,
                'blood_group' => $profile?->blood_group,
                'exit_date' => $profile?->exit_date?->format('d-m-Y'),
            ];

            return array_map(fn ($column) => $values[$column] ?? null, PeopleImportColumns::DRIVERS);
        });
    }

    public function headings(): array
    {
        return PeopleImportColumns::DRIVERS;
    }
}
