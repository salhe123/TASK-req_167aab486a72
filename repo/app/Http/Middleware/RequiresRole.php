<?php

namespace App\Http\Middleware;

use App\Exceptions\DomainException;
use Closure;
use Illuminate\Http\Request;

class RequiresRole
{
    public function handle(Request $request, Closure $next, string ...$roles): mixed
    {
        $user = $request->user();

        if (! $user) {
            return redirect()->guest(route('login'));
        }

        if (! $user->roles()->whereIn('name', $roles)->exists()) {
            abort(403, 'Insufficient role to access this page.');
        }

        return $next($request);
    }
}
