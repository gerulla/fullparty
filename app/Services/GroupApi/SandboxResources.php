<?php

namespace App\Services\GroupApi;

use App\Models\GroupIntegration;
use Illuminate\Pagination\LengthAwarePaginator;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class SandboxResources
{
    private const MAP_ID = '8e3cc198-2d13-4025-9aef-3a2f42d41624';

    private const GUIDES = [
        1 => ['uuid' => '98b32e91-e640-416e-ade9-d5941c391e4d', 'title' => 'Tower meeting point',
            'access_level' => 'everyone', 'text' => 'Meet at the south entrance fifteen minutes before the run.', 'command' => 'meet'],
        2 => ['uuid' => '51f7b348-14b4-4a80-8c76-4208e6e5c25b', 'title' => 'Party lead briefing',
            'access_level' => 'moderator', 'text' => 'Confirm each party has a lead before sending the briefing.', 'command' => 'briefing'],
        3 => ['uuid' => '5de16a32-7e56-4f21-a028-2cbe171717bb', 'title' => 'Host handover',
            'access_level' => 'admin', 'text' => 'Review the next host rotation at the officer meeting.', 'command' => null],
    ];

    private function summary(int $id, array $guide): array
    {
        return [
            'id' => $id, 'uuid' => $guide['uuid'], 'title' => $guide['title'], 'description' => $guide['text'],
            'access_level' => $guide['access_level'], 'published_at' => '2025-01-01T10:00:00+00:00',
        ];
    }

    public function listing(GroupIntegration $integration, int $page, int $size): LengthAwarePaginator
    {
        $rows = collect(self::GUIDES)->map(fn ($guide, $id) => $this->summary($id, $guide));

        return new LengthAwarePaginator($rows->forPage($page, $size)->values(), $rows->count(), $size, $page);
    }

    private function mapAsset(): array
    {
        return ['id' => self::MAP_ID, 'filename' => self::MAP_ID.'.jpg', 'mime_type' => 'image/jpeg',
            'url' => route('api.group.resources.assets.show', ['resource' => 1, 'image' => self::MAP_ID])];
    }

    public function detail(GroupIntegration $integration, int $id): array
    {
        $guide = self::GUIDES[$id] ?? null;
        abort_unless($guide, 404);
        $content = [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $guide['text']]]]];
        if ($id === 1) {
            $content[] = ['type' => 'image', 'attrs' => ['src' => '/resource-assets/'.self::MAP_ID, 'alt' => 'Meeting point map']];
        }

        return $this->summary($id, $guide) + [
            'body' => ['type' => 'doc', 'content' => $content], 'body_text' => $guide['text'],
            'tags' => ['preparation'], 'public_url' => null,
            'commands' => $guide['command'] ? [$guide['command']] : [], 'assets' => $id === 1 ? [$this->mapAsset()] : [],
        ];
    }

    public function commands(GroupIntegration $integration, int $page, int $size): LengthAwarePaginator
    {
        $rows = collect(self::GUIDES)->whereNotNull('command')->sortBy('command')->map(fn ($guide, $id) => [
            'command_name' => $guide['command'], 'resource_id' => $id, 'access_level' => $guide['access_level'], 'title' => $guide['title'],
        ]);

        return new LengthAwarePaginator($rows->forPage($page, $size)->values(), $rows->count(), $size, $page);
    }

    public function command(GroupIntegration $integration, string $name): array
    {
        $resourceId = collect(self::GUIDES)->search(fn ($guide) => $guide['command'] === $name);
        abort_if($resourceId === false, 404);
        $resource = $this->detail($integration, $resourceId);
        $embed = ['title' => $resource['title'], 'description' => $resource['body_text'], 'timestamp' => $resource['published_at'],
            'author' => ['name' => $resource['title']], 'footer' => ['text' => 'FullParty']];
        if ($resource['assets']) {
            $embed['image'] = ['url' => 'attachment://'.$resource['assets'][0]['filename']];
        }

        return ['command_name' => $name, 'resource_id' => $resourceId, 'access_level' => $resource['access_level'],
            'embed' => $embed, 'assets' => $resource['assets'], 'components' => []];
    }

    public function asset(GroupIntegration $integration, int $id, string $image): BinaryFileResponse
    {
        abort_unless($id === 1 && $image === self::MAP_ID, 404);

        return response()->file(public_path('resource-sample-planning-map.jpg'), [
            'Content-Type' => 'image/jpeg', 'X-Content-Type-Options' => 'nosniff', 'X-FullParty-Access-Level' => self::GUIDES[$id]['access_level'],
        ]);
    }
}
