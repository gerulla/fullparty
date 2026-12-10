<?php

namespace App\Http\Controllers;

use App\Models\Group;
use App\Services\GroupApi\MemberIntegrationSharing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class GroupIntegrationConsentController extends Controller
{
    public function index(Request $request, Group $group, MemberIntegrationSharing $sharing): JsonResponse|Response
    {
        $choices = $sharing->choices($group, $request->user());

        return $request->wantsJson()
            ? response()->json(['choices' => $choices])->header('Cache-Control', 'private, no-store')
            : Inertia::render('Dashboard/Groups/Settings/Sharing', ['group' => $group->only(['name', 'slug']), 'choices' => $choices]);
    }

    public function update(Request $request, Group $group, int $integration, MemberIntegrationSharing $sharing): JsonResponse
    {
        $request->validate(['granted' => ['required', 'boolean']]);
        $sharing->decide($group, $request->user(), $integration, $request->boolean('granted'));

        return response()->json(['next' => $sharing->next($request->user())])->header('Cache-Control', 'private, no-store');
    }
}
