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

    public function completeMedasTour(Request $request): Response
    {
        $user = $request->user();
        if ($user->medas_tour_pending) {
            $user->forceFill(['medas_tour_pending' => false])->save();
        }

        return response()->noContent();
    }
}
