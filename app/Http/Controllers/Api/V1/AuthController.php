<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\LoginRequest;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;
use App\Models\UserDeviceToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    private const USER_RELATIONS = [
        'roles',
        'driverProfile.depot',
        'controllerProfile.depot',
        'supervisorProfile.depot',
        'staffProfile.depot',
        'driverDocuments.documentType',
        'controllerDocuments.documentType',
        'supervisorDocuments.documentType',
    ];

    private const ALLOWED_ROLES = [
        'driver' => 'Driver',
        'controller' => 'Controller',
        'supervisor' => 'Supervisor',
        'staff' => 'Staff',
    ];

    private const MAX_FAILED_LOGIN_ATTEMPTS = 3;

    public function login(LoginRequest $request): JsonResponse
    {
        $data = $request->validated();
        $type = $data['type'];

        $user = User::query()
            ->role(self::ALLOWED_ROLES[$type])
            ->where('code', $data['phone'])
            ->with(self::USER_RELATIONS)
            ->first();

        if (! $user) {
            throw ValidationException::withMessages([
                'phone' => ['The provided credentials are incorrect.'],
            ]);
        }

        if ($type === 'staff' && (! $user->is_active || ! $user->staff_api_enabled)) {
            throw ValidationException::withMessages([
                'phone' => ['This staff account is not enabled for API login.'],
            ]);
        }

        $storedPasscode = $type === 'staff' ? $user->staff_api_passcode : $user->password;

        if (! $storedPasscode || ! Hash::check($data['passcode'], $storedPasscode)) {
            $failedAttempts = (int) $user->failed_login_attempts + 1;

            $user->forceFill([
                'failed_login_attempts' => min($failedAttempts, self::MAX_FAILED_LOGIN_ATTEMPTS),
                'is_active' => $failedAttempts >= self::MAX_FAILED_LOGIN_ATTEMPTS && $type !== 'staff' ? false : $user->is_active,
                'staff_api_enabled' => $failedAttempts >= self::MAX_FAILED_LOGIN_ATTEMPTS && $type === 'staff' ? false : $user->staff_api_enabled,
            ])->save();

            if ($failedAttempts >= self::MAX_FAILED_LOGIN_ATTEMPTS) {
                if ($type === 'staff') {
                    $user->tokens()->whereJsonContains('abilities', 'type:staff')->delete();
                }
                throw ValidationException::withMessages([
                    'passcode' => ['3 attempts already done with wrong passcode, so your account has been blocked.'],
                ]);
            }

            throw ValidationException::withMessages([
                'passcode' => ['The provided credentials are incorrect.'],
            ]);
        }

        if (! $user->is_active) {
            throw ValidationException::withMessages([
                'phone' => ['This user account is inactive.'],
            ]);
        }

        if ($user->failed_login_attempts > 0) {
            $user->forceFill(['failed_login_attempts' => 0])->save();
        }

        if (! $user->hasRole(self::ALLOWED_ROLES[$type])) {
            throw ValidationException::withMessages([
                'type' => ['The selected user type is not valid for this user.'],
            ]);
        }

        $user->setAttribute('api_user_type', $type);

        $accessToken = $user->createToken(
            $data['device_name'] ?? ucfirst($type) . ' App',
            ['type:' . $type]
        );

        if (! empty($data['fcm_token'])) {
            $this->storeDeviceToken(
                $user,
                $data['fcm_token'],
                $data['platform'] ?? null,
                $this->appTypeForUserType($type),
                $accessToken->accessToken->getKey()
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Login successful.',
            'data' => [
                'token_type' => 'Bearer',
                'access_token' => $accessToken->plainTextToken,
                'user' => new UserResource($user),
            ],
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load(self::USER_RELATIONS);
        $user->setAttribute('api_user_type', $this->userTypeFor($user));

        return response()->json([
            'success' => true,
            'message' => 'Authenticated user fetched successfully.',
            'data' => [
                'user' => new UserResource($user),
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $accessToken = $request->user()->currentAccessToken();
        $appType = $this->appTypeForRequest($request);
        if ($accessToken) {
            $request->user()->deviceTokens()
                ->where('app_type', $appType)
                ->where('personal_access_token_id', $accessToken->getKey())
                ->delete();
        }

        if ($request->filled('fcm_token')) {
            $request->user()->deviceTokens()
                ->where('app_type', $appType)
                ->where('token_hash', hash('sha256', (string) $request->input('fcm_token')))
                ->delete();
        }

        $accessToken?->delete();

        return response()->json([
            'success' => true,
            'message' => 'Logout successful.',
        ]);
    }

    public function updateDeviceToken(Request $request): JsonResponse
    {
        $data = $request->validate([
            'fcm_token' => ['required', 'string', 'max:4096'],
            'platform' => ['nullable', 'string', 'in:android,ios,web'],
        ]);

        $this->storeDeviceToken(
            $request->user(),
            $data['fcm_token'],
            $data['platform'] ?? null,
            $this->appTypeForRequest($request),
            $request->user()->currentAccessToken()?->getKey()
        );

        return response()->json(['success' => true, 'message' => 'Device token saved successfully.']);
    }

    private function storeDeviceToken(User $user, string $token, ?string $platform, string $appType, ?int $accessTokenId): void
    {
        UserDeviceToken::updateOrCreate(
            ['token_hash' => hash('sha256', $token)],
            [
                'user_id' => $user->id,
                'token' => $token,
                'platform' => $platform,
                'app_type' => $appType,
                'last_used_at' => now(),
                'personal_access_token_id' => $accessTokenId,
            ]
        );
    }

    private function appTypeForRequest(Request $request): string
    {
        $accessToken = $request->user()->currentAccessToken();
        if ($accessToken?->can('type:driver')) {
            return 'driver';
        }
        foreach (['type:supervisor', 'type:controller', 'type:staff'] as $ability) {
            if ($accessToken?->can($ability)) return 'operations';
        }

        return $request->user()->hasRole('Driver') ? 'driver' : 'operations';
    }

    private function appTypeForUserType(string $type): string
    {
        return $type === 'driver' ? 'driver' : 'operations';
    }

    private function userTypeFor(User $user): ?string
    {
        foreach (self::ALLOWED_ROLES as $type => $role) {
            if ($user->hasRole($role)) {
                return $type;
            }
        }

        return null;
    }
}
