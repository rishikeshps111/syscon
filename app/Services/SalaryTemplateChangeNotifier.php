<?php

namespace App\Services;

use App\Jobs\DeliverAppNotification;
use App\Models\AppNotification;
use App\Models\SalaryComponent;
use App\Models\SalaryTemplate;
use App\Models\User;
use App\Support\SalaryComponents;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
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

    public function increases(SalaryTemplate $template, int $newRoleId, ?int $newDesignationId, array $newAmounts): Collection
    {
        $template->loadMissing('role', 'items');
        $oldRole = $template->role?->name;
        $newRole = Role::find($newRoleId)?->name;
        $oldAmounts = $template->items->mapWithKeys(fn ($item) => [(int) $item->salary_component_id => (float) $item->amount])->all();
        $newAmounts = collect($newAmounts)->mapWithKeys(fn ($amount, $id) => [(int) $id => (float) $amount])->all();
        $earningIds = SalaryComponent::whereIn('id', array_unique(array_merge(array_keys($oldAmounts), array_keys($newAmounts))))
            ->where('type', 'earning')->pluck('id')->all();
        if (! $earningIds) return collect();
        $profiles = ['Driver' => 'driverProfile', 'Staff' => 'staffProfile', 'Controller' => 'controllerProfile',
            'Supervisor' => 'supervisorProfile', 'Housekeeping' => 'housekeepingProfile'];
        $relations = array_values(array_unique(array_filter([$profiles[$oldRole] ?? null, $profiles[$newRole] ?? null])));

        return User::query()->where('is_active', true)
            ->role(array_values(array_unique(array_filter([$oldRole, $newRole]))))
            ->whereHas('deviceTokens', fn ($query) => $query->whereIn('app_type', ['driver', 'operations']))
            ->with(array_merge($relations, ['deviceTokens' => fn ($query) => $query->whereIn('app_type', ['driver', 'operations'])]))
            ->get()->map(function (User $user) use ($oldRole, $newRole, $profiles, $template, $newDesignationId,
                $oldAmounts, $newAmounts, $earningIds) {
                $oldProfile = $profiles[$oldRole] ?? null;
                $newProfile = $profiles[$newRole] ?? null;
                $oldApplies = $oldProfile && $user->hasRole($oldRole)
                    && (int) $user->{$oldProfile}?->designation_id === (int) $template->designation_id;
                $newApplies = $newProfile && $user->hasRole($newRole)
                    && (int) $user->{$newProfile}?->designation_id === (int) $newDesignationId;
                if (! $oldApplies && ! $newApplies) return null;
                $overrides = SalaryComponents::valuesForPeriod($user, today()->startOfMonth()->toDateString());
                $before = $after = 0.0;
                foreach ($earningIds as $id) {
                    $before += (float) $overrides->get($id, $oldApplies ? ($oldAmounts[$id] ?? 0) : 0);
                    $after += (float) $overrides->get($id, $newApplies ? ($newAmounts[$id] ?? 0) : 0);
                }
                $increase = round($after - $before, 2);
                return $increase > 0 ? ['user' => $user, 'increase' => $increase] : null;
            })->filter()->values();
    }

    public function send(Collection $increases, SalaryTemplate $template): void
    {
        $changeId = (string) Str::uuid();
        Log::info('Salary template notification recipients selected.', [
            'salary_template_id' => $template->id, 'users' => $increases->count(),
            'app_deliveries' => $increases->sum(fn ($item) => $item['user']->deviceTokens->unique('app_type')->count()),
        ]);

        foreach ($increases as $item) {
            $user = $item['user'];
            $body = 'Your monthly earnings increased by ₹'.number_format($item['increase'], 2, '.', ',').'.';
            foreach ($user->deviceTokens->pluck('app_type')->unique() as $appType) {
                $context = ['salary_template_id' => $template->id, 'user_id' => $user->id,
                    'user_name' => $user->name, 'user_code' => $user->code, 'app_type' => $appType];
                try {
                    Log::info('Salary template notification sending.', $context);
                    $notification = AppNotification::create([
                        'user_id' => $user->id,
                        'type' => 'salary_template_change',
                        'title' => 'Salary Update',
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
