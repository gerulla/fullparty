<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;

final class VerifyEmailIfAuthenticated extends EnsureEmailIsVerified
{
    public function handle($request, Closure $next, $redirectToRoute = null)
    {
        return $request->user()
            ? parent::handle($request, $next, $redirectToRoute)
            : $next($request);
    }
}
