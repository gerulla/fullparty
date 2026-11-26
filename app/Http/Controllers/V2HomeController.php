<?php

namespace App\Http\Controllers;

use App\Services\Auth\GuestAccountSession;
use App\Services\Dashboard\V2HomeDataService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class V2HomeController extends Controller
{
    public function __construct(private readonly V2HomeDataService $data) {}

    public function __invoke(Request $request, GuestAccountSession $guests): Response|RedirectResponse
    {
        if (! $request->user()) {
            $guest = $guests->current($request);
            if (! $guest) {
                return redirect()->guest(route('login'));
            }

            return Inertia::render('V2/Home', [
                'guestUpcoming' => fn () => $this->data->guestApplicationPage($guest, history: false),
                'guestHistory' => fn () => $this->data->guestApplicationPage($guest, history: true),
                'upcomingRuns' => Inertia::defer(fn () => $this->data->guestUpcomingRuns($guest), 'v2-upcoming-runs'),
                'groups' => [],
                'hostedRuns' => [],
                'groupRuns' => [],
            ]);
        }

        return Inertia::render('V2/Home', [
            'user' => Inertia::defer(fn () => $this->data->user($request->user()), 'v2-user'),
            'applications' => Inertia::defer(fn () => $this->data->applications($request->user()), 'v2-applications'),
            'applicationHistory' => Inertia::defer(fn () => $this->data->applicationHistory($request->user()), 'v2-application-history'),
            'groups' => Inertia::defer(fn () => $this->data->groups($request->user()), 'v2-groups'),
            'upcomingRuns' => Inertia::defer(fn () => $this->data->upcomingRuns($request->user()), 'v2-upcoming-runs'),
            'hostedRuns' => Inertia::defer(fn () => $this->data->hostedRuns($request->user()), 'v2-hosted-runs'),
            'groupRuns' => Inertia::defer(fn () => $this->data->groupRuns($request->user()), 'v2-group-runs'),
        ]);
    }
}
