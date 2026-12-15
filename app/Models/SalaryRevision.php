<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalaryRevision extends Model
{
    use \App\Models\Concerns\ScopedToDepot;

    protected $fillable = ['type', 'depot_id', 'effective_month', 'percentage', 'status',
        'created_by', 'published_by', 'published_at'];

    protected function casts(): array
    {
        return ['effective_month' => 'date', 'published_at' => 'datetime'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(SalaryRevisionItem::class);
    }
}
