<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AppNotification extends Model
{
    protected $fillable = ['user_id', 'notification_batch_id', 'type', 'title', 'body', 'priority',
        'payload', 'dedupe_key', 'status', 'attempts', 'error', 'sent_at', 'read_at'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'sent_at' => 'datetime', 'read_at' => 'datetime'];
    }
}
