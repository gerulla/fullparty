<?php

namespace App\Http\Controllers;

use App\Models\ActivityApplication;
use App\Services\Groups\ActivityApplicationWithdrawalService;
use App\Services\Users\AccountApplicationFeed;
use App\Support\Integrations\MemberApi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AccountApplicationController extends Controller
{
    public function __construct(private readonly ActivityApplicationWithdrawalService $applicationWithdrawalService) {}

    public function index(Request $request, AccountApplicationFeed $feed): Response
    {
        return Inertia::render('Dashboard/Account/MyApplications', [
            'applications' => $feed->page($request->user()),
        ]);
    }

    public function feed(Request $request, AccountApplicationFeed $feed): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:200'],
            'before_time' => ['required_with:before_id', 'date'],
            'before_id' => ['required_with:before_time', 'integer', 'min:1'],
        ]);

        return response()->json($feed->page($request->user(), $filters));
    }

    public function destroy(Request $request, ActivityApplication $application): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        $application->loadMissing(['activity.group', 'selectedCharacter', 'user']);

        if ((int) $application->user_id !== (int) $user->id) {
            abort(404);
        }

        if (! $this->applicationWithdrawalService->applicationCanBeWithdrawn($application->activity, $application)) {
            throw ValidationException::withMessages([
                'application' => __('errors.this_application_cannot_be_withdrawn'),
            ]);
        }

        $this->applicationWithdrawalService->withdraw($application, $user);

        return MemberApi::active($request) ? MemberApi::success() : redirect()->route('account.applications');
    }
}
