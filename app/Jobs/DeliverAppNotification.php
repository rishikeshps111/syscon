<?php

namespace App\Jobs;

use App\Models\AppNotification;
use App\Services\FirebaseMessaging;
use App\Services\TodayTripViews;
use App\Models\TripSheetEntry;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class DeliverAppNotification implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(public int $notificationId) {}

    public function handle(FirebaseMessaging $firebase): void
    {
        $notification = AppNotification::find($this->notificationId);
        if (! $notification || $notification->status === 'sent') return;

        if ($notification->type === 'trip_delayed'
            && ! app(TodayTripViews::class)->apply(TripSheetEntry::query(), 'delayed', Carbon::now())
                ->whereKey(data_get($notification->payload, 'trip_sheet_entry_id'))->exists()) {
            $notification->update(['status' => 'skipped', 'error' => 'Trip is no longer delayed today.']);
            return;
        }

        $user = \App\Models\User::find($notification->user_id);
        if (! $user?->is_active) {
            $notification->update(['status' => 'failed', 'error' => 'Recipient is inactive.']);
            return;
        }
        $appType = in_array($notification->type, ['salary_template_change', 'custom_message'], true)
            && in_array(data_get($notification->payload, 'app_type'), ['driver', 'operations'], true)
            ? $notification->payload['app_type']
            : ($user->hasRole('Driver') ? 'driver' : 'operations');
        $tokens = $user->deviceTokens()->where('app_type', $appType)->get();
        $sent = 0;
        $errors = [];
        foreach ($tokens as $device) {
            try {
                $response = $firebase->send($device->token, $notification->title, $notification->body,
                    ($notification->payload ?? []) + ['type' => $notification->type,
                        'notification_id' => $notification->id, 'priority' => $notification->priority], $appType,
                    ['user_id' => $user->id, 'user_name' => $user->name, 'user_code' => $user->code]);
                if ($response->successful()) {
                    $sent++;
                } else {
                    $errors[] = $response->body();
                    $codes = collect(data_get($response->json(), 'error.details', []))->pluck('errorCode')->all();
                    if (array_intersect($codes, ['UNREGISTERED', 'INVALID_ARGUMENT'])) $device->delete();
                }
            } catch (Throwable $exception) {
                $errors[] = $exception->getMessage();
            }
        }
        $notification->update([
            'status' => $sent ? 'sent' : 'failed', 'attempts' => $notification->attempts + 1,
            'sent_at' => $sent ? now() : null,
            'error' => $sent ? null : mb_substr(implode(' | ', $errors) ?: 'No registered device token.', 0, 10000),
        ]);
    }
}
