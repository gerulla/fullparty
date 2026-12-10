<?php

namespace App\Services\GroupApi;

use App\Models\ActivityTypeVersion;
use App\Services\Groups\ActivitySlotFieldDefinitionBuilder;
use App\Support\Activities\ActivityDisplayName;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

final class SandboxActivityCatalog
{
    public function __construct(private readonly ActivitySlotFieldDefinitionBuilder $definitions) {}

    private function published(): Builder
    {
        return ActivityTypeVersion::query()
            ->join('activity_types', 'activity_types.current_published_version_id', '=', 'activity_type_versions.id')
            ->where('activity_types.is_active', true);
    }

    public function options(): array
    {
        return $this->published()->get(['activity_types.slug', 'activity_type_versions.name', 'activity_type_versions.small_image_url', 'activity_type_versions.banner_image_url'])
            ->map(fn ($type) => [
                'value' => $type->slug,
                'label' => ActivityDisplayName::localizedLabel($type->name) ?? $type->slug,
                'image_url' => $type->small_image_url ?: $type->banner_image_url,
            ])->sortBy('label', SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
    }

    public function snapshot(string $slug): array
    {
        $type = $this->published()->where('activity_types.slug', $slug)
            ->first(['activity_type_versions.name', 'application_schema', 'slot_schema', 'layout_schema', 'bench_size']);
        if (! $type) {
            throw ValidationException::withMessages(['template' => __('validation.in', ['attribute' => __('group_api_settings.mock_activity')])]);
        }

        $questions = $this->fields($type->application_schema['questions'] ?? $type->application_schema ?? []);
        $fields = $this->fields($type->slot_schema ?? []);
        $sources = collect($questions)->concat($fields)->pluck('source')->filter()->unique()->reject(fn ($source) => $source === 'static_options');
        $pools = [];
        foreach ($sources as $source) {
            // Only public catalog options. Group-owned holsters always use fictional loadouts.
            $options = $this->definitions->resolveOptions(['source' => $source]);
            $pools[$source] = $options ? array_map(static fn ($option) => [
                'key' => $option['key'], 'label' => $option['label'],
                'meta' => Arr::only($option['meta'] ?? [], ['role', 'shorthand']),
            ], $options) : SandboxFieldSamples::fallbackOptions($source);
        }

        return [
            'slug' => $slug,
            'name' => $type->name,
            'groups' => array_map(static fn ($group) => Arr::only($group, ['key', 'size', 'composition_hints']), $type->layout_schema['groups'] ?? []),
            'bench_size' => (int) $type->bench_size,
            'questions' => $questions,
            'fields' => $fields,
            'pools' => $pools,
        ];
    }

    private function fields(array $schema): array
    {
        return collect($schema)->filter(fn ($field) => is_array($field) && filled($field['key'] ?? null))
            ->map(function ($field) {
                $definition = Arr::only($field, ['key', 'label', 'type', 'source', 'required', 'integer_range', 'accepts_any']);
                if (($field['source'] ?? null) === 'static_options') {
                    $definition['options'] = $this->definitions->resolveOptions($field);
                }

                return $definition;
            })->values()->all();
    }

    public static function forRun(object $run): array
    {
        if ((int) $run->version >= 2) {
            return json_decode($run->template, true, flags: JSON_THROW_ON_ERROR);
        }

        // Version-one sandbox rows predate the catalog and store only a fixture key.
        [$slug, $name] = match ($run->template) {
            'forked-tower-blood' => ['forked-tower', 'The Forked Tower: Blood'],
            'chaotic' => ['cloud-of-darkness-chaotic', 'Cloud of Darkness (Chaotic)'],
            'delubrum-reginae-savage' => ['delubrum-reginae-savage', 'Delubrum Reginae (Savage)'],
            'full-party' => ['full-party', 'Eight-player raid'],
        };

        return ['slug' => $slug, 'name' => ['en' => $name], 'phantom_jobs' => $slug === 'forked-tower', 'holsters' => $slug === 'delubrum-reginae-savage'];
    }
}
