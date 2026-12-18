<?php

namespace App\Http\Middleware;

use App\Models\Group;
use App\Services\Auth\GuestAccountSession;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureGroupDashboardAccess
{
    public function __construct(private readonly GuestAccountSession $guests) {}

    public function handle(Request $request, Closure $next): Response|RedirectResponse
    {
        /** @var Group|null $group */
        $group = $request->route('group');

        if (! $group instanceof Group) {
            abort(404);
        }

        if ($this->guests->current($request)) {
            return redirect()->guest(route('login'));
        }

        if ($group->hasMember($request->user()?->id)) {
            return $next($request);
        }

        if ($request->routeIs([
            'groups.dashboard',
            'groups.dashboard.activities.index',
        ])) {
            if ($group->allowsPublicDashboardAccess()) {
                return $next($request);
            }

            abort(404);
        }

        if ($group->is_visible && $request->isMethodSafe()) {
            return redirect()->route('groups.index');
        }

        abort(404);
    }
}
