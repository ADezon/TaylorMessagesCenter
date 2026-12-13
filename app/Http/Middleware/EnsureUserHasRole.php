<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasRole
{
    /**
     * @param  array<string>  ...$roles
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user) {
            abort(401);
        }

        $userRole = $user->role instanceof UserRole
            ? $user->role
            : UserRole::tryFrom($user->role);

        if (! $userRole instanceof UserRole) {
            abort(403, 'Invalid user role.');
        }

        foreach ($roles as $role) {
            if ($userRole->isAtLeast(UserRole::from($role))) {
                return $next($request);
            }
        }

        abort(403, 'You do not have the required role to access this resource.');
    }
}
