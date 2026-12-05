<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TripAssignmentHistory extends Model
{
    public $timestamps = false;
    protected $guarded = [];

    protected function casts(): array
    {
        return ['changed_at' => 'datetime'];
    }

    public function actor()
    {
        return $this->belongsTo(User::class, 'changed_by');
    }

    public function entry()
    {
        return $this->belongsTo(TripSheetEntry::class, 'trip_sheet_entry_id');
    }

    public function oldDriver()
    {
        return $this->belongsTo(DriverProfile::class, 'old_driver_profile_id');
    }

    public function newDriver()
    {
        return $this->belongsTo(DriverProfile::class, 'new_driver_profile_id');
    }

    public function oldVehicle()
    {
        return $this->belongsTo(Vehicle::class, 'old_vehicle_id');
    }

    public function newVehicle()
    {
        return $this->belongsTo(Vehicle::class, 'new_vehicle_id');
    }
}
