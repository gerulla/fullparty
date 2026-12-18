<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Group;
use App\Services\Groups\ExternalRunRoster;
use App\Services\Runs\RunAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ExternalRunController extends Controller
{
    public function __construct(private readonly RunAccessService $access) {}

    public function roster(Request $request, Group $group, Activity $activity, ExternalRunRoster $rosters): JsonResponse
    {
        $this->authorize('manageDashboard', [$activity, $group]);
        abort_unless($activity->isExternal(), 404);
        $fields = $request->validate([
            'url' => ['nullable', 'url:http,https', 'max:2048'],
            'message' => ['nullable', 'string', 'max:5000'],
            'image' => ['nullable', 'image', 'mimes:jpeg,png,webp', 'max:8192'],
            'remove_image' => ['sometimes', 'boolean'],
            'publish' => ['required', 'boolean'],
        ]);
        $rosters->save($activity, $request->user(), $fields, $request->boolean('publish'));

        return response()->json(['saved' => true]);
    }

    public function image(Request $request, Group $group, Activity $activity): StreamedResponse
    {
        abort_unless($activity->isExternal() && $activity->external_roster_image_path
            && $this->access->canView($group, $activity, $request->user()?->id), 404);

        $disk = Storage::disk('local');
        abort_unless($disk->exists($activity->external_roster_image_path), 404);

        return $disk->response($activity->external_roster_image_path, null, [
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function signIn(Request $request, Group $group, Activity $activity): RedirectResponse
    {
        abort_unless($activity->isExternal() && $this->access->canView($group, $activity, $request->user()?->id), 404);
        $overview = route('groups.activities.overview', [$group, $activity]);
        if ($request->user()) {
            return redirect()->to($overview);
        }
        $request->session()->put('url.intended', $overview);

        return redirect()->route('login');
    }

    public function follow(Request $request, Group $group, Activity $activity): JsonResponse
    {
        $user = $request->user();
        abort_unless($user && $activity->isExternal() && $this->access->canView($group, $activity, $user->id), 404);
        $following = $request->isMethod('put');
        if ($following) {
            DB::table('activity_followers')->insertOrIgnore(['activity_id' => $activity->id, 'user_id' => $user->id]);
        } else {
            $activity->followers()->detach($user->id);
        }

        return response()->json(['following' => $following]);
    }
}
