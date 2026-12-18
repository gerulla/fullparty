<?php

namespace App\Services\GroupApi;

use App\Models\Group;
use App\Models\GroupIntegration;
use App\Models\GroupResource;
use App\Models\GroupResourceCommand;
use App\Models\GroupResourceImage;
use App\Services\Groups\Resources\ResourceCommandService;
use App\Services\Groups\Resources\ResourceHolsterContent;
use App\Services\Groups\Resources\ResourceImageService;
use App\Services\Groups\Resources\ResourceLibraryService;
use App\Services\RichText\RichTextDocument;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class PublishedGroupResources
{
    public function __construct(
        private readonly ResourceCommandService $commandReader,
        private readonly ResourceHolsterContent $holsters,
        private readonly ResourceLibraryService $libraries,
        private readonly RichTextDocument $documents,
        private readonly ResourceImageService $images,
    ) {}

    private function group(GroupIntegration $integration): Group
    {
        $group = $integration->group;
        abort_unless($group->featureEnabled('resource_hub_enabled'), 404);

        return $group;
    }

    private function publications(GroupIntegration $integration): Builder
    {
        return GroupResource::query()->where('group_id', $this->group($integration)->id)
            ->where('status', 'published')->whereNotNull('published_revision_id')->withAvailableSource();
    }

    private function summary(GroupResource $resource, ?string $title, ?string $description): array
    {
        return [
            'id' => $resource->id, 'uuid' => $resource->uuid,
            'title' => $this->holsters->title($resource, $title) ?? '',
            'description' => $resource->holster_id ? ($resource->holster->notes ?? '') : ($description ?? ''),
            'access_level' => $resource->access_level, 'published_at' => $resource->published_at?->toIso8601String(),
        ];
    }

    public function listing(GroupIntegration $integration, int $page, int $size): LengthAwarePaginator
    {
        return $this->publications($integration)->with([
            'holster:id,name,notes',
            'publishedRevision' => fn ($q) => $q->select('id', 'snapshot->title as title', 'snapshot->description as description'),
        ])->orderBy('id')->paginate($size, ['id', 'uuid', 'access_level', 'holster_id', 'published_revision_id', 'published_at'], 'page', $page)
            ->through(fn (GroupResource $resource) => $this->summary($resource, $resource->publishedRevision->title, $resource->publishedRevision->description));
    }

    private function publication(GroupIntegration $integration, int $id): GroupResource
    {
        return $this->publications($integration)->with(['publishedRevision', 'holster'])->findOrFail($id)
            ->setRelation('group', $integration->group);
    }

    private function referencedImages(GroupResource $resource, array $snapshot): Builder
    {
        $ids = [$snapshot['metadata_image_id'] ?? null];
        foreach ($this->documents->imageUrls($snapshot['body'] ?? []) as $url) {
            if (str_starts_with($url, '/resource-assets/')) {
                $ids[] = substr($url, strlen('/resource-assets/'));
            }
        }
        foreach ($snapshot['commands'] ?? [] as $command) {
            if ($command['enabled'] ?? false) {
                $ids[] = data_get($command, 'embed.image.asset_id');
                $ids[] = data_get($command, 'embed.thumbnail.asset_id');
            }
        }

        return GroupResourceImage::where('group_id', $resource->group_id)->whereNull('moderation_hidden_at')
            ->whereIn('uuid', array_values(array_filter(array_unique($ids), fn ($id) => Str::isUuid($id))));
    }

    public function detail(GroupIntegration $integration, int $id): array
    {
        $resource = $this->publication($integration, $id);
        $snapshot = $this->holsters->inherit($resource, $resource->publishedRevision->snapshot);
        $assets = $this->referencedImages($resource, $snapshot)->orderBy('id')->get(['uuid', 'path', 'mime_type'])
            ->map(fn ($image) => [
                'id' => $image->uuid, 'filename' => $image->uuid.'.'.pathinfo($image->path, PATHINFO_EXTENSION),
                'mime_type' => $image->mime_type, 'url' => $this->assetUrl($id, $image->uuid),
            ])->all();

        return $this->summary($resource, $snapshot['title'] ?? null, $snapshot['description'] ?? null) + [
            'body' => $snapshot['body'] ?? RichTextDocument::empty(), 'body_text' => $snapshot['body_text'] ?? '',
            'tags' => $snapshot['tags'] ?? [], 'public_url' => $this->libraries->publicUrl($resource),
            'commands' => collect($snapshot['commands'] ?? [])->where('enabled', true)->pluck('name')->values()->all(),
            'assets' => $assets,
        ];
    }

    public function commands(GroupIntegration $integration, int $page, int $size): LengthAwarePaginator
    {
        return $this->commandReader->available($this->group($integration))->with('resource:id,access_level')
            ->orderBy('name')->paginate($size, ['name', 'resource_id', 'embed->title as title'], 'page', $page)
            ->through(fn (GroupResourceCommand $command) => [
                'command_name' => $command->name, 'resource_id' => $command->resource_id,
                'access_level' => $command->resource->access_level, 'title' => $command->title,
            ]);
    }

    public function command(GroupIntegration $integration, string $name): array
    {
        $command = $this->commandReader->find($this->group($integration), $name);

        return ['resource_id' => $command->resource_id, 'access_level' => $command->resource->access_level]
            + $this->commandReader->render($command, fn (string $image) => $this->assetUrl($command->resource_id, $image));
    }

    private function assetUrl(int $resource, string $image): string
    {
        return route('api.group.resources.assets.show', compact('resource', 'image'));
    }

    public function asset(GroupIntegration $integration, int $id, string $image): StreamedResponse
    {
        $resource = $this->publication($integration, $id);
        $snapshot = $this->holsters->inherit($resource, $resource->publishedRevision->snapshot);

        $response = $this->images->response($this->referencedImages($resource, $snapshot)->where('uuid', $image)->firstOrFail());
        $response->headers->set('X-FullParty-Access-Level', $resource->access_level);

        return $response;
    }
}
