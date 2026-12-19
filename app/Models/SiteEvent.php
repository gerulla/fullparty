<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class SiteEvent extends Model
{
    public const GROUP_MODES = ['all', 'opt_in', 'selected'];

    public const IMAGE_KEYS = ['banner', 'icon', 'icon_dark', 'cta'];

    protected $fillable = [
        'slug', 'page_key', 'translations', 'starts_at', 'ends_at', 'group_mode', 'group_ids',
        'public_only', 'allow_external', 'require_tag', 'activity_type_ids', 'tracking_sets', 'images',
    ];

    protected $casts = [
        'translations' => 'array',
        'starts_at' => 'immutable_datetime',
        'ends_at' => 'immutable_datetime',
        'published_at' => 'immutable_datetime',
        'group_ids' => 'array',
        'activity_type_ids' => 'array',
        'tracking_sets' => 'array',
        'images' => 'array',
        'public_only' => 'boolean',
        'allow_external' => 'boolean',
        'require_tag' => 'boolean',
        'revision' => 'integer',
    ];

    public function scopePublished(Builder $query): Builder
    {
        return $query->whereNotNull('published_at');
    }

    public function imageUrls(): array
    {
        return collect(array_keys($this->images))->mapWithKeys(fn (string $key) => [
            $key => route('events.image', ['siteEvent' => $this->slug, 'key' => $key, 'v' => $this->revision]),
        ])->all();
    }
}
