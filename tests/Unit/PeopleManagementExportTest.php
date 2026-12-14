<?php

namespace Tests\Unit;

use App\Exports\DriverManagementExport;
use App\Exports\StaffManagementExport;
use App\Http\Controllers\BulkImportController;
use App\Models\DriverProfile;
use App\Models\StaffProfile;
use App\Models\User;
use App\Support\PeopleImportColumns;
use Illuminate\Support\Collection;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PeopleManagementExportTest extends TestCase
{
    private function query(User $user): object
    {
        return new class($user)
        {
            public function __construct(private User $user) {}
            public function get(): Collection { return collect([$this->user]); }
        };
    }

    public function test_driver_export_matches_import_header_order_and_places_values_in_matching_columns(): void
    {
        $user = new User(['name' => 'Driver One', 'ref_code' => 'REF-1', 'country_code' => '+91',
            'phone' => '9876543210', 'email' => 'driver@example.com', 'is_active' => true]);
        $profile = new DriverProfile(['alternate_country_code' => '+91', 'alternate_phone' => '9000000000',
            'license_number' => 'DL-1', 'license_type' => 'hmv', 'employment_type' => 'permanent',
            'issue_date' => '2024-01-02', 'expiry_date' => '2029-01-02', 'joining_date' => '2026-01-02',
            'badge_issue_date' => '2024-02-03', 'medical_fitness_date' => '2026-01-01',
            'bank_name' => 'Example Bank', 'gender' => 'male', 'batch' => 'Batch A']);
        $user->setRelation('driverProfile', $profile);
        $export = new DriverManagementExport($this->query($user));
        $this->assertSame(PeopleImportColumns::DRIVERS, $export->headings());
        $config = (new \ReflectionMethod(BulkImportController::class, 'config'))->invoke(new BulkImportController, 'drivers');
        $this->assertSame($config['headers'], $export->headings());
        $row = array_combine($export->headings(), $export->collection()->sole());
        $this->assertSame('REF-1', $row['ref_code']);
        $this->assertSame('+91', $row['country_code']);
        $this->assertSame('9876543210', $row['phone']);
        $this->assertNull($row['passcode']);
        $this->assertSame('yes', $row['is_active']);
        $this->assertSame('02-01-2024', $row['issue_date']);
        $this->assertSame('hmv', $row['license_type']);
        $this->assertSame('03-02-2024', $row['badge_issue_date']);
        $this->assertSame('01-01-2026', $row['medical_fitness_date']);
        $this->assertSame('Example Bank', $row['bank_name']);
        $this->assertSame('male', $row['gender']);
        $this->assertSame('Batch A', $row['batch']);
    }

    public function test_staff_export_matches_import_header_order_and_uses_importable_dates(): void
    {
        $user = new User(['name' => 'Staff One', 'ref_code' => 'REF-2', 'email' => 'staff@example.com',
            'country_code' => '+91', 'phone' => '9876543210', 'is_active' => false]);
        $user->setRelation('roles', collect([new Role(['name' => 'Staff', 'guard_name' => 'web'])]));
        $profile = new StaffProfile(['employment_type' => 'full_time', 'father_name' => 'Parent',
            'date_of_birth' => '1990-06-15', 'date_of_joining' => '2026-01-02',
            'bank_account_number' => '1234567890', 'bank_branch' => 'Central',
            'marital_status' => 'married', 'spouse_name' => 'Partner']);
        $user->setRelation('staffProfile', $profile);
        $export = new StaffManagementExport($this->query($user));
        $config = (new \ReflectionMethod(BulkImportController::class, 'config'))->invoke(new BulkImportController, 'staff');
        $this->assertSame($config['headers'], PeopleImportColumns::STAFF);
        $this->assertSame($config['sample_headers'], $export->headings());
        $row = array_combine(PeopleImportColumns::STAFF, $export->collection()->sole());
        $this->assertSame('REF-2', $row['ref_code']);
        $this->assertSame('+91 9876543210', $row['phone']);
        $this->assertSame('Staff', $row['role']);
        $this->assertSame('full_time', $row['employment_type']);
        $this->assertSame('Inactive', $row['status']);
        $this->assertSame('15-06-1990', $row['date_of_birth']);
        $this->assertSame('02-01-2026', $row['date_of_joining']);
        $this->assertSame('1234567890', $row['account_number']);
        $this->assertSame('Central', $row['bank_branch']);
        $this->assertSame('Partner', $row['spouse_name']);
    }
}
