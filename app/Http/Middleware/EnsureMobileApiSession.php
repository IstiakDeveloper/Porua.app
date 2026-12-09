<?php

namespace App\Http\Middleware;

use App\Support\MobilePortalResolver;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class EnsureMobileApiSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $requestId = $request->header('X-Request-Id') ?: (string) Str::uuid();
        $request->attributes->set('request_id', $requestId);

        $user = $request->user();

        if (! $user) {
            return MobilePortalResolver::errorResponse(
                'UNAUTHENTICATED',
                'Authentication is required.',
                401,
                $request
            );
        }

        if (! $user->isActive()) {
            $user->currentAccessToken()?->delete();

            return MobilePortalResolver::errorResponse(
                'ACCOUNT_INACTIVE',
                'Your account is inactive. Please contact school administration.',
                403,
                $request
            );
        }

        $token = $user->currentAccessToken();
        $abilities = $token?->abilities ?? [];

        $role = null;
        if (in_array('role:parent', $abilities, true)) {
            $role = 'parent';
        } elseif (in_array('role:student', $abilities, true)) {
            $role = 'student';
        } else {
            $permitted = MobilePortalResolver::permittedRoles($user);
            $role = $permitted[0] ?? null;
        }

        if (! $role || ! in_array($role, MobilePortalResolver::permittedRoles($user), true)) {
            return MobilePortalResolver::errorResponse(
                'ROLE_NOT_PERMITTED',
                'Your account does not have permission for this portal role.',
                403,
                $request
            );
        }

        $request->attributes->set('mobile_role', $role);

        $response = $next($request);
        $response->headers->set('X-Request-Id', $requestId);

        return $response;
    }
}
