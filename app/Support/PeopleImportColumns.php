<?php

namespace App\Support;

class PeopleImportColumns
{
    public const DRIVERS = [
        'ref_code', 'name', 'country_code', 'phone', 'designation', 'alternate_country_code',
        'alternate_phone', 'email', 'passcode', 'is_active', 'aadhaar_number', 'country',
        'state', 'district', 'location', 'pincode', 'address', 'license_number', 'license_type',
        'issue_date', 'expiry_date', 'badge_number', 'badge_issue_date', 'employment_type',
        'joining_date', 'batch', 'depot', 'branch', 'account_number', 'ifsc_code', 'emergency_contact_name',
        'emergency_country_code', 'emergency_contact_no', 'medical_fitness_date', 'medical_fitness_expiry',
        'police_verification_status', 'verification_status', 'uan', 'wc_policy', 'pan_number',
        'date_of_birth', 'bank_name', 'bank_branch', 'gender', 'marital_status', 'spouse_name',
        'educational_qualification', 'identification_mark', 'blood_group', 'exit_date',
    ];

    public const STAFF = [
        'ref_code', 'name', 'email', 'phone', 'role', 'designation', 'depot',
        'employment_type', 'status', 'father_name', 'date_of_birth', 'aadhaar_number',
        'pan_number', 'date_of_joining', 'uan', 'esic_wc', 'country', 'state',
        'district', 'location', 'account_number', 'ifsc_code', 'bank_name', 'bank_branch',
        'gender', 'marital_status', 'spouse_name', 'educational_qualification',
        'identification_mark', 'blood_group', 'exit_date',
    ];

    public const STAFF_HEADINGS = [
        'Ref Code', 'Name', 'Email', 'Phone', 'Role', 'Designation', 'Depot',
        'Employment Type', 'Status', 'Father Name', 'Date of Birth', 'Aadhaar Number',
        'PAN Number', 'Date of Joining', 'UAN', 'ESIC / WC', 'Country', 'State',
        'District', 'Location', 'Account Number', 'IFSC Code', 'Bank Name', 'Bank Branch',
        'Gender', 'Marital Status', 'Spouse Name', 'Educational Qualification',
        'Identification Mark', 'Blood Group', 'Exit Date',
    ];
}
