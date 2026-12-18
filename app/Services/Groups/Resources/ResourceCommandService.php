<?php

namespace App\Services\Groups\Resources;

use App\Models\DiscordGuildIntegration;
use App\Models\Group;
use App\Models\GroupResourceCommand;
use App\Models\GroupResourceImage;
use App\Models\IntegrationClient;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class ResourceCommandService
{
    public function __construct(
        private readonly ResourceLibraryService $libraries,
        private readonly ResourceEmbedMetadata $embedMetadata,
        private readonly ResourceHolsterContent $holsterContent,
    ) {}

    public function group(Request $request, string $discordGuildId): Group
    {
        $client = $request->attributes->get('integration_client');
        abort_unless($client instanceof IntegrationClient && $client->type === IntegrationClient::TYPE_DISCORD_BOT, 403);
        $link = DiscordGuildIntegration::query()
            ->with('group')
            ->where('discord_guild_id', $discordGuildId)
            ->whereNull('removed_at')
            ->whereNotNull('guild_installed_at')
            ->whereNotNull('group_id')
            ->firstOrFail();
        $group = $link->group;
        abort_unless($group && $group->featureEnabled('resource_hub_enabled'), 404);

        return $group;
    }

    public function available(Group $group): Builder
    {
        return GroupResourceCommand::where('group_id', $group->id)->where('enabled', true)
            ->whereHas('resource', fn ($q) => $q->withAvailableSource()->where('group_id', $group->id)->where('status', 'published')->whereNotNull('published_revision_id'));
    }

    public function find(Group $group, string $name): GroupResourceCommand
    {
        return $this->available($group)->with('resource.group')->where('name', strtolower($name))->firstOrFail();
    }

    public function listing(Group $group, string $guildId, int $page = 1, int $perPage = 25, ?string $search = null): array
    {
        $results = $this->available($group)
            ->with([
                'resource:id,holster_id,published_revision_id',
                'resource.publishedRevision' => fn ($query) => $query->select('id', 'snapshot->title as title'),
                'resource.holster:id,name',
            ])
            ->when($search !== null, fn ($query) => $query->whereLike('name', '%'.addcslashes(strtolower($search), '\\%_').'%'))
            ->orderBy('name')->paginate(perPage: $perPage, columns: ['resource_id', 'name', 'embed'], page: $page);

        return [
            'data' => $results->getCollection()->map(fn ($command) => [
                'command_name' => $command->name,
                'title' => $command->embed['title'] ?? null,
                'embed_title' => $command->embed['title'] ?? null,
                'resource_title' => $this->holsterContent->title($command->resource, $command->resource->publishedRevision?->title),
            ]),
            'meta' => [
                'group_id' => $group->id,
                'discord_guild_id' => $guildId,
                'current_page' => $results->currentPage(),
                'per_page' => $results->perPage(),
                'total' => $results->total(),
                'last_page' => $results->lastPage(),
                'next_page' => $results->hasMorePages() ? $results->currentPage() + 1 : null,
            ],
        ];
    }

    public function lookup(Group $group, string $name, string $guildId, int $page = 1, int $perPage = 25): array
    {
        $command = $this->available($group)->with('resource.group')->where('name', strtolower($name))->first();
        if ($command) {
            return ['found' => true, 'data' => $this->payload($command, $guildId)];
        }

        return ['found' => false] + $this->listing($group, $guildId, $page, $perPage, $name);
    }

    public function payload(GroupResourceCommand $command, string $guildId): array
    {
        return $this->render($command, fn (string $id) => route('api.integrations.resource-commands.images.show', [
            'discordGuildId' => $guildId, 'commandName' => $command->name, 'image' => $id,
        ]));
    }

    public function render(GroupResourceCommand $command, Closure $assetUrl): array
    {
        $embed = $command->embed;
        $snapshot = $this->holsterContent->inherit($command->resource, $command->resource->publishedRevision->snapshot);
        $savedCommand = collect($snapshot['commands'] ?? [])->firstWhere('name', $command->name);
        $embed['author'] = $this->embedMetadata->author($command->resource->group, $snapshot);
        $embed['timestamp'] = $savedCommand['updated_at'] ?? $command->resource->publishedRevision->created_at->toIso8601String();
        $assets = [];
        foreach (['image', 'thumbnail'] as $key) {
            $id = $embed[$key]['asset_id'] ?? null;
            if (! $id) {
                continue;
            }
            $image = GroupResourceImage::where('group_id', $command->group_id)->where('uuid', $id)->firstOrFail();
            if ($image->moderation_hidden_at) {
                unset($embed[$key]);

                continue;
            }
            $filename = $id.'.'.pathinfo($image->path, PATHINFO_EXTENSION);
            $assets[$id] = ['id' => $id, 'filename' => $filename, 'mime_type' => $image->mime_type, 'url' => $assetUrl($id)];
            $embed[$key] = ['url' => 'attachment://'.$filename];
        }
        $embed['footer'] = ['text' => 'FullParty'];
        $url = $this->libraries->publicUrl($command->resource);
        // Link buttons belong to the published message, alongside its embed.
        $buttons = $url ? [['label' => __('ui.open_resource'), 'url' => $url]] : [];
        $buttons = array_merge($buttons, $savedCommand['buttons'] ?? []);
        $components = array_map(fn (array $row) => [
            'type' => 1,
            'components' => array_map(fn (array $button) => [
                'type' => 2, 'style' => 5, 'label' => $button['label'], 'url' => $button['url'],
            ], $row),
        ], array_chunk($buttons, 5));

        return ['command_name' => $command->name, 'embed' => $embed, 'assets' => array_values($assets), 'components' => $components];
    }
}
