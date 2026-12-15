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
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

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
            'date_of_birth' => '1990-06-15', 'father_name' => 'Driver Parent',
            'bank_name' => 'Example Bank', 'gender' => 'male', 'batch' => 'Batch A']);
        $user->setRelation('driverProfile', $profile);
        $export = new DriverManagementExport($this->query($user));
        $this->assertSame(PeopleImportColumns::DRIVERS, $export->headings());
        $config = (new \ReflectionMethod(BulkImportController::class, 'config'))->invoke(new BulkImportController, 'drivers');
        $this->assertSame($config['headers'], $export->headings());
        $this->assertCount(count($config['headers']), $config['sample']);
        $this->assertSame(['name', 'ref_code', 'country_code', 'phone'], array_slice($config['headers'], 0, 4));
        $this->assertSame(['is_active', 'police_verification_status', 'verification_status'], array_slice($config['headers'], -3));
        $driverSample = array_combine($config['headers'], $config['sample']);
        $this->assertSame('Sample Driver', $driverSample['name']);
        $this->assertSame('Father Name', $driverSample['father_name']);
        $this->assertSame('DL001', $driverSample['license_number']);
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
        $this->assertSame($profile->date_of_birth->age, $row['age']);
        $this->assertSame('Driver Parent', $row['father_name']);
    }

    public function test_staff_export_matches_import_header_order_and_uses_importable_dates(): void
    {
        $user = new User(['name' => 'Staff One', 'ref_code' => 'REF-2', 'email' => 'staff@example.com',
            'country_code' => '+91', 'phone' => '9876543210', 'is_active' => false]);
        $user->setRelation('roles', collect([new Role(['name' => 'Staff', 'guard_name' => 'web'])]));
        $profile = new StaffProfile(['employment_type' => 'full_time', 'father_name' => 'Parent',
            'date_of_birth' => '1990-06-15', 'date_of_joining' => '2026-01-02',
            'address' => '123 Example Street', 'emergency_contact_name' => 'Family Member',
            'emergency_contact_no' => '9876543211',
            'bank_account_number' => '1234567890', 'bank_branch' => 'Central',
            'marital_status' => 'married', 'spouse_name' => 'Partner']);
        $user->setRelation('staffProfile', $profile);
        $export = new StaffManagementExport($this->query($user));
        $config = (new \ReflectionMethod(BulkImportController::class, 'config'))->invoke(new BulkImportController, 'staff');
        $this->assertSame($config['headers'], PeopleImportColumns::STAFF);
        $this->assertSame($config['sample_headers'], $export->headings());
        $this->assertCount(count($config['headers']), $config['sample']);
        $this->assertSame(['name', 'email', 'phone', 'ref_code'], array_slice($config['headers'], 0, 4));
        $this->assertSame(['account_number', 'ifsc_code', 'bank_name', 'bank_branch'], array_slice($config['headers'], -4));
        $staffSample = array_combine($config['headers'], $config['sample']);
        $this->assertSame('Sample Employee', $staffSample['name']);
        $this->assertSame('01-01-2026', $staffSample['date_of_joining']);
        $this->assertSame('Sample Bank', $staffSample['bank_name']);
        $row = array_combine(PeopleImportColumns::STAFF, $export->collection()->sole());
        $this->assertSame('REF-2', $row['ref_code']);
        $this->assertSame('+91 9876543210', $row['phone']);
        $this->assertSame('Staff', $row['role']);
        $this->assertSame('full_time', $row['employment_type']);
        $this->assertSame('Inactive', $row['status']);
        $this->assertSame('15-06-1990', $row['date_of_birth']);
        $this->assertSame($profile->date_of_birth->age, $row['age']);
        $this->assertSame('123 Example Street', $row['address']);
        $this->assertSame('Family Member', $row['emergency_contact_name']);
        $this->assertSame('9876543211', $row['emergency_contact_no']);
        $this->assertSame('02-01-2026', $row['date_of_joining']);
        $this->assertSame('1234567890', $row['account_number']);
        $this->assertSame('Central', $row['bank_branch']);
        $this->assertSame('Partner', $row['spouse_name']);
    }

    public function test_staff_import_accepts_old_headers_and_preserves_date_of_birth(): void
    {
        $controller = new BulkImportController;
        $config = (new \ReflectionMethod(BulkImportController::class, 'config'))->invoke($controller, 'staff');
        $optional = ['uan', 'age', 'address', 'emergency_contact_name', 'emergency_contact_no'];
        $expectedHeaders = array_values(array_diff($config['headers'], $optional));
        $oldHeaders = array_reverse($expectedHeaders);
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray($oldHeaders, null, 'A1');
        $spreadsheet->getActiveSheet()->fromArray(array_fill(0, count($oldHeaders), 'example'), null, 'A2');
        $path = tempnam(sys_get_temp_dir(), 'staff-import-');

        try {
            (new Xlsx($spreadsheet))->save($path);
            [$rows, $errors] = (new \ReflectionMethod(BulkImportController::class, 'readSpreadsheet'))
                ->invoke($controller, $path, $expectedHeaders);
            $this->assertSame([], $errors);
            $this->assertCount(1, $rows);

            $normalized = (new \ReflectionMethod(BulkImportController::class, 'normalize'))
                ->invoke($controller, ['date_of_birth' => '15-06-1990', 'age' => '999'], 'staff');
            $this->assertSame('1990-06-15', $normalized['date_of_birth']);
            $this->assertSame('999', $normalized['age']);
        } finally {
            $spreadsheet->disconnectWorksheets();
            @unlink($path);
        }
    }

    public function test_driver_import_accepts_old_headers_without_father_name_or_age(): void
    {
        $controller = new BulkImportController;
        $config = (new \ReflectionMethod(BulkImportController::class, 'config'))->invoke($controller, 'drivers');
        $expectedHeaders = array_values(array_diff($config['headers'], ['uan', 'batch', 'father_name', 'age']));
        $oldHeaders = array_reverse($expectedHeaders);
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray($oldHeaders, null, 'A1');
        $spreadsheet->getActiveSheet()->fromArray(array_fill(0, count($oldHeaders), 'example'), null, 'A2');
        $path = tempnam(sys_get_temp_dir(), 'driver-import-');

        try {
            (new Xlsx($spreadsheet))->save($path);
            [$rows, $errors] = (new \ReflectionMethod(BulkImportController::class, 'readSpreadsheet'))
                ->invoke($controller, $path, $expectedHeaders);
            $this->assertSame([], $errors);
            $this->assertCount(1, $rows);
            $this->assertArrayNotHasKey('father_name', $rows[0]['data']);
            $this->assertArrayNotHasKey('age', $rows[0]['data']);
        } finally {
            $spreadsheet->disconnectWorksheets();
            @unlink($path);
        }
    }
}
