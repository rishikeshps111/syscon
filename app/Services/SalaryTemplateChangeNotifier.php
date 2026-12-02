<?php

namespace App\Services;

use App\Jobs\DeliverAppNotification;
use App\Models\AppNotification;
use App\Models\SalaryComponent;
use App\Models\SalaryTemplate;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class SalaryTemplateChangeNotifier
{
    public function hasChanged(SalaryTemplate $template, int $roleId, ?int $designationId, array $amounts): bool
    {
        $template->loadMissing('items');
        if ((int) $template->role_id !== $roleId || (int) $template->designation_id !== (int) $designationId) {
            return true;
        }

        $old = $template->items->mapWithKeys(fn ($item) => [(int) $item->salary_component_id => round((float) $item->amount, 2)])
            ->sortKeys()->all();
        $new = collect($amounts)->mapWithKeys(fn ($amount, $id) => [(int) $id => round((float) $amount, 2)])
            ->sortKeys()->all();

        return $old !== $new;
    }

    public function earningIncrease(SalaryTemplate $template, array $newAmounts): float
    {
        $template->loadMissing('items');
        $oldAmounts = $template->items->mapWithKeys(fn ($item) => [(int) $item->salary_component_id => (float) $item->amount])->all();
        $newAmounts = collect($newAmounts)->mapWithKeys(fn ($amount, $id) => [(int) $id => (float) $amount])->all();
        $earningIds = SalaryComponent::whereIn('id', array_unique(array_merge(array_keys($oldAmounts), array_keys($newAmounts))))
            ->where('type', 'earning')->pluck('id')->all();

        return round(array_reduce($earningIds, fn ($total, $id) =>
            $total + max(0, ($newAmounts[$id] ?? 0) - ($oldAmounts[$id] ?? 0)), 0.0), 2);
    }

    public function send(SalaryTemplate $template, float $increase): void
    {
        $recipients = User::query()->where('is_active', true)
            ->whereHas('deviceTokens', fn ($query) => $query->whereIn('app_type', ['driver', 'operations']))
            ->with(['deviceTokens' => fn ($query) => $query->whereIn('app_type', ['driver', 'operations'])])
            ->get();
        $changeId = (string) Str::uuid();
        Log::info('Salary template notification recipients selected.', [
            'salary_template_id' => $template->id, 'users' => $recipients->count(),
            'app_deliveries' => $recipients->sum(fn ($user) => $user->deviceTokens->unique('app_type')->count()),
        ]);

        $body = $increase > 0
            ? 'You have increment of ₹'.number_format($increase, 2, '.', ',')
            : 'Your salary template was updated.';
        foreach ($recipients as $user) {
            foreach ($user->deviceTokens->pluck('app_type')->unique() as $appType) {
                $context = ['salary_template_id' => $template->id, 'user_id' => $user->id,
                    'user_name' => $user->name, 'user_code' => $user->code, 'app_type' => $appType];
                try {
                    Log::info('Salary template notification sending.', $context);
                    $notification = AppNotification::create([
                        'user_id' => $user->id,
                        'type' => 'salary_template_change',
                        'title' => 'SalaryUpdate',
                        'body' => $body,
                        'priority' => 'high',
                        'payload' => ['salary_template_id' => $template->id, 'app_type' => $appType],
                        'dedupe_key' => 'salary-template:'.$template->id.':change:'.$changeId
                            .':user:'.$user->id.':app:'.$appType,
                    ]);
                    app(DeliverAppNotification::class, ['notificationId' => $notification->id])
                        ->handle(app(FirebaseMessaging::class));
                    Log::info('Salary template notification finished.', $context + [
                        'notification_id' => $notification->id, 'status' => $notification->fresh()->status]);
                } catch (Throwable $exception) {
                    Log::error('Salary template notification failed.', $context + ['exception' => $exception::class]);
                    report($exception);
                }
            }
        }
    }
}
