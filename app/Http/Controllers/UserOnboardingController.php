<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateOnboardingRequest;
use App\Services\Users\UserOnboarding;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class UserOnboardingController extends Controller
{
    public function update(UpdateOnboardingRequest $request, UserOnboarding $onboarding): JsonResponse
    {
        $state = $onboarding->move($request->user(), $request->validated());

        return response()->json(['onboarding' => $state->toSharedPayload()]);
    }

    public function complete(Request $request, UserOnboarding $onboarding): JsonResponse
    {
        return response()->json(['onboarding' => $onboarding->complete($request->user())->toSharedPayload()]);
    }

    public function completeMedasSetup(Request $request, UserOnboarding $onboarding): Response
    {
        $onboarding->completeMedasSetup($request->user());

        return response()->noContent();
    }
}
