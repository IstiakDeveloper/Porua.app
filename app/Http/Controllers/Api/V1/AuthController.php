<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\MobilePortalResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $requestId = $request->header('X-Request-Id') ?: (string) Str::uuid();
        $request->attributes->set('request_id', $requestId);

        $validated = $request->validate([
            'login' => 'required|string|max:190',
            'password' => 'required|string|min:4',
            'device_name' => 'nullable|string|max:100',
            'role' => 'nullable|string|in:student,parent',
        ]);

        $login = trim($validated['login']);
        $throttleKey = 'mobile-login:'.strtolower($login).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return MobilePortalResolver::errorResponse(
                'TOO_MANY_ATTEMPTS',
                'Too many login attempts. Please try again later.',
                429,
                $request,
                ['retry_after_seconds' => $seconds]
            )->header('Retry-After', (string) $seconds);
        }

        $matches = User::query()
            ->where('username', $login)
            ->orWhere('email', $login)
            ->orWhere('phone', $login)
            ->orWhereHas('student', function ($q) use ($login) {
                $q->where('admission_number', $login)
                    ->orWhere('student_id', $login)
                    ->orWhere('phone', $login)
                    ->orWhere('father_phone', $login)
                    ->orWhere('mother_phone', $login)
                    ->orWhere('guardian_phone', $login)
                    ->orWhereHas('parent', function ($pq) use ($login) {
                        $pq->where('phone', $login)
                            ->orWhere('father_phone', $login)
                            ->orWhere('mother_phone', $login)
                            ->orWhere('guardian_phone', $login);
                    })
                    ->orWhereHas('parents', function ($pq) use ($login) {
                        $pq->where('phone', $login)
                            ->orWhere('father_phone', $login)
                            ->orWhere('mother_phone', $login)
                            ->orWhere('guardian_phone', $login);
                    });
            })
            ->get();

        // Resolve ambiguity safely if multiple users share a phone number
        $user = $matches->first(fn (User $candidate) => Hash::check($validated['password'], $candidate->password));

        if (! $user) {
            RateLimiter::hit($throttleKey, 60);

            return MobilePortalResolver::errorResponse(
                'INVALID_CREDENTIALS',
                'The provided credentials do not match our records.',
                422,
                $request
            );
        }

        if (! $user->isActive()) {
            return MobilePortalResolver::errorResponse(
                'ACCOUNT_INACTIVE',
                'Your account is inactive. Please contact school administration.',
                403,
                $request
            );
        }

        $permittedRoles = MobilePortalResolver::permittedRoles($user);
        if (empty($permittedRoles)) {
            return MobilePortalResolver::errorResponse(
                'PORTAL_NOT_PERMITTED',
                'This account does not have Student or Parent portal access.',
                403,
                $request
            );
        }

        $activeRole = $validated['role'] ?? $permittedRoles[0];
        if (! in_array($activeRole, $permittedRoles, true)) {
            return MobilePortalResolver::errorResponse(
                'ROLE_NOT_PERMITTED',
                'Selected role is not permitted for this account.',
                403,
                $request
            );
        }

        RateLimiter::clear($throttleKey);

        $ttlMinutes = config('mobile.token_expiration_minutes');
        $expiresAt = $ttlMinutes ? now()->addMinutes((int) $ttlMinutes) : null;
        $deviceName = $validated['device_name'] ?? 'porua-mobile';

        $token = $user->createToken($deviceName, ["role:{$activeRole}"], $expiresAt);

        $user->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->saveQuietly();

        return response()->json([
            'data' => [
                'token' => $token->plainTextToken,
                'token_type' => 'Bearer',
                'expires_at' => $expiresAt?->setTimezone(config('mobile.timezone', 'Asia/Dhaka'))->toIso8601String(),
                'active_role' => $activeRole,
                'permitted_roles' => $permittedRoles,
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'username' => $user->username,
                    'email' => $user->email,
                    'phone' => $user->phone,
                ],
            ],
            'meta' => [
                'freshness_at' => now(config('mobile.timezone', 'Asia/Dhaka'))->toIso8601String(),
                'request_id' => $requestId,
            ],
        ])->header('X-Request-Id', $requestId);
    }

    public function switchRole(Request $request): JsonResponse
    {
        $requestId = $request->attributes->get('request_id') ?: (string) Str::uuid();
        $user = $request->user();

        $validated = $request->validate([
            'role' => 'required|string|in:student,parent',
            'device_name' => 'nullable|string|max:100',
        ]);

        $permittedRoles = MobilePortalResolver::permittedRoles($user);
        if (! in_array($validated['role'], $permittedRoles, true)) {
            return MobilePortalResolver::errorResponse(
                'ROLE_NOT_PERMITTED',
                'Your account does not hold the requested role.',
                403,
                $request
            );
        }

        $currentToken = $user->currentAccessToken();
        $deviceName = $validated['device_name'] ?? ($currentToken?->name ?: 'porua-mobile');
        $currentToken?->delete();

        $ttlMinutes = config('mobile.token_expiration_minutes');
        $expiresAt = $ttlMinutes ? now()->addMinutes((int) $ttlMinutes) : null;
        $newToken = $user->createToken($deviceName, ["role:{$validated['role']}"], $expiresAt);

        return response()->json([
            'data' => [
                'token' => $newToken->plainTextToken,
                'token_type' => 'Bearer',
                'expires_at' => $expiresAt?->setTimezone(config('mobile.timezone', 'Asia/Dhaka'))->toIso8601String(),
                'active_role' => $validated['role'],
                'permitted_roles' => $permittedRoles,
            ],
            'meta' => [
                'freshness_at' => now(config('mobile.timezone', 'Asia/Dhaka'))->toIso8601String(),
                'request_id' => $requestId,
            ],
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        $role = $request->attributes->get('mobile_role');
        $requestId = $request->attributes->get('request_id');

        return response()->json([
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'email' => $user->email,
                'phone' => $user->phone,
                'active_role' => $role,
                'permitted_roles' => MobilePortalResolver::permittedRoles($user),
            ],
            'meta' => [
                'freshness_at' => now(config('mobile.timezone', 'Asia/Dhaka'))->toIso8601String(),
                'request_id' => $requestId,
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        $token = $user?->currentAccessToken();

        if ($user && $token && \Illuminate\Support\Facades\Schema::hasTable('mobile_device_tokens')) {
            \App\Models\MobileDeviceToken::query()
                ->where('user_id', $user->id)
                ->where('personal_access_token_id', $token->id)
                ->delete();
        }

        $token?->delete();

        return response()->json([
            'data' => ['revoked' => true],
            'meta' => [
                'freshness_at' => now(config('mobile.timezone', 'Asia/Dhaka'))->toIso8601String(),
                'request_id' => $request->attributes->get('request_id'),
            ],
        ]);
    }

    public function logoutAll(Request $request): JsonResponse
    {
        $user = $request->user();
        if (\Illuminate\Support\Facades\Schema::hasTable('mobile_device_tokens')) {
            \App\Models\MobileDeviceToken::query()->where('user_id', $user->id)->delete();
        }
        $user->tokens()->delete();
        $user->logoutAllDevices();

        return response()->json([
            'data' => ['revoked_all' => true],
            'meta' => [
                'freshness_at' => now(config('mobile.timezone', 'Asia/Dhaka'))->toIso8601String(),
                'request_id' => $request->attributes->get('request_id'),
            ],
        ]);
    }

    public function activate(Request $request): JsonResponse
    {
        $requestId = $request->header('X-Request-Id') ?: (string) Str::uuid();
        $request->attributes->set('request_id', $requestId);

        $validated = $request->validate([
            'login' => 'required|string|max:190',
            'activation_code' => 'required|string|min:6|max:128',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $login = trim($validated['login']);
        $user = User::query()
            ->where('username', $login)
            ->orWhere('email', $login)
            ->orWhere('phone', $login)
            ->first();

        if (! $user || ! $user->isActive()) {
            return MobilePortalResolver::errorResponse(
                'INVALID_ACTIVATION',
                'Invalid or expired activation proof.',
                422,
                $request
            );
        }

        $tokenHash = hash('sha256', $validated['activation_code']);
        $record = DB::table('mobile_activation_tokens')
            ->where('user_id', $user->id)
            ->where('token_hash', $tokenHash)
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->first();

        if (! $record) {
            return MobilePortalResolver::errorResponse(
                'INVALID_ACTIVATION',
                'Invalid or expired activation proof.',
                422,
                $request
            );
        }

        DB::transaction(function () use ($user, $validated, $record) {
            DB::table('mobile_activation_tokens')
                ->where('id', $record->id)
                ->update(['used_at' => now(), 'updated_at' => now()]);

            $user->forceFill([
                'password' => Hash::make($validated['password']),
            ])->save();

            $user->tokens()->delete();
        });

        return response()->json([
            'data' => ['activated' => true],
            'meta' => [
                'freshness_at' => now(config('mobile.timezone', 'Asia/Dhaka'))->toIso8601String(),
                'request_id' => $requestId,
            ],
        ])->header('X-Request-Id', $requestId);
    }

    public function recovery(Request $request): JsonResponse
    {
        $requestId = $request->header('X-Request-Id') ?: (string) Str::uuid();
        $request->attributes->set('request_id', $requestId);

        $validated = $request->validate([
            'login' => 'required|string|max:190',
        ]);

        $login = trim($validated['login']);
        $throttleKey = 'mobile-recovery:'.strtolower($login).'|'.$request->ip();

        if (! RateLimiter::tooManyAttempts($throttleKey, 5)) {
            RateLimiter::hit($throttleKey, 300);

            $user = User::query()
                ->where('email', $login)
                ->orWhere('username', $login)
                ->orWhere('phone', $login)
                ->first();

            if ($user && $user->isActive() && ! empty($user->email) && ! str_ends_with($user->email, '@parent.local')) {
                try {
                    Password::sendResetLink(['email' => $user->email]);
                } catch (\Throwable) {
                    // Uniform acknowledgment prevents account enumeration
                }
            }
        }

        return response()->json([
            'data' => [
                'accepted' => true,
                'message' => 'If an eligible account with a verified email exists, recovery instructions have been sent. Otherwise, please contact your school office for assistance.',
            ],
            'meta' => [
                'freshness_at' => now(config('mobile.timezone', 'Asia/Dhaka'))->toIso8601String(),
                'request_id' => $requestId,
            ],
        ])->header('X-Request-Id', $requestId);
    }

    public function reset(Request $request): JsonResponse
    {
        $requestId = $request->header('X-Request-Id') ?: (string) Str::uuid();
        $request->attributes->set('request_id', $requestId);

        $validated = $request->validate([
            'email' => 'required|email',
            'token' => 'required|string',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) {
                $user->forceFill([
                    'password' => Hash::make($password),
                ])->save();

                $user->tokens()->delete();
                $user->logoutAllDevices();
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            return MobilePortalResolver::errorResponse(
                'INVALID_RESET_TOKEN',
                __($status),
                422,
                $request
            );
        }

        return response()->json([
            'data' => ['reset' => true],
            'meta' => [
                'freshness_at' => now(config('mobile.timezone', 'Asia/Dhaka'))->toIso8601String(),
                'request_id' => $requestId,
            ],
        ])->header('X-Request-Id', $requestId);
    }
}
