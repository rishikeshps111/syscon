<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalaryRevisionItem extends Model
{
    protected $fillable = ['salary_revision_id', 'user_id', 'salary_component_id', 'old_amount', 'new_amount'];

    protected function casts(): array
    {
        return ['old_amount' => 'decimal:2', 'new_amount' => 'decimal:2'];
    }

    public function salaryRevision(): BelongsTo
    {
        return $this->belongsTo(SalaryRevision::class);
    }
}
