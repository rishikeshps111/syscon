<?php

namespace App\Support;

class PeopleImportColumns
{
    public const DRIVERS = [
        'name', 'ref_code', 'country_code', 'phone', 'alternate_country_code', 'alternate_phone',
        'email', 'passcode', 'father_name', 'date_of_birth', 'age', 'aadhaar_number',
        'country', 'state', 'district', 'location', 'pincode', 'address', 'gender',
        'marital_status', 'spouse_name', 'educational_qualification', 'identification_mark',
        'blood_group', 'exit_date', 'license_number', 'license_type', 'issue_date',
        'expiry_date', 'badge_number', 'badge_issue_date', 'employment_type', 'joining_date',
        'batch', 'uan', 'wc_policy', 'pan_number', 'designation', 'depot', 'branch',
        'account_number', 'ifsc_code', 'bank_name', 'bank_branch', 'emergency_contact_name',
        'emergency_country_code', 'emergency_contact_no', 'medical_fitness_date',
        'medical_fitness_expiry', 'is_active', 'police_verification_status', 'verification_status',
    ];

    public const STAFF = [
        'name', 'email', 'phone', 'ref_code', 'role', 'designation', 'depot',
        'employment_type', 'status', 'father_name', 'date_of_birth', 'age', 'aadhaar_number',
        'pan_number', 'gender', 'marital_status', 'spouse_name', 'educational_qualification',
        'identification_mark', 'blood_group', 'exit_date', 'address',
        'emergency_contact_name', 'emergency_contact_no', 'date_of_joining', 'uan',
        'esic_wc', 'country', 'state', 'district', 'location', 'account_number',
        'ifsc_code', 'bank_name', 'bank_branch',
    ];

    public const STAFF_HEADINGS = [
        'Name', 'Email', 'Phone', 'Ref Code', 'Role', 'Designation', 'Depot',
        'Employment Type', 'Status', 'Father Name', 'Date of Birth', 'Age', 'Aadhaar Number',
        'PAN Number', 'Gender', 'Marital Status', 'Spouse Name', 'Educational Qualification',
        'Identification Mark', 'Blood Group', 'Exit Date', 'Address',
        'Emergency Contact Name', 'Emergency Contact Number', 'Date of Joining', 'UAN',
        'ESIC / WC', 'Country', 'State', 'District', 'Location', 'Account Number',
        'IFSC Code', 'Bank Name', 'Bank Branch',
    ];
}
