<?php

namespace App\Http\Controllers;

use App\Models\SiteEvent;
use App\Services\SiteEvents\SiteEventOptions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SiteEventController extends Controller
{
    public function __construct(private readonly SiteEventOptions $options) {}

    public function show(SiteEvent $siteEvent): Response
    {
        $page = $this->options->pages()[$siteEvent->page_key] ?? null;
        abort_unless($siteEvent->published_at && $page, 404);

        $text = $siteEvent->translations[app()->getLocale()] ?? [];
        $fallback = $siteEvent->translations['en'];

        return Inertia::render($page, [
            'event' => [
                'slug' => $siteEvent->slug,
                'title' => $text['title'] ?? $fallback['title'],
                'description' => $text['description'] ?? $fallback['description'] ?? null,
                'starts_at' => $siteEvent->starts_at->toIso8601String(),
                'ends_at' => $siteEvent->ends_at->toIso8601String(),
                'images' => $siteEvent->imageUrls(),
                'tracking_sets' => collect($siteEvent->tracking_sets)->keyBy('key'),
                ...$siteEvent->only('group_mode', 'public_only', 'allow_external', 'require_tag', 'activity_type_ids'),
            ],
        ]);
    }

    public function image(Request $request, SiteEvent $siteEvent, string $key): StreamedResponse
    {
        abort_unless($request->user()?->is_admin || ($siteEvent->published_at && isset($this->options->pages()[$siteEvent->page_key])), 404);
        $path = $siteEvent->images[$key] ?? null;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, headers: [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
