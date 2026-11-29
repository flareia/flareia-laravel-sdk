<?php

namespace FlareIA\Sdk\Laravel\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;

class AuthMethodDetector
{
    public function detect(
        ?Request $request,
        ?string $guard,
        ?Authenticatable $user,
        string $eventType,
    ): ?string {
        if ($request !== null) {
            $path = strtolower($request->path());
            $routeName = strtolower((string) ($request->route()?->getName() ?? ''));

            if (
                str_contains($path, 'oauth')
                || str_contains($path, 'callback')
                || str_contains($routeName, 'socialite')
                || str_contains($routeName, 'sso')
            ) {
                return 'sso';
            }

            if ($request->bearerToken() !== null || $guard === 'sanctum') {
                return 'token';
            }
        }

        if ($guard === 'api' && $user !== null) {
            return 'token';
        }

        if (str_starts_with($eventType, 'auth.')) {
            return 'password';
        }

        return null;
    }
}