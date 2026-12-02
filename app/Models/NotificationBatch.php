<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NotificationBatch extends Model
{
    protected $fillable = ['title', 'message', 'priority', 'targeting', 'status', 'recipient_count',
        'created_by', 'published_by', 'published_at'];

    protected function casts(): array
    {
        return ['targeting' => 'array', 'published_at' => 'datetime'];
    }
}
