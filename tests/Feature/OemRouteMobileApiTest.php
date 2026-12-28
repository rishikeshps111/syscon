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
    $staff->forceFill(['staff_api_enabled' => true])->save();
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
});
