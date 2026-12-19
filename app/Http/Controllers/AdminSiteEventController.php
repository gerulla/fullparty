<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveSiteEventRequest;
use App\Models\Group;
use App\Models\SiteEvent;
use App\Services\SiteEvents\SiteEventOptions;
use App\Services\SiteEvents\SiteEventService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AdminSiteEventController extends Controller
{
    public function __construct(
        private readonly SiteEventOptions $options,
        private readonly SiteEventService $events,
    ) {}

    public function index(): Response
    {
        $pages = $this->options->pages();

        return Inertia::render('Admin/Events/Index', [
            'events' => SiteEvent::latest('updated_at')->latest('id')->paginate(20)
                ->through(fn (SiteEvent $event) => [
                    'id' => $event->id,
                    'slug' => $event->slug,
                    'title' => $event->translations[app()->getLocale()]['title'] ?? $event->translations['en']['title'],
                    'starts_at' => $event->starts_at?->toIso8601String(),
                    'ends_at' => $event->ends_at?->toIso8601String(),
                    'published' => $event->published_at !== null,
                    'page_ready' => isset($pages[$event->page_key]),
                ]),
        ]);
    }

    public function editor(?SiteEvent $siteEvent = null): Response
    {
        return Inertia::render('Admin/Events/Edit', [
            'event' => $siteEvent ? [
                ...$siteEvent->except(['images', 'created_at', 'updated_at']),
                'starts_at' => $siteEvent->starts_at?->format('Y-m-d\\TH:i'),
                'ends_at' => $siteEvent->ends_at?->format('Y-m-d\\TH:i'),
                'images' => $siteEvent->imageUrls(),
            ] : null,
            'selectedGroups' => $siteEvent ? Group::whereKey($siteEvent->group_ids)->get(['id', 'slug', 'name']) : [],
            'activities' => array_values($this->options->activities()),
            'pages' => array_keys($this->options->pages()),
            'stats' => SiteEventOptions::STATS,
            'imageKeys' => SiteEvent::IMAGE_KEYS,
            'groupModes' => SiteEvent::GROUP_MODES,
        ]);
    }

    public function groups(Request $request): JsonResponse
    {
        $search = $request->validate(['q' => ['required', 'string', 'min:2', 'max:100']])['q'];

        return response()->json(Group::query()->whereLike('name', "%$search%")->orWhereLike('slug', "%$search%")
            ->orderBy('name')->limit(20)->get(['id', 'slug', 'name']));
    }

    public function store(SaveSiteEventRequest $request): RedirectResponse
    {
        $event = $this->events->save($request->user(), $request->validated());

        return to_route('admin.events.edit', $event);
    }

    public function update(SaveSiteEventRequest $request, SiteEvent $siteEvent): RedirectResponse
    {
        $this->events->save($request->user(), $request->validated(), $siteEvent);

        return back();
    }

    public function transition(Request $request, SiteEvent $siteEvent, string $action): RedirectResponse
    {
        $data = $request->validate(['revision' => ['required', 'integer', 'min:1']]);
        $this->events->transition($request->user(), $siteEvent, (int) $data['revision'], $action);

        return $action === 'delete' ? to_route('admin.events.index') : back();
    }
}
