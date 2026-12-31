<?php

use App\Models\Depot;
use App\Models\AttendanceConsolidateImport;
use App\Models\BranchLocation;
use App\Models\DriverDocument;
use App\Models\EmployeeIncident;
use App\Models\Designation;
use App\Models\Department;
use App\Models\District;
use App\Models\GeneratedHrLetter;
use App\Models\GeneralSetting;
use App\Models\HrmsDocumentType;
use App\Models\Level;
use App\Models\Location;
use App\Models\Leave;
use App\Models\LeaveType;
use App\Models\State;
use App\Models\StaffDocument;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

function directoryDepot(string $suffix): Depot
{
    $state = State::create(['name' => 'State '.$suffix]);
    $district = District::create(['state_id' => $state->id, 'name' => 'District '.$suffix, 'code' => 'D'.$suffix]);
    $location = Location::create(['state_id' => $state->id, 'district_id' => $district->id, 'name' => 'Location '.$suffix]);

    return Depot::create(['location_id' => $location->id, 'name' => 'Depot '.$suffix]);
}

function directoryDesignation(string $name): Designation
{
    $department = Department::create(['name' => 'Department '.$name]);
    $level = Level::create(['name' => 'Level '.$name]);
    $role = Role::findOrCreate('Staff', 'web');

    return Designation::create([
        'department_id' => $department->id,
        'level_id' => $level->id,
        'reporting_to' => $role->id,
        'name' => $name,
        'role_type' => 'Staff',
    ]);
}

function directoryStaff(Depot $depot, string $name, ?Designation $designation = null, bool $active = true): User
{
    $staff = User::factory()->create(['name' => $name, 'code' => 'MNGT'.str_replace(' ', '', $name), 'is_active' => $active]);
    $staff->assignRole(Role::findOrCreate('Staff', 'web'));
    $staff->staffProfile()->create([
        'depot_id' => $depot->id,
        'designation_id' => $designation?->id,
        'employment_type' => 'full_time',
        'date_of_joining' => '2026-01-10',
        'basic' => 25000,
        'bank_account_number' => '123456789',
        'aadhaar_number' => '123412341234',
    ]);

    return $staff;
}

function directoryToken(User $user, string $ability = 'type:staff'): string
{
    if ($user->hasRole('Staff') && $user->staff_api_enabled && ! $user->staff_api_module) {
        $user->forceFill(['staff_api_module' => 'hr'])->save();
    }

    return $user->createToken('Staff App', [$ability])->plainTextToken;
}

function directoryIncident(User $person, string $date, string $remarks): EmployeeIncident
{
    return EmployeeIncident::create([
        'user_id' => $person->id, 'incident_date' => $date, 'title' => 'Service issue',
        'issue_label' => 'Other', 'remarks' => $remarks,
    ]);
}

it('lists depot attendance imports with filters and restricts workbook downloads', function () {
    $depot = directoryDepot('Attendance A');
    $otherDepot = directoryDepot('Attendance B');
    $caller = directoryStaff($depot, 'Attendance Caller');
    $caller->forceFill(['staff_api_enabled' => true])->save();
    $local = AttendanceConsolidateImport::create([
        'year' => 2026, 'month' => 8, 'depot_id' => $depot->id, 'depot_name' => $depot->name,
        'original_filename' => 'august.xlsx', 'file_path' => '', 'file_checksum' => 'local',
        'employee_count' => 1, 'imported_by' => $caller->id, 'imported_by_name' => $caller->name,
        'imported_at' => '2034-12-02 00:23:00',
    ]);
    $local->rows()->create(['employee_ref_code' => '0012', 'employee_name' => 'Worker',
        'present_days' => 20, 'week_off_days' => 4, 'absent_days' => 2, 'total_days' => 26, 'source_row' => 2]);
    $remote = AttendanceConsolidateImport::create([
        'year' => 2026, 'month' => 9, 'depot_id' => $otherDepot->id, 'depot_name' => $otherDepot->name,
        'original_filename' => 'september.xlsx', 'file_path' => '', 'file_checksum' => 'remote',
        'employee_count' => 0, 'imported_by' => $caller->id, 'imported_by_name' => $caller->name,
        'imported_at' => now(),
    ]);

    $this->withToken(directoryToken($caller))
        ->getJson('/api/v1/attendance-consolidate?year=2026&month=8&depot_id='.$depot->id.'&search_text=august&per_page=1')
        ->assertOk()->assertJsonPath('data.total', 1)->assertJsonPath('data.data.0.id', $local->id)
        ->assertJsonPath('data.data.0.month_name', 'August')
        ->assertJsonPath('data.data.0.imported_at', '2 Dec 2034 12:23 AM');
    $this->getJson('/api/v1/attendance-consolidate?month=9')->assertOk()->assertJsonPath('data.total', 0);
    $this->get('/api/v1/attendance-consolidate/'.$local->id.'/download')
        ->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    $this->get('/api/v1/attendance-consolidate/'.$remote->id.'/download')->assertNotFound();
    $this->withToken(directoryToken($caller, 'type:controller'))
        ->getJson('/api/v1/attendance-consolidate')->assertForbidden();
});

it('lists active leave types for staff tokens', function () {
    $depot = directoryDepot('Leave Types');
    $caller = directoryStaff($depot, 'Leave Type Caller');
    $caller->forceFill(['staff_api_enabled' => true])->save();
    LeaveType::create(['leave_name' => 'Zonal Leave', 'short_name' => 'ZL',
        'leave_category' => 'Paid Leave', 'applicable_for' => 'all_employees', 'is_active' => true]);
    $first = LeaveType::create(['leave_name' => 'Annual Leave', 'short_name' => 'AL',
        'leave_category' => 'Paid Leave', 'applicable_for' => 'all_employees', 'is_active' => true]);
    LeaveType::create(['leave_name' => 'Hidden Leave', 'short_name' => 'HL',
        'leave_category' => 'Paid Leave', 'applicable_for' => 'all_employees', 'is_active' => false]);

    $this->withToken(directoryToken($caller))->getJson('/api/v1/leaves/types')
        ->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.id', $first->id)
        ->assertJsonPath('data.0.name', 'Annual Leave');
    $this->withToken(directoryToken($caller, 'type:controller'))
        ->getJson('/api/v1/leaves/types')->assertForbidden();
});

it('lists both leave systems with filters, details, and depot isolation', function () {
    $depot = directoryDepot('Leave A');
    $remoteDepot = directoryDepot('Leave B');
    $caller = directoryStaff($depot, 'Leave Caller');
    $caller->forceFill(['staff_api_enabled' => true])->save();
    $designation = directoryDesignation('Leave Clerk');
    $person = directoryStaff($depot, 'Leave Person', $designation);
    $remote = directoryStaff($remoteDepot, 'Remote Leave Person');
    $type = LeaveType::create(['leave_name' => 'Casual Leave', 'short_name' => 'CL',
        'leave_category' => 'Paid Leave', 'applicable_for' => 'all_employees']);
    $general = Leave::create(['user_id' => $person->id, 'leave_for' => 'general', 'leave_type_id' => $type->id,
        'code' => 'LVM001', 'from_date' => '2026-01-10', 'to_date' => '2026-01-11', 'status' => 'Pending']);
    $shift = Leave::create(['user_id' => $person->id, 'leave_for' => 'driver',
        'driver_leave_type' => 'Emergency Leave', 'leave_date' => '2026-01-12', 'shift' => 'Morning', 'status' => 'Approved']);
    $foreign = Leave::create(['user_id' => $remote->id, 'leave_for' => 'general', 'leave_type_id' => $type->id,
        'status' => 'Pending']);

    $this->withToken(directoryToken($caller))->getJson('/api/v1/leaves?per_page=1')
        ->assertOk()->assertJsonPath('data.total', 2)->assertJsonCount(1, 'data.data');
    $this->getJson('/api/v1/leaves?status=Pending&user_type=Staff&leave_type=Casual%20Leave&search_text=LVM001')
        ->assertOk()->assertJsonPath('data.total', 1)->assertJsonPath('data.data.0.id', $general->id)
        ->assertJsonPath('data.data.0.user.role', 'Staff')
        ->assertJsonPath('data.data.0.user.designation.name', 'Leave Clerk');
    $this->getJson('/api/v1/leaves?leave_type=Emergency%20Leave')
        ->assertOk()->assertJsonPath('data.total', 1)->assertJsonPath('data.data.0.id', $shift->id);
    $this->getJson('/api/v1/leaves?leave_for=general&status=Pending')
        ->assertOk()->assertJsonPath('data.total', 1)->assertJsonPath('data.data.0.id', $general->id);
    $this->getJson('/api/v1/leaves?leave_for=Shift-based')
        ->assertOk()->assertJsonPath('data.total', 1)->assertJsonPath('data.data.0.id', $shift->id);
    $this->getJson('/api/v1/leaves?leave_for=driver')
        ->assertUnprocessable()->assertJsonValidationErrors('leave_for');
    $this->getJson('/api/v1/leaves?leave_for=other')
        ->assertUnprocessable()->assertJsonValidationErrors('leave_for');
    $this->getJson('/api/v1/leaves/'.$shift->id)
        ->assertOk()->assertJsonPath('data.shift', 'Morning')->assertJsonPath('data.user.name', $person->name)
        ->assertJsonPath('data.user.role', 'Staff')
        ->assertJsonPath('data.user.designation.id', $designation->id);
    $this->getJson('/api/v1/leaves/'.$foreign->id)->assertNotFound();
    $this->postJson('/api/v1/leaves/'.$foreign->id.'/status', ['status' => 'Approved'])->assertNotFound();
});

it('returns the admin financial year leave balances in API detail', function () {
    $depot = directoryDepot('Balance');
    $caller = directoryStaff($depot, 'Balance Caller');
    $caller->forceFill(['staff_api_enabled' => true])->save();
    $person = directoryStaff($depot, 'Balance Person');
    GeneralSetting::query()->create(['financial_year' => '2026', 'financial_year_from_month' => 4,
        'financial_year_to_year' => 2027, 'financial_year_to_month' => 3]);
    $type = LeaveType::create(['leave_name' => 'Annual Leave', 'short_name' => 'AL',
        'leave_category' => 'Paid Leave', 'applicable_for' => 'all_employees',
        'max_leaves_per_year' => 10, 'is_active' => true]);
    $unlimited = LeaveType::create(['leave_name' => 'Unlimited Leave', 'short_name' => 'UL',
        'leave_category' => 'Unpaid Leave', 'applicable_for' => 'all_employees', 'is_active' => true]);
    $selected = Leave::create(['user_id' => $person->id, 'leave_for' => 'general', 'leave_type_id' => $type->id,
        'from_date' => '2026-04-01', 'to_date' => '2026-04-02', 'number_of_days' => 2, 'status' => 'Pending']);
    Leave::create(['user_id' => $person->id, 'leave_for' => 'general', 'leave_type_id' => $type->id,
        'from_date' => '2026-05-01', 'to_date' => '2026-05-01', 'number_of_days' => 1, 'status' => 'Approved']);
    Leave::create(['user_id' => $person->id, 'leave_for' => 'general', 'leave_type_id' => $type->id,
        'from_date' => '2026-06-01', 'to_date' => '2026-06-01', 'number_of_days' => 1, 'status' => 'Rejected']);
    Leave::create(['user_id' => $person->id, 'leave_for' => 'general', 'leave_type_id' => $type->id,
        'from_date' => '2026-03-31', 'to_date' => '2026-03-31', 'number_of_days' => 1, 'status' => 'Approved']);

    $this->withToken(directoryToken($caller))->getJson('/api/v1/leaves/'.$selected->id)
        ->assertOk()->assertJsonPath('data.financial_year_start', '2026-04-01')
        ->assertJsonPath('data.financial_year_end', '2027-03-31')
        ->assertJsonPath('data.balances.0.leave_type_id', $type->id)
        ->assertJsonPath('data.balances.0.limit', 10)
        ->assertJsonPath('data.balances.0.used', 3)
        ->assertJsonPath('data.balances.0.available', 7)
        ->assertJsonPath('data.balances.1.leave_type_id', $unlimited->id)
        ->assertJsonPath('data.balances.1.limit', null)
        ->assertJsonPath('data.balances.1.available', null);
});

it('allows staff to decide pending leaves once and records remarks', function () {
    $depot = directoryDepot('Decision');
    $caller = directoryStaff($depot, 'Decision Caller');
    $caller->forceFill(['staff_api_enabled' => true])->save();
    $person = directoryStaff($depot, 'Decision Person');
    $leave = Leave::create(['user_id' => $person->id, 'leave_for' => 'general', 'status' => 'Pending']);

    $this->withToken(directoryToken($caller))->postJson('/api/v1/leaves/'.$leave->id.'/status',
        ['status' => 'Rejected', 'remarks' => 'Insufficient notice'])
        ->assertOk()->assertJsonPath('data.status', 'Rejected')->assertJsonPath('data.remarks', 'Insufficient notice');
    expect($leave->fresh()->updated_by)->toBe($caller->id);
    $this->postJson('/api/v1/leaves/'.$leave->id.'/status', ['status' => 'Approved'])
        ->assertUnprocessable()->assertJsonValidationErrors('status');
    $this->postJson('/api/v1/leaves/'.$leave->id.'/status', ['status' => 'Pending'])
        ->assertUnprocessable()->assertJsonValidationErrors('status');
    $this->withToken(directoryToken($caller, 'type:controller'))->getJson('/api/v1/leaves')->assertForbidden();
});

it('lists and shows depot staff incidents with remarks and pagination', function () {
    $depot = directoryDepot('A');
    $otherDepot = directoryDepot('B');
    $caller = directoryStaff($depot, 'Caller');
    $caller->forceFill(['staff_api_enabled' => true])->save();
    $person = directoryStaff($depot, 'Person');
    $remote = directoryStaff($otherDepot, 'Remote');
    $older = directoryIncident($person, '2026-01-01', 'Older remark');
    $newer = directoryIncident($person, '2026-02-01', 'Newer remark');
    $foreign = directoryIncident($remote, '2026-03-01', 'Private remark');

    $this->withToken(directoryToken($caller))->getJson('/api/v1/staff/'.$person->id.'/incidents?per_page=1')
        ->assertOk()->assertJsonPath('success', true)->assertJsonPath('data.total', 2)
        ->assertJsonPath('data.data.0.id', $newer->id)
        ->assertJsonPath('data.data.0.remarks', 'Newer remark');
    $this->getJson('/api/v1/staff/'.$person->id.'/incidents?per_page=1&page=2')
        ->assertOk()->assertJsonPath('data.data.0.id', $older->id);
    $this->getJson('/api/v1/staff/'.$person->id.'/incidents/'.$newer->id)
        ->assertOk()->assertJsonPath('data.remarks', 'Newer remark');
    $this->getJson('/api/v1/staff/'.$person->id.'/incidents/'.$foreign->id)->assertNotFound();
    $this->getJson('/api/v1/staff/'.$remote->id.'/incidents')->assertNotFound();
    $this->getJson('/api/v1/staff/'.$remote->id.'/incidents/'.$foreign->id)->assertNotFound();
    $this->getJson('/api/v1/staff/'.$person->id.'/incidents/999999')->assertNotFound();
});

it('lists and shows depot driver incidents with remarks and denies invalid tokens', function () {
    $depot = directoryDepot('A');
    $otherDepot = directoryDepot('B');
    $caller = directoryStaff($depot, 'Caller');
    $caller->forceFill(['staff_api_enabled' => true])->save();
    $driver = directoryDriver($depot, 'Local Driver');
    $remote = directoryDriver($otherDepot, 'Remote Driver');
    $incident = directoryIncident($driver, '2026-02-01', 'Driver remark');
    $foreign = directoryIncident($remote, '2026-02-02', 'Private remark');

    $this->withToken(directoryToken($caller))->getJson('/api/v1/drivers/'.$driver->id.'/incidents')
        ->assertOk()->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.data.0.remarks', 'Driver remark');
    $this->getJson('/api/v1/drivers/'.$driver->id.'/incidents/'.$incident->id)
        ->assertOk()->assertJsonPath('data.remarks', 'Driver remark');
    $this->getJson('/api/v1/drivers/'.$driver->id.'/incidents/'.$foreign->id)->assertNotFound();
    $this->getJson('/api/v1/drivers/'.$remote->id.'/incidents')->assertNotFound();
    $this->getJson('/api/v1/drivers/'.$remote->id.'/incidents/'.$foreign->id)->assertNotFound();
    $this->withToken(directoryToken($caller, 'type:driver'))
        ->getJson('/api/v1/drivers/'.$driver->id.'/incidents')->assertForbidden();
    $this->getJson('/api/v1/staff/'.$caller->id.'/incidents')->assertForbidden();
});

it('lists and filters only Staff in the token holders depot', function () {
    $depot = directoryDepot('A');
    $otherDepot = directoryDepot('B');
    $designation = directoryDesignation('Coordinator');
    $caller = directoryStaff($depot, 'Caller', $designation);
    $caller->forceFill(['staff_api_enabled' => true])->save();
    $active = directoryStaff($depot, 'Active One', $designation);
    $inactive = directoryStaff($depot, 'Inactive One', $designation, false);
    directoryStaff($otherDepot, 'Other Depot', $designation);

    $this->withToken(directoryToken($caller))
        ->getJson('/api/v1/staff?per_page=2')
        ->assertOk()->assertJsonPath('meta.total', 3);

    $this->getJson('/api/v1/staff?search_text=Inactive&status=0&designation_id='.$designation->id.'&employment_type=full_time&date_of_joining=2026-01-10')
        ->assertOk()->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $inactive->id);

    $this->getJson('/api/v1/staff?search_text=Active%20One&status=1')
        ->assertOk()->assertJsonPath('data.0.id', $active->id);
});

it('returns only designations assigned to Staff in the callers depot', function () {
    $depot = directoryDepot('A');
    $otherDepot = directoryDepot('B');
    $local = directoryDesignation('Local');
    $remote = directoryDesignation('Remote');
    $caller = directoryStaff($depot, 'Caller', $local);
    $caller->forceFill(['staff_api_enabled' => true])->save();
    directoryStaff($depot, 'Second Local', $local);
    directoryStaff($otherDepot, 'Remote Person', $remote);

    $this->withToken(directoryToken($caller))->getJson('/api/v1/staff/designations')
        ->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $local->id)
        ->assertJsonPath('data.0.name', 'Local');
});

it('restricts Staff details by depot and excludes private profile fields', function () {
    $depot = directoryDepot('A');
    $otherDepot = directoryDepot('B');
    $caller = directoryStaff($depot, 'Caller');
    $caller->forceFill(['staff_api_enabled' => true])->save();
    $local = directoryStaff($depot, 'Local Person');
    $remote = directoryStaff($otherDepot, 'Remote Person');

    $this->withToken(directoryToken($caller))->getJson('/api/v1/staff/'.$local->id)
        ->assertOk()->assertJsonPath('data.id', $local->id)
        ->assertJsonMissingPath('data.profile.basic')
        ->assertJsonMissingPath('data.profile.bank_account_number')
        ->assertJsonMissingPath('data.profile.aadhaar_number')
        ->assertJsonMissingPath('data.documents');

    $this->getJson('/api/v1/staff/'.$remote->id)->assertNotFound();
});

it('returns empty lists without a depot and rejects invalid filters and non Staff tokens', function () {
    $caller = User::factory()->create(['is_active' => true, 'staff_api_enabled' => true]);
    $caller->assignRole(Role::findOrCreate('Staff', 'web'));
    $this->withToken(directoryToken($caller))->getJson('/api/v1/staff')->assertOk()->assertJsonPath('meta.total', 0);
    $this->getJson('/api/v1/staff/designations')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/staff?status=invalid')->assertUnprocessable()->assertJsonValidationErrors('status');

    $other = User::factory()->create(['is_active' => true]);
    $other->assignRole(Role::findOrCreate('Controller', 'web'));
    $this->withToken(directoryToken($other, 'type:controller'))->getJson('/api/v1/staff')->assertForbidden();
});

it('lists and streams only documents belonging to accessible Staff', function () {
    Storage::fake('public');
    $depot = directoryDepot('A');
    $otherDepot = directoryDepot('B');
    $caller = directoryStaff($depot, 'Caller');
    $caller->forceFill(['staff_api_enabled' => true])->save();
    $local = directoryStaff($depot, 'Local Person');
    $remote = directoryStaff($otherDepot, 'Remote Person');
    $type = HrmsDocumentType::create(['name' => 'Identity Card', 'applicable_for' => 'staff']);
    Storage::disk('public')->put('staff-documents/local.pdf', '%PDF-1.4 test');
    Storage::disk('public')->put('staff-documents/remote.pdf', '%PDF-1.4 remote');
    $document = StaffDocument::create(['user_id' => $local->id, 'hrms_document_type_id' => $type->id,
        'file_path' => 'staff-documents/local.pdf', 'original_name' => 'local.pdf', 'is_verified' => true]);
    $remoteDocument = StaffDocument::create(['user_id' => $remote->id, 'hrms_document_type_id' => $type->id,
        'file_path' => 'staff-documents/remote.pdf', 'original_name' => 'remote.pdf']);

    $this->withToken(directoryToken($caller))->getJson('/api/v1/staff/'.$local->id.'/documents')
        ->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.document_type', 'Identity Card')
        ->assertJsonMissingPath('data.0.file_path');
    $this->get('/api/v1/staff/'.$local->id.'/documents/'.$document->id.'/preview')
        ->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->get('/api/v1/staff/'.$local->id.'/documents/'.$document->id.'/download')
        ->assertOk()->assertDownload('local.pdf');
    $this->get('/api/v1/staff/'.$local->id.'/documents/'.$remoteDocument->id.'/preview')->assertNotFound();
    $this->getJson('/api/v1/staff/'.$remote->id.'/documents')->assertNotFound();
    Storage::disk('public')->delete($document->file_path);
    $this->get('/api/v1/staff/'.$local->id.'/documents/'.$document->id.'/preview')->assertNotFound();
});

it('lists saved letters and serves JSON and PDF only for accessible Staff', function () {
    $depot = directoryDepot('A');
    $otherDepot = directoryDepot('B');
    $caller = directoryStaff($depot, 'Caller');
    $caller->forceFill(['staff_api_enabled' => true])->save();
    $local = directoryStaff($depot, 'Local Person');
    $remote = directoryStaff($otherDepot, 'Remote Person');
    $letter = GeneratedHrLetter::create(['user_id' => $local->id, 'letter_number' => 'HRL-LOCAL',
        'entity_type' => 'appointment_letter', 'language' => 'English', 'subject' => 'Welcome',
        'content' => '<p>Saved content</p>', 'generated_at' => now()]);
    $remoteLetter = GeneratedHrLetter::create(['user_id' => $remote->id, 'letter_number' => 'HRL-REMOTE',
        'entity_type' => 'appointment_letter', 'language' => 'English', 'subject' => 'Remote',
        'content' => '<p>Remote content</p>', 'generated_at' => now()]);

    $this->withToken(directoryToken($caller))->getJson('/api/v1/staff/'.$local->id.'/letters')
        ->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $letter->id)
        ->assertJsonMissingPath('data.0.content');
    $this->getJson('/api/v1/staff/'.$local->id.'/letters/'.$letter->id)
        ->assertOk()->assertJsonPath('data.content', '<p>Saved content</p>');
    $this->get('/api/v1/staff/'.$local->id.'/letters/'.$letter->id.'/preview')
        ->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->get('/api/v1/staff/'.$local->id.'/letters/'.$letter->id.'/download')
        ->assertOk()->assertHeader('content-disposition', 'attachment; filename="HRL-LOCAL.pdf"');
    $this->getJson('/api/v1/staff/'.$local->id.'/letters/'.$remoteLetter->id)->assertNotFound();
    $this->getJson('/api/v1/staff/'.$remote->id.'/letters')->assertNotFound();
});

function directoryDriver(Depot $depot, string $name, array $profile = [], bool $active = true): User
{
    $location = $depot->location;
    $branch = BranchLocation::create(['state_id' => $location->state_id,
        'district_id' => $location->district_id, 'location_id' => $location->id, 'name' => 'Branch '.$name]);
    $driver = User::factory()->create(['name' => $name, 'code' => 'DRV'.str_replace(' ', '', $name),
        'phone' => '98'.str_pad((string) random_int(1, 99999999), 8, '0', STR_PAD_LEFT), 'is_active' => $active]);
    $driver->assignRole(Role::findOrCreate('Driver', 'web'));
    $driver->driverProfile()->create(array_merge([
        'aadhaar_number' => 'AAD'.$driver->id,
        'state_id' => $location->state_id,
        'district_id' => $location->district_id,
        'location_id' => $location->id,
        'pincode' => '123456', 'address' => 'Test address',
        'license_number' => 'LIC'.$driver->id,
        'license_type' => 'lmv',
        'issue_date' => '2025-01-01',
        'expiry_date' => today()->addDays(10)->toDateString(),
        'employment_type' => 'permanent',
        'joining_date' => '2025-01-01',
        'salary' => 25000,
        'depot_id' => $depot->id,
        'branch_location_id' => $branch->id,
        'account_number' => '1234567890',
        'ifsc_code' => 'BANK0001',
        'emergency_contact_name' => 'Contact',
        'emergency_contact_no' => '9876543210',
        'medical_fitness_expiry' => today()->addDays(10)->toDateString(),
        'verification_status' => 'verified',
    ], $profile));

    return $driver;
}

it('lists only depot Drivers and applies the admin search and status filters', function () {
    $depot = directoryDepot('A');
    $otherDepot = directoryDepot('B');
    $caller = directoryStaff($depot, 'Caller');
    $caller->forceFill(['staff_api_enabled' => true])->save();
    $local = directoryDriver($depot, 'Local Driver', [], false);
    directoryDriver($otherDepot, 'Remote Driver');

    $this->withToken(directoryToken($caller))
        ->getJson('/api/v1/drivers?search_text=Local&status=0&employment_type=permanent&license_type=lmv&verification_status=verified&expiry_filter=license_expiring')
        ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $local->id);
    $this->getJson('/api/v1/drivers/filter-options')
        ->assertOk()->assertJsonPath('data.license_type.lmv', 'LMV');
    $this->getJson('/api/v1/drivers?expiry_filter=invalid')
        ->assertUnprocessable()->assertJsonValidationErrors('expiry_filter');
    $this->getJson('/api/v1/drivers/'.$local->id)
        ->assertOk()->assertJsonMissingPath('data.profile.salary')
        ->assertJsonMissingPath('data.profile.account_number')
        ->assertJsonMissingPath('data.profile.aadhaar_number');
});

it('scopes Driver details and QR to the Staff callers depot', function () {
    $depot = directoryDepot('A');
    $otherDepot = directoryDepot('B');
    $caller = directoryStaff($depot, 'Caller');
    $caller->forceFill(['staff_api_enabled' => true])->save();
    $local = directoryDriver($depot, 'Local Driver');
    $remote = directoryDriver($otherDepot, 'Remote Driver');

    $this->withToken(directoryToken($caller))->getJson('/api/v1/drivers/'.$local->id.'/qr')
        ->assertOk()->assertJsonPath('code', $local->code)
        ->assertJsonPath('success', true);
    $this->get('/api/v1/drivers/'.$local->id.'/qr/download')
        ->assertOk()->assertHeader('content-type', 'image/svg+xml')
        ->assertHeader('content-disposition', 'attachment; filename="'.$local->code.'-qr.svg"');
    $this->getJson('/api/v1/drivers/'.$remote->id)->assertNotFound();
    $this->getJson('/api/v1/drivers/'.$remote->id.'/qr')->assertNotFound();
    $local->update(['code' => null]);
    $this->getJson('/api/v1/drivers/'.$local->id.'/qr')->assertUnprocessable();
});

it('scopes Driver documents and letters including binary responses', function () {
    Storage::fake('public');
    $depot = directoryDepot('A');
    $otherDepot = directoryDepot('B');
    $caller = directoryStaff($depot, 'Caller');
    $caller->forceFill(['staff_api_enabled' => true])->save();
    $local = directoryDriver($depot, 'Local Driver');
    $remote = directoryDriver($otherDepot, 'Remote Driver');
    $type = HrmsDocumentType::create(['name' => 'License', 'applicable_for' => 'driver']);
    Storage::disk('public')->put('driver-documents/local.pdf', '%PDF-1.4 test');
    $document = DriverDocument::create(['user_id' => $local->id, 'hrms_document_type_id' => $type->id,
        'file_path' => 'driver-documents/local.pdf', 'original_name' => 'license.pdf']);
    $remoteDocument = DriverDocument::create(['user_id' => $remote->id, 'hrms_document_type_id' => $type->id,
        'file_path' => 'driver-documents/remote.pdf', 'original_name' => 'remote.pdf']);
    $letter = GeneratedHrLetter::create(['user_id' => $local->id, 'letter_number' => 'HRL-DRIVER',
        'entity_type' => 'appointment_letter', 'language' => 'English', 'subject' => 'Welcome',
        'content' => '<p>Driver letter</p>', 'generated_at' => now()]);
    $remoteLetter = GeneratedHrLetter::create(['user_id' => $remote->id, 'letter_number' => 'HRL-REMOTE-DRIVER',
        'entity_type' => 'appointment_letter', 'language' => 'English', 'subject' => 'Remote',
        'content' => '<p>Remote letter</p>', 'generated_at' => now()]);

    $this->withToken(directoryToken($caller))->getJson('/api/v1/drivers/'.$local->id.'/documents')
        ->assertOk()->assertJsonPath('data.0.id', $document->id);
    $this->get('/api/v1/drivers/'.$local->id.'/documents/'.$document->id.'/preview')->assertOk();
    $this->get('/api/v1/drivers/'.$local->id.'/documents/'.$document->id.'/download')->assertDownload('license.pdf');
    $this->get('/api/v1/drivers/'.$local->id.'/documents/'.$remoteDocument->id.'/preview')->assertNotFound();
    $this->getJson('/api/v1/drivers/'.$local->id.'/letters')
        ->assertOk()->assertJsonPath('data.0.id', $letter->id);
    $this->getJson('/api/v1/drivers/'.$local->id.'/letters/'.$letter->id)
        ->assertOk()->assertJsonPath('data.content', '<p>Driver letter</p>');
    $this->get('/api/v1/drivers/'.$local->id.'/letters/'.$letter->id.'/preview')->assertOk();
    $this->get('/api/v1/drivers/'.$local->id.'/letters/'.$letter->id.'/download')->assertOk();
    $this->getJson('/api/v1/drivers/'.$local->id.'/letters/'.$remoteLetter->id)->assertNotFound();
    $this->getJson('/api/v1/drivers/'.$remote->id.'/documents')->assertNotFound();
    $this->getJson('/api/v1/drivers/'.$remote->id.'/letters')->assertNotFound();
    $this->getJson('/api/v1/drivers/'.$remote->id.'/letters/'.$letter->id)->assertNotFound();
    Storage::disk('public')->delete($document->file_path);
    $this->get('/api/v1/drivers/'.$local->id.'/documents/'.$document->id.'/preview')->assertNotFound();
});

it('returns no Drivers without a depot and rejects non Staff tokens', function () {
    $caller = User::factory()->create(['is_active' => true, 'staff_api_enabled' => true]);
    $caller->assignRole(Role::findOrCreate('Staff', 'web'));
    $this->withToken(directoryToken($caller))->getJson('/api/v1/drivers')
        ->assertOk()->assertJsonPath('meta.total', 0);

    $other = User::factory()->create(['is_active' => true]);
    $other->assignRole(Role::findOrCreate('Controller', 'web'));
    $this->withToken(directoryToken($other, 'type:controller'))
        ->getJson('/api/v1/drivers')->assertForbidden();
});
