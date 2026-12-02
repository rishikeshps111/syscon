<?php

namespace App\Console\Commands;

use App\Jobs\DeliverAppNotification;
use App\Models\AppNotification;
use Illuminate\Console\Command;

class RetryFailedAppNotifications extends Command
{
    protected $signature = 'notifications:retry-failed';
    protected $description = 'Queue recent failed app push notifications for retry.';

    public function handle(): int
    {
        $count = 0;
        AppNotification::query()->where('status', 'failed')->where('attempts', '<', 3)
            ->where('created_at', '>=', now()->subDays(7))->select('id')
            ->chunkById(100, function ($rows) use (&$count) {
                foreach ($rows as $row) {
                    AppNotification::whereKey($row->id)->where('status', 'failed')->update(['status' => 'pending']);
                    DeliverAppNotification::dispatch($row->id);
                    $count++;
                }
            });
        $this->info("Queued {$count} failed notifications.");
        return self::SUCCESS;
    }
}
