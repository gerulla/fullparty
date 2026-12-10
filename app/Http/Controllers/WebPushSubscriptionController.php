<?php

namespace App\Http\Controllers;

use App\Http\Requests\WebPushSubscriptionRequest;
use App\Jobs\SendWebPushPreview;
use App\Models\WebPushSubscription;
use App\Services\Notifications\WebPushDispatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WebPushSubscriptionController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $device = $request->cookie(WebPushSubscription::COOKIE);

        return response()->json([
            'public_key' => WebPushDispatcher::configured() ? config('services.web_push.public_key') : null,
            'endpoint' => $device ? WebPushSubscription::where('user_id', $request->user()->id)
                ->whereKey($device)->first()?->subscription['endpoint'] : null,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(WebPushSubscriptionRequest $request): JsonResponse
    {
        abort_unless(WebPushDispatcher::configured(), 503);
        $device = $request->cookie(WebPushSubscription::COOKIE);
        $userId = $request->user()->id;
        $subscription = $request->validated();
        $record = DB::transaction(function () use ($userId, $device, $subscription) {
            $record = WebPushSubscription::firstOrCreate(['endpoint_hash' => hash('sha256', $subscription['endpoint'])], [
                'user_id' => $userId, 'subscription' => $subscription, 'locale' => app()->getLocale(),
            ]);
            abort_unless($record->user_id == $userId && hash_equals($record->subscription['keys']['auth'], $subscription['keys']['auth']), 409);
            $record->update(['locale' => app()->getLocale()]);
            if ($device && $device != $record->id) {
                WebPushSubscription::whereKey($device)->delete();
            }

            return $record;
        });

        return response()->json(['enabled' => true])->withCookie(cookie()->forever(WebPushSubscription::COOKIE, (string) $record->id));
    }

    public function preview(Request $request): JsonResponse
    {
        abort_unless(WebPushDispatcher::configured(), 503);
        $device = WebPushSubscription::where('user_id', $request->user()->id)
            ->findOrFail($request->cookie(WebPushSubscription::COOKIE));
        SendWebPushPreview::dispatch($device->id, $request->user()->id);

        return response()->json(['queued' => true], 202);
    }

    public function destroy(Request $request): JsonResponse
    {
        WebPushSubscription::where('user_id', $request->user()->id)->whereKey($request->cookie(WebPushSubscription::COOKIE))->delete();

        return response()->json(['enabled' => false])->withoutCookie(WebPushSubscription::COOKIE);
    }
}
