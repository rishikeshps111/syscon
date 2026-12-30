<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['trip_sheet_entry_id', 'round_no', 'service_code'])]
#[Table('trip_sheet_entry_round_service_codes')]
class TripSheetEntryRoundServiceCode extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['round_no' => 'integer'];
    }

    public function tripSheetEntry(): BelongsTo
    {
        return $this->belongsTo(TripSheetEntry::class);
    }
}
