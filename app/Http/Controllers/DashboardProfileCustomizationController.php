<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateDashboardProfileCustomizationRequest;
use App\Services\Users\UserProfileCustomization;
use App\Support\Integrations\MemberApi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

class DashboardProfileCustomizationController extends Controller
{
    public function update(UpdateDashboardProfileCustomizationRequest $request, UserProfileCustomization $customization): RedirectResponse|JsonResponse
    {
        $customization->save(
            $request->user(),
            $request->file('profile_picture'),
            $request->validated(),
            $request->boolean('reset_background_image') ? null : $request->file('background_image'),
        );

        return MemberApi::saved('dashboard_profile_updated');
    }
}
