<?php

namespace App\Exports;

use App\Models\User;
use App\Support\PeopleImportColumns;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;

class StaffManagementExport implements FromCollection, WithHeadings
{
    public function __construct(private $query = null)
    {
        $this->query ??= User::role(['Staff', 'Housekeeping', 'Controller', 'Supervisor'])->with([
            'roles', 'staffProfile.depot', 'staffProfile.designation', 'staffProfile.state', 'staffProfile.district', 'staffProfile.location',
            'housekeepingProfile.depot', 'housekeepingProfile.designation', 'housekeepingProfile.state', 'housekeepingProfile.district', 'housekeepingProfile.location',
            'controllerProfile.depot', 'controllerProfile.designation', 'controllerProfile.state', 'controllerProfile.district', 'controllerProfile.location',
            'supervisorProfile.depot', 'supervisorProfile.designation', 'supervisorProfile.state', 'supervisorProfile.district', 'supervisorProfile.location',
        ]);
    }

    public function collection()
    {
        return $this->query->get()->map(function ($user) {
            $role = collect(['Staff', 'Housekeeping', 'Controller', 'Supervisor'])
                ->first(fn (string $role) => $user->hasRole($role)) ?: 'Staff';
            $profile = match ($role) {
                'Housekeeping' => $user->housekeepingProfile,
                'Controller' => $user->controllerProfile,
                'Supervisor' => $user->supervisorProfile,
                default => $user->staffProfile,
            };
            $values = [
                'ref_code' => $user->ref_code,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->full_phone,
                'role' => $role,
                'designation' => $profile?->designation?->name,
                'depot' => $profile?->depot?->name,
                'employment_type' => $profile?->employment_type,
                'status' => $user->is_active ? 'Active' : 'Inactive',
                'father_name' => $profile?->father_name,
                'date_of_birth' => $profile?->date_of_birth?->format('d-m-Y'),
                'age' => $profile?->date_of_birth?->age,
                'aadhaar_number' => $profile?->aadhaar_number,
                'pan_number' => $profile?->pan_number,
                'date_of_joining' => ($role === 'Housekeeping' ? $profile?->joining_date : $profile?->date_of_joining)?->format('d-m-Y'),
                'uan' => $profile?->uan,
                'esic_wc' => $profile?->esic_wc,
                'country' => $profile?->country,
                'state' => $profile?->state?->name,
                'district' => $profile?->district?->name,
                'location' => $profile?->location?->name,
                'address' => $profile?->address,
                'emergency_contact_name' => $profile?->emergency_contact_name,
                'emergency_contact_no' => $profile?->emergency_contact_no,
                'account_number' => $role === 'Housekeeping' ? $profile?->account_number : $profile?->bank_account_number,
                'ifsc_code' => $profile?->ifsc_code,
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

            return array_map(fn ($column) => $values[$column] ?? null, PeopleImportColumns::STAFF);
        });
    }

    public function headings(): array
    {
        return PeopleImportColumns::STAFF_HEADINGS;
    }
}
