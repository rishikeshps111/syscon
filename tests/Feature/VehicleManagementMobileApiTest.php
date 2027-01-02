<?php

use App\Models\BranchLocation;
use App\Models\Depot;
use App\Models\District;
use App\Models\DocumentType;
use App\Models\Location;
use App\Models\Oem;
use App\Models\Route as ManagedRoute;
use App\Models\Roster;
use App\Models\State;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

function vehicleMobileDepot(string $suffix): Depot
{
    $state = State::create(['name' => 'Vehicle Mobile '.$suffix]);
    $district = District::create(['state_id' => $state->id, 'name' => 'Vehicle Mobile '.$suffix, 'code' => 'VM'.$suffix]);
    $location = Location::create(['state_id' => $state->id, 'district_id' => $district->id, 'name' => 'Vehicle Mobile '.$suffix]);

    return Depot::create(['state_id' => $state->id, 'district_id' => $district->id,
        'location_id' => $location->id, 'name' => 'Vehicle Mobile '.$suffix]);
}

function vehicleMobileRecord(Depot $depot, string $suffix, array $overrides = []): Vehicle
{
    $oem = Oem::create(['state_id' => $depot->state_id, 'oem_code' => 'VM-'.$suffix,
        'oem_name' => 'OEM '.$suffix, 'registration_type' => 'Company',
        'gst_number' => 'GST-'.$suffix, 'pan_number' => 'PAN-'.$suffix, 'status' => 'Active']);
    $branch = BranchLocation::create(['state_id' => $depot->state_id,
        'district_id' => $depot->district_id, 'location_id' => $depot->location_id,
        'name' => 'Vehicle Branch '.$suffix]);

    return Vehicle::create(array_merge([
        'state_id' => $depot->state_id, 'oem_id' => $oem->id,
        'depot_id' => $depot->id, 'branch_id' => $branch->id,
        'vehicle_code' => 'VEH-'.$suffix, 'vehicle_no' => 'TG-'.$suffix,
        'vehicle_type' => 'BUS', 'fuel_type' => 'ELECTRIC',
        'vehicle_category' => 'Passenger', 'chassis_no' => 'CH-'.$suffix,
        'capacity_seating' => 45, 'gps_enabled' => false,
        'status' => 'Active', 'is_verified' => false,
    ], $overrides));
}

it('lists and filters only vehicles in the enabled staff depot', function () {
    $home = vehicleMobileDepot('Home');
    $away = vehicleMobileDepot('Away');
    $staff = User::factory()->create(['is_active' => true, 'staff_api_enabled' => true, 'staff_api_module' => 'operations']);
    $staff->assignRole(Role::findOrCreate('Staff', 'web'));
    $staff->staffProfile()->create(['depot_id' => $home->id]);
    $token = $staff->createToken('Staff App', ['type:staff'])->plainTextToken;

    $visible = vehicleMobileRecord($home, 'VISIBLE');
    vehicleMobileRecord($home, 'SECOND', ['vehicle_type' => 'CAR', 'fuel_type' => 'PETROL',
        'status' => 'Inactive', 'gps_enabled' => true]);
    $hidden = vehicleMobileRecord($away, 'HIDDEN', ['vehicle_type' => 'TRUCK', 'fuel_type' => 'DIESEL']);

    $this->withToken($token)->getJson('/api/v1/vehicles?'.http_build_query([
        'search_text' => 'VISIBLE', 'state_id' => $home->state_id,
        'oem_id' => $visible->oem_id, 'vehicle_type' => 'BUS',
        'fuel_type' => 'ELECTRIC', 'status' => 'Active', 'gps_enabled' => 0,
    ]))->assertOk()->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.data.0.id', $visible->id)
        ->assertJsonPath('data.data.0.vehicle_type_name', 'Bus');

    $this->withToken($token)->getJson('/api/v1/vehicles?per_page=1')
        ->assertOk()->assertJsonPath('data.total', 2)->assertJsonCount(1, 'data.data');
    $this->withToken($token)->getJson('/api/v1/vehicles/filter-options')
        ->assertOk()->assertJsonCount(1, 'data.states')
        ->assertJsonCount(2, 'data.oems')
        ->assertJsonCount(2, 'data.vehicle_types')
        ->assertJsonCount(2, 'data.fuel_types')
        ->assertJsonCount(2, 'data.gps_enabled')
        ->assertJsonMissing(['id' => $hidden->oem_id]);

    $this->withToken($token)->getJson('/api/v1/vehicles/'.$hidden->id)->assertNotFound();
});

it('shows vehicle details with counts and recent activity and protects document previews', function () {
    Storage::fake('public');
    $home = vehicleMobileDepot('DetailsHome');
    $away = vehicleMobileDepot('DetailsAway');
    $staff = User::factory()->create(['is_active' => true, 'staff_api_enabled' => true, 'staff_api_module' => 'operations']);
    $staff->assignRole(Role::findOrCreate('Staff', 'web'));
    $staff->staffProfile()->create(['depot_id' => $home->id]);
    $token = $staff->createToken('Staff App', ['type:staff'])->plainTextToken;
    $vehicle = vehicleMobileRecord($home, 'DETAILS');
    $otherVehicle = vehicleMobileRecord($away, 'OTHER');
    $driver = User::factory()->create();
    $route = ManagedRoute::create([
        'state_id' => $home->state_id, 'district_id' => $home->district_id,
        'route_code' => 'VM-DETAILS', 'route_name' => 'Vehicle Route',
        'start_point_id' => $home->id, 'end_point_id' => $home->id,
    ]);
    $documentType = DocumentType::create(['code' => 'VM-DOC', 'name' => 'Vehicle Document',
        'applicable_for' => 'vehicle']);
    $trip = Trip::create(['route_id' => $route->id, 'depot_id' => $home->id, 'code' => 'VM-TRIP']);

    foreach (range(1, 6) as $number) {
        $vehicle->maintenanceLogs()->create(['maintenance_type' => 'Service',
            'service_date' => '2026-01-0'.$number, 'status' => 'Closed']);
        $vehicle->fuelLogs()->create(['fuel_type' => 'ELECTRIC',
            'quantity' => $number, 'date' => '2026-01-0'.$number]);
        $date = '2026-01-0'.$number;
        $sheet = $trip->sheets()->create(['code' => 'VM-SHEET-'.$number, 'date' => $date, 'status' => 'pending']);
        $entry = $sheet->entries()->create(['code' => 'VM-ENTRY-'.$number, 'status' => 'pending']);
        $roster = Roster::create(['code' => 'VM-ROSTER-'.$number,
            'state_id' => $home->state_id, 'oem_id' => $vehicle->oem_id,
            'depot_id' => $home->id, 'duty_date' => $date,
            'shift_type' => 'morning', 'shift_start_time' => '09:00:00',
            'shift_end_time' => '17:00:00', 'vehicle_id' => $vehicle->id,
            'status' => 'assigned']);
        $entry->rosters()->attach($roster);
    }
    $vehicle->assignments()->create(['driver_id' => $driver->id,
        'route_id' => $route->id, 'assigned_from' => '2026-01-01 09:00:00',
        'status' => 'Active']);
    Storage::disk('public')->put('vehicle-documents/example.pdf', 'example');
    $document = $vehicle->documents()->create(['document_type_id' => $documentType->id,
        'file_path' => 'vehicle-documents/example.pdf',
        'original_name' => 'example.pdf', 'is_verified' => false]);
    $otherDocument = $otherVehicle->documents()->create(['document_type_id' => $documentType->id,
        'file_path' => 'vehicle-documents/example.pdf',
        'original_name' => 'other.pdf', 'is_verified' => false]);

    $this->withToken($token)->getJson('/api/v1/vehicles/'.$vehicle->id)
        ->assertOk()->assertJsonPath('data.vehicle_code', 'VEH-DETAILS')
        ->assertJsonPath('data.summary.assignments', 6)
        ->assertJsonPath('data.summary.maintenance_logs', 6)
        ->assertJsonPath('data.summary.fuel_logs', 6)
        ->assertJsonPath('data.summary.documents', 1)
        ->assertJsonCount(5, 'data.recent_assignments')
        ->assertJsonPath('data.recent_assignments.0.roster_code', 'VM-ROSTER-6')
        ->assertJsonPath('data.recent_assignments.0.trip_code', 'VM-SHEET-6')
        ->assertJsonPath('data.recent_assignments.0.trip_date', '2026-01-06')
        ->assertJsonCount(5, 'data.recent_maintenance')
        ->assertJsonCount(5, 'data.recent_fuel_logs')
        ->assertJsonPath('data.recent_maintenance.0.service_date', '2026-01-06')
        ->assertJsonPath('data.documents.0.id', $document->id);

    $this->withToken($token)->get('/api/v1/vehicles/'.$vehicle->id.'/documents/'.$document->id.'/preview')
        ->assertOk();
    $this->withToken($token)->get('/api/v1/vehicles/'.$vehicle->id.'/documents/'.$otherDocument->id.'/preview')
        ->assertNotFound();
    $this->withToken($token)->get('/api/v1/vehicles/'.$otherVehicle->id.'/documents/'.$otherDocument->id.'/preview')
        ->assertNotFound();
});

it('requires a staff token for vehicle management endpoints', function () {
    $this->getJson('/api/v1/vehicles')->assertUnauthorized();
    $this->getJson('/api/v1/vehicles/filter-options')->assertUnauthorized();
    $this->getJson('/api/v1/vehicles/1')->assertUnauthorized();
});
