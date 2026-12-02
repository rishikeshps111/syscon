<?php

namespace App\Services;

use App\Jobs\DeliverAppNotification;
use App\Models\AppNotification;
use App\Models\User;

class AppPush
{
    public function send(User $user, string $type, string $title, string $body, array $payload,
        string $dedupeKey, string $priority = 'medium', ?int $batchId = null): AppNotification
    {
        $notification = AppNotification::firstOrCreate(['dedupe_key' => $dedupeKey], [
            'user_id' => $user->id, 'notification_batch_id' => $batchId, 'type' => $type,
            'title' => $title, 'body' => $body, 'priority' => $priority, 'payload' => $payload,
        ]);
        if ($notification->wasRecentlyCreated) DeliverAppNotification::dispatch($notification->id)->afterCommit();

        return $notification;
    }
}
