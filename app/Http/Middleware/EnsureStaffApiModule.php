<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsureStaffApiModule
{
    public function handle(Request $request, Closure $next, string $module)
    {
        $user = $request->user();
        abort_unless($user?->hasRole('Staff')
            && $user->currentAccessToken()?->can('type:staff')
            && $user->is_active
            && $user->staff_api_enabled
            && $user->staff_api_module === $module, 403);

        return $next($request);
    }
}
