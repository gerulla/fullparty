<?php

namespace App\Http\Controllers;

use App\Http\Requests\NotificationHistoryRequest;
use App\Models\SystemNotificationBroadcast;
use App\Models\UserNotification;
use App\Services\Notifications\NotificationActionUrlService;
use App\Services\Notifications\NotificationInboxService;
use App\Services\Notifications\NotificationRealtimeService;
use App\Support\Integrations\MemberApi;
use App\Support\Notifications\NotificationCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AccountNotificationController extends Controller
{
    private const PAGE_SIZE = 50;

    public function __construct(
        private readonly NotificationInboxService $notificationInboxService,
        private readonly NotificationRealtimeService $notificationRealtimeService,
        private readonly NotificationActionUrlService $notificationActionUrlService,
    ) {}

    public function index(NotificationHistoryRequest $request): Response
    {
        $pageData = $this->notificationInboxService->paginate(
            $request->user(),
            page: (int) $request->integer('page', 1),
            perPage: self::PAGE_SIZE,
            filters: $request->filters(),
        );

        return Inertia::render('Dashboard/Account/Notifications', [
            'notificationsPage' => $pageData,
            'filters' => $request->filters(),
            'categories' => NotificationCategory::VALUES,
            'unreadCount' => $this->notificationInboxService->unreadCount($request->user()),
        ]);
    }

    public function feed(NotificationHistoryRequest $request): JsonResponse
    {
        $pageData = $this->notificationInboxService->paginate(
            $request->user(),
            page: (int) $request->integer('page', 1),
            perPage: self::PAGE_SIZE,
            filters: $request->filters(),
        );

        return response()->json($pageData);
    }

    public function summary(Request $request): JsonResponse
    {
        return response()->json([
            'unread_count' => $this->notificationInboxService->unreadCount($request->user()),
            'latest' => $this->notificationInboxService->latest($request->user(), 5),
        ]);
    }

    public function readAll(Request $request): RedirectResponse|JsonResponse
    {
        $updated = $this->notificationInboxService->markAllRead($request->user());

        if ($updated > 0) {
            $this->notificationRealtimeService->broadcastUserInboxUpdated($request->user());
        }

        return MemberApi::active($request) ? MemberApi::success() : back();
    }

    public function open(Request $request, UserNotification $notification): RedirectResponse|JsonResponse
    {
        $this->markNotificationRead($request, $notification);

        $notification->loadMissing('notificationEvent');

        if (MemberApi::active($request)) {
            return MemberApi::success(['action_url' => $notification->notificationEvent?->action_url]);
        }

        return redirect()->to($this->notificationActionUrlService->forRequest(
            $request,
            $notification->notificationEvent?->action_url,
        ));
    }

    public function openBroadcast(Request $request, SystemNotificationBroadcast $broadcast): RedirectResponse|JsonResponse
    {
        $this->markBroadcastRead($request, $broadcast);

        if (MemberApi::active($request)) {
            return MemberApi::success(['action_url' => $this->notificationInboxService->broadcastActionUrl($broadcast)]);
        }

        return redirect()->to(
            $this->notificationActionUrlService->forRequest(
                $request,
                $this->notificationInboxService->broadcastActionUrl($broadcast),
            )
        );
    }

    public function read(Request $request, UserNotification $notification): RedirectResponse
    {
        $this->markNotificationRead($request, $notification);

        return back();
    }

    public function readBroadcast(Request $request, SystemNotificationBroadcast $broadcast): RedirectResponse
    {
        $this->markBroadcastRead($request, $broadcast);

        return back();
    }

    private function markNotificationRead(Request $request, UserNotification $notification): void
    {
        abort_unless($notification->user_id === $request->user()->id, 404);

        if ($notification->read_at === null) {
            $notification->markAsRead();
            $this->notificationRealtimeService->broadcastUserInboxUpdated($request->user());
        }
    }

    private function markBroadcastRead(Request $request, SystemNotificationBroadcast $broadcast): void
    {
        if ($this->notificationInboxService->markBroadcastAsRead($request->user(), $broadcast)) {
            $this->notificationRealtimeService->broadcastUserInboxUpdated($request->user());
        }
    }
}
