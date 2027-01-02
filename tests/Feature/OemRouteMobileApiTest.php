<?php

use App\Models\Depot;
use App\Models\BranchLocation;
use App\Models\District;
use App\Models\Location;
use App\Models\Oem;
use App\Models\Route as ManagedRoute;
use App\Models\State;
use App\Models\User;
use Spatie\Permission\Models\Role;

function mobileApiDepot(string $suffix): Depot
{
    $state = State::create(['name' => 'Mobile '.$suffix]);
    $district = District::create(['state_id' => $state->id, 'name' => 'Mobile '.$suffix, 'code' => 'M'.$suffix]);
    $location = Location::create(['state_id' => $state->id, 'district_id' => $district->id, 'name' => 'Mobile '.$suffix]);

    return Depot::create(['state_id' => $state->id, 'district_id' => $district->id,
        'location_id' => $location->id, 'name' => 'Mobile '.$suffix]);
}

function mobileApiOem(Depot $depot, string $name): Oem
{
    $oem = Oem::create([
        'state_id' => $depot->state_id, 'oem_code' => 'OEM-'.$name, 'oem_name' => $name,
        'registration_type' => 'Company', 'gst_number' => 'GST-'.$name,
        'pan_number' => 'PAN-'.$name, 'status' => 'Active',
    ]);
    $branch = BranchLocation::create(['state_id' => $depot->state_id,
        'district_id' => $depot->district_id, 'location_id' => $depot->location_id,
        'name' => 'Branch '.$name]);
    $oem->depots()->create(['depot_id' => $depot->id, 'branch_location_id' => $branch->id]);

    return $oem;
}

it('lists only depot accessible OEMs and routes with search and filters', function () {
    $home = mobileApiDepot('A');
    $other = mobileApiDepot('B');
    $staff = User::factory()->create(['is_active' => true]);
    $staff->assignRole(Role::findOrCreate('Staff', 'web'));
    $staff->staffProfile()->create(['depot_id' => $home->id]);
    $staff->forceFill(['staff_api_enabled' => true, 'staff_api_module' => 'operations'])->save();
    $token = $staff->createToken('Staff App', ['type:staff'])->plainTextToken;
    $visible = mobileApiOem($home, 'Visible');
    $hidden = mobileApiOem($other, 'Hidden');
    $route = ManagedRoute::create([
        'state_id' => $home->state_id, 'district_id' => $home->district_id,
        'route_code' => 'RT-VISIBLE', 'route_name' => 'Visible Route',
        'start_point_id' => $home->id, 'end_point_id' => $other->id, 'status' => 'Active',
    ]);
    ManagedRoute::create([
        'state_id' => $other->state_id, 'district_id' => $other->district_id,
        'route_code' => 'RT-HIDDEN', 'route_name' => 'Hidden Route',
        'start_point_id' => $other->id, 'end_point_id' => $other->id, 'status' => 'Active',
    ]);

    $this->withToken($token)->getJson('/api/v1/oems?search_text=Visible')
        ->assertOk()->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.data.0.id', $visible->id);
    $this->withToken($token)->getJson('/api/v1/oems/'.$hidden->id)->assertNotFound();
    $this->withToken($token)->getJson('/api/v1/oems/'.$visible->id)
        ->assertOk()->assertJsonPath('data.oem_name', 'Visible');
    $this->withToken($token)->getJson('/api/v1/routes?status=Active')
        ->assertOk()->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.data.0.id', $route->id);
});

it('requires an enabled staff API token', function () {
    $this->getJson('/api/v1/oems')->assertUnauthorized();
    $this->getJson('/api/v1/routes')->assertUnauthorized();
    $this->getJson('/api/v1/routes/filter-options')->assertUnauthorized();
    $this->getJson('/api/v1/routes/1')->assertUnauthorized();
});

it('filters accessible routes and previews their stops in order', function () {
    $home = mobileApiDepot('RouteHome');
    $destination = mobileApiDepot('RouteDestination');
    $hiddenDepot = mobileApiDepot('RouteHidden');
    $home->update(['short_name' => 'HOME']);
    $destination->update(['short_name' => 'DEST']);

    $staff = User::factory()->create(['is_active' => true, 'staff_api_enabled' => true, 'staff_api_module' => 'operations']);
    $staff->assignRole(Role::findOrCreate('Staff', 'web'));
    $staff->staffProfile()->create(['depot_id' => $home->id]);
    $token = $staff->createToken('Staff App', ['type:staff'])->plainTextToken;

    $visible = ManagedRoute::create([
        'state_id' => $home->state_id, 'district_id' => $home->district_id,
        'route_code' => 'RT-ALPHA', 'route_name' => 'Alpha Route',
        'start_point_id' => $home->id, 'end_point_id' => $destination->id,
        'total_distance_km' => 50, 'route_type' => 'Intercity',
        'route_category' => 'Passenger', 'status' => 'Active',
    ]);
    $visible->stops()->create(['name' => 'Second stop', 'position' => 2]);
    $visible->stops()->create(['name' => 'First stop', 'position' => 1]);
    $otherVisible = ManagedRoute::create([
        'state_id' => $destination->state_id, 'district_id' => $destination->district_id,
        'route_code' => 'RT-BETA', 'route_name' => 'Beta Route',
        'start_point_id' => $destination->id, 'end_point_id' => $home->id,
        'route_type' => 'Intracity', 'route_category' => 'Cargo', 'status' => 'Inactive',
    ]);
    $hidden = ManagedRoute::create([
        'state_id' => $hiddenDepot->state_id, 'district_id' => $hiddenDepot->district_id,
        'route_code' => 'RT-HIDDEN', 'route_name' => 'Hidden Route',
        'start_point_id' => $hiddenDepot->id, 'end_point_id' => $hiddenDepot->id,
        'route_type' => 'Intercity', 'route_category' => 'Cargo', 'status' => 'Active',
    ]);

    $this->withToken($token)->getJson('/api/v1/routes/filter-options')
        ->assertOk()->assertJsonCount(2, 'data.states')
        ->assertJsonCount(2, 'data.districts')
        ->assertJsonCount(2, 'data.route_types')
        ->assertJsonCount(2, 'data.route_categories')
        ->assertJsonCount(2, 'data.statuses')
        ->assertJsonMissing(['id' => $hiddenDepot->state_id]);

    $this->withToken($token)->getJson('/api/v1/routes?'.http_build_query([
        'search_text' => 'ALPHA', 'state_id' => $home->state_id,
        'district_id' => $home->district_id, 'route_type' => 'Intercity',
        'route_category' => 'Passenger', 'status' => 'Active', 'per_page' => 1,
    ]))->assertOk()->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.data.0.id', $visible->id)
        ->assertJsonPath('data.data.0.start_point_short_name', 'HOME')
        ->assertJsonPath('data.data.0.end_point_short_name', 'DEST')
        ->assertJsonPath('data.data.0.route_type', 'Intercity');

    $this->withToken($token)->getJson('/api/v1/routes?per_page=1')
        ->assertOk()->assertJsonPath('data.total', 2)
        ->assertJsonCount(1, 'data.data');

    $this->withToken($token)->getJson('/api/v1/routes/'.$visible->id)
        ->assertOk()->assertJsonPath('data.route_code', 'RT-ALPHA')
        ->assertJsonPath('data.start_depot.short_name', 'HOME')
        ->assertJsonPath('data.end_depot.short_name', 'DEST')
        ->assertJsonCount(4, 'data.stops')
        ->assertJsonPath('data.stops.0.type', 'start')
        ->assertJsonPath('data.stops.0.depot_id', $home->id)
        ->assertJsonPath('data.stops.1.name', 'First stop')
        ->assertJsonPath('data.stops.1.type', 'stop')
        ->assertJsonPath('data.stops.2.name', 'Second stop')
        ->assertJsonPath('data.stops.3.type', 'end')
        ->assertJsonPath('data.stops.3.depot_id', $destination->id);

    $this->withToken($token)->getJson('/api/v1/routes/'.$otherVisible->id)
        ->assertOk()->assertJsonPath('data.start_depot.short_name', 'DEST')
        ->assertJsonPath('data.end_depot.short_name', 'HOME')
        ->assertJsonCount(2, 'data.stops')
        ->assertJsonPath('data.stops.0.type', 'start')
        ->assertJsonPath('data.stops.1.type', 'end');
    $this->withToken($token)->getJson('/api/v1/routes/'.$hidden->id)->assertNotFound();
});
